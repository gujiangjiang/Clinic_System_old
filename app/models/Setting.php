<?php
// 文件路径: app/models/Setting.php
// 描述: 系统设置模型，用于处理与settings表相关的数据库操作

/**
 * 获取当前系统设置。
 * settings表通常只有一行记录 (id=1)。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @return array|false 返回包含设置信息的数组，如果出错或未找到则返回false。
 */
function getSystemSettings(PDO $pdo) {
    try {
        $stmt = $pdo->query("SELECT id, hospital_name, hospital_secondary_name, hospital_logo_path, timezone, admin_username, initial_setup_complete FROM settings WHERE id = 1");
        $settings = $stmt->fetch(PDO::FETCH_ASSOC);
        return $settings === false ? false : $settings;
    } catch (PDOException $e) {
        error_log("获取系统设置失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 更新系统设置。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @param array $settingsData 包含要更新的设置数据的数组。
 * 键可以是 'hospital_name', 'hospital_secondary_name', 
 * 'hospital_logo_path', 'timezone'。
 * @return bool 更新成功返回true，失败返回false。
 */
function updateSystemSettings(PDO $pdo, array $settingsData): bool {
    if (empty($settingsData)) {
        return true; // 没有要更新的数据
    }

    $fields = [];
    $params = [];

    if (array_key_exists('hospital_name', $settingsData)) {
        $fields[] = 'hospital_name = :hospital_name';
        $params[':hospital_name'] = trim($settingsData['hospital_name']);
    }
    if (array_key_exists('hospital_secondary_name', $settingsData)) {
        $fields[] = 'hospital_secondary_name = :hospital_secondary_name';
        $params[':hospital_secondary_name'] = trim($settingsData['hospital_secondary_name']);
    }
    if (array_key_exists('hospital_logo_path', $settingsData)) {
        // 如果值为null，表示要清除logo路径
        $fields[] = 'hospital_logo_path = :hospital_logo_path';
        $params[':hospital_logo_path'] = $settingsData['hospital_logo_path'] === '' ? null : trim($settingsData['hospital_logo_path']);
    }
    if (array_key_exists('timezone', $settingsData)) {
        $fields[] = 'timezone = :timezone';
        $params[':timezone'] = trim($settingsData['timezone']);
    }
    // admin_password_hash 和 initial_setup_complete 通常不在此处更新

    if (empty($fields)) {
        return true; // 没有有效字段更新
    }

    $sql = "UPDATE settings SET " . implode(', ', $fields) . " WHERE id = 1"; // 假设设置总是在 id=1 的行

    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        error_log("更新系统设置数据库操作失败: " . $e->getMessage());
        return false;
    }
}

?>
