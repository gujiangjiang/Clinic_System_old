<?php
// 文件路径: app/models/Setting.php
// 描述: 系统设置相关的数据库操作 (版本2 - 添加 getAdminLoginSettings)

/**
 * 获取系统设置。
 * 通常系统设置只有一行记录。
 * @param PDO $pdo PDO数据库连接对象。
 * @return array|false 返回包含系统设置的关联数组，或在失败时返回false。
 */
function getSystemSettings(PDO $pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM settings WHERE id = 1 LIMIT 1"); // 假设设置总是在 id=1 的记录中
        $settings = $stmt->fetch(PDO::FETCH_ASSOC);
        return $settings === false ? false : $settings;
    } catch (PDOException $e) {
        error_log("获取系统设置失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 更新系统设置。
 * @param PDO $pdo PDO数据库连接对象。
 * @param array $data 包含要更新的设置数据的关联数组。
 * @return bool 更新成功返回true，失败返回false。
 */
function updateSystemSettings(PDO $pdo, array $data): bool {
    $fields = [];
    $params = [];

    if (isset($data['hospital_name'])) {
        $fields[] = 'hospital_name = :hospital_name';
        $params[':hospital_name'] = trim($data['hospital_name']);
    }
    if (array_key_exists('hospital_secondary_name', $data)) { // 允许设置为空
        $fields[] = 'hospital_secondary_name = :hospital_secondary_name';
        $params[':hospital_secondary_name'] = trim($data['hospital_secondary_name']);
    }
    if (isset($data['timezone'])) {
        $fields[] = 'timezone = :timezone';
        $params[':timezone'] = $data['timezone'];
    }
    if (array_key_exists('copyright_text', $data)) { // 允许设置为空
        $fields[] = 'copyright_text = :copyright_text';
        $params[':copyright_text'] = trim($data['copyright_text']);
    }
    // hospital_logo_path 通常通过单独的文件上传逻辑处理，这里不直接更新路径字符串
    // initial_setup_complete 通常在 setup_admin.php 中处理

    if (empty($fields)) {
        return true; // 没有要更新的字段
    }

    // 总是更新 updated_at (如果使用数据库触发器，则不需要这行)
    // 如果不使用触发器，则需要在此处添加 'updated_at = CURRENT_TIMESTAMP' 或PHP生成的UTC时间
    // $fields[] = 'updated_at = CURRENT_TIMESTAMP'; // 或者使用 get_utc_now_string()

    $sql = "UPDATE settings SET " . implode(', ', $fields) . " WHERE id = 1"; // 假设设置总是在 id=1
    
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        error_log("更新系统设置失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 获取管理员登录设置 (用户名和密码哈希)。
 * 这是专门为管理员密码修改功能添加的。
 * @param PDO $pdo PDO数据库连接对象。
 * @return array|false 返回包含 admin_username 和 admin_password_hash 的数组，或失败时返回false。
 */
function getAdminLoginSettings(PDO $pdo) {
    try {
        // 假设 settings 表中 admin_username 是固定的 'admin'，或者可以从配置中读取
        // 这里我们直接查询 admin_username 和 admin_password_hash
        $stmt = $pdo->prepare("SELECT admin_username, admin_password_hash FROM settings WHERE admin_username = :admin_username LIMIT 1");
        // 使用常量 SUPER_ADMIN_USERNAME (应在 config/app.php 定义)
        $admin_username_const = defined('SUPER_ADMIN_USERNAME') ? SUPER_ADMIN_USERNAME : 'admin';
        $stmt->execute([':admin_username' => $admin_username_const]);
        $settings = $stmt->fetch(PDO::FETCH_ASSOC);
        return $settings === false ? false : $settings;
    } catch (PDOException $e) {
        error_log("获取管理员登录设置失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 更新管理员在 settings 表中的密码哈希。
 * 这个函数在 setup_admin.php 和管理员修改自身密码时都会用到。
 * @param PDO $pdo
 * @param string $adminUsername
 * @param string $newPasswordHash
 * @return bool
 */
function updateAdminPasswordInSettings(PDO $pdo, string $adminUsername, string $newPasswordHash): bool {
    try {
        $stmt = $pdo->prepare("UPDATE settings SET admin_password_hash = :password_hash WHERE admin_username = :username");
        $stmt->execute([
            ':password_hash' => $newPasswordHash,
            ':username' => $adminUsername
        ]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log("在settings表中更新管理员密码哈希失败: " . $e->getMessage());
        return false;
    }
}

?>
