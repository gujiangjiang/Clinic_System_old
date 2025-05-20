<?php
// 文件路径: app/views/receptionist/register_view.php
// 描述: 挂号收费主界面 (患者查询、登记、挂号)

// 由 ReceptionController 中的 reception_register_form 函数加载
// 控制器应传递:
// $page_title
// $departments (用于挂号科室选择)
// $patient_data (查询到的患者信息，可选)
// $search_message (患者查询结果消息，可选)
// $appointment_success_message, $appointment_error_message (挂号结果消息，可选)

// 从会话中获取可能由控制器设置的表单回填数据
$form_input = $_SESSION['form_input_data'] ?? [];
unset($_SESSION['form_input_data']); // 用后即焚

// 如果有查询到的患者数据，则优先使用它填充表单
// 否则，使用表单回填数据（如果存在），最后才是空值
$patient_id_val = $patient_data['id'] ?? ($form_input['patient_id'] ?? '');
$id_card_val = $patient_data['id_card_number'] ?? ($form_input['id_card_number'] ?? '');
$name_val = $patient_data['name'] ?? ($form_input['name'] ?? '');
$age_val = $patient_data['age'] ?? ($form_input['age'] ?? '');
$gender_val = $patient_data['gender'] ?? ($form_input['gender'] ?? '');
$address_val = $patient_data['address'] ?? ($form_input['address'] ?? '');
$marital_status_val = $patient_data['marital_status'] ?? ($form_input['marital_status'] ?? '');
$phone_number_val = $patient_data['phone_number'] ?? ($form_input['phone_number'] ?? '');
$occupation_val = $patient_data['occupation'] ?? ($form_input['occupation'] ?? '');
$work_unit_val = $patient_data['work_unit'] ?? ($form_input['work_unit'] ?? '');

$selected_department_id = $form_input['department_id_to_register'] ?? null;

$gender_options = [
    'male' => '男',
    'female' => '女',
    'other' => '其他'
];
$marital_status_options = [
    'single' => '未婚',
    'married' => '已婚',
    'divorced' => '离异',
    'widowed' => '丧偶',
    'unknown' => '未知'
];

// 用于模拟显示最近一次挂号信息，以便进行“缴费确认”
$last_appointment_info = null;
if (isset($_SESSION['last_successful_appointment'])) {
    $last_appointment_info = $_SESSION['last_successful_appointment'];
    // unset($_SESSION['last_successful_appointment']); // 根据需要决定是否显示后即焚
}
// 或者，如果挂号成功消息中包含了门诊号和预约ID，也可以利用它
if ($appointment_success_message && strpos($appointment_success_message, "门诊号:") !== false) {
    // 这是一个简化的提取，实际应用中应从控制器传递更结构化的数据
    // preg_match("/门诊号: (\S+)/", $appointment_success_message, $matches_outpatient);
    // preg_match("/预约ID (\d+)/", $appointment_success_message, $matches_appid); // 假设消息格式
    // if(isset($matches_outpatient[1])) $temp_outpatient_id = $matches_outpatient[1];
    // if(isset($matches_appid[1])) $temp_appointment_id = $matches_appid[1];
}


?>
<div class="reception-content">
    <h2><?php echo htmlspecialchars($page_title ?? '患者挂号登记'); ?></h2>

    <fieldset class="form-fieldset">
        <legend>患者查询 (通过身份证号)</legend>
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_search_patient_action" method="POST" class="form-inline">
            <div class="form-group">
                <label for="id_card_number_search">身份证号:</label>
                <input type="text" id="id_card_number_search" name="id_card_number_search" value="<?php echo htmlspecialchars($id_card_val); // 如果有查询结果，也显示在这里 ?>" placeholder="输入身份证号查询">
            </div>
            <button type="submit" class="btn btn-info btn-sm">查询患者</button>
        </form>
        <?php if (isset($search_message)): ?>
            <div class="message <?php echo $search_message['type'] === 'error' ? 'error-message' : ($search_message['type'] === 'success' ? 'success-message' : 'info-message'); ?>" style="margin-top:10px;">
                <?php echo htmlspecialchars($search_message['text']); ?>
            </div>
        <?php endif; ?>
    </fieldset>

    <?php if (isset($appointment_success_message)): ?>
        <div class="message success-message"><?php echo $appointment_success_message; ?></div>
    <?php endif; ?>
    <?php if (isset($appointment_error_message)): ?>
        <div class="message error-message"><?php echo $appointment_error_message; ?></div>
    <?php endif; ?>

    <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_process_registration_action" method="POST" class="form-styled patient-registration-form">
        <input type="hidden" name="patient_id" value="<?php echo htmlspecialchars($patient_id_val); ?>">

        <fieldset class="form-fieldset">
            <legend><?php echo $patient_id_val ? '患者信息 (已查到记录，请核对)' : '新患者信息登记'; ?></legend>
            <div class="form-grid">
                <div class="form-group">
                    <label for="name">姓名 <span class="required">*</span></label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($name_val); ?>" required>
                </div>
                <div class="form-group">
                    <label for="age">年龄 <span class="required">*</span></label>
                    <input type="number" id="age" name="age" value="<?php echo htmlspecialchars($age_val); ?>" required min="0" max="150">
                </div>
                <div class="form-group">
                    <label for="gender">性别 <span class="required">*</span></label>
                    <select id="gender" name="gender" required>
                        <option value="">--选择--</option>
                        <?php foreach($gender_options as $key => $value): ?>
                            <option value="<?php echo $key; ?>" <?php echo ($gender_val === $key) ? 'selected' : ''; ?>><?php echo $value; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="id_card_number">身份证号</label>
                    <input type="text" id="id_card_number" name="id_card_number" value="<?php echo htmlspecialchars($id_card_val); ?>">
                </div>
                <div class="form-group">
                    <label for="phone_number">手机号码</label>
                    <input type="tel" id="phone_number" name="phone_number" value="<?php echo htmlspecialchars($phone_number_val); ?>">
                </div>
                 <div class="form-group">
                    <label for="marital_status">婚姻状况</label>
                    <select id="marital_status" name="marital_status">
                        <option value="">--选择--</option>
                         <?php foreach($marital_status_options as $key => $value): ?>
                            <option value="<?php echo $key; ?>" <?php echo ($marital_status_val === $key) ? 'selected' : ''; ?>><?php echo $value; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group form-group-full-width">
                    <label for="address">联系地址</label>
                    <input type="text" id="address" name="address" value="<?php echo htmlspecialchars($address_val); ?>">
                </div>
                <div class="form-group">
                    <label for="occupation">职业</label>
                    <input type="text" id="occupation" name="occupation" value="<?php echo htmlspecialchars($occupation_val); ?>">
                </div>
                <div class="form-group">
                    <label for="work_unit">工作单位</label>
                    <input type="text" id="work_unit" name="work_unit" value="<?php echo htmlspecialchars($work_unit_val); ?>">
                </div>
            </div>
        </fieldset>

        <fieldset class="form-fieldset">
            <legend>挂号信息</legend>
            <div class="form-group">
                <label for="department_id_to_register">选择挂号科室 <span class="required">*</span></label>
                <select id="department_id_to_register" name="department_id_to_register" required>
                    <option value="">-- 请选择科室 --</option>
                    <?php if (!empty($departments)): ?>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo htmlspecialchars($dept['id']); ?>" <?php echo ($selected_department_id == $dept['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($dept['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="" disabled>暂无可用科室</option>
                    <?php endif; ?>
                </select>
            </div>
        </fieldset>

        <div class="form-actions">
            <button type="submit" class="btn btn-success btn-lg">登记并挂号 (等待缴费)</button>
        </div>
    </form>

    <?php
    // 简化：如果最近一次挂号成功，显示一个模拟缴费按钮
    // 实际应用中，这里应该是一个待缴费列表或通过门诊号查询后操作
    if ($appointment_success_message && preg_match("/门诊号: (\S+).*预约ID (\d+)/", $appointment_success_message, $matches)) {
        $display_outpatient_id = $matches[1];
        $display_appointment_id = $matches[2];
    ?>
    <fieldset class="form-fieldset payment-confirmation-section">
        <legend>缴费确认 (模拟)</legend>
        <p>患者 <strong><?php echo htmlspecialchars($name_val); ?></strong> (门诊号: <strong><?php echo htmlspecialchars($display_outpatient_id); ?></strong>) 挂号已提交，状态：等待缴费。</p>
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_confirm_payment_action" method="POST" class="form-inline">
            <input type="hidden" name="appointment_id_for_payment" value="<?php echo htmlspecialchars($display_appointment_id); ?>">
            <button type="submit" class="btn btn-primary">确认患者已缴费</button>
        </form>
    </fieldset>
    <?php } ?>

</div>

<style>
    .reception-content h2 { margin-bottom: 20px; }
    .form-fieldset {
        border: 1px solid var(--border-color-light);
        padding: 15px 20px;
        margin-bottom: 25px;
        border-radius: 5px;
    }
    .form-fieldset legend {
        font-weight: bold;
        color: var(--text-color-primary);
        padding: 0 10px;
        font-size: 1.1em;
    }
    .form-inline { display: flex; align-items: flex-end; gap: 10px; }
    .form-inline .form-group { margin-bottom: 0; } /* 移除内联表单组的底部边距 */

    .form-styled.patient-registration-form .form-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); /* 响应式列 */
        gap: 15px 20px; /* 行间距 列间距 */
    }
    .form-styled.patient-registration-form .form-group-full-width {
        grid-column: 1 / -1; /* 占满整行 */
    }
    .form-actions { text-align: center; margin-top: 20px; }
    .btn-lg { padding: 12px 25px; font-size: 1.1em; }

    .payment-confirmation-section {
        margin-top: 30px;
        background-color: var(--bg-color-table-row-even); /* 淡色背景以区分 */
    }
    .payment-confirmation-section p { margin-bottom: 15px; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // 身份证输入后，如果查询到结果，可以考虑禁用某些字段或高亮显示
    const idCardInput = document.getElementById('id_card_number');
    const patientIdField = document.querySelector('input[name="patient_id"]');

    if (idCardInput && patientIdField) {
        if (patientIdField.value !== '') { // 如果 patient_id 有值，说明是老患者
            // 可以考虑让姓名、性别、年龄等字段只读，或给出提示
            // document.getElementById('name').readOnly = true;
            // document.getElementById('age').readOnly = true;
            // document.getElementById('gender').disabled = true;
        }
    }

    // 提交前确认 (可选)
    const registrationForm = document.querySelector('.patient-registration-form');
    if (registrationForm) {
        registrationForm.addEventListener('submit', function(event) {
            // 可以添加一些客户端校验逻辑
            const ageInput = document.getElementById('age');
            if (ageInput && (parseInt(ageInput.value) < 0 || parseInt(ageInput.value) > 150)) {
                alert('请输入有效的年龄 (0-150)。');
                event.preventDefault();
                return;
            }
            // 更多校验...
        });
    }
});
</script>
