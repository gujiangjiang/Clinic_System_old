<?php
// 文件路径: app/views/admin/items_dashboard_view.php
// 描述: 检查与检验项目设置的主仪表盘 (版本2 - 添加分类管理链接)

// 由 ItemController 中的 admin_items_dashboard 函数加载
// $page_title 由控制器传递
?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '项目设置'); ?></h2>
    <p>管理系统中的医疗检查与检验项目及其分类。</p>

    <div class="dashboard-section">
        <h3>检验项目</h3>
        <div class="dashboard-links">
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_lab_test_items" class="dashboard-link-card">
                <div class="icon-placeholder">&#128220;</div> <h4>检验项目列表</h4>
                <p>管理具体的检验项目，如血常规、尿常规等。</p>
            </a>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_lab_test_categories" class="dashboard-link-card">
                <div class="icon-placeholder">&#128193;</div> <h4>检验分类管理</h4>
                <p>管理检验项目的分类，如生化、免疫等。</p>
            </a>
        </div>
    </div>

    <div class="dashboard-section">
        <h3>检查项目</h3>
        <div class="dashboard-links">
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_imaging_exam_items" class="dashboard-link-card">
                <div class="icon-placeholder">&#128247;</div> <h4>检查项目列表</h4>
                <p>管理DR、CT、MRI、超声等影像学检查项目。</p>
            </a>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_imaging_exam_categories" class="dashboard-link-card">
                 <div class="icon-placeholder">&#128194;</div> <h4>检查分类管理</h4>
                <p>管理检查项目的分类，如放射、超声等。</p>
            </a>
        </div>
    </div>
</div>
<style>
    .dashboard-section {
        margin-bottom: 30px;
        padding-bottom: 20px;
        border-bottom: 1px solid var(--border-color-light);
    }
    .dashboard-section:last-child {
        border-bottom: none;
        margin-bottom: 0;
    }
    .dashboard-section h3 {
        font-size: 1.4em;
        color: var(--text-color-primary);
        margin-bottom: 15px;
    }
    .dashboard-links {
        display: flex;
        flex-wrap: wrap;
        gap: 20px; /* 卡片之间的间距 */
    }
    .dashboard-link-card {
        flex: 1 1 calc(50% - 10px); /* 尝试每行两个卡片，减去gap的一半 */
        max-width: calc(50% - 10px);
        background-color: var(--bg-color-content);
        border: 1px solid var(--border-color-light);
        border-radius: 8px;
        padding: 20px;
        text-decoration: none;
        color: var(--text-color-primary);
        box-shadow: 0 2px 5px var(--shadow-color-light);
        transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
        display: flex;
        flex-direction: column;
        /* align-items: center; */ /* 取消居中对齐，让内容左对齐 */
        /* text-align: center; */ /* 取消文字居中 */
    }
    .dashboard-link-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 3px 8px var(--shadow-color-medium);
        color: var(--link-color);
    }
    .dashboard-link-card .icon-placeholder {
        font-size: 2.5em; /* 图标大小 */
        margin-bottom: 10px;
        color: var(--link-color);
        align-self: flex-start; /* 图标靠左 */
    }
    .dashboard-link-card h4 { /* 修改 h3 为 h4 以便与 section h3 区分 */
        margin-top: 0;
        margin-bottom: 8px;
        font-size: 1.15em;
        color: inherit;
    }
    .dashboard-link-card p {
        font-size: 0.85em;
        color: var(--text-color-secondary);
        line-height: 1.4;
        flex-grow: 1; /* 让p占据剩余空间，如果卡片高度不一致 */
    }
    @media (max-width: 768px) {
        .dashboard-link-card {
            flex-basis: 100%; /* 小屏幕上每行一个卡片 */
            max-width: 100%;
        }
    }
</style>
