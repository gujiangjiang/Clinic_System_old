<?php
// 文件路径: app/helpers/datetime_helper.php
// 描述: 日期时间处理相关的辅助函数 (确保第二个参数是可空的字符串)

/**
 * 将数据库中存储的UTC时间字符串转换为用户配置的显示时区的时间字符串。
 *
 * @param string|null $db_utc_datetime_str 从数据库获取的UTC时间字符串 (格式: 'Y-m-d H:i:s')。
 * @param string|null $display_timezone_str 目标显示时区字符串 (例如 'Asia/Shanghai')。如果为null，则使用PHP默认时区。
 * @param string $format 输出日期时间的格式。
 * @return string 格式化后的本地时间字符串，如果输入无效则返回空字符串或错误提示。
 */
function format_datetime_for_display(?string $db_utc_datetime_str, ?string $display_timezone_str = null, string $format = 'Y-m-d H:i:s'): string {
    if (empty($db_utc_datetime_str) || $db_utc_datetime_str === '0000-00-00 00:00:00') {
        return ''; 
    }

    try {
        $utc_dt = new DateTime($db_utc_datetime_str, new DateTimeZone('UTC'));

        if ($display_timezone_str === null) {
            $display_timezone_str = date_default_timezone_get();
        }
        
        try {
            $target_tz = new DateTimeZone($display_timezone_str);
        } catch (Exception $e) {
            error_log("无效的目标时区字符串 '{$display_timezone_str}'，回退到UTC显示。错误: " . $e->getMessage());
            $target_tz = new DateTimeZone('UTC');
        }

        $utc_dt->setTimezone($target_tz);
        return $utc_dt->format($format);

    } catch (Exception $e) {
        error_log("格式化UTC日期时间 '{$db_utc_datetime_str}' 到时区 '{$display_timezone_str}' 失败: " . $e->getMessage());
        return $db_utc_datetime_str . ' (时间转换错误)'; 
    }
}

/**
 * 获取当前的UTC时间字符串。
 * @return string 当前UTC时间，格式为 'Y-m-d H:i:s'。
 */
function get_utc_now_string(): string {
    return (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
}

?>
