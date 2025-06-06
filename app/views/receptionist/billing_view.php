<?php
// 文件路径: app/views/receptionist/billing_view.php
// 描述: 患者收费与退费界面视图 (版本37 - 最终版，修复所有已知问题)

// --- PHP变量初始化和数据准备 ---
$search_term = $search_term ?? ''; // 当前搜索框中的内容
$patient_info_for_billing = $patient_info_for_billing ?? null; // 查询到的患者基本信息
$pending_items_flat_list = $pending_items ?? []; // 从控制器接收扁平的项目列表
$page_title = $page_title ?? '患者缴费与退费'; // 页面标题

$current_search_term_display = htmlspecialchars($search_term);
$patient_name_display = htmlspecialchars($patient_info_for_billing['name'] ?? '未查询到患者');
$patient_uid_display = htmlspecialchars($patient_info_for_billing['patient_uid'] ?? 'N/A');
$id_card_to_show = trim($patient_info_for_billing['id_card_number'] ?? '');
$patient_id_card_display = !empty($id_card_to_show) ? htmlspecialchars($id_card_to_show) : 'N/A';
$current_outpatient_id_display = htmlspecialchars($patient_info_for_billing['current_appointment_for_search']['full_outpatient_id'] ?? ($patient_info_for_billing['full_outpatient_id'] ?? ''));

// 项目类型中文映射
$type_map = [
    'registration' => '挂号费',
    'lab_test' => '检验费',
    'imaging_exam' => '检查费',
    'prescription' => '药品费',
    'disposal' => '处置费'
];

// 工作流状态码中文映射字典
$workflow_status_map = [
    'pending_payment' => '待支付',
    'awaiting_consultation' => '待接诊',
    'in_consultation' => '问诊中',
    'consultation_completed' => '问诊完成',
    'treatment_completed' => '治疗完成',
    'cancelled' => '已取消',
    'refund_requested' => '退费申请中',
    'refunded' => '已退费',
    'awaiting_sample' => '待采样',
    'sampled' => '已采样',
    'processing' => '处理中',
    'completed' => '已完成',
    'awaiting_exam' => '待检查',
    'pending_pharmacy' => '待发药',
    'dispensed' => '已发药',
    'awaiting_execution' => '待执行'
];

// 定义哪些工作流状态允许退费 (对于已支付的项目)
$refundable_workflow_statuses = [
    'registration' => ['awaiting_consultation'], // 挂号只有待接诊时可退
    'lab_test' => ['awaiting_sample'],
    'imaging_exam' => ['awaiting_exam'],
    'prescription' => ['pending_pharmacy'],
    'disposal' => ['awaiting_execution']
];

$items_grouped_by_appointment = [];
if (!empty($pending_items_flat_list)) {
    foreach ($pending_items_flat_list as $item) {
        $appointment_id_key = $item['appointment_id_assoc'] ?? 'unknown_appointment_' . uniqid();
        if (!isset($items_grouped_by_appointment[$appointment_id_key])) {
            $items_grouped_by_appointment[$appointment_id_key] = [
                'full_outpatient_id' => $item['full_outpatient_id_assoc'] ?? 'N/A',
                'appointment_date' => $item['appointment_date_assoc'] ?? 'N/A',
                'appointment_id_for_group' => $item['appointment_id_assoc'] ?? null,
                'items' => []
            ];
        }
        $items_grouped_by_appointment[$appointment_id_key]['items'][] = $item;
    }
    uasort($items_grouped_by_appointment, function($a, $b) {
        $date_a = $a['appointment_date'];
        $date_b = $b['appointment_date'];
        if ($date_a === $date_b) {
            return strcmp($b['full_outpatient_id'], $a['full_outpatient_id']);
        }
        return strcmp($date_b, $date_a);
    });
}

$overall_has_payable_items = false;
if ($patient_info_for_billing && !empty($items_grouped_by_appointment)) {
    foreach ($items_grouped_by_appointment as $group) {
        foreach ($group['items'] as $item_check) {
            if (isset($item_check['payment_status']) && $item_check['payment_status'] === 'pending') {
                $overall_has_payable_items = true;
                break 2;
            }
        }
    }
}

// 用于存储所有需要独立生成的退费表单的HTML
$independent_refund_forms_html = '';

?>
<div class="reception-content billing-container">
    <h2><?php echo htmlspecialchars($page_title); ?></h2>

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
                foreach ($items_grouped_by_appointment as $appointment_id_key => $appointment_group):
                    $group_has_payable_items_for_header_checkbox = false;
                    foreach ($appointment_group['items'] as $item_check_payable) {
                        if (isset($item_check_payable['payment_status']) && $item_check_payable['payment_status'] === 'pending') {
                            $group_has_payable_items_for_header_checkbox = true;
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
                                    <?php foreach ($appointment_group['items'] as $item_index => $item): ?>
                                    <?php
                                        // 关键修复：在每次循环开始时，明确初始化所有状态变量
                                        $is_payable = false;
                                        $is_refunded = false;
                                        $can_refund = false;
                                        
                                        // 判断是否“待支付”
                                        if (isset($item['payment_status']) && $item['payment_status'] === 'pending') {
                                            $is_payable = true;
                                        }
                                        
                                        // 判断是否“已退费”
                                        // 处方有独立的 payment_status='refunded'，其他项目则检查 workflow_status='refunded'
                                        if ((isset($item['payment_status']) && $item['payment_status'] === 'refunded') ||
                                            (isset($item['workflow_status']) && $item['workflow_status'] === 'refunded')) {
                                            $is_refunded = true;
                                        }

                                        // 判断是否“可退费”
                                        // 条件：必须是已支付、未退费、且处于特定的可退费工作流状态
                                        if (!$is_refunded && isset($item['payment_status']) && $item['payment_status'] === 'paid' && isset($item['workflow_status']) && isset($refundable_workflow_statuses[$item['item_type']])) {
                                            if (in_array($item['workflow_status'], $refundable_workflow_statuses[$item['item_type']])) {
                                                $can_refund = true;
                                            }
                                        }

                                        $item_price = (float)($item['price'] ?? 0);
                                        $item_quantity = (int)($item['quantity'] ?? 1);
                                        $subtotal = $item_price * $item_quantity;
                                        $payableItemIdValue = htmlspecialchars($item['item_type'] . '_' . ($item['appointment_id_assoc'] ?? '0') . '_' . $item['item_ordered_id']);
                                        $refund_form_id = 'refund-form-' . htmlspecialchars($item['item_type']) . '-' . htmlspecialchars($item['item_ordered_id']);
                                    ?>
                                    <tr>
                                        <td style="text-align:center;">
                                            <?php if ($is_payable): ?>
                                            <input type="checkbox" name="selected_items[]" value="<?php echo $payableItemIdValue; ?>"
                                                   class="bill-item-checkbox" data-price="<?php echo $subtotal; ?>"
                                                   data-appointment-id="<?php echo htmlspecialchars($item['appointment_id_assoc'] ?? ''); ?>" >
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
                                            <?php
                                            // 使用已初始化的变量进行最终的显示判断
                                            if ($is_payable) {
                                                echo '<span class="text-warning">待支付</span>';
                                            } elseif ($is_refunded) {
                                                echo '<span class="text-secondary" style="color: var(--text-color-secondary);">已退费</span>';
                                            } elseif ($can_refund) {
                                                echo '<button type="button" class="btn btn-xs btn-danger refund-button" data-form-id="' . $refund_form_id . '">申请退费</button>';
                                                
                                                ob_start();
                                                ?>
                                                <form id="<?php echo $refund_form_id; ?>" action="<?php echo APP_BASE_URL; ?>index.php?page=reception_process_item_refund_action" method="POST" style="display:none;" class="refund-item-form-external">
                                                    <input type="hidden" name="item_type_to_refund" value="<?php echo htmlspecialchars($item['item_type']); ?>">
                                                    <input type="hidden" name="item_id_to_refund" value="<?php echo htmlspecialchars($item['item_ordered_id']); ?>">
                                                    <input type="hidden" name="appointment_id_context" value="<?php echo htmlspecialchars($item['appointment_id_assoc'] ?? ''); ?>">
                                                    <input type="hidden" name="original_search_term_for_refund" value="<?php echo htmlspecialchars($current_search_term_display); ?>">
                                                </form>
                                                <?php
                                                $independent_refund_forms_html .= ob_get_clean();
                                            } else { // 剩下的情况是已支付且不可退费（已执行）或已取消
                                                if (isset($item['workflow_status']) && $item['workflow_status'] === 'cancelled') {
                                                    echo '<span class="text-secondary" style="color: var(--text-color-secondary);">已取消</span>';
                                                } else {
                                                    echo '<span class="text-success">已支付</span>';
                                                    if (!empty($item['workflow_status'])) {
                                                        $status_text = $workflow_status_map[$item['workflow_status']] ?? $item['workflow_status'];
                                                        echo '<small>(' . htmlspecialchars($status_text) . ')</small>';
                                                    }
                                                }
                                            }
                                            ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </fieldset>
                <?php endforeach; ?>
            </form>

            <!-- 独立的退费表单容器 -->
            <div id="independent-refund-forms-container" style="display: none;">
                <?php echo $independent_refund_forms_html; ?>
            </div>

        <?php elseif(!isset($_SESSION['info_message']) && !isset($_SESSION['error_message'])): ?>
            <div class="message info-message">该患者当前没有待处理的项目。</div>
        <?php endif; ?>
    <?php elseif (!empty($current_search_term) && !isset($_SESSION['error_message']) && !isset($_SESSION['info_message'])): ?>
        <div class="message info-message">未找到与 “<?php echo $current_search_term_display; ?>” 相关的患者信息。</div>
    <?php endif; ?>
</div>

<!-- 固定在底部的收费栏 -->
<?php if ($overall_has_payable_items): ?>
<div id="billing-footer">
    <div class="billing-footer-content">
        <div class="total-amount-display">
            选中待支付项目总计: <span id="selectedTotalAmount" style="color: #dc3545; font-size: 1.2em;">0.00</span> 元
        </div>
        <div class="form-actions">
            <button type="button" class="btn btn-success btn-lg" id="confirmPaymentBtnTrigger">确认收费 (选中项目)</button>
            <p id="multiApptPaymentWarning" class="message error-message" style="display:none; margin:0; padding: 0;"></p>
        </div>
    </div>
</div>
<?php endif; ?>
<script>
// JavaScript部分与版本29完全相同，无需修改
document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM fully loaded and parsed. Version 30 Script.');

    const allSelectAllInGroupCheckboxes = document.querySelectorAll('.select-all-in-group');
    const billingForm = document.getElementById('billingForm');
    const confirmPaymentBtnTrigger = document.getElementById('confirmPaymentBtnTrigger');
    const selectedTotalAmountDisplay = document.getElementById('selectedTotalAmount');
    const multiApptPaymentWarning = document.getElementById('multiApptPaymentWarning');

    function updateTotalAndPaymentButtonState() {
        if (!billingForm) {
            return;
        }
        let currentSelectedTotal = 0;
        let hasSelection = false;
        let selectedAppointmentIds = new Set();
        const itemCheckboxesInBillingForm = billingForm.querySelectorAll('.bill-item-checkbox');

        itemCheckboxesInBillingForm.forEach(checkbox => {
            if (checkbox.checked && checkbox.offsetParent !== null) {
                currentSelectedTotal += parseFloat(checkbox.dataset.price || 0);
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

        let hiddenApptIdInput = billingForm.querySelector('input[name="appointment_id_for_billing"]');
        if (selectedAppointmentIds.size === 1 && hasSelection) {
            if (!hiddenApptIdInput) {
                hiddenApptIdInput = document.createElement('input');
                hiddenApptIdInput.type = 'hidden';
                hiddenApptIdInput.name = 'appointment_id_for_billing';
                billingForm.appendChild(hiddenApptIdInput);
            }
            hiddenApptIdInput.value = selectedAppointmentIds.values().next().value;
        } else if (hiddenApptIdInput) {
            hiddenApptIdInput.remove();
        }

        if (confirmPaymentBtnTrigger) {
            const warningElement = multiApptPaymentWarning;
            if (!hasSelection) {
                confirmPaymentBtnTrigger.disabled = true;
                confirmPaymentBtnTrigger.title = '请至少选择一个待支付项目。';
                if(warningElement) warningElement.style.display = 'none';
            } else if (selectedAppointmentIds.size > 1) {
                confirmPaymentBtnTrigger.disabled = true;
                confirmPaymentBtnTrigger.title = '您已选中来自不同就诊记录的待支付项目，请一次处理一个就诊的账单。';
                if(warningElement) warningElement.style.display = 'none';
            } else {
                confirmPaymentBtnTrigger.disabled = false;
                confirmPaymentBtnTrigger.title = '';
                if(warningElement) warningElement.style.display = 'none';
            }
        }
    }

    allSelectAllInGroupCheckboxes.forEach(headerCheckbox => {
        headerCheckbox.checked = false; 
        headerCheckbox.addEventListener('change', function() {
            const parentFieldset = this.closest('fieldset.appointment-item-group');
            if (parentFieldset && billingForm) {
                parentFieldset.querySelectorAll('.bill-item-checkbox').forEach(cb => {
                    if (billingForm.contains(cb)) {
                         cb.checked = this.checked;
                    }
                });
            }
            updateTotalAndPaymentButtonState();
        });
    });

    if (billingForm) {
        billingForm.querySelectorAll('.bill-item-checkbox').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                updateTotalAndPaymentButtonState();
                const parentFieldset = this.closest('fieldset.appointment-item-group');
                if (parentFieldset) {
                    const headerCheckbox = parentFieldset.querySelector('.select-all-in-group');
                    if (headerCheckbox) {
                        const checkboxesInThisGroup = parentFieldset.querySelectorAll('.bill-item-checkbox');
                        let allCheckedInGroup = true;
                        let hasPayableInGroup = false;
                        checkboxesInThisGroup.forEach(cb => {
                            if (billingForm.contains(cb)) {
                                hasPayableInGroup = true;
                                if (!cb.checked) allCheckedInGroup = false;
                            }
                        });
                        headerCheckbox.checked = hasPayableInGroup && allCheckedInGroup;
                    }
                }
            });
        });
    }

    if (billingForm && confirmPaymentBtnTrigger) {
        confirmPaymentBtnTrigger.addEventListener('click', function(event) {
            event.preventDefault();

            if (this.disabled) {
                return;
            }

            let selectedCount = 0;
            let totalAmount = 0;
            billingForm.querySelectorAll('.bill-item-checkbox').forEach(checkbox => {
                if (checkbox.checked && checkbox.offsetParent !== null) {
                    selectedCount++;
                    totalAmount += parseFloat(checkbox.dataset.price || 0);
                }
            });

            if (selectedCount === 0) {
                alert('请至少选择一个项目进行缴费。');
                return;
            }

            const patientName = "<?php echo addslashes($patient_name_display); ?>";
            const confirmPaymentMessage = `确定要为患者【${patientName}】进行缴费吗？\n选中项目总金额为：${totalAmount.toFixed(2)} 元。`;
            
            if (confirm(confirmPaymentMessage)) {
                billingForm.submit();
            }
        });
    }

    const refundButtons = document.querySelectorAll('.refund-button');
    refundButtons.forEach((button, index) => {
        button.addEventListener('click', function(event) {
            event.preventDefault();
            event.stopPropagation();

            const formId = this.dataset.formId;
            if (!formId) {
                console.error(`错误 RF00：索引为 ${index} 的退费按钮缺少 data-form-id 属性。按钮:`, this);
                alert('退费操作时发生内部错误 (RF00)，请联系管理员。');
                return;
            }

            const refundForm = document.getElementById(formId);

            if (!refundForm) {
                console.error(`错误 RF01：索引为 ${index} 的退费按钮无法通过ID "${formId}" 找到其对应的外部退费表单。按钮:`, this);
                const formsContainer = document.getElementById('independent-refund-forms-container');
                if(formsContainer){
                    console.log('调试：独立退费表单容器HTML:', formsContainer.innerHTML);
                } else {
                    console.log('调试：未找到独立退费表单容器 #independent-refund-forms-container');
                }
                alert('退费操作时发生内部错误 (RF01)，请联系管理员。');
                return;
            }

            const tr = this.closest('tr');
            if (!tr) {
                console.error(`错误 RF02：索引为 ${index} 的退费按钮无法找到其父 <tr>。按钮:`, this);
                alert('退费操作时发生内部错误 (RF02)，请联系管理员。');
                return;
            }

            const itemNameElement = tr.querySelector('td:nth-child(2)');
            const outpatientIdElement = tr.querySelector('td:nth-child(4)');

            if (!itemNameElement || !outpatientIdElement) {
                console.error(`错误 RF03：索引为 ${index} 的退费按钮无法在 <tr> 中找到项目名称或门诊号元素。`);
                alert('退费操作时发生内部错误 (RF03)，请联系管理员。');
                return;
            }

            const itemName = itemNameElement.textContent ? itemNameElement.textContent.trim() : '该项目';
            let outpatientIdText = '';
            if (outpatientIdElement.textContent) {
                const textContent = outpatientIdElement.textContent.trim();
                const match = textContent.match(/^([^\s(]+)/);
                if (match && match[1] !== 'N/A') {
                    outpatientIdText = `(属于门诊号 ${match[1]})`;
                }
            }

            const confirmMessage = `确定要为【${itemName}】${outpatientIdText}申请退费吗？此操作可能不可逆。`;

            if (confirm(confirmMessage)) {
                refundForm.submit();
            }
        });
    });

    updateTotalAndPaymentButtonState();
});
</script>
