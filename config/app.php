<?php
// 文件路径: config/app.php
// 描述: 应用程序全局配置

// --- 应用程序基本设置 ---
define('APP_VERSION', '1.1.0'); // 系统版本号（发布时同步 README 版本标识）
define('APP_NAME', '综合医院信息管理系统'); // 您的应用程序名称

// APP_BASE_URL: 应用的公开访问根地址（以 / 结尾），由当前请求自动推导：
//   1. public/ 目录作为网站根目录:      http://host/                (SCRIPT_NAME: /index.php)
//   2. public/ 位于子目录（如 /clinic/public/）: http://host/clinic/public/
// 生产环境部署在反向代理等特殊路径下时，可在此处直接硬编码覆盖。
if (isset($_SERVER['HTTP_HOST'])) {
    $protocol = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
    $script_dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $base_path = ($script_dir === '.' || $script_dir === '/') ? '/' : rtrim($script_dir, '/') . '/';
    define('APP_BASE_URL', $protocol . '://' . $_SERVER['HTTP_HOST'] . $base_path);
} else {
    // 命令行环境下的回退 (根据需要调整)
    define('APP_BASE_URL', '/'); // 或者一个适合您CLI环境的路径
}


// --- 数据库配置 (已移至 config/database.php) ---
// require_once __DIR__ . '/database.php'; // 确保 database.php 被正确引入

// --- 用户角色定义 ---
define('ROLE_ADMIN', 'admin');
define('ROLE_RECEPTIONIST', 'receptionist');
define('ROLE_DOCTOR', 'doctor');
define('ROLE_NURSE', 'nurse');
define('ROLE_LAB_TECHNICIAN', 'lab_technician');
define('ROLE_RADIOLOGY_TECHNICIAN', 'radiology_technician');
define('ROLE_PHARMACIST', 'pharmacist');

// 用户角色中文名映射 (用于显示)
define('USER_ROLES', [
    ROLE_ADMIN => '管理员',
    ROLE_RECEPTIONIST => '挂号收费员',
    ROLE_DOCTOR => '医生',
    ROLE_NURSE => '护士',
    ROLE_LAB_TECHNICIAN => '检验技师',
    ROLE_RADIOLOGY_TECHNICIAN => '影像技师',
    ROLE_PHARMACIST => '药剂师'
]);

// 超级管理员的固定用户名 (用于特殊处理，例如禁止删除或修改某些核心属性)
define('SUPER_ADMIN_USERNAME', 'admin');


// --- 错误报告 ---
// 在开发环境中，显示所有错误
// 在生产环境中，应关闭错误显示，并将错误记录到文件
// error_reporting(E_ALL);
// ini_set('display_errors', 1); // 开发时开启
// ini_set('log_errors', 1); // 始终记录错误
// ini_set('error_log', __DIR__ . '/../logs/php_errors.log'); // 指定错误日志文件路径

// --- 会话设置 ---
if (session_status() == PHP_SESSION_NONE) {
    // 可以根据需要配置会话参数，例如 cookie_lifetime, cookie_secure 等
    // session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'domain' => $_SERVER['HTTP_HOST'], 'secure' => isset($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

// --- 其他应用级常量 ---
// 例如，默认分页大小等
define('DEFAULT_ITEMS_PER_PAGE', 15);

// 确保 config/database.php 被正确引入
if (file_exists(__DIR__ . '/database.php')) {
    require_once __DIR__ . '/database.php';
} else {
    die("关键配置文件 database.php 未找到。");
}

?>
