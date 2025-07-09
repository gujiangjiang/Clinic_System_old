<?php
/**
 * 文件路径: app/views/dashboard/general_dashboard_view.php (新建)
 * 描述: 用于非管理员角色的通用仪表盘视图模板。
 */

// 确保所有需要的数据变量都已由相应的控制器设置
// $page_title, $welcome_message, $dashboard_cards
?>

<div class="dashboard-container">
    <h2><?php echo htmlspecialchars($page_title ?? '我的工作台'); ?></h2>
    <p><?php echo htmlspecialchars($welcome_message ?? '欢迎使用本系统！'); ?></p>

    <?php if (!empty($dashboard_cards)): ?>
        <div class="dashboard-section">
            <h3>今日工作概览 (<?php echo date('Y-m-d'); ?>)</h3>
            <div class="dashboard-grid stats-grid">
                <?php foreach ($dashboard_cards as $card): ?>
                    <div class="stat-card">
                        <h4><?php echo htmlspecialchars($card['title']); ?></h4>
                        <?php if (isset($card['main_number'])): ?>
                            <p class="stat-main-number"><?php echo htmlspecialchars($card['main_number']); ?></p>
                        <?php endif; ?>
                        <?php if (!empty($card['sub_stats'])): ?>
                            <div class="stat-sub-numbers <?php echo $card['details_class'] ?? ''; ?>">
                                <?php foreach ($card['sub_stats'] as $stat): ?>
                                    <span><?php echo htmlspecialchars($stat['label']); ?>: <?php echo htmlspecialchars($stat['value']); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php // 未来可以在这里为不同角色添加更多专属模块，例如快捷链接、待办事项列表等 ?>
    <div class="dashboard-section">
        <h3>快捷导航</h3>
        <ul class="quick-actions">
            <?php if (user_has_role('receptionist')): ?>
                <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_register">患者挂号</a></li>
                <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_appointments">挂号管理</a></li>
                <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_billing">患者缴费</a></li>
            <?php elseif(user_has_role('doctor')): ?>
                 <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_patient_list">我的患者列表</a></li>
                 <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_switch_department">切换科室</a></li>
            <?php else: ?>
                <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=dashboard">返回我的工作台</a></li>
            <?php endif; ?>
        </ul>
    </div>
</div>

<?php // 注意：此通用仪表盘的样式复用 admin/dashboard_view.php 中定义的样式，无需重复编写。 ?>
