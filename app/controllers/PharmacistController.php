<?php
// 文件路径: app/controllers/PharmacistController.php
// 描述: 药房模块的控制器 (版本3 - 优化发药流程)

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
    $current_status_filter = $_GET['status_filter'] ?? 'pending_dispense'; 
    $prescriptions_list = [];

    if (function_exists('getPrescriptionsByStatusAndPayment')) {
        if ($current_status_filter === 'pending_dispense') {
            $page_title .= " - 待发药处方";
            $prescriptions_list = getPrescriptionsByStatusAndPayment($pdo, 'pending_pharmacy', 'paid');
        } elseif ($current_status_filter === 'dispensed_today') {
            $page_title .= " - 今日已发药";
            $prescriptions_list = getPrescriptionsByStatusAndPayment($pdo, 'dispensed', null); 
        }
    } else {
        $_SESSION['error_message'] = "系统错误：无法加载处方列表。";
    }

    require_once __DIR__ . '/../views/pharmacist/dashboard_view.php'; 
}

/**
 * 显示单个处方的详细信息，供药剂师核对并发药。
 * [已修改] 现在通过 prescription_no 获取处方详情。
 * @param PDO $pdo PDO数据库连接对象
 */
function pharmacist_dispense_prescription_form(PDO $pdo): void {
    if (!user_has_role('pharmacist')) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    // [修改] 使用处方号作为唯一标识
    $prescription_no = $_GET['prescription_no'] ?? null;
    if (empty($prescription_no)) {
        $_SESSION['error_message'] = "无效的处方号。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_dashboard');
        exit;
    }

    $prescription_details_full = null;
    // [修改] 使用新的函数通过处方号获取数据
    if (function_exists('getPrescriptionByNoWithDetailsAndPatient')) { 
        $prescription_details_full = getPrescriptionByNoWithDetailsAndPatient($pdo, $prescription_no);
    } else {
        $_SESSION['error_message'] = "系统错误：无法加载处方详情。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_dashboard');
        exit;
    }

    if (!$prescription_details_full) {
        $_SESSION['error_message'] = "找不到指定的处方 (处方号: " . htmlspecialchars($prescription_no) . ")。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_dashboard');
        exit;
    }
    
    $can_dispense_now = ($prescription_details_full['status'] === 'pending_pharmacy' && $prescription_details_full['payment_status'] === 'paid');
    
    $page_title = ($prescription_details_full['status'] === 'dispensed') ? "查看已发处方 - " : "处方发药 - ";
    $page_title .= htmlspecialchars($prescription_details_full['prescription_no']);
    
    require_once __DIR__ . '/../views/pharmacist/dispense_form_view.php'; 
}


/**
 * 处理确认发药的操作。
 * [已修改] 更新了状态检查和成功消息逻辑。
 * @param PDO $pdo PDO数据库连接对象
 */
function pharmacist_confirm_dispense_action(PDO $pdo): void {
    if (!user_has_role('pharmacist') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['error_message'] = "非法操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_dashboard');
        exit;
    }

    // 注意：表单提交的仍然是内部ID，这更安全高效
    $prescription_id = $_POST['prescription_id_to_dispense'] ?? null;
    $pharmacist_id = get_current_user_id(); 

    if (empty($prescription_id) || !ctype_digit((string)$prescription_id) || $pharmacist_id === null) {
        $_SESSION['error_message'] = "无效的处方ID或无法确定药剂师身份。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_dashboard');
        exit;
    }
    $prescription_id = (int)$prescription_id;

    if (function_exists('updatePrescriptionStatus')) {
        // [修改] 在检查状态的同时，获取处方号用于显示
        $presc_check_stmt = $pdo->prepare("SELECT status, payment_status, prescription_no FROM prescriptions WHERE id = ?");
        $presc_check_stmt->execute([$prescription_id]);
        $current_presc = $presc_check_stmt->fetch(PDO::FETCH_ASSOC);

        $display_identifier = $current_presc ? "处方号: " . htmlspecialchars($current_presc['prescription_no']) : "ID: {$prescription_id}";

        if ($current_presc && $current_presc['status'] === 'pending_pharmacy' && $current_presc['payment_status'] === 'paid') {
            if (updatePrescriptionStatus($pdo, $prescription_id, 'dispensed', $pharmacist_id)) {
                $_SESSION['success_message'] = "处方 (" . $display_identifier . ") 已成功发药。";
            } else {
                $_SESSION['error_message'] = "发药操作失败 (" . $display_identifier . ")，未能更新处方状态。";
            }
        } else {
             $_SESSION['error_message'] = "发药失败 (" . $display_identifier . ")：处方状态不正确或未支付。";
        }
    } else {
        $_SESSION['error_message'] = "系统错误：无法执行发药操作。";
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_dashboard');
    exit;
}
