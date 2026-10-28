<?php
// 文件路径: app/models/VitalSign.php
// 描述: 生命体征模型，处理与 vital_signs 表相关的数据库操作

/**
 * 创建一条新的生命体征记录。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param array $data 包含生命体征数据的数组。必须包含:
 * 'appointment_id', 'patient_id', 'recorded_by_nurse_id'.
 * 可选包含: 'temperature', 'bp_systolic', 'bp_diastolic', 
 * 'heart_rate', 'respiratory_rate', 'height', 
 * 'weight', 'oxygen_saturation', 'notes', 'recorded_at'.
 * @return string|false 成功则返回新记录的ID，失败则返回false。
 */
function createVitalSign(PDO $pdo, array $data): string|false {
    // 基础验证
    if (empty($data['appointment_id']) || empty($data['patient_id']) || !isset($data['recorded_by_nurse_id'])) {
        error_log("创建生命体征记录失败：缺少 appointment_id, patient_id, 或 recorded_by_nurse_id。");
        return false;
    }

    // 准备SQL语句
    $sql = "INSERT INTO vital_signs (
                appointment_id, patient_id, recorded_by_nurse_id, recorded_at,
                temperature, bp_systolic, bp_diastolic, heart_rate, 
                respiratory_rate, height, weight, oxygen_saturation, notes
            ) VALUES (
                :appointment_id, :patient_id, :recorded_by_nurse_id, :recorded_at,
                :temperature, :bp_systolic, :bp_diastolic, :heart_rate, 
                :respiratory_rate, :height, :weight, :oxygen_saturation, :notes
            )";

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':appointment_id' => (int)$data['appointment_id'],
            ':patient_id' => (int)$data['patient_id'],
            ':recorded_by_nurse_id' => (int)$data['recorded_by_nurse_id'],
            ':recorded_at' => $data['recorded_at'] ?? date('Y-m-d H:i:s'), // 如果未提供，则使用当前时间
            ':temperature' => isset($data['temperature']) && is_numeric($data['temperature']) ? (float)$data['temperature'] : null,
            ':bp_systolic' => isset($data['bp_systolic']) && is_numeric($data['bp_systolic']) ? (int)$data['bp_systolic'] : null,
            ':bp_diastolic' => isset($data['bp_diastolic']) && is_numeric($data['bp_diastolic']) ? (int)$data['bp_diastolic'] : null,
            ':heart_rate' => isset($data['heart_rate']) && is_numeric($data['heart_rate']) ? (int)$data['heart_rate'] : null,
            ':respiratory_rate' => isset($data['respiratory_rate']) && is_numeric($data['respiratory_rate']) ? (int)$data['respiratory_rate'] : null,
            ':height' => isset($data['height']) && is_numeric($data['height']) ? (float)$data['height'] : null,
            ':weight' => isset($data['weight']) && is_numeric($data['weight']) ? (float)$data['weight'] : null,
            ':oxygen_saturation' => isset($data['oxygen_saturation']) && is_numeric($data['oxygen_saturation']) ? (float)$data['oxygen_saturation'] : null,
            ':notes' => isset($data['notes']) ? trim($data['notes']) : null,
        ]);
        $lastId = $pdo->lastInsertId();
        return ($lastId && $lastId !== "0") ? (string)$lastId : false;
    } catch (PDOException $e) {
        error_log("创建生命体征记录数据库操作失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 获取指定预约ID的所有生命体征记录。
 * 结果按记录时间降序排列 (最新的在前面)。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $appointmentId 预约ID。
 * @return array 返回生命体征记录数组，如果找不到或出错则返回空数组。
 */
function getVitalSignsForAppointment(PDO $pdo, int $appointmentId): array {
    try {
        $sql = "SELECT vs.*, u.full_name as nurse_name 
                FROM vital_signs vs
                JOIN users u ON vs.recorded_by_nurse_id = u.id
                WHERE vs.appointment_id = ? 
                ORDER BY vs.recorded_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$appointmentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取预约 {$appointmentId} 的生命体征记录失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 获取指定患者ID的所有生命体征记录 (通常用于查看患者历史生命体征)。
 * 结果按记录时间降序排列。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $patientId 患者ID。
 * @return array 返回生命体征记录数组，如果找不到或出错则返回空数组。
 */
function getVitalSignsForPatient(PDO $pdo, int $patientId): array {
    try {
        $sql = "SELECT vs.*, u.full_name as nurse_name, app.full_outpatient_id 
                FROM vital_signs vs
                JOIN users u ON vs.recorded_by_nurse_id = u.id
                JOIN appointments app ON vs.appointment_id = app.id
                WHERE vs.patient_id = ? 
                ORDER BY vs.recorded_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$patientId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取患者 {$patientId} 的生命体征记录失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 根据ID获取单条生命体征记录 (可能用于编辑或查看特定记录)。
 * @param PDO $pdo
 * @param int $vitalSignId
 * @return array|false
 */
function getVitalSignById(PDO $pdo, int $vitalSignId) {
    try {
        $stmt = $pdo->prepare("SELECT vs.*, u.full_name as nurse_name 
                               FROM vital_signs vs
                               JOIN users u ON vs.recorded_by_nurse_id = u.id
                               WHERE vs.id = ?");
        $stmt->execute([$vitalSignId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取生命体征记录失败 (ID: {$vitalSignId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 更新现有的生命体征记录 (如果允许修改)。
 * @param PDO $pdo
 * @param int $vitalSignId
 * @param array $data
 * @return bool
 */
function updateVitalSign(PDO $pdo, int $vitalSignId, array $data): bool {
    $fields = [];
    $params = [':id' => $vitalSignId];

    // 检查哪些字段被提供了并需要更新
    if (isset($data['recorded_at'])) { $fields[] = 'recorded_at = :recorded_at'; $params[':recorded_at'] = $data['recorded_at']; }
    if (isset($data['temperature'])) { $fields[] = 'temperature = :temperature'; $params[':temperature'] = is_numeric($data['temperature']) ? (float)$data['temperature'] : null; }
    if (isset($data['bp_systolic'])) { $fields[] = 'bp_systolic = :bp_systolic'; $params[':bp_systolic'] = is_numeric($data['bp_systolic']) ? (int)$data['bp_systolic'] : null; }
    if (isset($data['bp_diastolic'])) { $fields[] = 'bp_diastolic = :bp_diastolic'; $params[':bp_diastolic'] = is_numeric($data['bp_diastolic']) ? (int)$data['bp_diastolic'] : null; }
    if (isset($data['heart_rate'])) { $fields[] = 'heart_rate = :heart_rate'; $params[':heart_rate'] = is_numeric($data['heart_rate']) ? (int)$data['heart_rate'] : null; }
    if (isset($data['respiratory_rate'])) { $fields[] = 'respiratory_rate = :respiratory_rate'; $params[':respiratory_rate'] = is_numeric($data['respiratory_rate']) ? (int)$data['respiratory_rate'] : null; }
    if (isset($data['height'])) { $fields[] = 'height = :height'; $params[':height'] = is_numeric($data['height']) ? (float)$data['height'] : null; }
    if (isset($data['weight'])) { $fields[] = 'weight = :weight'; $params[':weight'] = is_numeric($data['weight']) ? (float)$data['weight'] : null; }
    if (isset($data['oxygen_saturation'])) { $fields[] = 'oxygen_saturation = :oxygen_saturation'; $params[':oxygen_saturation'] = is_numeric($data['oxygen_saturation']) ? (float)$data['oxygen_saturation'] : null; }
    if (array_key_exists('notes', $data)) { $fields[] = 'notes = :notes'; $params[':notes'] = trim($data['notes']); }
    // recorded_by_nurse_id 通常在创建时设置，如果需要修改，也应加入此逻辑

    if (empty($fields)) {
        return true; // 没有要更新的字段
    }

    $sql = "UPDATE vital_signs SET " . implode(', ', $fields) . ", updated_at = CURRENT_TIMESTAMP WHERE id = :id";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        error_log("更新生命体征记录 (ID: {$vitalSignId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 删除一条生命体征记录 (如果需要此功能)。
 * @param PDO $pdo
 * @param int $vitalSignId
 * @return bool
 */
function deleteVitalSign(PDO $pdo, int $vitalSignId): bool {
    try {
        $stmt = $pdo->prepare("DELETE FROM vital_signs WHERE id = ?");
        $stmt->execute([$vitalSignId]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log("删除生命体征记录 (ID: {$vitalSignId}) 失败: " . $e->getMessage());
        return false;
    }
}

?>
