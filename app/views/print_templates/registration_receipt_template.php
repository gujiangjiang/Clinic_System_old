<?php
// 文件路径: app/views/print_templates/registration_receipt_template.php
// 描述: 挂号凭条打印模板

$appointment = $data_for_template['appointment'] ?? null;
$hospital_settings = $data_for_template['hospital_settings'] ?? [];
$current_print_time = $data_for_template['current_date_time_for_print'] ?? date('Y-m-d H:i:s');

if (!$appointment) { echo "<p>错误：无法加载挂号信息用于打印。</p>"; return; }

$patient_uid_for_qr = $appointment['patient_uid'] ?? null;
$qr_code_data_uri = null;
if ($patient_uid_for_qr && function_exists('generateQrCodeDataUri')) {
    $qr_code_data_uri = generateQrCodeDataUri((string)$patient_uid_for_qr, 60); // 二维码尺寸60px
}
?>
<style>
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; line-height: 1.3; margin:0; padding:0; }
    .receipt-container { width: 70mm; /* 约等于热敏小票宽度 */ margin: 0 auto; padding: 5mm; }
    .receipt-header { text-align: center; margin-bottom: 5mm; }
    .receipt-header h1 { margin: 0 0 2mm 0; font-size: 14px; font-weight: bold; }
    .receipt-header p { margin: 0; font-size: 9px; }
    .qr-code-area { position: absolute; top: 3mm; left: 3mm; }
    .qr-code-area img { width: 15mm; height: 15mm; }
    .receipt-item { margin-bottom: 1.5mm; clear: both; } /* clear:both 避免环绕二维码 */
    .receipt-item strong { display: inline-block; width: 20mm; font-weight: bold; vertical-align: top; }
    .receipt-item span { display: inline-block; width: calc(100% - 22mm); vertical-align: top; }
    hr.separator { border: none; border-top: 1px dashed #000; margin: 3mm 0; }
    .footer-note { text-align: center; font-size: 9px; margin-top: 3mm; }
    .barcode-area { text-align: center; margin-top: 3mm; }
    /* 实际条形码需要JS库或服务器端生成图片，这里仅为占位 */
    .barcode-placeholder { display: inline-block; border: 1px solid #ccc; padding: 2mm; font-size:8px; }
</style>
<div class="receipt-container">
    <?php if ($qr_code_data_uri): ?>
        <div class="qr-code-area">
            <img src="<?php echo $qr_code_data_uri; ?>" alt="Patient UID QR Code">
        </div>
    <?php endif; ?>

    <div class="receipt-header" style="padding-top: <?php echo $qr_code_data_uri ? '17mm' : '0'; ?>;"> <h1><?php echo htmlspecialchars($hospital_settings['hospital_name'] ?? '医院'); ?>挂号凭条</h1>
        <?php if(!empty($hospital_settings['hospital_secondary_name'])): ?>
            <p><?php echo htmlspecialchars($hospital_settings['hospital_secondary_name']); ?></p>
        <?php endif; ?>
    </div>

    <div class="receipt-item"><strong>患者姓名:</strong> <span><?php echo htmlspecialchars($appointment['patient_name']); ?></span></div>
    <div class="receipt-item"><strong>患者ID:</strong> <span><?php echo htmlspecialchars($appointment['patient_uid'] ?? 'N/A'); ?></span></div>
    <div class="receipt-item"><strong>门诊号:</strong> <span><?php echo htmlspecialchars($appointment['full_outpatient_id']); ?></span></div>
    <div class="receipt-item"><strong>性别:</strong> <span><?php echo htmlspecialchars(($appointment['patient_gender'] === 'male' ? '男' : ($appointment['patient_gender'] === 'female' ? '女' : '其他'))); ?></span></div>
    <div class="receipt-item"><strong>年龄:</strong> <span><?php echo htmlspecialchars($appointment['patient_age']); ?> 岁</span></div>
    <div class="receipt-item"><strong>挂号科室:</strong> <span><?php echo htmlspecialchars($appointment['department_name']); ?></span></div>
    <div class="receipt-item"><strong>就诊日期:</strong> <span><?php echo htmlspecialchars($appointment['appointment_date']); ?></span></div>
    <div class="receipt-item"><strong>挂号时间:</strong> <span><?php echo htmlspecialchars(format_datetime_for_display($appointment['created_at'], null, 'Y-m-d H:i')); ?></span></div>
    <div class="receipt-item"><strong>费用类别:</strong> <span><?php echo htmlspecialchars($appointment['fee_category'] ?? '未指定'); // 假设appointment数据包含fee_category ?></span></div>
    
    <hr class="separator">
    
    <div class="receipt-item"><strong>挂号费:</strong> <span><?php echo defined('DEFAULT_REGISTRATION_FEE') ? number_format(DEFAULT_REGISTRATION_FEE, 2) : 'N/A'; ?> 元</span></div>
    <div class="receipt-item"><strong>支付状态:</strong> <span><?php echo ($appointment['payment_status'] === 'paid') ? '已支付' : '待支付'; ?></span></div>
    
    <hr class="separator">
    
    <div class="barcode-area">
        <div class="barcode-placeholder">门诊号: <?php echo htmlspecialchars($appointment['full_outpatient_id']); ?> (条码区)</div>
    </div>

    <div class="footer-note">
        <p>请持此凭条按时就诊，过号作废。</p>
        <p>打印时间: <?php echo $current_print_time; ?></p>
    </div>
</div>
