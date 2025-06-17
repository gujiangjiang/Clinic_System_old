<?php
// 文件路径: app/views/doctor/consultation_view.php (重构后)
// 描述: 医生工作站 - 患者就诊页面 (主视图文件)

// 引入统一的状态映射助手
require_once __DIR__ . '/../../helpers/status_helper.php';

// --- 数据准备 ---
$patient_name = htmlspecialchars($appointment_details['patient_name'] ?? '未知');
$patient_uid_display = htmlspecialchars($appointment_details['patient_uid'] ?? 'N/A');
$patient_age = htmlspecialchars($appointment_details['patient_age'] ?? '未知');
$patient_gender_from_db = $appointment_details['patient_gender'] ?? '未知';
$outpatient_id = htmlspecialchars($appointment_details['full_outpatient_id'] ?? '未知');
$appointment_id_val = htmlspecialchars($appointment_details['appointment_id'] ?? '');
$patient_id_val = htmlspecialchars($appointment_details['patient_id'] ?? '');
$medical_record_id_val = htmlspecialchars($medical_record['id'] ?? '');

$doctor_display_name = htmlspecialchars($doctor_info['full_name'] ?? ($_SESSION['full_name'] ?? '未知医生'));
$doctor_title_display = !empty($doctor_info['title']) ? htmlspecialchars($doctor_info['title']) : '';

$medical_record_status = $medical_record['status'] ?? 'draft';
$is_record_finalized = ($medical_record_status === 'finalized');

// 从 Helper 获取映射数据
$gender_display_map = StatusHelper::get_gender_map();
$status_map = StatusHelper::get_workflow_status_map(); // 使用最全的工作流状态
$payment_status_map = StatusHelper::get_payment_status_map();

$patient_gender_display = $gender_display_map[$patient_gender_from_db] ?? $patient_gender_from_db;

$can_transfer_department = in_array(($appointment_details['appointment_status'] ?? ''), ['awaiting_consultation', 'in_consultation']);

// 为JavaScript准备数据
$js_icd_codes_list = !empty($icd_codes_for_view) ? json_encode($icd_codes_for_view) : '{}';
$auto_print_prescription_id = $_SESSION['auto_print_prescription_id'] ?? null;
if ($auto_print_prescription_id) {
    unset($_SESSION['auto_print_prescription_id']);
}
$app_base_url_for_js = defined('APP_BASE_URL') ? APP_BASE_URL : '/';

$partials_path = __DIR__ . '/partials/';
?>

<!-- 使用相对路径引入CSS和JS文件 -->
<link rel="stylesheet" href="../assets/css/consultation_view.css">
<script src="../assets/js/consultation_view.js" defer></script>

<!-- 全局Toast提示容器 -->
<div id="toast-container" class="toast-container"></div>

<!-- 
    关键改动：在这里通过 data-* 属性将PHP变量安全地传递给JavaScript。
    JS文件会从这个DOM元素读取所有需要的数据。
-->
<div class="doctor-consultation-page" 
    data-app-base-url="<?php echo htmlspecialchars($app_base_url_for_js); ?>"
    data-appointment-id="<?php echo htmlspecialchars($appointment_id_val); ?>"
    data-icd-codes='<?php echo htmlspecialchars($js_icd_codes_list, ENT_QUOTES, 'UTF-8'); ?>'
    data-initial-icd-code="<?php echo htmlspecialchars($medical_record['preliminary_diagnosis_icd_code'] ?? ''); ?>"
    data-auto-print-id="<?php echo htmlspecialchars($auto_print_prescription_id ?? ''); ?>">

    <!-- 1. 页面头部 -->
    <div class="page-header">
        <h2><?php echo htmlspecialchars($page_title ?? '患者就诊'); ?></h2>
        <div class="header-info">
            <span>当前科室: <strong><?php echo htmlspecialchars($current_working_department_name); ?></strong></span>
            <span>当前医生: <strong><?php echo $doctor_display_name; ?><?php echo $doctor_title_display ? ' (' . $doctor_title_display . ')' : ''; ?></strong></span>
        </div>
        <a href="<?php echo $app_base_url_for_js; ?>index.php?page=doctor_patient_list" class="btn btn-sm btn-outline-secondary">
             返回患者列表
        </a>
    </div>

    <!-- 2. 系统消息提示 -->
    <?php if (isset($_SESSION['success_message'])): ?><div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div><?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?><div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div><?php endif; ?>
    <?php if ($is_record_finalized): ?><div class="message info-message">注意：本份病历已最终确定，当前为只读模式。</div><?php endif; ?>

    <!-- 3. 患者信息栏 -->
    <?php include $partials_path . '_patient_info_bar.php'; ?>

    <!-- 4. 电子病历表单 -->
    <?php include $partials_path . '_medical_record_form.php'; ?>

    <!-- 5. 开立医嘱表单区域 -->
    <div class="order-forms-container" style="margin-top: 20px;">
        <?php include $partials_path . '_lab_order_form.php'; ?>
        <?php include $partials_path . '_imaging_order_form.php'; ?>
        <?php include $partials_path . '_prescription_order_form.php'; ?>
        <?php include $partials_path . '_disposal_order_form.php'; ?>
    </div>
    
    <!-- 6. 已开具项目与结果展示区 -->
    <?php include $partials_path . '_ordered_items_list.php'; ?>
</div>
