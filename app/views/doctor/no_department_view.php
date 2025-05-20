<?php
// 文件路径: app/views/doctor/no_department_view.php
// 描述: 医生未分配到科室时的提示视图

// 由 DoctorController 中的 doctor_dashboard_or_select_department 函数加载
// 控制器应传递:
// $page_title
// (消息通常通过 $_SESSION['info_message'] 或 $_SESSION['error_message'] 传递)
?>
<div class="doctor-content no-department-container">
    <h2><?php echo htmlspecialchars($page_title ?? '无可用科室'); ?></h2>

    <?php if (isset($_SESSION['info_message'])): ?>
        <div class="message info-message"><?php echo $_SESSION['info_message']; unset($_SESSION['info_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <p>您目前没有被分配到任何激活的科室，或者您分配的科室当前不可用。</p>
    <p>请联系系统管理员为您分配科室或检查科室状态。</p>
    
    <div style="text-align: center; margin-top: 20px;">
        <a href="<?php echo APP_BASE_URL; ?>logout.php" class="btn btn-secondary">退出登录</a>
    </div>
</div>
<style>
    .no-department-container {
        max-width: 600px;
        margin: 50px auto;
        padding: 30px;
        text-align: center;
        background-color: var(--bg-color-content);
        border: 1px solid var(--border-color-light);
        border-radius: 8px;
        box-shadow: 0 2px 8px var(--shadow-color-light);
    }
    .no-department-container h2 {
        color: var(--text-color-primary);
        margin-bottom: 20px;
    }
    .no-department-container p {
        color: var(--text-color-secondary);
        font-size: 1.1em;
        line-height: 1.7;
        margin-bottom: 15px;
    }
</style>
