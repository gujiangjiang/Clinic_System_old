<?php
// 文件路径: app/models/Appointment.php
// 描述: 挂号/就诊记录模型 (版本45 - 新增对检验、检查、处置单号的支持)

/**
 * 生成新的门诊号。
 * @param PDO $pdo
 * @return string
 * @throws Exception
 */
function generateNewOutpatientId(PDO $pdo): string {
    $today_prefix = date('ymd'); 
    $stmt = $pdo->prepare("SELECT MAX(outpatient_id_sequence) FROM appointments WHERE outpatient_id_prefix = ?");
    $stmt->execute([$today_prefix]);
    $max_sequence = $stmt->fetchColumn();
    $new_sequence = ($max_sequence === null) ? 1 : (int)$max_sequence + 1;
    if ($new_sequence > 9999) {
        error_log("警告：当日门诊流水号已超过9999！前缀: " . $today_prefix);
        throw new Exception("当日门诊号已达上限，请联系管理员。");
    }
    $formatted_sequence = str_pad((string)$new_sequence, 4, '0', STR_PAD_LEFT);
    return $today_prefix . $formatted_sequence;
}

/**
 * 检查指定患者当天是否已在目标科室有有效的首次挂号记录。
 * 有效记录指状态不是 'cancelled' 或 'refunded'。
 * @param PDO $pdo
 * @param string|null $idCardNumber 患者身份证号 (如果提供)
 * @param int|null $patientId 患者内部ID (如果身份证号未提供，则此项必须提供)
 * @param int $targetDepartmentId 目标挂号科室ID
 * @param string $date 日期，格式 'Y-m-d'
 * @return bool 如果已存在返回true，否则返回false。
 */
function checkExistingAppointmentToday(PDO $pdo, ?string $idCardNumber, ?int $patientId, int $targetDepartmentId, string $date): bool {
    if (empty($idCardNumber) && empty($patientId)) {
        return false; 
    }
    try {
        $actualPatientId = $patientId;
        if (!empty($idCardNumber) && function_exists('getPatientByIdCard')) {
            $patient = getPatientByIdCard($pdo, $idCardNumber);
            if ($patient) {
                $actualPatientId = $patient['id'];
            } else {
                return false; 
            }
        }
        if (empty($actualPatientId)) return false;

        // 关键修改：查询 initial_department_id 是否为目标科室
        $sql = "SELECT COUNT(*) 
                FROM appointments 
                WHERE patient_id = :patient_id 
                  AND initial_department_id = :initial_department_id  -- 检查首次挂号科室
                  AND appointment_date = :appointment_date
                  AND status NOT IN ('cancelled', 'refunded')"; 
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':patient_id' => $actualPatientId,
            ':initial_department_id' => $targetDepartmentId, // 检查的是首次挂号是否为这个科室
            ':appointment_date' => $date
        ]);
        return $stmt->fetchColumn() > 0;
    } catch (PDOException $e) {
        error_log("检查已存在挂号记录失败: " . $e->getMessage());
        return true; 
    }
}

/**
 * 为指定科室和日期生成下一个三位数的就诊序号。
 * 关键修改：基于 initial_department_id 来计算最大序号，以确保转科不影响原科室的序号递增。
 * @param PDO $pdo
 * @param int $departmentId 要为其生成序号的科室ID (这应该是首次挂号的科室ID)。
 * @param string $date 日期，格式 'Y-m-d'。
 * @return string 返回补零的三位数字符串，例如 "001", "012"。
 */
function getNextDepartmentDailySequence(PDO $pdo, int $departmentId, string $date): string {
    try {
        $driver_name = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $cast_type = ($driver_name === 'mysql') ? 'UNSIGNED' : 'INTEGER';
        // 查询时使用 initial_department_id 来确定特定科室当天的最大序号
        // 并且只考虑那些状态不是已取消或已退费的有效挂号
        $stmt = $pdo->prepare("SELECT MAX(CAST(department_visit_sequence AS {$cast_type})) 
                               FROM appointments 
                               WHERE initial_department_id = :initial_department_id 
                                 AND appointment_date = :appointment_date
                                 AND status NOT IN ('cancelled', 'refunded')"); 
        $stmt->execute([':initial_department_id' => $departmentId, ':appointment_date' => $date]);
        $max_sequence = $stmt->fetchColumn();
        
        $new_sequence_num = ($max_sequence === null || $max_sequence === false) ? 1 : (int)$max_sequence + 1;
        
        // 确保序号是三位数，不足补零
        if ($new_sequence_num > 999) {
            error_log("警告：科室ID {$departmentId} 在日期 {$date} 的就诊序号已超过999！");
            // 此处可以根据业务需求决定如何处理，例如返回错误或允许更多位数
        }
        
        return str_pad((string)$new_sequence_num, 3, '0', STR_PAD_LEFT);
    } catch (PDOException $e) {
        error_log("生成科室当日就诊序号失败 (科室ID: {$departmentId}, 日期: {$date}): " . $e->getMessage());
        return "ERR"; // 返回一个明确的错误标识
    }
}

/**
 * 创建新的挂号记录。
 * @param PDO $pdo
 * @param array $appointmentData (patient_id, department_id, registered_by_user_id, registration_fee)
 * @return array|false
 */
function createAppointment(PDO $pdo, array $appointmentData) {
    if (empty($appointmentData['patient_id']) || empty($appointmentData['department_id']) || 
        !isset($appointmentData['registered_by_user_id']) || !isset($appointmentData['registration_fee'])) {
        error_log("创建挂号记录失败：缺少必要字段（包括挂号费）。");
        return false;
    }
    if (!is_numeric($appointmentData['registration_fee']) || (float)$appointmentData['registration_fee'] < 0) {
        error_log("创建挂号记录失败：挂号费无效。");
        return false;
    }

    try {
        $full_outpatient_id = generateNewOutpatientId($pdo);
        $outpatient_id_prefix = substr($full_outpatient_id, 0, 6);
        $outpatient_id_sequence = (int)substr($full_outpatient_id, 6);
        $appointment_date = date('Y-m-d'); 
        $department_visit_sequence = getNextDepartmentDailySequence($pdo, (int)$appointmentData['department_id'], $appointment_date);
        if ($department_visit_sequence === "ERR" || $department_visit_sequence === "000") { 
            throw new Exception("无法生成有效的科室就诊序号，数据库查询失败或返回了无效值。");
        }

        $sql = "INSERT INTO appointments 
                    (patient_id, department_id, initial_department_id, -- 新增 initial_department_id
                     appointment_date, 
                     outpatient_id_prefix, outpatient_id_sequence, full_outpatient_id, 
                     department_visit_sequence, 
                     initial_department_name, initial_department_type, 
                     registered_by_user_id, status, payment_status, registration_fee_at_order)
                VALUES 
                    (:patient_id, :department_id, :initial_department_id, -- 新增绑定
                     :appointment_date, 
                     :outpatient_id_prefix, :outpatient_id_sequence, :full_outpatient_id, 
                     :department_visit_sequence, 
                     :initial_department_name, :initial_department_type, 
                     :registered_by_user_id, :status, :payment_status, :registration_fee_at_order)";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':patient_id' => (int)$appointmentData['patient_id'],
            ':department_id' => (int)$appointmentData['department_id'], // 当前科室ID
            ':initial_department_id' => (int)$appointmentData['department_id'], // 首次挂号时，当前科室ID就是初始科室ID
            ':appointment_date' => $appointment_date,
            ':outpatient_id_prefix' => $outpatient_id_prefix,
            ':outpatient_id_sequence' => $outpatient_id_sequence,
            ':full_outpatient_id' => $full_outpatient_id,
            ':department_visit_sequence' => $department_visit_sequence, 
            ':initial_department_name' => $appointmentData['initial_department_name'], // 保存首次挂号科室名称
            ':initial_department_type' => $appointmentData['initial_department_type'], // 保存首次挂号科室类型
            ':registered_by_user_id' => (int)$appointmentData['registered_by_user_id'],
            ':status' => 'pending_payment', 
            ':payment_status' => 'pending',
            ':registration_fee_at_order' => (float)$appointmentData['registration_fee']
        ]);
        $lastId = $pdo->lastInsertId();
        if ($lastId && $lastId !== "0") {
            return [
                'id' => $lastId,
                'full_outpatient_id' => $full_outpatient_id,
                'department_visit_sequence' => $department_visit_sequence, 
                'initial_department_name' => $appointmentData['initial_department_name'], // 返回这些信息
                'initial_department_type' => $appointmentData['initial_department_type'], // 返回这些信息
                'patient_id' => $appointmentData['patient_id'],
                'department_id' => $appointmentData['department_id'],
                'status' => 'pending_payment',
                'payment_status' => 'pending',
                'registration_fee_at_order' => (float)$appointmentData['registration_fee']
            ];
        }
        return false;
    } catch (Exception $e) { 
        error_log("创建挂号记录数据库操作失败: " . $e->getMessage());
        if ($e->getCode() == 23000 && (strpos(strtolower($e->getMessage()), 'unique constraint failed: appointments.full_outpatient_id') !== false)) {
             error_log("创建挂号记录失败：生成的门诊号 " . ($full_outpatient_id ?? '') . " 已存在。");
        }
        return false;
    }
}

/**
 * 确认预约的初始挂号费已缴费。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return bool
 */
function confirmAppointmentPayment(PDO $pdo, int $appointmentId): bool {
    try {
        $stmt = $pdo->prepare("UPDATE appointments 
                               SET status = 'awaiting_consultation', 
                                   payment_status = 'paid',
                                   payment_confirmed_at = CURRENT_TIMESTAMP 
                               WHERE id = ? AND status = 'pending_payment' AND payment_status = 'pending'");
        $stmt->execute([$appointmentId]);
        return $stmt->rowCount() > 0; 
    } catch (PDOException $e) {
        error_log("确认预约缴费失败 (ID: {$appointmentId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 获取指定预约ID下的所有账单相关项目。
 * [已修改] 此函数现在会为每个返回的项目附加其所属就诊的日期和门诊号。
 * [已修改] 挂号费名称格式已更新。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return array
 */
function getPendingBillableItemsForAppointment(PDO $pdo, int $appointmentId): array {
    $billableItems = [];

    // [修改] 首先获取主就诊记录的信息，增加 initial_department_name 和 initial_department_type
    $mainApptStmt = $pdo->prepare("SELECT appointment_date, full_outpatient_id, registered_by_user_id, status, payment_status, registration_fee_at_order, initial_department_name, initial_department_type FROM appointments WHERE id = ?");
    $mainApptStmt->execute([$appointmentId]);
    $mainAppointmentDetails = $mainApptStmt->fetch(PDO::FETCH_ASSOC);

    if (!$mainAppointmentDetails) {
        return []; // 如果找不到就诊记录，返回空数组
    }

    $assoc_date = $mainAppointmentDetails['appointment_date'];
    $assoc_outpatient_id = $mainAppointmentDetails['full_outpatient_id'];

    // 获取挂号操作员姓名
    $regUserStmt = $pdo->prepare("SELECT full_name FROM users WHERE id = ?");
    $regUserStmt->execute([$mainAppointmentDetails['registered_by_user_id']]);
    $registered_by_name = $regUserStmt->fetchColumn() ?? '系统';

    // 1. 挂号费 (本身的状态决定是否显示)
    $registration_fee_to_bill = (float)($mainAppointmentDetails['registration_fee_at_order'] ?? 0.00);

    // [核心修改] 将 initial_department_type 翻译为中文
    $departmentTypeChinese = '';
    switch ($mainAppointmentDetails['initial_department_type']) {
        case 'outpatient':
            $departmentTypeChinese = '门诊';
            break;
        case 'emergency':
            $departmentTypeChinese = '急诊';
            break;
        default:
            // 如果有其他类型，默认直接使用，或进行额外处理
            $departmentTypeChinese = htmlspecialchars($mainAppointmentDetails['initial_department_type'] ?? '');
            break;
    }

    // [核心修改] 将项目名称拼接，中间插入换行符 "\n"
    $registrationItemName = $departmentTypeChinese . '挂号费' . "\n" . '(' . htmlspecialchars($mainAppointmentDetails['initial_department_name'] ?? '未知科室') . ')';

    $billableItems[] = [
        'item_type' => 'registration',
        'item_name' => $registrationItemName,
        'quantity' => 1,
        'price' => $registration_fee_to_bill,
        'item_ordered_id' => $appointmentId,
        'item_table_pk_name' => 'id',
        'payment_status' => $mainAppointmentDetails['payment_status'],
        'workflow_status' => $mainAppointmentDetails['status'],
        'ordered_by_doctor_name' => $registered_by_name,
        // [核心修复] 为每个项目附加关联信息
        'appointment_id_assoc' => $appointmentId,
        'appointment_date_assoc' => $assoc_date,
        'full_outpatient_id_assoc' => $assoc_outpatient_id,
    ];

    // 通用查询和项目添加逻辑
    $queries = [
        'lab_test' => "SELECT olt.id, olt.order_no, olt.price_at_order, olt.status as workflow_status, lti.name, u.full_name as ordered_by_doctor_name 
                       FROM ordered_lab_tests olt
                       JOIN lab_test_items lti ON olt.lab_test_item_id = lti.id
                       JOIN users u ON olt.ordered_by_doctor_id = u.id
                       WHERE olt.appointment_id = ? AND olt.status != 'cancelled'",
        'imaging_exam' => "SELECT oie.id, oie.order_no, oie.price_at_order, oie.status as workflow_status, iei.name, u.full_name as ordered_by_doctor_name 
                           FROM ordered_imaging_exams oie
                           JOIN imaging_exam_items iei ON oie.imaging_exam_item_id = iei.id
                           JOIN users u ON oie.ordered_by_doctor_id = u.id
                           WHERE oie.appointment_id = ? AND oie.status != 'cancelled'",
        'prescription' => "SELECT pr.id, pr.prescription_no, pr.total_price as price_at_order, pr.payment_status, pr.status as workflow_status, u.full_name as ordered_by_doctor_name 
                           FROM prescriptions pr
                           JOIN users u ON pr.doctor_id = u.id
                           WHERE pr.appointment_id = ? AND pr.status != 'cancelled'",
        'disposal' => "SELECT odi.id, odi.order_no, odi.price_at_order, odi.quantity, odi.status as workflow_status, di.name, u.full_name as ordered_by_doctor_name 
                       FROM ordered_disposal_items odi
                       JOIN disposal_items di ON odi.disposal_item_id = di.id
                       JOIN users u ON odi.ordered_by_doctor_id = u.id
                       WHERE odi.appointment_id = ? AND odi.status != 'cancelled'",
    ];

    foreach ($queries as $type => $sql) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$appointmentId]);
        while ($item = $stmt->fetch(PDO::FETCH_ASSOC)) {
            // --- 核心修改：不再拼接字符串，只返回原始数据 ---
            $itemName = ($type === 'prescription') ? '处方药品费' : htmlspecialchars($item['name']);

            $newItem = [
                'item_type' => $type,
                'item_name' => $itemName,
                'quantity' => (int)($item['quantity'] ?? 1),
                'price' => (float)($item['price_at_order'] ?? 0),
                'item_ordered_id' => $item['id'],
                'item_table_pk_name' => 'id',
                'workflow_status' => $item['workflow_status'],
                'ordered_by_doctor_name' => $item['ordered_by_doctor_name'],
                'payment_status' => ($type === 'prescription') ? $item['payment_status'] : (($item['workflow_status'] === 'pending') ? 'pending' : 'paid'),
                'item_no' => htmlspecialchars($item['order_no'] ?? ($item['prescription_no'] ?? ('#' . $item['id']))),
                // [核心修复] 为每个项目附加关联信息
                'appointment_id_assoc' => $appointmentId,
                'appointment_date_assoc' => $assoc_date,
                'full_outpatient_id_assoc' => $assoc_outpatient_id,
            ];
            $billableItems[] = $newItem;
        }
    }
    
    return $billableItems;
}

/**
 * 请求检验项目退费。
 * [已修复] 成功时返回包含项目名称和单号的详细标识符。
 * @param PDO $pdo
 * @param int $orderedLabTestId
 * @param int $refundedByUserId
 * @return string|false
 */
function requestRefundLabTest(PDO $pdo, int $orderedLabTestId, int $refundedByUserId): string|false {
    try {
        $item_details = function_exists('getOrderedLabTestDetailsById') ? getOrderedLabTestDetailsById($pdo, $orderedLabTestId) : null;
        
        // [修复] 构建更详细的标识符
        $item_name_str = ($item_details && !empty($item_details['item_name'])) ? "“" . htmlspecialchars($item_details['item_name']) . "”" : "";
        $order_no_str = ($item_details && !empty($item_details['order_no'])) ? " (申请单号: " . htmlspecialchars($item_details['order_no']) . ")" : " (ID: " . htmlspecialchars($orderedLabTestId) . ")";
        $full_identifier = "检验项目 " . $item_name_str . $order_no_str;

        $stmt_check = $pdo->prepare("SELECT status FROM ordered_lab_tests WHERE id = ?");
        $stmt_check->execute([$orderedLabTestId]);
        $current_status = $stmt_check->fetchColumn();

        if ($current_status === 'awaiting_sample') {
            // 条件更新（含前置状态）：并发/重复请求时仅有一个能成功，rowCount 为唯一成功判定
            $stmt_update = $pdo->prepare("UPDATE ordered_lab_tests
                                          SET status = 'refunded',
                                              refunded_at = CURRENT_TIMESTAMP,
                                              refunded_by_user_id = :uid,
                                              updated_at = CURRENT_TIMESTAMP
                                          WHERE id = :id AND status = 'awaiting_sample'");
            $stmt_update->execute([':uid' => $refundedByUserId, ':id' => $orderedLabTestId]);
            if ($stmt_update->rowCount() > 0) {
                return $full_identifier; // 成功时返回完整的描述字符串
            }
            $_SESSION['error_message'] = $full_identifier . " 状态已被其他操作改变，退费未执行，请刷新后重试。";
            return false;
        }
        
        $_SESSION['error_message'] = $full_identifier . " 当前状态不符合退费条件 (应为待采样)。";
        return false;
    } catch (PDOException $e) {
        error_log("请求检验项目退费数据库操作失败 (ID: {$orderedLabTestId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 请求检查项目退费。
 * [已修复] 成功时返回包含项目名称和单号的详细标识符。
 * @param PDO $pdo
 * @param int $orderedImagingExamId
 * @param int $refundedByUserId
 * @return string|false
 */
function requestRefundImagingExam(PDO $pdo, int $orderedImagingExamId, int $refundedByUserId): string|false {
    try {
        $item_details = function_exists('getOrderedImagingExamDetailsById') ? getOrderedImagingExamDetailsById($pdo, $orderedImagingExamId) : null;
        
        // [修复] 构建更详细的标识符
        $item_name_str = ($item_details && !empty($item_details['item_name'])) ? "“" . htmlspecialchars($item_details['item_name']) . "”" : "";
        $order_no_str = ($item_details && !empty($item_details['order_no'])) ? " (申请单号: " . htmlspecialchars($item_details['order_no']) . ")" : " (ID: " . htmlspecialchars($orderedImagingExamId) . ")";
        $full_identifier = "检查项目 " . $item_name_str . $order_no_str;

        $stmt_check = $pdo->prepare("SELECT status FROM ordered_imaging_exams WHERE id = ?");
        $stmt_check->execute([$orderedImagingExamId]);
        $current_status = $stmt_check->fetchColumn();

        if ($current_status === 'awaiting_exam') {
            // 条件更新（含前置状态）：并发/重复请求时仅有一个能成功，rowCount 为唯一成功判定
            $stmt_update = $pdo->prepare("UPDATE ordered_imaging_exams
                                          SET status = 'refunded',
                                              refunded_at = CURRENT_TIMESTAMP,
                                              refunded_by_user_id = :uid,
                                              updated_at = CURRENT_TIMESTAMP
                                          WHERE id = :id AND status = 'awaiting_exam'");
            $stmt_update->execute([':uid' => $refundedByUserId, ':id' => $orderedImagingExamId]);
            if ($stmt_update->rowCount() > 0) {
                return $full_identifier; // 成功时返回完整的描述字符串
            }
            $_SESSION['error_message'] = $full_identifier . " 状态已被其他操作改变，退费未执行，请刷新后重试。";
            return false;
        }
        
        $_SESSION['error_message'] = $full_identifier . " 当前状态不符合退费条件 (应为待检查)。";
        return false;
    } catch (PDOException $e) {
        error_log("请求检查项目退费数据库操作失败 (ID: {$orderedImagingExamId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 请求处置项目退费。
 * [已修复] 成功时返回包含项目名称和单号的详细标识符。
 * @param PDO $pdo
 * @param int $orderedDisposalItemId
 * @param int $refundedByUserId
 * @return string|false
 */
function requestRefundDisposalItem(PDO $pdo, int $orderedDisposalItemId, int $refundedByUserId): string|false {
    try {
        $item_details = function_exists('getOrderedDisposalItemDetailsById') ? getOrderedDisposalItemDetailsById($pdo, $orderedDisposalItemId) : null;
        
        // [修复] 构建更详细的标识符
        $item_name_str = ($item_details && !empty($item_details['item_name'])) ? "“" . htmlspecialchars($item_details['item_name']) . "”" : "";
        $order_no_str = ($item_details && !empty($item_details['order_no'])) ? " (处置单号: " . htmlspecialchars($item_details['order_no']) . ")" : " (ID: " . htmlspecialchars($orderedDisposalItemId) . ")";
        $full_identifier = "处置项目 " . $item_name_str . $order_no_str;

        $stmt_check = $pdo->prepare("SELECT status FROM ordered_disposal_items WHERE id = ?");
        $stmt_check->execute([$orderedDisposalItemId]);
        $current_status = $stmt_check->fetchColumn();

        if ($current_status === 'awaiting_execution') {
            // 条件更新（含前置状态）：并发/重复请求时仅有一个能成功，rowCount 为唯一成功判定
            $stmt_update = $pdo->prepare("UPDATE ordered_disposal_items
                                          SET status = 'refunded',
                                              refunded_at = CURRENT_TIMESTAMP,
                                              refunded_by_user_id = :uid,
                                              updated_at = CURRENT_TIMESTAMP
                                          WHERE id = :id AND status = 'awaiting_execution'");
            $stmt_update->execute([':uid' => $refundedByUserId, ':id' => $orderedDisposalItemId]);
            if ($stmt_update->rowCount() > 0) {
                return $full_identifier; // 成功时返回完整的描述字符串
            }
            $_SESSION['error_message'] = $full_identifier . " 状态已被其他操作改变，退费未执行，请刷新后重试。";
            return false;
        }
        
        $_SESSION['error_message'] = $full_identifier . " 当前状态不符合退费条件 (应为待执行)。";
        return false;
    } catch (PDOException $e) {
        error_log("请求处置项目退费数据库操作失败 (ID: {$orderedDisposalItemId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 请求处方退费，并在成功时恢复药品库存。
 * [已修复] 成功时返回包含处方号的字符串标识符，失败时返回false。
 * @param PDO $pdo
 * @param int $prescriptionId 处方ID
 * @param int $refundedByUserId 操作退费的用户ID
 * @return string|false
 */
function requestRefundPrescription(PDO $pdo, int $prescriptionId, int $refundedByUserId): string|false {
    // 确保依赖文件已加载
    if (!function_exists('getPrescriptionByIdWithDetailsAndPatient')) {
        require_once __DIR__ . '/Prescription.php';
    }
    if (!function_exists('increaseDrugStock')) {
        require_once __DIR__ . '/Drug.php';
    }

    $pdo->beginTransaction(); // 开始数据库事务
    try {
        // 1. 获取处方及其明细
        $prescription = getPrescriptionByIdWithDetailsAndPatient($pdo, $prescriptionId);
        
        // [修复] 构建更详细的标识符
        $display_identifier = ($prescription && !empty($prescription['prescription_no']))
            ? "处方 (处方号: " . htmlspecialchars($prescription['prescription_no']) . ")"
            : "处方 (ID: " . htmlspecialchars($prescriptionId) . ")";

        if (!$prescription) {
            error_log("请求处方退费失败 (" . $display_identifier . "): 处方未找到。");
            $_SESSION['error_message'] = "退费失败：未找到该处方记录。";
            $pdo->rollBack();
            return false;
        }

        // 2. 检查处方是否符合退费条件 (已支付且待发药)
        if (!($prescription['payment_status'] === 'paid' && $prescription['status'] === 'pending_pharmacy')) {
            $_SESSION['error_message'] = $display_identifier . " 当前状态不符合退费条件。要求：已支付且待发药。";
            error_log("请求处方退费失败 (" . $display_identifier . "): 当前支付状态为 {$prescription['payment_status']}，工作流状态为 {$prescription['status']}。");
            $pdo->rollBack();
            return false;
        }

        // 3. 更新处方状态为已退费（WHERE 含前置状态，防止并发双退/双恢复库存）
        $stmt_update_presc = $pdo->prepare("UPDATE prescriptions
                                           SET status = 'refunded',
                                               payment_status = 'refunded',
                                               refunded_at = CURRENT_TIMESTAMP,
                                               refunded_by_user_id = :refunded_by_user_id,
                                               updated_at = CURRENT_TIMESTAMP
                                           WHERE id = :id AND status = 'pending_pharmacy' AND payment_status = 'paid'");
        $update_presc_success = $stmt_update_presc->execute([
            ':refunded_by_user_id' => $refundedByUserId,
            ':id' => $prescriptionId
        ]);

        if (!$update_presc_success || $stmt_update_presc->rowCount() === 0) {
            throw new Exception("更新 " . $display_identifier . " 状态为已退费失败或处方状态不匹配。");
        }

        // 4. 遍历处方明细，恢复药品库存
        if (!empty($prescription['details'])) {
            foreach ($prescription['details'] as $detail) {
                if (empty($detail['drug_id']) || empty($detail['quantity']) || (int)$detail['quantity'] <= 0) {
                    continue; // 跳过无效明细
                }
                $drug_id_to_restore = (int)$detail['drug_id'];
                $quantity_to_restore = (int)$detail['quantity'];
                if (!increaseDrugStock($pdo, $drug_id_to_restore, $quantity_to_restore)) {
                    throw new Exception("恢复药品ID " . $drug_id_to_restore . " 库存 " . $quantity_to_restore . " 失败。");
                }
            }
        }

        $pdo->commit(); // 所有操作成功，提交事务
        
        // [核心修复] 成功时返回包含单号的字符串标识符
        return $display_identifier;

    } catch (Exception $e) {
        $pdo->rollBack(); // 发生任何错误，回滚事务
        error_log("请求处方退费并恢复库存操作失败 (ID: {$prescriptionId}): " . $e->getMessage());
        if (!isset($_SESSION['error_message'])) {
             $_SESSION['error_message'] = "处方退费操作失败：" . htmlspecialchars($e->getMessage());
        }
        return false;
    }
}

/**
 * 标记一组选中的项目为已支付，并更新其状态。
 * @param PDO $pdo
 * @param array $paidItemsData 包含已选择支付项目信息的数组，每个元素是 ['item_type' => 'type', 'item_ordered_id' => id]
 * @param int $mainAppointmentId 当前操作的主预约ID
 * @return bool
 */
function markSelectedItemsAsPaid(PDO $pdo, array $paidItemsData, int $mainAppointmentId): bool {
    if (empty($paidItemsData)) { return true; }

    $pdo->beginTransaction();
    try {
        if (!function_exists('updatePrescriptionPaymentStatus')) {
            require_once __DIR__ . '/Prescription.php'; 
        }

        foreach ($paidItemsData as $item) { 
            if (!isset($item['item_type']) || !isset($item['item_ordered_id'])) {
                error_log("markSelectedItemsAsPaid: Invalid item data structure: " . print_r($item, true));
                continue; 
            }
            $item_type = $item['item_type'];
            $item_ordered_id = (int)$item['item_ordered_id'];

            if ($item_ordered_id <= 0 && !($item_type === 'registration' && $item_ordered_id == $mainAppointmentId) ) {
                error_log("markSelectedItemsAsPaid: Invalid item_ordered_id: " . $item_ordered_id . " for type: " . $item_type);
                continue; 
            }
            
            if ($item_type === 'registration') {
                if ($item_ordered_id === $mainAppointmentId) {
                    if (function_exists('confirmAppointmentPayment')) {
                        if(!confirmAppointmentPayment($pdo, $item_ordered_id)){
                            throw new Exception("确认挂号费支付失败 (ID: {$item_ordered_id})");
                        }
                    }
                }
            } elseif ($item_type === 'lab_test') {
                // 归属校验：检验单必须属于本次主预约且处于待支付状态，失败则整批回滚
                $stmt = $pdo->prepare("UPDATE ordered_lab_tests SET status = 'awaiting_sample' WHERE id = ? AND appointment_id = ? AND status = 'pending'");
                $stmt->execute([$item_ordered_id, $mainAppointmentId]);
                if ($stmt->rowCount() === 0) {
                    throw new Exception("检验单 (ID: {$item_ordered_id}) 不存在、不属于本次就诊或已支付。");
                }
            } elseif ($item_type === 'imaging_exam') {
                // 归属校验：检查单必须属于本次主预约且处于待支付状态，失败则整批回滚
                $stmt = $pdo->prepare("UPDATE ordered_imaging_exams SET status = 'awaiting_exam' WHERE id = ? AND appointment_id = ? AND status = 'pending'");
                $stmt->execute([$item_ordered_id, $mainAppointmentId]);
                if ($stmt->rowCount() === 0) {
                    throw new Exception("检查单 (ID: {$item_ordered_id}) 不存在、不属于本次就诊或已支付。");
                }
            } elseif ($item_type === 'prescription') {
                if (function_exists('updatePrescriptionPaymentStatus')) { 
                    if (!updatePrescriptionPaymentStatus($pdo, $item_ordered_id, 'paid')) {
                         throw new Exception("更新处方 (ID: {$item_ordered_id}) 支付状态失败。");
                    }
                } else {
                    throw new Exception("系统配置错误，无法更新处方支付状态。");
                }
            } elseif ($item_type === 'disposal') { // 新增：处理处置项目支付
                // 归属校验：处置项目必须属于本次主预约且处于待支付状态，失败则整批回滚
                $stmt = $pdo->prepare("UPDATE ordered_disposal_items SET status = 'awaiting_execution' WHERE id = ? AND appointment_id = ? AND status = 'pending'");
                $stmt->execute([$item_ordered_id, $mainAppointmentId]);
                if ($stmt->rowCount() === 0) {
                    throw new Exception("处置项目 (ID: {$item_ordered_id}) 不存在、不属于本次就诊或已支付。");
                }
            }
        }
        $pdo->commit();
        return true;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("标记选中项目为已支付时发生错误: " . $e->getMessage());
        return false;
    }
}

/**
 * 创建一个新的已开具检验项目记录。
 * [已修改] 新增对 order_no 字段的接收和保存。
 * @param PDO $pdo
 * @param array $data
 * @return string|false
 */
function createOrderedLabTest(PDO $pdo, array $data) {
    // [修改] 增加对 order_no 的校验
    if (empty($data['order_no']) || empty($data['medical_record_id']) || empty($data['appointment_id']) || empty($data['patient_id']) || 
        empty($data['lab_test_item_id']) || !isset($data['price_at_order']) || !isset($data['ordered_by_doctor_id'])) {
        error_log("创建已开具检验项目失败：缺少必要字段(包括order_no)。传入数据: " . print_r($data, true));
        return false;
    }
    // [修改] SQL 语句增加 order_no 字段
    $sql = "INSERT INTO ordered_lab_tests 
                (order_no, medical_record_id, appointment_id, patient_id, lab_test_item_id, price_at_order, ordered_by_doctor_id, status)
            VALUES 
                (:order_no, :medical_record_id, :appointment_id, :patient_id, :lab_test_item_id, :price_at_order, :ordered_by_doctor_id, :status)";
    try {
        $stmt = $pdo->prepare($sql);
        // [修改] 增加 order_no 的绑定
        $stmt->execute([
            ':order_no' => $data['order_no'],
            ':medical_record_id' => (int)$data['medical_record_id'],
            ':appointment_id' => (int)$data['appointment_id'],
            ':patient_id' => (int)$data['patient_id'],
            ':lab_test_item_id' => (int)$data['lab_test_item_id'],
            ':price_at_order' => (float)$data['price_at_order'],
            ':ordered_by_doctor_id' => (int)$data['ordered_by_doctor_id'],
            ':status' => 'pending' 
        ]);
        $lastId = $pdo->lastInsertId();
        return ($lastId && $lastId !== "0") ? $lastId : false;
    } catch (PDOException $e) {
        error_log("创建已开具检验项目数据库操作失败 (Item ID: {$data['lab_test_item_id']}): " . $e->getMessage());
        return false;
    }
}

/**
 * 创建一个新的已开具检查项目记录。
 * [已修改] 新增对 order_no 字段的接收和保存。
 * @param PDO $pdo
 * @param array $data
 * @return string|false
 */
function createOrderedImagingExam(PDO $pdo, array $data) {
    // [修改] 增加对 order_no 的校验
    if (empty($data['order_no']) || empty($data['medical_record_id']) || empty($data['appointment_id']) || empty($data['patient_id']) || 
        empty($data['imaging_exam_item_id']) || !isset($data['price_at_order']) || !isset($data['ordered_by_doctor_id'])) {
        error_log("创建已开具检查项目失败：缺少必要字段(包括order_no)。传入数据: " . print_r($data, true));
        return false;
    }
    // [修改] SQL 语句增加 order_no 字段
    $sql = "INSERT INTO ordered_imaging_exams 
                (order_no, medical_record_id, appointment_id, patient_id, imaging_exam_item_id, price_at_order, ordered_by_doctor_id, status)
            VALUES 
                (:order_no, :medical_record_id, :appointment_id, :patient_id, :imaging_exam_item_id, :price_at_order, :ordered_by_doctor_id, :status)";
    try {
        $stmt = $pdo->prepare($sql);
        // [修改] 增加 order_no 的绑定
        $stmt->execute([
            ':order_no' => $data['order_no'],
            ':medical_record_id' => (int)$data['medical_record_id'],
            ':appointment_id' => (int)$data['appointment_id'],
            ':patient_id' => (int)$data['patient_id'],
            ':imaging_exam_item_id' => (int)$data['imaging_exam_item_id'],
            ':price_at_order' => (float)$data['price_at_order'],
            ':ordered_by_doctor_id' => (int)$data['ordered_by_doctor_id'],
            ':status' => 'pending'
        ]);
        $lastId = $pdo->lastInsertId();
        return ($lastId && $lastId !== "0") ? $lastId : false;
    } catch (PDOException $e) {
        error_log("创建已开具检查项目数据库操作失败 (Item ID: {$data['imaging_exam_item_id']}): " . $e->getMessage());
        return false;
    }
}

/**
 * 创建一个新的已开具处置项目记录。
 * [已修改] 新增对 order_no 字段的接收和保存。
 * @param PDO $pdo
 * @param array $data 包含处置项目数据的数组
 * @return string|false 新创建记录的ID，或失败时返回false
 */
function createOrderedDisposalItem(PDO $pdo, array $data): string|false {
    // [修改] 增加对 order_no 的校验
    if (empty($data['order_no']) || empty($data['medical_record_id']) || empty($data['appointment_id']) || empty($data['patient_id']) || 
        empty($data['disposal_item_id']) || !isset($data['price_at_order']) || 
        !isset($data['quantity']) || (int)$data['quantity'] <= 0 ||
        !isset($data['ordered_by_doctor_id'])) {
        error_log("创建已开具处置项目失败：缺少必要字段(包括order_no)或数量无效。传入数据: " . print_r($data, true));
        return false;
    }
    // [修改] SQL 语句增加 order_no 字段
    $sql = "INSERT INTO ordered_disposal_items 
                (order_no, medical_record_id, appointment_id, patient_id, disposal_item_id, price_at_order, quantity, notes, ordered_by_doctor_id, status)
            VALUES 
                (:order_no, :medical_record_id, :appointment_id, :patient_id, :disposal_item_id, :price_at_order, :quantity, :notes, :ordered_by_doctor_id, :status)";
    try {
        $stmt = $pdo->prepare($sql);
        // [修改] 增加 order_no 的绑定
        $stmt->execute([
            ':order_no' => $data['order_no'],
            ':medical_record_id' => (int)$data['medical_record_id'],
            ':appointment_id' => (int)$data['appointment_id'],
            ':patient_id' => (int)$data['patient_id'],
            ':disposal_item_id' => (int)$data['disposal_item_id'],
            ':price_at_order' => (float)$data['price_at_order'],
            ':quantity' => (int)$data['quantity'],
            ':notes' => isset($data['notes']) ? trim($data['notes']) : null,
            ':ordered_by_doctor_id' => (int)$data['ordered_by_doctor_id'],
            ':status' => 'pending'
        ]);
        $lastId = $pdo->lastInsertId();
        return ($lastId && $lastId !== "0") ? (string)$lastId : false;
    } catch (PDOException $e) {
        error_log("创建已开具处置项目数据库操作失败 (Item ID: {$data['disposal_item_id']}): " . $e->getMessage());
        return false;
    }
}

/**
 * 获取指定预约ID下的所有已开具检验单。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return array
 */
function getOrderedLabTestsForAppointment(PDO $pdo, int $appointmentId): array {
    try {
        $sql = "SELECT olt.*, lti.name as item_name, lti.unit, lti.reference_range 
                FROM ordered_lab_tests olt
                JOIN lab_test_items lti ON olt.lab_test_item_id = lti.id
                WHERE olt.appointment_id = ?
                ORDER BY olt.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$appointmentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取预约 {$appointmentId} 的已开具检验单失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 获取指定预约ID下的所有已开具检查单。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return array
 */
function getOrderedImagingExamsForAppointment(PDO $pdo, int $appointmentId): array {
    try {
        $sql = "SELECT oie.*, iei.name as item_name, iei.description as item_description, iec.name as category_name
                FROM ordered_imaging_exams oie
                JOIN imaging_exam_items iei ON oie.imaging_exam_item_id = iei.id
                LEFT JOIN imaging_exam_categories iec ON iei.category_id = iec.id 
                WHERE oie.appointment_id = ?
                ORDER BY oie.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$appointmentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取预约 {$appointmentId} 的已开具检查单失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 获取指定预约ID下的所有已开具处置项目。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return array
 */
function getOrderedDisposalItemsForAppointment(PDO $pdo, int $appointmentId): array {
    try {
        $sql = "SELECT odi.*, di.name as item_name, di.description as item_description
                FROM ordered_disposal_items odi
                JOIN disposal_items di ON odi.disposal_item_id = di.id
                WHERE odi.appointment_id = ?
                ORDER BY odi.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$appointmentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取预约 {$appointmentId} 的已开具处置项目失败: " . $e->getMessage());
        return [];
    }
}


/**
 * 删除一个指定的已开具检验单 (如果状态允许)。
 * @param PDO $pdo
 * @param int $orderedLabTestId
 * @return bool
 */
function deletePendingOrderedLabTest(PDO $pdo, int $orderedLabTestId): bool {
    try {
        $stmt = $pdo->prepare("DELETE FROM ordered_lab_tests WHERE id = ? AND status = 'pending'");
        $stmt->execute([$orderedLabTestId]);
        return $stmt->rowCount() > 0; 
    } catch (PDOException $e) {
        error_log("删除待收费检验单 (ID: {$orderedLabTestId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 删除一个指定的已开具检查单 (如果状态允许)。
 * @param PDO $pdo
 * @param int $orderedImagingExamId
 * @return bool
 */
function deletePendingOrderedImagingExam(PDO $pdo, int $orderedImagingExamId): bool {
    try {
        $stmt = $pdo->prepare("DELETE FROM ordered_imaging_exams WHERE id = ? AND status = 'pending'");
        $stmt->execute([$orderedImagingExamId]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log("删除待收费检查单 (ID: {$orderedImagingExamId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 删除一个指定的已开具处置项目 (如果状态允许)。
 * @param PDO $pdo
 * @param int $orderedDisposalItemId
 * @return bool
 */
function deletePendingOrderedDisposalItem(PDO $pdo, int $orderedDisposalItemId): bool {
    try {
        // 只允许删除状态为 'pending' (待收费) 的处置项目
        $stmt = $pdo->prepare("DELETE FROM ordered_disposal_items WHERE id = ? AND status = 'pending'");
        $stmt->execute([$orderedDisposalItemId]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log("删除待收费处置项目 (ID: {$orderedDisposalItemId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 根据状态获取检验申请单列表 (用于检验科工作台)。
 * @param PDO $pdo
 * @param array $statuses 状态数组，例如 ['awaiting_sample', 'sampled', 'processing']
 * @return array
 */
function getLabOrdersByStatus(PDO $pdo, array $statuses): array {
    if (empty($statuses)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($statuses), '?'));
    try {
        $sql = "SELECT 
                    olt.id as ordered_lab_test_id, 
                    olt.order_no,                       -- [关键修复] 查询检验单号
                    olt.status, 
                    olt.price_at_order,
                    olt.created_at as order_time, 
                    olt.result_text, 
                    olt.completed_at, 
                    a.full_outpatient_id,
                    p.name as patient_name,
                    p.gender as patient_gender,
                    p.age as patient_age,
                    lti.name as item_name,
                    u_ordered.full_name as ordered_by_doctor_name,
                    u_completed.full_name as completed_by_technician_name
                FROM ordered_lab_tests olt
                JOIN appointments a ON olt.appointment_id = a.id
                JOIN patients p ON olt.patient_id = p.id
                JOIN lab_test_items lti ON olt.lab_test_item_id = lti.id
                JOIN users u_ordered ON olt.ordered_by_doctor_id = u_ordered.id
                LEFT JOIN users u_completed ON olt.completed_by_user_id = u_completed.id
                WHERE olt.status IN ({$placeholders})
                ORDER BY olt.created_at ASC"; 
        $stmt = $pdo->prepare($sql);
        $stmt->execute($statuses);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("按状态获取检验单列表失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 更新已开具检验单的状态。
 * @param PDO $pdo
 * @param int $orderedLabTestId
 * @param string $newStatus
 * @param int|null $userId 操作员ID 
 * @return bool
 */
function updateOrderedLabTestStatus(PDO $pdo, int $orderedLabTestId, string $newStatus, ?int $userId = null): bool {
    // 状态机守卫：仅允许从合法的前置状态迁移（含对同一目标状态的幂等重试），
    // 防止未缴费(pending)/已退费(refunded)/已取消(cancelled)的单据被直接标记为执行中或已完成
    $allowed_transitions = [
        'sampled'    => ['awaiting_sample', 'sampled'],
        'processing' => ['sampled', 'processing'],
        'completed'  => ['sampled', 'processing', 'completed'],
    ];
    if (!isset($allowed_transitions[$newStatus])) {
        error_log("更新检验单状态被拒绝：不允许的目标状态 {$newStatus} (ID: {$orderedLabTestId})。");
        return false;
    }
    try {
        $set_clauses = ["status = :new_status"];
        $params = [':new_status' => $newStatus, ':id' => $orderedLabTestId];

        if ($newStatus === 'completed' && $userId !== null) {
            $set_clauses[] = "completed_at = CURRENT_TIMESTAMP";
            $set_clauses[] = "completed_by_user_id = :user_id";
            $params[':user_id'] = $userId;
        }

        $source_placeholders = [];
        foreach ($allowed_transitions[$newStatus] as $i => $source_status) {
            $source_placeholders[] = ":src_status_{$i}";
            $params[":src_status_{$i}"] = $source_status;
        }

        $sql = "UPDATE ordered_lab_tests SET " . implode(', ', $set_clauses)
             . " WHERE id = :id AND status IN (" . implode(', ', $source_placeholders) . ")";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($stmt->rowCount() > 0) {
            return true;
        }
        // MySQL 下重复设置同一状态可能返回 0 个变化行：读取当前状态判定是否已处于目标状态（幂等成功）
        $check_stmt = $pdo->prepare("SELECT status FROM ordered_lab_tests WHERE id = ?");
        $check_stmt->execute([$orderedLabTestId]);
        return $check_stmt->fetchColumn() === $newStatus;
    } catch (PDOException $e) {
        error_log("更新检验单 (ID: {$orderedLabTestId}) 状态为 {$newStatus} 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 获取单个已开具检验单的详细信息 (用于结果录入页面)。
 * @param PDO $pdo
 * @param int $orderedLabTestId
 * @return array|false
 */
function getOrderedLabTestDetailsById(PDO $pdo, int $orderedLabTestId) {
    try {
        $sql = "SELECT 
                    olt.*, 
                    lti.name as item_name, 
                    lti.unit as item_unit, 
                    lti.reference_range as item_reference_range,
                    p.name as patient_name,
                    p.gender as patient_gender,
                    p.age as patient_age,
                    a.full_outpatient_id
                FROM ordered_lab_tests olt
                JOIN lab_test_items lti ON olt.lab_test_item_id = lti.id
                JOIN patients p ON olt.patient_id = p.id
                JOIN appointments a ON olt.appointment_id = a.id
                WHERE olt.id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$orderedLabTestId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取检验单详情 (ID: {$orderedLabTestId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 保存检验结果并更新状态为已完成。
 * @param PDO $pdo
 * @param int $orderedLabTestId
 * @param string $resultText 结果文本
 * @param string|null $attachmentPath 附件路径 (可选)
 * @param int $completedByUserId 完成人ID
 * @return bool
 */
function saveLabTestResult(PDO $pdo, int $orderedLabTestId, string $resultText, ?string $attachmentPath, int $completedByUserId): bool {
    try {
        // 允许从 'sampled' 或 'processing' 或 'completed' (允许修改已完成的) 状态保存结果
        $sql = "UPDATE ordered_lab_tests 
                SET result_text = :result_text, 
                    result_attachment_path = :attachment_path, 
                    status = 'completed', 
                    completed_at = CURRENT_TIMESTAMP, 
                    completed_by_user_id = :completed_by_user_id 
                WHERE id = :id AND status IN ('sampled', 'processing', 'completed')"; 

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':result_text' => $resultText,
            ':attachment_path' => $attachmentPath,
            ':completed_by_user_id' => $completedByUserId,
            ':id' => $orderedLabTestId
        ]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log("保存检验结果 (ID: {$orderedLabTestId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 根据状态获取影像检查申请单列表 (用于影像科工作台)。
 * @param PDO $pdo
 * @param array $statuses 状态数组，例如 ['awaiting_exam', 'processing']
 * @return array
 */
function getImagingOrdersByStatus(PDO $pdo, array $statuses): array {
    if (empty($statuses)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($statuses), '?'));
    try {
        $sql = "SELECT 
                    oie.id as ordered_imaging_exam_id, 
                    oie.order_no,                       -- [关键修复] 查询检查单号
                    oie.status, 
                    oie.price_at_order,
                    oie.created_at as order_time, 
                    oie.report_text, 
                    oie.completed_at, 
                    a.full_outpatient_id,
                    p.name as patient_name,
                    p.gender as patient_gender,
                    p.age as patient_age,
                    iei.name as item_name,
                    u_ordered.full_name as ordered_by_doctor_name,
                    u_completed.full_name as completed_by_technician_name
                FROM ordered_imaging_exams oie
                JOIN appointments a ON oie.appointment_id = a.id
                JOIN patients p ON oie.patient_id = p.id
                JOIN imaging_exam_items iei ON oie.imaging_exam_item_id = iei.id
                JOIN users u_ordered ON oie.ordered_by_doctor_id = u_ordered.id
                LEFT JOIN users u_completed ON oie.completed_by_user_id = u_completed.id
                WHERE oie.status IN ({$placeholders})
                ORDER BY oie.created_at ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($statuses);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("按状态获取影像检查单列表失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 更新已开具检查单的状态。
 * @param PDO $pdo
 * @param int $orderedImagingExamId
 * @param string $newStatus
 * @param int|null $userId 操作员ID
 * @return bool
 */
function updateOrderedImagingExamStatus(PDO $pdo, int $orderedImagingExamId, string $newStatus, ?int $userId = null): bool {
    // 状态机守卫：仅允许从合法的前置状态迁移（含对同一目标状态的幂等重试），
    // 防止未缴费(pending)/已退费(refunded)/已取消(cancelled)的单据被直接标记为检查中或已完成
    $allowed_transitions = [
        'processing' => ['awaiting_exam', 'processing'],
        'completed'  => ['processing', 'completed'],
    ];
    if (!isset($allowed_transitions[$newStatus])) {
        error_log("更新检查单状态被拒绝：不允许的目标状态 {$newStatus} (ID: {$orderedImagingExamId})。");
        return false;
    }
    try {
        $set_clauses = ["status = :new_status"];
        $params = [':new_status' => $newStatus, ':id' => $orderedImagingExamId];

        if ($newStatus === 'completed' && $userId !== null) {
            $set_clauses[] = "completed_at = CURRENT_TIMESTAMP";
            $set_clauses[] = "completed_by_user_id = :user_id";
            $params[':user_id'] = $userId;
        }

        $source_placeholders = [];
        foreach ($allowed_transitions[$newStatus] as $i => $source_status) {
            $source_placeholders[] = ":src_status_{$i}";
            $params[":src_status_{$i}"] = $source_status;
        }

        $sql = "UPDATE ordered_imaging_exams SET " . implode(', ', $set_clauses)
             . " WHERE id = :id AND status IN (" . implode(', ', $source_placeholders) . ")";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($stmt->rowCount() > 0) {
            return true;
        }
        // MySQL 下重复设置同一状态可能返回 0 个变化行：读取当前状态判定是否已处于目标状态（幂等成功）
        $check_stmt = $pdo->prepare("SELECT status FROM ordered_imaging_exams WHERE id = ?");
        $check_stmt->execute([$orderedImagingExamId]);
        return $check_stmt->fetchColumn() === $newStatus;
    } catch (PDOException $e) {
        error_log("更新检查单 (ID: {$orderedImagingExamId}) 状态为 {$newStatus} 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 获取单个已开具检查单的详细信息 (用于报告录入页面)。
 * @param PDO $pdo
 * @param int $orderedImagingExamId
 * @return array|false
 */
function getOrderedImagingExamDetailsById(PDO $pdo, int $orderedImagingExamId) {
    try {
        $sql = "SELECT 
                    oie.*, 
                    iei.name as item_name, 
                    iei.description as item_description,
                    p.name as patient_name,
                    p.gender as patient_gender,
                    p.age as patient_age,
                    a.full_outpatient_id
                FROM ordered_imaging_exams oie
                JOIN imaging_exam_items iei ON oie.imaging_exam_item_id = iei.id
                JOIN patients p ON oie.patient_id = p.id
                JOIN appointments a ON oie.appointment_id = a.id
                WHERE oie.id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$orderedImagingExamId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取检查单详情 (ID: {$orderedImagingExamId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 保存检查报告并更新状态为已完成。
 * @param PDO $pdo
 * @param int $orderedImagingExamId
 * @param string $reportText 报告文本
 * @param string|null $attachmentPath 附件路径 (可选)
 * @param int $completedByUserId 完成人ID
 * @return bool
 */
function saveImagingExamReport(PDO $pdo, int $orderedImagingExamId, string $reportText, ?string $attachmentPath, int $completedByUserId): bool {
    try {
        // 允许从 'awaiting_exam', 'processing', 或 'completed' (允许修改已完成的) 状态保存报告
        $sql = "UPDATE ordered_imaging_exams 
                SET report_text = :report_text, 
                    image_attachment_path = :attachment_path, 
                    status = 'completed', 
                    completed_at = CURRENT_TIMESTAMP, 
                    completed_by_user_id = :completed_by_user_id 
                WHERE id = :id AND status IN ('awaiting_exam', 'processing', 'completed')"; 

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':report_text' => $reportText,
            ':attachment_path' => $attachmentPath,
            ':completed_by_user_id' => $completedByUserId,
            ':id' => $orderedImagingExamId
        ]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log("保存检查报告 (ID: {$orderedImagingExamId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 根据状态获取已开具处置项目列表 (用于护士站工作台)。
 * @param PDO $pdo
 * @param array $statuses 状态数组，例如 ['awaiting_execution']
 * @return array
 */
function getDisposalOrdersByStatus(PDO $pdo, array $statuses): array {
    if (empty($statuses)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($statuses), '?'));
    try {
        $sql = "SELECT 
                    odi.id as ordered_disposal_item_id, 
                    odi.order_no,                           -- [新增] 查询处置单号
                    odi.status, 
                    odi.price_at_order,
                    odi.quantity,
                    odi.notes as doctor_notes,
                    odi.created_at as order_time, 
                    odi.executed_at, 
                    odi.patient_id,      -- 确保选择 patient_id
                    odi.appointment_id,  -- 确保选择 appointment_id
                    a.full_outpatient_id,
                    p.name as patient_name,
                    p.gender as patient_gender,
                    p.age as patient_age,
                    di.name as item_name,
                    u_ordered.full_name as ordered_by_doctor_name,
                    u_executed.full_name as executed_by_nurse_name
                FROM ordered_disposal_items odi
                JOIN appointments a ON odi.appointment_id = a.id
                JOIN patients p ON odi.patient_id = p.id
                JOIN disposal_items di ON odi.disposal_item_id = di.id
                JOIN users u_ordered ON odi.ordered_by_doctor_id = u_ordered.id
                LEFT JOIN users u_executed ON odi.executed_by_nurse_id = u_executed.id
                WHERE odi.status IN ({$placeholders})
                ORDER BY odi.created_at ASC"; 
        $stmt = $pdo->prepare($sql);
        $stmt->execute($statuses);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("按状态获取处置项目列表失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 更新已开具处置项目的状态 (例如，护士执行后)。
 * @param PDO $pdo
 * @param int $orderedDisposalItemId
 * @param string $newStatus
 * @param int|null $nurseId 执行护士的ID
 * @return bool
 */
function updateOrderedDisposalItemStatus(PDO $pdo, int $orderedDisposalItemId, string $newStatus, ?int $nurseId = null): bool {
    $allowed_statuses = ['awaiting_execution', 'completed', 'cancelled']; 
    if (!in_array($newStatus, $allowed_statuses)) {
        error_log("更新处置项目状态为无效值: {$newStatus}");
        return false;
    }
    try {
        $set_clauses = ["status = :new_status"];
        $params = [':new_status' => $newStatus, ':id' => $orderedDisposalItemId];

        if ($newStatus === 'completed' && $nurseId !== null) {
            $set_clauses[] = "executed_at = CURRENT_TIMESTAMP";
            $set_clauses[] = "executed_by_nurse_id = :nurse_id";
            $params[':nurse_id'] = $nurseId;
        }
        
        $sql = "UPDATE ordered_disposal_items SET " . implode(', ', $set_clauses);
        // 确保只有状态为 'awaiting_execution' 的项目才能被更新为 'completed'
        if ($newStatus === 'completed') {
            $sql .= " WHERE id = :id AND status = 'awaiting_execution'";
        } else {
            $sql .= " WHERE id = :id"; // 其他状态更新可能不需要前置状态检查，或有不同检查
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log("更新处置项目 (ID: {$orderedDisposalItemId}) 状态为 {$newStatus} 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 获取单个已开具处置项目的详细信息。
 * @param PDO $pdo
 * @param int $orderedDisposalItemId
 * @return array|false
 */
function getOrderedDisposalItemDetailsById(PDO $pdo, int $orderedDisposalItemId) {
    try {
        $sql = "SELECT 
                    odi.*, 
                    di.name as item_name, 
                    di.description as item_description,
                    p.name as patient_name,
                    p.gender as patient_gender,
                    p.age as patient_age,
                    a.full_outpatient_id
                FROM ordered_disposal_items odi
                JOIN disposal_items di ON odi.disposal_item_id = di.id
                JOIN patients p ON odi.patient_id = p.id
                JOIN appointments a ON odi.appointment_id = a.id
                WHERE odi.id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$orderedDisposalItemId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取已开具处置项目详情 (ID: {$orderedDisposalItemId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 根据门诊号获取挂号信息
 * @param PDO $pdo
 * @param string $outpatientId
 * @return array|false
 */
function getAppointmentByOutpatientId(PDO $pdo, string $outpatientId) {
    try {
        $stmt = $pdo->prepare("SELECT a.*, p.name as patient_name, p.gender as patient_gender, p.age as patient_age, p.patient_uid, p.id_card_number, d.name as department_name 
                               FROM appointments a
                               JOIN patients p ON a.patient_id = p.id
                               JOIN departments d ON a.department_id = d.id
                               WHERE a.full_outpatient_id = ?");
        $stmt->execute([$outpatientId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据门诊号查询挂号信息失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 获取指定科室和状态的当日患者列表。
 * 现在 SELECT initial_department_name 和 initial_department_type 用于显示原始挂号科室
 * @param PDO $pdo
 * @param int $departmentId 当前医生选择的工作科室ID (用于筛选患者当前所在的科室)
 * @param array $statuses 要筛选的预约状态
 * @return array
 */
function getTodaysPatientsByDeptAndStatus(PDO $pdo, int $departmentId, array $statuses): array {
    if (empty($statuses)) {
        return [];
    }
    try {
        $status_placeholders = implode(',', array_fill(0, count($statuses), '?'));
        $today_date = date('Y-m-d');
        $driver_name = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $cast_type = ($driver_name === 'mysql') ? 'UNSIGNED' : 'INTEGER';
        $sql = "SELECT a.id as appointment_id, a.full_outpatient_id, a.appointment_date, 
                       a.created_at as registration_time, a.status as appointment_status, 
                       a.department_visit_sequence, 
                       a.initial_department_name, a.initial_department_type, -- 新增查询
                       p.id as patient_id, p.patient_uid, p.name as patient_name, p.age as patient_age, 
                       p.gender as patient_gender, p.id_card_number as patient_id_card
                       -- d.name AS current_department_name, -- 如果需要显示患者当前科室，可以加回来
                       -- d.type AS current_department_type
                FROM appointments a 
                JOIN patients p ON a.patient_id = p.id 
                -- JOIN departments d ON a.department_id = d.id -- 这个JOIN获取的是当前科室信息
                WHERE a.department_id = ? AND a.appointment_date = ? AND a.status IN ({$status_placeholders}) 
                ORDER BY CAST(a.department_visit_sequence AS {$cast_type}) ASC, a.created_at ASC";
        $params = array_merge([$departmentId, $today_date], $statuses);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取科室 {$departmentId} 特定状态患者列表失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 获取指定预约ID的详细信息，并关联患者和科室信息。
 * 确保查询并返回 initial_department_name 和 initial_department_type。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return array|false
 */
function getAppointmentDetailsByIdWithPatient(PDO $pdo, int $appointmentId) {
    try {
        $sql = "SELECT a.id as appointment_id, a.full_outpatient_id, a.status as appointment_status, 
                       a.payment_status, a.appointment_date, a.department_id, a.patient_id,
                       a.created_at, a.registration_fee_at_order, a.department_visit_sequence, 
                       a.initial_department_name, a.initial_department_type, -- 确保这些字段被查询
                       p.name as patient_name, p.age as patient_age, p.gender as patient_gender, 
                       p.id_card_number, p.phone_number, p.address, p.patient_uid, p.date_of_birth, p.ethnicity, p.fee_category, p.occupation, p.marital_status,
                       d.name as department_name, -- 这是当前科室名称
                       d.type as department_type   -- 这是当前科室类型
                FROM appointments a 
                JOIN patients p ON a.patient_id = p.id 
                JOIN departments d ON a.department_id = d.id 
                WHERE a.id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$appointmentId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("获取预约详情 (ID: {$appointmentId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 更新预约状态。
 * @param PDO $pdo
 * @param int $appointmentId
 * @param string $newStatus
 * @return bool
 */
function updateAppointmentStatus(PDO $pdo, int $appointmentId, string $newStatus): bool {
    $allowed_statuses = ['pending_payment', 'awaiting_consultation', 'in_consultation', 'consultation_completed', 'treatment_completed', 'cancelled', 'refund_requested', 'refunded'];
    if (!in_array($newStatus, $allowed_statuses)) {
        error_log("尝试更新预约状态为无效值: {$newStatus}");
        return false;
    }
    try {
        $stmt = $pdo->prepare("UPDATE appointments SET status = ? WHERE id = ?");
        $stmt->execute([$newStatus, $appointmentId]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log("更新预约 (ID: {$appointmentId}) 状态为 {$newStatus} 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 将指定的预约转到新的科室。
 * @param PDO $pdo
 * @param int $appointmentId 要转科的预约ID。
 * @param int $newDepartmentId 新的科室ID。
 * @param int $transferByUserId 执行转科操作的医生ID。
 * @return bool 成功返回true，失败返回false。
 */
function transferAppointmentDepartment(PDO $pdo, int $appointmentId, int $newDepartmentId, int $transferByUserId): bool {
    try {
        // 1. 获取当前预约信息，确保它存在且状态允许转科
        $currentAppointment = getAppointmentDetailsByIdWithPatient($pdo, $appointmentId);
        if (!$currentAppointment) {
            error_log("转科失败：找不到预约ID {$appointmentId}。");
            return false;
        }
        if ($currentAppointment['department_id'] == $newDepartmentId) {
            error_log("转科失败：不能转到当前相同的科室 (预约ID {$appointmentId}, 科室ID {$newDepartmentId})。");
            return false; // 不能转到相同科室
        }
        // 允许转科的状态：例如 'awaiting_consultation', 'in_consultation'
        // 如果是 'consultation_completed', 'cancelled', 'refunded' 则不应允许转科
        $allowed_transfer_statuses = ['awaiting_consultation', 'in_consultation'];
        if (!in_array($currentAppointment['appointment_status'], $allowed_transfer_statuses)) {
            error_log("转科失败：预约ID {$appointmentId} 当前状态 ({$currentAppointment['appointment_status']}) 不允许转科。");
            return false;
        }

        // 2. 更新预约记录的科室ID和状态
        // 转科后，状态通常应重置为 'awaiting_consultation' 以便新科室医生接诊
        // 也可以考虑添加一个字段记录原始科室ID和转科医生ID、转科时间等，作为转科日志（本次简化，不加）
        $new_status = 'awaiting_consultation'; 
        // 如果原先是 'in_consultation'，转科后医生也应该从 'awaiting_consultation' 开始
        
        $sql = "UPDATE appointments 
                SET department_id = :new_department_id, 
                    status = :new_status,
                    doctor_id = NULL, -- 清除原接诊医生，让新科室重新分配或医生自行接诊
                    updated_at = CURRENT_TIMESTAMP 
                    -- 可以考虑添加字段: original_department_id, transferred_by_user_id, transferred_at
                WHERE id = :appointment_id";
        
        $stmt = $pdo->prepare($sql);
        $success = $stmt->execute([
            ':new_department_id' => $newDepartmentId,
            ':new_status' => $new_status,
            ':appointment_id' => $appointmentId
        ]);
        
        if ($success && $stmt->rowCount() > 0) {
            // 可选：记录转科日志到单独的表或系统日志
            error_log("预约ID {$appointmentId} 已由用户ID {$transferByUserId} 从科室ID {$currentAppointment['department_id']} 转至科室ID {$newDepartmentId}。");
            return true;
        } else {
            error_log("转科更新数据库失败 (预约ID {$appointmentId})。");
            return false;
        }

    } catch (PDOException $e) {
        error_log("转科操作数据库错误 (预约ID {$appointmentId}): " . $e->getMessage());
        return false;
    }
}


/**
 * 搜索挂号记录。
 * 现在会返回 initial_department_name 和 initial_department_type。
 * @param PDO $pdo
 * @param string $date
 * @param string $query
 * @return array
 */
function searchAppointments(PDO $pdo, string $date, string $query = ''): array {
    try {
        $sql = "SELECT a.id, a.full_outpatient_id, a.status, a.payment_status, a.created_at, 
                       a.initial_department_name, a.initial_department_type, -- 新增查询首次挂号科室信息
                       p.id as patient_id, p.patient_uid, p.name as patient_name, p.gender as patient_gender, p.age as patient_age
                       -- d.name as current_department_name -- 如果需要当前科室名称，可以取消注释这个JOIN
                FROM appointments a 
                JOIN patients p ON a.patient_id = p.id 
                -- LEFT JOIN departments d ON a.department_id = d.id -- 获取当前科室信息（如果需要）
                WHERE a.appointment_date = :app_date";
        $params = [':app_date' => $date];
        if (!empty($query)) {
            $sql .= " AND (p.name LIKE :query OR a.full_outpatient_id LIKE :query OR p.id_card_number LIKE :query OR p.patient_uid LIKE :query)";
            $params[':query'] = '%' . $query . '%';
        }
        $sql .= " ORDER BY a.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("搜索挂号记录失败 (日期: {$date}, 查询: {$query}): " . $e->getMessage());
        return [];
    }
} 

function cancelAppointment(PDO $pdo, int $appointmentId): bool {
    try {
        $stmt_check = $pdo->prepare("SELECT status, payment_status FROM appointments WHERE id = ?");
        $stmt_check->execute([$appointmentId]);
        $current_appt = $stmt_check->fetch(PDO::FETCH_ASSOC);
        if (!$current_appt) return false; 
        if ($current_appt['status'] === 'pending_payment' || $current_appt['status'] === 'awaiting_consultation') {
            // 条件更新：防止并发/重复请求下重复取消
            $stmt = $pdo->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = ? AND status IN ('pending_payment', 'awaiting_consultation')");
            $stmt->execute([$appointmentId]);
            return $stmt->rowCount() > 0;
        }
        return false;
    } catch (PDOException $e) {
        error_log("取消挂号 (ID: {$appointmentId}) 失败: " . $e->getMessage());
        return false;
    }
}
function processRefundForAppointment(PDO $pdo, int $appointmentId, int $refundedByUserId): bool {
    try {
        $stmt_check = $pdo->prepare("SELECT status, payment_status FROM appointments WHERE id = ?");
        $stmt_check->execute([$appointmentId]);
        $current_appt = $stmt_check->fetch(PDO::FETCH_ASSOC);
        if (!$current_appt) return false;
        if ($current_appt['payment_status'] === 'paid' && 
            ($current_appt['status'] === 'cancelled' || $current_appt['status'] === 'awaiting_consultation') ) {
            // 条件更新（含前置状态）：防止并发/重复退费
            $stmt = $pdo->prepare("UPDATE appointments 
                                   SET payment_status = 'refunded', 
                                       status = 'refunded', 
                                       refunded_at = CURRENT_TIMESTAMP, 
                                       refunded_by_user_id = ? 
                                   WHERE id = ? AND payment_status = 'paid' AND status IN ('cancelled', 'awaiting_consultation')");
            $stmt->execute([$refundedByUserId, $appointmentId]);
            return $stmt->rowCount() > 0;
        }
        error_log("尝试为预约ID {$appointmentId} 退费失败：当前状态 (status: {$current_appt['status']}, payment_status: {$current_appt['payment_status']}) 不允许退费。");
        return false;
    } catch (PDOException $e) {
        error_log("处理退费 (预约ID: {$appointmentId}) 失败: " . $e->getMessage());
        return false;
    }
}
?>
