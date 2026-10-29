/**
 * 文件路径: public/assets/js/format_utils.js
 * 描述: 全局格式化工具（由 layouts/footer.php 统一引入，先于其它页面脚本加载）：
 *       1. escHtml —— HTML 转义，任何将数据拼接进 innerHTML / HTML 属性前必须调用（防 XSS）；
 *       2. formatLocalDateTime —— 服务端 UTC 时间字符串 → 浏览器本地时区显示；
 *       3. todayLocalISO —— 浏览器本地时区的今日日期（YYYY-MM-DD）。
 */
'use strict';

/**
 * HTML 转义。
 * @param {*} value 任意值（null/undefined 转为空字符串）
 * @returns {string} 可安全拼接进 HTML 的字符串
 */
function escHtml(value) {
    if (value === null || value === undefined) {
        return '';
    }
    return String(value).replace(/[&<>"']/g, function (ch) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
    });
}

/**
 * 将服务端返回的 UTC 时间字符串格式化为浏览器本地时间。
 * @param {string} utcDateTimeString 'YYYY-MM-DD HH:MM:SS' 格式的 UTC 时间
 * @param {boolean} withSeconds 是否包含秒（默认 false）
 * @returns {string} 'YYYY-MM-DD HH:MM[:SS]' 本地时间字符串，解析失败时返回截断的原始串
 */
function formatLocalDateTime(utcDateTimeString, withSeconds) {
    if (!utcDateTimeString) {
        return 'N/A';
    }
    try {
        // JS Date 默认按本地时区解析 'YYYY-MM-DD HH:MM:SS'，需补 Z 强制按 UTC 解析
        const date = new Date(String(utcDateTimeString).replace(' ', 'T') + 'Z');
        const pad = function (n) { return String(n).padStart(2, '0'); };
        const y = date.getFullYear();
        if (isNaN(y)) {
            return String(utcDateTimeString).substring(0, 16);
        }
        let text = `${y}-${pad(date.getMonth() + 1)}-${pad(date.getDate())} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
        if (withSeconds) {
            text += `:${pad(date.getSeconds())}`;
        }
        return text;
    } catch (e) {
        console.error('日期格式化失败:', e);
        return String(utcDateTimeString).substring(0, 16);
    }
}

/**
 * 浏览器本地时区的今日日期。
 * @returns {string} 'YYYY-MM-DD'
 */
function todayLocalISO() {
    const d = new Date();
    const pad = function (n) { return String(n).padStart(2, '0'); };
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}
