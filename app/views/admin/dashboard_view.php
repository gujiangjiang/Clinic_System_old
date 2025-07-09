<?php
/**
 * 文件路径: app/views/admin/dashboard_view.php (已重构)
 * 描述: 管理员仪表盘视图，已将CSS和JS分离。
 */
?>

<div class="admin-content dashboard-container">
    <?php // [关键修复 1] 使用当前用户的全名作为欢迎语 ?>
    <h2><?php echo htmlspecialchars($page_title ?? '管理员仪表盘'); ?></h2>
    <p>欢迎回来，<?php echo htmlspecialchars($_SESSION['full_name'] ?? '管理员'); ?>！这里是您的系统运营数据概览。</p>

    <!-- 1. 今日核心数据统计 -->
    <div class="dashboard-section">
        <h3>今日概览 (<?php echo date('Y-m-d'); ?>)</h3>
        <div class="dashboard-grid stats-grid">
            <div class="stat-card">
                <h4>今日挂号人次</h4>
                <p class="stat-main-number"><?php echo htmlspecialchars($today_registration_stats['total'] ?? 0); ?></p>
                <div class="stat-sub-numbers">
                    <span>门诊: <?php echo htmlspecialchars($today_registration_stats['outpatient'] ?? 0); ?></span>
                    <span>急诊: <?php echo htmlspecialchars($today_registration_stats['emergency'] ?? 0); ?></span>
                </div>
            </div>
            <div class="stat-card">
                <h4>今日收入 (元)</h4>
                <p class="stat-main-number"><?php echo number_format($today_revenue_stats['total'] ?? 0, 2); ?></p>
                <div class="stat-sub-numbers revenue-details">
                    <span>挂号费: <?php echo number_format($today_revenue_stats['registration'] ?? 0, 2); ?></span>
                    <span>药品费: <?php echo number_format($today_revenue_stats['prescription'] ?? 0, 2); ?></span>
                    <span>检验费: <?php echo number_format($today_revenue_stats['lab_test'] ?? 0, 2); ?></span>
                    <span>检查费: <?php echo number_format($today_revenue_stats['imaging_exam'] ?? 0, 2); ?></span>
                    <span>处置费: <?php echo number_format($today_revenue_stats['disposal'] ?? 0, 2); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. 近7日趋势图 -->
    <div class="dashboard-section">
        <h3>近7日业务趋势</h3>
        <div class="dashboard-grid chart-grid">
            <div class="chart-container">
                <?php // [关键修改] 通过 data-* 属性传递PHP数据给JS ?>
                <canvas id="registrationTrendChart" data-weekly-data='<?php echo json_encode($weekly_trend_data, JSON_UNESCAPED_UNICODE); ?>'></canvas>
            </div>
            <div class="chart-container">
                <canvas id="revenueTrendChart" data-weekly-data='<?php echo json_encode($weekly_trend_data, JSON_UNESCAPED_UNICODE); ?>'></canvas>
            </div>
        </div>
    </div>

    <!-- 3. 系统实体统计 -->
    <div class="dashboard-section">
        <h3>系统实体总览</h3>
        <div class="dashboard-grid entity-grid">
            <div class="stat-card entity-card">
                <h4>用户总数</h4>
                <p class="stat-main-number"><?php echo htmlspecialchars($system_entity_counts['users']['total'] ?? 0); ?></p>
                <div class="stat-sub-numbers">
                    <span>医生: <?php echo htmlspecialchars($system_entity_counts['users']['doctor'] ?? 0); ?></span>
                    <span>护士: <?php echo htmlspecialchars($system_entity_counts['users']['nurse'] ?? 0); ?></span>
                </div>
                <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_users" class="btn btn-sm">管理用户</a>
            </div>
            <div class="stat-card entity-card">
                <h4>科室总数</h4>
                <p class="stat-main-number"><?php echo htmlspecialchars($system_entity_counts['departments']['total'] ?? 0); ?></p>
                <div class="stat-sub-numbers">
                    <span>门诊: <?php echo htmlspecialchars($system_entity_counts['departments']['outpatient'] ?? 0); ?></span>
                    <span>急诊: <?php echo htmlspecialchars($system_entity_counts['departments']['emergency'] ?? 0); ?></span>
                </div>
                <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_departments" class="btn btn-sm">管理科室</a>
            </div>
            <div class="stat-card entity-card">
                <h4>检验项目</h4>
                <p class="stat-main-number"><?php echo htmlspecialchars($system_entity_counts['lab_items'] ?? 0); ?></p>
                <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_lab_test_items" class="btn btn-sm">管理检验项目</a>
            </div>
            <div class="stat-card entity-card">
                <h4>检查项目</h4>
                <p class="stat-main-number"><?php echo htmlspecialchars($system_entity_counts['imaging_items'] ?? 0); ?></p>
                 <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_imaging_exam_items" class="btn btn-sm">管理检查项目</a>
            </div>
        </div>
    </div>

    <!-- 4. 快捷操作 (保留) -->
    <div class="dashboard-section">
        <h3>快捷操作</h3>
        <ul class="quick-actions">
            <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_user">添加新用户</a></li>
            <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_department">添加新科室</a></li>
            <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_items_dashboard">进入项目设置</a></li>
            <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_system_settings">系统设置</a></li>
        </ul>
    </div>
</div>

<?php // [关键修改] 使用新的助手函数加载 Chart.js ?>
<?php load_js_library('assets/libs/chart.js', 'https://cdn.jsdelivr.net/npm/chart.js'); ?>
