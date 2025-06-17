<?php
// 文件路径: app/controllers/partials/_reception_payment.php
// 描述: 包含挂号缴费确认和项目批量缴费的功能。

/**
 * 确认患者的初始挂号费已缴费。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_confirm_payment(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_for_payment'])) {
        $appointment_id = (int)$_POST['appointment_id_for_payment'];
        
        $appointment_details = null;
        if (function_exists('getAppointmentDetailsByIdWithPatient')) {
             $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
        }
        $display_identifier = $appointment_details ? htmlspecialchars($appointment_details['full_outpatient_id']) : "ID " . htmlspecialchars($appointment_id);

        if (function_exists('confirmAppointmentPayment') && confirmAppointmentPayment($pdo, $appointment_id)) {
            $_SESSION['appointment_success_message'] = "门诊号 " . $display_identifier . " 缴费已确认！患者可以就诊。";
            unset($_SESSION['appointment_for_payment_confirmation']); 
            $_SESSION['auto_print_receipt_id'] = $appointment_id;
        } else {
            $_SESSION['appointment_error_message'] = "确认门诊号 " . $display_identifier . " 的缴费失败。可能已缴费或预约不存在。";
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
    exit;
}

/**
 * 处理收费确认 (针对选中的项目)。
 * @param PDO $pdo
 */
function reception_process_bill_payment_action(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['error_message'] = "无效的请求方式。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing');
        exit;
    }

    if (!isset($_POST['appointment_id_for_billing']) || empty(trim($_POST['appointment_id_for_billing']))) {
        $_SESSION['error_message'] = "未指定账单所属的预约记录。";
        $original_search_term = $_POST['original_search_term'] ?? '';
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    }
    $main_appointment_id_from_post = (int)$_POST['appointment_id_for_billing'];
    $operator_id = get_current_user_id();
    $selected_item_values_from_post = $_POST['selected_items'] ?? [];
    $original_search_term = $_POST['original_search_term'] ?? '';

    if ($operator_id === null) {
        $_SESSION['error_message'] = "无法确定操作员身份，支付失败。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    }

    if (empty($selected_item_values_from_post)) {
        $_SESSION['info_message'] = "没有选择任何项目进行支付。";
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
                    $_SESSION['error_message'] = "提交的项目数据存在异常，部分项目未处理。";
                    continue;
                }

                if ($item_ordered_id_int > 0) {
                    $itemsToPay[] = ['item_type' => $item_type_actual, 'item_ordered_id' => $item_ordered_id_int];
                }
            }
        }
    }

    if (empty($itemsToPay)) {
        if (!isset($_SESSION['error_message'])) {
            $_SESSION['error_message'] = "选择的支付项目无效或解析失败。";
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    }

    if (function_exists('markSelectedItemsAsPaid')) {
        if (markSelectedItemsAsPaid($pdo, $itemsToPay, $main_appointment_id_from_post)) {
            $_SESSION['success_message'] = "选中项目的收费已成功处理！";
        } else {
            if (!isset($_SESSION['error_message'])) {
                 $_SESSION['error_message'] = "收费处理失败，请检查系统日志。";
            }
        }
    } else {
        $_SESSION['error_message'] = "系统配置错误：收费处理功能不可用。";
        error_log("ReceptionController: CRITICAL - markSelectedItemsAsPaid 函数未找到。");
    }

    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
    exit;
}

