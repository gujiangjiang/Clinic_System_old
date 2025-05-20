<?php
// 文件路径: app/models/Appointment.php
// 描述: 挂号/就诊记录模型 (版本3 - 添加搜索、取消、退费功能)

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
            ':payment_status' => 'pending' // 初始支付状态也为 pending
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
 * 确认预约已缴费。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return bool
 */
function confirmAppointmentPayment(PDO $pdo, int $appointmentId): bool {
    try {
        // 只能从未缴费状态更新为等待就诊，同时更新支付状态为已支付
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
 * 获取指定科室下等待就诊的患者列表。
 * @param PDO $pdo
 * @param int $departmentId
 * @return array
 */
function getPatientsAwaitingConsultationByDept(PDO $pdo, int $departmentId): array {
    try {
        $sql = "SELECT 
                    a.id as appointment_id, 
                    a.full_outpatient_id,
                    a.appointment_date,
                    a.created_at as registration_time,
                    p.id as patient_id,
                    p.name as patient_name,
                    p.age as patient_age,
                    p.gender as patient_gender,
                    p.id_card_number as patient_id_card
                FROM appointments a
                JOIN patients p ON a.patient_id = p.id
                WHERE a.department_id = :department_id 
                  AND a.status = 'awaiting_consultation'
                ORDER BY a.created_at ASC"; 
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':department_id' => $departmentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取科室 {$departmentId} 待就诊患者列表失败: " . $e->getMessage());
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
                    a.*, 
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
 * 根据条件搜索挂号记录。
 * @param PDO $pdo
 * @param string $date (YYYY-MM-DD)
 * @param string $query (可选) 姓名、门诊号或身份证号的部分或全部
 * @return array
 */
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
        $sql .= " ORDER BY a.created_at DESC"; // 按创建时间降序

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("搜索挂号记录失败 (日期: {$date}, 查询: {$query}): " . $e->getMessage());
        return [];
    }
}

/**
 * 取消一个挂号预约。
 * 只有在特定状态下（如 pending_payment, awaiting_consultation）才允许取消。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return bool
 */
function cancelAppointment(PDO $pdo, int $appointmentId): bool {
    try {
        // 检查当前状态是否允许取消
        $stmt_check = $pdo->prepare("SELECT status, payment_status FROM appointments WHERE id = ?");
        $stmt_check->execute([$appointmentId]);
        $current_appt = $stmt_check->fetch(PDO::FETCH_ASSOC);

        if (!$current_appt) return false; // 预约不存在

        // 允许取消的条件：未付款，或已付款但未开始就诊
        if ($current_appt['status'] === 'pending_payment' || $current_appt['status'] === 'awaiting_consultation') {
            $new_status = 'cancelled';
            // 如果已付款，取消后支付状态可以变为 'refund_requested' 或直接 'refunded' (取决于业务流程)
            // 这里我们先简单地只改就诊状态，退费是独立操作
            // $new_payment_status = ($current_appt['payment_status'] === 'paid') ? 'refund_requested' : $current_appt['payment_status'];

            $stmt = $pdo->prepare("UPDATE appointments SET status = ? WHERE id = ?");
            $stmt->execute([$new_status, $appointmentId]);
            return $stmt->rowCount() > 0;
        }
        return false; // 不允许取消的状态
    } catch (PDOException $e) {
        error_log("取消挂号 (ID: {$appointmentId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 处理挂号退费。
 * 只有已支付且状态为已取消或某些特定情况下允许退费。
 * @param PDO $pdo
 * @param int $appointmentId
 * @param int $refundedByUserId 操作员ID
 * @return bool
 */
function processRefundForAppointment(PDO $pdo, int $appointmentId, int $refundedByUserId): bool {
    try {
        $stmt_check = $pdo->prepare("SELECT status, payment_status FROM appointments WHERE id = ?");
        $stmt_check->execute([$appointmentId]);
        $current_appt = $stmt_check->fetch(PDO::FETCH_ASSOC);

        if (!$current_appt) return false;

        // 允许退费的条件：已支付，并且就诊状态是 'cancelled' 或 'awaiting_consultation' (如果业务允许未就诊直接退)
        // 并且支付状态不是 'refunded' 或 'refund_requested' (避免重复退费)
        if ($current_appt['payment_status'] === 'paid' && 
            ($current_appt['status'] === 'cancelled' || $current_appt['status'] === 'awaiting_consultation') ) {
            
            $stmt = $pdo->prepare("UPDATE appointments 
                                   SET payment_status = 'refunded', 
                                       status = 'refunded', -- 同时更新就诊状态为已退费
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
