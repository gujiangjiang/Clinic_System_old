<?php
// 文件路径: app/views/print_templates/prescription_template.php
// 描述: 处方单打印模板 (版本4 - 添加显示医院第二名称)

// 引入统一的状态助手
require_once __DIR__ . '/../../helpers/status_helper.php';
$gender_map_display = StatusHelper::get_gender_map();

$prescription = $data_for_template['prescription'] ?? null;
$appointment = $data_for_template['appointment'] ?? null; 
$hospital_settings = $data_for_template['hospital_settings'] ?? [];
$current_print_time = $data_for_template['current_date_time_for_print'] ?? date('Y-m-d H:i:s');

if (!$prescription || empty($prescription['details'])) { echo "<p>错误：无法加载处方信息或处方明细为空。</p>"; return; }

$patient_name_display = htmlspecialchars($appointment['patient_name'] ?? ($prescription['patient_name'] ?? ''));
$patient_gender_display_key = $appointment['patient_gender'] ?? ($prescription['patient_gender'] ?? '');
$patient_age_display = htmlspecialchars($appointment['patient_age'] ?? ($prescription['patient_age'] ?? ''));
$patient_uid_display = htmlspecialchars($appointment['patient_uid'] ?? ($prescription['patient_uid'] ?? 'N/A'));
$outpatient_id_display = htmlspecialchars($appointment['full_outpatient_id'] ?? 'N/A');
$department_name_display = htmlspecialchars($appointment['department_name'] ?? 'N/A');
$department_type = $appointment['department_type'] ?? 'outpatient';
// [新增] 提取处方号
$prescription_no_display = htmlspecialchars($prescription['prescription_no'] ?? ('#' . $prescription['id']));

// 获取并格式化出生日期
$date_of_birth_display = '未提供';
$dob_source = $appointment['date_of_birth'] ?? ($prescription['date_of_birth'] ?? null); 
$id_card_source = $appointment['id_card_number'] ?? ($prescription['id_card_number'] ?? null);

if (!empty($dob_source) && $dob_source !== '0000-00-00') {
    $date_of_birth_display = htmlspecialchars($dob_source);
} elseif (!empty($id_card_source) && strlen($id_card_source) == 18 && function_exists('getBirthDateFromIdCard')) {
    $dob_from_id = getBirthDateFromIdCard($id_card_source);
    if ($dob_from_id) {
        $date_of_birth_display = htmlspecialchars($dob_from_id);
    }
}

$qr_code_data_uri = null; 

$prescription_title = ($department_type === 'emergency') ? '急诊处方' : '门诊处方';

$patient_gender_display = $gender_map_display[$patient_gender_display_key] ?? $patient_gender_display_key;

// 临床诊断现在应该由 print_handler.php 正确填充到 $prescription['clinical_diagnosis']
$clinical_diagnosis_display = htmlspecialchars($prescription['clinical_diagnosis'] ?? '见病历');

?>
<style>
    body { font-family: 'DejaVu Sans', "SimSun", "Microsoft YaHei", sans-serif; font-size: 11px; line-height: 1.5; margin: 10mm; }
    .prescription-container { border: 1px solid #000; padding: 5mm; }
    .print-header { text-align: center; margin-bottom: 6mm; position: relative; }
    .print-header h1 { margin: 0 0 1mm 0; font-size: 18px; font-weight: bold; } /* 主标题 */
    .print-header p.secondary-name { margin: 0 0 2mm 0; font-size: 13px; color: #333; } /* 医院第二名称样式 */
    .print-header h2 { margin: 0 0 4mm 0; font-size: 15px; font-weight: bold; } /* 处方类型标题 */
    /* 二维码样式 (如果将来恢复) */
    /* .qr-code-print { position: absolute; top: -2mm; left: -2mm; } */
    /* .qr-code-print img { width: 18mm; height: 18mm; } */
    .info-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 1mm 3mm; margin-bottom: 4mm; font-size:10px; }
    .info-grid div { padding-bottom: 1mm; }
    .info-grid strong { font-weight: bold; }
    .rp-header { font-size: 16px; font-weight: bold; margin: 5mm 0 2mm 0; text-align: left; padding-left:5mm; }
    .drug-list table { width: 100%; border-collapse: collapse; }
    .drug-list th, .drug-list td { border: 1px solid #666; padding: 1.5mm; text-align: left; }
    .drug-list th { background-color: #f0f0f0; font-weight: bold; }
    .totals-section { margin-top: 4mm; text-align: right; font-size:11px; }
    .signatures-section { margin-top: 8mm; display: grid; grid-template-columns: 1fr 1fr; gap: 5mm; font-size:11px;}
    .signatures-section div { margin-top: 6mm; } 
    .print-footer { text-align: center; font-size: 9px; margin-top: 6mm; border-top: 1px solid #ccc; padding-top: 2mm; }
</style>
<div class="prescription-container">
    <?php /* 二维码区域已移除 */ ?>

    <div class="print-header">
        <h1><?php echo htmlspecialchars($hospital_settings['hospital_name'] ?? '医院'); ?></h1>
        <?php if(!empty($hospital_settings['hospital_secondary_name'])): ?>
            <p class="secondary-name"><?php echo htmlspecialchars($hospital_settings['hospital_secondary_name']); ?></p>
        <?php endif; ?>
        <h2><?php echo htmlspecialchars($prescription_title); ?></h2>
    </div>

    <div class="info-grid">
        <div><strong>姓名:</strong> <?php echo $patient_name_display; ?></div>
        <div><strong>性别:</strong> <?php echo $patient_gender_display; ?></div>
        <div><strong>年龄:</strong> <?php echo $patient_age_display; ?> 岁</div>
        <div><strong>患者ID:</strong> <?php echo $patient_uid_display; ?></div>
        <div><strong>出生日期:</strong> <?php echo $date_of_birth_display; ?></div>
        <div><strong>门诊/住院号:</strong> <?php echo $outpatient_id_display; ?></div>
        <div><strong>科别:</strong> <?php echo $department_name_display; ?></div>
        <div><strong>处方日期:</strong> <?php echo htmlspecialchars(format_datetime_for_display($prescription['created_at'], null, 'Y-m-d')); ?></div>
        <div><strong>处方号:</strong> <?php echo $prescription_no_display; ?></div>
        <div style="grid-column: span 2;"><strong>临床诊断:</strong> <?php echo $clinical_diagnosis_display; ?></div>
    </div>

    <div class="rp-header">R<sub>P</sub></div>
    <div class="drug-list">
        <table>
            <thead>
                <tr>
                    <th>药品名称 (规格)</th>
                    <th>用法用量</th>
                    <th>数量</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($prescription['details'] as $detail): ?>
                <tr>
                    <td><?php echo htmlspecialchars($detail['drug_name_at_order']); ?> (<?php echo htmlspecialchars($detail['strength_at_order']); ?>)</td>
                    <td><?php echo htmlspecialchars($detail['route'] ?? ''); ?> <?php echo htmlspecialchars($detail['dosage'] ?? ''); ?> <?php echo htmlspecialchars($detail['frequency'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($detail['quantity']); ?> <?php echo htmlspecialchars($detail['unit_at_order']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if(!empty($prescription['prescription_text'])): ?>
        <div style="margin-top: 3mm; font-size:10px;"><strong>医师嘱托:</strong> <?php echo nl2br(htmlspecialchars($prescription['prescription_text'])); ?></div>
    <?php endif; ?>

    <div class="totals-section">
        <strong>处方总金额:</strong> <?php echo number_format($prescription['total_price'], 2); ?> 元
    </div>

    <div class="signatures-section">
        <div><span class="label">医师签名:</span> <?php echo htmlspecialchars($prescription['doctor_name'] ?? ''); ?></div>
        <div><span class="label">审核药师:</span> _________________</div>
        <div><span class="label">调配药师:</span> _________________</div>
        <div><span class="label">核对发药:</span> _________________</div>
    </div>

    <div class="print-footer">
        处方有效期：3天 | 打印时间: <?php echo $current_print_time; ?>
    </div>
</div>
