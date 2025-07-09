<?php
/**
 * 文件路径: app/helpers/asset_helper.php (新建)
 * 描述: 用于加载前端资源（如CSS, JS库）的辅助函数。
 */

if (!defined('PROJECT_ROOT')) {
    exit('直接访问被禁止。');
}

/**
 * 加载一个JavaScript库，优先使用本地副本，如果本地文件不存在则回退到CDN。
 *
 * @param string $local_path  库文件相对于 public 目录的本地路径 (例如, 'assets/libs/chart.js/chart.umd.js')。
 * @param string $cdn_url     库的CDN URL。
 * @return void
 */
function load_js_library(string $local_path, string $cdn_url): void
{
    // 构建本地文件的完整物理路径以进行检查
    $full_local_path = PROJECT_ROOT . '/public/' . $local_path;

    if (file_exists($full_local_path)) {
        // 如果本地文件存在，则加载本地版本，并附加文件修改时间以避免缓存问题
        $url = APP_BASE_URL . $local_path . '?v=' . filemtime($full_local_path);
        echo '<script src="' . htmlspecialchars($url) . '"></script>' . PHP_EOL;
    } else {
        // 如果本地文件不存在，则加载CDN版本
        echo '<script src="' . htmlspecialchars($cdn_url) . '"></script>' . PHP_EOL;
    }
}

?>
