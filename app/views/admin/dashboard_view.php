<?php
/**
 * 文件路径: app/views/admin/dashboard_view.php
 * 描述: 全新的、数据驱动的管理员仪表盘视图。
 */

// 确保所有需要的数据变量都已由 AdminController 设置
// $page_title, $today_registration_stats, $today_revenue_stats, 
// $system_entity_counts, $weekly_trend_data
?>

<div class="admin-content dashboard-container">
    <h2><?php echo htmlspecialchars($page_title ?? '管理员仪表盘'); ?></h2>
    <p>欢迎回来，管理员！这里是您的系统运营数据概览。</p>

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
                <canvas id="registrationTrendChart"></canvas>
            </div>
            <div class="chart-container">
                <canvas id="revenueTrendChart"></canvas>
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

<!-- 引入 Chart.js 库 -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // 从PHP获取图表数据
    const weeklyData = <?php echo json_encode($weekly_trend_data, JSON_UNESCAPED_UNICODE); ?>;

    // 获取颜色变量，适配深色/浅色模式
    const style = getComputedStyle(document.body);
    const primaryColor = style.getPropertyValue('--link-color').trim();
    const gridColor = style.getPropertyValue('--border-color-light').trim();
    const textColor = style.getPropertyValue('--text-color-secondary').trim();
    
    // 图表通用配置
    const chartOptions = {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            y: {
                beginAtZero: true,
                ticks: { color: textColor },
                grid: { color: gridColor }
            },
            x: {
                ticks: { color: textColor },
                grid: { color: gridColor }
            }
        },
        plugins: {
            legend: {
                labels: { color: textColor }
            }
        }
    };

    // 1. 渲染挂号人次趋势图
    const regCtx = document.getElementById('registrationTrendChart');
    if (regCtx) {
        new Chart(regCtx, {
            type: 'line',
            data: {
                labels: weeklyData.labels,
                datasets: [{
                    label: '近7日挂号人次',
                    data: weeklyData.registrationData,
                    borderColor: primaryColor,
                    backgroundColor: primaryColor + '33', // 20% 透明度
                    fill: true,
                    tension: 0.3
                }]
            },
            options: chartOptions
        });
    }

    // 2. 渲染收入趋势图
    const revCtx = document.getElementById('revenueTrendChart');
    if (revCtx) {
        new Chart(revCtx, {
            type: 'line',
            data: {
                labels: weeklyData.labels,
                datasets: [{
                    label: '近7日总收入 (元)',
                    data: weeklyData.revenueData,
                    borderColor: '#28a745', // 绿色
                    backgroundColor: '#28a74533',
                    fill: true,
                    tension: 0.3
                }]
            },
            options: chartOptions
        });
    }
});
</script>

<style>
    /* 为新的仪表盘添加专属样式 */
    .dashboard-section {
        margin-bottom: 2.5rem;
    }
    .dashboard-section h3 {
        font-size: 1.4em;
        margin-bottom: 1rem;
        padding-bottom: 0.5rem;
        border-bottom: 1px solid var(--border-color-light);
    }
    .dashboard-grid {
        display: grid;
        gap: 20px;
    }
    .stats-grid {
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    }
    .chart-grid {
        grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
    }
    .entity-grid {
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    }
    .stat-card {
        background-color: var(--bg-color-content);
        padding: 20px;
        border-radius: 8px;
        box-shadow: 0 2px 8px var(--shadow-color-light);
    }
    .stat-card h4 {
        margin-top: 0;
        margin-bottom: 10px;
        font-size: 1.1em;
        color: var(--text-color-secondary);
        font-weight: 500;
    }
    .stat-card .stat-main-number {
        font-size: 2.5em;
        font-weight: 700;
        color: var(--text-color-primary);
        margin: 0 0 10px 0;
    }
    .stat-card .stat-sub-numbers {
        display: flex;
        flex-wrap: wrap;
        gap: 5px 15px;
        font-size: 0.9em;
        color: var(--text-color-secondary);
    }
    .stat-card .revenue-details span {
        min-width: 120px;
    }
    .entity-card .stat-main-number {
        font-size: 2em;
    }
    .entity-card .btn {
        margin-top: 15px;
        width: 100%;
    }
    .chart-container {
        background-color: var(--bg-color-content);
        padding: 20px;
        border-radius: 8px;
        box-shadow: 0 2px 8px var(--shadow-color-light);
        height: 350px;
    }
    .quick-actions li {
        display: inline-block;
        margin-right: 15px;
    }
</style>
