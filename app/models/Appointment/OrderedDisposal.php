<?php
// 文件路径: app/models/Appointment/OrderedDisposal.php
// 描述: 处置医嘱全生命周期（自 Appointment.php 拆分，对外函数接口保持不变）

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
