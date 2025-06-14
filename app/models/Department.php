<?php
// 文件路径: app/models/Department.php
// 描述: 科室模型 (版本5 - 添加挂号费字段处理)

/**
 * 获取所有科室信息。
 * @param PDO $pdo PDO数据库连接对象。
 * @param bool $only_active (可选) 是否只获取状态为激活的科室，默认为false（获取所有）。
 * @return array 返回包含科室信息的数组。
 */
function getAllDepartments(PDO $pdo, bool $only_active = false): array {
    try {
        // 在SELECT语句中添加 registration_fee 字段
        $sql = "SELECT id, name, description, type, registration_fee, is_active, created_at, updated_at FROM departments";
        if ($only_active) {
            $sql .= " WHERE is_active = 1";
        }
        $sql .= " ORDER BY is_active DESC, type ASC, id ASC";
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取所有科室失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 根据科室ID获取单个科室信息。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $departmentId 科室ID。
 * @return array|false 如果找到科室则返回科室信息数组，否则返回false。
 */
function getDepartmentById(PDO $pdo, int $departmentId) {
    try {
        // 在SELECT语句中添加 registration_fee 字段
        $stmt = $pdo->prepare("SELECT id, name, description, type, registration_fee, is_active, created_at, updated_at FROM departments WHERE id = ?");
        $stmt->execute([$departmentId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取科室失败 (ID: {$departmentId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 创建一个新的科室。
 * @param PDO $pdo PDO数据库连接对象。
 * @param array $departmentData 包含科室数据的数组 (name, description, type, registration_fee, is_active)。
 * @return string|false 成功则返回新创建科室的ID，失败则返回false。
 */
function createDepartment(PDO $pdo, array $departmentData) {
    if (empty($departmentData['name']) || empty($departmentData['type']) || !isset($departmentData['registration_fee'])) {
        error_log("创建科室失败：科室名称、类型和挂号费不能为空。");
        return false;
    }
    if (!in_array($departmentData['type'], ['outpatient', 'emergency'])) {
        error_log("创建科室失败：无效的科室类型。");
        return false;
    }
    if (!is_numeric($departmentData['registration_fee']) || (float)$departmentData['registration_fee'] < 0) {
        error_log("创建科室失败：挂号费必须为非负数字。");
        return false;
    }

    // 在INSERT语句中添加 registration_fee 字段
    $sql = "INSERT INTO departments (name, description, type, registration_fee, is_active) 
            VALUES (:name, :description, :type, :registration_fee, :is_active)";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':name' => trim($departmentData['name']),
            ':description' => trim($departmentData['description'] ?? ''),
            ':type' => $departmentData['type'], 
            ':registration_fee' => (float)$departmentData['registration_fee'], // 保存挂号费
            ':is_active' => $departmentData['is_active'] ?? 1
        ]);
        $lastId = $pdo->lastInsertId();
        return ($lastId && $lastId !== "0") ? (string)$lastId : false;
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) { 
            error_log("创建科室失败：科室名称 '" . htmlspecialchars($departmentData['name']) . "' 可能已存在。");
        } else {
            error_log("创建科室数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 更新一个已存在的科室信息。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $departmentId 要更新的科室ID。
 * @param array $departmentData 包含要更新的科室数据的数组。
 * @return bool 更新成功返回true，失败返回false。
 */
function updateDepartment(PDO $pdo, int $departmentId, array $departmentData): bool {
    $fields = [];
    $params = [':id' => $departmentId];

    if (isset($departmentData['name']) && trim($departmentData['name']) !== '') {
        $fields[] = 'name = :name';
        $params[':name'] = trim($departmentData['name']);
    }
    if (array_key_exists('description', $departmentData)) { 
        $fields[] = 'description = :description';
        $params[':description'] = trim($departmentData['description']);
    }
    if (isset($departmentData['type']) && in_array($departmentData['type'], ['outpatient', 'emergency'])) {
        $fields[] = 'type = :type';
        $params[':type'] = $departmentData['type'];
    }
    // 添加对 registration_fee 字段的更新
    if (isset($departmentData['registration_fee']) && is_numeric($departmentData['registration_fee']) && (float)$departmentData['registration_fee'] >= 0) {
        $fields[] = 'registration_fee = :registration_fee';
        $params[':registration_fee'] = (float)$departmentData['registration_fee'];
    }
    if (isset($departmentData['is_active'])) {
        $fields[] = 'is_active = :is_active';
        $params[':is_active'] = (int)$departmentData['is_active'];
    }

    if (empty($fields)) {
        return true; 
    }

    $sql = "UPDATE departments SET " . implode(', ', $fields) . " WHERE id = :id";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) { 
            error_log("更新科室失败：科室名称 '" . htmlspecialchars($departmentData['name'] ?? '') . "' 可能已被其他科室使用。");
        } else {
            error_log("更新科室 (ID: {$departmentId}) 数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 删除一个科室。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $departmentId 要删除的科室ID。
 * @return bool 删除成功返回true，失败返回false。
 */
function deleteDepartment(PDO $pdo, int $departmentId): bool {
    $stmt_check_doctors = $pdo->prepare("SELECT COUNT(*) FROM doctor_departments WHERE department_id = ?");
    $stmt_check_doctors->execute([$departmentId]);
    if ($stmt_check_doctors->fetchColumn() > 0) {
        error_log("删除科室ID {$departmentId} 失败：仍有医生通过多科室关联到此科室。请先解除关联。");
        return false; 
    }
    try {
        $stmt = $pdo->prepare("DELETE FROM departments WHERE id = ?");
        return $stmt->execute([$departmentId]);
    } catch (PDOException $e) {
        if ($e->getCode() == 23000 || strpos(strtolower($e->getMessage()), 'foreign key constraint failed') !== false) {
             error_log("删除科室ID {$departmentId} 失败：该科室可能仍被预约记录等引用。");
        } else {
            error_log("删除科室 (ID: {$departmentId}) 失败: " . $e->getMessage());
        }
        return false;
    }
}
?>
