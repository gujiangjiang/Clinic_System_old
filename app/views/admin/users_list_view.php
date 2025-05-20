<?php
// 文件路径: app/views/admin/users_list_view.php
// 描述: 显示用户列表的视图 (版本3 - 对admin账户隐藏操作按钮)

// 此视图应该在控制器函数中被包含
// 控制器会准备好 $page_title 和 $users (包含用户列表的数组)

// 获取当前登录用户的ID和角色，用于判断是否是admin自己，或者是否是特殊的admin账户
$loggedInUserId = get_current_user_id(); // 假设 auth_helper.php 已被包含
$loggedInUserRole = get_current_user_role();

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
                            <?php 
                            // 检查是否是特殊的 'admin' 用户 (通常 username 为 'admin' 且 role 为 'admin')
                            // 并且确保当前登录的管理员不是在试图操作自己（虽然删除自己的逻辑在控制器里）
                            $is_super_admin_account = ($user['username'] === 'admin' && $user['role'] === 'admin');
                            ?>
                            <?php if (!$is_super_admin_account): // 如果不是超级管理员账户，则显示编辑和删除按钮 ?>
                                <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_edit_user&id=<?php echo $user['id']; ?>" class="btn btn-sm btn-warning">编辑</a>
                                <?php if ($user['id'] != $loggedInUserId): // 防止显示删除自己的按钮 (虽然控制器也会阻止) ?>
                                <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_delete_user_action&id=<?php echo $user['id']; ?>"
                                   class="btn btn-sm btn-danger"
                                   onclick="return confirm('您确定要删除用户 \'<?php echo htmlspecialchars(addslashes($user['username'])); ?>\' 吗？此操作不可恢复。');">删除</a>
                                <?php else: ?>
                                    <span class="text-muted btn-sm" title="不能删除当前登录的账户">--</span>
                                <?php endif; ?>
                            <?php else: // 如果是超级管理员账户，则不显示按钮或显示提示 ?>
                                <span class="text-muted btn-sm" title="系统管理员账户不可在此编辑或删除">系统保护</span>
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
    /* 样式已移至全局 style.css */
    .text-muted {
        color: var(--text-color-secondary);
    }
</style>
