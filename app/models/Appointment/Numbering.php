<?php
// 文件路径: app/models/Appointment/Numbering.php
// 描述: 门诊号与科室当日序号生成（自 Appointment.php 拆分，对外函数接口保持不变）

/**
 * 生成新的门诊号。
 * @param PDO $pdo
 * @return string
 * @throws Exception
 */
function generateNewOutpatientId(PDO $pdo): string {
    $today_prefix = date('ymd'); 
    $stmt = $pdo->prepare("SELECT MAX(outpatient_id_sequence) FROM appointments WHERE outpatient_id_prefix = ?");
    $stmt->execute([$today_prefix]);
    $max_sequence = $stmt->fetchColumn();
    $new_sequence = ($max_sequence === null) ? 1 : (int)$max_sequence + 1;
    if ($new_sequence > 9999) {
        error_log("警告：当日门诊流水号已超过9999！前缀: " . $today_prefix);
        throw new Exception("当日门诊号已达上限，请联系管理员。");
    }
    $formatted_sequence = str_pad((string)$new_sequence, 4, '0', STR_PAD_LEFT);
    return $today_prefix . $formatted_sequence;
}

/**
 * 为指定科室和日期生成下一个三位数的就诊序号。
 * 关键修改：基于 initial_department_id 来计算最大序号，以确保转科不影响原科室的序号递增。
 * @param PDO $pdo
 * @param int $departmentId 要为其生成序号的科室ID (这应该是首次挂号的科室ID)。
 * @param string $date 日期，格式 'Y-m-d'。
 * @return string 返回补零的三位数字符串，例如 "001", "012"。
 */
function getNextDepartmentDailySequence(PDO $pdo, int $departmentId, string $date): string {
    try {
        $driver_name = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $cast_type = ($driver_name === 'mysql') ? 'UNSIGNED' : 'INTEGER';
        // 查询时使用 initial_department_id 来确定特定科室当天的最大序号
        // 并且只考虑那些状态不是已取消或已退费的有效挂号
        $stmt = $pdo->prepare("SELECT MAX(CAST(department_visit_sequence AS {$cast_type})) 
                               FROM appointments 
                               WHERE initial_department_id = :initial_department_id 
                                 AND appointment_date = :appointment_date
                                 AND status NOT IN ('cancelled', 'refunded')"); 
        $stmt->execute([':initial_department_id' => $departmentId, ':appointment_date' => $date]);
        $max_sequence = $stmt->fetchColumn();
        
        $new_sequence_num = ($max_sequence === null || $max_sequence === false) ? 1 : (int)$max_sequence + 1;
        
        // 确保序号是三位数，不足补零
        if ($new_sequence_num > 999) {
            error_log("警告：科室ID {$departmentId} 在日期 {$date} 的就诊序号已超过999！");
            // 此处可以根据业务需求决定如何处理，例如返回错误或允许更多位数
        }
        
        return str_pad((string)$new_sequence_num, 3, '0', STR_PAD_LEFT);
    } catch (PDOException $e) {
        error_log("生成科室当日就诊序号失败 (科室ID: {$departmentId}, 日期: {$date}): " . $e->getMessage());
        return "ERR"; // 返回一个明确的错误标识
    }
}
