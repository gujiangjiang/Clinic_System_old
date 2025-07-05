<?php // ==================================================================== ?>
<?php // 文件: app/views/receptionist/partials/_billing_appointment_group.php ?>
<?php // ==================================================================== ?>
<?php
// 此组件在主视图的循环中被 include，可直接使用 $appointment_group 变量
$group_has_payable_items = false;
$total_paid_in_group = 0;
// ... 此处计算逻辑与原始文件一致 ...
foreach ($appointment_group['items'] as $item) {
    if (($item['payment_status'] ?? '') === 'pending') $group_has_payable_items = true;
    if (($item['payment_status'] ?? '') === 'paid' && !in_array($item['workflow_status'] ?? '', ['refunded', 'cancelled'])) {
        $total_paid_in_group += (float)($item['price'] ?? 0) * (int)($item['quantity'] ?? 1);
    }
}
$type_map = StatusHelper::get_item_type_map();
$workflow_status_map = StatusHelper::get_workflow_status_map();
$refundable_statuses = [
    'registration' => ['awaiting_consultation'], 'lab_test' => ['awaiting_sample'],
    'imaging_exam' => ['awaiting_exam'], 'prescription' => ['pending_pharmacy'], 'disposal' => ['awaiting_execution']
];
?>
<fieldset class="form-fieldset appointment-item-group" data-group-appointment-id="<?php echo htmlspecialchars($appointment_group['appointment_id'] ?? ''); ?>">
    <legend>
        就诊记录：<?php echo htmlspecialchars($appointment_group['full_outpatient_id']); ?> (日期: <?php echo htmlspecialchars($appointment_group['appointment_date']); ?>)
        <?php if ($group_has_payable_items): ?>
            <label style="font-weight:normal; font-size:0.9em; margin-left:15px;"><input type="checkbox" class="select-all-in-group"> 全选此单待支付项</label>
        <?php endif; ?>
    </legend>
    <div class="table-responsive">
        <table class="table-styled bill-items-table">
            <!-- thead, colgroup 等表格结构保持不变 -->
            <thead><tr><th>选择</th><th>项目名称</th><th>类型</th><th>所属就诊</th><th>开单医生/操作员</th><th>数量</th><th>单价</th><th>小计</th><th>操作</th></tr></thead>
            <tbody>
                <?php foreach ($appointment_group['items'] as $item): ?>
                    <?php
                        $is_payable = ($item['payment_status'] ?? '') === 'pending';
                        $is_refunded = in_array($item['payment_status'] ?? '', ['refunded']) || in_array($item['workflow_status'] ?? '', ['refunded']);
                        $can_refund = !$is_refunded && ($item['payment_status'] ?? '') === 'paid' && in_array($item['workflow_status'] ?? '', $refundable_statuses[$item['item_type']] ?? []);
                        $subtotal = (float)($item['price'] ?? 0) * (int)($item['quantity'] ?? 1);
                        $item_id_val = htmlspecialchars($item['item_type'] . '_' . ($item['appointment_id_assoc'] ?? '0') . '_' . $item['item_ordered_id']);
                        $refund_form_id = 'refund-form-' . $item_id_val;
                    ?>
                    <tr>
                        <td style="text-align:center;"><?php if ($is_payable): ?><input type="checkbox" name="selected_items[]" value="<?php echo $item_id_val; ?>" class="bill-item-checkbox" data-price="<?php echo $subtotal; ?>" data-appointment-id="<?php echo htmlspecialchars($item['appointment_id_assoc'] ?? ''); ?>"><?php endif; ?></td>
                        <td>
                            <?php
                                // --- 核心修改：所有显示逻辑集中在此 ---
                                $displayName = htmlspecialchars($item['item_name']);
                                $itemType = $item['item_type'] ?? '';
                                
                                // 优先使用格式化单号，如果没有则回退到内部ID
                                $orderNumber = !empty($item['item_no']) 
                                    ? htmlspecialchars($item['item_no']) 
                                    : ('#' . htmlspecialchars($item['item_ordered_id']));

                                // 根据类型决定标签文本
                                $numberLabel = '';
                                if ($itemType === 'prescription') {
                                    $numberLabel = '处方号';
                                } elseif (in_array($itemType, ['lab_test', 'imaging_exam', 'disposal'])) {
                                    $numberLabel = '申请单号';
                                }

                                // 构造最终显示内容
                                echo $displayName;
                                if (!empty($numberLabel)) {
                                    echo '<br><small style="color: var(--text-color-secondary);">(' . $numberLabel . ': ' . $orderNumber . ')</small>';
                                }
                                // --- 修改结束 ---
                            ?>
                        </td>
                        <td><?php echo htmlspecialchars($type_map[$item['item_type']] ?? $item['item_type']); ?></td>
                        <td><?php echo htmlspecialchars($item['full_outpatient_id_assoc'] ?? 'N/A'); ?><br><small>(<?php echo htmlspecialchars($item['appointment_date_assoc'] ?? ''); ?>)</small></td>
                        <td><?php echo htmlspecialchars($item['ordered_by_doctor_name'] ?? 'N/A'); ?></td>
                        <td style="text-align: center;"><?php echo (int)($item['quantity'] ?? 1); ?></td>
                        <td style="text-align: right;"><?php echo number_format((float)($item['price'] ?? 0), 2); ?></td>
                        <td style="text-align: right;" class="item-subtotal"><?php echo number_format($subtotal, 2); ?></td>
                        <td>
                            <?php
                            if ($is_payable) echo '<span class="text-warning">待支付</span>';
                            elseif ($is_refunded) echo '<span class="text-secondary">已退费</span>';
                            elseif ($can_refund) {
                                echo '<button type="button" class="btn btn-xs btn-danger refund-button" data-form-id="' . $refund_form_id . '">申请退费</button>';
                                ob_start(); // 开始缓冲退费表单的HTML
                                ?>
                                <form id="<?php echo $refund_form_id; ?>" action="<?php echo APP_BASE_URL; ?>index.php?page=reception_process_item_refund_action" method="POST" style="display:none;" class="refund-item-form-external">
                                    <input type="hidden" name="item_type_to_refund" value="<?php echo htmlspecialchars($item['item_type']); ?>">
                                    <input type="hidden" name="item_id_to_refund" value="<?php echo htmlspecialchars($item['item_ordered_id']); ?>">
                                    <input type="hidden" name="appointment_id_context" value="<?php echo htmlspecialchars($item['appointment_id_assoc'] ?? ''); ?>">
                                    <input type="hidden" name="original_search_term_for_refund" value="<?php echo htmlspecialchars($search_term); ?>">
                                </form>
                                <?php
                                $independent_refund_forms_html .= ob_get_clean(); // 将缓冲的HTML附加到主变量
                            } else {
                                if (($item['workflow_status'] ?? '') === 'cancelled') echo '<span class="text-secondary">已取消</span>';
                                else echo '<span class="text-success">已支付</span><small>(' . htmlspecialchars($workflow_status_map[$item['workflow_status']] ?? $item['workflow_status']) . ')</small>';
                            }
                            ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="group-total-summary">本次就诊已支付费用合计：<span><?php echo number_format($total_paid_in_group, 2); ?></span> 元</div>
</fieldset>