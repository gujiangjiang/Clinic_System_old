<?php
// 文件路径: app/controllers/partials/_doctor_dashboard_trait.php
// 描述: 医生工作站：仪表盘/工作科室/患者列表（自 DoctorController.php 拆分，方法接口保持不变）。

trait DoctorDashboard_trait
{
    /**
     * [关键修改] 医生工作站的统一入口。
     * - 如果未选择科室，则显示科室选择界面。
     * - 如果已选择科室，则显示包含统计数据的工作台仪表盘。
     */
    public function doctor_dashboard_or_select_department(): void {
        $pdo = $this->pdo;
        $doctor_id = get_current_user_id();
        if (!$doctor_id || !user_has_role('doctor')) {
            set_error_message("访问被拒绝或无效的用户角色。");
            header('Location: ' . APP_BASE_URL . 'login.php');
            exit;
        }

        // 检查会话中是否已选择工作科室
        if (isset($_SESSION['current_doctor_department_id'])) {
            $page_title = "医生工作台";
            $welcome_message = "欢迎回来，" . htmlspecialchars($_SESSION['full_name'] ?? '医生') . "！";
        
            $dashboardModel = new DashboardModel($pdo);
            $today = date('Y-m-d');

            // [关键修改] 调用新的、获取医生个人详细数据的方法
            $doctor_stats = $dashboardModel->getDoctorTodayDetailedStats($doctor_id, $today);

            // [关键修改] 构建只包含医生个人数据的卡片
            $dashboard_cards = [
                [
                    'title' => '我今日诊毕人次',
                    'main_number' => $doctor_stats['patients_seen']['total'] ?? 0,
                    'sub_stats' => [
                        ['label' => '门诊', 'value' => $doctor_stats['patients_seen']['outpatient'] ?? 0],
                        ['label' => '急诊', 'value' => $doctor_stats['patients_seen']['emergency'] ?? 0]
                    ]
                ],
                [
                    'title' => '我今日产生费用 (元)',
                    'main_number' => number_format($doctor_stats['revenue']['total'] ?? 0, 2),
                    'details_class' => 'revenue-details',
                    'sub_stats' => [
                        ['label' => '挂号费', 'value' => number_format($doctor_stats['revenue']['registration'] ?? 0, 2)],
                        ['label' => '药品费', 'value' => number_format($doctor_stats['revenue']['prescription'] ?? 0, 2)],
                        ['label' => '检验费', 'value' => number_format($doctor_stats['revenue']['lab_test'] ?? 0, 2)],
                        ['label' => '检查费', 'value' => number_format($doctor_stats['revenue']['imaging_exam'] ?? 0, 2)],
                        ['label' => '处置费', 'value' => number_format($doctor_stats['revenue']['disposal'] ?? 0, 2)],
                    ]
                ]
            ];

            require_once __DIR__ . '/../../views/dashboard/general_dashboard_view.php';
        
        } else {
            // 如果未选择科室，显示科室选择逻辑
            $active_departments = getDoctorActiveDepartments($pdo, $doctor_id);
        
            if (count($active_departments) === 1) {
                // 只有一个科室，自动选择并重定向回仪表盘
                $selected_department = array_shift($active_departments);
                $_SESSION['current_doctor_department_id'] = $selected_department['department_id'];
                $_SESSION['current_doctor_department_name'] = $selected_department['department_name'];
                $dept_details = getDepartmentById($pdo, $selected_department['department_id']);
                $_SESSION['current_doctor_department_type'] = $dept_details['type'] ?? 'outpatient';
                $doctor_user_info = getUserById($pdo, $doctor_id);
                $_SESSION['full_name'] = $doctor_user_info['full_name'] ?? ($_SESSION['username'] ?? '未知用户');
                $_SESSION['title'] = $doctor_user_info['title'] ?? '';
                header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); // 重定向回dashboard
                exit;
            } elseif (count($active_departments) > 1) {
                // 有多个科室，显示选择页面
                $page_title = "选择工作科室";
                $departments_for_selection = $active_departments; 
                require_once __DIR__ . '/../../views/doctor/select_department_view.php';
            } else {
                // 没有可用科室，显示提示页面
                $page_title = "无可用科室";
                set_info_message("您当前未被分配到任何激活的科室，请联系管理员。");
                require_once __DIR__ . '/../../views/doctor/no_department_view.php';
            }
        }
    }

    /**
     * 处理医生选择工作科室的表单提交。
     * (此函数保持与用户提供的v22版本一致，但确保设置科室类型到会话)
     */
    public function doctor_set_working_department(): void {
        $pdo = $this->pdo;
        $doctor_id = get_current_user_id();
        if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
            exit;
        }
        $selected_dept_id = $_POST['selected_department_id'] ?? null;
        if (empty($selected_dept_id) || !ctype_digit((string)$selected_dept_id)) {
            set_error_message("请选择一个有效的科室。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard'); 
            exit;
        }
        $selected_dept_id = (int)$selected_dept_id;
        $is_valid_selection = false;
        $selected_department_name = '';
        $selected_department_type = 'outpatient'; 

        if (function_exists('getDoctorActiveDepartments')) {
            $active_departments = getDoctorActiveDepartments($pdo, $doctor_id);
            foreach ($active_departments as $dept) {
                if ($dept['department_id'] == $selected_dept_id) {
                    $is_valid_selection = true;
                    $selected_department_name = $dept['department_name'];
                    // 获取并存储科室类型
                    $dept_details = getDepartmentById($pdo, $selected_dept_id);
                    $selected_department_type = $dept_details['type'] ?? 'outpatient';
                    break;
                }
            }
        }
        if ($is_valid_selection) {
            $_SESSION['current_doctor_department_id'] = $selected_dept_id;
            $_SESSION['current_doctor_department_name'] = $selected_department_name;
            $_SESSION['current_doctor_department_type'] = $selected_department_type; // 存储科室类型

            $doctor_user_info = null;
            if (function_exists('getUserById')) {
                $doctor_user_info = getUserById($pdo, $doctor_id);
            }
            $_SESSION['full_name'] = $doctor_user_info['full_name'] ?? ($_SESSION['username'] ?? '未知用户');
            $_SESSION['title'] = $doctor_user_info['title'] ?? '';
            set_success_message("已选择工作科室：" . htmlspecialchars($selected_department_name));
            // [关键修改] 选择科室后，重定向到仪表盘而不是患者列表
            header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); 
        } else {
            set_error_message("无效的科室选择或您无权访问该科室。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        }
        exit;
    }

    /**
     * 医生切换工作科室。
     * (此函数保持与用户提供的v22版本一致，但确保清除科室类型)
     */
    public function doctor_switch_department(): void {
        $pdo = $this->pdo;
        unset($_SESSION['current_doctor_department_id']);
        unset($_SESSION['current_doctor_department_name']);
        unset($_SESSION['current_doctor_department_type']); // 确保也清除类型
        set_info_message("请重新选择您的工作科室。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }

    /**
     * 显示当前选定科室的患者列表。
     */
    public function doctor_patient_list(): void {
        $pdo = $this->pdo;
        $doctor_id = get_current_user_id();
        $current_department_id = $_SESSION['current_doctor_department_id'] ?? null;
        $current_department_name = $_SESSION['current_doctor_department_name'] ?? '未指定';
        // 确保从会话中获取当前工作科室的类型，这是视图v6需要的
        $current_working_department_type = $_SESSION['current_doctor_department_type'] ?? 'outpatient'; 


        if (!$doctor_id || get_current_user_role() !== 'doctor' || !$current_department_id) {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
            exit;
        }
        $page_title = "患者列表 (" . htmlspecialchars($current_department_name) . ")";
    
        $patients_awaiting = []; // 视图 patient_list_view.php (v6) 期望这个变量名
        $status_filter_param = $_GET['status_filter'] ?? 'pending'; 
    
        $statuses_to_fetch = [];
        if ($status_filter_param === 'pending') {
            $statuses_to_fetch = ['awaiting_consultation'];
        } elseif ($status_filter_param === 'in_consultation') {
            $statuses_to_fetch = ['in_consultation'];
        } elseif ($status_filter_param === 'completed_today') {
            $statuses_to_fetch = ['consultation_completed', 'treatment_completed'];
        } else { 
            $statuses_to_fetch = ['awaiting_consultation']; 
            $status_filter_param = 'pending'; 
        }
    
        if (function_exists('getTodaysPatientsByDeptAndStatus')) {
            // 调用模型函数。Appointment.php (v30) 中的此函数应返回包含
            // 'appointment_department_name' 和 'appointment_department_type' 的记录。
            $patients_awaiting = getTodaysPatientsByDeptAndStatus($pdo, $current_department_id, $statuses_to_fetch);
        } else { 
            error_log("DoctorController: CRITICAL - getTodaysPatientsByDeptAndStatus 函数未找到。");
            set_error_message("系统错误：无法加载患者列表。"); 
        }
    
        // $current_department_name 和 $current_working_department_type 已从会话获取并会传递给视图
        // $status_filter_param 也会传递给视图用于高亮筛选按钮
        // $patients_awaiting 数组现在应该包含了每个预约的科室名称和类型
    
        require_once __DIR__ . '/../../views/doctor/patient_list_view.php';
    }
}
