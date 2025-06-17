<?php
// 文件路径: app/views/receptionist/register_view.php (已拆分)
// 描述: 挂号收费主界面 - 主视图文件

// --- 数据准备 (逻辑保持不变) ---
$auto_print_receipt_id_for_js = $_SESSION['auto_print_receipt_id'] ?? null;
if (isset($_SESSION['auto_print_receipt_id'])) {
    unset($_SESSION['auto_print_receipt_id']);
}
$form_input = $_SESSION['form_input_data'] ?? []; 
$patient_data = $_SESSION['searched_patient_data'] ?? null;
$id_card_autofill = $_SESSION['id_card_to_autofill_on_new'] ?? null;
$search_message = $_SESSION['patient_search_message'] ?? null;
$appointment_success_message = $_SESSION['appointment_success_message'] ?? null;
$appointment_error_message = $_SESSION['appointment_error_message'] ?? null;
$appointment_for_payment = $_SESSION['appointment_for_payment_confirmation'] ?? null;

// 清理会话数据
unset($_SESSION['form_input_data'], $_SESSION['searched_patient_data'], $_SESSION['id_card_to_autofill_on_new'], $_SESSION['patient_search_message'], $_SESSION['appointment_success_message'], $_SESSION['appointment_error_message']);

// --- 为JS传递数据准备 (逻辑保持不变) ---
$js_departments_data = [];
if (!empty($departments)) {
    foreach ($departments as $dept) {
        $js_departments_data[$dept['id']] = ['type' => $dept['type'] ?? 'outpatient', 'name' => $dept['name']];
    }
}
$app_base_url_for_js = defined('APP_BASE_URL') ? APP_BASE_URL : '/';

// 组件路径
$partials_path = __DIR__ . '/partials/';
?>

<!-- 引入拆分后的CSS和JS文件 -->
<link rel="stylesheet" href="../assets/css/register_view.css">
<script src="../assets/js/register_view.js" defer></script>

<!-- 
    主容器: 通过 data-* 属性将所有PHP变量安全地传递给JS。
    这是实现JS文件完全独立的关键步骤，功能与原始代码完全等同。
-->
<div class="reception-content" 
    data-departments='<?php echo htmlspecialchars(json_encode($js_departments_data), ENT_QUOTES, 'UTF-8'); ?>'
    data-fee-categories='<?php echo htmlspecialchars(json_encode($fee_categories ?? []), ENT_QUOTES, 'UTF-8'); ?>'
    data-selected-dept-id="<?php echo htmlspecialchars($form_input['department_id_to_register'] ?? ''); ?>"
    data-auto-print-receipt-id="<?php echo htmlspecialchars($auto_print_receipt_id_for_js ?? ''); ?>"
    data-app-base-url="<?php echo htmlspecialchars($app_base_url_for_js); ?>">

    <h2><?php echo htmlspecialchars($page_title ?? '患者挂号登记'); ?></h2>

    <!-- 1. 患者查询模块 -->
    <?php include $partials_path . '_register_search_form.php'; ?>

    <!-- 2. 全局消息提示 -->
    <?php if ($appointment_success_message): ?>
        <div class="message success-message"><?php echo $appointment_success_message; ?></div>
    <?php endif; ?>
    <?php if ($appointment_error_message): ?>
        <div class="message error-message"><?php echo htmlspecialchars($appointment_error_message); ?></div>
    <?php endif; ?>

    <!-- 3. 患者信息与挂号主表单 -->
    <form action="<?php echo $app_base_url_for_js; ?>index.php?page=reception_process_registration_action" method="POST" class="form-styled patient-registration-form" id="patientRegistrationForm">
        
        <!-- 3.1 患者基本信息组件 -->
        <?php include $partials_path . '_register_patient_form.php'; ?>
        
        <!-- 3.2 挂号科室选择组件 -->
        <?php include $partials_path . '_register_department_select.php'; ?>

        <div class="form-actions">
            <button type="submit" class="btn btn-success btn-lg">登记并挂号 (等待缴费)</button>
        </div>
    </form>

    <!-- 4. 挂号费缴费确认模块 -->
    <?php if ($appointment_for_payment): ?>
        <?php include $partials_path . '_register_payment_confirmation.php'; ?>
        <?php unset($_SESSION['appointment_for_payment_confirmation']); // 确认组件已加载，可以清理会话 ?>
    <?php endif; ?>

</div>
