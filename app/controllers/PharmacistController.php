<?php
// 文件路径: app/controllers/PharmacistController.php
// 描述: 药房模块的控制器 (版本2 - 实现状态筛选)

require_once __DIR__ . '/../models/Prescription.php'; 
require_once __DIR__ . '/../models/Patient.php';     
require_once __DIR__ . '/../models/User.php';       
require_once __DIR__ . '/../helpers/auth_helper.php';

/**
 * 显示药房工作台/处方列表 (根据状态筛选)。
 * @param PDO $pdo PDO数据库连接对象
 */
function pharmacist_dashboard(PDO $pdo): void {
    if (!user_has_role('pharmacist')) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $page_title = "药房工作台";
    
    // 获取状态筛选参数
    // 'pending_dispense' -> payment_status = 'paid' AND status = 'pending_pharmacy'
    // 'dispensed_today' -> status = 'dispensed' (可能需要日期筛选)
    $current_status_filter = $_GET['status_filter'] ?? 'pending_dispense'; 
    
    $prescriptions_list = [];

    if (function_exists('getPrescriptionsByStatusAndPayment')) {
        if ($current_status_filter === 'pending_dispense') {
            $page_title .= " - 待发药处方";
            $prescriptions_list = getPrescriptionsByStatusAndPayment($pdo, 'pending_pharmacy', 'paid');
        } elseif ($current_status_filter === 'dispensed_today') {
            $page_title .= " - 今日已发药";
            // 模型函数 getPrescriptionsByStatusAndPayment 需要能处理日期筛选，或者创建新函数
            // 暂时只按状态获取所有已发药的
            $prescriptions_list = getPrescriptionsByStatusAndPayment($pdo, 'dispensed', null); 
            // TODO: 实际应用中，这里应该只获取当天的已发药记录
        }
    } else {
        error_log("PharmacistController: CRITICAL - getPrescriptionsByStatusAndPayment 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载处方列表。";
    }

    require_once __DIR__ . '/../views/pharmacist/dashboard_view.php'; 
}

/**
 * 显示单个处方的详细信息，供药剂师核对并发药。
 * @param PDO $pdo PDO数据库连接对象
 */
function pharmacist_dispense_prescription_form(PDO $pdo): void {
    if (!user_has_role('pharmacist')) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $prescription_id = $_GET['prescription_id'] ?? null;
    if (empty($prescription_id) || !ctype_digit((string)$prescription_id)) {
        $_SESSION['error_message'] = "无效的处方ID。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_dashboard');
        exit;
    }
    $prescription_id = (int)$prescription_id;

    $prescription_details_full = null;
    if (function_exists('getPrescriptionByIdWithDetailsAndPatient')) { 
        $prescription_details_full = getPrescriptionByIdWithDetailsAndPatient($pdo, $prescription_id);
    } else {
        error_log("PharmacistController: CRITICAL - getPrescriptionByIdWithDetailsAndPatient 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载处方详情。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_dashboard');
        exit;
    }

    if (!$prescription_details_full) {
        $_SESSION['error_message'] = "找不到指定的处方 (ID: {$prescription_id})。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_dashboard');
        exit;
    }
    
    // 检查处方是否是待发药且已支付状态
    $can_dispense_now = ($prescription_details_full['status'] === 'pending_pharmacy' && $prescription_details_full['payment_status'] === 'paid');
    if (!$can_dispense_now && $prescription_details_full['status'] !== 'dispensed') { // 如果不是待发药也不是已发药
         $_SESSION['info_message'] = "处方 (ID: {$prescription_id}) 当前状态不符合发药或查看条件。";
    }

    $page_title = ($prescription_details_full['status'] === 'dispensed') ? "查看已发处方 - #" : "处方发药 - #";
    $page_title .= htmlspecialchars($prescription_id);
    
    require_once __DIR__ . '/../views/pharmacist/dispense_form_view.php'; 
}


/**
 * 处理确认发药的操作。
 * @param PDO $pdo PDO数据库连接对象
 */
function pharmacist_confirm_dispense_action(PDO $pdo): void {
    if (!user_has_role('pharmacist') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['error_message'] = "非法操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_dashboard');
        exit;
    }

    $prescription_id = $_POST['prescription_id_to_dispense'] ?? null;
    $pharmacist_id = get_current_user_id(); 

    if (empty($prescription_id) || !ctype_digit((string)$prescription_id) || $pharmacist_id === null) {
        $_SESSION['error_message'] = "无效的处方ID或无法确定药剂师身份。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_dashboard');
        exit;
    }
    $prescription_id = (int)$prescription_id;

    if (function_exists('updatePrescriptionStatus')) {
        $presc_check_stmt = $pdo->prepare("SELECT status, payment_status FROM prescriptions WHERE id = ?");
        $presc_check_stmt->execute([$prescription_id]);
        $current_presc_status = $presc_check_stmt->fetch(PDO::FETCH_ASSOC);

        if ($current_presc_status && $current_presc_status['status'] === 'pending_pharmacy' && $current_presc_status['payment_status'] === 'paid') {
            if (updatePrescriptionStatus($pdo, $prescription_id, 'dispensed', $pharmacist_id)) {
                $_SESSION['success_message'] = "处方 (ID: {$prescription_id}) 已成功发药。";
            } else {
                $_SESSION['error_message'] = "发药操作失败，未能更新处方状态。";
            }
        } else {
             $_SESSION['error_message'] = "发药失败：处方状态不正确或未支付。";
        }
    } else {
        error_log("PharmacistController: CRITICAL - updatePrescriptionStatus 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法执行发药操作。";
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_dashboard');
    exit;
}

?>
