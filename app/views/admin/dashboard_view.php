<?php
// 文件路径: app/views/admin/dashboard_view.php
// 描述: 管理员仪表盘视图

// 此视图应该在控制器函数中被包含 (include 或 require)
// 控制器会准备好 $page_title 和其他可能需要的数据

// 可以在这里添加一些管理员仪表盘的统计信息或快捷链接
// 例如:
// $stmt_users_count = $pdo->query("SELECT COUNT(*) FROM users");
// $users_count = $stmt_users_count->fetchColumn();
//
// $stmt_patients_count = $pdo->query("SELECT COUNT(*) FROM patients");
// $patients_count = $stmt_patients_count->fetchColumn();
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
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_departments" class="btn btn-sm">管理科室</a> </div>
        <div class="stat-card">
            <h3>今日挂号</h3>
            <p>
                <?php
                try {
                    // 获取当前服务器时区下的日期
                    // 注意：如果系统设置了时区，PHP的date()函数会使用该时区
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
             <a href="<?php echo APP_BASE_URL; ?>index.php?page=appointments_today" class="btn btn-sm">查看详情</a> </div>
        </div>

    <h3>快捷操作</h3>
    <ul>
        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_user">添加新用户</a></li>
        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_add_department">添加新科室</a></li> <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=system_settings">系统设置</a></li> </ul>
</div>

<style>
    .admin-content { padding: 20px; }
    .dashboard-stats { display: flex; flex-wrap: wrap; gap: 20px; margin-bottom: 30px; }
    .stat-card {
        background-color: #fff;
        border: 1px solid #e0e0e0;
        border-radius: 8px;
        padding: 20px;
        flex: 1;
        min-width: 200px; /* 确保卡片不会太窄 */
        box-shadow: 0 2px 4px rgba(0,0,0,0.05);
    }
    .stat-card h3 { margin-top: 0; color: #333; font-size: 1.2em; }
    .stat-card p { font-size: 2em; color: #007bff; margin: 10px 0; font-weight: bold; }
    .stat-card a.btn-sm {
        display: inline-block;
        margin-top: 10px;
        padding: 6px 12px;
        font-size: 0.9em;
        text-decoration: none;
        background-color: #6c757d;
        color: white;
        border-radius: 4px;
    }
    .stat-card a.btn-sm:hover { background-color: #5a6268; }
    .admin-content h3 { margin-top: 30px; margin-bottom: 10px; font-size: 1.4em; color: #444;}
    .admin-content ul { list-style: none; padding-left: 0; }
    .admin-content ul li { margin-bottom: 8px; }
    .admin-content ul li a { text-decoration: none; color: #007bff; }
    .admin-content ul li a:hover { text-decoration: underline; }
</style>
