<?php
// 文件路径: app/models/Patient.php
// 描述: 患者模型 (版本5 - 添加民族字段处理)

/**
 * 根据身份证号码查询患者信息。
 * @param PDO $pdo
 * @param string $idCardNumber
 * @return array|false
 */
function getPatientByIdCard(PDO $pdo, string $idCardNumber) {
    try {
        // 确保查询所有需要的字段，包括新的 ethnicity
        $stmt = $pdo->prepare("SELECT id, id_card_number, name, age, gender, ethnicity, address, marital_status, phone_number, occupation, work_unit, first_visit_date, last_visit_date, created_at, updated_at FROM patients WHERE id_card_number = ?");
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
        // 确保查询所有需要的字段，包括新的 ethnicity
        $stmt = $pdo->prepare("SELECT id, id_card_number, name, age, gender, ethnicity, address, marital_status, phone_number, occupation, work_unit, first_visit_date, last_visit_date, created_at, updated_at FROM patients WHERE id = ?");
        $stmt->execute([$patientId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取患者失败 (ID: {$patientId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 创建新患者记录。
 * @param PDO $pdo
 * @param array $patientData 包含患者数据的数组，现在应包含 ethnicity
 * @return string|false Inserted patient ID (string) or false on failure.
 */
function createPatient(PDO $pdo, array $patientData) {
    if (empty($patientData['name']) || !isset($patientData['age']) || empty($patientData['gender'])) {
        error_log("createPatient: 失败 - 缺少必填字段 (姓名、年龄或性别)。传入数据: " . print_r($patientData, true));
        return false;
    }
    
    $id_card_to_insert = !empty(trim($patientData['id_card_number'] ?? '')) ? trim($patientData['id_card_number']) : null;
    $address_to_insert = !empty(trim($patientData['address'] ?? '')) ? trim($patientData['address']) : null;
    $marital_status_to_insert = !empty(trim($patientData['marital_status'] ?? '')) ? trim($patientData['marital_status']) : null;
    $phone_number_to_insert = !empty(trim($patientData['phone_number'] ?? '')) ? trim($patientData['phone_number']) : null;
    $occupation_to_insert = !empty(trim($patientData['occupation'] ?? '')) ? trim($patientData['occupation']) : null; // 职业现在是可选的
    $work_unit_to_insert = !empty(trim($patientData['work_unit'] ?? '')) ? trim($patientData['work_unit']) : null;
    $ethnicity_to_insert = !empty(trim($patientData['ethnicity'] ?? '')) ? trim($patientData['ethnicity']) : null; // 新增民族字段

    $sql = "INSERT INTO patients (
                id_card_number, name, age, gender, ethnicity, 
                address, marital_status, phone_number, occupation, work_unit, 
                first_visit_date, last_visit_date, created_at, updated_at
            ) VALUES (
                :id_card_number, :name, :age, :gender, :ethnicity, 
                :address, :marital_status, :phone_number, :occupation, :work_unit, 
                CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )";
    try {
        $stmt = $pdo->prepare($sql);
        $params_to_execute = [
            ':id_card_number' => $id_card_to_insert,
            ':name' => trim($patientData['name']),
            ':age' => (int)$patientData['age'],
            ':gender' => $patientData['gender'],
            ':ethnicity' => $ethnicity_to_insert, // 绑定民族
            ':address' => $address_to_insert,
            ':marital_status' => $marital_status_to_insert,
            ':phone_number' => $phone_number_to_insert,
            ':occupation' => $occupation_to_insert, // 职业
            ':work_unit' => $work_unit_to_insert,
        ];
        
        $execution_result = $stmt->execute($params_to_execute);

        if (!$execution_result) {
            $errorInfo = $stmt->errorInfo();
            error_log("createPatient: stmt->execute() 返回 false. SQLSTATE: " . $errorInfo[0] . ", Driver Code: " . $errorInfo[1] . ", Message: " . $errorInfo[2]);
            return false;
        }

        $lastId = $pdo->lastInsertId();
        if ($lastId && $lastId !== "0" && $lastId !== false) {
            return (string)$lastId;
        } else {
            error_log("createPatient: lastInsertId() 返回无效值 (" . var_export($lastId, true) . ")。");
            return false; 
        }
    } catch (PDOException $e) {
        $logMessage = "createPatient: PDOException 捕获 - ";
        if ($e->getCode() == 23000 && (strpos(strtolower($e->getMessage()), 'unique constraint failed') !== false && strpos(strtolower($e->getMessage()), 'patients.id_card_number') !== false) ) {
            $logMessage .= "身份证号码 '" . htmlspecialchars($id_card_to_insert ?? '') . "' 已存在。";
        } elseif ($e->getCode() == 23000 && (strpos(strtolower($e->getMessage()), 'check constraint failed') !== false && strpos(strtolower($e->getMessage()), 'marital_status') !== false) ) {
            $logMessage .= "婚姻状况值无效。";
        } else {
            $logMessage .= "数据库操作失败。";
        }
        $logMessage .= " PDO Code: " . $e->getCode() . ". PDO Message: " . $e->getMessage();
        error_log($logMessage);
        return false;
    }
}

/**
 * 更新现有患者信息。
 * @param PDO $pdo
 * @param int $patientId
 * @param array $patientData 包含患者数据的数组，现在应包含 ethnicity
 * @return bool
 */
function updatePatient(PDO $pdo, int $patientId, array $patientData): bool {
    $fields = [];
    $params = [':id' => $patientId];

    if (array_key_exists('id_card_number', $patientData)) { 
        $fields[] = 'id_card_number = :id_card_number';
        $params[':id_card_number'] = !empty(trim($patientData['id_card_number'])) ? trim($patientData['id_card_number']) : null;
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
    // 新增民族字段处理
    if (array_key_exists('ethnicity', $patientData)) {
        $fields[] = 'ethnicity = :ethnicity';
        $params[':ethnicity'] = !empty(trim($patientData['ethnicity'])) ? trim($patientData['ethnicity']) : null;
    }
    if (array_key_exists('address', $patientData)) {
        $fields[] = 'address = :address';
        $params[':address'] = !empty(trim($patientData['address'])) ? trim($patientData['address']) : null;
    }
    if (array_key_exists('marital_status', $patientData)) {
        $fields[] = 'marital_status = :marital_status';
        $params[':marital_status'] = !empty(trim($patientData['marital_status'])) ? trim($patientData['marital_status']) : null;
    }
    if (array_key_exists('phone_number', $patientData)) {
        $fields[] = 'phone_number = :phone_number';
        $params[':phone_number'] = !empty(trim($patientData['phone_number'])) ? trim($patientData['phone_number']) : null;
    }
    // 职业字段处理 (已经是可选)
    if (array_key_exists('occupation', $patientData)) {
        $fields[] = 'occupation = :occupation';
        $params[':occupation'] = !empty(trim($patientData['occupation'])) ? trim($patientData['occupation']) : null;
    }
    if (array_key_exists('work_unit', $patientData)) {
        $fields[] = 'work_unit = :work_unit';
        $params[':work_unit'] = !empty(trim($patientData['work_unit'])) ? trim($patientData['work_unit']) : null;
    }
    
    if (empty($fields)) {
        // 如果只有 last_visit_date 需要更新 (例如，在挂号已存在患者时)
        // 这种情况通常由控制器直接执行一个简单的 UPDATE patients SET last_visit_date = ...
        // 或者，如果此函数也负责更新 last_visit_date，则需要添加相应逻辑
        return true; 
    }

    // updated_at 由数据库触发器自动更新
    $sql = "UPDATE patients SET " . implode(', ', $fields) . " WHERE id = :id";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
         if ($e->getCode() == 23000) {
            if ((strpos(strtolower($e->getMessage()), 'unique constraint failed') !== false && strpos(strtolower($e->getMessage()), 'patients.id_card_number') !== false)) {
                error_log("更新患者失败：身份证号码 '" . htmlspecialchars($patientData['id_card_number'] ?? '') . "' 可能已被其他患者使用。");
            } elseif ((strpos(strtolower($e->getMessage()), 'check constraint failed') !== false && strpos(strtolower($e->getMessage()), 'marital_status') !== false)) {
                 error_log("更新患者失败：婚姻状况值无效。");
            } else {
                 error_log("更新患者数据库操作失败 (完整性约束冲突): " . $e->getMessage());
            }
        } else {
            error_log("更新患者数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 按姓名搜索患者 (模糊查询)。
 * @param PDO $pdo
 * @param string $nameQuery
 * @return array
 */
function searchPatientsByName(PDO $pdo, string $nameQuery): array {
    try {
        $sql = "SELECT id, id_card_number, name, age, gender, phone_number 
                FROM patients 
                WHERE name LIKE ? 
                ORDER BY name ASC 
                LIMIT 20"; // 限制结果数量
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['%' . $nameQuery . '%']);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("按姓名搜索患者失败: " . $e->getMessage());
        return [];
    }
}

?>
