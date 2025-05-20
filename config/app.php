<?php
// 文件路径: config/app.php
// 描述: 应用程序全局配置文件

// 开启会话，确保在所有需要会话的地方都可用
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// 应用程序名称/标题
define('APP_NAME', '简易门诊一体化系统');

// 应用程序根 URL (如果需要，可以根据实际部署情况修改)
// 例如，如果您的应用部署在 http://localhost/clinic/public/
// 那么 APP_BASE_URL 应该是 '/clinic/public/'
// 如果直接部署在域名根目录，则为 '/'
// 注意末尾的斜杠
// 这个常量主要用于生成URL，确保路径正确
// HTTP_HOST 会给出域名，REQUEST_URI 会给出路径和查询参数
// SCRIPT_NAME 会给出当前脚本的路径，例如 /public/index.php
// dirname($_SERVER['SCRIPT_NAME']) 会给出当前脚本所在的目录，例如 /public
// 如果 index.php 在根目录，则是 /
// 为了简化，我们假设 public 是 Web 服务器的根目录，或者通过 Nginx 配置重写了
// 如果应用在子目录，例如 /clinic/，则需要相应调整
$base_path = dirname($_SERVER['SCRIPT_NAME']);
// 确保 $base_path 总是以 / 结尾，除非它是根目录 "/"
if ($base_path === '/' || $base_path === '\\') { // Windows下可能是'\'
    define('APP_BASE_URL', '/');
} else {
    define('APP_BASE_URL', rtrim($base_path, '/') . '/');
}


// 默认时区 (可以被 settings 表中的设置覆盖)
// PHP 需要设置一个默认时区，以避免日期/时间函数的警告
// 这个值会在系统设置完成后被数据库中的值覆盖
date_default_timezone_set('Asia/Shanghai');


// 调试模式 (true: 开启详细错误报告, false: 关闭，用于生产环境)
define('DEBUG_MODE', true); // 开发时建议开启，生产环境务必关闭

if (DEBUG_MODE) {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    error_reporting(0);
    // 生产环境建议将错误记录到文件
    // ini_set('log_errors', 1);
    // ini_set('error_log', PROJECT_ROOT . '/storage/logs/php_errors.log');
}

?>
