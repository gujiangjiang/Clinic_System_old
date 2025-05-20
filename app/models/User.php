<?php
// 文件路径: app/models/User.php
// 描述: 用户模型，用于处理与用户数据相关的数据库操作

// 引入数据库辅助函数以便获取PDO连接
require_once __DIR__ . '/../helpers/database_helper.php';

/**
 * 获取所有系统用户的信息 (不包括 'admin' 超级管理员，因其不在 users 表)。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @return array 返回包含所有用户信息的数组，如果出错或没有用户则返回空数组。
 */
function getAllUsers(PDO $pdo): array {
    try {
        // 查询 users 表中的所有用户，并关联查询其所属科室的名称
        // ORDER BY id DESC 表示后创建的用户显示在前面
        $stmt = $pdo->query(
            "SELECT u.id, u.username, u.full_name, u.role, u.title, d.name as department_name, u.is_active, u.theme_preference, u.created_at
             FROM users u
             LEFT JOIN departments d ON u.department_id = d.id
             ORDER BY u.id DESC"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // 在实际应用中，应该记录错误日志
        error_log("获取所有用户失败: " . $e->getMessage());
        return []; // 返回空数组表示失败或无数据
    }
}

/**
 * 根据用户ID获取单个用户的信息。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $userId 用户ID。
 * @return array|false 返回用户信息数组，如果未找到则返回false。
 */
function getUserById(PDO $pdo, int $userId) {
    try {
        $stmt = $pdo->prepare(
            "SELECT u.id, u.username, u.full_name, u.role, u.department_id, u.title, d.name as department_name, u.is_active, u.theme_preference
             FROM users u
             LEFT JOIN departments d ON u.department_id = d.id
             WHERE u.id = ?"
        );
        $stmt->execute([$userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("根据ID获取用户失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 创建一个新用户。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param array $userData 包含用户数据的数组 (username, password, full_name, role, department_id, title, is_active, theme_preference)。
 * @return int|false 新创建用户的ID，如果失败则返回false。
 */
function createUser(PDO $pdo, array $userData): mixed {
    // 引入认证辅助函数以哈希密码
    require_once __DIR__ . '/../helpers/auth_helper.php';

    if (empty($userData['username']) || empty($userData['password']) || empty($userData['full_name']) || empty($userData['role'])) {
        error_log("创建用户失败：缺少必要字段。");
        return false;
    }

    $hashed_password = hash_password($userData['password']);

    $sql = "INSERT INTO users (username, password_hash, full_name, role, department_id, title, is_active, theme_preference)
            VALUES (:username, :password_hash, :full_name, :role, :department_id, :title, :is_active, :theme_preference)";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':username' => $userData['username'],
            ':password_hash' => $hashed_password,
            ':full_name' => $userData['full_name'],
            ':role' => $userData['role'],
            ':department_id' => $userData['department_id'] ?? null, // 可选字段
            ':title' => $userData['title'] ?? null,                 // 可选字段
            ':is_active' => $userData['is_active'] ?? 1,           // 默认为激活
            ':theme_preference' => $userData['theme_preference'] ?? 'auto' // 默认主题
        ]);
        return $pdo->lastInsertId(); // 返回新插入记录的ID
    } catch (PDOException $e) {
        // 检查是否因为 UNIQUE 约束冲突 (例如用户名已存在)
        if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
             error_log("创建用户失败：用户名 '" . $userData['username'] . "' 已存在。");
        } else {
            error_log("创建用户数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 更新现有用户信息。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $userId 要更新的用户ID。
 * @param array $userData 包含要更新的用户数据的数组。密码字段可选，如果提供则更新。
 * @return bool 更新成功返回true，失败返回false。
 */
function updateUser(PDO $pdo, int $userId, array $userData): bool {
    require_once __DIR__ . '/../helpers/auth_helper.php';

    // 构建 SQL 更新语句
    $fields = [];
    $params = [':id' => $userId];

    if (!empty($userData['username'])) {
        $fields[] = 'username = :username';
        $params[':username'] = $userData['username'];
    }
    if (!empty($userData['full_name'])) {
        $fields[] = 'full_name = :full_name';
        $params[':full_name'] = $userData['full_name'];
    }
    if (!empty($userData['role'])) {
        $fields[] = 'role = :role';
        $params[':role'] = $userData['role'];
    }
    // 注意: department_id 可以设为 null
    if (array_key_exists('department_id', $userData)) {
        $fields[] = 'department_id = :department_id';
        $params[':department_id'] = $userData['department_id'];
    }
    if (array_key_exists('title', $userData)) {
        $fields[] = 'title = :title';
        $params[':title'] = $userData['title'];
    }
    if (isset($userData['is_active'])) { // is_active 可以是 0
        $fields[] = 'is_active = :is_active';
        $params[':is_active'] = (int)$userData['is_active'];
    }
    if (!empty($userData['theme_preference'])) {
        $fields[] = 'theme_preference = :theme_preference';
        $params[':theme_preference'] = $userData['theme_preference'];
    }
    if (!empty($userData['password'])) {
        $fields[] = 'password_hash = :password_hash';
        $params[':password_hash'] = hash_password($userData['password']);
    }

    if (empty($fields)) {
        return false; // 没有要更新的字段
    }

    $sql = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = :id";

    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
             error_log("更新用户失败：用户名 '" . ($userData['username'] ?? '') . "' 可能已存在。");
        } else {
            error_log("更新用户数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 根据用户ID删除用户。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $userId 要删除的用户ID。
 * @return bool 删除成功返回true，失败返回false。
 */
function deleteUser(PDO $pdo, int $userId): bool {
    // 防止删除自己 (如果需要此逻辑)
    // if (get_current_user_id() === $userId) { return false; }

    $sql = "DELETE FROM users WHERE id = ?";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$userId]);
    } catch (PDOException $e) {
        error_log("删除用户失败: " . $e->getMessage());
        return false;
    }
}

?>
