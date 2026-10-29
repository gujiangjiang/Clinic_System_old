<?php
// 文件路径: app/controllers/partials/_doctor_order_delete_trait.php
// 描述: 医生工作站：删除待收费医嘱（自 DoctorController.php 拆分，方法接口保持不变）。

trait DoctorOrderDelete_trait
{
    /**
     * 处理删除医生开具的待收费检验单的请求。
     */
    public function doctor_delete_ordered_lab_test_action(): void {
        $pdo = $this->pdo;
        $doctor_id = get_current_user_id();
        $appointment_id_redirect = $_GET['appointment_id'] ?? null; 

        if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            set_error_message("非法操作。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
            exit;
        }
        $ordered_item_id = $_POST['ordered_item_id'] ?? null;

        if (empty($ordered_item_id) || !ctype_digit((string)$ordered_item_id)) {
            set_error_message("无效的项目ID。");
        } else {
            $item_id_int = (int)$ordered_item_id;
            $display_identifier = "ID: " . htmlspecialchars($item_id_int); // 默认显示ID

            // 在删除前获取项目详情以获得 order_no
            if (function_exists('getOrderedLabTestDetailsById')) {
                $item_details = getOrderedLabTestDetailsById($pdo, $item_id_int);
                if ($item_details && !empty($item_details['order_no'])) {
                    $display_identifier = "申请单号: " . htmlspecialchars($item_details['order_no']);
                }
            }

            // 归属校验：只能删除属于当前工作科室就诊的项目
            if (!empty($item_details['appointment_id']) && !doctor_can_access_appointment($pdo, (int)$item_details['appointment_id'])) {
                set_error_message("无权删除该就诊的检验项目。");
            } elseif (function_exists('deletePendingOrderedLabTest') && deletePendingOrderedLabTest($pdo, $item_id_int)) {
                set_success_message("待收费检验项目 (" . $display_identifier . ") 已成功删除。");
            } else {
                set_error_message("删除待收费检验项目 (" . $display_identifier . ") 失败。可能已被支付或不存在。");
            }
        }
        if ($appointment_id_redirect && ctype_digit((string)$appointment_id_redirect)) {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_redirect);
        } else {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); 
        }
        exit;
    }

    /**
     * 处理删除医生开具的待收费检查单的请求。
     */
    public function doctor_delete_ordered_imaging_exam_action(): void {
        $pdo = $this->pdo;
        $doctor_id = get_current_user_id();
        $appointment_id_redirect = $_GET['appointment_id'] ?? null;

        if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            set_error_message("非法操作。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
            exit;
        }
    
        $ordered_item_id = $_POST['ordered_item_id'] ?? null;

        if (empty($ordered_item_id) || !ctype_digit((string)$ordered_item_id)) {
            set_error_message("无效的项目ID。");
        } else {
            $item_id_int = (int)$ordered_item_id;
            $display_identifier = "ID: " . htmlspecialchars($item_id_int); // 默认显示ID

            // 在删除前获取项目详情以获得 order_no
            if (function_exists('getOrderedImagingExamDetailsById')) {
                $item_details = getOrderedImagingExamDetailsById($pdo, $item_id_int);
                if ($item_details && !empty($item_details['order_no'])) {
                    $display_identifier = "申请单号: " . htmlspecialchars($item_details['order_no']);
                }
            }
        
            // 归属校验：只能删除属于当前工作科室就诊的项目
            if (!empty($item_details['appointment_id']) && !doctor_can_access_appointment($pdo, (int)$item_details['appointment_id'])) {
                set_error_message("无权删除该就诊的检查项目。");
            } elseif (function_exists('deletePendingOrderedImagingExam') && deletePendingOrderedImagingExam($pdo, $item_id_int)) {
                set_success_message("待收费检查项目 (" . $display_identifier . ") 已成功删除。");
            } else {
                set_error_message("删除待收费检查项目 (" . $display_identifier . ") 失败。可能已被支付或不存在。");
            }
        }
        if ($appointment_id_redirect && ctype_digit((string)$appointment_id_redirect)) {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_redirect);
        } else {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        }
        exit;
    }

    /**
     * 处理删除医生开具的待支付处方的请求。
     */
    public function doctor_delete_prescription_action(): void {
        $pdo = $this->pdo;
        $doctor_id = get_current_user_id();
        $appointment_id_redirect = $_GET['appointment_id'] ?? null;

        if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            set_error_message("非法操作。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
            exit;
        }
    
        $prescription_id = $_POST['prescription_id'] ?? null;

        if (empty($prescription_id) || !ctype_digit((string)$prescription_id)) {
            set_error_message("无效的处方ID。");
        } else {
            $id_int = (int)$prescription_id;
            $display_identifier = "ID: " . htmlspecialchars($id_int);

            // 在删除前获取处方详情以获得 prescription_no
            if (function_exists('getPrescriptionByIdWithDetailsAndPatient')) {
                $details = getPrescriptionByIdWithDetailsAndPatient($pdo, $id_int);
                if ($details && !empty($details['prescription_no'])) {
                    $display_identifier = "处方号: " . htmlspecialchars($details['prescription_no']);
                }
            }

            // 归属校验：只能删除属于当前工作科室就诊的处方
            if (!empty($details['appointment_id']) && !doctor_can_access_appointment($pdo, (int)$details['appointment_id'])) {
                set_error_message("无权删除该就诊的处方。");
            } elseif (function_exists('deletePendingPrescription') && deletePendingPrescription($pdo, $id_int)) {
                set_success_message("待支付处方 (" . $display_identifier . ") 已成功删除，药品库存已恢复。");
            } else {
                set_error_message("删除待支付处方 (" . $display_identifier . ") 失败。可能已被支付或不存在。");
            }
        }
        if ($appointment_id_redirect && ctype_digit((string)$appointment_id_redirect)) {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_redirect);
        } else {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        }
        exit;
    }

    /**
     * 处理删除医生开具的待收费处置项目的请求。
     */
    public function doctor_delete_ordered_disposal_action(): void {
        $pdo = $this->pdo;
        $doctor_id = get_current_user_id();
        // 从 GET 获取 appointment_id 用于重定向，因为删除通常是通过链接或GET参数触发ID，但实际删除通过POST保护
        $appointment_id_redirect = $_GET['appointment_id'] ?? null; 

        if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            set_error_message("非法操作或权限不足。");
            // 如果 appointment_id_redirect 有效，尝试重定向回就诊页，否则到医生仪表盘
            $fallback_redirect = $appointment_id_redirect && ctype_digit((string)$appointment_id_redirect) ? 
                                 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_redirect : 
                                 'index.php?page=doctor_dashboard';
            header('Location: ' . APP_BASE_URL . $fallback_redirect);
            exit;
        }
    
        $ordered_disposal_item_id = $_POST['ordered_item_id'] ?? null;

        if (empty($ordered_disposal_item_id) || !ctype_digit((string)$ordered_disposal_item_id)) {
            set_error_message("无效的处置项目ID。");
        } else {
            $item_id_int = (int)$ordered_disposal_item_id;
            $display_identifier = "ID: " . htmlspecialchars($item_id_int);

            // 在删除前获取项目详情以获得 order_no
            if (function_exists('getOrderedDisposalItemDetailsById')) {
                $item_details = getOrderedDisposalItemDetailsById($pdo, $item_id_int);
                if ($item_details && !empty($item_details['order_no'])) {
                    $display_identifier = "申请单号: " . htmlspecialchars($item_details['order_no']);
                }
            }
        
            // 归属校验：只能删除属于当前工作科室就诊的项目
            if (!empty($item_details['appointment_id']) && !doctor_can_access_appointment($pdo, (int)$item_details['appointment_id'])) {
                set_error_message("无权删除该就诊的处置项目。");
            } elseif (function_exists('deletePendingOrderedDisposalItem')) {
                if (deletePendingOrderedDisposalItem($pdo, $item_id_int)) {
                    set_success_message("待收费处置项目 (" . $display_identifier . ") 已成功删除。");
                } else {
                    set_error_message("删除待收费处置项目 (" . $display_identifier . ") 失败。可能已被支付、不存在或数据库错误。");
                }
            } else {
                set_error_message("系统错误：删除处置项目功能不可用。");
                error_log("DoctorController: deletePendingOrderedDisposalItem function not found in Appointment.php model.");
            }
        }

        // 重定向回就诊页面
        if ($appointment_id_redirect && ctype_digit((string)$appointment_id_redirect)) {
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_redirect);
        } else {
            // 如果由于某种原因无法获取到 appointment_id_redirect，则回退到患者列表或仪表盘
            error_log("DoctorController: Missing appointment_id for redirect after deleting disposal item.");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); 
        }
        exit;
    }

    // ===============================================================
    // [重大修改] API函数更新为使用新字段名 diagnosis_code 和 diagnosis_name
    // ===============================================================
}
