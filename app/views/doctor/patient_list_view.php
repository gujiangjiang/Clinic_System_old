<?php
// 文件路径: app/views/doctor/patient_list_view.php
// 描述: 医生工作站 - 患者列表视图 (版本2 - 添加状态筛选)
// 基于版本2，仅添加就诊序号列

// 由 DoctorController 中的 doctor_patient_list 函数加载
// $page_title, $patients_awaiting (或 $patients_for_doctor), 
// $current_department_name, $current_department_id,
// $status_filter_param (当前激活的筛选器) 由控制器传递
// 确保 $patients_awaiting 数组中的每个元素都包含 'department_visit_sequence'

$gender_map = ['male' => '男', 'female' => '女', 'other' => '其他'];
$current_filter = $status_filter_param ?? 'pending'; // 默认筛选 "未诊"

$status_filters = [
    'pending' => '未诊患者', // awaiting_consultation
    'in_consultation' => '就诊中',
    'completed_today' => '今日已诊' // consultation_completed for today
];

?>
<div class="doctor-content patient-list-container">
    <h2><?php echo htmlspecialchars($page_title ?? '患者列表'); ?></h2>
    <p>当前科室: <strong><?php echo htmlspecialchars($current_department_name ?? '未选择'); ?></strong>
        <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_switch_department" class="btn btn-sm btn-outline-secondary" style="margin-left: 15px;">切换科室</a>
    </p>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['info_message'])): ?>
        <div class="message info-message"><?php echo $_SESSION['info_message']; unset($_SESSION['info_message']); ?></div>
    <?php endif; ?>

    <div class="patient-list-controls">
        <div class="status-filters">
            <span>筛选:</span>
            <?php foreach ($status_filters as $key => $label): ?>
                <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_patient_list&status_filter=<?php echo $key; ?>"
                   class="btn btn-sm <?php echo ($current_filter === $key) ? 'btn-primary active' : 'btn-outline-primary'; ?>">
                    <?php echo htmlspecialchars($label); ?>
                </a>
            <?php endforeach; ?>
        </div>
        <button onclick="refreshPatientList()" class="btn btn-info btn-sm">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-arrow-clockwise" viewBox="0 0 16 16" style="margin-right: 5px; vertical-align: text-bottom;">
                <path fill-rule="evenodd" d="M8 3a5 5 0 1 0 4.546 2.914.5.5 0 0 1 .908-.417A6 6 0 1 1 8 2z"/>
                <path d="M8 4.466V.534a.25.25 0 0 1 .41-.192l2.36 1.966c.12.1.12.284 0 .384L8.41 4.658A.25.25 0 0 1 8 4.466"/>
            </svg>
            刷新列表
        </button>
    </div>

    <?php if (!empty($patients_awaiting)): ?>
        <div class="table-responsive">
            <table class="table-styled patient-table">
                <thead>
                    <tr>
                        <th>序号</th>
                        <th>就诊序号</th> <th>门诊号</th>
                        <th>姓名</th>
                        <th>性别</th>
                        <th>年龄</th>
                        <th>挂号时间</th>
                        <th>就诊状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($patients_awaiting as $index => $patient_appt): ?>
                        <tr>
                            <td><?php echo $index + 1; ?></td>
                            <td><?php echo htmlspecialchars($patient_appt['department_visit_sequence'] ?? 'N/A'); ?></td> <td><?php echo htmlspecialchars($patient_appt['full_outpatient_id']); ?></td>
                            <td><?php echo htmlspecialchars($patient_appt['patient_name']); ?></td>
                            <td><?php echo htmlspecialchars($gender_map[$patient_appt['patient_gender']] ?? $patient_appt['patient_gender']); ?></td>
                            <td><?php echo htmlspecialchars($patient_appt['patient_age']); ?></td>
                            <td><?php echo htmlspecialchars(format_datetime_for_display($patient_appt['registration_time'])); ?></td>
                            <td>
                                <span class="status-<?php echo htmlspecialchars($patient_appt['appointment_status']); ?>">
                                    <?php 
                                        $status_display_map = [
                                            'awaiting_consultation' => '等待就诊',
                                            'in_consultation' => '就诊中',
                                            'consultation_completed' => '就诊完毕'
                                        ];
                                        echo htmlspecialchars($status_display_map[$patient_appt['appointment_status']] ?? $patient_appt['appointment_status']);
                                    ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($patient_appt['appointment_status'] === 'awaiting_consultation' || $patient_appt['appointment_status'] === 'in_consultation'): ?>
                                    <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_consultation&appointment_id=<?php echo $patient_appt['appointment_id']; ?>" 
                                       class="btn btn-sm <?php echo $patient_appt['appointment_status'] === 'in_consultation' ? 'btn-warning' : 'btn-success'; ?>">
                                        <?php echo $patient_appt['appointment_status'] === 'in_consultation' ? '继续就诊' : '开始就诊'; ?>
                                    </a>
                                <?php elseif ($patient_appt['appointment_status'] === 'consultation_completed'): ?>
                                     <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_consultation&appointment_id=<?php echo $patient_appt['appointment_id']; ?>" 
                                       class="btn btn-sm btn-outline-info">查看病历</a>
                                <?php else: ?>
                                    <span class="text-muted">--</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="message info-message" style="margin-top: 20px;">当前筛选条件下没有患者。</div>
    <?php endif; ?>
</div>

<style>
    /* ... (之前的内联CSS样式保持不变) ... */
    .patient-list-controls {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
        flex-wrap: wrap; /* 允许换行 */
        gap: 10px;
    }
    .status-filters {
        display: flex;
        gap: 10px; /* 筛选按钮之间的间距 */
        align-items: center;
    }
    .status-filters span {
        margin-right: 5px;
        font-weight: 500;
        color: var(--text-color-secondary);
    }
    .btn-outline-primary {
        color: var(--link-color);
        border-color: var(--link-color);
    }
    .btn-outline-primary:hover, .btn-outline-primary.active {
        color: #fff;
        background-color: var(--link-color);
        border-color: var(--link-color);
    }
    /* 确保状态标记颜色在 style.css 中定义 */
</style>

<script>
    function refreshPatientList() {
        // 重新加载当前页面，保留当前的GET参数 (包括 status_filter)
        window.location.href = window.location.href;
    }
</script>
