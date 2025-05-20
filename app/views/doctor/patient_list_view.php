<?php
// 文件路径: app/views/doctor/patient_list_view.php
// 描述: 医生工作站 - 患者列表视图

// 由 DoctorController 中的 doctor_patient_list 函数加载
// 控制器应传递:
// $page_title
// $patients_awaiting (等待就诊的患者列表)
// $current_department_name (当前工作的科室名称)
// $current_department_id (当前工作的科室ID)

$gender_map = [
    'male' => '男',
    'female' => '女',
    'other' => '其他'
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


    <div class="patient-list-actions">
        <button onclick="refreshPatientList()" class="btn btn-info">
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
                        <th>门诊号</th>
                        <th>姓名</th>
                        <th>性别</th>
                        <th>年龄</th>
                        <th>挂号时间</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($patients_awaiting as $index => $patient_appt): ?>
                        <tr>
                            <td><?php echo $index + 1; ?></td>
                            <td><?php echo htmlspecialchars($patient_appt['full_outpatient_id']); ?></td>
                            <td><?php echo htmlspecialchars($patient_appt['patient_name']); ?></td>
                            <td><?php echo htmlspecialchars($gender_map[$patient_appt['patient_gender']] ?? $patient_appt['patient_gender']); ?></td>
                            <td><?php echo htmlspecialchars($patient_appt['patient_age']); ?></td>
                            <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($patient_appt['registration_time']))); ?></td>
                            <td>
                                <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_consultation&appointment_id=<?php echo $patient_appt['appointment_id']; ?>" class="btn btn-sm btn-success">开始就诊</a>
                                </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="message info-message" style="margin-top: 20px;">当前科室没有等待就诊的患者。</div>
    <?php endif; ?>
</div>

<style>
    .patient-list-container h2 {
        margin-bottom: 10px;
    }
    .patient-list-container > p { /* 当前科室信息行 */
        margin-bottom: 20px;
        font-size: 1.1em;
        color: var(--text-color-secondary);
    }
    .patient-list-actions {
        margin-bottom: 20px;
        text-align: right;
    }
    .table-responsive {
        overflow-x: auto; /* 确保小屏幕上表格可以横向滚动 */
    }
    .patient-table th, .patient-table td {
        white-space: nowrap; /* 防止单元格内容换行，配合 overflow-x */
    }
    .btn-outline-secondary {
        color: var(--text-color-secondary);
        border-color: var(--border-color-input);
    }
    .btn-outline-secondary:hover {
        background-color: var(--bg-color-table-row-hover);
        color: var(--text-color-primary);
    }
    .btn-info {
        background-color: #17a2b8; /* 示例颜色，可替换为CSS变量 */
        border-color: #17a2b8;
        color: white;
    }
    .btn-info:hover {
        background-color: #138496;
        border-color: #117a8b;
    }
</style>

<script>
    function refreshPatientList() {
        // 简单地重新加载当前页面
        window.location.reload();
    }
</script>
