<?php
// 文件路径: app/views/admin/departments_list_view.php
// 描述: 显示科室列表的视图 (版本4 - 添加显示挂号费)

$department_type_map = [
    'outpatient' => '门诊',
    'emergency' => '急诊'
];
?>

<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '科室管理'); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_items_dashboard" class="btn btn-sm btn-secondary">&laquo; 返回项目与药品设置</a></p>


    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_department" class="btn btn-primary">添加新科室</a></p>

    <?php if (!empty($departments)): ?>
        <table class="table-styled">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>科室名称</th>
                    <th>科室类型</th>
                    <th>挂号费 (元)</th> <th>描述</th>
                    <th>状态</th>
                    <th>创建时间</th>
                    <th>最后更新时间</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($departments as $department): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($department['id']); ?></td>
                        <td><?php echo htmlspecialchars($department['name']); ?></td>
                        <td><?php echo htmlspecialchars($department_type_map[$department['type']] ?? $department['type']); ?></td>
                        <td style="text-align: right;"><?php echo number_format((float)($department['registration_fee'] ?? 0), 2); ?></td> <td><?php echo nl2br(htmlspecialchars($department['description'] ?? '')); ?></td>
                        <td><?php echo (int)$department['is_active'] === 1 ? '<span class="status-active">激活</span>' : '<span class="status-inactive">禁用</span>'; ?></td>
                        <td><?php echo htmlspecialchars(format_datetime_for_display($department['created_at'])); ?></td>
                        <td><?php echo htmlspecialchars(format_datetime_for_display($department['updated_at'])); ?></td>
                        <td>
                            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_edit_department&id=<?php echo $department['id']; ?>" class="btn btn-sm btn-warning">编辑</a>
                            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_delete_department_action&id=<?php echo $department['id']; ?>"
                               class="btn btn-sm btn-danger"
                               onclick="return confirm('您确定要删除科室 “<?php echo htmlspecialchars(addslashes($department['name'])); ?>” 吗？此操作不可恢复，并可能影响关联的用户和预约。');">删除</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>系统中还没有科室信息。请先添加。</p>
    <?php endif; ?>
</div>
