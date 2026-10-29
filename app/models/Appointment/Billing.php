<?php
// 文件路径: app/models/Appointment/Billing.php
// 描述: 账单聚合、批量收费与退费（自 Appointment.php 拆分，对外函数接口保持不变）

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
            require_once __DIR__ . '/../Prescription.php'; 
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
        require_once __DIR__ . '/../Prescription.php';
    }
    if (!function_exists('increaseDrugStock')) {
        require_once __DIR__ . '/../Drug.php';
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
