<?php
// 文件路径: app/models/MedicalRecord.php
// 描述: 病历模型 (版本2 - 修正新建病历时的默认医生签名)

/**
 * 根据预约ID获取或创建一条病历记录。
 * 如果已存在，则返回现有记录；如果不存在，则为该预约创建一个新的空病历记录。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $appointmentId 预约ID。
 * @param int $patientId 患者ID。
 * @param int $doctorId 当前医生ID。
 * @return array|false 返回病历记录数组，或在失败时返回false。
 */
function getOrCreateMedicalRecordByAppointmentId(PDO $pdo, int $appointmentId, int $patientId, int $doctorId) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM medical_records WHERE appointment_id = ?");
        $stmt->execute([$appointmentId]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($record) {
            return $record;
        } else {
            $insertSql = "INSERT INTO medical_records (appointment_id, patient_id, doctor_id, status, doctor_signature) 
                          VALUES (:appointment_id, :patient_id, :doctor_id, :status, :doctor_signature)";
            $insertStmt = $pdo->prepare($insertSql);
            
            // 使用会话中的 full_name (优先) 或 username 作为新病历的默认签名
            $default_doctor_signature = $_SESSION['full_name'] ?? ($_SESSION['username'] ?? '未知医生');

            $insertStmt->execute([
                ':appointment_id' => $appointmentId,
                ':patient_id' => $patientId,
                ':doctor_id' => $doctorId,
                ':status' => 'draft',
                ':doctor_signature' => $default_doctor_signature // 使用修正后的默认签名
            ]);
            $newRecordId = $pdo->lastInsertId();
            if ($newRecordId && $newRecordId !== "0") {
                $stmt_new = $pdo->prepare("SELECT * FROM medical_records WHERE id = ?");
                $stmt_new->execute([$newRecordId]);
                return $stmt_new->fetch(PDO::FETCH_ASSOC);
            }
            error_log("创建新病历记录失败后未能获取ID (Appointment ID: {$appointmentId})");
            return false;
        }
    } catch (PDOException $e) {
        error_log("获取或创建病历失败 (Appointment ID: {$appointmentId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 更新现有的病历记录。
 * @param PDO $pdo
 * @param int $medicalRecordId
 * @param array $data
 * @return bool
 */
function updateMedicalRecord(PDO $pdo, int $medicalRecordId, array $data): bool {
    if (empty($data) || $medicalRecordId <= 0) {
        return false;
    }
    $fields = [];
    $params = [':id' => $medicalRecordId];

    if (array_key_exists('chief_complaint', $data)) { $fields[] = 'chief_complaint = :chief_complaint'; $params[':chief_complaint'] = $data['chief_complaint']; }
    if (array_key_exists('history_present_illness', $data)) { $fields[] = 'history_present_illness = :history_present_illness'; $params[':history_present_illness'] = $data['history_present_illness']; }
    if (array_key_exists('past_medical_history', $data)) { $fields[] = 'past_medical_history = :past_medical_history'; $params[':past_medical_history'] = $data['past_medical_history']; }
    if (array_key_exists('physical_examination', $data)) { $fields[] = 'physical_examination = :physical_examination'; $params[':physical_examination'] = $data['physical_examination']; }
    if (array_key_exists('preliminary_diagnosis_text', $data)) { $fields[] = 'preliminary_diagnosis_text = :preliminary_diagnosis_text'; $params[':preliminary_diagnosis_text'] = $data['preliminary_diagnosis_text']; }
    if (array_key_exists('doctor_signature', $data)) { $fields[] = 'doctor_signature = :doctor_signature'; $params[':doctor_signature'] = $data['doctor_signature']; }
    if (array_key_exists('status', $data) && in_array($data['status'], ['draft', 'finalized'])) { $fields[] = 'status = :status'; $params[':status'] = $data['status']; }

    if (empty($fields)) { return true; }

    $sql = "UPDATE medical_records SET " . implode(', ', $fields) . ", updated_at = CURRENT_TIMESTAMP WHERE id = :id";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        error_log("更新病历记录 (ID: {$medicalRecordId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 根据预约ID获取病历记录 (如果存在)。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return array|false
 */
function getMedicalRecordByAppointmentId(PDO $pdo, int $appointmentId) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM medical_records WHERE appointment_id = ?");
        $stmt->execute([$appointmentId]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        return $record === false ? false : $record;
    } catch (PDOException $e) {
        error_log("根据预约ID获取病历失败 (Appointment ID: {$appointmentId}): " . $e->getMessage());
        return false;
    }
}
?>
