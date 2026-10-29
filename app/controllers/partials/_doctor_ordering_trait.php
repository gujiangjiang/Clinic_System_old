<?php
// 文件路径: app/controllers/partials/_doctor_ordering_trait.php
// 描述: 医生工作站：开检验/检查/处置/处方（自 DoctorController.php 拆分，方法接口保持不变）。

trait DoctorOrdering_trait
{
    /**
     * 处理开具检验单的请求。
     * [已修改] 将单号生成逻辑移入循环，为每个项目生成独立单号。
     */
    public function doctor_order_lab_test_action(): void {
        $pdo = $this->pdo;
        $doctor_id = get_current_user_id();
        if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
            exit;
        }

        $appointment_id = $_POST['appointment_id_for_order'] ?? null;
        $patient_id = $_POST['patient_id_for_order'] ?? null;
        $medical_record_id = $_POST['medical_record_id_for_order'] ?? null;
        $lab_test_item_ids = $_POST['lab_test_item_ids'] ?? []; 

        if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) {
            set_error_message("无效的预约信息，无法开具检验单。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); 
            exit;
        }
        $appointment_id_for_redirect = (int)$appointment_id; 

        if (empty($patient_id) || !ctype_digit((string)$patient_id) || empty($medical_record_id) || !ctype_digit((string)$medical_record_id) || empty($lab_test_item_ids) || !is_array($lab_test_item_ids)) {
            set_error_message("开具检验单失败：缺少必要信息或未选择项目。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
            exit;
        }
        $patient_id = (int)$patient_id;
        $medical_record_id = (int)$medical_record_id;

        if (!doctor_can_access_appointment($pdo, $appointment_id_for_redirect)) {
            set_error_message("无权为该就诊开具检验单：预约不属于您当前的工作科室。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
            exit;
        }

        $success_count = 0;
        $error_count = 0;
        $success_nos = [];

        $pdo->beginTransaction();
        try {
        foreach ($lab_test_item_ids as $item_id_str) {
            $item_id = (int)$item_id_str;
            if ($item_id <= 0) continue;

            // [修复] 单号生成逻辑移入循环内部
            $date_prefix = date('ymd');
            $type_prefix = '01'; // 01 代表检验
            $full_prefix = $date_prefix . $type_prefix;
            $new_order_no = generateDailySequentialNumber($pdo, $full_prefix);

            $item_details = null;
            if(function_exists('getLabTestItemById')) $item_details = getLabTestItemById($pdo, $item_id);
        
            if (!$item_details || !isset($item_details['price'])) {
                $error_count++; continue;
            }
            $orderData = [
                'order_no' => $new_order_no,
                'medical_record_id' => $medical_record_id,
                'appointment_id' => $appointment_id_for_redirect,
                'patient_id' => $patient_id,
                'lab_test_item_id' => $item_id,
                'price_at_order' => (float)$item_details['price'],
                'ordered_by_doctor_id' => $doctor_id,
            ];

            if (function_exists('createOrderedLabTest') && createOrderedLabTest($pdo, $orderData)) {
                $success_count++;
                $success_nos[] = $new_order_no;
            } else {
                $error_count++;
            }
        }
            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log("开具检验单失败 (Appointment ID: {$appointment_id_for_redirect}): " . $e->getMessage());
            $success_count = 0; $success_nos = []; $error_count = 0;
            set_error_message("开具检验单失败：" . htmlspecialchars($e->getMessage()));
        }

        if ($success_count > 0) {
            set_success_message("成功开具 " . $success_count . " 项检验。申请单号: " . implode(', ', $success_nos));
        }
        if ($error_count > 0) {
            $existing_error = $_SESSION['error_message'] ?? '';
            set_error_message(trim($existing_error . " 有 " . $error_count . " 项检验开具失败，请检查。"));
        }

        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }

    /**
     * 处理开具检查单的请求。
     * [已修改] 将单号生成逻辑移入循环，为每个项目生成独立单号。
     */
    public function doctor_order_imaging_exam_action(): void {
        $pdo = $this->pdo;
        $doctor_id = get_current_user_id();
        if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
            exit;
        }

        $appointment_id = $_POST['appointment_id_for_order'] ?? null;
        $patient_id = $_POST['patient_id_for_order'] ?? null;
        $medical_record_id = $_POST['medical_record_id_for_order'] ?? null;
        $imaging_exam_item_ids = $_POST['imaging_exam_item_ids'] ?? [];

        if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); exit;
        }
        $appointment_id_for_redirect = (int)$appointment_id;

        if (empty($patient_id) || !ctype_digit((string)$patient_id) || empty($medical_record_id) || !ctype_digit((string)$medical_record_id) || empty($imaging_exam_item_ids) || !is_array($imaging_exam_item_ids)) {
            set_error_message("开具检查单失败：缺少必要信息或未选择项目。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
            exit;
        }
        $patient_id = (int)$patient_id;
        $medical_record_id = (int)$medical_record_id;

        if (!doctor_can_access_appointment($pdo, $appointment_id_for_redirect)) {
            set_error_message("无权为该就诊开具检查单：预约不属于您当前的工作科室。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
            exit;
        }
    
        $success_count = 0;
        $error_count = 0;
        $success_nos = [];

        $pdo->beginTransaction();
        try {
        foreach ($imaging_exam_item_ids as $item_id_str) {
            $item_id = (int)$item_id_str;
            if ($item_id <= 0) continue;

            // [修复] 单号生成逻辑移入循环内部
            $date_prefix = date('ymd');
            $type_prefix = '02'; // 02 代表检查
            $full_prefix = $date_prefix . $type_prefix;
            $new_order_no = generateDailySequentialNumber($pdo, $full_prefix);

            $item_details = null;
            if(function_exists('getImagingExamItemById')) $item_details = getImagingExamItemById($pdo, $item_id);

            if (!$item_details || !isset($item_details['price'])) {
                $error_count++; continue;
            }
            $orderData = [
                'order_no' => $new_order_no,
                'medical_record_id' => $medical_record_id,
                'appointment_id' => $appointment_id_for_redirect,
                'patient_id' => $patient_id,
                'imaging_exam_item_id' => $item_id,
                'price_at_order' => (float)$item_details['price'],
                'ordered_by_doctor_id' => $doctor_id,
            ];
            if (function_exists('createOrderedImagingExam') && createOrderedImagingExam($pdo, $orderData)) {
                $success_count++;
                $success_nos[] = $new_order_no;
            } else {
                $error_count++;
            }
        }
            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log("开具检查单失败 (Appointment ID: {$appointment_id_for_redirect}): " . $e->getMessage());
            $success_count = 0; $success_nos = []; $error_count = 0;
            set_error_message("开具检查单失败：" . htmlspecialchars($e->getMessage()));
        }
    
        if ($success_count > 0) {
            set_success_message("成功开具 " . $success_count . " 项检查。申请单号: " . implode(', ', $success_nos));
        }
        if ($error_count > 0) {
            $existing_error = $_SESSION['error_message'] ?? '';
            set_error_message(trim($existing_error . " 有 " . $error_count . " 项检查开具失败，请检查。"));
        }

        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }

    /**
     * 处理开具处置项目的请求。
     * [已修改] 将单号生成逻辑移入循环，为每个项目生成独立单号。
     */
    public function doctor_order_disposal_item_action(): void {
        $pdo = $this->pdo;
        $doctor_id = get_current_user_id();
        if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
            exit;
        }

        $appointment_id = $_POST['appointment_id_for_order'] ?? null;
        $patient_id = $_POST['patient_id_for_order'] ?? null;
        $medical_record_id = $_POST['medical_record_id_for_order'] ?? null;
        $disposal_orders_data = $_POST['disposal_orders'] ?? []; 

        if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); exit;
        }
        $appointment_id_for_redirect = (int)$appointment_id; 

        if (empty($patient_id) || !ctype_digit((string)$patient_id) || empty($medical_record_id) || !ctype_digit((string)$medical_record_id) || empty($disposal_orders_data) || !is_array($disposal_orders_data)) {
            set_error_message("开具处置项目失败：缺少必要信息或未选择项目。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
            exit;
        }
        $patient_id = (int)$patient_id;
        $medical_record_id = (int)$medical_record_id;

        if (!doctor_can_access_appointment($pdo, $appointment_id_for_redirect)) {
            set_error_message("无权为该就诊开具处置项目：预约不属于您当前的工作科室。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
            exit;
        }

        $success_count = 0;
        $error_count = 0;
        $error_messages = [];
        $success_nos = [];

        $pdo->beginTransaction();
        try {
        foreach ($disposal_orders_data as $order_data) {
            $item_id = $order_data['item_id'] ?? null;
            $quantity = $order_data['quantity'] ?? 1;
            $notes = trim($order_data['notes'] ?? '');

            if (empty($item_id) || !ctype_digit((string)$item_id) || !ctype_digit((string)$quantity) || (int)$quantity <= 0) {
                $error_count++; $error_messages[] = "项目ID无效或数量不正确。"; continue;
            }
            $item_id = (int)$item_id;
            $quantity = (int)$quantity;

            // [修复] 单号生成逻辑移入循环内部
            $date_prefix = date('ymd');
            $type_prefix = '03'; // 03 代表处置
            $full_prefix = $date_prefix . $type_prefix;
            $new_order_no = generateDailySequentialNumber($pdo, $full_prefix);

            $disposal_item_details = getDisposalItemById($pdo, $item_id);
            if (!$disposal_item_details || !isset($disposal_item_details['price'])) {
                $error_count++; $error_messages[] = "无法获取处置项目详情。"; continue;
            }

            $data_to_create = [
                'order_no' => $new_order_no,
                'medical_record_id' => $medical_record_id, 'appointment_id' => $appointment_id_for_redirect,
                'patient_id' => $patient_id, 'disposal_item_id' => $item_id,
                'price_at_order' => (float)$disposal_item_details['price'], 'quantity' => $quantity,
                'notes' => $notes, 'ordered_by_doctor_id' => $doctor_id,
            ];

            if (function_exists('createOrderedDisposalItem') && createOrderedDisposalItem($pdo, $data_to_create)) {
                $success_count++;
                $success_nos[] = $new_order_no;
            } else {
                $error_count++;
                $error_messages[] = "开具处置项目 '" . htmlspecialchars($disposal_item_details['name']) . "' 失败。";
            }
        }
            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log("开具处置项目失败 (Appointment ID: {$appointment_id_for_redirect}): " . $e->getMessage());
            $success_count = 0; $success_nos = []; $error_count = 0; $error_messages = [];
            set_error_message("开具处置项目失败：" . htmlspecialchars($e->getMessage()));
        }

        if ($success_count > 0) {
            set_success_message("成功开具 " . $success_count . " 项处置。申请单号: " . implode(', ', $success_nos));
        }
        if ($error_count > 0) {
            $existing_error = $_SESSION['error_message'] ?? '';
            set_error_message(trim($existing_error . " 有 " . $error_count . " 项处置开具失败：" . implode(" ", $error_messages)));
        }

        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }

    /**
     * 处理开具处方的请求。
     */
    public function doctor_order_prescription_action(): void {
        $pdo = $this->pdo;
        $doctor_id = get_current_user_id();
        if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
            exit;
        }

        $appointment_id = $_POST['appointment_id_for_order'] ?? null;
        $patient_id = $_POST['patient_id_for_order'] ?? null;
        $medical_record_id = $_POST['medical_record_id_for_order'] ?? null;
        $prescription_items_data = $_POST['prescription_items'] ?? [];
        $prescription_notes = trim($_POST['prescription_main_notes'] ?? '');

        if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) {
            set_error_message("无效的预约信息，无法开具处方。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
            exit;
        }
        $appointment_id_for_redirect = (int)$appointment_id;

        if (empty($patient_id) || !ctype_digit((string)$patient_id) || empty($medical_record_id) || !ctype_digit((string)$medical_record_id) || empty($prescription_items_data) || !is_array($prescription_items_data)) {
            set_error_message("开具处方失败：缺少必要信息或未选择药品。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
            exit;
        }
        $patient_id = (int)$patient_id;
        $medical_record_id = (int)$medical_record_id;

        if (!doctor_can_access_appointment($pdo, $appointment_id_for_redirect)) {
            set_error_message("无权为该就诊开具处方：预约不属于您当前的工作科室。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
            exit;
        }

        $prescriptionData = [
            'medical_record_id' => $medical_record_id,
            'appointment_id' => $appointment_id_for_redirect,
            'patient_id' => $patient_id,
            'doctor_id' => $doctor_id,
            'prescription_text' => $prescription_notes
        ];
        $validDetailsData = [];
        foreach ($prescription_items_data as $item) {
            if (!empty($item['drug_id']) && !empty($item['quantity']) && (int)$item['quantity'] > 0) {
                $validDetailsData[] = [
                    'drug_id' => (int)$item['drug_id'],
                    'quantity' => (int)$item['quantity'],
                    'dosage' => trim($item['dosage'] ?? ''),
                    'frequency' => trim($item['frequency'] ?? ''),
                    'route' => trim($item['route'] ?? ''),
                    'notes' => trim($item['notes'] ?? '')
                ];
            }
        }
        if (empty($validDetailsData)) {
            set_error_message("开具处方失败：未填写有效的药品明细。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
            exit;
        }

        if (function_exists('createPrescriptionWithDetails')) {
            // [修改] createPrescriptionWithDetails现在返回一个数组
            $result = createPrescriptionWithDetails($pdo, $prescriptionData, $validDetailsData);
        
            if ($result && is_array($result) && isset($result['id']) && isset($result['no'])) {
                $prescriptionId = $result['id'];
                $prescriptionNo = $result['no'];
            
                // [修改] 使用新的处方号更新成功消息
                set_success_message("处方 (处方号: " . htmlspecialchars($prescriptionNo) . ") 开具成功！药品库存已更新。");
            
                // 用于自动打印的ID仍然是内部主键ID
                $_SESSION['auto_print_prescription_id'] = $prescriptionId; 
            } else {
                if (isset($_SESSION['prescription_error_specific'])) {
                    set_error_message($_SESSION['prescription_error_specific']);
                    unset($_SESSION['prescription_error_specific']);
                } else {
                    set_error_message("开具处方失败，请检查药品信息或联系管理员。");
                }
            }
        } else {
            set_error_message("系统错误：处方功能不可用。");
            error_log("DoctorController: CRITICAL - createPrescriptionWithDetails 函数未找到。");
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }
}
