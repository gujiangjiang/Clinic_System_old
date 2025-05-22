<?php
// 文件路径: config/app.php
// 描述: 应用程序全局配置

// --- 应用程序基本设置 ---
define('APP_NAME', '综合医院信息管理系统'); // 您的应用程序名称
// APP_BASE_URL 应该指向您项目的公开访问根目录，并以 / 结尾
// 例如: http://localhost/clinic_system/public/ 或 http://yourdomain.com/
// 请根据您的实际部署情况修改此值
if (isset($_SERVER['HTTP_HOST'])) {
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
    // 注意：如果您的项目在子目录中，需要正确处理 SCRIPT_NAME
    // 例如，如果 public 在 webroot/clinic_system/public/ 下，而 webroot 是 clinic_system
    // $app_base_path = str_replace(basename($_SERVER['SCRIPT_NAME']), '', $_SERVER['SCRIPT_NAME']);
    // 如果 index.php 在 public 目录下，并且 public 是 webroot 的一部分
    $script_dir = dirname($_SERVER['SCRIPT_NAME']); // 获取当前脚本所在的目录
    // 如果脚本在根目录，dirname返回'.', 如果在子目录，返回 '/subdir'
    $app_base_path = ($script_dir === '.' || $script_dir === '/') ? '/' : rtrim($script_dir, '/') . '/'; 
    // 如果您的 public 目录不是网站根目录，您可能需要手动调整
    // 例如，如果您的项目URL是 http://localhost/my_clinic/public/
    // 您可能需要手动设置 define('APP_BASE_URL', '/my_clinic/public/');
    // 或者更动态地处理，但这取决于您的服务器配置和项目结构
    // 对于大多数标准部署，下面的方法应该可以工作，如果 public 是 webroot
    // 如果 index.php 在 public/ 下，并且 public 是文档根目录的一部分
    // $base_url_path = dirname($_SERVER['SCRIPT_NAME']);
    // $base_url_path = ($base_url_path == '/' || $base_url_path == '\\') ? '/' : rtrim($base_url_path, '/') . '/';
    // define('APP_BASE_URL', $protocol . "://" . $_SERVER['HTTP_HOST'] . $base_url_path);

    // 简化的方式，假设 index.php 在 public 目录下，而 public 目录是可以通过URL直接访问的
    // 例如 http://localhost/clinic_system/public/
    // 或者 http://localhost/ (如果 public 是网站根目录)
    // $app_path = dirname($_SERVER['SCRIPT_NAME']);
    // $app_base_url_dynamic = rtrim($app_path, '/') . '/';
    // define('APP_BASE_URL', $protocol . "://" . $_SERVER['HTTP_HOST'] . $app_base_url_dynamic);
    // ** 请根据您的实际部署情况仔细配置此项 **
    // 为了简单起见，如果您在本地开发，可以硬编码，例如：
    // define('APP_BASE_URL', 'http://localhost/clinic_system/public/');
    // 或者，如果您的 public 目录是网站的根目录：
    // define('APP_BASE_URL', '/'); 
    // 下面是一个更通用的尝试，假设 index.php 位于 public 目录
    $base_url = $protocol . "://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']);
    // 移除可能的 index.php 或其他脚本文件名，并确保以 / 结尾
    $base_url = rtrim(str_replace(basename($_SERVER['SCRIPT_NAME']), '', $_SERVER['SCRIPT_NAME']), '/');
    define('APP_BASE_URL', $protocol . "://" . $_SERVER['HTTP_HOST'] . $base_url . '/');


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
