<?php
// 文件路径: app/controllers/ReceptionController.php
// 描述: 挂号收费模块的主控制器。
// 这个文件现在作为入口点，加载所有依赖和拆分出去的功能模块。

// ------------------- 核心依赖加载 -------------------
// 确保这些路径相对于当前文件的位置是正确的。
require_once __DIR__ . '/../models/Patient.php';       // 患者模型
require_once __DIR__ . '/../models/Department.php';    // 科室模型
require_once __DIR__ . '/../models/Appointment.php';   // 预约/挂号模型
require_once __DIR__ . '/../helpers/auth_helper.php';  // 认证辅助函数
require_once __DIR__ . '/../helpers/patient_id_helper.php'; // 患者唯一ID辅助函数
require_once __DIR__ . '/../helpers/validation_helper.php'; // 数据验证辅助函数
require_once __DIR__ . '/../helpers/datetime_helper.php';   // 日期时间辅助函数
// [新增] 引入 Dashboard 模型
require_once __DIR__ . '/../models/Dashboard.php';

// ------------------- 全局配置数据加载 -------------------
// 全局加载选项数据，以便在多个函数模块中使用。
$options_data_file = __DIR__ . '/../../config/options_data.php'; // 选项数据文件路径
$all_options = []; // 初始化选项数组
if (file_exists($options_data_file)) {
    $all_options = require $options_data_file; // 加载选项数据
} else {
    // 如果文件不存在，记录严重错误并提供一个最小的回退数组，防止程序崩溃。
    error_log("CRITICAL: Options data file not found at " . $options_data_file);
    $all_options = [
        'ethnicities' => [], 
        'occupations' => [], 
        'marital_statuses' => [], 
        'genders' => [], 
        'fee_categories' => []
    ];
}


// ------------------- 功能模块加载 -------------------
// 按照逻辑顺序引入拆分后的功能模块文件。
// 引入后，这些文件中定义的函数就可以像在同一个文件中一样被调用。

// 挂号登记相关功能 (表单显示、患者搜索)
require_once __DIR__ . '/partials/_reception_registration.php';

// 挂号处理核心逻辑
require_once __DIR__ . '/partials/_reception_registration_process.php';

// 挂号与项目缴费相关功能
require_once __DIR__ . '/partials/_reception_payment.php';

// 挂号记录查询与管理 (列表、取消、退费)
require_once __DIR__ . '/partials/_reception_appointment_management.php';

// 患者账单与项目退费相关功能
require_once __DIR__ . '/partials/_reception_billing.php';

/**
 * [新增] 为挂号收费员显示仪表盘。
 * @param PDO $pdo
 */
function receptionist_dashboard(PDO $pdo): void
{
    if (!user_has_role('receptionist')) {
        set_error_message("您没有权限访问此页面。");
        header('Location: ' . APP_BASE_URL . 'index.php');
        exit;
    }

    $page_title = "挂号收费工作台";
    $welcome_message = "欢迎回来，" . htmlspecialchars($_SESSION['full_name'] ?? '收费员') . "！";

    $dashboardModel = new DashboardModel($pdo);
    $today = date('Y-m-d');
    
    // 获取数据
    $today_registration_stats = $dashboardModel->getRegistrationStats($today);
    $today_revenue_stats = $dashboardModel->getRevenueStats($today);

    // 准备要传递给通用视图的数据卡片
    $dashboard_cards = [
        [
            'title' => '今日挂号人次',
            'main_number' => $today_registration_stats['total'] ?? 0,
            'sub_stats' => [
                ['label' => '门诊', 'value' => $today_registration_stats['outpatient'] ?? 0],
                ['label' => '急诊', 'value' => $today_registration_stats['emergency'] ?? 0]
            ]
        ],
        [
            'title' => '今日总收入 (元)',
            'main_number' => number_format($today_revenue_stats['total'] ?? 0, 2),
            'details_class' => 'revenue-details',
            'sub_stats' => [
                ['label' => '挂号费', 'value' => number_format($today_revenue_stats['registration'] ?? 0, 2)],
                ['label' => '药品费', 'value' => number_format($today_revenue_stats['prescription'] ?? 0, 2)],
                ['label' => '检验费', 'value' => number_format($today_revenue_stats['lab_test'] ?? 0, 2)],
                ['label' => '检查费', 'value' => number_format($today_revenue_stats['imaging_exam'] ?? 0, 2)],
                ['label' => '处置费', 'value' => number_format($today_revenue_stats['disposal'] ?? 0, 2)],
            ]
        ]
    ];
    
    // 加载通用仪表盘视图
    require_once __DIR__ . '/../views/dashboard/general_dashboard_view.php';
}

?>
