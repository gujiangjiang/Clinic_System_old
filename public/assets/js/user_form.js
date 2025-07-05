/*
 * 文件路径: public/assets/js/user_form.js (新建)
 * 描述: 处理用户添加/编辑表单中的角色、职称和科室联动逻辑。
 *
 * 重要: 此脚本依赖于在PHP视图文件中定义的以下全局JS变量:
 * - allTitlesByRole (object)
 * - phpRolesRequiringTitle (array)
 * - phpRoleToTitlesKeyMap (object)
 * - phpRoleDoctor (string)
 * - currentRoleForJS (string)
 * - currentTitleForJS (string)
 */

/**
 * 根据所选角色，更新职称和科室字段的可见性与内容。
 * @param {string} selectedRole - 当前选择的角色值。
 */
function handleRoleChange(selectedRole) {
    const titleGroup = document.getElementById('titleGroup');
    const titleSelect = document.getElementById('title');
    const titleRequiredIndicator = document.getElementById('title_required_indicator');
    const singleDeptSelector = document.getElementById('single_department_selector'); // 保留以备将来使用
    const multiDeptSelector = document.getElementById('multi_department_selector');
    const mainDepartmentSelect = document.getElementById('department_id');

    // --- 职称逻辑 ---
    if (titleGroup && titleSelect && titleRequiredIndicator) {
        if (phpRolesRequiringTitle.includes(selectedRole)) {
            titleGroup.style.display = 'block';
            titleSelect.setAttribute('required', 'required');

            // 仅当角色与页面加载时的初始角色相同时，才预选初始职称。
            // 否则，当用户切换到一个新角色时，不应保留旧角色的职称。
            let titleToPreselect = (selectedRole === window.currentRoleForJS) ? window.currentTitleForJS : '';
            populateTitleOptions(selectedRole, titleToPreselect);

            titleRequiredIndicator.style.display = 'inline';
        } else {
            titleGroup.style.display = 'none';
            titleSelect.removeAttribute('required');
            titleSelect.innerHTML = '<option value="">--请选择职称--</option>';
            titleSelect.value = "";
            titleRequiredIndicator.style.display = 'none';
        }
    }

    // --- 科室选择逻辑 ---
    // 只有医生角色显示多选科室，其他所有角色都隐藏科室选择器。
    if (multiDeptSelector && singleDeptSelector) {
        if (selectedRole === window.phpRoleDoctor) {
            singleDeptSelector.style.display = 'none';
            if (mainDepartmentSelect) mainDepartmentSelect.value = ''; // 清空单选科室的值
            multiDeptSelector.style.display = 'block';
        } else {
            singleDeptSelector.style.display = 'none';
            if (mainDepartmentSelect) mainDepartmentSelect.value = '';
            multiDeptSelector.style.display = 'none';
            // 清空所有多选框的勾选
            const doctorDeptCheckboxes = document.querySelectorAll('#multi_department_selector input[type="checkbox"]');
            doctorDeptCheckboxes.forEach(cb => cb.checked = false);
        }
    }
}

/**
 * 根据角色填充职称下拉列表的选项。
 * @param {string} selectedRole - 当前选择的角色。
 * @param {string} titleToPreselect - 需要预选的职称。
 */
function populateTitleOptions(selectedRole, titleToPreselect) {
    const titleSelect = document.getElementById('title');
    if (!titleSelect) return;

    titleSelect.innerHTML = '<option value="">--请选择职称--</option>';

    const titlesKey = window.phpRoleToTitlesKeyMap[selectedRole];
    const titlesForSelectedRole = titlesKey ? window.allTitlesByRole[titlesKey] : [];

    if (titlesForSelectedRole && titlesForSelectedRole.length > 0) {
        titlesForSelectedRole.forEach(title => {
            const option = document.createElement('option');
            option.value = title;
            option.textContent = title;
            if (title === titleToPreselect) {
                option.selected = true;
            }
            titleSelect.appendChild(option);
        });
    }
}

// --- 事件监听 ---
document.addEventListener('DOMContentLoaded', function() {
    const roleSelect = document.getElementById('role');
    if (roleSelect) {
        // 页面加载时，使用PHP传递的当前角色初始化表单状态
        handleRoleChange(window.currentRoleForJS);

        // 为角色下拉框添加变更事件监听器
        roleSelect.addEventListener('change', function() {
            handleRoleChange(this.value);
        });
    }

    // 添加新用户时，验证两次输入的密码是否一致
    const passwordField = document.getElementById('password');
    const confirmPasswordField = document.getElementById('confirm_password');
    const form = document.querySelector('.form-styled');

    // 仅在创建用户模式下（即存在确认密码框时）绑定此事件
    if (form && passwordField && confirmPasswordField) {
        form.addEventListener('submit', function(event) {
            if (passwordField.value !== confirmPasswordField.value) {
                // 注意: alert() 会阻塞，未来可以替换为更美观的UI提示
                alert('两次输入的密码不匹配！请重新输入。');
                confirmPasswordField.focus();
                event.preventDefault(); // 阻止表单提交
            }
        });
    }
});
