<?php
// 文件路径: app/views/admin/dashboard_view.php
// 描述: 管理员仪表盘视图 (版本3 - 更新项目设置链接)
?>

<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '管理员仪表盘'); ?></h2>
    <p>欢迎回来，管理员！这里是您的系统控制中心。</p>

    <div class="dashboard-stats">
        <div class="stat-card">
            <h3>用户总数</h3>
            <p>
                <?php
                try {
                    $stmt = $pdo->query("SELECT COUNT(*) FROM users");
                    echo $stmt->fetchColumn();
                } catch (PDOException $e) {
                    echo "无法获取";
                    error_log("仪表盘获取用户总数失败: " . $e->getMessage());
                }
                ?>
            </p>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_users" class="btn btn-sm">管理用户</a>
        </div>
        <div class="stat-card">
            <h3>科室数量</h3>
            <p>
                <?php
                try {
                    $stmt = $pdo->query("SELECT COUNT(*) FROM departments");
                    echo $stmt->fetchColumn();
                } catch (PDOException $e) {
                    echo "无法获取";
                    error_log("仪表盘获取科室数量失败: " . $e->getMessage());
                }
                ?>
            </p>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_departments" class="btn btn-sm">管理科室</a>
        </div>
        <div class="stat-card">
            <h3>检验项目</h3>
            <p>
                <?php
                try {
                    $stmt = $pdo->query("SELECT COUNT(*) FROM lab_test_items");
                    echo $stmt->fetchColumn();
                } catch (PDOException $e) { echo "无法获取"; }
                ?>
            </p>
             <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_lab_test_items" class="btn btn-sm">管理检验项目</a>
        </div>
        <div class="stat-card">
            <h3>检查项目</h3>
            <p>
                <?php
                try {
                    $stmt = $pdo->query("SELECT COUNT(*) FROM imaging_exam_items");
                    echo $stmt->fetchColumn();
                } catch (PDOException $e) { echo "无法获取"; }
                ?>
            </p>
             <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_imaging_exam_items" class="btn btn-sm">管理检查项目</a>
        </div>
    </div>

    <h3>快捷操作</h3>
    <ul>
        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_user">添加新用户</a></li>
        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_department">添加新科室</a></li>
        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_items_dashboard">进入项目设置</a></li>
        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_system_settings">系统设置</a></li>
    </ul>
</div>
<style>
    /* 样式已移至全局 style.css */
</style>
