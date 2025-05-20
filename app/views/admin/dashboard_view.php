<?php
// 文件路径: app/views/admin/dashboard_view.php
// 描述: 管理员仪表盘视图 (版本2 - 更新科室管理链接)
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
            <h3>今日挂号</h3>
            <p>
                <?php
                try {
                    $today_date = date('Y-m-d');
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date = ?");
                    $stmt->execute([$today_date]);
                    echo $stmt->fetchColumn();
                } catch (PDOException $e) {
                    echo "无法获取";
                    error_log("仪表盘获取今日挂号数量失败: " . $e->getMessage());
                }
                ?>
            </p>
             <a href="<?php echo APP_BASE_URL; ?>index.php?page=appointments_today" class="btn btn-sm">查看详情</a>
        </div>
    </div>

    <h3>快捷操作</h3>
    <ul>
        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_user">添加新用户</a></li>
        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_department">添加新科室</a></li>
        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_system_settings">系统设置</a></li>
    </ul>
</div>
<style>
    /* 样式已移至全局 style.css */
</style>
