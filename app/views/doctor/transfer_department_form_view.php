<?php
// 文件路径: app/views/doctor/transfer_department_form_view.php
// 描述: 医生为患者选择转科的表单视图

// 由 DoctorController 中的 doctor_show_transfer_department_form 函数加载
// 控制器应传递:
// $page_title
// $appointment_details (当前预约的详细信息，用于显示患者信息和当前科室)
// $transfer_to_departments (可供选择转入的科室列表)

$current_patient_name = htmlspecialchars($appointment_details['patient_name'] ?? '未知患者');
$current_outpatient_id = htmlspecialchars($appointment_details['full_outpatient_id'] ?? 'N/A');
$current_department_name_of_appointment = htmlspecialchars($appointment_details['department_name'] ?? '未知科室');
$appointment_id_to_transfer = htmlspecialchars($appointment_details['appointment_id'] ?? '');

?>
<div class="doctor-content transfer-department-container">
    <h2><?php echo htmlspecialchars($page_title ?? '患者转科'); ?></h2>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['info_message'])): ?>
        <div class="message info-message"><?php echo $_SESSION['info_message']; unset($_SESSION['info_message']); ?></div>
    <?php endif; ?>


    <div class="patient-summary-for-transfer">
        <p>您正在为患者 <strong><?php echo $current_patient_name; ?></strong> (门诊号: <?php echo $current_outpatient_id; ?>) 办理转科。</p>
        <p>当前科室: <strong><?php echo $current_department_name_of_appointment; ?></strong></p>
    </div>

    <?php if (!empty($transfer_to_departments)): ?>
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_process_transfer_department_action" method="POST" class="form-styled">
            <input type="hidden" name="appointment_id_to_transfer" value="<?php echo $appointment_id_to_transfer; ?>">
            
            <fieldset>
                <legend>选择转入科室</legend>
                <div class="form-group">
                    <label for="new_department_id">目标科室 <span class="required">*</span></label>
                    <select id="new_department_id" name="new_department_id" required class="form-control-lg">
                        <option value="">-- 请选择要转入的科室 --</option>
                        <?php foreach ($transfer_to_departments as $dept): ?>
                            <option value="<?php echo htmlspecialchars($dept['id']); ?>">
                                <?php echo htmlspecialchars($dept['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </fieldset>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-lg">确认转科</button>
                <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_consultation&appointment_id=<?php echo $appointment_id_to_transfer; ?>" class="btn btn-secondary btn-lg">取消</a>
            </div>
        </form>
    <?php else: ?>
        <div class="message info-message">当前没有其他可供转入的激活科室。</div>
        <div style="text-align: center; margin-top:20px;">
             <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_consultation&appointment_id=<?php echo $appointment_id_to_transfer; ?>" class="btn btn-secondary">返回就诊页面</a>
        </div>
    <?php endif; ?>
</div>
<style>
    .transfer-department-container {
        max-width: 700px;
        margin: 30px auto;
        padding: 25px;
    }
    .transfer-department-container h2 {
        text-align: center;
        margin-bottom: 25px;
    }
    .patient-summary-for-transfer {
        background-color: var(--bg-color-table-row-even);
        padding: 15px;
        border-radius: 6px;
        margin-bottom: 25px;
        border: 1px solid var(--border-color-light);
    }
    .patient-summary-for-transfer p {
        margin: 5px 0;
        font-size: 1.05em;
    }
    .form-styled fieldset {
        border: 1px solid var(--border-color-light);
        padding: 15px 20px;
        margin-bottom: 20px;
        border-radius: 5px;
    }
    .form-styled legend {
        font-weight: bold;
        color: var(--text-color-primary);
        padding: 0 10px;
        font-size: 1.1em;
    }
    .form-styled .form-group select.form-control-lg {
        padding: 10px 12px;
        font-size: 1em;
        height: auto;
    }
    .form-styled .form-actions {
        text-align: center;
        margin-top: 30px;
    }
</style>
