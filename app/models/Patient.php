<?php
// 文件路径: app/models/Patient.php
// 描述: 患者模型 (版本11 - 处理出生日期和年龄计算)

require_once __DIR__ . '/../helpers/patient_id_helper.php';
require_once __DIR__ . '/../helpers/datetime_helper.php'; // 需要 calculate_age

/**
 * 根据身份证号码查询患者信息。
 * @param PDO $pdo
 * @param string $idCardNumber
 * @return array|false
 */
function getPatientByIdCard(PDO $pdo, string $idCardNumber) {
    try {
        $stmt = $pdo->prepare("SELECT id, patient_uid, id_card_number, name, date_of_birth, age, gender, ethnicity, fee_category, address, marital_status, phone_number, occupation, work_unit, first_visit_date, last_visit_date, created_at, updated_at FROM patients WHERE id_card_number = ?");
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
        $stmt = $pdo->prepare("SELECT id, patient_uid, id_card_number, name, date_of_birth, age, gender, ethnicity, fee_category, address, marital_status, phone_number, occupation, work_unit, first_visit_date, last_visit_date, created_at, updated_at FROM patients WHERE id = ?");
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
        $stmt = $pdo->prepare("SELECT id, patient_uid, id_card_number, name, date_of_birth, age, gender, ethnicity, fee_category, address, marital_status, phone_number, occupation, work_unit, first_visit_date, last_visit_date, created_at, updated_at FROM patients WHERE patient_uid = ?");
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
 * @param array $patientData 包含患者数据的数组, 现在包含 date_of_birth
 * @return string|false Inserted patient ID (string) or false on failure.
 */
function createPatient(PDO $pdo, array $patientData) {
    // 姓名、性别、费用类别、出生日期为必填
    if (empty($patientData['name']) || empty($patientData['gender']) || empty($patientData['fee_category']) || empty($patientData['date_of_birth'])) {
        error_log("createPatient: 失败 - 缺少必填字段 (姓名、性别、费用类别或出生日期)。传入数据: " . print_r($patientData, true));
        return false;
    }
    // 验证出生日期格式是否有效 (例如 YYYY-MM-DD)
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $patientData['date_of_birth'])) {
        error_log("createPatient: 失败 - 出生日期格式无效。应为 YYYY-MM-DD。");
        return false;
    }
    
    $calculated_age = calculate_age($patientData['date_of_birth']);
    if ($calculated_age < 0) { // calculate_age 返回 -1 如果日期无效或未来日期
         error_log("createPatient: 失败 - 出生日期无效或为未来日期。");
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
    $date_of_birth_to_insert = $patientData['date_of_birth'];

    $patient_uid = null;
    if ($id_card_to_insert) {
        // [修复] 调用重构后的新函数名 getOrCreatePatientUidByIdCard
        if (function_exists('getOrCreatePatientUidByIdCard')) {
            $patient_uid = getOrCreatePatientUidByIdCard($pdo, $id_card_to_insert);
        } else { 
            error_log("createPatient: getOrCreatePatientUidByIdCard 函数未找到。请确认 patient_id_helper.php 已更新。"); 
            return false; 
        }
    } else {
        if (function_exists('generatePatientUidForNoIdCard')) {
            $patient_uid = generatePatientUidForNoIdCard($pdo);
        } else { error_log("createPatient: generatePatientUidForNoIdCard 函数未找到。"); return false; }
    }

    if ($patient_uid === null) {
        error_log("createPatient: 未能成功生成 patient_uid。");
        return false; 
    }

    $sql = "INSERT INTO patients (
                patient_uid, id_card_number, name, date_of_birth, age, gender, ethnicity, fee_category,
                address, marital_status, phone_number, occupation, work_unit, 
                first_visit_date, last_visit_date, created_at, updated_at
            ) VALUES (
                :patient_uid, :id_card_number, :name, :date_of_birth, :age, :gender, :ethnicity, :fee_category,
                :address, :marital_status, :phone_number, :occupation, :work_unit, 
                CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )";
    try {
        $stmt = $pdo->prepare($sql);
        $params_to_execute = [
            ':patient_uid' => $patient_uid, 
            ':id_card_number' => $id_card_to_insert,
            ':name' => trim($patientData['name']),
            ':date_of_birth' => $date_of_birth_to_insert,
            ':age' => $calculated_age, // 使用计算出的年龄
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
    $allowed_to_update_fields = [
        'phone_number', 'address', 'marital_status', 
        'ethnicity', 'occupation', 'fee_category', 'work_unit',
        'date_of_birth' // 允许更新出生日期 (如果身份证未填或无效时)
        // name, gender, age, id_card_number 通常不通过此弹窗修改
    ];
    
    $fields = [];
    $params = [':id' => $patientId];
    $recalculate_age = false;

    foreach ($allowed_to_update_fields as $field) {
        if (array_key_exists($field, $patientData)) {
            $value = trim($patientData[$field]);
            if ($field === 'date_of_birth') {
                if (!empty($value) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                     error_log("updatePatient: 出生日期格式无效 (ID: {$patientId})。");
                     // 可以选择返回false或忽略此字段的更新
                     continue; 
                }
                $fields[] = "date_of_birth = :date_of_birth";
                $params[":date_of_birth"] = ($value === '') ? null : $value;
                if ($value !== '') $recalculate_age = true; // 如果出生日期改变，需要重新计算年龄
            } else {
                $fields[] = "{$field} = :{$field}";
                $params[":{$field}"] = ($value === '') ? null : $value;
            }
        }
    }
    
    // 如果出生日期更新了，重新计算年龄并加入更新列表
    if ($recalculate_age && isset($params[':date_of_birth']) && $params[':date_of_birth'] !== null) {
        $calculated_age = calculate_age($params[':date_of_birth']);
        if ($calculated_age >= 0) {
            $fields[] = "age = :age";
            $params[":age"] = $calculated_age;
        } else {
            error_log("updatePatient: 根据新的出生日期计算年龄失败或日期无效 (ID: {$patientId})。");
        }
    }
    
    if (empty($fields)) {
        return true; // 没有有效的、允许更新的字段被提供，或者提供的值与现有值相同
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
        $sql = "SELECT id, patient_uid, id_card_number, name, date_of_birth, age, gender, ethnicity, fee_category, phone_number 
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