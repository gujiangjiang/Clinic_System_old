<?php
// 文件路径: app/helpers/datetime_helper.php
// 描述: 日期时间处理相关的辅助函数 (版本2 - 添加计算年龄函数)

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

        if ($display_timezone_str === null || trim($display_timezone_str) === '') {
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
 * 将站点时区的自然日 [00:00, 次日 00:00) 转换为 UTC 时间范围字符串。
 * 用于按「站点本地日期」筛选以 UTC 存储的时间戳列（created_at/dispensed_at 等）。
 * @param string $localDate 'Y-m-d' 格式的站点本地日期
 * @return array{0:string,1:string} [起始 UTC, 结束 UTC)
 */
function get_utc_range_for_local_date(string $localDate): array {
    $site_tz = new DateTimeZone(date_default_timezone_get()); // 站点时区（入口已按 settings.timezone 设置）
    $utc_tz = new DateTimeZone('UTC');
    $start = new DateTime($localDate . ' 00:00:00', $site_tz);
    $end = (clone $start)->modify('+1 day');
    $start->setTimezone($utc_tz);
    $end->setTimezone($utc_tz);
    return [$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')];
}

/**
 * 获取当前的UTC时间字符串。
 * @return string 当前UTC时间，格式为 'Y-m-d H:i:s'。
 */
function get_utc_now_string(): string {
    return (new DateTime('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
}

/**
 * 根据出生日期字符串计算当前周岁年龄。
 *
 * @param string $birthDateString 'YYYY-MM-DD' 格式的出生日期字符串。
 * @return int 如果日期有效且不是未来日期，则返回计算出的年龄；如果日期无效或为未来日期，返回 -1。
 */
function calculate_age(string $birthDateString): int {
    if (empty($birthDateString) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDateString)) {
        return -1; //无效格式
    }

    try {
        $birthDate = new DateTime($birthDateString);
        $today = new DateTime('today');

        if ($birthDate > $today) {
            return -1; // 出生日期不能是未来日期
        }

        $age = $today->diff($birthDate)->y;
        return $age;
    } catch (Exception $e) {
        error_log("计算年龄时发生错误 (出生日期: {$birthDateString}): " . $e->getMessage());
        return -1; // 解析日期出错
    }
}

?>
