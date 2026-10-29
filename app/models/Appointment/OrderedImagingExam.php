<?php
// 文件路径: app/models/Appointment/OrderedImagingExam.php
// 描述: 检查医嘱全生命周期（自 Appointment.php 拆分，对外函数接口保持不变）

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
