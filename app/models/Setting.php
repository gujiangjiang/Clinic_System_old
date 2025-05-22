<?php
// 文件路径: app/models/Setting.php
// 描述: 系统设置相关的数据库操作 (版本3 - 确保更新 hospital_logo_path)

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
    if (array_key_exists('hospital_secondary_name', $data)) { 
        $fields[] = 'hospital_secondary_name = :hospital_secondary_name';
        $params[':hospital_secondary_name'] = trim($data['hospital_secondary_name']);
    }
    if (isset($data['timezone'])) {
        $fields[] = 'timezone = :timezone';
        $params[':timezone'] = $data['timezone'];
    }
    if (array_key_exists('copyright_text', $data)) { 
        $fields[] = 'copyright_text = :copyright_text';
        $params[':copyright_text'] = trim($data['copyright_text']);
    }
    // 新增：处理 hospital_logo_path
    if (array_key_exists('hospital_logo_path', $data)) {
        $fields[] = 'hospital_logo_path = :hospital_logo_path';
        // $data['hospital_logo_path'] 可以是文件名，也可以是 null (当移除LOGO时)
        $params[':hospital_logo_path'] = $data['hospital_logo_path']; 
    }
    
    // initial_setup_complete 通常在 setup_admin.php 中处理，这里不应被用户修改
    // admin_username 和 admin_password_hash 通过专门的密码修改流程处理

    if (empty($fields)) {
        // 没有有效的字段需要更新，但如果只是上传或移除了LOGO，而其他文本字段未变，
        // 且 hospital_logo_path 已被正确加入 $fields，则不应返回true。
        // 只有当 $settingsDataToUpdate 传递给此函数时，它至少应包含一个要更新的字段。
        // 如果 $fields 为空，意味着传递的 $data 中没有可识别的要更新的键。
        error_log("updateSystemSettings: 没有有效的字段需要更新。传入数据: " . print_r($data, true));
        return false; // 或者根据业务逻辑，如果允许只更新LOGO而不修改其他文本，则此检查可能需要调整
    }

    // updated_at 由数据库触发器自动更新 (如果已配置)
    // 如果没有触发器，则应在此处添加:
    // $fields[] = 'updated_at = :updated_at';
    // $params[':updated_at'] = get_utc_now_string(); // 假设有 get_utc_now_string() 辅助函数

    $sql = "UPDATE settings SET " . implode(', ', $fields) . " WHERE id = 1"; 
    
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
 * @param PDO $pdo PDO数据库连接对象。
 * @return array|false 返回包含 admin_username 和 admin_password_hash 的数组，或失败时返回false。
 */
function getAdminLoginSettings(PDO $pdo) {
    try {
        $admin_username_const = defined('SUPER_ADMIN_USERNAME') ? SUPER_ADMIN_USERNAME : 'admin';
        $stmt = $pdo->prepare("SELECT admin_username, admin_password_hash FROM settings WHERE admin_username = :admin_username LIMIT 1");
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
