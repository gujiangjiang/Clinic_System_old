<?php
// 文件路径: app/models/Patient.php
// 描述: 患者模型 (版本2 - 添加查询和CRUD操作)

/**
 * 根据身份证号码查询患者信息。
 * @param PDO $pdo
 * @param string $idCardNumber
 * @return array|false
 */
function getPatientByIdCard(PDO $pdo, string $idCardNumber) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM patients WHERE id_card_number = ?");
        $stmt->execute([$idCardNumber]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据身份证号查询患者失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 根据患者内部ID获取患者信息。
 * @param PDO $pdo
 * @param int $patientId
 * @return array|false
 */
function getPatientById(PDO $pdo, int $patientId) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM patients WHERE id = ?");
        $stmt->execute([$patientId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取患者失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 创建新患者记录。
 * @param PDO $pdo
 * @param array $patientData
 * @return string|false Inserted patient ID or false on failure.
 */
function createPatient(PDO $pdo, array $patientData) {
    if (empty($patientData['name']) || !isset($patientData['age']) || empty($patientData['gender'])) {
        error_log("创建患者失败：姓名、年龄、性别为必填项。");
        return false;
    }
    // 确保 id_card_number 为空时存 NULL 而不是空字符串，以利用 UNIQUE约束 (如果允许身份证为空)
    $id_card_to_insert = !empty($patientData['id_card_number']) ? $patientData['id_card_number'] : null;

    $sql = "INSERT INTO patients (id_card_number, name, age, gender, address, marital_status, phone_number, occupation, work_unit, first_visit_date, last_visit_date)
            VALUES (:id_card_number, :name, :age, :gender, :address, :marital_status, :phone_number, :occupation, :work_unit, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id_card_number' => $id_card_to_insert,
            ':name' => $patientData['name'],
            ':age' => (int)$patientData['age'],
            ':gender' => $patientData['gender'],
            ':address' => $patientData['address'] ?? null,
            ':marital_status' => $patientData['marital_status'] ?? null,
            ':phone_number' => $patientData['phone_number'] ?? null,
            ':occupation' => $patientData['occupation'] ?? null,
            ':work_unit' => $patientData['work_unit'] ?? null,
        ]);
        $lastId = $pdo->lastInsertId();
        return ($lastId && $lastId !== "0") ? $lastId : false;
    } catch (PDOException $e) {
        if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'UNIQUE constraint failed: patients.id_card_number')) {
            error_log("创建患者失败：身份证号码 '" . htmlspecialchars($patientData['id_card_number']) . "' 已存在。");
        } else {
            error_log("创建患者数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 更新现有患者信息。
 * @param PDO $pdo
 * @param int $patientId
 * @param array $patientData
 * @return bool
 */
function updatePatient(PDO $pdo, int $patientId, array $patientData): bool {
    $fields = [];
    $params = [':id' => $patientId];

    // 允许更新的字段
    if (array_key_exists('id_card_number', $patientData)) { // 通常身份证号不应随意更改，但这里允许
        $fields[] = 'id_card_number = :id_card_number';
        $params[':id_card_number'] = !empty($patientData['id_card_number']) ? $patientData['id_card_number'] : null;
    }
    if (isset($patientData['name']) && trim($patientData['name']) !== '') {
        $fields[] = 'name = :name';
        $params[':name'] = trim($patientData['name']);
    }
    if (isset($patientData['age'])) {
        $fields[] = 'age = :age';
        $params[':age'] = (int)$patientData['age'];
    }
    if (isset($patientData['gender']) && trim($patientData['gender']) !== '') {
        $fields[] = 'gender = :gender';
        $params[':gender'] = $patientData['gender'];
    }
    if (array_key_exists('address', $patientData)) {
        $fields[] = 'address = :address';
        $params[':address'] = $patientData['address'] ?? null;
    }
    if (array_key_exists('marital_status', $patientData)) {
        $fields[] = 'marital_status = :marital_status';
        $params[':marital_status'] = $patientData['marital_status'] ?? null;
    }
    if (array_key_exists('phone_number', $patientData)) {
        $fields[] = 'phone_number = :phone_number';
        $params[':phone_number'] = $patientData['phone_number'] ?? null;
    }
    if (array_key_exists('occupation', $patientData)) {
        $fields[] = 'occupation = :occupation';
        $params[':occupation'] = $patientData['occupation'] ?? null;
    }
    if (array_key_exists('work_unit', $patientData)) {
        $fields[] = 'work_unit = :work_unit';
        $params[':work_unit'] = $patientData['work_unit'] ?? null;
    }
    // last_visit_date 通常在挂号时更新，或有特定就诊事件时更新
    // $fields[] = 'last_visit_date = CURRENT_TIMESTAMP'; // 如果每次更新都刷新最后就诊日期

    if (empty($fields)) {
        return true; // 没有可更新的字段
    }

    $sql = "UPDATE patients SET " . implode(', ', $fields) . ", updated_at = CURRENT_TIMESTAMP WHERE id = :id";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
         if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'UNIQUE constraint failed: patients.id_card_number')) {
            error_log("更新患者失败：身份证号码 '" . htmlspecialchars($patientData['id_card_number'] ?? '') . "' 可能已被其他患者使用。");
        } else {
            error_log("更新患者数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

// deletePatient 函数可以后续添加，但需谨慎处理关联数据 (如挂号记录、病历等)
// 数据库层面已设置 ON DELETE CASCADE for appointments and medical_records on patient_id
// 所以直接删除 patient 会级联删除其相关记录。
?>
