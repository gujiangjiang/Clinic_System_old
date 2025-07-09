<?php
/**
 * 文件路径: app/models/Dashboard.php (已更新)
 * 描述: 提供仪表盘所需的所有数据聚合和统计功能。
 */

class DashboardModel
{
    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * 获取指定日期的挂号统计数据。
     * @param string $date 'Y-m-d' 格式的日期
     * @return array 包含 total, outpatient, emergency 挂号数的数组
     */
    public function getRegistrationStats(string $date): array
    {
        try {
            $sql = "SELECT 
                        COUNT(*) as total,
                        SUM(CASE WHEN initial_department_type = 'outpatient' THEN 1 ELSE 0 END) as outpatient,
                        SUM(CASE WHEN initial_department_type = 'emergency' THEN 1 ELSE 0 END) as emergency
                    FROM appointments
                    WHERE appointment_date = :app_date AND status NOT IN ('cancelled', 'refunded')";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':app_date' => $date]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result ?: ['total' => 0, 'outpatient' => 0, 'emergency' => 0];
        } catch (PDOException $e) {
            error_log("获取挂号统计失败: " . $e->getMessage());
            return ['total' => 0, 'outpatient' => 0, 'emergency' => 0];
        }
    }

    /**
     * 获取指定日期的收入统计数据。
     * @param string $date 'Y-m-d' 格式的日期
     * @return array 包含各项收入和总收入的数组
     */
    public function getRevenueStats(string $date): array
    {
        $revenue = [
            'registration' => 0, 'lab_test' => 0, 'imaging_exam' => 0,
            'prescription' => 0, 'disposal' => 0, 'total' => 0
        ];
        try {
            // 挂号费
            $stmt_reg = $this->pdo->prepare("SELECT SUM(registration_fee_at_order) FROM appointments WHERE appointment_date = :app_date AND payment_status = 'paid'");
            $stmt_reg->execute([':app_date' => $date]);
            $revenue['registration'] = (float)$stmt_reg->fetchColumn();

            // 检验费
            $stmt_lab = $this->pdo->prepare("SELECT SUM(olt.price_at_order) FROM ordered_lab_tests olt JOIN appointments a ON olt.appointment_id = a.id WHERE a.appointment_date = :app_date AND olt.status != 'pending' AND olt.status != 'cancelled' AND olt.status != 'refunded'");
            $stmt_lab->execute([':app_date' => $date]);
            $revenue['lab_test'] = (float)$stmt_lab->fetchColumn();
            
            // 检查费
            $stmt_img = $this->pdo->prepare("SELECT SUM(oie.price_at_order) FROM ordered_imaging_exams oie JOIN appointments a ON oie.appointment_id = a.id WHERE a.appointment_date = :app_date AND oie.status != 'pending' AND oie.status != 'cancelled' AND oie.status != 'refunded'");
            $stmt_img->execute([':app_date' => $date]);
            $revenue['imaging_exam'] = (float)$stmt_img->fetchColumn();

            // 药品费
            $stmt_presc = $this->pdo->prepare("SELECT SUM(pr.total_price) FROM prescriptions pr JOIN appointments a ON pr.appointment_id = a.id WHERE a.appointment_date = :app_date AND pr.payment_status = 'paid'");
            $stmt_presc->execute([':app_date' => $date]);
            $revenue['prescription'] = (float)$stmt_presc->fetchColumn();

            // 处置费
            $stmt_disp = $this->pdo->prepare("SELECT SUM(odi.price_at_order * odi.quantity) FROM ordered_disposal_items odi JOIN appointments a ON odi.appointment_id = a.id WHERE a.appointment_date = :app_date AND odi.status != 'pending' AND odi.status != 'cancelled' AND odi.status != 'refunded'");
            $stmt_disp->execute([':app_date' => $date]);
            $revenue['disposal'] = (float)$stmt_disp->fetchColumn();

            $revenue['total'] = array_sum($revenue);
            return $revenue;

        } catch (PDOException $e) {
            error_log("获取收入统计失败: " . $e->getMessage());
            return $revenue;
        }
    }

    /**
     * 获取系统实体统计数据 (用户、科室等)。
     * @return array 包含各类实体数量的数组
     */
    public function getSystemEntityCounts(): array
    {
        $counts = [
            'users' => ['total' => 0, 'doctor' => 0, 'nurse' => 0],
            'departments' => ['total' => 0, 'outpatient' => 0, 'emergency' => 0],
            'lab_items' => 0,
            'imaging_items' => 0,
        ];
        try {
            $counts['users']['total'] = (int)$this->pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
            $counts['users']['doctor'] = (int)$this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'doctor'")->fetchColumn();
            $counts['users']['nurse'] = (int)$this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'nurse'")->fetchColumn();
            
            $counts['departments']['total'] = (int)$this->pdo->query("SELECT COUNT(*) FROM departments")->fetchColumn();
            $counts['departments']['outpatient'] = (int)$this->pdo->query("SELECT COUNT(*) FROM departments WHERE type = 'outpatient'")->fetchColumn();
            $counts['departments']['emergency'] = (int)$this->pdo->query("SELECT COUNT(*) FROM departments WHERE type = 'emergency'")->fetchColumn();

            $counts['lab_items'] = (int)$this->pdo->query("SELECT COUNT(*) FROM lab_test_items")->fetchColumn();
            $counts['imaging_items'] = (int)$this->pdo->query("SELECT COUNT(*) FROM imaging_exam_items")->fetchColumn();
        } catch (PDOException $e) {
            error_log("获取系统实体统计失败: " . $e->getMessage());
        }
        return $counts;
    }

    /**
     * 获取最近7天的趋势数据 (挂号人次和总收入)。
     * @return array 包含 labels, registrationData, revenueData 的数组
     */
    public function getWeeklyTrendData(): array
    {
        $trendData = [
            'labels' => [],
            'registrationData' => [],
            'revenueData' => []
        ];
        try {
            for ($i = 6; $i >= 0; $i--) {
                $date = date('Y-m-d', strtotime("-$i days"));
                $trendData['labels'][] = date('m-d', strtotime($date));
                $trendData['registrationData'][] = $this->getRegistrationStats($date)['total'];
                $trendData['revenueData'][] = $this->getRevenueStats($date)['total'];
            }
        } catch (Exception $e) {
            error_log("获取周趋势数据失败: " . $e->getMessage());
        }
        return $trendData;
    }

    /**
     * [关键修改] 获取特定医生的、更详细的当日统计数据。
     * @param int $doctorId 医生用户ID
     * @param string $date 'Y-m-d' 格式的日期
     * @return array
     */
    public function getDoctorTodayDetailedStats(int $doctorId, string $date): array
    {
        $stats = [
            'patients_seen' => ['total' => 0, 'outpatient' => 0, 'emergency' => 0],
            'revenue' => ['registration' => 0, 'lab_test' => 0, 'imaging_exam' => 0, 'prescription' => 0, 'disposal' => 0, 'total' => 0]
        ];

        try {
            // 1. 诊毕人次统计 (按门诊/急诊分类)
            $sql_seen = "SELECT 
                            COUNT(*) as total,
                            SUM(CASE WHEN initial_department_type = 'outpatient' THEN 1 ELSE 0 END) as outpatient,
                            SUM(CASE WHEN initial_department_type = 'emergency' THEN 1 ELSE 0 END) as emergency
                         FROM appointments 
                         WHERE doctor_id = :doctor_id 
                           AND status IN ('consultation_completed', 'treatment_completed') 
                           AND appointment_date = :app_date";
            $stmt_seen = $this->pdo->prepare($sql_seen);
            $stmt_seen->execute([':doctor_id' => $doctorId, ':app_date' => $date]);
            $patients_seen_data = $stmt_seen->fetch(PDO::FETCH_ASSOC);
            if ($patients_seen_data) {
                $stats['patients_seen'] = $patients_seen_data;
            }

            // 2. 产生费用统计 (分项)
            // 挂号费 (只计算该医生接诊的)
            $stmt_reg = $this->pdo->prepare("SELECT SUM(registration_fee_at_order) FROM appointments WHERE doctor_id = :doctor_id AND appointment_date = :app_date AND payment_status = 'paid'");
            $stmt_reg->execute([':doctor_id' => $doctorId, ':app_date' => $date]);
            $stats['revenue']['registration'] = (float)$stmt_reg->fetchColumn();
            
            // 其他费用
            $stmt_lab = $this->pdo->prepare("SELECT SUM(price_at_order) FROM ordered_lab_tests WHERE ordered_by_doctor_id = :doctor_id AND DATE(created_at) = :created_date AND status NOT IN ('pending', 'cancelled', 'refunded')");
            $stmt_lab->execute([':doctor_id' => $doctorId, ':created_date' => $date]);
            $stats['revenue']['lab_test'] = (float)$stmt_lab->fetchColumn();

            $stmt_img = $this->pdo->prepare("SELECT SUM(price_at_order) FROM ordered_imaging_exams WHERE ordered_by_doctor_id = :doctor_id AND DATE(created_at) = :created_date AND status NOT IN ('pending', 'cancelled', 'refunded')");
            $stmt_img->execute([':doctor_id' => $doctorId, ':created_date' => $date]);
            $stats['revenue']['imaging_exam'] = (float)$stmt_img->fetchColumn();

            $stmt_presc = $this->pdo->prepare("SELECT SUM(total_price) FROM prescriptions WHERE doctor_id = :doctor_id AND DATE(created_at) = :created_date AND payment_status = 'paid'");
            $stmt_presc->execute([':doctor_id' => $doctorId, ':created_date' => $date]);
            $stats['revenue']['prescription'] = (float)$stmt_presc->fetchColumn();
            
            $stmt_disp = $this->pdo->prepare("SELECT SUM(price_at_order * quantity) FROM ordered_disposal_items WHERE ordered_by_doctor_id = :doctor_id AND DATE(created_at) = :created_date AND status NOT IN ('pending', 'cancelled', 'refunded')");
            $stmt_disp->execute([':doctor_id' => $doctorId, ':created_date' => $date]);
            $stats['revenue']['disposal'] = (float)$stmt_disp->fetchColumn();

            // 计算总费用
            $stats['revenue']['total'] = $stats['revenue']['registration'] + $stats['revenue']['lab_test'] + $stats['revenue']['imaging_exam'] + $stats['revenue']['prescription'] + $stats['revenue']['disposal'];

        } catch (PDOException $e) {
            error_log("获取医生当日详细统计失败 (医生ID: {$doctorId}): " . $e->getMessage());
        }
        return $stats;
    }
}
