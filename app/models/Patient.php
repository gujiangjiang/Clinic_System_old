<?php
// 文件路径: app/models/Patient.php
// 描述: 患者模型 (版本4 - 修正可选字段的CHECK约束问题)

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
    $occupation_to_insert = !empty(trim($patientData['occupation'] ?? '')) ? trim($patientData['occupation']) : null;
    $work_unit_to_insert = !empty(trim($patientData['work_unit'] ?? '')) ? trim($patientData['work_unit']) : null;


    $sql = "INSERT INTO patients (id_card_number, name, age, gender, address, marital_status, phone_number, occupation, work_unit, first_visit_date, last_visit_date)
            VALUES (:id_card_number, :name, :age, :gender, :address, :marital_status, :phone_number, :occupation, :work_unit, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
    try {
        $stmt = $pdo->prepare($sql);
        $params_to_execute = [
            ':id_card_number' => $id_card_to_insert,
            ':name' => trim($patientData['name']),
            ':age' => (int)$patientData['age'],
            ':gender' => $patientData['gender'],
            ':address' => $address_to_insert,
            ':marital_status' => $marital_status_to_insert, // 使用处理后的值
            ':phone_number' => $phone_number_to_insert,
            ':occupation' => $occupation_to_insert,
            ':work_unit' => $work_unit_to_insert,
        ];
        
        error_log("createPatient: 尝试执行 INSERT，参数: " . print_r($params_to_execute, true));
        $execution_result = $stmt->execute($params_to_execute);

        if (!$execution_result) {
            $errorInfo = $stmt->errorInfo();
            error_log("createPatient: stmt->execute() 返回 false. SQLSTATE: " . $errorInfo[0] . ", Driver Code: " . $errorInfo[1] . ", Message: " . $errorInfo[2]);
            return false;
        }

        $lastId = $pdo->lastInsertId();
        error_log("createPatient: INSERT 执行成功。lastInsertId() 返回: " . var_export($lastId, true));

        if ($lastId && $lastId !== "0" && $lastId !== false) {
            return (string)$lastId;
        } else {
            error_log("createPatient: lastInsertId() 返回无效值 (" . var_export($lastId, true) . ")。");
            return false; 
        }
    } catch (PDOException $e) {
        $logMessage = "createPatient: PDOException 捕获 - ";
        // 检查是否是身份证唯一约束冲突
        if ($e->getCode() == 23000 && (strpos(strtolower($e->getMessage()), 'unique constraint failed') !== false && strpos(strtolower($e->getMessage()), 'patients.id_card_number') !== false) ) {
            $logMessage .= "身份证号码 '" . htmlspecialchars($id_card_to_insert ?? '') . "' 已存在。";
        // 检查是否是婚姻状况 CHECK 约束失败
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
 * @param array $patientData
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
    if (array_key_exists('address', $patientData)) {
        $fields[] = 'address = :address';
        $params[':address'] = !empty(trim($patientData['address'])) ? trim($patientData['address']) : null;
    }
    if (array_key_exists('marital_status', $patientData)) {
        $fields[] = 'marital_status = :marital_status';
        // 如果传入的是空字符串，也应该设为 NULL
        $params[':marital_status'] = !empty(trim($patientData['marital_status'])) ? trim($patientData['marital_status']) : null;
    }
    if (array_key_exists('phone_number', $patientData)) {
        $fields[] = 'phone_number = :phone_number';
        $params[':phone_number'] = !empty(trim($patientData['phone_number'])) ? trim($patientData['phone_number']) : null;
    }
    if (array_key_exists('occupation', $patientData)) {
        $fields[] = 'occupation = :occupation';
        $params[':occupation'] = !empty(trim($patientData['occupation'])) ? trim($patientData['occupation']) : null;
    }
    if (array_key_exists('work_unit', $patientData)) {
        $fields[] = 'work_unit = :work_unit';
        $params[':work_unit'] = !empty(trim($patientData['work_unit'])) ? trim($patientData['work_unit']) : null;
    }
    
    if (empty($fields)) {
        return true; 
    }

    $sql = "UPDATE patients SET " . implode(', ', $fields) . ", updated_at = CURRENT_TIMESTAMP WHERE id = :id";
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
?>
