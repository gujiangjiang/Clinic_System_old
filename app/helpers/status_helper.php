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
