<?php
// 文件路径: app/views/admin/drugs_list_view.php
// 描述: 显示药品信息列表的视图 (完整版)

// 由 DrugController 中的 admin_drugs_list 函数加载
// 控制器会准备好 $page_title 和 $drugs (包含药品列表的数组)
?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '药品信息管理'); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_items_dashboard" class="btn btn-sm btn-secondary">&laquo; 返回项目与药品设置</a></p>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_drug" class="btn btn-primary">添加新药品</a></p>

    <?php if (!empty($drugs)): ?>
        <div class="table-responsive">
            <table class="table-styled">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>药品名称</th>
                        <th>通用名</th>
                        <th>分类</th>
                        <th>厂商</th>
                        <th>规格</th>
                        <th>单位</th>
                        <th>价格 (元)</th>
                        <th>库存</th>
                        <th>处方药</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($drugs as $drug): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($drug['id']); ?></td>
                            <td><?php echo htmlspecialchars($drug['name']); ?></td>
                            <td><?php echo htmlspecialchars($drug['generic_name'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($drug['category_name'] ?? '未分类'); ?></td>
                            <td><?php echo htmlspecialchars($drug['manufacturer'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($drug['strength'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($drug['unit'] ?? 'N/A'); ?></td>
                            <td><?php echo number_format((float)($drug['price'] ?? 0), 2); ?></td>
                            <td><?php echo htmlspecialchars($drug['stock'] ?? 0); ?></td>
                            <td><?php echo (int)($drug['is_prescription'] ?? 1) === 1 ? '是' : '否'; ?></td>
                            <td><?php echo (int)($drug['is_active'] ?? 0) === 1 ? '<span class="status-active">激活</span>' : '<span class="status-inactive">禁用</span>'; ?></td>
                            <td>
                                <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_edit_drug&id=<?php echo $drug['id']; ?>" class="btn btn-sm btn-warning">编辑</a>
                                <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_delete_drug_action&id=<?php echo $drug['id']; ?>"
                                   class="btn btn-sm btn-danger"
                                   onclick="return confirm('您确定要删除药品 “<?php echo htmlspecialchars(addslashes($drug['name'])); ?>” 吗？此操作不可恢复。');">删除</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p>系统中还没有药品信息。请点击“添加新药品”按钮进行添加。</p>
    <?php endif; ?>
</div>
