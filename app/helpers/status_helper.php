<?php
// 文件路径: app/helpers/status_helper.php
// 描述: 提供全应用统一的状态和选项映射

class StatusHelper {

    private static $options_data = null;

    /**
     * 加载config/options_data.php中的数据
     */
    private static function load_options() {
        if (self::$options_data === null) {
            // 假设此helper文件位于 app/helpers/ 目录下
            $options_file = __DIR__ . '/../../config/options_data.php';
            if (file_exists($options_file)) {
                self::$options_data = require $options_file;
            } else {
                self::$options_data = []; // 文件不存在则返回空数组
            }
        }
    }
    
    /**
     * [新增] 获取页面标题映射数组
     * @return array
     */
    public static function get_page_title_map() {
        return [
            'dashboard' => '仪表盘',
            // 管理员
            'admin_dashboard' => '管理员仪表盘',
            'admin_users' => '用户管理',
            'admin_add_user' => '添加新用户',
            'admin_edit_user' => '编辑用户',
            'admin_change_admin_password' => '修改管理员密码',
            'admin_departments' => '科室管理',
            'admin_add_department' => '添加新科室',
            'admin_edit_department' => '编辑科室',
            'admin_items_dashboard' => '项目与药品设置',
            'admin_system_settings' => '系统设置',
            'admin_lab_test_items' => '检验项目管理',
            'admin_imaging_exam_items' => '检查项目管理',
            'admin_drugs' => '药品信息管理',
            'admin_disposal_items' => '处置项目管理',
            // 前台
            'reception_register' => '患者挂号登记',
            'reception_appointments' => '挂号记录管理',
            'reception_billing' => '患者缴费与退费',
            // 医生
            'doctor_dashboard' => '医生工作站',
            'doctor_patient_list' => '患者列表',
            'doctor_consultation' => '患者就诊',
            'doctor_switch_department' => '切换科室',
            'doctor_show_transfer_form' => '患者转科',
            // 检验科
            'lab_technician_workstation' => '检验工作台',
            'lab_technician_enter_result' => '录入检验结果',
            // 影像科
            'imaging_technician_workstation' => '影像工作台',
            'imaging_technician_enter_report' => '录入检查报告',
            // 药房
            'pharmacist_workstation' => '药房工作台',
            'pharmacist_dispense_form' => '处方发药',
            // 护士
            'nurse_workstation' => '护士工作站',
            'nurse_patient_record' => '患者护理记录',
        ];
    }

    /**
     * 获取性别映射
     * @return array
     */
    public static function get_gender_map() {
        self::load_options();
        return self::$options_data['genders'] ?? [];
    }
    
    /**
     * 获取婚姻状况映射数组
     * @return array
     */
    public static function get_marital_status_map() {
        self::load_options();
        return self::$options_data['marital_statuses'] ?? [];
    }

    /**
     * 获取科室类型映射
     * @return array
     */
    public static function get_pepartment_type_map() {
        return [
            'outpatient' => '门诊',
            'emergency' => '急诊',
        ];
    }

    /**
     * 获取支付状态映射
     * @return array
     */
    public static function get_payment_status_map() {
        return [
            'pending' => '待支付',
            'paid' => '已支付',
            'refund_requested' => '退费申请中',
            'refunded' => '已退费',
            'not_applicable' => '不适用'
        ];
    }

    /**
     * 获取收费项目类型映射
     * @return array
     */
    public static function get_item_type_map() {
        return [
            'registration' => '挂号费',
            'lab_test' => '检验费',
            'imaging_exam' => '检查费',
            'prescription' => '药品费',
            'disposal' => '处置费'
        ];
    }
    
    /**
     * 获取统一且全面的工作流状态映射
     * @return array
     */
    public static function get_workflow_status_map() {
        return [
            // 通用状态
            'pending_payment' => '等待缴费',
            'awaiting_consultation' => '等待就诊',
            'in_consultation' => '就诊中',
            'consultation_completed' => '就诊完毕',
            'treatment_completed' => '治疗完毕',
            'cancelled' => '已取消',
            'refund_requested' => '退费申请中',
            'refunded' => '已退费',
            'pending' => '待支付',
            'completed' => '已完成',
            
            // 检验
            'awaiting_sample' => '待采样',
            'sampled' => '已采样',
            'processing' => '处理中',

            // 检查
            'awaiting_exam' => '待检查',
            
            // 药房
            'pending_pharmacy' => '待发药',
            'dispensed' => '已发药',
            
            // 处置/护理
            'awaiting_execution' => '待执行',
            'administered' => '已执行',
            'pending_nursing' => '待执行', // 'awaiting_execution'的别名
        ];
    }

    /**
     * 获取所有预定义的患者列表状态筛选器
     * @return array
     */
    private static function get_all_status_filters() {
        return [
            // 医生站筛选条件
            'doctor' => [
                'pending' => '未诊患者', 
                'in_consultation' => '就诊中',
                'completed_today' => '今日已诊', 
            ],

            // 检验科筛选条件
            'lab' => [
                'awaiting_sample' => '等待采样',
                'sampled_and_processing' => '检验中',
                'completed' => '今日已完成',
            ],

            // 影像科（检查）筛选条件
            'imaging' => [
                'awaiting_exam' => '等待检查',
                'processing' => '检查中',
                'completed' => '今日已完成', 
            ],

            // 药房筛选条件
            'pharmacist' => [
                'pending_dispense' => '等待发药',
                'dispensed_today' => '今日已发药',
            ],
        ];
    }

    /**
     * 获取指定分组的患者列表状态筛选器映射
     * @param string|null $groupKey 要获取的分组键名 (e.g., 'doctor', 'lab', 'pharmacy')。如果为null，则返回所有分组。
     * @return array
     */
    public static function get_status_filters_map($groupKey = null) {
        $allFilters = self::get_all_status_filters();
        
        if ($groupKey === null) {
            // 如果没有指定分组，返回所有分组
            return $allFilters;
        }

        // 如果指定了分组，只返回对应的子数组
        return $allFilters[$groupKey] ?? []; // 使用 null coalescing operator 避免未定义键名的错误
    }
}
