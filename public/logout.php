<?php
// 文件路径: public/logout.php
// 描述: 用户退出登录处理

// 引入应用程序配置 (主要是为了启动会话和获取 APP_BASE_URL)
require_once __DIR__ . '/../config/app.php';
// 引入认证辅助函数
require_once __DIR__ . '/../app/helpers/auth_helper.php';

// 调用销毁会话的函数
destroy_login_session();

// 重定向到登录页面
// 可以选择传递一个消息提示用户已成功退出
// $_SESSION['flash_message'] = '您已成功退出登录。'; // 注意：这里设置 flash_message 会在 session_destroy 后失效
// 如果需要在 login.php 显示消息，应在 destroy_login_session 之前设置，或者通过 GET 参数传递
header('Location: ' . APP_BASE_URL . 'login.php?status=logged_out');
exit;
?>
