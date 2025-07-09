/**
 * 文件路径: assets/js/login_page.js
 * 文件描述: 登录页面的特定脚本。
 */

// [关键修复] 移除此函数，其功能已由 theme_init.js 在页面头部同步执行
/*
function applyInitialTheme() {
    const htmlElement = document.documentElement;
    let themeToApply = htmlElement.getAttribute('data-theme'); 

    if (themeToApply === 'auto') {
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            htmlElement.setAttribute('data-theme', 'dark');
        } else {
            htmlElement.setAttribute('data-theme', 'light');
        }
    }
}
*/

document.addEventListener('DOMContentLoaded', () => {
    // [关键修复] 移除此处的初始调用
    // applyInitialTheme(); 

    const darkModeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
    
    function handleSystemThemeChange(event) {
        // [关键修复] 此处的逻辑保持不变，但需要注意'data-initial-theme'可能不再需要，
        // 因为我们现在依赖于服务器端设置的 data-theme 属性。
        // 如果用户在登录页手动更改主题（虽然当前没有此功能），此逻辑将有用。
        // 为了保持一致性，我们检查 data-theme 属性是否为 'auto'。
        const htmlElement = document.documentElement;
        // 注意：我们检查的是PHP在HTML上设置的原始偏好，而不是当前应用的主题
        if (htmlElement.getAttribute('data-initial-theme') === 'auto') {
            htmlElement.setAttribute('data-theme', event.matches ? 'dark' : 'light');
        }
    }

    // [关键修复] 在 login.php 中，我们没有 theme_select，所以不需要监听它的变化。
    // 我们只需要监听系统主题的变化。
    if (darkModeMediaQuery.addEventListener) {
        darkModeMediaQuery.addEventListener('change', handleSystemThemeChange);
    } else if (darkModeMediaQuery.addListener) { 
        darkModeMediaQuery.addListener(handleSystemThemeChange);
    }
});
