<?php
// 文件路径: app/models/Appointment.php
// 描述: 挂号/就诊记录模型

/**
 * 生成新的门诊号。
 * 门诊号规则: YYMMDDXXXX (年2位+月2位+日2位+当日流水号4位)
 * @param PDO $pdo
 * @return string 返回生成的完整门诊号。
 * @throws Exception 如果无法生成序列号。
 */
function generateNewOutpatientId(PDO $pdo): string {
    $today_prefix = date('ymd'); // 例如: 250520 for 2025-05-20

    // 查询当天已有的最大流水号
    $stmt = $pdo->prepare("SELECT MAX(outpatient_id_sequence) FROM appointments WHERE outpatient_id_prefix = ?");
    $stmt->execute([$today_prefix]);
    $max_sequence = $stmt->fetchColumn();

    $new_sequence = ($max_sequence === null) ? 1 : (int)$max_sequence + 1;

    if ($new_sequence > 9999) {
        // 当日流水号超出4位，实际应用中需要有预警或处理机制
        error_log("警告：当日门诊流水号已超过9999！前缀: " . $today_prefix);
        // 可以选择抛出异常，或者采用其他编码方式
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
        $appointment_date = date('Y-m-d'); // 当前日期为挂号日期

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
            ':status' => 'pending_payment', // 初始状态：等待缴费
        ]);

        $lastId = $pdo->lastInsertId();
        if ($lastId && $lastId !== "0") {
            return [
                'id' => $lastId,
                'full_outpatient_id' => $full_outpatient_id,
                'patient_id' => $appointmentData['patient_id'],
                'department_id' => $appointmentData['department_id'],
                'status' => 'pending_payment'
            ];
        }
        return false;

    } catch (Exception $e) { // 包括 generateNewOutpatientId 可能抛出的异常
        error_log("创建挂号记录数据库操作失败: " . $e->getMessage());
        // 如果是唯一约束冲突 (full_outpatient_id)，理论上 generateNewOutpatientId 应该避免
        // 但以防万一，可以检查 $e->getCode()
        if ($e->getCode() == 23000 && str_contains(strtolower($e->getMessage()), 'unique constraint failed: appointments.full_outpatient_id')) {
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
        // 只能从未缴费状态更新为等待就诊
        $stmt = $pdo->prepare("UPDATE appointments 
                               SET status = 'awaiting_consultation', payment_confirmed_at = CURRENT_TIMESTAMP 
                               WHERE id = ? AND status = 'pending_payment'");
        $stmt->execute([$appointmentId]);
        return $stmt->rowCount() > 0; // 如果有行被更新，则返回true
    } catch (PDOException $e) {
        error_log("确认预约缴费失败 (ID: {$appointmentId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 根据门诊号获取挂号信息 (可选，后续可能用到)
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

?>
