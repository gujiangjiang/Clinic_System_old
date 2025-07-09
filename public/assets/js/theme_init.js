/**
 * 文件路径: public/assets/js/theme_init.js (新建)
 * 描述: 通过在页面渲染前应用正确的主题来防止主题闪烁。
 * 这个脚本必须被同步地包含在文档的 <head> 中。
 */
(function() {
    try {
        // 直接从 <html> 标签读取由服务器端PHP设置的主题偏好
        const htmlElement = document.documentElement;
        const theme = htmlElement.getAttribute('data-theme');

        // 仅当用户的偏好是 'auto' 时，才需要客户端检测
        if (theme === 'auto') {
            // 使用 matchMedia 检测操作系统/浏览器是否处于深色模式
            if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                // 如果是，立即将主题设置为 'dark'
                htmlElement.setAttribute('data-theme', 'dark');
            } else {
                // 否则，设置为 'light'
                htmlElement.setAttribute('data-theme', 'light');
            }
        }
    } catch (e) {
        // 发生任何错误时，回退到安全默认值，以防页面加载中断
        console.error("应用初始主题时出错:", e);
        document.documentElement.setAttribute('data-theme', 'light');
    }
})();
