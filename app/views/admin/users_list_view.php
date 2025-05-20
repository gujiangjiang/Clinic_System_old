<?php
// 文件路径: app/views/admin/users_list_view.php
// 描述: 显示用户列表的视图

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
                            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_delete_user&id=<?php echo $user['id']; ?>"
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
    /* 通用 admin-content 样式已在 dashboard_view.php 或全局 CSS 中定义 */
    /* 这里可以添加特定于用户列表的样式 */
    .table-styled {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
        font-size: 0.9em;
        box-shadow: 0 0 10px rgba(0,0,0,0.05);
    }
    .table-styled th, .table-styled td {
        border: 1px solid #ddd;
        padding: 10px 12px; /* 增加内边距 */
        text-align: left;
    }
    .table-styled thead th {
        background-color: #f2f2f2;
        font-weight: bold;
        color: #333;
    }
    .table-styled tbody tr:nth-child(even) {
        background-color: #f9f9f9;
    }
    .table-styled tbody tr:hover {
        background-color: #f1f1f1;
    }
    .status-active { color: green; font-weight: bold; }
    .status-inactive { color: red; font-weight: bold; }

    .btn { /* 通用按钮样式 */
        display: inline-block;
        padding: 8px 15px;
        font-size: 14px;
        font-weight: 400;
        line-height: 1.5;
        text-align: center;
        text-decoration: none;
        white-space: nowrap;
        vertical-align: middle;
        cursor: pointer;
        user-select: none;
        border: 1px solid transparent;
        border-radius: 0.25rem;
        transition: color .15s ease-in-out,background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out;
    }
    .btn-primary { color: #fff; background-color: #007bff; border-color: #007bff; }
    .btn-primary:hover { background-color: #0056b3; border-color: #0056b3; }
    .btn-warning { color: #212529; background-color: #ffc107; border-color: #ffc107; }
    .btn-warning:hover { background-color: #e0a800; border-color: #d39e00; }
    .btn-danger { color: #fff; background-color: #dc3545; border-color: #dc3545; }
    .btn-danger:hover { background-color: #c82333; border-color: #bd2130; }
    .btn-sm { padding: 0.25rem 0.5rem; font-size: .875rem; border-radius: 0.2rem; }

    .message { padding: 10px; margin-bottom: 15px; border-radius: 4px; }
    .success-message { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
    .error-message { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
</style>
