<?php
// 文件路径: app/models/Department.php
// 描述: 科室模型，用于处理与科室数据相关的数据库操作

/**
 * 获取所有科室的信息。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param bool $only_active 是否只获取激活状态的科室，默认为false (获取所有)。
 * @return array 返回包含所有科室信息的数组，如果出错或没有科室则返回空数组。
 */
function getAllDepartments(PDO $pdo, bool $only_active = false): array {
    try {
        $sql = "SELECT id, name, description, is_active, created_at, updated_at FROM departments";
        if ($only_active) {
            $sql .= " WHERE is_active = 1";
        }
        $sql .= " ORDER BY name ASC";

        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取所有科室失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 根据科室ID获取单个科室的信息。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $departmentId 科室ID。
 * @return array|false 返回科室信息数组，如果未找到则返回false。
 */
function getDepartmentById(PDO $pdo, int $departmentId) {
    try {
        $stmt = $pdo->prepare("SELECT id, name, description, is_active FROM departments WHERE id = ?");
        $stmt->execute([$departmentId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取科室失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 创建一个新科室。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param array $departmentData 包含科室数据的数组 (name, description, is_active)。
 * @return string|false 新创建科室的ID (字符串类型)，如果失败则返回false。
 */
function createDepartment(PDO $pdo, array $departmentData) { // 移除了PHP 8的返回类型 string|false
    if (empty($departmentData['name'])) {
        error_log("创建科室失败：科室名称不能为空。");
        return false;
    }

    $sql = "INSERT INTO departments (name, description, is_active)
            VALUES (:name, :description, :is_active)";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':name' => trim($departmentData['name']),
            ':description' => trim($departmentData['description'] ?? ''),
            ':is_active' => $departmentData['is_active'] ?? 1,
        ]);
        $lastId = $pdo->lastInsertId();
        if ($lastId && $lastId !== "0") {
            return $lastId;
        }
        return false;
    } catch (PDOException $e) {
        if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
             error_log("创建科室失败：科室名称 '" . htmlspecialchars($departmentData['name']) . "' 已存在。");
        } else {
            error_log("创建科室数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 更新现有科室信息。
 *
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
        if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
             error_log("更新科室失败：科室名称 '" . htmlspecialchars($departmentData['name'] ?? '') . "' 可能已存在。");
        } else {
            error_log("更新科室数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 根据科室ID删除科室。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $departmentId 要删除的科室ID。
 * @return bool 删除成功返回true，失败返回false。
 */
function deleteDepartment(PDO $pdo, int $departmentId): bool {
    $sql = "DELETE FROM departments WHERE id = ?";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$departmentId]);
    } catch (PDOException $e) {
        error_log("删除科室失败: " . $e->getMessage() . ". 可能是因为该科室仍被其他记录引用（如历史挂号记录）。");
        return false;
    }
}

?>
