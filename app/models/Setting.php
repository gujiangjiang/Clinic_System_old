<?php
// 文件路径: app/models/Setting.php
// 描述: 系统设置模型 (版本2 - 添加页脚版权文本处理)

/**
 * 获取当前系统设置。
 * settings表通常只有一行记录 (id=1)。
 *
 * @param PDO $pdo PDO数据库连接对象。
 * @return array|false 返回包含设置信息的数组，如果出错或未找到则返回false。
 */
function getSystemSettings(PDO $pdo) {
    try {
        // 确保查询所有需要的字段，包括新的 copyright_text
        $stmt = $pdo->query("SELECT id, hospital_name, hospital_secondary_name, hospital_logo_path, timezone, admin_username, initial_setup_complete, copyright_text FROM settings WHERE id = 1");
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
 * 'hospital_logo_path', 'timezone', 'copyright_text'。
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
        $fields[] = 'hospital_logo_path = :hospital_logo_path';
        $params[':hospital_logo_path'] = $settingsData['hospital_logo_path'] === '' ? null : trim($settingsData['hospital_logo_path']);
    }
    if (array_key_exists('timezone', $settingsData)) {
        $fields[] = 'timezone = :timezone';
        $params[':timezone'] = trim($settingsData['timezone']);
    }
    if (array_key_exists('copyright_text', $settingsData)) { // 新增对 copyright_text 的处理
        $fields[] = 'copyright_text = :copyright_text';
        $params[':copyright_text'] = trim($settingsData['copyright_text']);
    }


    if (empty($fields)) {
        return true; // 没有有效字段更新
    }

    // 确保 updated_at 字段也会被更新 (如果 settings 表有 updated_at 和相应的触发器)
    // 如果没有触发器，可以在这里手动添加 updated_at = CURRENT_TIMESTAMP
    // $fields[] = 'updated_at = CURRENT_TIMESTAMP'; // 如果需要手动更新

    $sql = "UPDATE settings SET " . implode(', ', $fields) . " WHERE id = 1";

    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        error_log("更新系统设置数据库操作失败: " . $e->getMessage());
        return false;
    }
}

?>
