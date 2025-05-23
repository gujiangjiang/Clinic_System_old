<?php
// 文件路径: app/models/Patient.php
// 描述: 患者模型 (版本10 - 添加通过Patient UID获取患者信息函数)

// 确保在调用此模型函数前，patient_id_helper.php 已被正确引入
// 通常在控制器或主 index.php 中引入
require_once __DIR__ . '/../helpers/patient_id_helper.php';

/**
 * 根据身份证号码查询患者信息。
 * @param PDO $pdo
 * @param string $idCardNumber
 * @return array|false
 */
function getPatientByIdCard(PDO $pdo, string $idCardNumber) {
    try {
        $stmt = $pdo->prepare("SELECT id, patient_uid, id_card_number, name, age, gender, ethnicity, fee_category, address, marital_status, phone_number, occupation, work_unit, first_visit_date, last_visit_date, created_at, updated_at FROM patients WHERE id_card_number = ?");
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
        $stmt = $pdo->prepare("SELECT id, patient_uid, id_card_number, name, age, gender, ethnicity, fee_category, address, marital_status, phone_number, occupation, work_unit, first_visit_date, last_visit_date, created_at, updated_at FROM patients WHERE id = ?");
        $stmt->execute([$patientId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取患者失败 (ID: {$patientId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 根据患者唯一ID (patient_uid) 获取患者信息。
 * @param PDO $pdo
 * @param string $patientUid
 * @return array|false
 */
function getPatientByPatientUid(PDO $pdo, string $patientUid) {
    try {
        $stmt = $pdo->prepare("SELECT id, patient_uid, id_card_number, name, age, gender, ethnicity, fee_category, address, marital_status, phone_number, occupation, work_unit, first_visit_date, last_visit_date, created_at, updated_at FROM patients WHERE patient_uid = ?");
        $stmt->execute([$patientUid]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据Patient UID获取患者失败 (UID: {$patientUid}): " . $e->getMessage());
        return false;
    }
}

/**
 * 创建新患者记录。
 * @param PDO $pdo
 * @param array $patientData 包含患者数据的数组
 * @return string|false Inserted patient ID (string) or false on failure.
 */
function createPatient(PDO $pdo, array $patientData) {
    if (empty($patientData['name']) || !isset($patientData['age']) || empty($patientData['gender']) || empty($patientData['fee_category'])) {
        error_log("createPatient: 失败 - 缺少必填字段 (姓名、年龄、性别或费用类别)。传入数据: " . print_r($patientData, true));
        return false;
    }
    
    $id_card_to_insert = !empty(trim($patientData['id_card_number'] ?? '')) ? trim($patientData['id_card_number']) : null;
    $address_to_insert = !empty(trim($patientData['address'] ?? '')) ? trim($patientData['address']) : null;
    $marital_status_to_insert = !empty(trim($patientData['marital_status'] ?? '')) ? trim($patientData['marital_status']) : null;
    $phone_number_to_insert = !empty(trim($patientData['phone_number'] ?? '')) ? trim($patientData['phone_number']) : null;
    $occupation_to_insert = !empty(trim($patientData['occupation'] ?? '')) ? trim($patientData['occupation']) : null;
    $work_unit_to_insert = !empty(trim($patientData['work_unit'] ?? '')) ? trim($patientData['work_unit']) : null;
    $ethnicity_to_insert = !empty(trim($patientData['ethnicity'] ?? '')) ? trim($patientData['ethnicity']) : null;
    $fee_category_to_insert = trim($patientData['fee_category']);

    // 生成 patient_uid
    $patient_uid = null;
    if ($id_card_to_insert) {
        if (function_exists('generateOrGetPatientUidByIdCard')) {
            $patient_uid = generateOrGetPatientUidByIdCard($pdo, $id_card_to_insert);
        } else {
            error_log("createPatient: generateOrGetPatientUidByIdCard 函数未找到。");
            return false; // 或者抛出异常
        }
    } else {
        if (function_exists('generatePatientUidForNoIdCard')) {
            $patient_uid = generatePatientUidForNoIdCard($pdo);
        } else {
            error_log("createPatient: generatePatientUidForNoIdCard 函数未找到。");
            return false; // 或者抛出异常
        }
    }

    if ($patient_uid === null) {
        error_log("createPatient: 未能成功生成 patient_uid。");
        return false; // 未能生成UID，则创建失败
    }


    $sql = "INSERT INTO patients (
                patient_uid, id_card_number, name, age, gender, ethnicity, fee_category,
                address, marital_status, phone_number, occupation, work_unit, 
                first_visit_date, last_visit_date, created_at, updated_at
            ) VALUES (
                :patient_uid, :id_card_number, :name, :age, :gender, :ethnicity, :fee_category,
                :address, :marital_status, :phone_number, :occupation, :work_unit, 
                CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )";
    try {
        $stmt = $pdo->prepare($sql);
        $params_to_execute = [
            ':patient_uid' => $patient_uid, // 保存生成的 patient_uid
            ':id_card_number' => $id_card_to_insert,
            ':name' => trim($patientData['name']),
            ':age' => (int)$patientData['age'],
            ':gender' => $patientData['gender'],
            ':ethnicity' => $ethnicity_to_insert,
            ':fee_category' => $fee_category_to_insert,
            ':address' => $address_to_insert,
            ':marital_status' => $marital_status_to_insert,
            ':phone_number' => $phone_number_to_insert,
            ':occupation' => $occupation_to_insert, 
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
 * @param array $patientData 包含患者数据的数组
 * @return bool
 */
function updatePatient(PDO $pdo, int $patientId, array $patientData): bool {
    $fields = [];
    $params = [':id' => $patientId];

    // patient_uid 通常在创建后不应更改，除非有特殊业务需求
    // 如果允许通过身份证号更新时重新检查或生成 patient_uid，则需要更复杂的逻辑
    // 此处假设 patient_uid 在创建后固定

    if (array_key_exists('id_card_number', $patientData)) { 
        $fields[] = 'id_card_number = :id_card_number';
        $params[':id_card_number'] = !empty(trim($patientData['id_card_number'])) ? trim($patientData['id_card_number']) : null;
        // 如果身份证号被修改，理论上 patient_uid 也应该重新评估或生成，这会使逻辑复杂化
        // 当前简化：不通过 updatePatient 修改 patient_uid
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
    if (array_key_exists('ethnicity', $patientData)) {
        $fields[] = 'ethnicity = :ethnicity';
        $params[':ethnicity'] = !empty(trim($patientData['ethnicity'])) ? trim($patientData['ethnicity']) : null;
    }
    if (array_key_exists('fee_category', $patientData)) { 
        $fields[] = 'fee_category = :fee_category';
        $params[':fee_category'] = !empty(trim($patientData['fee_category'])) ? trim($patientData['fee_category']) : null;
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

/**
 * 按姓名搜索患者 (模糊查询)。
 * @param PDO $pdo
 * @param string $nameQuery
 * @return array
 */
function searchPatientsByName(PDO $pdo, string $nameQuery): array {
    try {
        $sql = "SELECT id, patient_uid, id_card_number, name, age, gender, ethnicity, fee_category, phone_number 
                FROM patients 
                WHERE name LIKE ? 
                ORDER BY name ASC 
                LIMIT 20"; 
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['%' . $nameQuery . '%']);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("按姓名搜索患者失败: " . $e->getMessage());
        return [];
    }
}

?>