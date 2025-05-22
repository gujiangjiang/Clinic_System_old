<?php
// 文件路径: app/views/admin/items_dashboard_view.php
// 描述: 项目与药品设置的主面板视图 (版本3 - 添加处置项目管理链接)

// 由 AdminController 或 ItemController 中的 admin_items_dashboard 函数加载
// $page_title 变量应由控制器设置
?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '项目、药品与处置设置'); ?></h2>
    <p>在此页面管理系统中的所有收费项目、药品信息以及处置项目。</p>

    <div class="dashboard-grid">
        <div class="dashboard-card">
            <h3>检验项目管理</h3>
            <p>管理系统中的所有检验项目及其分类。</p>
            <ul>
                <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_lab_test_items" class="btn btn-primary">管理检验项目</a></li>
                <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_lab_test_categories" class="btn btn-secondary">管理检验分类</a></li>
            </ul>
        </div>

        <div class="dashboard-card">
            <h3>检查项目管理</h3>
            <p>管理系统中的所有影像学检查等项目及其分类。</p>
            <ul>
                <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_imaging_exam_items" class="btn btn-primary">管理检查项目</a></li>
                <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_imaging_exam_categories" class="btn btn-secondary">管理检查分类</a></li>
            </ul>
        </div>

        <div class="dashboard-card">
            <h3>药品信息管理</h3>
            <p>管理系统中的所有药品及其分类。</p>
            <ul>
                <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_drugs" class="btn btn-primary">管理药品信息</a></li>
                <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_drug_categories" class="btn btn-secondary">管理药品分类</a></li>
            </ul>
        </div>
        
        <div class="dashboard-card"> <h3>处置项目管理</h3>
            <p>管理系统中的所有处置操作项目及其费用。</p>
            <ul>
                <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_disposal_items" class="btn btn-primary">管理处置项目</a></li>
            </ul>
        </div>
    </div>
</div>

<style>
    .dashboard-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 20px;
        margin-top: 20px;
    }
    .dashboard-card {
        background-color: var(--bg-color-content);
        padding: 20px;
        border-radius: 8px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        border: 1px solid var(--border-color-light);
    }
    .dashboard-card h3 {
        margin-top: 0;
        color: var(--text-color-primary);
        border-bottom: 1px solid var(--border-color-light);
        padding-bottom: 10px;
        margin-bottom: 15px;
    }
    .dashboard-card p {
        font-size: 0.9em;
        color: var(--text-color-secondary);
        margin-bottom: 15px;
    }
    .dashboard-card ul {
        list-style: none;
        padding: 0;
        margin: 0;
    }
    .dashboard-card ul li {
        margin-bottom: 10px;
    }
    .dashboard-card ul li a.btn {
        display: block;
        text-align: center;
    }
</style>
