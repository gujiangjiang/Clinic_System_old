<?php
// 文件路径: app/views/receptionist/billing_view.php
// 描述: 患者收费界面视图

// 由 ReceptionController 中的 reception_billing_form 函数加载
// 控制器应传递:
// $page_title
// $search_term (当前的搜索词，用于回填)
// $patient_info_for_billing (查询到的患者信息，可选)
// $pending_items (待缴费项目列表，可选)
// $appointment_id_for_billing (当前处理的预约ID，可选)

$current_search_term = $search_term ?? '';
$patient_name_display = htmlspecialchars($patient_info_for_billing['name'] ?? '未找到患者');
$patient_id_card_display = htmlspecialchars($patient_info_for_billing['id_card_number'] ?? '');
$patient_outpatient_id_display = htmlspecialchars($patient_info_for_billing['full_outpatient_id'] ?? '');

$total_amount = 0;
if (!empty($pending_items)) {
    foreach ($pending_items as $item) {
        $total_amount += (float)$item['price'] * (int)$item['quantity'];
    }
}
?>
<div class="reception-content billing-container">
    <h2><?php echo htmlspecialchars($page_title ?? '患者缴费'); ?></h2>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['info_message'])): ?>
        <div class="message info-message"><?php echo htmlspecialchars($_SESSION['info_message']); unset($_SESSION['info_message']); ?></div>
    <?php endif; ?>

    <fieldset class="form-fieldset">
        <legend>查询患者待缴费项目</legend>
        <form action="<?php echo APP_BASE_URL; ?>index.php" method="GET" class="form-inline search-form">
            <input type="hidden" name="page" value="reception_billing">
            <div class="form-group">
                <label for="billing_search_term">门诊号/身份证号:</label>
                <input type="text" id="billing_search_term" name="billing_search_term" value="<?php echo htmlspecialchars($current_search_term); ?>" placeholder="输入门诊号或身份证号" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">查询</button>
            <?php if (!empty($current_search_term)): ?>
                <a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_billing" class="btn btn-secondary btn-sm">清空查询</a>
            <?php endif; ?>
        </form>
    </fieldset>

    <?php if ($patient_info_for_billing && $appointment_id_for_billing): ?>
        <div class="patient-summary-for-billing">
            <h4>患者信息</h4>
            <p><strong>姓名:</strong> <?php echo $patient_name_display; ?>
               <?php if($patient_outpatient_id_display): ?> | <strong>门诊号:</strong> <?php echo $patient_outpatient_id_display; ?> <?php endif; ?>
               <?php if($patient_id_card_display): ?> | <strong>身份证号:</strong> <?php echo $patient_id_card_display; ?> <?php endif; ?>
            </p>
        </div>

        <?php if (!empty($pending_items)): ?>
            <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_process_bill_payment_action" method="POST" class="form-styled">
                <input type="hidden" name="appointment_id_for_billing" value="<?php echo htmlspecialchars($appointment_id_for_billing); ?>">
                <input type="hidden" name="original_search_term" value="<?php echo htmlspecialchars($current_search_term); ?>">
                
                <fieldset class="form-fieldset">
                    <legend>待缴费项目</legend>
                    <div class="table-responsive">
                        <table class="table-styled bill-items-table">
                            <thead>
                                <tr>
                                    <th>项目名称</th>
                                    <th>类型</th>
                                    <th>数量</th>
                                    <th>单价 (元)</th>
                                    <th>小计 (元)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pending_items as $item): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                                        <td>
                                            <?php
                                            $type_map = ['registration' => '挂号', 'lab_test' => '检验', 'imaging_exam' => '检查', 'drug' => '药品'];
                                            echo htmlspecialchars($type_map[$item['item_type']] ?? $item['item_type']);
                                            ?>
                                        </td>
                                        <td><?php echo (int)$item['quantity']; ?></td>
                                        <td><?php echo number_format((float)$item['price'], 2); ?></td>
                                        <td><?php echo number_format((float)$item['price'] * (int)$item['quantity'], 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="4" style="text-align: right; font-weight: bold;">总计:</td>
                                    <td style="font-weight: bold;"><?php echo number_format($total_amount, 2); ?> 元</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </fieldset>
                <div class="form-actions">
                    <button type="submit" class="btn btn-success btn-lg" <?php echo $total_amount <= 0 ? 'disabled' : ''; ?>>确认收费</button>
                </div>
            </form>
        <?php elseif(!isset($_SESSION['info_message']) && !isset($_SESSION['error_message'])): // 只有在没有其他消息时才显示“无项目” ?>
            <div class="message info-message">该患者当前没有待缴费项目。</div>
        <?php endif; ?>
    <?php elseif (!empty($current_search_term) && !isset($_SESSION['error_message'])): // 如果搜索了但没找到患者信息，且没有其他错误消息 ?>
        <div class="message info-message">未找到与 “<?php echo htmlspecialchars($current_search_term); ?>” 相关的患者或有效就诊记录。</div>
    <?php endif; ?>

</div>
<style>
    .billing-container .search-form { margin-bottom: 25px; }
    .patient-summary-for-billing {
        padding: 15px;
        background-color: var(--bg-color-table-row-even);
        border: 1px solid var(--border-color-light);
        border-radius: 6px;
        margin-bottom: 20px;
    }
    .patient-summary-for-billing h4 { margin-top: 0; margin-bottom: 10px; color: var(--text-color-primary); }
    .patient-summary-for-billing p { margin: 5px 0; font-size: 1em; }

    .bill-items-table th, .bill-items-table td {
        font-size: 0.95em;
        padding: 8px 10px;
    }
    .bill-items-table tfoot td {
        background-color: var(--bg-color-table-header);
    }
    .form-actions { text-align: center; margin-top: 25px; }
</style>
