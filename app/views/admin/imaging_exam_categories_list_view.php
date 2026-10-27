<?php
// 文件路径: app/views/admin/imaging_exam_categories_list_view.php
// 描述: 显示检查项目分类列表的视图

// 由 ItemController 中的 admin_imaging_exam_categories_list 函数加载
// 控制器会准备好 $page_title 和 $categories (包含分类列表的数组)

require_once __DIR__ . '/../../helpers/message_helper.php'; // <-- 修复: 添加此行

?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '检查项目分类管理'); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_items_dashboard" class="btn btn-sm btn-secondary">&laquo; 返回项目设置</a></p>

    <!-- 全局消息提示 -->
    <?php display_flash_messages(); // <-- 重构后的代码 ?>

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
                        <td><?php echo htmlspecialchars(format_datetime_for_display($category['created_at'])); ?></td>
                        <td>
                            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_edit_imaging_exam_category&id=<?php echo $category['id']; ?>" class="btn btn-sm btn-warning">编辑</a>
                            <form action="<?php echo APP_BASE_URL; ?>index.php?page=admin_delete_imaging_exam_category_action&id=<?php echo $category['id']; ?>" method="POST" style="display:inline-block; margin:0;"
                                  onsubmit="return confirm('您确定要删除检查分类 “<?php echo htmlspecialchars(addslashes($category['name'])); ?>” 吗？关联到此分类的检查项目将不再显示此分类。');">
                                <button type="submit" class="btn btn-sm btn-danger">删除</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>系统中还没有检查项目分类信息。</p>
    <?php endif; ?>
</div>
