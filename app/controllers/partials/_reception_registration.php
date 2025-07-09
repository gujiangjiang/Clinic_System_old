<?php
// 文件路径: app/controllers/partials/_reception_registration.php
// 描述: 包含患者挂号表单显示和患者信息查询的功能。

// 修复: 明确包含 message_helper.php 以确保 set_success_message 等函数可用。
require_once __DIR__ . '/../../helpers/message_helper.php';

/**
 * 显示挂号收费主页面 (患者登记表单)。
 * 此函数准备并传递视图所需的数据。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_register_form(PDO $pdo): void {
    global $all_options; // 使用在主控制器文件中加载的全局选项数据

    $page_title = "患者挂号登记"; // 页面标题
    
    $departments = []; // 初始化科室列表数组
    if (function_exists('getAllDepartments')) {
        // 获取所有激活的科室及其类型，用于科室选择下拉框
        $departments = getAllDepartments($pdo, true); 
    } else { 
        // 如果获取科室的函数不存在，设置错误消息并记录日志
        set_error_message("无法加载科室列表，请联系管理员。");
        error_log("ReceptionController: getAllDepartments 函数未找到。");
    }
    
    // 从 $all_options 中提取各个下拉框所需的选项数据
    $ethnicities = $all_options['ethnicities'] ?? [];
    $occupations = $all_options['occupations'] ?? [];
    $marital_statuses = $all_options['marital_statuses'] ?? []; 
    $genders = $all_options['genders'] ?? [];                 
    $fee_categories = $all_options['fee_categories'] ?? []; 
    
    // 准备传递给视图的数据数组
    $page_data_for_view = [
        'departments' => $departments, 
        'page_title' => $page_title,
        'ethnicities' => $ethnicities, 
        'occupations' => $occupations, 
        'marital_statuses_options' => $marital_statuses, // 为避免与表单值变量冲突，重命名
        'gender_options' => $genders,                   // 同上
        'fee_categories' => $fee_categories 
    ];

    extract($page_data_for_view); // 将数组键名转换为变量，供视图使用

    require_once __DIR__ . '/../../views/receptionist/register_view.php'; // 加载视图文件
}

/**
 * [旧方法] 处理通过页面刷新方式查询患者信息的请求。
 * 此方法将被新的AJAX方法取代，但暂时保留以供参考。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_search_patient_action(PDO $pdo): void {
    // 仅处理POST请求，并检查是否提交了身份证号搜索字段
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_card_number_search'])) {
        $id_card_number = trim($_POST['id_card_number_search']); // 获取并清理身份证号
        
        // 清理可能存在的旧的会话数据
        unset($_SESSION['searched_patient_data']);
        unset($_SESSION['id_card_to_autofill_on_new']);
        unset($_SESSION['patient_search_message']);
        unset($_SESSION['form_input_data']); 

        if (empty($id_card_number)) {
            set_error_message('请输入身份证号码进行查询。');
        } elseif (function_exists('isValidChineseIdCard') && !isValidChineseIdCard($id_card_number)) {
            set_error_message('输入的身份证号码格式或校验位不正确。');
        } else {
            $patient = getPatientByIdCard($pdo, $id_card_number);
            if ($patient) {
                $_SESSION['searched_patient_data'] = $patient; 
                set_info_message('已找到患者信息，请核对并继续挂号。');
            } else {
                set_info_message('未找到该身份证对应的患者信息，请为新患者登记。');
                $_SESSION['id_card_to_autofill_on_new'] = $id_card_number; 
            }
        }
    }
    // 操作完成后重定向回挂号登记页面
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
    exit;
}

/**
 * [新方法] 处理通过AJAX查询患者信息的请求。
 * 此函数不进行页面跳转，而是直接返回JSON格式的数据。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_ajax_search_patient(PDO $pdo): void {
    // 设置响应头为JSON
    header('Content-Type: application/json; charset=utf-8');

    $id_card_number = trim($_GET['id_card_number'] ?? '');
    $response = [
        'status' => 'error',
        'message' => '',
        'data' => null
    ];

    if (empty($id_card_number)) {
        $response['message'] = '请输入身份证号码进行查询。';
        echo json_encode($response);
        exit;
    }

    if (function_exists('isValidChineseIdCard') && !isValidChineseIdCard($id_card_number)) {
        $response['message'] = '输入的身份证号码格式或校验位不正确。';
        echo json_encode($response);
        exit;
    }

    try {
        $patient = getPatientByIdCard($pdo, $id_card_number);
        if ($patient) {
            $response['status'] = 'found';
            $response['message'] = '已找到患者信息，请核对。';
            $response['data'] = $patient;
        } else {
            $response['status'] = 'not_found';
            $response['message'] = '未找到该身份证对应的患者信息，请为新患者登记。';
        }
    } catch (PDOException $e) {
        error_log("AJAX查询患者失败: " . $e->getMessage());
        $response['message'] = '数据库查询时发生错误，请稍后重试。';
    }

    echo json_encode($response);
    exit;
}
