<?php
// 文件路径: app/views/pharmacist/dispense_form_view.php
// 描述: 药房发药确认界面视图

// 由 PharmacistController 中的 pharmacist_dispense_prescription_form 函数加载
// 控制器应传递:
// $page_title
// $prescription_details_full (包含处方主信息、明细、患者信息、开方医生信息)

// --- [修复] 分别定义用于显示的处方号和用于提交的ID ---
$display_prescription_no = htmlspecialchars($prescription_details_full['prescription_no'] ?? '#' . $prescription_details_full['id']);
$internal_prescription_id = htmlspecialchars($prescription_details_full['id'] ?? ''); // 这个是数据库的数字ID

// 引入统一的状态助手
require_once __DIR__ . '/../../helpers/status_helper.php';
$gender_map_display = StatusHelper::get_gender_map();
$payment_status_map = StatusHelper::get_payment_status_map();

$patient_name = htmlspecialchars($prescription_details_full['patient_name'] ?? '未知患者');
$prescription_id = htmlspecialchars($prescription_details_full['prescription_no'] ?? '#' . $prescription_details_full['id']);
$outpatient_id = htmlspecialchars($prescription_details_full['full_outpatient_id'] ?? 'N/A');
$doctor_name = htmlspecialchars($prescription_details_full['doctor_name'] ?? '未知医生');
$prescription_date = htmlspecialchars(format_datetime_for_display($prescription_details_full['created_at'] ?? 'now'));
$total_price = number_format((float)($prescription_details_full['total_price'] ?? 0), 2);

$patient_gender_display = $gender_map_display[$prescription_details_full['patient_gender']] ?? $prescription_details_full['patient_gender'];

$can_dispense = ($prescription_details_full['status'] === 'pending_pharmacy' && $prescription_details_full['payment_status'] === 'paid');

?>
<div class="pharmacist-content dispense-form-container">
    <h2><?php echo htmlspecialchars($page_title ?? '处方发药确认'); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=pharmacist_dashboard" class="btn btn-sm btn-secondary">&laquo; 返回工作台</a></p>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['info_message'])): ?>
        <div class="message info-message"><?php echo htmlspecialchars($_SESSION['info_message']); unset($_SESSION['info_message']); ?></div>
    <?php endif; ?>

    <?php if ($prescription_details_full): ?>
        <div class="prescription-summary-dispense">
            <h4>处方信息 (处方号: <?php echo $prescription_id; ?>)</h4>
            <div class="info-grid">
                <div><strong>患者姓名:</strong> <?php echo $patient_name; ?></div>
                <div><strong>性别:</strong> <?php echo $patient_gender_display; ?></div>
                <div><strong>年龄:</strong> <?php echo htmlspecialchars($prescription_details_full['patient_age'] ?? ''); ?> 岁</div>
                <div><strong>门诊号:</strong> <?php echo $outpatient_id; ?></div>
                <div><strong>开方医生:</strong> <?php echo $doctor_name; ?></div>
                <div><strong>开方时间:</strong> <?php echo $prescription_date; ?></div>
                <div><strong>处方总价:</strong> <?php echo $total_price; ?> 元</div>
                <div><strong>支付状态:</strong> <span class="payment-status-<?php echo htmlspecialchars($prescription_details_full['payment_status']); ?>"><?php echo htmlspecialchars($payment_status_map[$prescription_details_full['payment_status']] ?? $prescription_details_full['payment_status']); ?></span></div>
            </div>
             <?php if(!empty($prescription_details_full['prescription_text'])): ?>
                <p style="margin-top:10px;"><strong>处方备注:</strong> <?php echo nl2br(htmlspecialchars($prescription_details_full['prescription_text'])); ?></p>
            <?php endif; ?>
        </div>

        <fieldset class="form-fieldset">
            <legend>处方药品明细</legend>
            <?php if (!empty($prescription_details_full['details'])): ?>
                <div class="table-responsive">
                    <table class="table-styled drug-details-table">
                        <thead>
                            <tr>
                                <th>药品名称</th>
                                <th>规格</th>
                                <th>数量</th>
                                <th>单位</th>
                                <th>单次剂量</th>
                                <th>频次</th>
                                <th>途径</th>
                                <th>备注</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($prescription_details_full['details'] as $detail): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($detail['drug_name_at_order']); ?></td>
                                    <td><?php echo htmlspecialchars($detail['strength_at_order']); ?></td>
                                    <td><?php echo htmlspecialchars($detail['quantity']); ?></td>
                                    <td><?php echo htmlspecialchars($detail['unit_at_order']); ?></td>
                                    <td><?php echo htmlspecialchars($detail['dosage'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($detail['frequency'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($detail['route'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($detail['notes'] ?? ''); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p>此처方没有药品明细。</p>
            <?php endif; ?>
        </fieldset>

        <?php if ($can_dispense): ?>
            <form action="<?php echo APP_BASE_URL; ?>index.php?page=pharmacist_confirm_dispense_action" method="POST" class="form-styled" onsubmit="return confirm('确认已核对处方并完成发药吗？');">
                <input type="hidden" name="prescription_id_to_dispense" value="<?php echo $internal_prescription_id; ?>">
                <div class="form-actions">
                    <button type="submit" class="btn btn-success btn-lg">确认发药</button>
                </div>
            </form>
        <?php elseif ($prescription_details_full['status'] === 'dispensed'): ?>
            <div class="message info-message">此处方已于 <?php echo htmlspecialchars(format_datetime_for_display($prescription_details_full['dispensed_at'] ?? '')); ?> 由药剂师 <?php echo htmlspecialchars($prescription_details_full['dispensed_by_pharmacist_name'] ?? '未知'); ?> 发放。</div>
        <?php endif; ?>

    <?php else: ?>
        <div class="message error-message">无法加载处方详情。</div>
    <?php endif; ?>
</div>
<style>
    .dispense-form-container .prescription-summary-dispense {
        background-color: var(--bg-color-table-row-even);
        padding: 15px;
        border-radius: 5px;
        margin-bottom: 20px;
        border: 1px solid var(--border-color-light);
    }
    .dispense-form-container .prescription-summary-dispense h4 { margin-top: 0; margin-bottom: 10px; }
    .dispense-form-container .prescription-summary-dispense .info-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 5px 15px;
    }
    .dispense-form-container .drug-details-table th,
    .dispense-form-container .drug-details-table td {
        font-size: 0.9em;
        padding: 6px 8px;
    }
    .form-actions { text-align: center; margin-top: 25px; }
</style>
