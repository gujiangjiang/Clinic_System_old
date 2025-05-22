<?php
// 文件路径: app/views/admin/users_list_view.php
// 描述: 显示用户列表的视图 (版本5 - 统一管理员修改密码按钮样式)

$loggedInUserId = get_current_user_id(); 
$loggedInUserRole = get_current_user_role();
// 假设在 config/app.php 或类似地方定义了常量
// define('SUPER_ADMIN_USERNAME', 'admin');
// define('ROLE_ADMIN', 'admin');

?>

<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '用户管理'); ?></h2>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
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
                        <td><?php echo htmlspecialchars(USER_ROLES[$user['role']] ?? $user['role']); // 使用常量数组显示角色中文名 ?></td>
                        <td><?php echo htmlspecialchars($user['department_name'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($user['title'] ?? 'N/A'); ?></td>
                        <td><?php echo (int)$user['is_active'] === 1 ? '<span class="status-active">激活</span>' : '<span class="status-inactive">禁用</span>'; ?></td>
                        <td><?php echo htmlspecialchars(format_datetime_for_display($user['created_at'])); ?></td>
                        <td>
                            <?php 
                            // 假设 SUPER_ADMIN_USERNAME 和 ROLE_ADMIN 已在 config/app.php 定义
                            $is_super_admin_account = (defined('SUPER_ADMIN_USERNAME') && $user['username'] === SUPER_ADMIN_USERNAME && defined('ROLE_ADMIN') && $user['role'] === ROLE_ADMIN);
                            ?>
                            <?php if ($is_super_admin_account): // 如果是超级管理员账户 ?>
                                <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_change_admin_password"
                                   class="btn btn-sm btn-info"
                                   title="核心账户 - 系统管理员账户不可在此编辑或删除其他信息">修改密码</a>
                                <?php // (核心账户) 文字及其原提示已合并到按钮的 title 属性中 ?>
                            <?php else: ?>
                                <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_edit_user&id=<?php echo $user['id']; ?>" class="btn btn-sm btn-warning">编辑</a>
                                <?php if ($user['id'] != $loggedInUserId): ?>
                                <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_delete_user_action&id=<?php echo $user['id']; ?>"
                                   class="btn btn-sm btn-danger"
                                   onclick="return confirm('您确定要删除用户 \'<?php echo htmlspecialchars(addslashes($user['username'])); ?>\' 吗？此操作不可恢复。');">删除</a>
                                <?php else: ?>
                                    <span class="text-muted btn-sm" title="不能删除当前登录的账户">--</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>系统中还没有其他用户。</p>
    <?php endif; ?>
</div>

<style>
    .text-muted {
        color: var(--text-color-secondary);
    }
    /* 确保 btn-info 样式在全局 style.css 中已定义，例如：
    .btn-info { color: #fff; background-color: #17a2b8; border-color: #17a2b8; }
    .btn-info:hover { background-color: #138496; border-color: #117a8b; }
    */
</style>
