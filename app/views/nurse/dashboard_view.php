<?php
// 文件路径: app/views/nurse/dashboard_view.php
// 描述: 护士工作台 - 患者查询及待执行处置列表 (版本4 - 添加按患者ID搜索选项)

// 由 NurseController 中的 nurse_dashboard 函数加载
// 控制器应传递:
// $page_title
// $search_term 
// $search_type 
// $patients_found (查询到的患者列表，每个元素应包含 patient_uid)
// $awaiting_execution_disposals (待执行的处置项目列表，每个元素应包含 patient_uid)

$current_search_term = $search_term ?? '';
$current_search_type = $search_type ?? 'outpatient_id';

$status_map_display_nurse = [
    'awaiting_execution' => '等待执行',
    'completed' => '已完成',
    'cancelled' => '已取消',
    'pending' => '待收费' 
];
$gender_map_display_nurse = ['male' => '男', 'female' => '女', 'other' => '其他'];

?>
<div class="nurse-content dashboard-container">
    <h2><?php echo htmlspecialchars($page_title ?? '护士工作台'); ?></h2>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['info_message'])): ?>
        <div class="message info-message"><?php echo htmlspecialchars($_SESSION['info_message']); unset($_SESSION['info_message']); ?></div>
    <?php endif; ?>

    <fieldset class="form-fieldset">
        <legend>患者查询</legend>
        <form action="<?php echo APP_BASE_URL; ?>index.php" method="GET" class="form-inline search-patient-form-nurse">
            <input type="hidden" name="page" value="nurse_dashboard">
            <div class="form-group">
                <label for="search_type_nurse">查询类型:</label>
                <select name="search_type" id="search_type_nurse" class="form-control-sm">
                    <option value="outpatient_id" <?php echo ($current_search_type === 'outpatient_id') ? 'selected' : ''; ?>>门诊号</option>
                    <option value="patient_uid" <?php echo ($current_search_type === 'patient_uid') ? 'selected' : ''; ?>>患者ID</option> <option value="id_card" <?php echo ($current_search_type === 'id_card') ? 'selected' : ''; ?>>身份证号</option>
                    <option value="name" <?php echo ($current_search_type === 'name') ? 'selected' : ''; ?>>患者姓名</option>
                </select>
            </div>
            <div class="form-group">
                <label for="search_term_nurse">查询内容:</label>
                <input type="text" id="search_term_nurse" name="search_term" value="<?php echo htmlspecialchars($current_search_term); ?>" placeholder="输入查询内容" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">查询患者</button>
            <?php if (!empty($current_search_term)): ?>
                <a href="<?php echo APP_BASE_URL; ?>index.php?page=nurse_dashboard" class="btn btn-secondary btn-sm">清空查询</a>
            <?php endif; ?>
        </form>
    </fieldset>

    <?php if (!empty($search_term) && !empty($patients_found)): ?>
        <h4 style="margin-top: 20px;">患者查询结果:</h4>
        <div class="table-responsive">
            <table class="table-styled patient-search-results-nurse">
                <thead>
                    <tr>
                        <th>患者ID</th>
                        <th>姓名</th>
                        <th>性别</th>
                        <th>年龄</th>
                        <th>身份证号</th>
                        <th>门诊号 (最近就诊)</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($patients_found as $patient): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($patient['patient_uid'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($patient['name']); ?></td>
                            <td><?php echo htmlspecialchars($gender_map_display_nurse[$patient['gender']] ?? $patient['gender']); ?></td>
                            <td><?php echo htmlspecialchars($patient['age']); ?></td>
                            <td><?php echo htmlspecialchars($patient['id_card_number'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($patient['full_outpatient_id'] ?? 'N/A'); ?></td>
                            <td>
                                <?php 
                                $record_page_url = APP_BASE_URL . 'index.php?page=nurse_patient_record&patient_id=' . ($patient['id'] ?? $patient['patient_id']); // 确保使用正确的患者表主键ID
                                if (isset($patient['appointment_id'])) {
                                    $record_page_url .= '&appointment_id=' . $patient['appointment_id'];
                                }
                                ?>
                                <a href="<?php echo $record_page_url; ?>" class="btn btn-sm btn-info">查看/录入护理记录</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif (!empty($search_term) && empty($patients_found) && !isset($_SESSION['info_message']) && !isset($_SESSION['error_message'])): ?>
        <div class="message info-message" style="margin-top: 20px;">未找到符合条件的患者。</div>
    <?php endif; ?>

    <?php if (empty($search_term)): ?>
        <div class="pending-disposals-section" style="margin-top: 30px;">
            <h4>待执行处置项目</h4>
            <?php if (!empty($awaiting_execution_disposals)): ?>
                <div class="table-responsive">
                    <table class="table-styled">
                        <thead>
                            <tr>
                                <th>处置单ID</th>
                                <th>患者唯一ID</th>
                                <th>患者姓名</th>
                                <th>门诊号</th>
                                <th>处置项目</th>
                                <th>数量</th>
                                <th>开单医生</th>
                                <th>开单时间</th>
                                <th>备注</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($awaiting_execution_disposals as $item): ?>
                                <tr>
                                    <td>#<?php echo htmlspecialchars($item['ordered_disposal_item_id']); ?></td>
                                    <td><?php echo htmlspecialchars($item['patient_uid'] ?? 'N/A'); ?></td>
                                    <td>
                                        <a href="<?php echo APP_BASE_URL . 'index.php?page=nurse_patient_record&patient_id=' . htmlspecialchars($item['patient_id']) . '&appointment_id=' . htmlspecialchars($item['appointment_id']); ?>">
                                            <?php echo htmlspecialchars($item['patient_name']); ?>
                                        </a>
                                    </td>
                                    <td><?php echo htmlspecialchars($item['full_outpatient_id']); ?></td>
                                    <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                                    <td><?php echo htmlspecialchars($item['quantity']); ?></td>
                                    <td><?php echo htmlspecialchars($item['ordered_by_doctor_name']); ?></td>
                                    <td><?php echo htmlspecialchars(format_datetime_for_display($item['order_time'])); ?></td>
                                    <td><?php echo nl2br(htmlspecialchars($item['doctor_notes'] ?? '')); ?></td>
                                    <td>
                                        <form action="<?php echo APP_BASE_URL; ?>index.php?page=nurse_execute_disposal_action" method="POST" onsubmit="return confirm('确认执行此处置项目吗？');">
                                            <input type="hidden" name="ordered_disposal_item_id" value="<?php echo htmlspecialchars($item['ordered_disposal_item_id']); ?>">
                                            <button type="submit" class="btn btn-xs btn-success">标记为已执行</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p>当前没有待执行的处置项目。</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<style>
    .search-patient-form-nurse { margin-bottom: 25px; padding: 15px; background-color: var(--bg-color-table-row-even); border-radius: 5px; }
    .search-patient-form-nurse .form-group { margin-right: 15px; margin-bottom: 10px; }
    .search-patient-form-nurse label { margin-right: 5px; font-weight: normal; }
    .patient-search-results-nurse th, .patient-search-results-nurse td { font-size: 0.9em; }
    .btn-xs { padding: 0.2rem 0.4rem; font-size: 0.75rem; line-height: 1.5; border-radius: 0.2rem; }
</style>
