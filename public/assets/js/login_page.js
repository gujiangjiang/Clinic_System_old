/**
 * 文件路径: assets/js/login_page.js
 * 文件描述: 登录页面的特定脚本。
 */

/**
 * 根据data-theme属性和系统偏好应用初始主题。
 */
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

document.addEventListener('DOMContentLoaded', () => {
    applyInitialTheme(); 

    const darkModeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
    
    function handleSystemThemeChange(event) {
        // 只有当用户选择的是'auto'时，才跟随系统变化
        if (document.documentElement.getAttribute('data-initial-theme') === 'auto') {
            document.documentElement.setAttribute('data-theme', event.matches ? 'dark' : 'light');
        }
    }

    if (darkModeMediaQuery.addEventListener) {
        darkModeMediaQuery.addEventListener('change', handleSystemThemeChange);
    } else if (darkModeMediaQuery.addListener) { 
        darkModeMediaQuery.addListener(handleSystemThemeChange);
    }
});
