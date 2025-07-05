<?php
// 文件路径: app/helpers/view_helper.php
// 描述: 包含用于渲染通用视图组件的助手函数。

// 修复: 引入 status_helper 以便使用统一的状态映射
require_once __DIR__ . '/status_helper.php';

if (!function_exists('render_ordered_item_row')) {
    /**
     * 渲染一个已开具项目的列表行 (用于检验、检查、处置等)。
     *
     * @param array $item 项目数据数组。必须包含: id, item_name, status。现在也应包含 order_no。
     * @param string $item_type 项目类型 (例如: 'lab_test', 'imaging_exam', 'disposal')。
     * @param int $appointment_id 当前的预约ID。
     * @param bool $is_record_finalized 病历是否已最终确定。
     * @param array $status_map 状态文本的映射数组。
     * @param string $delete_action_page 删除操作对应的页面参数。
     */
    function render_ordered_item_row(
        array $item,
        string $item_type,
        int $appointment_id,
        bool $is_record_finalized,
        array $status_map,
        string $delete_action_page
    ): void {
        // 判断是否可以删除
        $can_delete = in_array($item['status'], ['pending', 'awaiting_sample', 'awaiting_exam', 'awaiting_execution']) && !$is_record_finalized;

        echo '<li>';

        // --- 核心修改：显示单号 ---
        $type_text_map = ['lab_test' => '检验单', 'imaging_exam' => '检查单', 'disposal' => '处置单'];
        $type_text = $type_text_map[$item_type] ?? '项目';
        // 如果 order_no 存在，则显示它，否则回退到显示内部ID
        $order_display_no = !empty($item['order_no']) ? htmlspecialchars($item['order_no']) : ('#' . htmlspecialchars($item['id']));
        
        echo '<strong>' . htmlspecialchars($type_text) . '号: ' . $order_display_no . '</strong> - ';
        // --- 修改结束 ---

        // 显示项目名称和价格/数量
        echo htmlspecialchars($item['item_name']);
        if (isset($item['price_at_order'])) {
            echo ' (价格: ' . number_format($item['price_at_order'], 2) . '元)';
        }
        if (isset($item['quantity'])) {
            echo ' (数量: ' . htmlspecialchars($item['quantity']) . ')';
        }

        // 显示状态
        echo ' - 状态: <span class="status-' . htmlspecialchars($item['status']) . '">' . htmlspecialchars($status_map[$item['status']] ?? $item['status']) . '</span>';
        
        // 显示备注或结果
        $notes_or_result = $item['notes'] ?? $item['result_text'] ?? $item['report_text'] ?? '';
        if (!empty($notes_or_result)) {
            echo '<br><em>结果: ' . nl2br(htmlspecialchars($notes_or_result)) . '</em>';
        }

        // 显示删除按钮
        if ($can_delete) {
            echo '<form action="' . APP_BASE_URL . 'index.php?page=' . $delete_action_page . '&appointment_id=' . $appointment_id . '" method="POST" style="display: inline; margin-left: 10px;" onsubmit="return confirm(\'确定删除吗？\');">';
            echo '<input type="hidden" name="ordered_item_id" value="' . htmlspecialchars($item['id']) . '">';
            echo '<button type="submit" class="btn btn-danger btn-xs">删除</button>';
            echo '</form>';
        }

        echo '</li>';
    }
}

// 处方渲染函数 - 已优化状态显示
if (!function_exists('render_prescription_summary')) {
    /**
     * 渲染一个完整的处方信息块。
     */
    function render_prescription_summary(
        array $prescription,
        int $appointment_id,
        bool $is_record_finalized,
        array $status_map, // 尽管会从helper获取，但保留参数以兼容旧调用
        array $payment_status_map // 同上
    ): void {
        // --- 核心修改：使用 status_helper 并优化状态判断逻辑 ---
        $workflow_status_map = StatusHelper::get_workflow_status_map();
        
        $final_status_key = 'unknown';

        // 优先处理最终状态
        if ($prescription['status'] === 'dispensed') {
            $final_status_key = 'dispensed';
        } elseif ($prescription['status'] === 'refunded' || $prescription['payment_status'] === 'refunded') {
            $final_status_key = 'refunded';
        } elseif ($prescription['status'] === 'cancelled') {
            $final_status_key = 'cancelled';
        } 
        // 然后根据支付状态判断中间状态
        elseif ($prescription['payment_status'] === 'pending') {
            $final_status_key = 'pending'; // 使用更精确的键名
        } elseif ($prescription['payment_status'] === 'paid' && $prescription['status'] === 'pending_pharmacy') {
            $final_status_key = 'pending_pharmacy';
        } else {
            // 回退到原始状态
            $final_status_key = $prescription['status'];
        }
        
        // 从 status_helper 获取最终的显示文本
        $display_status_text = $workflow_status_map[$final_status_key] ?? ucfirst(str_replace('_', ' ', $final_status_key));
        // --- 修改结束 ---

        $can_delete_prescription = ($prescription['payment_status'] === 'pending' && !$is_record_finalized && $prescription['status'] !== 'cancelled');

        echo '<div class="prescription-summary">';
        
        // --- 核心修改：使用 div 和 flexbox 优化布局 ---
        echo '<div class="prescription-header" style="display: flex; align-items: center; flex-wrap: wrap; gap: 10px;">';
        
        // 信息文本部分
        // 修复：为信息文本部分添加内联样式以统一字体大小
        echo '<span style="font-size: 0.9em;">';
        echo '<strong>处方号: ' . htmlspecialchars($prescription['prescription_no'] ?? ('#' . $prescription['id'])) . '</strong>';
        echo ' (总价: ' . number_format($prescription['total_price'], 2) . '元)';
        echo ' - 状态: <span class="status-' . htmlspecialchars($final_status_key) . '">' . htmlspecialchars($display_status_text) . '</span>';
        echo '</span>';

        // 按钮部分
        echo '<span class="prescription-actions">';
        if ($can_delete_prescription) {
            echo '<form action="' . APP_BASE_URL . 'index.php?page=doctor_delete_prescription_action&appointment_id=' . $appointment_id . '" method="POST" style="display: inline-block; vertical-align: middle;" onsubmit="return confirm(\'确定删除吗？\');">';
            echo '<input type="hidden" name="prescription_id" value="' . htmlspecialchars($prescription['id']) . '">';
            echo '<button type="submit" class="btn btn-danger btn-xs">删除</button>';
            echo '</form>';
        }
        echo '<a href="#" onclick="window.open(\'' . APP_BASE_URL . 'print_handler.php?type=prescription&id=' . $prescription['id'] . '\', \'_blank\', \'width=800,height=600\'); return false;" class="btn btn-xs btn-outline-info" style="display: inline-block; vertical-align: middle; margin-left: 5px;" title="打印处方">打印</a>';
        echo '</span>';

        echo '</div>'; // .prescription-header 结束
        // --- 修改结束 ---

        // 处方备注
        if (!empty($prescription['prescription_text'])) {
            echo '<p><em>备注: ' . nl2br(htmlspecialchars($prescription['prescription_text'])) . '</em></p>';
        }

        // 药品详情列表
        if (!empty($prescription['details'])) {
            echo '<ul class="ordered-items-list drug-details-list">';
            foreach ($prescription['details'] as $detail) {
                echo '<li>' . htmlspecialchars($detail['drug_name_at_order']) . ' (' . htmlspecialchars($detail['strength_at_order']) . ') - 数量: ' . htmlspecialchars($detail['quantity']) . ' ' . htmlspecialchars($detail['unit_at_order']) . ', 用法: ' . htmlspecialchars($detail['dosage'] ?? '') . ' ' . htmlspecialchars($detail['frequency'] ?? '') . ' ' . htmlspecialchars($detail['route'] ?? '');
                if (!empty($detail['notes'])) {
                    echo '<i>备注: ' . htmlspecialchars($detail['notes']) . '</i>';
                }
                echo '</li>';
            }
            echo '</ul>';
        }
        echo '</div>';
    }
}
