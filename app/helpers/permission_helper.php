<?php
// 文件路径: app/helpers/permission_helper.php
// 描述: 权限校验辅助函数（跨控制器/入口共用）。
//       注意：本文件中的函数只做判定，不负责跳转或输出。

require_once __DIR__ . '/auth_helper.php';

/**
 * [对象级授权] 校验当前医生是否有权访问指定预约（就诊）的数据。
 * 允许条件（与医生就诊页的科室校验保持一致）：
 *   - 预约当前属于该医生选择的工作科室；或
 *   - 预约已分配给该医生（appointments.doctor_id = 当前医生）。
 * 用于病历保存、开单、删单、转科、打印等所有针对具体预约的医生动作，
 * 防止越权操作其他科室的就诊数据。
 *
 * @param PDO $pdo PDO数据库连接对象
 * @param int $appointmentId 目标预约ID
 * @return bool 有权返回 true
 */
function doctor_can_access_appointment(PDO $pdo, int $appointmentId): bool {
    $doctor_id = get_current_user_id();
    $working_dept_id = $_SESSION['current_doctor_department_id'] ?? null;
    if (!$doctor_id || get_current_user_role() !== 'doctor' || !$working_dept_id || $appointmentId <= 0) {
        return false;
    }
    try {
        $stmt = $pdo->prepare("SELECT department_id, doctor_id FROM appointments WHERE id = ?");
        $stmt->execute([$appointmentId]);
        $appt = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("医生预约访问校验查询失败 (Appointment ID: {$appointmentId}): " . $e->getMessage());
        return false;
    }
    if (!$appt) {
        return false;
    }
    return ((int)$appt['department_id'] === (int)$working_dept_id)
        || (!empty($appt['doctor_id']) && (int)$appt['doctor_id'] === (int)$doctor_id);
}
