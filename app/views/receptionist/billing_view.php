<?php
// 文件路径: app/views/receptionist/billing_view.php (已拆分)
// 描述: 患者收费与退费界面 - 主视图文件

// 引入统一的状态映射助手
require_once __DIR__ . '/../../helpers/status_helper.php';
require_once __DIR__ . '/../../helpers/message_helper.php'; // <-- 修复: 添加此行

// --- 数据准备 (逻辑保持不变) ---
$search_term = $search_term ?? '';
$patient_info = $patient_info_for_billing ?? null;
$pending_items = $pending_items ?? [];

$items_grouped_by_appointment = [];
if (!empty($pending_items)) {
    foreach ($pending_items as $item) {
        $key = $item['appointment_id_assoc'] ?? 'unknown';
        if (!isset($items_grouped_by_appointment[$key])) {
            $items_grouped_by_appointment[$key] = [
                'full_outpatient_id' => $item['full_outpatient_id_assoc'] ?? 'N/A',
                'appointment_date' => $item['appointment_date_assoc'] ?? 'N/A',
                'appointment_id' => $item['appointment_id_assoc'] ?? null,
                'items' => []
            ];
        }
        $items_grouped_by_appointment[$key]['items'][] = $item;
    }
    // ... 排序逻辑等保持不变 ...
}

$overall_has_payable_items = false;
// ... 判断是否有可支付项的逻辑保持不变 ...

// 组件路径
$partials_path = __DIR__ . '/partials/';
?>

<!-- 引入拆分后的CSS和JS文件 -->
<link rel="stylesheet" href="../assets/css/billing_view.css">
<script src="../assets/js/billing_view.js" defer></script>

<div class="reception-content billing-container">
    <h2><?php echo htmlspecialchars($page_title ?? '患者缴费与退费'); ?></h2>

    <!-- 1. 全局消息提示 -->
    <?php display_flash_messages(); // <-- 重构后的代码 ?>
    
    <!-- 2. 查询模块 -->
    <?php include $partials_path . '_billing_search_form.php'; ?>

    <!-- 3. 患者信息与账单详情 -->
    <?php if ($patient_info): ?>
        <?php include $partials_path . '_billing_patient_summary.php'; ?>

        <?php if (!empty($items_grouped_by_appointment)): ?>
            <form id="billingForm" action="<?php echo APP_BASE_URL; ?>index.php?page=reception_process_bill_payment_action" method="POST" class="form-styled">
                <input type="hidden" name="original_search_term" value="<?php echo htmlspecialchars($search_term); ?>">

                <?php
                $independent_refund_forms_html = ''; // 用于收集所有退费表单
                foreach ($items_grouped_by_appointment as $appointment_group):
                    // 将单个就诊分组的渲染工作交给组件
                    include $partials_path . '_billing_appointment_group.php';
                endforeach; 
                ?>
            </form>
            
            <!-- 独立退费表单容器 -->
            <div id="independent-refund-forms-container" style="display: none;">
                <?php echo $independent_refund_forms_html; ?>
            </div>

        <?php elseif(!isset($_SESSION['info_message']) && !isset($_SESSION['error_message'])): ?>
            <div class="message info-message">该患者当前没有待处理的项目。</div>
        <?php endif; ?>

    <?php elseif (!empty($search_term) && !isset($_SESSION['error_message']) && !isset($_SESSION['info_message'])): ?>
        <div class="message info-message">未找到与 “<?php echo htmlspecialchars($search_term); ?>” 相关的患者信息。</div>
    <?php endif; ?>
</div>

<!-- 4. 底部固定结算栏 -->
<?php include $partials_path . '_billing_footer.php'; ?>

