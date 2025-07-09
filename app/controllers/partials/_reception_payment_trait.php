<?php
// 文件路径: app/controllers/partials/_reception_payment_trait.php
// 描述: 包含挂号缴费确认和项目批量缴费的功能。
// [已重构] 包含 ReceptionPayment_trait Trait。

trait ReceptionPayment_trait
{
    /**
     * [旧方法] 确认患者的初始挂号费已缴费 (页面刷新方式)。
     */
    public function reception_confirm_payment_action(): void 
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_for_payment'])) {
            $appointment_id = (int)$_POST['appointment_id_for_payment'];
            
            $appointment_details = getAppointmentDetailsByIdWithPatient($this->pdo, $appointment_id);
            $display_identifier = $appointment_details ? htmlspecialchars($appointment_details['full_outpatient_id']) : "ID " . htmlspecialchars($appointment_id);

            if (confirmAppointmentPayment($this->pdo, $appointment_id)) {
                set_success_message("门诊号 " . $display_identifier . " 缴费已确认！患者可以就诊。");
                $_SESSION['auto_print_receipt_id'] = $appointment_id;
            } else {
                set_error_message("确认门诊号 " . $display_identifier . " 的缴费失败。可能已缴费或预约不存在。");
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }

    /**
     * [新方法] 处理AJAX的挂号费缴费确认请求。
     */
    public function reception_ajax_confirm_payment(): void 
    {
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['appointment_id_for_payment'])) {
            echo json_encode(['success' => false, 'message' => '无效的请求。']);
            exit;
        }

        $appointment_id = (int)$_POST['appointment_id_for_payment'];
        
        $appointment_details = getAppointmentDetailsByIdWithPatient($this->pdo, $appointment_id);
        $display_identifier = $appointment_details ? htmlspecialchars($appointment_details['full_outpatient_id']) : "ID " . htmlspecialchars($appointment_id);

        if (confirmAppointmentPayment($this->pdo, $appointment_id)) {
            echo json_encode([
                'success' => true, 
                'message' => "门诊号 " . $display_identifier . " 缴费已确认！患者可以就诊。",
                'auto_print_receipt_id' => $appointment_id
            ]);
        } else {
            echo json_encode([
                'success' => false, 
                'message' => "确认门诊号 " . $display_identifier . " 的缴费失败。可能已缴费或预约不存在。"
            ]);
        }
        exit;
    }

    /**
     * [旧方法] 处理收费确认 (针对选中的项目) (页面刷新方式)。
     */
    public function reception_process_bill_payment_action(): void 
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            set_error_message("无效的请求方式。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing');
            exit;
        }

        if (!isset($_POST['appointment_id_for_billing']) || empty(trim($_POST['appointment_id_for_billing']))) {
            set_error_message("未指定账单所属的预约记录。");
            $original_search_term = $_POST['original_search_term'] ?? '';
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
            exit;
        }
        $main_appointment_id_from_post = (int)$_POST['appointment_id_for_billing'];
        $operator_id = get_current_user_id();
        $selected_item_values_from_post = $_POST['selected_items'] ?? [];
        $original_search_term = $_POST['original_search_term'] ?? '';

        if ($operator_id === null) {
            set_error_message("无法确定操作员身份，支付失败。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
            exit;
        }

        if (empty($selected_item_values_from_post)) {
            set_info_message("没有选择任何项目进行支付。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
            exit;
        }

        $itemsToPay = [];
        foreach ($selected_item_values_from_post as $value_string) {
            $parts = explode('_', $value_string);
            if (count($parts) >= 3) {
                $item_ordered_id_str = array_pop($parts);
                $item_assoc_appointment_id_str = array_pop($parts);
                $item_type_actual = implode('_', $parts);

                if (ctype_digit($item_ordered_id_str) && ctype_digit($item_assoc_appointment_id_str)) {
                    $item_ordered_id_int = (int)$item_ordered_id_str;
                    $item_assoc_appointment_id_int = (int)$item_assoc_appointment_id_str;

                    if ($item_assoc_appointment_id_int !== $main_appointment_id_from_post) {
                        error_log("Billing Logic Error: Item's associated appointment ID ($item_assoc_appointment_id_int) does not match main form ID ($main_appointment_id_from_post).");
                        set_error_message("提交的项目数据存在异常，部分项目未处理。");
                        continue;
                    }

                    if ($item_ordered_id_int > 0) {
                        $itemsToPay[] = ['item_type' => $item_type_actual, 'item_ordered_id' => $item_ordered_id_int];
                    }
                }
            }
        }

        if (empty($itemsToPay)) {
            if (!is_message_set('error')) {
                set_error_message("选择的支付项目无效或解析失败。");
            }
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
            exit;
        }

        if (function_exists('markSelectedItemsAsPaid')) {
            if (markSelectedItemsAsPaid($this->pdo, $itemsToPay, $main_appointment_id_from_post)) {
                set_success_message("选中项目的收费已成功处理！");
            } else {
                if (!is_message_set('error')) {
                     set_error_message("收费处理失败，请检查系统日志。");
                }
            }
        } else {
            set_error_message("系统配置错误：收费处理功能不可用。");
            error_log("ReceptionController: CRITICAL - markSelectedItemsAsPaid 函数未找到。");
        }

        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    }

    /**
     * [新方法] 处理AJAX的项目批量缴费请求。
     */
    public function reception_ajax_process_bill_payment(): void 
    {
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'message' => '无效的请求方式。']);
            exit;
        }

        if (!isset($_POST['appointment_id_for_billing']) || empty(trim($_POST['appointment_id_for_billing']))) {
            echo json_encode(['success' => false, 'message' => '未指定账单所属的预约记录。']);
            exit;
        }

        $main_appointment_id_from_post = (int)$_POST['appointment_id_for_billing'];
        $operator_id = get_current_user_id();
        $selected_item_values_from_post = $_POST['selected_items'] ?? [];

        if ($operator_id === null) {
            echo json_encode(['success' => false, 'message' => '无法确定操作员身份，支付失败。']);
            exit;
        }

        if (empty($selected_item_values_from_post)) {
            echo json_encode(['success' => false, 'message' => '没有选择任何项目进行支付。']);
            exit;
        }

        $itemsToPay = [];
        foreach ($selected_item_values_from_post as $value_string) {
            $parts = explode('_', $value_string);
            if (count($parts) >= 3) {
                $item_ordered_id_str = array_pop($parts);
                $item_assoc_appointment_id_str = array_pop($parts);
                $item_type_actual = implode('_', $parts);
                if (ctype_digit($item_ordered_id_str) && ctype_digit($item_assoc_appointment_id_str)) {
                    $item_ordered_id_int = (int)$item_ordered_id_str;
                    $item_assoc_appointment_id_int = (int)$item_assoc_appointment_id_str;
                    if ($item_assoc_appointment_id_int !== $main_appointment_id_from_post) {
                        continue; // 跳过不匹配的项目
                    }
                    if ($item_ordered_id_int > 0) {
                        $itemsToPay[] = ['item_type' => $item_type_actual, 'item_ordered_id' => $item_ordered_id_int];
                    }
                }
            }
        }

        if (empty($itemsToPay)) {
            echo json_encode(['success' => false, 'message' => '选择的支付项目无效或解析失败。']);
            exit;
        }

        if (function_exists('markSelectedItemsAsPaid')) {
            if (markSelectedItemsAsPaid($this->pdo, $itemsToPay, $main_appointment_id_from_post)) {
                echo json_encode(['success' => true, 'message' => '选中项目的收费已成功处理！']);
            } else {
                echo json_encode(['success' => false, 'message' => '收费处理失败，请检查系统日志。']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => '系统配置错误：收费处理功能不可用。']);
        }
        exit;
    }
}
