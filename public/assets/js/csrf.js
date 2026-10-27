/**
 * 文件路径: public/assets/js/csrf.js
 * 描述: 全局 CSRF 防护（客户端），自动为所有 POST 请求附加会话令牌：
 *   1. 为页面中的所有 POST 表单注入隐藏字段 csrf_token
 *      （动态插入的表单在提交时兜底注入）；
 *   2. 为 fetch / XMLHttpRequest 发起的同源 POST 请求自动附加
 *      X-CSRF-Token 与 X-Requested-With 请求头。
 * 服务端从 POST 字段 csrf_token 或请求头 X-CSRF-Token 读取并校验。
 * 依赖页面中由 PHP 输出的 <meta name="csrf-token" content="...">。
 */
(function () {
    'use strict';

    var meta = document.querySelector('meta[name="csrf-token"]');
    var token = meta ? meta.getAttribute('content') : '';
    if (!token) {
        return;
    }

    // 暴露给页面脚本使用（如需手动构造带令牌的请求）
    window.CSRF_TOKEN = token;

    var tokenFieldName = 'csrf_token';

    /* ---------- 1. 表单自动注入 ---------- */

    function injectTokenIntoForm(form) {
        if (!form || form.tagName !== 'FORM') {
            return;
        }
        var method = (form.getAttribute('method') || 'get').toUpperCase();
        if (method !== 'POST') {
            return;
        }
        if (form.querySelector('input[name="' + tokenFieldName + '"]')) {
            return;
        }
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = tokenFieldName;
        input.value = token;
        form.appendChild(input);
    }

    function injectAllForms(root) {
        var forms = root.querySelectorAll('form');
        for (var i = 0; i < forms.length; i++) {
            injectTokenIntoForm(forms[i]);
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        injectAllForms(document);
    });

    // 兜底 1：提交事件（含 AJAX 局部刷新后动态插入的表单）
    document.addEventListener('submit', function (event) {
        injectTokenIntoForm(event.target);
    }, true);

    // 兜底 2：包装 HTMLFormElement.prototype.submit —— 程序化 form.submit()
    // 不会触发 submit 事件，此处确保动态创建的临时表单也被注入令牌
    var originalFormSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function () {
        try {
            injectTokenIntoForm(this);
        } catch (e) {
            /* 忽略注入异常，交由服务端校验 */
        }
        return originalFormSubmit.apply(this, arguments);
    };

    /* ---------- 2. fetch 自动附加请求头 ---------- */

    function isSameOrigin(url) {
        try {
            return new URL(url, window.location.href).origin === window.location.origin;
        } catch (e) {
            return true; // 解析失败时保守放行（相对路径按同源处理）
        }
    }

    var originalFetch = window.fetch;
    if (typeof originalFetch === 'function') {
        window.fetch = function (input, init) {
            if (typeof input === 'string' && init && String(init.method || 'GET').toUpperCase() === 'POST' && isSameOrigin(input)) {
                var headers = new Headers(init.headers || undefined);
                if (!headers.has('X-CSRF-Token')) {
                    headers.set('X-CSRF-Token', token);
                }
                if (!headers.has('X-Requested-With')) {
                    headers.set('X-Requested-With', 'XMLHttpRequest');
                }
                init.headers = headers;
            }
            return originalFetch.apply(this, arguments);
        };
    }

    /* ---------- 3. XMLHttpRequest 自动附加请求头 ---------- */

    var originalOpen = XMLHttpRequest.prototype.open;
    var originalSend = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function (method, url) {
        this.__csrfMethod = method;
        this.__csrfUrl = url;
        return originalOpen.apply(this, arguments);
    };

    XMLHttpRequest.prototype.send = function () {
        try {
            if (this.__csrfMethod && String(this.__csrfMethod).toUpperCase() === 'POST'
                && !this.__csrfHeaderApplied && isSameOrigin(this.__csrfUrl)) {
                this.setRequestHeader('X-CSRF-Token', token);
                this.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                this.__csrfHeaderApplied = true;
            }
        } catch (e) {
            /* 忽略请求头设置异常 */
        }
        return originalSend.apply(this, arguments);
    };
})();
