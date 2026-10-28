<?php
// 文件路径: app/controllers/PharmacistController.php
// 描述: 药房模块的控制器 (版本3 - 优化发药流程)

require_once __DIR__ . '/../models/Prescription.php'; 
require_once __DIR__ . '/../models/Patient.php';     
require_once __DIR__ . '/../models/User.php';       
require_once __DIR__ . '/../helpers/auth_helper.php';
// [新增] 引入Dashboard模型
require_once __DIR__ . '/../models/Dashboard.php';

/**
 * [新增] 显示药房仪表盘。
 * @param PDO $pdo PDO数据库连接对象
 */
function pharmacist_dashboard(PDO $pdo): void {
    if (!user_has_role('pharmacist')) {
        set_error_message("您没有权限访问此页面。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $page_title = "药房仪表盘";
    $welcome_message = "欢迎回来，" . htmlspecialchars($_SESSION['full_name'] ?? '药剂师') . "！";

    $dashboardModel = new DashboardModel($pdo);
    $pharma_stats = $dashboardModel->getPharmacistDashboardStats();

    $dashboard_cards = [
        [
            'title' => '待发药人次',
            'main_number' => $pharma_stats['pending_patients'] ?? 0,
            'sub_stats' => []
        ],
        [
            'title' => '今日已发药人次',
            'main_number' => $pharma_stats['completed_patients'] ?? 0,
            'sub_stats' => []
        ],
        [
            'title' => '今日发出药品总费用 (元)',
            'main_number' => number_format($pharma_stats['total_revenue'] ?? 0, 2),
            'sub_stats' => []
        ]
    ];
    
    require_once __DIR__ . '/../views/dashboard/general_dashboard_view.php';
}

/**
 * [重命名] 显示药房工作台/处方列表 (根据状态筛选)。
 * @param PDO $pdo PDO数据库连接对象
 */
function pharmacist_workstation(PDO $pdo): void {
    if (!user_has_role('pharmacist')) {
        set_error_message("您没有权限访问此页面。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $page_title = "药房工作台";
    
    $current_status_filter = $_GET['status_filter'] ?? 'pending_dispense'; 
    $prescriptions_list = [];

    if ($current_status_filter === 'pending_dispense') {
        $page_title .= " - 待发药处方";
        $prescriptions_list = getPrescriptionsByStatusAndPayment($pdo, 'pending_pharmacy', 'paid');
    } elseif ($current_status_filter === 'dispensed_today') {
        $page_title .= " - 今日已发药";
        $prescriptions_list = getPrescriptionsByStatusAndPayment($pdo, 'dispensed', null, date('Y-m-d')); // 仅今日已发药
    }

    require_once __DIR__ . '/../views/pharmacist/dashboard_view.php'; 
}

/**
 * 显示单个处方的详细信息，供药剂师核对并发药。
 * @param PDO $pdo PDO数据库连接对象
 */
function pharmacist_dispense_prescription_form(PDO $pdo): void {
    if (!user_has_role('pharmacist')) {
        set_error_message("您没有权限访问此页面。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $prescription_id = $_GET['prescription_id'] ?? null;
    if (empty($prescription_id) || !ctype_digit((string)$prescription_id)) {
        set_error_message("无效的处方ID。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_workstation');
        exit;
    }
    $prescription_id = (int)$prescription_id;

    $prescription_details_full = null;
    if (function_exists('getPrescriptionByIdWithDetailsAndPatient')) { 
        $prescription_details_full = getPrescriptionByIdWithDetailsAndPatient($pdo, $prescription_id);
    } else {
        error_log("PharmacistController: CRITICAL - getPrescriptionByIdWithDetailsAndPatient 函数未找到。");
        set_error_message("系统错误：无法加载处方详情。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_workstation');
        exit;
    }

    // 检查处方是否是待发药且已支付状态
    $can_dispense_now = ($prescription_details_full['status'] === 'pending_pharmacy' && $prescription_details_full['payment_status'] === 'paid');
    if (!$can_dispense_now && $prescription_details_full['status'] !== 'dispensed') { // 如果不是待发药也不是已发药
         set_info_message("处方 (ID: {$prescription_id}) 当前状态不符合发药或查看条件。");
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
        set_error_message("非法操作。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_workstation');
        exit;
    }

    $prescription_id = $_POST['prescription_id_to_dispense'] ?? null;
    $pharmacist_id = get_current_user_id(); 

    if (empty($prescription_id) || !ctype_digit((string)$prescription_id) || $pharmacist_id === null) {
        set_error_message("无效的处方ID或无法确定药剂师身份。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_workstation');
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
                set_success_message("处方 (" . $display_identifier . ") 已成功发药。");
            } else {
                set_error_message("发药操作失败 (" . $display_identifier . ")，未能更新处方状态。");
            }
        } else {
             set_error_message("发药失败 (" . $display_identifier . ")：处方状态不正确或未支付。");
        }
    } else {
        set_error_message("系统错误：无法执行发药操作。");
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=pharmacist_workstation');
    exit;
}

?>