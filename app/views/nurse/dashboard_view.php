<?php
// 文件路径: app/views/nurse/dashboard_view.php
// 描述: 护士工作台 - 患者查询视图

// 由 NurseController 中的 nurse_dashboard 函数加载
// 控制器应传递:
// $page_title
// $search_term (当前的搜索词)
// $search_type (当前的搜索类型)
// $patients_found (查询到的患者列表，每个元素应包含足够的信息以生成链接)

$current_search_term = $search_term ?? '';
$current_search_type = $search_type ?? 'outpatient_id';
?>
<div class="nurse-content dashboard-container">
    <h2><?php echo htmlspecialchars($page_title ?? '护士工作台 - 患者查询'); ?></h2>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['info_message'])): ?>
        <div class="message info-message"><?php echo htmlspecialchars($_SESSION['info_message']); unset($_SESSION['info_message']); ?></div>
    <?php endif; ?>

    <form action="<?php echo APP_BASE_URL; ?>index.php" method="GET" class="form-inline search-patient-form-nurse">
        <input type="hidden" name="page" value="nurse_dashboard">
        <div class="form-group">
            <label for="search_type_nurse">查询类型:</label>
            <select name="search_type" id="search_type_nurse" class="form-control-sm">
                <option value="outpatient_id" <?php echo ($current_search_type === 'outpatient_id') ? 'selected' : ''; ?>>门诊号</option>
                <option value="id_card" <?php echo ($current_search_type === 'id_card') ? 'selected' : ''; ?>>身份证号</option>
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

    <?php if (!empty($search_term) && !empty($patients_found)): ?>
        <h4 style="margin-top: 20px;">查询结果:</h4>
        <div class="table-responsive">
            <table class="table-styled patient-search-results-nurse">
                <thead>
                    <tr>
                        <th>患者ID</th>
                        <th>姓名</th>
                        <th>性别</th>
                        <th>年龄</th>
                        <th>身份证号</th>
                        <th>门诊号 (本次就诊)</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($patients_found as $patient): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($patient['id']); ?></td>
                            <td><?php echo htmlspecialchars($patient['name']); ?></td>
                            <td><?php echo htmlspecialchars(($patient['gender'] === 'male' ? '男' : ($patient['gender'] === 'female' ? '女' : '其他'))); ?></td>
                            <td><?php echo htmlspecialchars($patient['age']); ?></td>
                            <td><?php echo htmlspecialchars($patient['id_card_number'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($patient['full_outpatient_id'] ?? 'N/A'); // 如果是通过门诊号查到的，这里会有值 ?></td>
                            <td>
                                <?php 
                                // 链接到护理记录页面，如果通过门诊号查到，则传递 appointment_id
                                $record_page_url = APP_BASE_URL . 'index.php?page=nurse_patient_record&patient_id=' . $patient['id'];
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
</div>
<style>
    .search-patient-form-nurse { margin-bottom: 25px; padding: 15px; background-color: var(--bg-color-table-row-even); border-radius: 5px; }
    .search-patient-form-nurse .form-group { margin-right: 15px; margin-bottom: 10px; }
    .search-patient-form-nurse label { margin-right: 5px; font-weight: normal; }
    .patient-search-results-nurse th, .patient-search-results-nurse td { font-size: 0.9em; }
</style>
