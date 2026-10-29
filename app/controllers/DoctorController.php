<?php
// 文件路径: app/controllers/DoctorController.php
// 描述: 医生工作站模块的控制器 (V25 - 类 + Traits 结构，方法接口保持不变)

require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Appointment.php'; // 确保此模型包含更新后的 getTodaysPatientsByDeptAndStatus
require_once __DIR__ . '/../models/MedicalRecord.php'; 
require_once __DIR__ . '/../models/LabTestItem.php'; 
require_once __DIR__ . '/../models/ImagingExamItem.php';
require_once __DIR__ . '/../models/Department.php'; 
require_once __DIR__ . '/../models/Drug.php'; 
require_once __DIR__ . '/../models/Prescription.php'; 
require_once __DIR__ . '/../models/Setting.php'; 
require_once __DIR__ . '/../models/DisposalItem.php'; 
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php'; 
require_once __DIR__ . '/../helpers/number_helper.php'; // [修改] 新增对单号生成助手的引用
require_once __DIR__ . '/../helpers/permission_helper.php'; // [重构] 医生对象级授权校验（跨入口共用）
// [新增] 引入新的Dashboard模型
require_once __DIR__ . '/../models/Dashboard.php';

require_once __DIR__ . '/partials/_doctor_dashboard_trait.php';
require_once __DIR__ . '/partials/_doctor_consultation_trait.php';
require_once __DIR__ . '/partials/_doctor_ordering_trait.php';
require_once __DIR__ . '/partials/_doctor_order_delete_trait.php';
require_once __DIR__ . '/partials/_doctor_icd_trait.php';

/**
 * 医生工作站控制器。
 * 职责按 Traits 拆分（见 partials/_doctor_*_trait.php），对外方法名与会话行为保持不变。
 */
class DoctorController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    use DoctorDashboard_trait;
    use DoctorConsultation_trait;
    use DoctorOrdering_trait;
    use DoctorOrderDelete_trait;
    use DoctorIcd_trait;
}
