<?php
// 文件路径: app/models/Appointment.php
// 描述: 挂号/就诊记录模型 (版本6 - 添加获取待缴费项目和标记项目已支付的逻辑)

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
 * 创建新的挂号记录。
 * @param PDO $pdo
 * @param array $appointmentData (patient_id, department_id, registered_by_user_id)
 * @return array|false
 */
function createAppointment(PDO $pdo, array $appointmentData) {
    if (empty($appointmentData['patient_id']) || empty($appointmentData['department_id']) || !isset($appointmentData['registered_by_user_id'])) {
        error_log("创建挂号记录失败：缺少必要字段。");
        return false;
    }
    try {
        $full_outpatient_id = generateNewOutpatientId($pdo);
        $outpatient_id_prefix = substr($full_outpatient_id, 0, 6);
        $outpatient_id_sequence = (int)substr($full_outpatient_id, 6);
        $appointment_date = date('Y-m-d');

        // 假设挂号费也在此处定义或从设置获取，如果挂号本身需要收费
        // define('REGISTRATION_FEE', 10.00); // 示例挂号费

        $sql = "INSERT INTO appointments 
                    (patient_id, department_id, appointment_date, outpatient_id_prefix, outpatient_id_sequence, full_outpatient_id, registered_by_user_id, status, payment_status)
                VALUES 
                    (:patient_id, :department_id, :appointment_date, :outpatient_id_prefix, :outpatient_id_sequence, :full_outpatient_id, :registered_by_user_id, :status, :payment_status)";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':patient_id' => (int)$appointmentData['patient_id'],
            ':department_id' => (int)$appointmentData['department_id'],
            ':appointment_date' => $appointment_date,
            ':outpatient_id_prefix' => $outpatient_id_prefix,
            ':outpatient_id_sequence' => $outpatient_id_sequence,
            ':full_outpatient_id' => $full_outpatient_id,
            ':registered_by_user_id' => (int)$appointmentData['registered_by_user_id'],
            ':status' => 'pending_payment', 
            ':payment_status' => 'pending'
        ]);
        $lastId = $pdo->lastInsertId();
        if ($lastId && $lastId !== "0") {
            return [
                'id' => $lastId,
                'full_outpatient_id' => $full_outpatient_id,
                'patient_id' => $appointmentData['patient_id'],
                'department_id' => $appointmentData['department_id'],
                'status' => 'pending_payment',
                'payment_status' => 'pending'
                // 'registration_fee' => REGISTRATION_FEE // 如果有挂号费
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
                                   payment_status = 'paid', -- 标记挂号费已付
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
 * 获取指定预约ID下的所有待缴费项目。
 * 包括挂号费（如果尚未支付）以及医生开具的未支付的检验和检查项目。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return array 返回待缴费项目列表，每个项目包含 type, name, quantity, price, item_ordered_id (对应各ordered表中的ID)
 */
function getPendingBillableItemsForAppointment(PDO $pdo, int $appointmentId): array {
    $billableItems = [];

    // 1. 检查挂号费本身是否需要支付 (如果 appointments.payment_status 仍为 'pending')
    $apptStmt = $pdo->prepare("SELECT payment_status, full_outpatient_id FROM appointments WHERE id = ?");
    $apptStmt->execute([$appointmentId]);
    $appointment = $apptStmt->fetch(PDO::FETCH_ASSOC);

    if ($appointment && $appointment['payment_status'] === 'pending') {
        // 假设挂号费是一个固定值或从配置/科室获取
        // 为简化，我们先设定一个固定的挂号费，例如10元
        // 在实际应用中，这个费用可能需要更灵活的管理方式
        define('DEFAULT_REGISTRATION_FEE', 10.00); // 示例挂号费
        $billableItems[] = [
            'item_type' => 'registration',
            'item_name' => '挂号费 (门诊号: ' . htmlspecialchars($appointment['full_outpatient_id']) . ')',
            'quantity' => 1,
            'price' => DEFAULT_REGISTRATION_FEE,
            'item_ordered_id' => $appointmentId, // 用预约ID作为挂号费项目的ID
            'item_table_pk_name' => 'id' // 指示这是 appointments 表的ID
        ];
    }

    // 2. 查询已开具但尚未支付的检验项目
    // 我们假设 ordered_lab_tests 的 status='pending' 表示待执行且待收费
    $labSql = "SELECT olt.id, olt.price_at_order, lti.name 
               FROM ordered_lab_tests olt
               JOIN lab_test_items lti ON olt.lab_test_item_id = lti.id
               WHERE olt.appointment_id = ? AND olt.status = 'pending'"; // 假设'pending'状态表示待收费
    $labStmt = $pdo->prepare($labSql);
    $labStmt->execute([$appointmentId]);
    while ($labItem = $labStmt->fetch(PDO::FETCH_ASSOC)) {
        $billableItems[] = [
            'item_type' => 'lab_test',
            'item_name' => htmlspecialchars($labItem['name']),
            'quantity' => 1,
            'price' => (float)$labItem['price_at_order'],
            'item_ordered_id' => $labItem['id'], // ordered_lab_tests 表的ID
            'item_table_pk_name' => 'id' // 指示这是 ordered_lab_tests 表的ID
        ];
    }

    // 3. 查询已开具但尚未支付的检查项目
    // 假设 ordered_imaging_exams 的 status='pending' 表示待执行且待收费
    $imgSql = "SELECT oie.id, oie.price_at_order, iei.name 
               FROM ordered_imaging_exams oie
               JOIN imaging_exam_items iei ON oie.imaging_exam_item_id = iei.id
               WHERE oie.appointment_id = ? AND oie.status = 'pending'"; // 假设'pending'状态表示待收费
    $imgStmt = $pdo->prepare($imgSql);
    $imgStmt->execute([$appointmentId]);
    while ($imgItem = $imgStmt->fetch(PDO::FETCH_ASSOC)) {
        $billableItems[] = [
            'item_type' => 'imaging_exam',
            'item_name' => htmlspecialchars($imgItem['name']),
            'quantity' => 1,
            'price' => (float)$imgItem['price_at_order'],
            'item_ordered_id' => $imgItem['id'], // ordered_imaging_exams 表的ID
            'item_table_pk_name' => 'id' // 指示这是 ordered_imaging_exams 表的ID
        ];
    }

    // 4. (未来) 查询已开具但尚未支付的药品费用
    // 这需要 drugs 表和 prescription_details 表 (包含药品、数量、单价等)

    return $billableItems;
}

/**
 * 标记一组已开具的项目为已支付，并更新其状态。
 * @param PDO $pdo
 * @param array $paidItems 包含已支付项目信息的数组，每个元素应有 'item_type', 'item_ordered_id'
 * @param int $appointmentId 当前操作的预约ID，用于更新主预约的支付状态（如果所有项目都付清了）
 * @return bool
 */
function markOrderedItemsAsPaid(PDO $pdo, array $paidItems, int $appointmentId): bool {
    if (empty($paidItems)) return true; // 没有项目需要标记

    $pdo->beginTransaction();
    try {
        foreach ($paidItems as $item) {
            if (!isset($item['item_type']) || !isset($item['item_ordered_id'])) continue;

            $itemId = (int)$item['item_ordered_id'];
            
            if ($item['item_type'] === 'registration') {
                // 挂号费的支付确认由 confirmAppointmentPayment 单独处理，这里不再重复
                // 但如果所有项目都支付了，可能需要更新 appointments.payment_status 为 'paid_all' 或类似
                // 这里我们假设 confirmAppointmentPayment 已经处理了挂号费本身的支付状态
                // 如果 getPendingBillableItemsForAppointment 返回了挂号费，说明它未付
                // 那么这里应该调用 confirmAppointmentPayment
                if (function_exists('confirmAppointmentPayment')) {
                    confirmAppointmentPayment($pdo, $itemId); // $itemId 此时是 appointmentId
                }
            } elseif ($item['item_type'] === 'lab_test') {
                // 更新 ordered_lab_tests 状态，例如从 'pending' (待收费/待执行) 改为 'sampled' (已收费,待采样/执行) 或 'pending_sample'
                $stmt = $pdo->prepare("UPDATE ordered_lab_tests SET status = 'sampled' WHERE id = ? AND status = 'pending'");
                $stmt->execute([$itemId]);
            } elseif ($item['item_type'] === 'imaging_exam') {
                // 更新 ordered_imaging_exams 状态
                $stmt = $pdo->prepare("UPDATE ordered_imaging_exams SET status = 'pending_exam' WHERE id = ? AND status = 'pending'"); // 假设 'pending_exam' 是已付费待检查
                $stmt->execute([$itemId]);
            }
            // 后续添加药品处方的状态更新
        }

        // 检查此预约下是否还有其他未支付的项目，如果没有，则可以更新主预约的 payment_status
        // 这是一个简化逻辑，实际可能更复杂
        $remainingPendingItems = getPendingBillableItemsForAppointment($pdo, $appointmentId);
        // 注意：getPendingBillableItemsForAppointment 自身会检查 appointments.payment_status
        // 如果挂号费本身是唯一的待支付项，且在此次支付中被处理，则 remainingPendingItems 会变空
        
        $all_items_paid_for_this_appointment = true;
        // 重新获取挂号记录的支付状态
        $apptStmt = $pdo->prepare("SELECT payment_status FROM appointments WHERE id = ?");
        $apptStmt->execute([$appointmentId]);
        $currentAppointment = $apptStmt->fetch(PDO::FETCH_ASSOC);

        if ($currentAppointment && $currentAppointment['payment_status'] === 'pending') {
            // 如果挂号费本身还在pending，说明本次支付没有包含它，或者它不是通过这个函数处理的
            $all_items_paid_for_this_appointment = false;
        }
        
        // 检查是否有其他未支付的医嘱项目
        // 这个逻辑需要小心，因为 getPendingBillableItemsForAppointment 可能会再次返回刚被标记为支付的项目（如果状态更新有延迟或逻辑不匹配）
        // 一个更稳妥的方法是，如果本次支付成功，且没有其他错误，则认为与本次支付相关的项目已清。
        // 主预约的 payment_status 的最终确认可能需要更复杂的逻辑，例如在所有开单都完成后。
        // 暂时，我们只更新单个项目的状态。

        $pdo->commit();
        return true;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("标记项目为已支付时发生错误: " . $e->getMessage());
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
        $stmt = $pdo->prepare("SELECT a.*, p.name as patient_name, p.gender as patient_gender, p.age as patient_age, d.name as department_name 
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
 * 获取指定科室下特定状态的当天患者列表。
 * @param PDO $pdo
 * @param int $departmentId
 * @param array $statuses 要查询的预约状态数组
 * @return array
 */
function getTodaysPatientsByDeptAndStatus(PDO $pdo, int $departmentId, array $statuses): array {
    if (empty($statuses)) {
        return [];
    }
    try {
        $status_placeholders = implode(',', array_fill(0, count($statuses), '?'));
        $today_date = date('Y-m-d');

        $sql = "SELECT 
                    a.id as appointment_id, 
                    a.full_outpatient_id,
                    a.appointment_date,
                    a.created_at as registration_time,
                    a.status as appointment_status, 
                    p.id as patient_id,
                    p.name as patient_name,
                    p.age as patient_age,
                    p.gender as patient_gender,
                    p.id_card_number as patient_id_card
                FROM appointments a
                JOIN patients p ON a.patient_id = p.id
                WHERE a.department_id = ?
                  AND a.appointment_date = ? 
                  AND a.status IN ({$status_placeholders})
                ORDER BY CASE a.status 
                            WHEN 'in_consultation' THEN 1
                            WHEN 'awaiting_consultation' THEN 2
                            WHEN 'consultation_completed' THEN 3
                            ELSE 4 
                         END, a.created_at ASC"; 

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
 * 根据预约ID获取预约详细信息，并包含患者信息。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return array|false
 */
function getAppointmentDetailsByIdWithPatient(PDO $pdo, int $appointmentId) {
    try {
        $sql = "SELECT 
                    a.id as appointment_id, 
                    a.full_outpatient_id,
                    a.status as appointment_status,
                    a.payment_status,
                    a.appointment_date,
                    a.department_id,
                    a.patient_id,
                    p.name as patient_name, 
                    p.age as patient_age, 
                    p.gender as patient_gender,
                    p.id_card_number,
                    p.phone_number,
                    p.address,
                    d.name as department_name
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


// ... (searchAppointments, cancelAppointment, processRefundForAppointment 函数保持不变) ...
function searchAppointments(PDO $pdo, string $date, string $query = ''): array {
    try {
        $sql = "SELECT 
                    a.id, a.full_outpatient_id, a.status, a.payment_status, a.created_at,
                    p.name as patient_name, p.gender as patient_gender, p.age as patient_age,
                    d.name as department_name
                FROM appointments a
                JOIN patients p ON a.patient_id = p.id
                JOIN departments d ON a.department_id = d.id
                WHERE a.appointment_date = :app_date";
        
        $params = [':app_date' => $date];

        if (!empty($query)) {
            $sql .= " AND (p.name LIKE :query OR a.full_outpatient_id LIKE :query OR p.id_card_number LIKE :query)";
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
            $new_status = 'cancelled';
            $stmt = $pdo->prepare("UPDATE appointments SET status = ? WHERE id = ?");
            $stmt->execute([$new_status, $appointmentId]);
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
            $stmt = $pdo->prepare("UPDATE appointments 
                                   SET payment_status = 'refunded', 
                                       status = 'refunded', 
                                       refunded_at = CURRENT_TIMESTAMP, 
                                       refunded_by_user_id = ? 
                                   WHERE id = ?");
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
