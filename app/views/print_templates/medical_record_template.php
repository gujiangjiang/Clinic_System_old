<?php
// 文件路径: app/views/print_templates/medical_record_template.php
// 描述: 门急诊病历打印模板 (版本5 - 显示医院第二名称)

// 引入统一的状态助手
require_once __DIR__ . '/../../helpers/status_helper.php';

// 从Helper获取映射数组
$marital_status_map = StatusHelper::get_marital_status_map();


$appointment = $data_for_template['appointment'] ?? null;
$medical_record = $data_for_template['medical_record'] ?? null;
$hospital_settings = $data_for_template['hospital_settings'] ?? [];
$current_print_time = $data_for_template['current_date_time_for_print'] ?? date('Y-m-d H:i:s');
$doctor_info = $data_for_template['doctor_info'] ?? null; 

if (!$appointment) { 
    echo "<p>错误：无法加载预约信息用于打印病历。</p>"; 
    return; 
}

$patient_uid_for_qr = $appointment['patient_uid'] ?? null;
$qr_code_data_uri = null;
if ($patient_uid_for_qr && function_exists('generateQrCodeDataUri')) {
    $qr_code_data_uri = generateQrCodeDataUri((string)$patient_uid_for_qr, 80); 
}

$department_type = $appointment['department_type'] ?? 'outpatient'; 
$record_title = ($department_type === 'emergency') ? '急诊电子病历' : '门诊电子病历';

// 获取并格式化出生日期
$date_of_birth_display = '未提供';
// 优先使用 $appointment 数组中已有的 date_of_birth (应由 print_handler.php 从数据库获取并传递)
if (!empty($appointment['date_of_birth']) && $appointment['date_of_birth'] !== '0000-00-00') {
    $date_of_birth_display = htmlspecialchars($appointment['date_of_birth']);
} elseif (!empty($appointment['id_card_number']) && strlen($appointment['id_card_number']) == 18) {
    // 只有当数据库中 date_of_birth 为空时，才尝试从身份证号提取
    if (function_exists('getBirthDateFromIdCard')) { // 确保 validation_helper.php 已被引入
        $dob_from_id = getBirthDateFromIdCard($appointment['id_card_number']);
        if ($dob_from_id) {
            $date_of_birth_display = htmlspecialchars($dob_from_id);
        }
    }
}

$age_display = htmlspecialchars($appointment['patient_age'] ?? '未知');

$marital_status_key = $appointment['marital_status'] ?? 'unknown'; // 从 $appointment 获取键名
$marital_status_display = htmlspecialchars($marital_status_map[$marital_status_key] ?? $marital_status_key);


?>
<style>
    body { font-family: 'DejaVu Sans', "SimSun", "Microsoft YaHei", sans-serif; font-size: 12px; line-height: 1.6; margin: 15mm; }
    .print-header { text-align: center; margin-bottom: 8mm; position: relative;}
    .print-header h1 { margin: 0 0 1mm 0; font-size: 20px; font-weight: bold; } /* 调整主标题边距 */
    .print-header p.secondary-name { margin: 0 0 2mm 0; font-size: 14px; color: #333; } /* 医院第二名称样式 */
    .print-header h2 { margin: 0 0 5mm 0; font-size: 16px; font-weight: normal; }
    .qr-code-print { position: absolute; top: 0; left: 0; }
    .qr-code-print img { width: 20mm; height: 20mm; }
    .patient-info-table { width: 100%; border-collapse: collapse; margin-bottom: 6mm; font-size:11px; }
    .patient-info-table td { border: 1px solid #333; padding: 2mm; }
    .patient-info-table td.label { font-weight: bold; width: 20%; background-color: #f0f0f0; }
    .patient-info-table td.value { width: 30%; }
    .record-section { margin-bottom: 5mm; }
    .record-section h3 { font-size: 13px; font-weight: bold; border-bottom: 1px solid #333; padding-bottom: 1mm; margin-bottom: 2mm; margin-top:0; }
    .record-section p, .record-section ul { margin: 0 0 2mm 0; padding-left: 0; list-style-position: inside;}
    .record-section ul li { margin-bottom: 1mm; }
    .signature-area { margin-top: 10mm; }
    .signature-area .label { font-weight: bold; }
    .print-footer { text-align: right; font-size: 10px; margin-top: 10mm; border-top: 1px solid #ccc; padding-top: 2mm;}
</style>
<div>
    <?php /* 二维码区域已移除 */ ?>

    <div class="print-header">
        <h1><?php echo htmlspecialchars($hospital_settings['hospital_name'] ?? '医院'); ?></h1>
        <?php if(!empty($hospital_settings['hospital_secondary_name'])): ?>
            <p class="secondary-name"><?php echo htmlspecialchars($hospital_settings['hospital_secondary_name']); ?></p>
        <?php endif; ?>
        <h2><?php echo htmlspecialchars($record_title); ?></h2>
    </div>

    <table class="patient-info-table">
        <tr>
            <td class="label">姓名</td><td class="value"><?php echo htmlspecialchars($appointment['patient_name']); ?></td>
            <td class="label">性别</td><td class="value"><?php echo htmlspecialchars(($appointment['patient_gender'] === 'male' ? '男' : ($appointment['patient_gender'] === 'female' ? '女' : '其他'))); ?></td>
        </tr>
        <tr>
            <td class="label">年龄</td><td class="value"><?php echo $age_display; ?> 岁</td>
            <td class="label">出生日期</td><td class="value"><?php echo $date_of_birth_display; ?></td>
        </tr>
        <tr>
            <td class="label">患者ID</td><td class="value"><?php echo htmlspecialchars($appointment['patient_uid'] ?? 'N/A'); ?></td>
            <?php if ($department_type === 'outpatient'): ?>
                <td class="label">身份证号</td><td class="value"><?php echo htmlspecialchars($appointment['id_card_number'] ?? '未提供'); ?></td>
            <?php else: ?>
                <td class="label">门诊/急诊号</td><td class="value"><?php echo htmlspecialchars($appointment['full_outpatient_id']); ?></td>
            <?php endif; ?>
        </tr>
        <tr>
            <td class="label">就诊科室</td><td class="value"><?php echo htmlspecialchars($appointment['department_name']); ?></td>
            <td class="label">就诊时间</td><td class="value"><?php echo htmlspecialchars(format_datetime_for_display($appointment['created_at'] ?? '', null, 'Y-m-d H:i')); ?></td>
        </tr>
        <?php if ($department_type === 'outpatient'): ?>
             <tr>
                <td class="label">民族</td><td class="value"><?php echo htmlspecialchars($appointment['ethnicity'] ?? 'N/A'); ?></td>
                <td class="label">职业</td><td class="value"><?php echo htmlspecialchars($appointment['occupation'] ?? 'N/A'); ?></td>
            </tr>
             <tr>
                <td class="label">婚姻状况</td><td class="value"><?php echo $marital_status_display; ?></td>
                <td class="label">联系电话</td><td class="value"><?php echo htmlspecialchars($appointment['phone_number'] ?? 'N/A'); ?></td>
            </tr>
            <tr>
                <td class="label">联系地址</td><td colspan="3" class="value"><?php echo htmlspecialchars($appointment['address'] ?? 'N/A'); ?></td>
            </tr>
        <?php endif; ?>
    </table>

    </div>


    <?php if ($medical_record): ?>
        <div class="record-section">
            <h3>主诉</h3>
            <p><?php echo nl2br(htmlspecialchars($medical_record['chief_complaint'] ?? '无')); ?></p>
        </div>
        <div class="record-section">
            <h3>现病史</h3>
            <p><?php echo nl2br(htmlspecialchars($medical_record['history_present_illness'] ?? '无')); ?></p>
        </div>
        <div class="record-section">
            <h3>既往史</h3>
            <p><?php echo nl2br(htmlspecialchars($medical_record['past_medical_history'] ?? '无')); ?></p>
        </div>
        <div class="record-section">
            <h3>体格检查</h3>
            <p><?php echo nl2br(htmlspecialchars($medical_record['physical_examination'] ?? '无')); ?></p>
        </div>
        <div class="record-section">
            <h3>初步诊断</h3>
            <p>
                <?php if(!empty($medical_record['preliminary_diagnosis_icd_code'])): ?>
                    <strong>ICD-10:</strong> <?php echo htmlspecialchars($medical_record['preliminary_diagnosis_icd_code']); ?> <br>
                <?php endif; ?>
                <?php echo nl2br(htmlspecialchars($medical_record['preliminary_diagnosis_text'] ?? '无')); ?>
            </p>
        </div>
        
        <?php if(!empty($data_for_template['ordered_lab_tests']) || !empty($data_for_template['ordered_imaging_exams']) || !empty($data_for_template['ordered_prescriptions']) || !empty($data_for_template['ordered_disposal_items'])): ?>
        <div class="record-section">
            <h3>医嘱与处置</h3>
            <?php if(!empty($data_for_template['ordered_lab_tests'])): ?>
                <p><strong>检验项目:</strong> 
                    <?php foreach($data_for_template['ordered_lab_tests'] as $lt): echo htmlspecialchars($lt['item_name']) . '； '; endforeach; ?>
                </p>
            <?php endif; ?>
            <?php if(!empty($data_for_template['ordered_imaging_exams'])): ?>
                <p><strong>检查项目:</strong> 
                    <?php foreach($data_for_template['ordered_imaging_exams'] as $ie): echo htmlspecialchars($ie['item_name']) . '； '; endforeach; ?>
                </p>
            <?php endif; ?>
            <?php if(!empty($data_for_template['ordered_prescriptions'])): ?>
                 <p><strong>处方:</strong> (详情见处方单)</p>
            <?php endif; ?>
            <?php if(!empty($data_for_template['ordered_disposal_items'])): ?>
                <p><strong>处置项目:</strong> 
                    <?php foreach($data_for_template['ordered_disposal_items'] as $di): echo htmlspecialchars($di['item_name']) . ' (数量:'.$di['quantity'].')； '; endforeach; ?>
                </p>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
        <?php // [新增] 显示嘱托内容 ?>
        <?php if(!empty($medical_record['doctor_advice'])): ?>
        <div class="record-section">
            <h3>嘱托</h3>
            <p><?php echo nl2br(htmlspecialchars($medical_record['doctor_advice'])); ?></p>
        </div>
        <?php endif; ?>

        <div class="signature-area">
            <span class="label">医师签名:</span> <span><?php echo htmlspecialchars($medical_record['doctor_signature'] ?? ($doctor_info['full_name'] ?? '')); ?></span>
        </div>
    <?php else: ?>
        <p><strong>病历记录尚未填写或无法加载。</strong></p>
    <?php endif; ?>

    <div class="print-footer">
        打印时间: <?php echo $current_print_time; ?>
        <span style="float:right;">第 1 页 / 共 1 页</span>
    </div>
</div>
