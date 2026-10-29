<?php
// 文件路径: app/models/Appointment/OrderedLabTest.php
// 描述: 检验医嘱全生命周期（自 Appointment.php 拆分，对外函数接口保持不变）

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
