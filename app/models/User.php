<?php
// 文件路径: app/models/User.php
// 描述: 用户模型 (V11 - 修复了无法更新用户名的问题，并增加了错误处理)

require_once __DIR__ . '/../helpers/auth_helper.php'; // 用于密码哈希

/**
 * 获取所有用户信息。
 * 可以选择是否JOIN科室表以获取用户的主科室名称。
 * @param PDO $pdo PDO数据库连接对象。
 * @param bool $with_department_name (可选) 是否JOIN科室表获取科室名称，默认为false。
 * @return array 返回包含用户信息的数组。
 */
function getAllUsers(PDO $pdo, bool $with_department_name = false): array {
    try {
        $sql = "SELECT u.id, u.username, u.full_name, u.role, u.department_id, u.title, u.is_active, u.created_at, u.updated_at";
        if ($with_department_name) {
            $sql .= ", d.name as department_name "; 
            $sql .= " FROM users u LEFT JOIN departments d ON u.department_id = d.id";
        } else {
            $sql .= " FROM users u";
        }
        $sql .= " ORDER BY
  u.is_active  DESC,
  CASE
    WHEN role = 'admin' THEN 1
    WHEN role = 'receptionist' THEN 2
    WHEN role = 'doctor' THEN 3
    WHEN role = 'nurse' THEN 4
    WHEN role = 'lab_technician' THEN 5
    WHEN role = 'radiology_technician' THEN 6
    WHEN role = 'pharmacist' THEN 7
    ELSE 8
  END ASC,
  u.id ASC; ";
        $stmt = $pdo->query($sql);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        // error_log("getAllUsers (with_department_name: " . ($with_department_name ? 'true':'false') . "): " . print_r($users, true)); // 调试日志
        return $users;
    } catch (PDOException $e) {
        error_log("获取所有用户失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 获取所有用户的详细信息，包括主科室名称和医生分配的多个科室信息（如果适用）。
 * @param PDO $pdo PDO数据库连接对象。
 * @return array 返回包含用户详细信息的数组。
 */
function getAllUsersWithDetails(PDO $pdo): array {
    $users = getAllUsers($pdo, true); // 首先获取包含主科室的用户列表
    if (function_exists('getDoctorAssignedDepartments')) {
        foreach ($users as $key => $user) {
            // 确保常量已定义 (应在 config/app.php 中)
            if (defined('ROLE_DOCTOR') && $user['role'] === ROLE_DOCTOR) { 
                $users[$key]['assigned_departments'] = getDoctorAssignedDepartments($pdo, $user['id']);
            } else {
                $users[$key]['assigned_departments'] = []; // 非医生用户没有分配的额外科室
            }
        }
    } else {
        error_log("User.php - getAllUsersWithDetails: 函数 getDoctorAssignedDepartments 未找到。");
    }
    return $users;
}


/**
 * 根据用户ID获取单个用户信息。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $userId 用户ID。
 * @return array|false 如果找到用户则返回用户信息数组，否则返回false。
 */
function getUserById(PDO $pdo, int $userId) {
    try {
        $stmt = $pdo->prepare("SELECT u.id, u.username, u.full_name, u.role, u.department_id, u.title, u.is_active, u.password_hash, d.name as department_name FROM users u LEFT JOIN departments d ON u.department_id = d.id WHERE u.id = ?");
        $stmt->execute([$userId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取用户失败 (ID: {$userId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 根据用户名获取用户信息 (主要用于登录验证)。
 * @param PDO $pdo PDO数据库连接对象。
 * @param string $username 用户名。
 * @return array|false 如果找到用户则返回用户信息数组，否则返回false。
 */
function getUserByUsername(PDO $pdo, string $username) {
    try {
        $stmt = $pdo->prepare("SELECT id, username, password_hash, role, full_name, is_active FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据用户名获取用户失败 (Username: {$username}): " . $e->getMessage());
        return false;
    }
}

/**
 * 创建新用户 (已优化)。
 * 此函数现在不再自行管理事务，应由调用它的上层代码负责事务处理。
 * @param PDO $pdo PDO数据库连接对象。
 * @param array $userData 包含用户数据的数组。
 * @param array $assigned_department_ids (可选) 为医生角色分配的科室ID数组。
 * @return string|false 成功则返回新创建用户的ID，失败则返回false。
 * @throws Exception 如果数据库操作失败，则抛出异常。
 */
function createUser(PDO $pdo, array $userData, array $assigned_department_ids = []) {
    // 验证必要字段
    if (empty($userData['username']) || empty($userData['password']) || empty($userData['full_name']) || empty($userData['role'])) {
        error_log("创建用户失败：必填字段（用户名、密码、全名、角色）为空。");
        return false;
    }
    // 验证密码长度
    if (strlen($userData['password']) < 6) {
        error_log("创建用户失败：密码长度至少为6位。");
        return false;
    }

    $hashed_password = hash_password($userData['password']);
    
    $sql = "INSERT INTO users (username, password_hash, full_name, role, department_id, title, is_active) 
            VALUES (:username, :password_hash, :full_name, :role, :department_id, :title, :is_active)";
    
    // 关键修复：移除此处的事务管理 (beginTransaction, commit, rollBack)
    // 事务应由调用者（如 setup_admin.php 或 AdminController.php）管理。
    try {
        $stmt = $pdo->prepare($sql);
        // 关键修复：使用空合并运算符 (??) 为可选字段提供默认值 NULL，避免 "Undefined index" 错误。
        $success = $stmt->execute([
            ':username' => $userData['username'],
            ':password_hash' => $hashed_password,
            ':full_name' => $userData['full_name'],
            ':role' => $userData['role'],
            ':department_id' => $userData['department_id'] ?? null,
            ':title' => $userData['title'] ?? null,
            ':is_active' => $userData['is_active'] ?? 1
        ]);

        if (!$success) {
            throw new Exception("执行用户插入语句失败。");
        }

        $userId = $pdo->lastInsertId();
        if (!$userId || $userId === "0") {
            throw new Exception("创建用户主记录失败，未能获取 lastInsertId。可能是用户名已存在。");
        }

        // 如果是医生角色，并且提供了分配的科室ID
        if (defined('ROLE_DOCTOR') && $userData['role'] === ROLE_DOCTOR && !empty($assigned_department_ids)) {
            if (function_exists('assignDepartmentsToDoctor')) {
                 if (!assignDepartmentsToDoctor($pdo, (int)$userId, $assigned_department_ids)) {
                     throw new Exception("为新创建的医生分配科室失败。");
                 }
            } else {
                 error_log("User.php - createUser: 函数 assignDepartmentsToDoctor 未找到。");
            }
        }
        
        return (string)$userId;

    } catch (Exception $e) {
        // 不再回滚事务，而是将异常向上抛出，由调用者处理
        error_log("创建用户数据库操作失败 (Username: {$userData['username']}): " . $e->getMessage());
        // 抛出异常，让上层代码的 try-catch 块来捕获并决定是否回滚
        throw $e;
    }
}

/**
 * 更新现有用户信息。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $userId 要更新的用户ID。
 * @param array $userData 包含要更新数据的关联数组。
 * @param array $assigned_department_ids (可选) 为医生角色分配的科室ID数组，默认为空。
 * @return array 结果数组 ['success' => bool, 'message' => string]。
 */
function updateUser(PDO $pdo, int $userId, array $userData, array $assigned_department_ids = []): array
{
    // 移除了此处的调试日志: error_log("User.php - updateUser: 开始更新用户 ID {$userId}...");

    $fields = [];
    $params = [':id' => $userId];

    $currentUserData = getUserById($pdo, $userId);
    if (!$currentUserData) {
        error_log("User.php - updateUser: 未找到用户 ID {$userId}。"); // 保留
        return ['success' => false, 'message' => '未找到要更新的用户。'];
    }
    $original_role = $currentUserData['role'];
    // 移除了此处的调试日志: error_log("User.php - updateUser: 用户 {$userId} 的原始角色: {$original_role}");
    
    // [关键修复] 增加对 username 的处理
    if (isset($userData['username']) && trim($userData['username']) !== '' && trim($userData['username']) !== $currentUserData['username']) {
        $fields[] = 'username = :username';
        $params[':username'] = trim($userData['username']);
    }

    if (isset($userData['full_name']) && trim($userData['full_name']) !== '' && trim($userData['full_name']) !== $currentUserData['full_name']) { 
        $fields[] = 'full_name = :full_name'; 
        $params[':full_name'] = trim($userData['full_name']);
    }
    if (isset($userData['role']) && $userData['role'] !== $original_role) {
        $fields[] = 'role = :role';
        $params[':role'] = $userData['role'];
    }
    if (isset($userData['department_id'])) { 
        $new_dept_id = ($userData['department_id'] === '' || $userData['department_id'] === null) ? null : (int)$userData['department_id'];
        $current_dept_id = isset($currentUserData['department_id']) ? (int)$currentUserData['department_id'] : null;
        if ($new_dept_id !== $current_dept_id) {
            $fields[] = 'department_id = :department_id';
            $params[':department_id'] = $new_dept_id;
        }
    }
    if (isset($userData['title']) && trim($userData['title']) !== $currentUserData['title']) { 
        $fields[] = 'title = :title'; 
        $params[':title'] = trim($userData['title']);
    }
    if (isset($userData['is_active']) && (int)$userData['is_active'] !== (int)$currentUserData['is_active']) { 
        $fields[] = 'is_active = :is_active'; 
        $params[':is_active'] = (int)$userData['is_active'];
    }
    if (isset($userData['password']) && !empty($userData['password'])) {
        $fields[] = 'password_hash = :password_hash';
        $params[':password_hash'] = hash_password($userData['password']);
    }

    $pdo->beginTransaction();
    try {
        $user_table_rows_affected = 0;
        if (!empty($fields)) {
            $sql = "UPDATE users SET " . implode(', ', $fields) . " WHERE id = :id";
            // 移除了此处的调试日志: error_log("User.php - updateUser: Users表SQL: " . $sql);
            // 移除了此处的调试日志: error_log("User.php - updateUser: Users表参数: " . print_r($params, true));
            $stmt = $pdo->prepare($sql);
            if ($stmt->execute($params)) {
                $user_table_rows_affected = $stmt->rowCount();
                // 移除了此处的调试日志: error_log("User.php - updateUser: Users表更新执行。影响行数: " . $user_table_rows_affected);
            } else {
                error_log("User.php - updateUser: Users表更新执行失败。"); // 保留
                throw new PDOException("用户主数据更新执行失败。");
            }
        } else {
            // 移除了此处的调试日志: error_log("User.php - updateUser: Users表中没有字段需要更新，用户ID {$userId}。");
        }

        $department_assignment_changed = false;
        $new_role_for_dept_logic = $userData['role'] ?? $original_role;
        // 移除了此处的调试日志: error_log("User.php - updateUser: 用户 {$userId} 用于科室逻辑的新角色: {$new_role_for_dept_logic}");


        if (defined('ROLE_DOCTOR') && $new_role_for_dept_logic === ROLE_DOCTOR) {
            $current_assigned_depts_ids = getDoctorAssignedDepartmentIds($pdo, $userId); 
            $sorted_current_depts = $current_assigned_depts_ids; sort($sorted_current_depts);
            $sorted_new_depts = $assigned_department_ids; sort($sorted_new_depts);
            
            // 移除了此处的调试日志

            if ($sorted_current_depts !== $sorted_new_depts) {
                $department_assignment_changed = true;
                // 移除了此处的调试日志
            }
            
            if ($department_assignment_changed || ($original_role !== ROLE_DOCTOR && $new_role_for_dept_logic === ROLE_DOCTOR) ) {
                 if (function_exists('assignDepartmentsToDoctor')) {
                    if (!assignDepartmentsToDoctor($pdo, $userId, $assigned_department_ids)) { 
                        throw new Exception("为医生分配科室时出错。");
                    }
                    // 移除了此处的调试日志
                    $department_assignment_changed = true; 
                } else {
                     error_log("User.php - updateUser: 函数 assignDepartmentsToDoctor 未找到。"); // 保留
                }
            } else {
                 // 移除了此处的调试日志
            }
        } elseif ($original_role === ROLE_DOCTOR && (isset($userData['role']) && $userData['role'] !== ROLE_DOCTOR)) {
            if (function_exists('clearDoctorDepartments') && !clearDoctorDepartments($pdo, $userId)) {
                throw new Exception("清除医生旧科室分配时出错。");
            }
            $department_assignment_changed = true;
        }
        // --- 科室分配逻辑结束 ---

        if ($user_table_rows_affected <= 0 && !$department_assignment_changed) {
            $pdo->rollBack(); // 没有变化，回滚事务
            return ['success' => false, 'message' => '数据未作任何更改。'];
        }

        $pdo->commit();
        return ['success' => true, 'message' => '用户信息更新成功！'];

    } catch (PDOException $e) {
        $pdo->rollBack();
        // [关键修复] 捕获唯一性约束错误
        if ($e->getCode() == '23000') {
            return ['success' => false, 'message' => '更新失败：用户名 "' . htmlspecialchars($params[':username'] ?? $userData['username']) . '" 已被其他用户占用。'];
        }
        // 其他数据库错误
        error_log("更新用户时发生数据库错误 (ID: {$userId}): " . $e->getMessage());
        return ['success' => false, 'message' => '更新用户时发生未知的数据库错误。'];
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("更新用户时发生一般错误 (ID: {$userId}): " . $e->getMessage());
        return ['success' => false, 'message' => '更新用户时发生错误：' . $e->getMessage()];
    }
}

/**
 * 更新用户密码。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $userId 用户ID。
 * @param string $newPasswordHash 已经哈希过的新密码。
 * @return bool 成功返回true，失败返回false。
 */
function updateUserPassword(PDO $pdo, int $userId, string $newPasswordHash): bool {
    try {
        $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        return $stmt->execute([$newPasswordHash, $userId]);
    } catch (PDOException $e) {
        error_log("更新用户密码失败 (ID: {$userId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 删除用户。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $userId 要删除的用户ID。
 * @return bool 成功返回true，失败返回false。
 */
function deleteUser(PDO $pdo, int $userId): bool {
    try {
        $pdo->beginTransaction();
        $user = getUserById($pdo, $userId); // 获取用户信息以检查角色
        if ($user && defined('ROLE_DOCTOR') && $user['role'] === ROLE_DOCTOR) {
            if(function_exists('clearDoctorDepartments')){
                clearDoctorDepartments($pdo, $userId); // 先清除医生科室关联
            } else {
                 error_log("User.php - deleteUser: 函数 clearDoctorDepartments 未找到。");
            }
        }
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $result = $stmt->execute([$userId]);
        $pdo->commit();
        return $result;
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("删除用户失败 (ID: {$userId}): " . $e->getMessage());
        return false;
    }
}


/**
 * 为医生分配科室 (先清除旧的，再添加新的)。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $doctorId 医生用户ID。
 * @param array $departmentIds 要分配的科室ID数组。
 * @return bool 成功返回true，失败返回false。
 */
function assignDepartmentsToDoctor(PDO $pdo, int $doctorId, array $departmentIds): bool {
    // 移除了此处的调试日志
    try {
        if (!function_exists('clearDoctorDepartments')) {
            error_log("User.php - assignDepartmentsToDoctor: 函数 clearDoctorDepartments 未找到。"); // 保留
            return false; 
        }
        if (!clearDoctorDepartments($pdo, $doctorId)) {
            error_log("User.php - assignDepartmentsToDoctor: 清除医生 {$doctorId} 的旧科室失败。"); // 保留
        } else {
            // 移除了此处的调试日志
        }

        if (!empty($departmentIds)) {
            $stmt_insert = $pdo->prepare("INSERT INTO doctor_departments (user_id, department_id) VALUES (?, ?)");
            $insert_count = 0;
            foreach ($departmentIds as $deptId) {
                if (!empty($deptId) && is_numeric($deptId)) { 
                    if ($stmt_insert->execute([$doctorId, (int)$deptId])) {
                        $insert_count++;
                    }
                }
            }
            // 移除了此处的调试日志
        } else {
            // 移除了此处的调试日志
        }
        return true; 
    } catch (PDOException $e) {
        error_log("为医生分配科室失败 (Doctor ID: {$doctorId}): " . $e->getMessage()); // 保留
        return false;
    }
}

/**
 * 获取医生被分配的所有科室ID。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $doctorId 医生用户ID。
 * @return array 返回科室ID数组。
 */
function getDoctorAssignedDepartmentIds(PDO $pdo, int $doctorId): array {
    try {
        $stmt = $pdo->prepare("SELECT department_id FROM doctor_departments WHERE user_id = ?");
        $stmt->execute([$doctorId]);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        // 移除了此处的调试日志
        return $ids;
    } catch (PDOException $e) {
        error_log("获取医生已分配科室ID列表失败 (Doctor ID: {$doctorId}): " . $e->getMessage()); // 保留
        return [];
    }
}

/**
 * 获取医生被分配的所有科室的详细信息。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $doctorId 医生用户ID。
 * @return array 返回包含科室ID和名称的数组。
 */
function getDoctorAssignedDepartments(PDO $pdo, int $doctorId): array {
     try {
        $sql = "SELECT d.id as department_id, d.name as department_name 
                FROM doctor_departments dd
                JOIN departments d ON dd.department_id = d.id
                WHERE dd.user_id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$doctorId]);
        $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        // 移除了此处的调试日志
        return $departments;
    } catch (PDOException $e) {
        error_log("获取医生已分配科室详情列表失败 (Doctor ID: {$doctorId}): " . $e->getMessage()); // 保留
        return [];
    }
}

/**
 * 清除指定医生的所有科室分配。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $doctorId 医生用户ID。
 * @return bool 成功返回true，失败返回false。
 */
function clearDoctorDepartments(PDO $pdo, int $doctorId): bool {
    try {
        $stmt = $pdo->prepare("DELETE FROM doctor_departments WHERE user_id = ?");
        $stmt->execute([$doctorId]);
        // 移除了此处的调试日志
        return true; 
    } catch (PDOException $e) {
        error_log("清除医生科室分配失败 (Doctor ID: {$doctorId}): " . $e->getMessage()); // 保留
        return false;
    }
}

/**
 * 获取医生当前有效的工作科室列表 (用于医生选择工作科室)。
 * @param PDO $pdo
 * @param int $doctorId
 * @return array
 */
function getDoctorActiveDepartments(PDO $pdo, int $doctorId): array {
    try {
        $sql = "SELECT d.id as department_id, d.name as department_name
                FROM doctor_departments dd
                JOIN departments d ON dd.department_id = d.id
                WHERE dd.user_id = ? AND d.is_active = 1
                ORDER BY d.name ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$doctorId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取医生激活科室列表失败 (Doctor ID: {$doctorId}): " . $e->getMessage());
        return [];
    }
}

?>
