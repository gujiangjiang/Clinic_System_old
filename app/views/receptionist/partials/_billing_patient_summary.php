<?php
// 文件: app/views/receptionist/partials/_billing_patient_summary.php
// 描述: 患者信息概要组件 (已添加 data-patient-name 属性)
?>
<!-- 关键改动: 在主div上添加 data-patient-name 属性 -->
<div class="patient-summary-for-billing" data-patient-name="<?php echo htmlspecialchars($patient_info['name'] ?? ''); ?>">
    <h4>患者信息</h4>
    <p>
        <strong>患者ID:</strong> <?php echo htmlspecialchars($patient_info['patient_uid'] ?? 'N/A'); ?> |
        <strong>姓名:</strong> <?php echo htmlspecialchars($patient_info['name'] ?? 'N/A'); ?>
       <?php if(!empty($patient_info['id_card_number'])): ?> | <strong>身份证号:</strong> <?php echo htmlspecialchars($patient_info['id_card_number']); ?> <?php endif; ?>
       <?php if(isset($patient_info['current_appointment_for_search'])): ?>
            | <strong>当前查询门诊号:</strong> <?php echo htmlspecialchars($patient_info['current_appointment_for_search']['full_outpatient_id'] ?? ''); ?>
       <?php endif; ?>
    </p>
</div>
