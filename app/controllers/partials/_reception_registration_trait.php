<?php
// 文件路径: app/controllers/partials/_reception_registration_trait.php
// 描述: 包含患者挂号表单显示和患者信息查询的功能。
// [已重构] 包含 ReceptionRegistration_trait Trait。

trait ReceptionRegistration_trait 
{
    /**
     * 显示挂号收费主页面 (患者登记表单)。
     * 此方法准备并传递视图所需的数据。
     */
    public function reception_register_form(): void 
    {
        $page_title = "患者挂号登记";
        
        $departments = getAllDepartments($this->pdo, true);
        
        $page_data_for_view = [
            'departments' => $departments, 
            'page_title' => $page_title,
            'ethnicities' => $this->all_options['ethnicities'] ?? [],
            'occupations' => $this->all_options['occupations'] ?? [],
            'marital_statuses_options' => $this->all_options['marital_statuses'] ?? [],
            'gender_options' => $this->all_options['genders'] ?? [],
            'fee_categories' => $this->all_options['fee_categories'] ?? []
        ];

        extract($page_data_for_view);

        require_once __DIR__ . '/../../views/receptionist/register_view.php';
    }

    /**
     * [旧方法] 处理通过页面刷新方式查询患者信息的请求。
     */
    public function reception_search_patient_action(): void 
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_card_number_search'])) {
            $id_card_number = trim($_POST['id_card_number_search']);
            
            unset($_SESSION['searched_patient_data'], $_SESSION['id_card_to_autofill_on_new'], $_SESSION['patient_search_message'], $_SESSION['form_input_data']);

            if (empty($id_card_number)) {
                set_error_message('请输入身份证号码进行查询。');
            } elseif (function_exists('isValidChineseIdCard') && !isValidChineseIdCard($id_card_number)) {
                set_error_message('输入的身份证号码格式或校验位不正确。');
            } else {
                $patient = getPatientByIdCard($this->pdo, $id_card_number);
                if ($patient) {
                    $_SESSION['searched_patient_data'] = $patient; 
                    set_info_message('已找到患者信息，请核对并继续挂号。');
                } else {
                    set_info_message('未找到该身份证对应的患者信息，请为新患者登记。');
                    $_SESSION['id_card_to_autofill_on_new'] = $id_card_number; 
                }
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }

    /**
     * [新方法] 处理通过AJAX查询患者信息的请求。
     */
    public function reception_ajax_search_patient(): void 
    {
        header('Content-Type: application/json; charset=utf-8');

        $id_card_number = trim($_GET['id_card_number'] ?? '');
        $response = ['status' => 'error', 'message' => '', 'data' => null];

        if (empty($id_card_number)) {
            $response['message'] = '请输入身份证号码进行查询。';
        } elseif (function_exists('isValidChineseIdCard') && !isValidChineseIdCard($id_card_number)) {
            $response['message'] = '输入的身份证号码格式或校验位不正确。';
        } else {
            try {
                $patient = getPatientByIdCard($this->pdo, $id_card_number);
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
        }

        echo json_encode($response);
        exit;
    }
}
