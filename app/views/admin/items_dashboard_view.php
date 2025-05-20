<?php
// 文件路径: app/views/admin/items_dashboard_view.php
// 描述: 检查与检验项目设置的主仪表盘

// 由 ItemController 中的 admin_items_dashboard 函数加载
// $page_title 由控制器传递
?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '项目设置'); ?></h2>
    <p>请选择要管理的医疗项目类型：</p>

    <div class="dashboard-links">
        <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_lab_test_items" class="dashboard-link-card">
            <div class="icon-placeholder">&#9877;</div> <h3>检验项目管理</h3>
            <p>管理血液、尿液、生化等检验项目。</p>
        </a>
        <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_imaging_exam_items" class="dashboard-link-card">
            <div class="icon-placeholder">&#128247;</div> <h3>检查项目管理</h3>
            <p>管理DR、CT、MRI、超声等影像学检查项目。</p>
        </a>
    </div>
</div>
<style>
    .dashboard-links {
        display: flex;
        flex-wrap: wrap;
        gap: 20px; /* 卡片之间的间距 */
        margin-top: 20px;
    }
    .dashboard-link-card {
        flex: 1 1 300px; /* flex-grow, flex-shrink, flex-basis */
        background-color: var(--bg-color-content);
        border: 1px solid var(--border-color-light);
        border-radius: 8px;
        padding: 25px;
        text-decoration: none;
        color: var(--text-color-primary);
        box-shadow: 0 2px 5px var(--shadow-color-light);
        transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
    }
    .dashboard-link-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 4px 10px var(--shadow-color-medium);
        color: var(--link-color);
    }
    .dashboard-link-card .icon-placeholder {
        font-size: 3em; /* 图标大小 */
        margin-bottom: 15px;
        color: var(--link-color);
    }
    .dashboard-link-card h3 {
        margin-top: 0;
        margin-bottom: 10px;
        font-size: 1.3em;
        color: inherit; /* 继承父元素的颜色，以便悬停时一起变色 */
    }
    .dashboard-link-card p {
        font-size: 0.9em;
        color: var(--text-color-secondary);
        line-height: 1.5;
    }
</style>
