<?php
// 文件路径: app/views/admin/disposal_items_list_view.php
// 描述: 显示处置项目列表的视图

// 由 AdminController 中的 admin_disposal_items_list 函数加载
// 控制器会传递: $page_title, $disposal_items
?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '处置项目管理'); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_items_dashboard" class="btn btn-sm btn-secondary">&laquo; 返回项目与药品设置</a></p>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_disposal_item" class="btn btn-primary">添加新处置项目</a></p>

    <?php if (!empty($disposal_items)): ?>
        <div class="table-responsive">
            <table class="table-styled">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>项目名称</th>
                        <th>描述</th>
                        <th>价格 (元)</th>
                        <th>状态</th>
                        <th>创建者</th>
                        <th>创建时间</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($disposal_items as $item): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($item['id']); ?></td>
                            <td><?php echo htmlspecialchars($item['name']); ?></td>
                            <td><?php echo nl2br(htmlspecialchars($item['description'] ?? '')); ?></td>
                            <td style="text-align: right;"><?php echo number_format((float)($item['price'] ?? 0), 2); ?></td>
                            <td><?php echo (int)$item['is_active'] === 1 ? '<span class="status-active">激活</span>' : '<span class="status-inactive">禁用</span>'; ?></td>
                            <td><?php echo htmlspecialchars($item['created_by_username'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars(format_datetime_for_display($item['created_at'])); ?></td>
                            <td>
                                <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_edit_disposal_item&id=<?php echo $item['id']; ?>" class="btn btn-sm btn-warning">编辑</a>
                                <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_delete_disposal_item_action&id=<?php echo $item['id']; ?>"
                                   class="btn btn-sm btn-danger"
                                   onclick="return confirm('您确定要删除处置项目 “<?php echo htmlspecialchars(addslashes($item['name'])); ?>” 吗？');">删除</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p>系统中还没有处置项目信息。请点击“添加新处置项目”按钮进行添加。</p>
    <?php endif; ?>
</div>
