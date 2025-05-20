<?php
// 文件路径: config/database.php
// 描述: 数据库配置文件

// 定义 SQLite 数据库文件的存储目录 (相对于项目根目录)
// __DIR__ 是当前文件 (database.php) 所在的目录 (config)
// dirname(__DIR__) 是项目根目录
define('PROJECT_ROOT', dirname(__DIR__));
define('DATA_DIR', PROJECT_ROOT . '/data');
define('DB_FILE_PATH', DATA_DIR . '/clinic.sqlite');

?>
