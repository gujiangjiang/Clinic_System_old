<?php
// 文件路径: app/controllers/partials/_reception_appointment_management_trait.php
// 描述: 包含挂号记录的查询、取消和退费功能。
// [已重构] 包含 ReceptionAppointmentManagement_trait Trait。

trait ReceptionAppointmentManagement_trait
{
    /**
     * [旧方法] 显示挂号记录列表页面 (页面刷新方式)。
     */
    public function reception_appointment_list(): void 
    {
        $page_title = "挂号记录查询与管理";
        $search_date = $_GET['search_date'] ?? date('Y-m-d');
        $search_query = trim($_GET['search_query'] ?? '');
        $search_params = ['date' => $search_date, 'query' => $search_query];
        
        $appointments = searchAppointments($this->pdo, $search_date, $search_query);
        
        require_once __DIR__ . '/../../views/receptionist/appointment_list_view.php';
    }

    /**
     * [新方法] 处理AJAX的挂号记录查询请求。
     */
    public function reception_ajax_search_appointments(): void 
    {
        header('Content-Type: application/json; charset=utf-8');
        $search_date = $_GET['search_date'] ?? date('Y-m-d');
        $search_query = trim($_GET['search_query'] ?? '');

        try {
            $appointments = searchAppointments($this->pdo, $search_date, $search_query);
            echo json_encode(['success' => true, 'data' => $appointments]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => '查询时发生数据库错误。']);
        }
        exit;
    }

    /**
     * [新方法] 处理AJAX的取消挂号请求。
     */
    public function reception_ajax_cancel_appointment(): void 
    {
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['appointment_id_to_cancel'])) {
            echo json_encode(['success' => false, 'message' => '无效的请求。']);
            exit;
        }

        $appointment_id = (int)$_POST['appointment_id_to_cancel'];
        $appointment_details = getAppointmentDetailsByIdWithPatient($this->pdo, $appointment_id);
        $display_identifier = $appointment_details ? htmlspecialchars($appointment_details['full_outpatient_id']) : "ID " . htmlspecialchars($appointment_id);

        if (cancelAppointment($this->pdo, $appointment_id)) {
            echo json_encode(['success' => true, 'message' => "门诊号为 " . $display_identifier . " 的挂号已成功取消。"]);
        } else {
            echo json_encode(['success' => false, 'message' => "取消门诊号为 " . $display_identifier . " 的挂号失败。可能该预约状态不允许取消，或预约不存在。"]);
        }
        exit;
    }

    /**
     * [新方法] 处理AJAX的挂号退费请求。
     */
    public function reception_ajax_process_refund(): void 
    {
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['appointment_id_for_refund'])) {
            echo json_encode(['success' => false, 'message' => '无效的请求。']);
            exit;
        }

        $appointment_id = (int)$_POST['appointment_id_for_refund'];
        $operator_id = get_current_user_id();

        if ($operator_id === null) {
            echo json_encode(['success' => false, 'message' => "无法确定操作员身份，退费失败。"]);
            exit;
        }

        $appointment_details = getAppointmentDetailsByIdWithPatient($this->pdo, $appointment_id);
        $display_identifier = $appointment_details ? htmlspecialchars($appointment_details['full_outpatient_id']) : "ID " . htmlspecialchars($appointment_id);

        if (processRefundForAppointment($this->pdo, $appointment_id, $operator_id)) {
            echo json_encode(['success' => true, 'message' => "门诊号为 " . $display_identifier . " 的挂号已成功办理退费。"]);
        } else {
            echo json_encode(['success' => false, 'message' => "为门诊号 " . $display_identifier . " 办理退费失败。可能该预约不符合退费条件，或操作已执行。"]);
        }
        exit;
    }

    /**
     * [旧方法] 取消挂号
     */
    public function reception_cancel_appointment_action(): void 
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_to_cancel'])) {
            $appointment_id = (int)$_POST['appointment_id_to_cancel'];
            $appointment_details = getAppointmentDetailsByIdWithPatient($this->pdo, $appointment_id);
            $display_identifier = $appointment_details ? htmlspecialchars($appointment_details['full_outpatient_id']) : "ID " . htmlspecialchars($appointment_id);
            if (cancelAppointment($this->pdo, $appointment_id)) {
                set_success_message("门诊号为 " . $display_identifier . " 的挂号已成功取消。");
            } else {
                set_error_message("取消门诊号为 " . $display_identifier . " 的挂号失败。可能该预约状态不允许取消，或预约不存在。");
            }
        }
        $redirect_url = APP_BASE_URL . 'index.php?page=reception_appointments' . 
                        (isset($_POST['search_params_query']) ? '&' . http_build_query(json_decode($_POST['search_params_query'], true)) : '');
        header('Location: ' . $redirect_url);
        exit;
    }

    /**
     * [旧方法] 处理退费
     */
    public function reception_process_refund_action(): void 
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_for_refund'])) {
            $appointment_id = (int)$_POST['appointment_id_for_refund'];
            $operator_id = get_current_user_id();
            if ($operator_id === null) {
                set_error_message("无法确定操作员身份，退费失败。");
            } else {
                $appointment_details = getAppointmentDetailsByIdWithPatient($this->pdo, $appointment_id);
                $display_identifier = $appointment_details ? htmlspecialchars($appointment_details['full_outpatient_id']) : "ID " . htmlspecialchars($appointment_id);
                if (processRefundForAppointment($this->pdo, $appointment_id, $operator_id)) {
                    set_success_message("门诊号为 " . $display_identifier . " 的挂号已成功办理退费。");
                } else {
                    set_error_message("为门诊号 " . $display_identifier . " 办理退费失败。可能该预约不符合退费条件，或操作已执行。");
                }
            }
        }
        $redirect_url = APP_BASE_URL . 'index.php?page=reception_appointments' . 
                        (isset($_POST['search_params_query']) ? '&' . http_build_query(json_decode($_POST['search_params_query'], true)) : '');
        header('Location: ' . $redirect_url);
        exit;
    }
}
