<?php
// 文件路径: app/controllers/partials/_reception_billing_trait.php
// 描述: 包含患者缴费/退费界面的显示逻辑和单个项目的退费处理功能。
// [已重构] 包含 ReceptionBilling_trait Trait。

trait ReceptionBilling_trait
{
    /**
     * [旧方法] 显示患者缴费界面 (页面刷新方式)。
     */
    public function reception_billing_form(): void 
    {
        $page_title = "患者缴费与退费";
        $search_term = trim($_GET['billing_search_term'] ?? '');
        $patient_info_for_billing = null;
        $all_billable_and_refundable_items = [];
        $appointment_ids_processed = [];

        if (!empty($search_term)) {
            $found_by_outpatient_id = false;
            if (function_exists('getAppointmentByOutpatientId')) {
                $appointment_details = getAppointmentByOutpatientId($this->pdo, $search_term);
                if ($appointment_details && isset($appointment_details['patient_id'])) {
                    $found_by_outpatient_id = true;
                    $patient_id_from_search = (int)$appointment_details['patient_id'];
                    $patient_info_for_billing = getPatientById($this->pdo, $patient_id_from_search);
                    if ($patient_info_for_billing) {
                        $patient_info_for_billing['current_appointment_for_search'] = $appointment_details;
                    }

                    if (function_exists('getPendingBillableItemsForAppointment')) {
                        $items = getPendingBillableItemsForAppointment($this->pdo, $appointment_details['id']);
                        foreach($items as $item){
                            $item['appointment_id_assoc'] = $appointment_details['id'];
                            $item['full_outpatient_id_assoc'] = $appointment_details['full_outpatient_id'];
                            $all_billable_and_refundable_items[] = $item;
                        }
                        $appointment_ids_processed[] = $appointment_details['id'];
                    }
                }
            }

            if (!$found_by_outpatient_id) { 
                $patient_direct_data = null;
                if (function_exists('getPatientByPatientUid')) {
                    $patient_direct_data = getPatientByPatientUid($this->pdo, $search_term);
                }
                if (!$patient_direct_data && function_exists('getPatientByIdCard')) {
                    $patient_direct_data = getPatientByIdCard($this->pdo, $search_term);
                }

                if ($patient_direct_data) {
                    $patient_info_for_billing = $patient_direct_data;
                    $stmt_appts = $this->pdo->prepare("SELECT id, full_outpatient_id, appointment_date FROM appointments WHERE patient_id = :pid AND status NOT IN ('cancelled', 'refunded', 'treatment_completed') ORDER BY appointment_date DESC, created_at DESC");
                    $stmt_appts->execute([':pid' => $patient_direct_data['id']]);
                    $related_appointments = $stmt_appts->fetchAll(PDO::FETCH_ASSOC);

                    if ($related_appointments && function_exists('getPendingBillableItemsForAppointment')) {
                        foreach ($related_appointments as $appt) {
                            $items = getPendingBillableItemsForAppointment($this->pdo, $appt['id']);
                            foreach($items as $item){
                                $item['appointment_id_assoc'] = $appt['id'];
                                $item['full_outpatient_id_assoc'] = $appt['full_outpatient_id'];
                                $item['appointment_date_assoc'] = $appt['appointment_date'];
                                $all_billable_and_refundable_items[] = $item;
                            }
                            $appointment_ids_processed[] = $appt['id'];
                        }
                    }
                }
            }
            
            if (!empty($search_term) && !$patient_info_for_billing) { 
                set_error_message("未找到与 “" . htmlspecialchars($search_term) . "” 相关的患者信息。");
            } elseif ($patient_info_for_billing && empty($all_billable_and_refundable_items)) {
                 set_info_message("患者 “" . htmlspecialchars($patient_info_for_billing['name']) . "” 当前没有待处理的缴费或可退费项目。");
            }
        }

        $pending_items = $all_billable_and_refundable_items; 
        if (count($appointment_ids_processed) === 1) {
            $appointment_id_for_billing = $appointment_ids_processed[0];
        }

        require_once __DIR__ . '/../../views/receptionist/billing_view.php';
    }

    /**
     * [新方法] 处理AJAX的账单信息查询请求。
     */
    public function reception_ajax_search_billing_info(): void 
    {
        header('Content-Type: application/json; charset=utf-8');
        $search_term = trim($_GET['billing_search_term'] ?? '');
        
        $response = [
            'success' => false,
            'message' => '',
            'data' => [
                'patient_info' => null,
                'items_grouped' => []
            ]
        ];

        if (empty($search_term)) {
            $response['message'] = '请输入查询条件。';
            echo json_encode($response);
            exit;
        }

        $patient_info_for_billing = null;
        $all_billable_and_refundable_items = [];
        
        $found_by_outpatient_id = false;
        if (function_exists('getAppointmentByOutpatientId')) {
            $appointment_details = getAppointmentByOutpatientId($this->pdo, $search_term);
            if ($appointment_details && isset($appointment_details['patient_id'])) {
                $found_by_outpatient_id = true;
                $patient_id_from_search = (int)$appointment_details['patient_id'];
                $patient_info_for_billing = getPatientById($this->pdo, $patient_id_from_search);
                if ($patient_info_for_billing) {
                    $patient_info_for_billing['current_appointment_for_search'] = $appointment_details;
                }
                if (function_exists('getPendingBillableItemsForAppointment')) {
                    $items = getPendingBillableItemsForAppointment($this->pdo, $appointment_details['id']);
                    foreach($items as $item){
                        $item['appointment_id_assoc'] = $appointment_details['id'];
                        $item['full_outpatient_id_assoc'] = $appointment_details['full_outpatient_id'];
                        $all_billable_and_refundable_items[] = $item;
                    }
                }
            }
        }
        if (!$found_by_outpatient_id) { 
            $patient_direct_data = getPatientByPatientUid($this->pdo, $search_term) ?: getPatientByIdCard($this->pdo, $search_term);
            if ($patient_direct_data) {
                $patient_info_for_billing = $patient_direct_data;
                $stmt_appts = $this->pdo->prepare("SELECT id, full_outpatient_id, appointment_date FROM appointments WHERE patient_id = :pid AND status NOT IN ('cancelled', 'refunded', 'treatment_completed') ORDER BY appointment_date DESC, created_at DESC");
                $stmt_appts->execute([':pid' => $patient_direct_data['id']]);
                $related_appointments = $stmt_appts->fetchAll(PDO::FETCH_ASSOC);
                if ($related_appointments && function_exists('getPendingBillableItemsForAppointment')) {
                    foreach ($related_appointments as $appt) {
                        $items = getPendingBillableItemsForAppointment($this->pdo, $appt['id']);
                        foreach($items as $item){
                            $item['appointment_id_assoc'] = $appt['id'];
                            $item['full_outpatient_id_assoc'] = $appt['full_outpatient_id'];
                            $item['appointment_date_assoc'] = $appt['appointment_date'];
                            $all_billable_and_refundable_items[] = $item;
                        }
                    }
                }
            }
        }

        if ($patient_info_for_billing) {
            $response['success'] = true;
            $response['data']['patient_info'] = $patient_info_for_billing;
            
            $items_grouped = [];
            foreach ($all_billable_and_refundable_items as $item) {
                $key = $item['appointment_id_assoc'] ?? 'unknown';
                if (!isset($items_grouped[$key])) {
                    $items_grouped[$key] = [
                        'full_outpatient_id' => $item['full_outpatient_id_assoc'] ?? 'N/A',
                        'appointment_date' => $item['appointment_date_assoc'] ?? 'N/A',
                        'appointment_id' => $item['appointment_id_assoc'] ?? null,
                        'items' => []
                    ];
                }
                $items_grouped[$key]['items'][] = $item;
            }
            $response['data']['items_grouped'] = array_values($items_grouped);

            if (empty($all_billable_and_refundable_items)) {
                $response['message'] = '患者 “' . htmlspecialchars($patient_info_for_billing['name']) . '” 当前没有待处理的缴费或可退费项目。';
            }
        } else {
            $response['message'] = "未找到与 “" . htmlspecialchars($search_term) . "” 相关的患者信息。";
        }

        echo json_encode($response);
        exit;
    }

    /**
     * [新方法] 处理AJAX的单个项目退费请求。
     */
    public function reception_ajax_process_item_refund(): void 
    {
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !user_has_role('receptionist')) {
            echo json_encode(['success' => false, 'message' => '非法操作或权限不足。']);
            exit;
        }

        $item_type_to_refund = $_POST['item_type_to_refund'] ?? null;
        $item_id_to_refund = isset($_POST['item_id_to_refund']) && ctype_digit((string)$_POST['item_id_to_refund']) ? (int)$_POST['item_id_to_refund'] : null;
        $refunded_by_user_id = get_current_user_id();

        if (empty($item_type_to_refund) || $item_id_to_refund === null || $refunded_by_user_id === null) {
            echo json_encode(['success' => false, 'message' => '退费请求参数不完整。']);
            exit;
        }

        $refund_result_identifier = false;
        switch ($item_type_to_refund) {
            case 'registration': if (function_exists('processRefundForAppointment')) { if (processRefundForAppointment($this->pdo, $item_id_to_refund, $refunded_by_user_id)) { $appt = getAppointmentDetailsByIdWithPatient($this->pdo, $item_id_to_refund); $refund_result_identifier = "挂号 (门诊号: " . htmlspecialchars($appt['full_outpatient_id'] ?? $item_id_to_refund) . ")"; } } break;
            case 'lab_test': if (function_exists('requestRefundLabTest')) $refund_result_identifier = requestRefundLabTest($this->pdo, $item_id_to_refund, $refunded_by_user_id); break;
            case 'imaging_exam': if (function_exists('requestRefundImagingExam')) $refund_result_identifier = requestRefundImagingExam($this->pdo, $item_id_to_refund, $refunded_by_user_id); break;
            case 'prescription': if (function_exists('requestRefundPrescription')) $refund_result_identifier = requestRefundPrescription($this->pdo, $item_id_to_refund, $refunded_by_user_id); break;
            case 'disposal': if (function_exists('requestRefundDisposalItem')) $refund_result_identifier = requestRefundDisposalItem($this->pdo, $item_id_to_refund, $refunded_by_user_id); break;
            default: echo json_encode(['success' => false, 'message' => "不支持的退费项目类型：" . htmlspecialchars($item_type_to_refund)]); exit;
        }

        if ($refund_result_identifier !== false) {
            echo json_encode(['success' => true, 'message' => htmlspecialchars($refund_result_identifier) . " 退费成功。"]);
        } else {
            $error_message = $_SESSION['error_message'] ?? "项目 (ID: {$item_id_to_refund}) 退费失败，请检查项目状态。";
            unset($_SESSION['error_message']);
            echo json_encode(['success' => false, 'message' => $error_message]);
        }
        exit;
    }

    /**
     * [旧方法] 处理单个收费项目的退费请求 (页面刷新方式)。
     */
    public function reception_process_item_refund_action(): void 
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !user_has_role('receptionist')) {
            set_error_message("非法操作或权限不足。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing');
            exit;
        }
        $item_type_to_refund = $_POST['item_type_to_refund'] ?? null;
        $item_id_to_refund = isset($_POST['item_id_to_refund']) && ctype_digit((string)$_POST['item_id_to_refund']) ? (int)$_POST['item_id_to_refund'] : null;
        $original_search_term = $_POST['original_search_term_for_refund'] ?? '';
        $refunded_by_user_id = get_current_user_id();
        if (empty($item_type_to_refund) || $item_id_to_refund === null || $refunded_by_user_id === null) {
            set_error_message("退费请求参数不完整。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
            exit;
        }
        $refund_result_identifier = false;
        switch ($item_type_to_refund) {
            case 'registration': if (function_exists('processRefundForAppointment')) { if (processRefundForAppointment($this->pdo, $item_id_to_refund, $refunded_by_user_id)) { $appt = getAppointmentDetailsByIdWithPatient($this->pdo, $item_id_to_refund); $refund_result_identifier = "挂号 (门诊号: " . htmlspecialchars($appt['full_outpatient_id'] ?? $item_id_to_refund) . ")"; } } break;
            case 'lab_test': if (function_exists('requestRefundLabTest')) $refund_result_identifier = requestRefundLabTest($this->pdo, $item_id_to_refund, $refunded_by_user_id); break;
            case 'imaging_exam': if (function_exists('requestRefundImagingExam')) $refund_result_identifier = requestRefundImagingExam($this->pdo, $item_id_to_refund, $refunded_by_user_id); break;
            case 'prescription': if (function_exists('requestRefundPrescription')) $refund_result_identifier = requestRefundPrescription($this->pdo, $item_id_to_refund, $refunded_by_user_id); break;
            case 'disposal': if (function_exists('requestRefundDisposalItem')) $refund_result_identifier = requestRefundDisposalItem($this->pdo, $item_id_to_refund, $refunded_by_user_id); break;
            default: set_error_message("不支持的退费项目类型：" . htmlspecialchars($item_type_to_refund)); header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term)); exit;
        }
        if ($refund_result_identifier !== false) {
            set_success_message(htmlspecialchars($refund_result_identifier) . " 退费成功。");
        } else {
            if (!is_message_set('error')) {
                set_error_message("项目 (ID: {$item_id_to_refund}) 退费失败，请检查项目状态。");
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    }
}
