<?php // =============================================================== ?>
<?php // 文件: app/views/doctor/partials/_patient_info_bar.php ?>
<?php // 描述: 患者信息栏组件 ?>
<?php // =============================================================== ?>

<div class="patient-info-bar">
    <div class="info-item"><strong>患者ID:</strong> <?php echo $patient_uid_display; ?></div>
    <div class="info-item"><strong>门诊号:</strong> <?php echo $outpatient_id; ?></div>
    <div class="info-item"><strong>姓名:</strong> <?php echo $patient_name; ?></div>
    <div class="info-item"><strong>性别:</strong> <?php echo $patient_gender_display; ?></div>
    <div class="info-item"><strong>年龄:</strong> <?php echo $patient_age; ?> 岁</div>
    <div class="info-item"><strong>就诊科室:</strong> <?php echo htmlspecialchars($appointment_details['department_name'] ?? $current_working_department_name); ?></div>
    <div class="info-item"><strong>病历状态:</strong> <span class="status-<?php echo $medical_record_status; ?>"><?php echo $is_record_finalized ? '已定稿' : '草稿'; ?></span></div>
    <div class="info-item"><strong>就诊状态:</strong> <span class="status-<?php echo htmlspecialchars($appointment_details['appointment_status'] ?? ''); ?>"><?php echo htmlspecialchars($status_map[$appointment_details['appointment_status']] ?? '未知'); ?></span></div>
</div>