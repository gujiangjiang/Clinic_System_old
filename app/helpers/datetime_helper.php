<?php
// 文件路径: app/helpers/datetime_helper.php
// 描述: 日期时间处理相关的辅助函数 (简化版，用于显示)

/**
 * 将数据库中存储的UTC时间字符串转换为用户配置的显示时区的时间字符串。
 *
 * @param string|null $db_utc_datetime_str 从数据库获取的UTC时间字符串 (格式: 'Y-m-d H:i:s')。
 * @param string $format 输出日期时间的格式。
 * @return string 格式化后的本地时间字符串，如果输入无效则返回空字符串或错误提示。
 */
function format_datetime_for_display(?string $db_utc_datetime_str, string $format = 'Y-m-d H:i:s'): string {
    if (empty($db_utc_datetime_str) || $db_utc_datetime_str === '0000-00-00 00:00:00') {
        return ''; // 或者返回 'N/A', '未记录' 等
    }

    try {
        // 1. 创建 DateTime 对象，并明确指定输入的字符串是 UTC 时间
        $utc_dt = new DateTime($db_utc_datetime_str, new DateTimeZone('UTC'));

        // 2. 获取在 index.php 中通过 date_default_timezone_set() 设置的PHP默认显示时区
        $display_timezone_str = date_default_timezone_get();
        
        // 确保目标时区有效
        try {
            $target_tz = new DateTimeZone($display_timezone_str);
        } catch (Exception $e) {
            // 如果 session/setting 中的时区无效，记录错误并回退到UTC显示
            error_log("无效的显示时区字符串 '{$display_timezone_str}' (来自 date_default_timezone_get())，回退到UTC显示。错误: " . $e->getMessage());
            $target_tz = new DateTimeZone('UTC');
        }

        // 3. 将 DateTime 对象转换为目标显示时区
        $utc_dt->setTimezone($target_tz);

        // 4. 按指定格式输出
        return $utc_dt->format($format);

    } catch (Exception $e) {
        error_log("格式化UTC日期时间 '{$db_utc_datetime_str}' 失败: " . $e->getMessage());
        // 返回原始字符串并标记错误，以便调试
        return $db_utc_datetime_str . ' (时间转换错误)'; 
    }
}
?>
