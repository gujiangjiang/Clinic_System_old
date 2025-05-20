<?php
// 文件路径: app/views/admin/imaging_exam_categories_list_view.php
// 描述: 显示检查项目分类列表的视图

// 由 ItemController 中的 admin_imaging_exam_categories_list 函数加载
// 控制器会准备好 $page_title 和 $categories (包含分类列表的数组)
?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '检查项目分类管理'); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_items_dashboard" class="btn btn-sm btn-secondary">&laquo; 返回项目设置</a></p>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_imaging_exam_category" class="btn btn-primary">添加新检查分类</a></p>

    <?php if (!empty($categories)): ?>
        <table class="table-styled">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>分类名称</th>
                    <th>描述</th>
                    <th>状态</th>
                    <th>创建时间</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $category): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($category['id']); ?></td>
                        <td><?php echo htmlspecialchars($category['name']); ?></td>
                        <td><?php echo nl2br(htmlspecialchars($category['description'] ?? '')); ?></td>
                        <td><?php echo (int)$category['is_active'] === 1 ? '<span class="status-active">激活</span>' : '<span class="status-inactive">禁用</span>'; ?></td>
                        <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($category['created_at']))); ?></td>
                        <td>
                            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_edit_imaging_exam_category&id=<?php echo $category['id']; ?>" class="btn btn-sm btn-warning">编辑</a>
                            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_delete_imaging_exam_category_action&id=<?php echo $category['id']; ?>"
                               class="btn btn-sm btn-danger"
                               onclick="return confirm('您确定要删除检查分类 “<?php echo htmlspecialchars(addslashes($category['name'])); ?>” 吗？关联到此分类的检查项目将不再显示此分类。');">删除</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>系统中还没有检查项目分类信息。</p>
    <?php endif; ?>
</div>
