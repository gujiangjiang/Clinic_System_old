<?php
// 文件路径: app/views/doctor/patient_list_view.php
// 描述: 医生工作站 - 患者列表视图 (版本8 - 就诊序号使用首次挂号科室信息)

// 由 DoctorController 中的 doctor_patient_list 函数加载
// 控制器应传递: 
// $page_title, 
// $patients_awaiting (或 $patients_for_doctor), 
// $current_department_name, (当前医生选择的工作科室名称)
// $current_working_department_type, (当前医生选择的工作科室类型)
// $current_department_id,
// $status_filter_param 
// 确保 $patients_awaiting (或相应变量) 数组中的每个元素都包含:
//   'department_visit_sequence'
//   'initial_department_name' (患者首次挂号时的科室名称)
//   'initial_department_type' (患者首次挂号时的科室类型: 'outpatient' 或 'emergency')

$gender_map = ['male' => '男', 'female' => '女', 'other' => '其他'];

$current_filter = $status_filter_param ?? 'pending'; 

$status_filters = [
    'pending' => '未诊患者', 
    'in_consultation' => '就诊中',
    'completed_today' => '今日已诊' 
];

// 视图接收的患者列表变量，应与控制器传递的名称一致
$patients_to_display = $patients_awaiting ?? []; 

// 科室类型显示映射 (仅用于就诊序号列)
$department_type_display_map_for_sequence = [
    'outpatient' => '门诊',
    'emergency' => '急诊'
];

// 当前工作科室的类型，用于页面顶部的显示 (如果控制器传递了 $current_working_department_type)
// 如果未传递，则默认为空字符串或一个通用值，但这不影响就诊序号列的显示
$current_department_type_text = '';
if (isset($current_working_department_type) && isset($department_type_display_map_for_sequence[$current_working_department_type])) {
    $current_department_type_text = $department_type_display_map_for_sequence[$current_working_department_type];
}

?>
<div class="doctor-content patient-list-container">
    <h2><?php echo htmlspecialchars($page_title ?? '患者列表'); ?></h2>
    <p>当前科室: <strong><?php echo htmlspecialchars($current_department_name ?? '未选择'); ?>
        <?php if (!empty($current_department_type_text)): ?>
            (<?php echo htmlspecialchars($current_department_type_text); ?>)
        <?php endif; ?>
        </strong>
        <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_switch_department" class="btn btn-sm btn-outline-secondary" style="margin-left: 15px;">切换科室</a>
    </p>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['info_message'])): ?>
        <div class="message info-message"><?php echo htmlspecialchars($_SESSION['info_message']); unset($_SESSION['info_message']); ?></div>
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

    <?php if (!empty($patients_to_display)): ?>
        <div class="table-responsive">
            <table class="table-styled patient-table">
                <thead>
                    <tr>
                        <th>序号</th>
                        <th>就诊序号</th> 
                        <th>门诊号</th>
                        <th>姓名</th>
                        <th>性别</th>
                        <th>年龄</th>
                        <th>挂号时间</th>
                        <th>就诊状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($patients_to_display as $index => $patient_appt): ?>
                        <tr>
                            <td><?php echo $index + 1; ?></td>
                            <td>
                                <?php 
                                $visit_sequence_num = htmlspecialchars($patient_appt['department_visit_sequence'] ?? 'N/A');
                                if ($visit_sequence_num !== 'N/A') {
                                    // 使用 initial_department_name 和 initial_department_type
                                    $initial_dept_name = htmlspecialchars($patient_appt['initial_department_name'] ?? '未知科室');
                                    $initial_dept_type_key = $patient_appt['initial_department_type'] ?? ''; 
                                    $initial_dept_type_text = $department_type_display_map[$initial_dept_type_key] ?? '';
                                    
                                    echo $initial_dept_name . $initial_dept_type_text . $visit_sequence_num . '号';
                                } else {
                                    echo 'N/A';
                                }
                                ?>
                            </td> 
                            <td><?php echo htmlspecialchars($patient_appt['full_outpatient_id']); ?></td>
                            <td>
                                <a href="#" class="edit-patient-link" data-patient-id="<?php echo htmlspecialchars($patient_appt['patient_id']); ?>" title="点击编辑患者信息">
                                    <?php echo htmlspecialchars($patient_appt['patient_name']); ?>
                                </a>
                            </td>
                            <td><?php echo htmlspecialchars($gender_map[$patient_appt['patient_gender']] ?? $patient_appt['patient_gender']); ?></td>
                            <td><?php echo htmlspecialchars($patient_appt['patient_age']); ?></td>
                            <td><?php echo htmlspecialchars(format_datetime_for_display($patient_appt['registration_time'] ?? $patient_appt['created_at'] ?? '')); ?></td>
                            <td>
                                <span class="status-<?php echo htmlspecialchars($patient_appt['appointment_status']); ?>">
                                    <?php 
                                        $status_display_map_for_table = [
                                            'awaiting_consultation' => '等待就诊', 
                                            'in_consultation' => '就诊中',
                                            'consultation_completed' => '就诊完毕' 
                                        ];
                                        echo htmlspecialchars($status_display_map_for_table[$patient_appt['appointment_status']] ?? $patient_appt['appointment_status']);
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
    /* 保持您版本2中的原有样式 */
    .patient-list-container .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
    }
    .patient-list-container .page-header h2 {
        margin: 0;
    }
    .patient-list-container .header-info {
        font-size: 0.9em;
        color: var(--text-color-secondary);
    }
    .patient-list-container .header-info strong {
        color: var(--text-color-primary);
    }
    .patient-list-container .header-info .btn-sm {
        margin-left: 15px;
    }
    .patient-list-controls {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
        flex-wrap: wrap; 
        gap: 10px;
    }
    .status-filters {
        display: flex;
        gap: 10px; 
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
    .patient-list-table th, .patient-list-table td {
        font-size: 0.9em;
    }
    .patient-list-table .btn-sm {
        padding: 0.25rem 0.6rem; 
    }
</style>

<script>
    function refreshPatientList() {
        window.location.href = window.location.href;
    }
</script>
