<?php
// 文件路径: app/controllers/partials/_reception_registration_process_trait.php
// 描述: 包含处理患者登记和创建新挂号记录的核心逻辑。
// [已重构] 包含 ReceptionRegistrationProcess_trait Trait。

trait ReceptionRegistrationProcess_trait
{
    /**
     * [私有辅助函数] 执行挂号的核心业务逻辑。
     * @param array $postData 从表单提交的原始数据。
     * @return array 包含操作结果的数组 ['success' => bool, 'message' => string, 'data' => array|null]
     */
    private function _internal_process_registration(array $postData): array
    {
        // 从POST请求中获取表单数据
        $patient_id = !empty($postData['patient_id']) ? (int)$postData['patient_id'] : null;
        $id_card_number_input = trim($postData['id_card_number'] ?? '');
        $name = trim($postData['name'] ?? '');
        $date_of_birth_input = trim($postData['date_of_birth'] ?? ''); 
        $gender_input = $postData['gender'] ?? '';
        $department_id_to_register = !empty($postData['department_id_to_register']) ? (int)$postData['department_id_to_register'] : null;
        $ethnicity = trim($postData['ethnicity'] ?? '') ?: null; 
        $occupation = trim($postData['occupation'] ?? '') ?: null; 
        $fee_category = trim($postData['fee_category'] ?? '') ?: null; 

        // 基础字段验证
        if (empty($name) || empty($date_of_birth_input) || empty($gender_input) || empty($fee_category) || $department_id_to_register === null) {
            return ['success' => false, 'message' => "患者姓名、出生日期、性别、费用类别和挂号科室为必填项。", 'data' => null];
        }
        
        $final_date_of_birth = null;
        $final_gender = $gender_input; 

        // 处理身份证号和出生日期、性别
        if (!empty($id_card_number_input)) {
            if (isValidChineseIdCard($id_card_number_input)) {
                if (function_exists('getBirthDateFromIdCard')) $final_date_of_birth = getBirthDateFromIdCard($id_card_number_input);
                if (function_exists('getGenderFromIdCard')) $final_gender = getGenderFromIdCard($id_card_number_input);
            } else {
                return ['success' => false, 'message' => "输入的身份证号码格式或校验位不正确。", 'data' => null];
            }
        } else {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_of_birth_input)) {
                return ['success' => false, 'message' => "出生日期格式无效，应为YYYY-MM-DD。", 'data' => null];
            }
            $final_date_of_birth = $date_of_birth_input;
        }
        
        if (empty($final_date_of_birth)) {
            return ['success' => false, 'message' => "未能确定有效的出生日期。", 'data' => null];
        }

        // 对象校验：当表单携带 patient_id 时，确认该患者存在且与输入身份证号匹配，
        // 防止构造请求覆盖其他患者的档案资料
        if ($patient_id) {
            $existing_patient_for_check = getPatientById($this->pdo, $patient_id);
            if (!$existing_patient_for_check) {
                return ['success' => false, 'message' => "指定的患者记录不存在，请重新查询后再挂号。", 'data' => null];
            }
            if (!empty($id_card_number_input)
                && !empty($existing_patient_for_check['id_card_number'])
                && trim((string)$existing_patient_for_check['id_card_number']) !== $id_card_number_input) {
                return ['success' => false, 'message' => "患者信息与身份证号不匹配，请重新查询后再挂号。", 'data' => null];
            }
        }

        // 获取科室信息
        $selected_department_info = getDepartmentById($this->pdo, $department_id_to_register);
        if (!$selected_department_info) {
            return ['success' => false, 'message' => "无法获取所选科室的详细信息。", 'data' => null];
        }
        
        $department_registration_fee = (float)$selected_department_info['registration_fee'];
        $initial_department_name_for_appt = $selected_department_info['name'];
        $initial_department_type_for_appt = $selected_department_info['type'];

        if ($initial_department_type_for_appt === 'outpatient' && empty($id_card_number_input)) {
            return ['success' => false, 'message' => "挂号门诊科室，患者身份证号码为必填项。", 'data' => null];
        }
        if (empty($id_card_number_input)) $fee_category = '自费';

        // 准备患者数据
        $patientData = [
            'id_card_number' => $id_card_number_input ?: null, 'name' => $name, 'date_of_birth' => $final_date_of_birth,
            'gender' => $final_gender, 'ethnicity' => $ethnicity, 'fee_category' => $fee_category, 
            'address' => trim($postData['address'] ?? '') ?: null, 'marital_status' => !empty(trim($postData['marital_status'] ?? '')) ? trim($postData['marital_status']) : null, 
            'phone_number' => trim($postData['phone_number'] ?? '') ?: null, 'occupation' => $occupation, 
            'work_unit' => trim($postData['work_unit'] ?? '') ?: null,
        ];

        $this->pdo->beginTransaction();
        try {
            // 重复挂号检测（置于事务内，缩小「检查-落地」并发窗口）
            $patient_id_for_check = $patient_id ?: (getPatientByIdCard($this->pdo, $id_card_number_input)['id'] ?? null);
            if ($patient_id_for_check && checkExistingAppointmentToday($this->pdo, null, $patient_id_for_check, $department_id_to_register, date('Y-m-d'))) {
                $this->pdo->rollBack();
                return ['success' => false, 'message' => "该患者今日已在此科室有有效挂号记录，请勿重复挂号。", 'data' => null];
            }

            $current_patient_uid = null;
            if ($patient_id) { 
                updatePatient($this->pdo, $patient_id, $patientData);
                $current_patient_uid = getPatientById($this->pdo, $patient_id)['patient_uid'] ?? null;
                $this->pdo->prepare("UPDATE patients SET last_visit_date = CURRENT_TIMESTAMP WHERE id = ?")->execute([$patient_id]);
            } else {
                $existing_patient = !empty($id_card_number_input) ? getPatientByIdCard($this->pdo, $id_card_number_input) : null;
                if ($existing_patient) {
                    $patient_id = $existing_patient['id'];
                    $current_patient_uid = $existing_patient['patient_uid'] ?? null; 
                    updatePatient($this->pdo, $patient_id, $patientData);
                } else {
                    $patient_id = (int)createPatient($this->pdo, $patientData);
                    if (!$patient_id) throw new Exception("创建新患者失败。");
                    $current_patient_uid = getPatientById($this->pdo, $patient_id)['patient_uid'] ?? null;
                }
            }

            $appointmentData = [
                'patient_id' => $patient_id, 'department_id' => $department_id_to_register,
                'registered_by_user_id' => get_current_user_id() ?? 0, 'registration_fee' => $department_registration_fee,
                'initial_department_name' => $initial_department_name_for_appt, 'initial_department_type' => $initial_department_type_for_appt
            ];
            $new_appointment_details = createAppointment($this->pdo, $appointmentData); 

            if ($new_appointment_details) {
                $this->pdo->commit();
                $success_msg = "患者 " . htmlspecialchars($name) . " 挂号成功！门诊号: " . htmlspecialchars($new_appointment_details['full_outpatient_id']) . "。请提示患者缴费。";
                return [
                    'success' => true,
                    'message' => $success_msg,
                    'data' => [
                        'appointment_id' => $new_appointment_details['id'],
                        'patient_name' => $name,
                        'outpatient_id' => $new_appointment_details['full_outpatient_id'],
                        'patient_uid' => $current_patient_uid, 
                        'registration_fee' => $department_registration_fee,
                        'department_visit_sequence' => $new_appointment_details['department_visit_sequence'] ?? null
                    ]
                ];
            } else {
                throw new Exception("创建挂号记录失败。");
            }
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log("挂号处理失败: " . $e->getMessage());
            return ['success' => false, 'message' => "挂号处理失败：" . $e->getMessage(), 'data' => null];
        }
    }

    /**
     * [旧方法] 处理页面刷新的挂号请求。
     */
    public function reception_process_registration(): void 
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
            exit;
        }
        $_SESSION['form_input_data'] = $_POST;
        $result = $this->_internal_process_registration($_POST);
        if ($result['success']) {
            set_success_message($result['message']);
            $_SESSION['appointment_for_payment_confirmation'] = $result['data'];
            unset($_SESSION['form_input_data']);
        } else {
            set_error_message($result['message']);
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }

    /**
     * [新方法] 处理AJAX的挂号请求。
     */
    public function reception_ajax_process_registration(): void 
    {
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => '无效的请求方式。']);
            exit;
        }
        $result = $this->_internal_process_registration($_POST);
        echo json_encode($result);
        exit;
    }
}
