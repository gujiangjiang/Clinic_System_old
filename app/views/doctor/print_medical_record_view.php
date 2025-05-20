<?php
// 文件路径: app/views/doctor/print_medical_record_view.php
// 描述: 用于打印病历的专用视图

// 由 DoctorController 中的 doctor_print_medical_record_page 函数加载
// 控制器应传递:
// $page_title (例如 "打印病历 - 患者姓名")
// $appointment_details (包含预约和患者信息)
// $medical_record (病历主记录)
// $ordered_lab_tests (已开具的检验单)
// $ordered_imaging_exams (已开具的检查单)
// $ordered_prescriptions (已开具的处方及其明细)
// $hospital_settings (系统设置，如医院名称)

// 从传递的数据中提取信息
$patient_name = htmlspecialchars($appointment_details['patient_name'] ?? '未知');
$patient_age = htmlspecialchars($appointment_details['patient_age'] ?? '未知');
$patient_gender_from_db = $appointment_details['patient_gender'] ?? '未知';
$outpatient_id = htmlspecialchars($appointment_details['full_outpatient_id'] ?? '未知');
$appointment_date = htmlspecialchars(date('Y年m月d日', strtotime($appointment_details['appointment_date'] ?? 'now')));
$department_name = htmlspecialchars($appointment_details['department_name'] ?? '未知科室');

$gender_display_map = ['male' => '男', 'female' => '女', 'other' => '其他'];
$patient_gender_display = $gender_display_map[$patient_gender_from_db] ?? $patient_gender_from_db;

$hospital_name_print = htmlspecialchars($hospital_settings['hospital_name'] ?? APP_NAME);

$status_map = [ 
    'pending_payment' => '等待缴费', 'awaiting_consultation' => '等待就诊',
    'in_consultation' => '就诊中', 'consultation_completed' => '就诊完毕',
    'cancelled' => '已取消', 'refunded' => '已退费', 'pending' => '待处理/待收费', 
    'awaiting_sample' => '待采样', 'sampled' => '已采样', 
    'awaiting_exam' => '待检查', 
    'processing' => '处理中', 'completed' => '已完成',
    'pending_pharmacy' => '待药房发药', 'dispensed' => '已发药',
    'pending_nursing' => '待执行', 'administered' => '已执行'
];
$payment_status_map = [
    'pending' => '待支付', 'paid' => '已支付',
    'refund_requested' => '退费申请中', 'refunded' => '已退费',
    'not_applicable' => '不适用'
];

?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($page_title ?? '打印病历'); ?></title>
    <style>
        body {
            font-family: 'SimSun', '宋体', serif; /* 使用衬线字体，更适合打印 */
            margin: 20px;
            font-size: 12pt; /* 打印常用字号 */
            line-height: 1.6;
            color: #000;
        }
        .print-container {
            width: 100%;
            max-width: 700px; /* 模拟A4宽度减去页边距 */
            margin: 0 auto;
        }
        .hospital-header {
            text-align: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #000;
            padding-bottom: 10px;
        }
        .hospital-header h1 {
            font-size: 18pt;
            margin: 0 0 5px 0;
            font-weight: bold;
        }
        .hospital-header p {
            font-size: 10pt;
            margin: 0;
        }
        .section-title {
            font-size: 14pt;
            font-weight: bold;
            margin-top: 15px;
            margin-bottom: 8px;
            border-bottom: 1px solid #ccc;
            padding-bottom: 3px;
        }
        .patient-info-print table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
        }
        .patient-info-print th, .patient-info-print td {
            text-align: left;
            padding: 4px 0;
            font-size: 11pt;
        }
        .patient-info-print th {
            width: 80px; /* 标签宽度 */
            font-weight: bold;
        }

        .record-item {
            margin-bottom: 10px;
        }
        .record-item strong {
            display: block;
            font-size: 11pt;
            margin-bottom: 3px;
        }
        .record-item p, .record-item div {
            margin: 0 0 5px 0;
            padding-left: 10px; /* 轻微缩进 */
            font-size: 11pt;
            white-space: pre-wrap; /* 保留换行和空格 */
            word-wrap: break-word;
        }
        .ordered-list {
            list-style: none;
            padding-left: 10px;
        }
        .ordered-list li {
            margin-bottom: 4px;
            font-size: 11pt;
        }
        .prescription-details-list {
            list-style: disc;
            padding-left: 30px; /* 更深的缩进 */
            margin-top: 3px;
        }
        .prescription-details-list li {
            font-size: 10pt;
            margin-bottom: 2px;
        }
        .footer-print {
            margin-top: 30px;
            padding-top: 10px;
            border-top: 1px solid #000;
            font-size: 10pt;
        }
        .doctor-signature-area {
            margin-top: 20px;
            text-align: right;
        }
        .doctor-signature-area span {
            display: inline-block;
            width: 200px; /* 签名区域宽度 */
            border-bottom: 1px solid #000;
            margin-left: 10px;
            height: 20px; /* 给签名留出空间 */
        }

        @media print {
            body {
                margin: 0; /* 打印时通常不需要页边距，由打印机设置 */
                font-size: 10pt; /* 打印时可以适当缩小字号 */
            }
            .print-container {
                width: 100%;
                max-width: none;
                margin: 0;
                box-shadow: none;
                border: none;
            }
            .no-print {
                display: none !important; /* 隐藏不需要打印的元素 */
            }
            /* 确保表格在打印时不会被截断 */
            table, tr, td, th, tbody, thead, tfoot {
                page-break-inside: avoid !important;
            }
        }
    </style>
</head>
<body onload="window.print();"> <div class="print-container">
        <div class="hospital-header">
            <h1><?php echo $hospital_name_print; ?></h1>
            <p>门（急）诊病历</p>
        </div>

        <div class="patient-info-print">
            <table>
                <tr>
                    <th>门诊号:</th><td><?php echo $outpatient_id; ?></td>
                    <th>姓名:</th><td><?php echo $patient_name; ?></td>
                </tr>
                <tr>
                    <th>性别:</th><td><?php echo $patient_gender_display; ?></td>
                    <th>年龄:</th><td><?php echo $patient_age; ?> 岁</td>
                </tr>
                <tr>
                    <th>就诊日期:</th><td><?php echo $appointment_date; ?></td>
                    <th>就诊科室:</th><td><?php echo $department_name; ?></td>
                </tr>
            </table>
        </div>

        <div class="section-title">病历记录</div>
        <div class="record-item"><strong>主诉:</strong> <p><?php echo nl2br(htmlspecialchars($medical_record['chief_complaint'] ?? '')); ?></p></div>
        <div class="record-item"><strong>现病史:</strong> <p><?php echo nl2br(htmlspecialchars($medical_record['history_present_illness'] ?? '')); ?></p></div>
        <div class="record-item"><strong>既往史:</strong> <p><?php echo nl2br(htmlspecialchars($medical_record['past_medical_history'] ?? '')); ?></p></div>
        <div class="record-item"><strong>体格检查:</strong> <p><?php echo nl2br(htmlspecialchars($medical_record['physical_examination'] ?? '')); ?></p></div>
        <div class="record-item"><strong>初步诊断:</strong> <p><?php echo nl2br(htmlspecialchars($medical_record['preliminary_diagnosis_text'] ?? '')); ?></p></div>

        <?php if (!empty($ordered_lab_tests)): ?>
            <div class="section-title">检验申请</div>
            <ul class="ordered-list">
                <?php foreach($ordered_lab_tests as $test): ?>
                    <li><?php echo htmlspecialchars($test['item_name']); ?> (<?php echo htmlspecialchars($status_map[$test['status']] ?? $test['status']); ?>)</li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (!empty($ordered_imaging_exams)): ?>
            <div class="section-title">检查申请</div>
            <ul class="ordered-list">
                <?php foreach($ordered_imaging_exams as $exam): ?>
                    <li><?php echo htmlspecialchars($exam['item_name']); ?> (<?php echo htmlspecialchars($status_map[$exam['status']] ?? $exam['status']); ?>)</li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (!empty($ordered_prescriptions)): ?>
            <div class="section-title">处方</div>
            <?php foreach($ordered_prescriptions as $prescription): ?>
                <div class="prescription-summary-print" style="margin-bottom:10px;">
                    <p><strong>处方号 #<?php echo htmlspecialchars($prescription['id']); ?></strong> (<?php echo htmlspecialchars($status_map[$prescription['status']] ?? $prescription['status']); ?>, 支付: <?php echo htmlspecialchars($payment_status_map[$prescription['payment_status']] ?? $prescription['payment_status']); ?>)</p>
                    <?php if(!empty($prescription['prescription_text'])): ?><p><em>处方备注: <?php echo nl2br(htmlspecialchars($prescription['prescription_text'])); ?></em></p><?php endif; ?>
                    <ul class="prescription-details-list">
                        <?php foreach($prescription['details'] as $detail): ?>
                            <li>
                                <?php echo htmlspecialchars($detail['drug_name_at_order']); ?> 
                                <?php echo htmlspecialchars($detail['strength_at_order']); ?> 
                                * <?php echo htmlspecialchars($detail['quantity']); ?><?php echo htmlspecialchars($detail['unit_at_order']); ?>. 
                                用法: <?php echo htmlspecialchars($detail['dosage'] ?? ''); ?> <?php echo htmlspecialchars($detail['frequency'] ?? ''); ?> <?php echo htmlspecialchars($detail['route'] ?? ''); ?>
                                <?php if(!empty($detail['notes'])): ?> (备注: <?php echo htmlspecialchars($detail['notes']); ?>)<?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="footer-print">
            <div class="doctor-signature-area">
                医生签名: <span><?php echo htmlspecialchars($medical_record['doctor_signature'] ?? ''); ?></span>
            </div>
            <p style="text-align:center; font-size:9pt; margin-top:20px;">(本病历由系统生成，打印时间: <?php echo date('Y-m-d H:i:s'); ?>)</p>
        </div>
    </div>
    <button class="no-print" onclick="window.print();" style="position: fixed; top: 10px; right: 10px; padding: 10px 15px;">再次打印</button>
    <button class="no-print" onclick="window.close();" style="position: fixed; top: 50px; right: 10px; padding: 10px 15px;">关闭窗口</button>
</body>
</html>
