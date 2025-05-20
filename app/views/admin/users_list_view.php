<?php
// 文件路径: app/views/admin/users_list_view.php
// 描述: 显示用户列表的视图 (版本2 - 暗色模式样式修复)

// 此视图应该在控制器函数中被包含
// 控制器会准备好 $page_title 和 $users (包含用户列表的数组)
?>

<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '用户管理'); ?></h2>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_user" class="btn btn-primary">添加新用户</a></p>

    <?php if (!empty($users)): ?>
        <table class="table-styled">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>用户名</th>
                    <th>全名</th>
                    <th>角色</th>
                    <th>科室</th>
                    <th>职称</th>
                    <th>状态</th>
                    <th>创建时间</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($user['id']); ?></td>
                        <td><?php echo htmlspecialchars($user['username']); ?></td>
                        <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                        <td><?php echo htmlspecialchars($user['role']); ?></td>
                        <td><?php echo htmlspecialchars($user['department_name'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($user['title'] ?? 'N/A'); ?></td>
                        <td><?php echo (int)$user['is_active'] === 1 ? '<span class="status-active">激活</span>' : '<span class="status-inactive">禁用</span>'; ?></td>
                        <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($user['created_at']))); ?></td>
                        <td>
                            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_edit_user&id=<?php echo $user['id']; ?>" class="btn btn-sm btn-warning">编辑</a>
                            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_delete_user_action&id=<?php echo $user['id']; ?>"
                               class="btn btn-sm btn-danger"
                               onclick="return confirm('您确定要删除用户 \'<?php echo htmlspecialchars(addslashes($user['username'])); ?>\' 吗？此操作不可恢复。');">删除</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>系统中还没有用户（除了超级管理员）。</p>
    <?php endif; ?>
</div>

<style>
    /*
     * users_list_view.php 的特定表格样式。
     * 大部分基础表格样式 (如 .table-styled 的边框、内边距等)
     * 以及按钮 (.btn, .btn-primary 等) 和消息提示 (.message) 的样式
     * 均已在全局的 public/assets/css/style.css 中定义，并使用了CSS变量以支持主题切换。
     * 此处仅保留 users_list_view.php 特有的或需要微调的样式。
     * 如果全局样式已足够，此 <style> 块可以被移除或进一步精简。
     */

    /* .table-styled 的核心样式已移至 style.css */
    /* 例如：
    .table-styled {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
        font-size: 0.9em;
        background-color: var(--bg-color-content);
        box-shadow: 0 0 10px var(--shadow-color-light); // 使用变量
    }
    .table-styled th, .table-styled td {
        border: 1px solid var(--border-color-light); // 使用变量
        padding: 10px 12px;
        text-align: left;
        color: var(--text-color-primary); // 确保文字颜色也使用变量
    }
    .table-styled thead th {
        background-color: var(--bg-color-table-header); // 使用变量
        font-weight: 600; // 全局style.css中已定义
        color: var(--text-color-primary); // 全局style.css中已定义
    }
    .table-styled tbody tr:nth-child(even) {
        background-color: var(--bg-color-table-row-even); // 使用变量
    }
    .table-styled tbody tr:hover {
        background-color: var(--bg-color-table-row-hover); // 使用变量
    }
    */

    /* 状态文字颜色 (这些是语义化的，通常不需要随主题变化颜色，但可以按需调整) */
    .status-active {
        color: var(--status-active-color); /* 已在 style.css 定义 */
        font-weight: bold;
    }
    .status-inactive {
        color: var(--status-inactive-color); /* 已在 style.css 定义 */
        font-weight: bold;
    }

    /* 按钮样式 (.btn, .btn-sm, .btn-primary, .btn-warning, .btn-danger) 已在 style.css 定义 */
    /* 消息提示样式 (.message, .success-message, .error-message) 已在 style.css 定义 */

    /* 如果 users_list_view.php 确实有非常独特的样式需求，可以在这里添加。
       否则，建议将通用样式统一到 style.css 以方便维护和确保一致性。
       当前版本，我们假设 style.css 已经包含了所有必要的表格和组件样式。
       因此，这个 <style> 块可以被大幅精简或移除，除非有特殊覆盖需求。
    */
</style>