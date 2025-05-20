<?php
// 文件路径: app/views/admin/lab_test_items_list_view.php
// 版本3 - 显示价格
// 由 ItemController 加载
?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '检验项目管理'); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_items_dashboard" class="btn btn-sm btn-secondary">&laquo; 返回项目设置</a></p>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_lab_test_item" class="btn btn-primary">添加新检验项目</a></p>

    <?php if (!empty($lab_test_items)): ?>
        <table class="table-styled">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>项目名称</th>
                    <th>分类</th>
                    <th>单位</th>
                    <th>参考范围</th>
                    <th>价格 (元)</th>
                    <th>状态</th>
                    <th>创建时间</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lab_test_items as $item): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($item['id']); ?></td>
                        <td><?php echo htmlspecialchars($item['name']); ?></td>
                        <td><?php echo htmlspecialchars($item['category_name'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($item['unit'] ?? ''); ?></td>
                        <td><?php echo nl2br(htmlspecialchars($item['reference_range'] ?? '')); ?></td>
                        <td><?php echo number_format($item['price'] ?? 0, 2); ?></td>
                        <td><?php echo (int)$item['is_active'] === 1 ? '<span class="status-active">激活</span>' : '<span class="status-inactive">禁用</span>'; ?></td>
                        <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($item['created_at']))); ?></td>
                        <td>
                            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_edit_lab_test_item&id=<?php echo $item['id']; ?>" class="btn btn-sm btn-warning">编辑</a>
                            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_delete_lab_test_item_action&id=<?php echo $item['id']; ?>"
                               class="btn btn-sm btn-danger"
                               onclick="return confirm('您确定要删除检验项目 “<?php echo htmlspecialchars(addslashes($item['name'])); ?>” 吗？');">删除</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>系统中还没有检验项目信息。</p>
    <?php endif; ?>
</div>
