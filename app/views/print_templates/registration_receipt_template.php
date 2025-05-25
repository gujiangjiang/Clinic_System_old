<?php
// 文件路径: app/views/print_templates/registration_receipt_template.php
// 描述: 挂号凭条打印模板 (版本2 - 添加出生日期)

$appointment = $data_for_template['appointment'] ?? null;
$hospital_settings = $data_for_template['hospital_settings'] ?? [];
$current_print_time = $data_for_template['current_date_time_for_print'] ?? date('Y-m-d H:i:s');

if (!$appointment) { echo "<p>错误：无法加载挂号信息用于打印。</p>"; return; }

$patient_uid_for_qr = $appointment['patient_uid'] ?? null;
// 二维码生成逻辑已移除，如需恢复，请确保 generateQrCodeDataUri 函数可用
$qr_code_data_uri = null; 
// if ($patient_uid_for_qr && function_exists('generateQrCodeDataUri')) {
//     $qr_code_data_uri = generateQrCodeDataUri((string)$patient_uid_for_qr, 60);
// }

// 获取并格式化出生日期
$date_of_birth_display = '未提供';
if (!empty($appointment['date_of_birth']) && $appointment['date_of_birth'] !== '0000-00-00') {
    $date_of_birth_display = htmlspecialchars($appointment['date_of_birth']);
} elseif (!empty($appointment['id_card_number']) && strlen($appointment['id_card_number']) == 18 && function_exists('getBirthDateFromIdCard')) {
    // 确保 validation_helper.php 已被 print_handler.php 引入
    $dob_from_id = getBirthDateFromIdCard($appointment['id_card_number']);
    if ($dob_from_id) {
        $date_of_birth_display = htmlspecialchars($dob_from_id);
    }
}

?>
<style>
    body { font-family: 'DejaVu Sans', "SimSun", sans-serif; font-size: 10px; line-height: 1.3; margin:0; padding:0; }
    .receipt-container { width: 70mm; margin: 0 auto; padding: 5mm; }
    .receipt-header { text-align: center; margin-bottom: 5mm; }
    .receipt-header h1 { margin: 0 0 2mm 0; font-size: 14px; font-weight: bold; }
    .receipt-header p { margin: 0; font-size: 9px; }
    .receipt-item { margin-bottom: 1.5mm; clear: both; }
    .receipt-item strong { display: inline-block; width: 22mm; font-weight: bold; vertical-align: top; } /* 调整宽度 */
    .receipt-item span { display: inline-block; width: calc(100% - 24mm); vertical-align: top; }
    hr.separator { border: none; border-top: 1px dashed #000; margin: 3mm 0; }
    .footer-note { text-align: center; font-size: 9px; margin-top: 3mm; }
    .barcode-area { text-align: center; margin-top: 3mm; }
    .barcode-placeholder { display: inline-block; border: 1px solid #ccc; padding: 2mm; font-size:8px; }
</style>
<div class="receipt-container">
    <?php /* 二维码区域已移除 */ ?>

    <div class="receipt-header">
        <h1><?php echo htmlspecialchars($hospital_settings['hospital_name'] ?? '医院'); ?>挂号凭条</h1>
        <?php if(!empty($hospital_settings['hospital_secondary_name'])): ?>
            <p><?php echo htmlspecialchars($hospital_settings['hospital_secondary_name']); ?></p>
        <?php endif; ?>
    </div>

    <div class="receipt-item"><strong>患者姓名:</strong> <span><?php echo htmlspecialchars($appointment['patient_name']); ?></span></div>
    <div class="receipt-item"><strong>患者ID:</strong> <span><?php echo htmlspecialchars($appointment['patient_uid'] ?? 'N/A'); ?></span></div>
    <div class="receipt-item"><strong>门诊号:</strong> <span><?php echo htmlspecialchars($appointment['full_outpatient_id']); ?></span></div>
    <div class="receipt-item"><strong>性别:</strong> <span><?php echo htmlspecialchars(($appointment['patient_gender'] === 'male' ? '男' : ($appointment['patient_gender'] === 'female' ? '女' : '其他'))); ?></span></div>
    <div class="receipt-item"><strong>出生日期:</strong> <span><?php echo $date_of_birth_display; ?></span></div> <div class="receipt-item"><strong>年龄:</strong> <span><?php echo htmlspecialchars($appointment['patient_age']); ?> 岁</span></div>
    <div class="receipt-item"><strong>挂号科室:</strong> <span><?php echo htmlspecialchars($appointment['department_name']); ?></span></div>
    <div class="receipt-item"><strong>就诊日期:</strong> <span><?php echo htmlspecialchars($appointment['appointment_date']); ?></span></div>
    <div class="receipt-item"><strong>挂号时间:</strong> <span><?php echo htmlspecialchars(format_datetime_for_display($appointment['created_at'] ?? '', null, 'Y-m-d H:i')); ?></span></div>
    <div class="receipt-item"><strong>费用类别:</strong> <span><?php echo htmlspecialchars($appointment['fee_category'] ?? '未指定'); ?></span></div>
    
    <hr class="separator">
    
    <div class="receipt-item"><strong>挂号费:</strong> <span><?php echo defined('DEFAULT_REGISTRATION_FEE') ? number_format(DEFAULT_REGISTRATION_FEE, 2) : 'N/A'; ?> 元</span></div>
    <div class="receipt-item"><strong>支付状态:</strong> <span><?php echo ($appointment['payment_status'] === 'paid') ? '已支付' : '待支付'; ?></span></div>
    
    <hr class="separator">
    
    <div class="barcode-area">
        <div class="barcode-placeholder">门诊号: <?php echo htmlspecialchars($appointment['full_outpatient_id']); ?> (条码区)</div>
    </div>

    <div class="footer-note">
        <p>请妥善保管，按时就诊。</p>
        <p>打印时间: <?php echo $current_print_time; ?></p>
    </div>
</div>
