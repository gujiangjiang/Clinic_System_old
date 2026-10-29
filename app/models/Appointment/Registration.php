<?php
// 文件路径: app/models/Appointment/Registration.php
// 描述: 挂号写入、查询、状态流转与转科（自 Appointment.php 拆分，对外函数接口保持不变）

/**
 * 检查指定患者当天是否已在目标科室有有效的首次挂号记录。
 * 有效记录指状态不是 'cancelled' 或 'refunded'。
 * @param PDO $pdo
 * @param string|null $idCardNumber 患者身份证号 (如果提供)
 * @param int|null $patientId 患者内部ID (如果身份证号未提供，则此项必须提供)
 * @param int $targetDepartmentId 目标挂号科室ID
 * @param string $date 日期，格式 'Y-m-d'
 * @return bool 如果已存在返回true，否则返回false。
 */
function checkExistingAppointmentToday(PDO $pdo, ?string $idCardNumber, ?int $patientId, int $targetDepartmentId, string $date): bool {
    if (empty($idCardNumber) && empty($patientId)) {
        return false; 
    }
    try {
        $actualPatientId = $patientId;
        if (!empty($idCardNumber) && function_exists('getPatientByIdCard')) {
            $patient = getPatientByIdCard($pdo, $idCardNumber);
            if ($patient) {
                $actualPatientId = $patient['id'];
            } else {
                return false; 
            }
        }
        if (empty($actualPatientId)) return false;

        // 关键修改：查询 initial_department_id 是否为目标科室
        $sql = "SELECT COUNT(*) 
                FROM appointments 
                WHERE patient_id = :patient_id 
                  AND initial_department_id = :initial_department_id  -- 检查首次挂号科室
                  AND appointment_date = :appointment_date
                  AND status NOT IN ('cancelled', 'refunded')"; 
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':patient_id' => $actualPatientId,
            ':initial_department_id' => $targetDepartmentId, // 检查的是首次挂号是否为这个科室
            ':appointment_date' => $date
        ]);
        return $stmt->fetchColumn() > 0;
    } catch (PDOException $e) {
        error_log("检查已存在挂号记录失败: " . $e->getMessage());
        return true; 
    }
}

/**
 * 创建新的挂号记录。
 * @param PDO $pdo
 * @param array $appointmentData (patient_id, department_id, registered_by_user_id, registration_fee)
 * @return array|false
 */
function createAppointment(PDO $pdo, array $appointmentData) {
    if (empty($appointmentData['patient_id']) || empty($appointmentData['department_id']) || 
        !isset($appointmentData['registered_by_user_id']) || !isset($appointmentData['registration_fee'])) {
        error_log("创建挂号记录失败：缺少必要字段（包括挂号费）。");
        return false;
    }
    if (!is_numeric($appointmentData['registration_fee']) || (float)$appointmentData['registration_fee'] < 0) {
        error_log("创建挂号记录失败：挂号费无效。");
        return false;
    }

    try {
        $full_outpatient_id = generateNewOutpatientId($pdo);
        $outpatient_id_prefix = substr($full_outpatient_id, 0, 6);
        $outpatient_id_sequence = (int)substr($full_outpatient_id, 6);
        $appointment_date = date('Y-m-d'); 
        $department_visit_sequence = getNextDepartmentDailySequence($pdo, (int)$appointmentData['department_id'], $appointment_date);
        if ($department_visit_sequence === "ERR" || $department_visit_sequence === "000") { 
            throw new Exception("无法生成有效的科室就诊序号，数据库查询失败或返回了无效值。");
        }

        $sql = "INSERT INTO appointments 
                    (patient_id, department_id, initial_department_id, -- 新增 initial_department_id
                     appointment_date, 
                     outpatient_id_prefix, outpatient_id_sequence, full_outpatient_id, 
                     department_visit_sequence, 
                     initial_department_name, initial_department_type, 
                     registered_by_user_id, status, payment_status, registration_fee_at_order)
                VALUES 
                    (:patient_id, :department_id, :initial_department_id, -- 新增绑定
                     :appointment_date, 
                     :outpatient_id_prefix, :outpatient_id_sequence, :full_outpatient_id, 
                     :department_visit_sequence, 
                     :initial_department_name, :initial_department_type, 
                     :registered_by_user_id, :status, :payment_status, :registration_fee_at_order)";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':patient_id' => (int)$appointmentData['patient_id'],
            ':department_id' => (int)$appointmentData['department_id'], // 当前科室ID
            ':initial_department_id' => (int)$appointmentData['department_id'], // 首次挂号时，当前科室ID就是初始科室ID
            ':appointment_date' => $appointment_date,
            ':outpatient_id_prefix' => $outpatient_id_prefix,
            ':outpatient_id_sequence' => $outpatient_id_sequence,
            ':full_outpatient_id' => $full_outpatient_id,
            ':department_visit_sequence' => $department_visit_sequence, 
            ':initial_department_name' => $appointmentData['initial_department_name'], // 保存首次挂号科室名称
            ':initial_department_type' => $appointmentData['initial_department_type'], // 保存首次挂号科室类型
            ':registered_by_user_id' => (int)$appointmentData['registered_by_user_id'],
            ':status' => 'pending_payment', 
            ':payment_status' => 'pending',
            ':registration_fee_at_order' => (float)$appointmentData['registration_fee']
        ]);
        $lastId = $pdo->lastInsertId();
        if ($lastId && $lastId !== "0") {
            return [
                'id' => $lastId,
                'full_outpatient_id' => $full_outpatient_id,
                'department_visit_sequence' => $department_visit_sequence, 
                'initial_department_name' => $appointmentData['initial_department_name'], // 返回这些信息
                'initial_department_type' => $appointmentData['initial_department_type'], // 返回这些信息
                'patient_id' => $appointmentData['patient_id'],
                'department_id' => $appointmentData['department_id'],
                'status' => 'pending_payment',
                'payment_status' => 'pending',
                'registration_fee_at_order' => (float)$appointmentData['registration_fee']
            ];
        }
        return false;
    } catch (Exception $e) { 
        error_log("创建挂号记录数据库操作失败: " . $e->getMessage());
        if (is_db_unique_violation($e) && strpos(strtolower($e->getMessage()), 'full_outpatient_id') !== false) {
             error_log("创建挂号记录失败：生成的门诊号 " . ($full_outpatient_id ?? '') . " 已存在。");
        }
        return false;
    }
}

/**
 * 确认预约的初始挂号费已缴费。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return bool
 */
function confirmAppointmentPayment(PDO $pdo, int $appointmentId): bool {
    try {
        $stmt = $pdo->prepare("UPDATE appointments 
                               SET status = 'awaiting_consultation', 
                                   payment_status = 'paid',
                                   payment_confirmed_at = CURRENT_TIMESTAMP 
                               WHERE id = ? AND status = 'pending_payment' AND payment_status = 'pending'");
        $stmt->execute([$appointmentId]);
        return $stmt->rowCount() > 0; 
    } catch (PDOException $e) {
        error_log("确认预约缴费失败 (ID: {$appointmentId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 根据门诊号获取挂号信息
 * @param PDO $pdo
 * @param string $outpatientId
 * @return array|false
 */
function getAppointmentByOutpatientId(PDO $pdo, string $outpatientId) {
    try {
        $stmt = $pdo->prepare("SELECT a.*, p.name as patient_name, p.gender as patient_gender, p.age as patient_age, p.patient_uid, p.id_card_number, d.name as department_name 
                               FROM appointments a
                               JOIN patients p ON a.patient_id = p.id
                               JOIN departments d ON a.department_id = d.id
                               WHERE a.full_outpatient_id = ?");
        $stmt->execute([$outpatientId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据门诊号查询挂号信息失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 获取指定科室和状态的当日患者列表。
 * 现在 SELECT initial_department_name 和 initial_department_type 用于显示原始挂号科室
 * @param PDO $pdo
 * @param int $departmentId 当前医生选择的工作科室ID (用于筛选患者当前所在的科室)
 * @param array $statuses 要筛选的预约状态
 * @return array
 */
function getTodaysPatientsByDeptAndStatus(PDO $pdo, int $departmentId, array $statuses): array {
    if (empty($statuses)) {
        return [];
    }
    try {
        $status_placeholders = implode(',', array_fill(0, count($statuses), '?'));
        $today_date = date('Y-m-d');
        $driver_name = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $cast_type = ($driver_name === 'mysql') ? 'UNSIGNED' : 'INTEGER';
        $sql = "SELECT a.id as appointment_id, a.full_outpatient_id, a.appointment_date, 
                       a.created_at as registration_time, a.status as appointment_status, 
                       a.department_visit_sequence, 
                       a.initial_department_name, a.initial_department_type, -- 新增查询
                       p.id as patient_id, p.patient_uid, p.name as patient_name, p.age as patient_age, 
                       p.gender as patient_gender, p.id_card_number as patient_id_card
                       -- d.name AS current_department_name, -- 如果需要显示患者当前科室，可以加回来
                       -- d.type AS current_department_type
                FROM appointments a 
                JOIN patients p ON a.patient_id = p.id 
                -- JOIN departments d ON a.department_id = d.id -- 这个JOIN获取的是当前科室信息
                WHERE a.department_id = ? AND a.appointment_date = ? AND a.status IN ({$status_placeholders}) 
                ORDER BY CAST(a.department_visit_sequence AS {$cast_type}) ASC, a.created_at ASC";
        $params = array_merge([$departmentId, $today_date], $statuses);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取科室 {$departmentId} 特定状态患者列表失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 获取指定预约ID的详细信息，并关联患者和科室信息。
 * 确保查询并返回 initial_department_name 和 initial_department_type。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return array|false
 */
function getAppointmentDetailsByIdWithPatient(PDO $pdo, int $appointmentId) {
    try {
        $sql = "SELECT a.id as appointment_id, a.full_outpatient_id, a.status as appointment_status, 
                       a.payment_status, a.appointment_date, a.department_id, a.patient_id,
                       a.created_at, a.registration_fee_at_order, a.department_visit_sequence, 
                       a.initial_department_name, a.initial_department_type, -- 确保这些字段被查询
                       p.name as patient_name, p.age as patient_age, p.gender as patient_gender, 
                       p.id_card_number, p.phone_number, p.address, p.patient_uid, p.date_of_birth, p.ethnicity, p.fee_category, p.occupation, p.marital_status,
                       d.name as department_name, -- 这是当前科室名称
                       d.type as department_type   -- 这是当前科室类型
                FROM appointments a 
                JOIN patients p ON a.patient_id = p.id 
                JOIN departments d ON a.department_id = d.id 
                WHERE a.id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$appointmentId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("获取预约详情 (ID: {$appointmentId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 更新预约状态。
 * @param PDO $pdo
 * @param int $appointmentId
 * @param string $newStatus
 * @return bool
 */
function updateAppointmentStatus(PDO $pdo, int $appointmentId, string $newStatus): bool {
    $allowed_statuses = ['pending_payment', 'awaiting_consultation', 'in_consultation', 'consultation_completed', 'treatment_completed', 'cancelled', 'refund_requested', 'refunded'];
    if (!in_array($newStatus, $allowed_statuses)) {
        error_log("尝试更新预约状态为无效值: {$newStatus}");
        return false;
    }
    try {
        $stmt = $pdo->prepare("UPDATE appointments SET status = ? WHERE id = ?");
        $stmt->execute([$newStatus, $appointmentId]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log("更新预约 (ID: {$appointmentId}) 状态为 {$newStatus} 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 将指定的预约转到新的科室。
 * @param PDO $pdo
 * @param int $appointmentId 要转科的预约ID。
 * @param int $newDepartmentId 新的科室ID。
 * @param int $transferByUserId 执行转科操作的医生ID。
 * @return bool 成功返回true，失败返回false。
 */
function transferAppointmentDepartment(PDO $pdo, int $appointmentId, int $newDepartmentId, int $transferByUserId): bool {
    try {
        // 1. 获取当前预约信息，确保它存在且状态允许转科
        $currentAppointment = getAppointmentDetailsByIdWithPatient($pdo, $appointmentId);
        if (!$currentAppointment) {
            error_log("转科失败：找不到预约ID {$appointmentId}。");
            return false;
        }
        if ($currentAppointment['department_id'] == $newDepartmentId) {
            error_log("转科失败：不能转到当前相同的科室 (预约ID {$appointmentId}, 科室ID {$newDepartmentId})。");
            return false; // 不能转到相同科室
        }
        // 允许转科的状态：例如 'awaiting_consultation', 'in_consultation'
        // 如果是 'consultation_completed', 'cancelled', 'refunded' 则不应允许转科
        $allowed_transfer_statuses = ['awaiting_consultation', 'in_consultation'];
        if (!in_array($currentAppointment['appointment_status'], $allowed_transfer_statuses)) {
            error_log("转科失败：预约ID {$appointmentId} 当前状态 ({$currentAppointment['appointment_status']}) 不允许转科。");
            return false;
        }

        // 2. 更新预约记录的科室ID和状态
        // 转科后，状态通常应重置为 'awaiting_consultation' 以便新科室医生接诊
        // 也可以考虑添加一个字段记录原始科室ID和转科医生ID、转科时间等，作为转科日志（本次简化，不加）
        $new_status = 'awaiting_consultation'; 
        // 如果原先是 'in_consultation'，转科后医生也应该从 'awaiting_consultation' 开始
        
        $sql = "UPDATE appointments 
                SET department_id = :new_department_id, 
                    status = :new_status,
                    doctor_id = NULL, -- 清除原接诊医生，让新科室重新分配或医生自行接诊
                    updated_at = CURRENT_TIMESTAMP 
                    -- 可以考虑添加字段: original_department_id, transferred_by_user_id, transferred_at
                WHERE id = :appointment_id";
        
        $stmt = $pdo->prepare($sql);
        $success = $stmt->execute([
            ':new_department_id' => $newDepartmentId,
            ':new_status' => $new_status,
            ':appointment_id' => $appointmentId
        ]);
        
        if ($success && $stmt->rowCount() > 0) {
            // 可选：记录转科日志到单独的表或系统日志
            error_log("预约ID {$appointmentId} 已由用户ID {$transferByUserId} 从科室ID {$currentAppointment['department_id']} 转至科室ID {$newDepartmentId}。");
            return true;
        } else {
            error_log("转科更新数据库失败 (预约ID {$appointmentId})。");
            return false;
        }

    } catch (PDOException $e) {
        error_log("转科操作数据库错误 (预约ID {$appointmentId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 搜索挂号记录。
 * 现在会返回 initial_department_name 和 initial_department_type。
 * @param PDO $pdo
 * @param string $date
 * @param string $query
 * @return array
 */
function searchAppointments(PDO $pdo, string $date, string $query = ''): array {
    try {
        $sql = "SELECT a.id, a.full_outpatient_id, a.status, a.payment_status, a.created_at, 
                       a.initial_department_name, a.initial_department_type, -- 新增查询首次挂号科室信息
                       p.id as patient_id, p.patient_uid, p.name as patient_name, p.gender as patient_gender, p.age as patient_age
                       -- d.name as current_department_name -- 如果需要当前科室名称，可以取消注释这个JOIN
                FROM appointments a 
                JOIN patients p ON a.patient_id = p.id 
                -- LEFT JOIN departments d ON a.department_id = d.id -- 获取当前科室信息（如果需要）
                WHERE a.appointment_date = :app_date";
        $params = [':app_date' => $date];
        if (!empty($query)) {
            $sql .= " AND (p.name LIKE :query OR a.full_outpatient_id LIKE :query OR p.id_card_number LIKE :query OR p.patient_uid LIKE :query)";
            $params[':query'] = '%' . $query . '%';
        }
        $sql .= " ORDER BY a.created_at DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("搜索挂号记录失败 (日期: {$date}, 查询: {$query}): " . $e->getMessage());
        return [];
    }
}

function cancelAppointment(PDO $pdo, int $appointmentId): bool {
    try {
        $stmt_check = $pdo->prepare("SELECT status, payment_status FROM appointments WHERE id = ?");
        $stmt_check->execute([$appointmentId]);
        $current_appt = $stmt_check->fetch(PDO::FETCH_ASSOC);
        if (!$current_appt) return false; 
        if ($current_appt['status'] === 'pending_payment' || $current_appt['status'] === 'awaiting_consultation') {
            // 条件更新：防止并发/重复请求下重复取消
            $stmt = $pdo->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = ? AND status IN ('pending_payment', 'awaiting_consultation')");
            $stmt->execute([$appointmentId]);
            return $stmt->rowCount() > 0;
        }
        return false;
    } catch (PDOException $e) {
        error_log("取消挂号 (ID: {$appointmentId}) 失败: " . $e->getMessage());
        return false;
    }
}
