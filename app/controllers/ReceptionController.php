<?php
// 文件路径: app/controllers/ReceptionController.php
// 描述: 挂号收费模块的主控制器 (已重构为使用 Traits)。

// --- 核心依赖加载 ---
require_once __DIR__ . '/../models/Patient.php';
require_once __DIR__ . '/../models/Department.php';
require_once __DIR__ . '/../models/Appointment.php';
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/patient_id_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php';
require_once __DIR__ . '/../helpers/datetime_helper.php';
require_once __DIR__ . '/../models/Dashboard.php';

// --- Trait 文件加载 ---
require_once __DIR__ . '/partials/_reception_registration_trait.php';
require_once __DIR__ . '/partials/_reception_registration_process_trait.php';
require_once __DIR__ . '/partials/_reception_payment_trait.php';
require_once __DIR__ . '/partials/_reception_appointment_management_trait.php';
require_once __DIR__ . '/partials/_reception_billing_trait.php';

class ReceptionController 
{
    // 使用 Traits 将功能模块组合到控制器中
    use ReceptionRegistration_trait;
    use ReceptionRegistrationProcess_trait;
    use ReceptionPayment_trait;
    use ReceptionAppointmentManagement_trait;
    use ReceptionBilling_trait;

    private $pdo;
    private $all_options;

    /**
     * 控制器构造函数
     * @param PDO $pdo 数据库连接对象
     */
    public function __construct(PDO $pdo) 
    {
        $this->pdo = $pdo;

        $options_data_file = __DIR__ . '/../../config/options_data.php';
        if (file_exists($options_data_file)) {
            $this->all_options = require $options_data_file;
        } else {
            error_log("CRITICAL: Options data file not found at " . $options_data_file);
            // 提供一个最小的回退数组，防止程序崩溃
            $this->all_options = [
                'ethnicities' => [], 
                'occupations' => [], 
                'marital_statuses' => [], 
                'genders' => [], 
                'fee_categories' => []
            ];
        }
    }

    /**
     * 为挂号收费员显示仪表盘。
     */
    public function dashboard(): void
    {
        if (!user_has_role('receptionist')) {
            set_error_message("您没有权限访问此页面。");
            header('Location: ' . APP_BASE_URL . 'index.php');
            exit;
        }

        $page_title = "挂号收费工作台";
        $welcome_message = "欢迎回来，" . htmlspecialchars($_SESSION['full_name'] ?? '收费员') . "！";

        $dashboardModel = new DashboardModel($this->pdo);
        $today = date('Y-m-d');
        
        $today_registration_stats = $dashboardModel->getRegistrationStats($today);
        $today_revenue_stats = $dashboardModel->getRevenueStats($today);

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
        
        require_once __DIR__ . '/../views/dashboard/general_dashboard_view.php';
    }
}
