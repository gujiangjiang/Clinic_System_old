<?php
// 文件路径: app/views/receptionist/billing_view.php
// 描述: 患者收费与退费界面视图 (版本19 - 完整且最终修复版)

// --- PHP变量初始化和数据准备 ---
// 从控制器传递过来的变量，或从会话中获取，并提供默认值以避免未定义错误
$search_term = $search_term ?? ''; // 当前搜索框中的内容
$patient_info_for_billing = $patient_info_for_billing ?? null; // 查询到的患者基本信息
$pending_items_flat_list = $pending_items ?? []; // 从控制器接收扁平的项目列表
$page_title = $page_title ?? '患者缴费与退费'; // 页面标题

// 从患者信息中提取用于显示的字段，并进行HTML转义
$current_search_term_display = htmlspecialchars($search_term);
$patient_name_display = htmlspecialchars($patient_info_for_billing['name'] ?? '未查询到患者');
$patient_uid_display = htmlspecialchars($patient_info_for_billing['patient_uid'] ?? 'N/A'); 
$id_card_to_show = trim($patient_info_for_billing['id_card_number'] ?? ''); 
$patient_id_card_display = !empty($id_card_to_show) ? htmlspecialchars($id_card_to_show) : 'N/A';
// 患者当前的门诊号（主要在通过门诊号直接搜索时有明确意义）
$current_outpatient_id_display = htmlspecialchars($patient_info_for_billing['current_appointment_for_search']['full_outpatient_id'] ?? ($patient_info_for_billing['full_outpatient_id'] ?? ''));


// 项目类型中文映射，用于在表格中显示
$type_map = [
    'registration' => '挂号费', 
    'lab_test' => '检验费', 
    'imaging_exam' => '检查费', 
    'prescription' => '药品费',
    'disposal' => '处置费'
];

// 定义哪些工作流状态允许退费 (对于已支付的项目)
$refundable_workflow_statuses = [
    'registration' => ['awaiting_consultation', 'pending_payment'], 
    'lab_test' => ['awaiting_sample'],
    'imaging_exam' => ['awaiting_exam'],
    'prescription' => ['pending_pharmacy'],
    'disposal' => ['awaiting_execution']
];

// 将扁平的项目列表按 appointment_id_assoc 分组
$items_grouped_by_appointment = [];
if (!empty($pending_items_flat_list)) {
    foreach ($pending_items_flat_list as $item) {
        $appointment_id_key = $item['appointment_id_assoc'] ?? 'unknown_appointment_' . uniqid(); // 为没有关联预约ID的项目生成唯一键
        if (!isset($items_grouped_by_appointment[$appointment_id_key])) {
            $items_grouped_by_appointment[$appointment_id_key] = [
                'full_outpatient_id' => $item['full_outpatient_id_assoc'] ?? 'N/A',
                'appointment_date' => $item['appointment_date_assoc'] ?? 'N/A',
                'appointment_id_for_group' => $item['appointment_id_assoc'] ?? null, // 存储组的预约ID
                'items' => []
            ];
        }
        $items_grouped_by_appointment[$appointment_id_key]['items'][] = $item;
    }
    // 按就诊日期降序，门诊号降序排列这些分组
    uasort($items_grouped_by_appointment, function($a, $b) {
        $date_a = $a['appointment_date'];
        $date_b = $b['appointment_date'];
        if ($date_a === $date_b) {
            return strcmp($b['full_outpatient_id'], $a['full_outpatient_id']); // 门诊号降序
        }
        return strcmp($date_b, $date_a); // 日期降序
    });
}

?>
<div class="reception-content billing-container">
    <h2><?php echo htmlspecialchars($page_title); ?></h2>

    <?php // 显示来自会话的一次性消息 (成功、错误、提示) ?>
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
        <legend>查询患者待处理项目</legend>
        <form action="<?php echo APP_BASE_URL; ?>index.php" method="GET" class="form-inline search-form">
            <input type="hidden" name="page" value="reception_billing">
            <div class="form-group">
                <label for="billing_search_term">门诊号/患者ID/身份证号:</label>
                <input type="text" id="billing_search_term" name="billing_search_term" value="<?php echo $current_search_term_display; ?>" placeholder="输入门诊号、患者ID或身份证号" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">查询</button>
            <?php if (!empty($current_search_term)): ?>
                <a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_billing" class="btn btn-secondary btn-sm">清空查询</a>
            <?php endif; ?>
        </form>
    </fieldset>

    <?php if ($patient_info_for_billing): ?>
        <div class="patient-summary-for-billing">
            <h4>患者信息</h4>
            <p>
                <strong>患者ID:</strong> <?php echo $patient_uid_display; ?> |
                <strong>姓名:</strong> <?php echo $patient_name_display; ?>
               <?php if($id_card_to_show): ?> | <strong>身份证号:</strong> <?php echo $patient_id_card_display; ?> <?php endif; ?>
               <?php if($current_outpatient_id_display && isset($patient_info_for_billing['current_appointment_for_search'])): ?>
                    | <strong>当前查询门诊号:</strong> <?php echo $current_outpatient_id_display; ?>
               <?php endif; ?>
            </p>
        </div>

        <?php if (!empty($items_grouped_by_appointment)): ?>
            <form id="billingForm" action="<?php echo APP_BASE_URL; ?>index.php?page=reception_process_bill_payment_action" method="POST" class="form-styled">
                <input type="hidden" name="original_search_term" value="<?php echo $current_search_term_display; ?>">
                
                <?php 
                $overall_has_payable_items = false; // 标记整个患者是否有可支付项目
                $first_payable_appointment_id_for_main_form = null; // 用于主支付表单的隐藏字段

                foreach ($items_grouped_by_appointment as $appointment_id_key => $appointment_group): 
                    $group_has_payable_items_for_header_checkbox = false;
                    foreach ($appointment_group['items'] as $item_check_payable) {
                        if (isset($item_check_payable['payment_status']) && $item_check_payable['payment_status'] === 'pending') {
                            $group_has_payable_items_for_header_checkbox = true;
                            $overall_has_payable_items = true; // 更新全局标记
                            if ($first_payable_appointment_id_for_main_form === null && isset($item_check_payable['appointment_id_assoc'])) {
                                $first_payable_appointment_id_for_main_form = $item_check_payable['appointment_id_assoc'];
                            }
                            break; 
                        }
                    }
                ?>
                    <fieldset class="form-fieldset appointment-item-group" data-group-appointment-id="<?php echo htmlspecialchars($appointment_group['appointment_id_for_group'] ?? $appointment_id_key); ?>">
                        <legend>
                            就诊记录：<?php echo htmlspecialchars($appointment_group['full_outpatient_id']); ?> 
                            (日期: <?php echo htmlspecialchars($appointment_group['appointment_date']); ?>)
                            <?php if ($group_has_payable_items_for_header_checkbox): ?>
                                <label style="font-weight:normal; font-size:0.9em; margin-left:15px;">
                                    <input type="checkbox" class="select-all-in-group" title="全选/全不选此就诊的待支付项目"> 全选此单待支付项
                                </label>
                            <?php endif; ?>
                        </legend>
                        <div class="table-responsive">
                            <table class="table-styled bill-items-table">
                                <colgroup>
                                    <col style="width: 5%;"> <col style="width: 20%;"> <col style="width: 10%;">
                                    <col style="width: 15%;"> <col style="width: 13%;"> <col style="width: 8%;"> 
                                    <col style="width: 10%;"> <col style="width: 8%;"> <col style="width: 14%;"> 
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th>选择</th><th>项目名称</th><th>类型</th>
                                        <th>所属就诊</th><th>开单医生/操作员</th><th>数量</th>
                                        <th>单价 (元)</th><th>小计 (元)</th><th>操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($appointment_group['items'] as $item): 
                                        $item_price = (float)($item['price'] ?? 0);
                                        $item_quantity = (int)($item['quantity'] ?? 1);
                                        $subtotal = $item_price * $item_quantity;
                                        $itemIdValue = htmlspecialchars($item['item_type'] . '_' . ($item['appointment_id_assoc'] ?? '0') . '_' . $item['item_ordered_id']); 
                                        
                                        $is_payable = (isset($item['payment_status']) && $item['payment_status'] === 'pending');
                                        
                                        $can_refund = false;
                                        if (isset($item['payment_status']) && $item['payment_status'] === 'paid' && 
                                            isset($item['workflow_status']) && isset($refundable_workflow_statuses[$item['item_type']])) {
                                            if (in_array($item['workflow_status'], $refundable_workflow_statuses[$item['item_type']])) {
                                                $can_refund = true;
                                            }
                                        }
                                    ?>
                                    <tr>
                                        <td style="text-align:center;">
                                            <?php if ($is_payable): ?>
                                            <input type="checkbox" name="selected_items[]" value="<?php echo $itemIdValue; ?>" 
                                                   class="bill-item-checkbox" data-price="<?php echo $subtotal; ?>"
                                                   data-appointment-id="<?php echo htmlspecialchars($item['appointment_id_assoc'] ?? ''); ?>" checked>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                                        <td><?php echo htmlspecialchars($type_map[$item['item_type']] ?? $item['item_type']); ?></td>
                                        <td>
                                            <?php echo htmlspecialchars($item['full_outpatient_id_assoc'] ?? 'N/A'); ?>
                                            <?php if(isset($item['appointment_date_assoc'])): ?>
                                                <br><small>(<?php echo htmlspecialchars($item['appointment_date_assoc']); ?>)</small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($item['ordered_by_doctor_name'] ?? 'N/A'); ?></td>
                                        <td style="text-align: center;"><?php echo $item_quantity; ?></td>
                                        <td style="text-align: right;"><?php echo number_format($item_price, 2); ?></td>
                                        <td style="text-align: right;" class="item-subtotal"><?php echo number_format($subtotal, 2); ?></td>
                                        <td>
                                            <?php if ($is_payable): ?>
                                                <span class="text-warning">待支付</span>
                                            <?php elseif ($can_refund): ?>
                                                <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_process_item_refund_action" method="POST" style="display:inline;" class="refund-item-form">
                                                    <input type="hidden" name="item_type_to_refund" value="<?php echo htmlspecialchars($item['item_type']); ?>">
                                                    <input type="hidden" name="item_id_to_refund" value="<?php echo htmlspecialchars($item['item_ordered_id']); ?>">
                                                    <input type="hidden" name="appointment_id_context" value="<?php echo htmlspecialchars($item['appointment_id_assoc'] ?? ''); ?>">
                                                    <input type="hidden" name="original_search_term_for_refund" value="<?php echo $current_search_term_display; ?>">
                                                    <button type="submit" class="btn btn-xs btn-danger refund-button">申请退费</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-success">已支付</span>
                                                <small>(<?php echo htmlspecialchars($item['workflow_status'] ?? ''); ?>)</small>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; // 结束 items 循环 ?>
                                </tbody>
                            </table>
                        </div>
                    </fieldset>
                <?php endforeach; // 结束 appointment_group 循环 ?>

                <?php if ($overall_has_payable_items): ?>
                    <?php // 主支付表单仍然需要一个 appointment_id_for_billing，如果JS判断可以支付，会填充这个值
                          // 如果只选择了一个预约下的项目，JS会动态添加这个隐藏字段并填充值
                    ?>
                    <div class="form-fieldset" style="margin-top: 20px; padding-top: 10px; border-top: 1px solid var(--border-color-light);">
                        <div style="text-align: right; font-weight: bold; margin-bottom:15px;">
                            选中待支付项目总计: <span id="selectedTotalAmount" style="color: var(--text-color-button-danger); font-size: 1.2em;">0.00</span> 元
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-success btn-lg" id="confirmPaymentBtn">确认收费 (选中项目)</button>
                            <p id="multiApptPaymentWarning" class="message error-message" style="display:none; margin-top:10px;">您已选中来自不同就诊记录的待支付项目，请一次处理一个就诊的账单。</p>
                        </div>
                    </div>
                <?php endif; ?>
            </form>
        <?php elseif(!isset($_SESSION['info_message']) && !isset($_SESSION['error_message'])): ?>
            <div class="message info-message">该患者当前没有待处理的项目。</div>
        <?php endif; ?>
    <?php elseif (!empty($current_search_term) && !isset($_SESSION['error_message']) && !isset($_SESSION['info_message'])): ?>
        <div class="message info-message">未找到与 “<?php echo $current_search_term_display; ?>” 相关的患者信息。</div>
    <?php endif; ?>
</div>
<style> 
    .billing-container .search-form { margin-bottom: 25px; }
    .patient-summary-for-billing { padding: 15px; background-color: var(--bg-color-table-row-even); border: 1px solid var(--border-color-light); border-radius: 6px; margin-bottom: 20px; }
    .patient-summary-for-billing h4 { margin-top: 0; margin-bottom: 10px; color: var(--text-color-primary); }
    .patient-summary-for-billing p { margin: 5px 0; font-size: 1em; }
    .appointment-item-group { margin-bottom: 25px; } /* 每个就诊分组的间距 */
    .appointment-item-group legend { font-size: 1.05em; color: var(--text-color-primary); }
    .table-responsive { width: 100%; overflow-x: auto; }
    .bill-items-table { width: 100%; table-layout: fixed; } 
    .bill-items-table th, .bill-items-table td { 
        font-size: 0.9em; 
        padding: 8px 10px; 
        vertical-align: middle; 
        word-break: break-word; 
    }
    .bill-items-table th:first-child, .bill-items-table td:first-child { text-align: center;} 
    .bill-items-table td:nth-child(6), 
    .bill-items-table td:nth-child(7), 
    .bill-items-table td:nth-child(8) { 
        text-align: right; 
    }
    /* .bill-items-table tfoot td { background-color: var(--bg-color-table-header); } */ /* 总计行的背景色可以不要 */
    .form-actions { text-align: center; margin-top: 25px; }
    .text-warning { color: #ffc107; font-weight: bold; } 
    .text-success { color: #28a745; font-weight: bold; } 
</style>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const allSelectAllInGroupCheckboxes = document.querySelectorAll('.select-all-in-group');
    const allItemCheckboxes = document.querySelectorAll('.bill-item-checkbox'); 
    const selectedTotalAmountDisplay = document.getElementById('selectedTotalAmount');
    const confirmPaymentBtn = document.getElementById('confirmPaymentBtn');
    const billingForm = document.getElementById('billingForm'); 
    const multiApptPaymentWarning = document.getElementById('multiApptPaymentWarning');

    function updateTotalAndPaymentButtonState() {
        let currentSelectedTotal = 0;
        let hasSelection = false;
        let selectedAppointmentIds = new Set();

        allItemCheckboxes.forEach(checkbox => {
            if (checkbox.checked && checkbox.offsetParent !== null) { 
                currentSelectedTotal += parseFloat(checkbox.dataset.price);
                hasSelection = true;
                const apptId = checkbox.dataset.appointmentId;
                if (apptId && apptId !== '0' && apptId !== '') { 
                    selectedAppointmentIds.add(apptId);
                }
            }
        });

        if (selectedTotalAmountDisplay) {
            selectedTotalAmountDisplay.textContent = currentSelectedTotal.toFixed(2);
        }

        // 动态添加或移除 appointment_id_for_billing 隐藏字段
        let hiddenApptIdInput = billingForm.querySelector('input[name="appointment_id_for_billing"]');
        if (selectedAppointmentIds.size === 1 && hasSelection) {
            if (!hiddenApptIdInput) {
                hiddenApptIdInput = document.createElement('input');
                hiddenApptIdInput.type = 'hidden';
                hiddenApptIdInput.name = 'appointment_id_for_billing';
                billingForm.appendChild(hiddenApptIdInput);
            }
            hiddenApptIdInput.value = selectedAppointmentIds.values().next().value;
        } else if (hiddenApptIdInput) { // 如果选中多个预约或没有选中，则移除此字段
            hiddenApptIdInput.remove();
        }


        if (confirmPaymentBtn) {
            const warningElement = multiApptPaymentWarning || document.getElementById('multiApptPaymentWarning'); 
            
            if (!hasSelection) {
                confirmPaymentBtn.disabled = true;
                confirmPaymentBtn.title = '请至少选择一个待支付项目。';
                if(warningElement) warningElement.style.display = 'none';
            } else if (selectedAppointmentIds.size > 1) {
                confirmPaymentBtn.disabled = true;
                confirmPaymentBtn.title = '您选中的项目来自不同的就诊记录，请一次处理一个就诊的账单。';
                if(warningElement) warningElement.style.display = 'block';
            } else { // 选中了项目，且所有选中项目属于同一个预约 (或没有明确预约ID的项目)
                confirmPaymentBtn.disabled = false;
                confirmPaymentBtn.title = '';
                if(warningElement) warningElement.style.display = 'none';
            }
        }
    }

    allSelectAllInGroupCheckboxes.forEach(headerCheckbox => {
        headerCheckbox.addEventListener('change', function() {
            const parentFieldset = this.closest('fieldset.appointment-item-group');
            if (parentFieldset) {
                const checkboxesInThisGroup = parentFieldset.querySelectorAll('.bill-item-checkbox');
                checkboxesInThisGroup.forEach(cb => {
                    cb.checked = this.checked;
                });
            }
            updateTotalAndPaymentButtonState();
        });
    });

    allItemCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            updateTotalAndPaymentButtonState();
            const parentFieldset = this.closest('fieldset.appointment-item-group');
            if (parentFieldset) {
                const headerCheckbox = parentFieldset.querySelector('.select-all-in-group');
                if (headerCheckbox) {
                    const checkboxesInThisGroup = parentFieldset.querySelectorAll('.bill-item-checkbox');
                    let allCheckedInGroup = true;
                    if (checkboxesInThisGroup.length > 0) {
                        checkboxesInThisGroup.forEach(cb => { if (!cb.checked) allCheckedInGroup = false; });
                    } else {
                        allCheckedInGroup = false; 
                    }
                    headerCheckbox.checked = allCheckedInGroup;
                }
            }
        });
    });

    if (billingForm && confirmPaymentBtn) { 
        billingForm.addEventListener('submit', function(event){
            const submitter = event.submitter || document.activeElement;
            if (submitter && submitter.id === 'confirmPaymentBtn') {
                if (confirmPaymentBtn.disabled) { 
                    const warningMsg = (multiApptPaymentWarning && multiApptPaymentWarning.style.display !== 'none') ? 
                                       multiApptPaymentWarning.textContent : 
                                       (confirmPaymentBtn.title || '请检查您的选择后再提交支付。');
                    alert(warningMsg);
                    event.preventDefault();
                    return;
                }
                let selectedCount = 0;
                allItemCheckboxes.forEach(checkbox => {
                    if (checkbox.checked && checkbox.offsetParent !== null) selectedCount++;
                });
                if (selectedCount === 0 && allItemCheckboxes.length > 0) { 
                    alert('请至少选择一个项目进行缴费。');
                    event.preventDefault(); 
                }
            }
        });
    }
    
    // 退费按钮的确认对话框
    const refundForms = document.querySelectorAll('.refund-item-form');
    refundForms.forEach(form => {
        form.addEventListener('submit', function(event) { // 改为监听 submit 事件
            // const button = this.querySelector('.refund-button'); // 不再需要，因为 submit 事件是针对 form 的
            const tr = this.closest('tr');
            if (!tr) return; // 防御性编程

            const itemNameElement = tr.querySelector('td:nth-child(2)');
            const outpatientIdElement = tr.querySelector('td:nth-child(4)');
            
            const itemName = itemNameElement ? itemNameElement.textContent.trim() : '该项目';
            let outpatientIdText = '';
            if (outpatientIdElement) {
                // 尝试从 "门诊号 (日期)" 中提取门诊号
                const textContent = outpatientIdElement.textContent.trim();
                const match = textContent.match(/^([^\s(]+)/); // 获取第一个空格或左括号之前的部分
                if (match && match[1] !== 'N/A') outpatientIdText = `(属于门诊号 ${match[1]})`;
            }

            const confirmMessage = `确定要为【${itemName}】${outpatientIdText}申请退费吗？此操作可能不可逆。`;
            if (!confirm(confirmMessage)) {
                event.preventDefault(); 
            }
        });
    });
    
    updateTotalAndPaymentButtonState(); // 初始加载时更新总金额和支付按钮状态
});
</script>
