<?php
// 文件路径: app/models/MedicalRecord.php
// 描述: 病历模型 (版本5 - 全部使用中文注释)

/**
 * 根据指定的预约ID获取或创建病历记录。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $appointmentId 预约ID。
 * @param int $patientId 患者ID。
 * @param int $doctorId 医生ID。
 * @return array|false 病历记录的关联数组，如果失败则返回false。
 */
function getOrCreateMedicalRecordByAppointmentId(PDO $pdo, int $appointmentId, int $patientId, int $doctorId) {
    $select_sql = "SELECT id, appointment_id, patient_id, doctor_id, chief_complaint, history_present_illness, past_medical_history, physical_examination, preliminary_diagnosis_icd_code, preliminary_diagnosis_text, doctor_signature, status, created_at, updated_at, doctor_advice FROM medical_records WHERE appointment_id = ?";
    try {
        // 确保查询所有需要的字段，包括 preliminary_diagnosis_icd_code
        $stmt = $pdo->prepare($select_sql);
        $stmt->execute([$appointmentId]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($record) {
            return $record;
        }

        // 如果记录不存在，则创建新的记录
        // 注意：新创建的记录，preliminary_diagnosis_icd_code 和 preliminary_diagnosis_text 默认为 NULL
        $sql_insert = "INSERT INTO medical_records (appointment_id, patient_id, doctor_id, status, created_at, updated_at) 
                       VALUES (:appointment_id, :patient_id, :doctor_id, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
        $stmt_insert = $pdo->prepare($sql_insert);
        $stmt_insert->execute([
            ':appointment_id' => $appointmentId,
            ':patient_id' => $patientId,
            ':doctor_id' => $doctorId,
            ':status' => 'draft' // 新记录的默认状态
        ]);
        $lastId = $pdo->lastInsertId();
        if ($lastId) {
            // 创建后，再次获取并返回记录
            $stmt_new = $pdo->prepare("SELECT id, appointment_id, patient_id, doctor_id, chief_complaint, history_present_illness, past_medical_history, physical_examination, preliminary_diagnosis_icd_code, preliminary_diagnosis_text, doctor_signature, status, created_at, updated_at, doctor_advice FROM medical_records WHERE id = ?");
            $stmt_new->execute([$lastId]);
            return $stmt_new->fetch(PDO::FETCH_ASSOC);
        }
        return false;
    } catch (PDOException $e) {
        // 并发创建容错：appointment_id 存在唯一约束，若两个请求同时创建，
        // 失败的一方读取另一请求刚创建的记录返回，而不是报“无法加载病历”
        try {
            $stmt_retry = $pdo->prepare($select_sql);
            $stmt_retry->execute([$appointmentId]);
            $record_retry = $stmt_retry->fetch(PDO::FETCH_ASSOC);
            if ($record_retry) {
                return $record_retry;
            }
        } catch (PDOException $e2) {
            error_log("并发重取病历失败 (预约ID: {$appointmentId}): " . $e2->getMessage());
        }
        error_log("获取或创建病历失败 (预约ID: {$appointmentId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 更新已存在的病历记录。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $medicalRecordId 要更新的病历记录ID。
 * @param array $data 包含要更新数据的关联数组。
 * 键名应与数据库列名匹配。
 * (例如: 'chief_complaint', 'history_present_illness', 'preliminary_diagnosis_icd_code', 'preliminary_diagnosis_text' 等)
 * @return bool 更新成功返回true，失败返回false。
 */
function updateMedicalRecord(PDO $pdo, int $medicalRecordId, array $data): bool {
    if (empty($medicalRecordId) || empty($data)) {
        error_log("更新病历失败：病历ID或数据为空。");
        return false;
    }

    $fields = [];
    $params = [':id' => $medicalRecordId];

    // 明确指定允许更新的字段
    $allowed_fields = [
        'chief_complaint', 
        'history_present_illness', 
        'past_medical_history', 
        'physical_examination', 
        'preliminary_diagnosis_icd_code', 
        'preliminary_diagnosis_text', 
        'doctor_advice',
        'doctor_signature', 
        'status'
    ];

    // [最终修复] 恢复您原始的、可以工作的代码结构
    $fields = []; // 使用您原始的变量名 $fields
    $params = [':id' => $medicalRecordId];

    foreach ($allowed_fields as $field) {
        if (array_key_exists($field, $data)) {
            // 使用您原始的SQL片段格式
            $fields[] = "{$field} = :{$field}";
            
            // [最终修复] 在您原始的判断条件中，加入对 'doctor_advice' 的检查
            if (
                ($field === 'preliminary_diagnosis_icd_code' || 
                 $field === 'past_medical_history' || 
                 $field === 'physical_examination' || 
                 $field === 'preliminary_diagnosis_text' ||
                 $field === 'doctor_advice' // <-- 此处是唯一新增的逻辑条件
                ) && trim((string)$data[$field]) === ''
            ) {
                 $params[":{$field}"] = null;
            } else {
                 $params[":{$field}"] = $data[$field];
            }
        }
    }
    
    if (empty($fields)) {
        return true; // 没有要更新的字段
    }

    // 定稿保护（防御性兜底，控制器层亦有校验）：已定稿的病历不允许再被修改
    try {
        $status_stmt = $pdo->prepare("SELECT status FROM medical_records WHERE id = :id");
        $status_stmt->execute([':id' => $medicalRecordId]);
        if ($status_stmt->fetchColumn() === 'finalized') {
            error_log("更新病历被拒绝：病历 ID {$medicalRecordId} 已定稿，不允许修改。");
            return false;
        }
    } catch (PDOException $e) {
        error_log("检查病历状态失败 (ID: {$medicalRecordId}): " . $e->getMessage());
        return false;
    }

    // updated_at 由数据库触发器自动更新
    $sql = "UPDATE medical_records SET " . implode(', ', $fields) . " WHERE id = :id";
    
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        error_log("更新病历失败 (ID: {$medicalRecordId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 根据指定的预约ID获取病历记录。
 * (此函数在 getOrCreateMedicalRecordByAppointmentId 中已包含类似逻辑，
 * 但如果需要一个只获取不创建的函数，可以保留或调整它)
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $appointmentId 预约ID。
 * @return array|false 病历记录的关联数组，如果未找到或失败则返回false。
 */
function getMedicalRecordByAppointmentId(PDO $pdo, int $appointmentId) {
    try {
        $stmt = $pdo->prepare("SELECT id, appointment_id, patient_id, doctor_id, chief_complaint, history_present_illness, past_medical_history, physical_examination, preliminary_diagnosis_icd_code, preliminary_diagnosis_text, doctor_signature, status, created_at, updated_at, doctor_advice FROM medical_records WHERE appointment_id = ?");
        $stmt->execute([$appointmentId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("按预约ID获取病历失败 (预约ID: {$appointmentId}): " . $e->getMessage());
        return false;
    }
}

?>