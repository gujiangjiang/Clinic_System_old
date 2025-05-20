<?php
// 文件路径: app/models/User.php
// 描述: 用户模型 (版本7 - 从 createUser/updateUser 中移除内部事务管理)

require_once __DIR__ . '/../helpers/database_helper.php';

/**
 * 获取所有系统用户的信息。
 * @param PDO $pdo PDO数据库连接对象。
 * @return array
 */
function getAllUsers(PDO $pdo): array {
    try {
        $sql = "SELECT u.id, u.username, u.full_name, u.role, u.title, 
                       d.name as department_name, u.department_id as primary_department_id,
                       u.is_active, u.theme_preference, u.created_at
                FROM users u
                LEFT JOIN departments d ON u.department_id = d.id
                ORDER BY u.id DESC";
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取所有用户失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 根据用户ID获取单个用户的信息。
 * @param PDO $pdo
 * @param int $userId
 * @return array|false
 */
function getUserById(PDO $pdo, int $userId) {
    try {
        $stmt = $pdo->prepare(
            "SELECT u.id, u.username, u.full_name, u.role, u.department_id, u.title, 
                    d.name as department_name, u.is_active, u.theme_preference
             FROM users u
             LEFT JOIN departments d ON u.department_id = d.id
             WHERE u.id = ?"
        );
        $stmt->execute([$userId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取用户失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 获取指定医生用户关联的所有科室ID。
 * @param PDO $pdo
 * @param int $doctorId
 * @return array 返回科室ID数组。
 */
function getDoctorAssignedDepartmentIds(PDO $pdo, int $doctorId): array {
    try {
        $stmt = $pdo->prepare("SELECT department_id FROM doctor_departments WHERE user_id = ?");
        $stmt->execute([$doctorId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        error_log("获取医生关联科室ID失败 (Doctor ID: {$doctorId}): " . $e->getMessage());
        return [];
    }
}

/**
 * 获取指定医生用户关联的所有激活的科室信息 (ID 和 Name)。
 * @param PDO $pdo
 * @param int $doctorId
 * @return array 返回包含科室ID和名称的数组。
 */
function getDoctorActiveDepartments(PDO $pdo, int $doctorId): array {
    try {
        $sql = "SELECT dd.department_id, d.name as department_name
                FROM doctor_departments dd
                JOIN departments d ON dd.department_id = d.id
                WHERE dd.user_id = ? AND d.is_active = 1
                ORDER BY d.name ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$doctorId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取医生激活的科室列表失败 (Doctor ID: {$doctorId}): " . $e->getMessage());
        return [];
    }
}


/**
 * 清除指定医生用户的所有科室关联。
 * @param PDO $pdo
 * @param int $doctorId
 * @return bool
 */
function clearDoctorDepartmentAssignments(PDO $pdo, int $doctorId): bool {
    try {
        $stmt = $pdo->prepare("DELETE FROM doctor_departments WHERE user_id = ?");
        return $stmt->execute([$doctorId]);
    } catch (PDOException $e) {
        error_log("清除医生科室关联失败 (Doctor ID: {$doctorId}): " . $e->getMessage());
        // 重新抛出异常，以便外部事务可以捕获并回滚
        throw $e; 
    }
}

/**
 * 为指定医生用户分配科室。
 * 注意：此函数不处理事务，应由调用它的函数管理事务。
 * @param PDO $pdo
 * @param int $doctorId
 * @param array $departmentIds 科室ID数组。
 * @return bool
 */
function assignDoctorToDepartments(PDO $pdo, int $doctorId, array $departmentIds): bool {
    try {
        clearDoctorDepartmentAssignments($pdo, $doctorId); 
        if (!empty($departmentIds)) {
            $sql = "INSERT INTO doctor_departments (user_id, department_id) VALUES (:user_id, :department_id)";
            $stmt = $pdo->prepare($sql);
            foreach ($departmentIds as $deptId) {
                if (!empty($deptId)) { 
                    $stmt->execute([':user_id' => $doctorId, ':department_id' => (int)$deptId]);
                }
            }
        }
        return true;
    } catch (PDOException $e) {
        error_log("在 assignDoctorToDepartments 中为医生分配科室失败 (Doctor ID: {$doctorId}): " . $e->getMessage());
        throw $e; 
    }
}


/**
 * 创建一个新用户。
 * 如果是医生角色，并且提供了多个科室，则会更新 doctor_departments 表。
 * 注意：此函数不管理事务，应由调用方处理事务。
 *
 * @param PDO $pdo
 * @param array $userData
 * @param array $assignedDepartmentIds (可选) 仅当角色为医生时使用，包含科室ID数组。
 * @return string|false Inserted user ID or false on failure.
 * @throws PDOException 如果数据库操作失败。
 */
function createUser(PDO $pdo, array $userData, array $assignedDepartmentIds = []) {
    require_once __DIR__ . '/../helpers/auth_helper.php';

    if (empty($userData['username']) || empty($userData['password']) || empty($userData['full_name']) || empty($userData['role'])) {
        error_log("创建用户失败：缺少必要字段。");
        return false; // 或者抛出InvalidArgumentException
    }

    $hashed_password = hash_password($userData['password']);
    $primaryDepartmentId = null;
    if ($userData['role'] === 'doctor') {
        if (count($assignedDepartmentIds) === 1) {
            $primaryDepartmentId = (int)$assignedDepartmentIds[0];
        } elseif (count($assignedDepartmentIds) > 1) {
            $primaryDepartmentId = null; 
        }
    } else {
        $primaryDepartmentId = isset($userData['department_id']) && $userData['department_id'] !== '' ? (int)$userData['department_id'] : null;
    }

    $sql = "INSERT INTO users (username, password_hash, full_name, role, department_id, title, is_active, theme_preference)
            VALUES (:username, :password_hash, :full_name, :role, :department_id, :title, :is_active, :theme_preference)";
    
    // 移除了此处的 $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':username' => $userData['username'],
            ':password_hash' => $hashed_password,
            ':full_name' => $userData['full_name'],
            ':role' => $userData['role'],
            ':department_id' => $primaryDepartmentId,
            ':title' => $userData['title'] ?? null,
            ':is_active' => $userData['is_active'] ?? 1,
            ':theme_preference' => $userData['theme_preference'] ?? 'auto'
        ]);
        $userId = $pdo->lastInsertId();

        if (!$userId || $userId === "0") {
            // 抛出异常而不是直接返回false，以便外部事务可以捕获
            throw new PDOException("创建用户记录失败，未能获取用户ID。");
        }
        $userIdStr = (string)$userId;

        if ($userData['role'] === 'doctor' && !empty($assignedDepartmentIds)) {
            // assignDoctorToDepartments 现在如果失败会抛出异常
            assignDoctorToDepartments($pdo, (int)$userIdStr, $assignedDepartmentIds);
        }
        
        // 移除了此处的 $pdo->commit();
        return $userIdStr;

    } catch (PDOException $e) {
        // 移除了此处的 $pdo->rollBack();
        // 重新抛出异常，让调用方处理事务回滚
        error_log("createUser 模型函数内部错误: " . $e->getMessage()); // 记录具体错误
        throw $e; 
    }
}

/**
 * 更新现有用户信息。
 * 注意：此函数不管理事务，应由调用方处理事务。
 * @param PDO $pdo
 * @param int $userId
 * @param array $userData
 * @param array $assignedDepartmentIds (可选) 仅当角色为医生时使用。
 * @return bool
 * @throws PDOException 如果数据库操作失败。
 */
function updateUser(PDO $pdo, int $userId, array $userData, array $assignedDepartmentIds = []): bool {
    require_once __DIR__ . '/../helpers/auth_helper.php';

    $fields = [];
    $params = [':id' => $userId];

    if (isset($userData['full_name'])) {
        $fields[] = 'full_name = :full_name';
        $params[':full_name'] = trim($userData['full_name']);
    }
    if (isset($userData['role'])) {
        $fields[] = 'role = :role';
        $params[':role'] = $userData['role'];
    }
    
    $primaryDepartmentId = null;
    if (($userData['role'] ?? null) === 'doctor') {
        if (count($assignedDepartmentIds) === 1) {
            $primaryDepartmentId = (int)$assignedDepartmentIds[0];
        } elseif (count($assignedDepartmentIds) > 1) {
            $primaryDepartmentId = null;
        }
        if (isset($userData['role'])) { 
             $fields[] = 'department_id = :department_id';
             $params[':department_id'] = $primaryDepartmentId;
        }
    } elseif (array_key_exists('department_id', $userData)) { 
        $fields[] = 'department_id = :department_id';
        $params[':department_id'] = ($userData['department_id'] === '' || $userData['department_id'] === null) ? null : (int)$userData['department_id'];
    }

    if (array_key_exists('title', $userData)) {
        $fields[] = 'title = :title';
        $params[':title'] = $userData['title'] ?? null;
    }
    if (isset($userData['is_active'])) {
        $fields[] = 'is_active = :is_active';
        $params[':is_active'] = (int)$userData['is_active'];
    }
    if (isset($userData['theme_preference'])) {
        $fields[] = 'theme_preference = :theme_preference';
        $params[':theme_preference'] = $userData['theme_preference'];
    }
    if (!empty($userData['password'])) {
        $fields[] = 'password_hash = :password_hash';
        $params[':password_hash'] = hash_password($userData['password']);
    }

    // 移除了此处的 $pdo->beginTransaction();
    try {
        if (!empty($fields)) {
            $sql = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = :id";
            $stmt = $pdo->prepare($sql);
            if (!$stmt->execute($params)) {
                // 抛出异常而不是直接返回false
                throw new PDOException("更新用户主表信息失败。");
            }
        }

        if (($userData['role'] ?? null) === 'doctor' && isset($_POST['departments'])) { 
            assignDoctorToDepartments($pdo, $userId, $assignedDepartmentIds);
        } elseif (($userData['role'] ?? null) !== 'doctor') {
            clearDoctorDepartmentAssignments($pdo, $userId);
        }
        
        // 移除了此处的 $pdo->commit();
        return true;

    } catch (PDOException $e) {
        // 移除了此处的 $pdo->rollBack();
        error_log("updateUser 模型函数内部错误: " . $e->getMessage());
        throw $e;
    }
}

/**
 * 根据用户ID删除用户。
 * @param PDO $pdo
 * @param int $userId
 * @return bool
 */
function deleteUser(PDO $pdo, int $userId): bool {
    $sql = "DELETE FROM users WHERE id = ?";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$userId]);
    } catch (PDOException $e) {
        error_log("删除用户失败: " . $e->getMessage());
        return false; // 或者也向上抛出异常
    }
}

?>
