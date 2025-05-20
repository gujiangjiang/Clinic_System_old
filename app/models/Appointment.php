<?php
// 文件路径: app/models/Appointment.php
// 描述: 挂号/就诊记录模型 (版本2 - 添加获取待就诊患者列表函数)

/**
 * 生成新的门诊号。
 * 门诊号规则: YYMMDDXXXX (年2位+月2位+日2位+当日流水号4位)
 * @param PDO $pdo
 * @return string 返回生成的完整门诊号。
 * @throws Exception 如果无法生成序列号。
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
 * @return array|false 返回包含新挂号信息的数组 (包括门诊号)，或在失败时返回false。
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
                    (patient_id, department_id, appointment_date, outpatient_id_prefix, outpatient_id_sequence, full_outpatient_id, registered_by_user_id, status)
                VALUES 
                    (:patient_id, :department_id, :appointment_date, :outpatient_id_prefix, :outpatient_id_sequence, :full_outpatient_id, :registered_by_user_id, :status)";
        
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
        ]);

        $lastId = $pdo->lastInsertId();
        if ($lastId && $lastId !== "0") {
            // 返回一些关键信息，包括预约ID和门诊号，方便控制器后续使用
            return [
                'id' => $lastId,
                'full_outpatient_id' => $full_outpatient_id,
                'patient_id' => $appointmentData['patient_id'],
                'department_id' => $appointmentData['department_id'],
                'status' => 'pending_payment'
            ];
        }
        return false;

    } catch (Exception $e) { 
        error_log("创建挂号记录数据库操作失败: " . $e->getMessage());
        if ($e->getCode() == 23000 && (strpos(strtolower($e->getMessage()), 'unique constraint failed: appointments.full_outpatient_id') !== false)) {
             error_log("创建挂号记录失败：生成的门诊号 " . ($full_outpatient_id ?? '') . " 已存在，这不应该发生。");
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
        $stmt = $pdo->prepare("UPDATE appointments 
                               SET status = 'awaiting_consultation', payment_confirmed_at = CURRENT_TIMESTAMP 
                               WHERE id = ? AND status = 'pending_payment'");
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
        $stmt = $pdo->prepare("SELECT a.*, p.name as patient_name, p.gender, p.age, d.name as department_name 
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
 * 获取指定科室下等待就诊 (awaiting_consultation) 的患者列表。
 * @param PDO $pdo
 * @param int $departmentId
 * @return array 返回患者列表，包含挂号信息和患者基本信息。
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
                ORDER BY a.created_at ASC"; // 按挂号时间升序排列，先挂号的先显示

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
    // 可以添加对 $newStatus 的合法性校验
    $allowed_statuses = ['pending_payment', 'awaiting_consultation', 'in_consultation', 'consultation_completed', 'treatment_completed', 'cancelled'];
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

?>
