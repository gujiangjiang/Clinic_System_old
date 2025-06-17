<?php // =========================================================================== ?>
<?php // 文件: app/views/receptionist/partials/_register_payment_confirmation.php ?>
<?php // =========================================================================== ?>
<fieldset class="form-fieldset payment-confirmation-section">
    <legend>挂号费缴费确认</legend>
    <p>患者 <strong><?php echo htmlspecialchars($appointment_for_payment['patient_name']); ?></strong> 
       (患者ID: <strong><?php echo htmlspecialchars($appointment_for_payment['patient_uid']); ?></strong>)
       (门诊号: <strong><?php echo htmlspecialchars($appointment_for_payment['outpatient_id']); ?></strong>)
       <?php if (!empty($appointment_for_payment['department_visit_sequence'])): ?>
           (本科室就诊序号: <strong><?php echo htmlspecialchars($appointment_for_payment['department_visit_sequence']); ?></strong>)
       <?php endif; ?>
       已提交挂号，状态：等待缴费。
    </p>
    <p><strong>应缴挂号费: <?php echo number_format((float)($appointment_for_payment['registration_fee'] ?? 0), 2); ?> 元</strong></p>
    <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_confirm_payment_action" method="POST" class="form-inline">
        <input type="hidden" name="appointment_id_for_payment" value="<?php echo htmlspecialchars($appointment_for_payment['appointment_id']); ?>">
        <button type="submit" class="btn btn-primary">确认挂号费已缴</button>
    </form>
</fieldset>