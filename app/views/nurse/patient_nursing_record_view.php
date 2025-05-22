<?php
// 文件路径: app/views/nurse/patient_nursing_record_view.php
// 描述: 患者护理记录页面 (生命体征录入和历史)

// 由 NurseController 中的 nurse_patient_record_page 函数加载
// 控制器应传递:
// $page_title
// $patient (当前患者信息数组)
// $current_appointment_details (当前就诊的预约信息，可选)
// $vital_signs_history (生命体征历史记录数组)

$patient_name = htmlspecialchars($patient['name'] ?? '未知患者');
$patient_id_val = htmlspecialchars($patient['id'] ?? '');
// 如果有当前就诊上下文，则使用该appointment_id，否则可能需要选择或不关联特定appointment
$appointment_id_for_vitals = htmlspecialchars($current_appointment_details['appointment_id'] ?? ($current_appointment_details['id'] ?? null)); 

$gender_map_display = ['male' => '男', 'female' => '女', 'other' => '其他'];
$patient_gender_display = $gender_map_display[$patient['gender']] ?? $patient['gender'];

?>
<div class="nurse-content patient-nursing-record-container">
    <h2><?php echo htmlspecialchars($page_title ?? '患者护理记录'); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=nurse_dashboard" class="btn btn-sm btn-secondary">&laquo; 返回患者查询</a></p>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['warning_message'])): ?>
        <div class="message warning-message"><?php echo htmlspecialchars($_SESSION['warning_message']); unset($_SESSION['warning_message']); ?></div>
    <?php endif; ?>


    <div class="patient-info-bar-nurse">
        <div class="info-item"><strong>姓名:</strong> <?php echo $patient_name; ?></div>
        <div class="info-item"><strong>性别:</strong> <?php echo $patient_gender_display; ?></div>
        <div class="info-item"><strong>年龄:</strong> <?php echo htmlspecialchars($patient['age'] ?? ''); ?> 岁</div>
        <div class="info-item"><strong>身份证号:</strong> <?php echo htmlspecialchars($patient['id_card_number'] ?? '未登记'); ?></div>
        <?php if ($current_appointment_details): ?>
            <div class="info-item"><strong>当前门诊号:</strong> <?php echo htmlspecialchars($current_appointment_details['full_outpatient_id'] ?? 'N/A'); ?></div>
            <div class="info-item"><strong>当前就诊科室:</strong> <?php echo htmlspecialchars($current_appointment_details['department_name'] ?? 'N/A'); ?></div>
        <?php endif; ?>
    </div>

    <?php if ($appointment_id_for_vitals): // 只有在有关联的预约时才显示生命体征录入表单 ?>
    <fieldset class="form-fieldset">
        <legend>记录新生命体征 (本次就诊: #<?php echo $appointment_id_for_vitals; ?>)</legend>
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=nurse_save_vital_signs_action" method="POST" class="form-styled">
            <input type="hidden" name="patient_id" value="<?php echo $patient_id_val; ?>">
            <input type="hidden" name="appointment_id" value="<?php echo $appointment_id_for_vitals; ?>">
            
            <div class="form-grid-col-3">
                <div class="form-group">
                    <label for="recorded_at">记录时间:</label>
                    <input type="datetime-local" id="recorded_at" name="recorded_at" value="<?php echo date('Y-m-d\TH:i'); ?>" class="form-control">
                </div>
                <div class="form-group">
                    <label for="temperature">体温 (°C):</label>
                    <input type="number" step="0.1" id="temperature" name="temperature" class="form-control" placeholder="例如 36.5">
                </div>
                <div class="form-group">
                    <label for="bp_systolic">血压-收缩压 (mmHg):</label>
                    <input type="number" id="bp_systolic" name="bp_systolic" class="form-control" placeholder="例如 120">
                </div>
                <div class="form-group">
                    <label for="bp_diastolic">血压-舒张压 (mmHg):</label>
                    <input type="number" id="bp_diastolic" name="bp_diastolic" class="form-control" placeholder="例如 80">
                </div>
                <div class="form-group">
                    <label for="heart_rate">心率 (次/分):</label>
                    <input type="number" id="heart_rate" name="heart_rate" class="form-control" placeholder="例如 75">
                </div>
                <div class="form-group">
                    <label for="respiratory_rate">呼吸频率 (次/分):</label>
                    <input type="number" id="respiratory_rate" name="respiratory_rate" class="form-control" placeholder="例如 18">
                </div>
                 <div class="form-group">
                    <label for="height">身高 (cm):</label>
                    <input type="number" step="0.1" id="height" name="height" class="form-control" placeholder="例如 170.0">
                </div>
                <div class="form-group">
                    <label for="weight">体重 (kg):</label>
                    <input type="number" step="0.1" id="weight" name="weight" class="form-control" placeholder="例如 65.0">
                </div>
                <div class="form-group">
                    <label for="oxygen_saturation">血氧饱和度 (%):</label>
                    <input type="number" step="0.1" id="oxygen_saturation" name="oxygen_saturation" class="form-control" placeholder="例如 98.0">
                </div>
            </div>
            <div class="form-group" style="grid-column: 1 / -1;"> <label for="notes_vitals">备注:</label>
                <textarea id="notes_vitals" name="notes" rows="2" class="form-control"></textarea>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">保存生命体征</button>
            </div>
        </form>
    </fieldset>
    <?php else: ?>
        <div class="message info-message">请先通过上方查询确定患者的当前有效就诊，或从医生处获取就诊号，才能为本次就诊记录生命体征。</div>
    <?php endif; ?>


    <div class="vital-signs-history" style="margin-top: 30px;">
        <h4>生命体征历史记录 <?php if ($appointment_id_for_vitals) echo "(本次就诊)"; else echo "(全部历史)"; ?></h4>
        <?php if (!empty($vital_signs_history)): ?>
            <div class="table-responsive">
                <table class="table-styled">
                    <thead>
                        <tr>
                            <th>记录时间</th>
                            <?php if (!$appointment_id_for_vitals): ?><th>门诊号</th><?php endif; ?>
                            <th>体温</th>
                            <th>血压</th>
                            <th>心率</th>
                            <th>呼吸</th>
                            <th>身高/体重</th>
                            <th>血氧</th>
                            <th>记录人</th>
                            <th>备注</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($vital_signs_history as $vs): ?>
                            <tr>
                                <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($vs['recorded_at']))); ?></td>
                                <?php if (!$appointment_id_for_vitals): ?><td><?php echo htmlspecialchars($vs['full_outpatient_id'] ?? 'N/A'); ?></td><?php endif; ?>
                                <td><?php echo htmlspecialchars($vs['temperature'] ?? '-'); ?> °C</td>
                                <td><?php echo htmlspecialchars($vs['bp_systolic'] ?? '-'); ?>/<?php echo htmlspecialchars($vs['bp_diastolic'] ?? '-'); ?> mmHg</td>
                                <td><?php echo htmlspecialchars($vs['heart_rate'] ?? '-'); ?> 次/分</td>
                                <td><?php echo htmlspecialchars($vs['respiratory_rate'] ?? '-'); ?> 次/分</td>
                                <td><?php echo htmlspecialchars($vs['height'] ?? '-'); ?>cm / <?php echo htmlspecialchars($vs['weight'] ?? '-'); ?>kg</td>
                                <td><?php echo htmlspecialchars($vs['oxygen_saturation'] ?? '-'); ?> %</td>
                                <td><?php echo htmlspecialchars($vs['nurse_name'] ?? '未知'); ?></td>
                                <td style="white-space: pre-wrap;"><?php echo nl2br(htmlspecialchars($vs['notes'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p>暂无生命体征记录。</p>
        <?php endif; ?>
    </div>
    
    <div class="nursing-actions-section" style="margin-top: 30px;">
        <h4>其他护理操作</h4>
        <p><em>此区域用于显示和执行其他护理任务，如换药、清创、执行医嘱（注射、输液）等。待后续开发。</em></p>
        <?php if ($appointment_id_for_vitals): ?>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_consultation&appointment_id=<?php echo $appointment_id_for_vitals; ?>#orderedItemsContainer" target="_blank" class="btn btn-info btn-sm">查看本次就诊医嘱</a>
        <?php endif; ?>
    </div>


</div>
<style>
    .patient-info-bar-nurse { display: flex; flex-wrap: wrap; gap: 10px 20px; padding: 10px; background-color: var(--bg-color-table-row-even); border-radius: 6px; margin-bottom: 20px; font-size: 0.9em; }
    .patient-info-bar-nurse .info-item { margin-right: 15px; }
    .form-grid-col-3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px 15px; }
</style>
