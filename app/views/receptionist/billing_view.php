<?php
// 文件路径: app/views/receptionist/billing_view.php
// 描述: 患者收费界面视图 (版本10 - 确保待缴费列表中的挂号费正确)

$current_search_term = $search_term ?? '';
$patient_name_display = htmlspecialchars($patient_info_for_billing['name'] ?? '未查询到患者');
$patient_uid_display = htmlspecialchars($patient_info_for_billing['patient_uid'] ?? 'N/A'); // 获取患者UID
$id_card_to_show = trim($patient_info_for_billing['id_card_number'] ?? ''); // 确保从这里获取身份证
$patient_id_card_display = !empty($id_card_to_show) ? htmlspecialchars($id_card_to_show) : 'N/A';
$patient_outpatient_id_display = htmlspecialchars($patient_info_for_billing['full_outpatient_id'] ?? '');

$initial_total_amount = 0;
if (!empty($pending_items)) {
    foreach ($pending_items as $item) {
        $initial_total_amount += (float)$item['price'] * (int)$item['quantity'];
    }
}

$type_map = [
    'registration' => '挂号费', 
    'lab_test' => '检验费', 
    'imaging_exam' => '检查费', 
    'prescription' => '药品费',
    'disposal' => '处置费'
];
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
                <label for="billing_search_term">门诊号/患者ID/身份证号:</label> <input type="text" id="billing_search_term" name="billing_search_term" value="<?php echo htmlspecialchars($current_search_term); ?>" placeholder="输入门诊号、患者ID或身份证号" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">查询</button>
            <?php if (!empty($current_search_term)): ?>
                <a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_billing" class="btn btn-secondary btn-sm">清空查询</a>
            <?php endif; ?>
        </form>
    </fieldset>

    <?php if ($patient_info_for_billing && isset($appointment_id_for_billing) && $appointment_id_for_billing): ?>
        <div class="patient-summary-for-billing">
            <h4>患者信息</h4>
            <p>
               <?php if($patient_uid_display !== 'N/A'): ?> | <strong>患者ID:</strong> <?php echo $patient_uid_display; ?> <?php endif; ?>
                <strong>姓名:</strong> <?php echo $patient_name_display; ?>
               <?php if($patient_outpatient_id_display): ?> | <strong>门诊号:</strong> <?php echo $patient_outpatient_id_display; ?> <?php endif; ?>
               <?php if($patient_id_card_display !== 'N/A'): ?> | <strong>身份证号:</strong> <?php echo $patient_id_card_display; ?> <?php endif; ?>
            </p>
        </div>

        <?php if (!empty($pending_items)): ?>
            <form id="billingForm" action="<?php echo APP_BASE_URL; ?>index.php?page=reception_process_bill_payment_action" method="POST" class="form-styled">
                <input type="hidden" name="appointment_id_for_billing" value="<?php echo htmlspecialchars($appointment_id_for_billing); ?>">
                <input type="hidden" name="original_search_term" value="<?php echo htmlspecialchars($current_search_term); ?>">
                
                <fieldset class="form-fieldset">
                    <legend>待缴费项目</legend>
                    <div class="table-responsive">
                        <table class="table-styled bill-items-table">
                            <colgroup>
                                <col style="width: 5%;">  
                                <col style="width: 30%;"> 
                                <col style="width: 10%;"> 
                                <col style="width: 15%;"> 
                                <col style="width: 8%;">  
                                <col style="width: 12%;"> 
                                <col style="width: 20%;"> 
                            </colgroup>
                            <thead>
                                <tr>
                                    <th><input type="checkbox" id="selectAllBillItems" title="全选/全不选" checked></th>
                                    <th>项目名称</th>
                                    <th>类型</th>
                                    <th>开单医生/操作员</th>
                                    <th>数量</th>
                                    <th>单价 (元)</th>
                                    <th>小计 (元)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pending_items as $index => $item): ?>
                                    <?php $itemIdWithType = htmlspecialchars($item['item_type'] . '_' . $item['item_ordered_id']); ?>
                                    <tr>
                                        <td>
                                            <input type="checkbox" 
                                                   name="selected_items[]" 
                                                   value="<?php echo $itemIdWithType; ?>" 
                                                   class="bill-item-checkbox" 
                                                   data-price="<?php echo (float)$item['price'] * (int)$item['quantity']; ?>"
                                                   checked>
                                        </td>
                                        <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                                        <td>
                                            <?php echo htmlspecialchars($type_map[$item['item_type']] ?? $item['item_type']); ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($item['ordered_by_doctor_name'] ?? 'N/A'); ?></td>
                                        <td style="text-align: center;"><?php echo (int)$item['quantity']; ?></td>
                                        <td style="text-align: right;"><?php echo number_format((float)$item['price'], 2); ?></td>
                                        <td style="text-align: right;" class="item-subtotal"><?php echo number_format((float)$item['price'] * (int)$item['quantity'], 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="6" style="text-align: right; font-weight: bold;">选中项目总计:</td>
                                    <td style="font-weight: bold; text-align: right;" id="selectedTotalAmount"><?php echo number_format($initial_total_amount, 2); ?> 元</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </fieldset>
                <div class="form-actions">
                    <button type="submit" class="btn btn-success btn-lg" id="confirmPaymentBtn">确认收费 (选中项目)</button>
                </div>
            </form>
        <?php elseif(!isset($_SESSION['info_message']) && !isset($_SESSION['error_message'])): ?>
            <div class="message info-message">该患者当前没有待缴费项目。</div>
        <?php endif; ?>
    <?php elseif (!empty($current_search_term) && !isset($_SESSION['error_message']) && !isset($_SESSION['info_message'])): ?>
        <div class="message info-message">未找到与 “<?php echo htmlspecialchars($current_search_term); ?>” 相关的患者或有效就诊记录。</div>
    <?php endif; ?>

</div>
<style>
    .billing-container .search-form { margin-bottom: 25px; }
    .patient-summary-for-billing { padding: 15px; background-color: var(--bg-color-table-row-even); border: 1px solid var(--border-color-light); border-radius: 6px; margin-bottom: 20px; }
    .patient-summary-for-billing h4 { margin-top: 0; margin-bottom: 10px; color: var(--text-color-primary); }
    .patient-summary-for-billing p { margin: 5px 0; font-size: 1em; }
    
    .table-responsive { width: 100%; overflow-x: auto; }
    .bill-items-table { width: 100%; table-layout: fixed; }
    .bill-items-table th, .bill-items-table td { 
        font-size: 0.95em; 
        padding: 8px 10px; 
        vertical-align: middle; 
        word-break: break-word; 
    }
    .bill-items-table th:first-child, .bill-items-table td:first-child { text-align: center;} 
    .bill-items-table td:nth-child(5), /* 数量 */
    .bill-items-table td:nth-child(6), /* 单价 */
    .bill-items-table td:nth-child(7), /* 小计 */
    .bill-items-table tfoot td:last-child { 
        text-align: right;
    }
    .bill-items-table tfoot td { background-color: var(--bg-color-table-header); }
    .form-actions { text-align: center; margin-top: 25px; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const selectAllCheckbox = document.getElementById('selectAllBillItems');
    const itemCheckboxes = document.querySelectorAll('.bill-item-checkbox');
    const selectedTotalAmountDisplay = document.getElementById('selectedTotalAmount');
    const confirmPaymentBtn = document.getElementById('confirmPaymentBtn');
    const billingForm = document.getElementById('billingForm');

    function updateTotal() {
        let currentSelectedTotal = 0;
        let hasSelection = false;
        itemCheckboxes.forEach(checkbox => {
            if (checkbox.checked) {
                currentSelectedTotal += parseFloat(checkbox.dataset.price);
                hasSelection = true;
            }
        });
        if (selectedTotalAmountDisplay) {
            selectedTotalAmountDisplay.textContent = currentSelectedTotal.toFixed(2) + ' 元';
        }
        if (confirmPaymentBtn) {
            confirmPaymentBtn.disabled = !hasSelection;
        }
    }

    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function() {
            itemCheckboxes.forEach(checkbox => {
                checkbox.checked = selectAllCheckbox.checked;
            });
            updateTotal();
        });
    }

    itemCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            updateTotal();
            if (selectAllCheckbox) {
                let allChecked = true;
                itemCheckboxes.forEach(cb => {
                    if (!cb.checked) allChecked = false;
                });
                selectAllCheckbox.checked = allChecked;
            }
        });
    });

    if (billingForm) {
        billingForm.addEventListener('submit', function(event){
            let selectedCount = 0;
            itemCheckboxes.forEach(checkbox => {
                if (checkbox.checked) {
                    selectedCount++;
                }
            });
            if (selectedCount === 0) {
                alert('请至少选择一个项目进行缴费。');
                event.preventDefault();
            }
        });
    }
    updateTotal(); 
});
</script>
