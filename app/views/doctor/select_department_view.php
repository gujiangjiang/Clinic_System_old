<?php
// 文件路径: app/views/doctor/select_department_view.php
// 描述: 医生选择工作科室的视图

// 由 DoctorController 中的 doctor_dashboard_or_select_department 函数加载
// 控制器应传递:
// $page_title
// $departments_for_selection (医生可选择的激活科室列表)
?>
<div class="doctor-content select-department-container">
    <h2><?php echo htmlspecialchars($page_title ?? '选择工作科室'); ?></h2>

    <?php if (isset($_SESSION['info_message'])): ?>
        <div class="message info-message"><?php echo $_SESSION['info_message']; unset($_SESSION['info_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <p>您被分配到以下多个激活的科室，请选择您当前要进入的工作科室：</p>

    <?php if (!empty($departments_for_selection)): ?>
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_set_working_department_action" method="POST" class="form-styled">
            <div class="form-group">
                <label for="selected_department_id">选择科室:</label>
                <select id="selected_department_id" name="selected_department_id" required class="form-control-lg">
                    <option value="">-- 请选择 --</option>
                    <?php foreach ($departments_for_selection as $dept): ?>
                        <option value="<?php echo htmlspecialchars($dept['department_id']); ?>">
                            <?php echo htmlspecialchars($dept['department_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-lg">进入科室</button>
            </div>
        </form>
    <?php else: ?>
        <div class="message info-message">您当前没有被分配到任何激活的科室。请联系管理员。</div>
    <?php endif; ?>
</div>
<style>
    .select-department-container {
        max-width: 600px;
        margin: 30px auto;
        padding: 25px;
        background-color: var(--bg-color-content);
        border-radius: 8px;
        box-shadow: 0 4px 12px var(--shadow-color-medium);
    }
    .select-department-container h2 {
        text-align: center;
        margin-bottom: 25px;
        color: var(--text-color-primary);
    }
    .select-department-container p {
        text-align: center;
        margin-bottom: 20px;
        font-size: 1.05em;
        color: var(--text-color-secondary);
    }
    .form-styled .form-group select.form-control-lg {
        padding: 12px 15px;
        font-size: 1.1em; /* 使下拉框更大一些 */
        height: auto; /* 确保高度自适应 */
    }
    .form-styled .form-actions {
        text-align: center; /* 按钮居中 */
        margin-top: 30px;
    }
</style>
