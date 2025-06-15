<?php
// 文件路径: app/views/lab_technician/dashboard_view.php
// 描述: 检验科工作台 - 待处理检验申请列表视图 (版本3 - 优化单号显示)

// 由 LabTechnicianController 中的 lab_technician_dashboard 函数加载
// 控制器应传递:
// $page_title
// $pending_lab_orders (根据当前筛选状态获取的检验单列表)
// $current_status_filter (当前激活的筛选器键名)


$status_map_display = [
    'awaiting_sample' => '等待采样', // 已缴费，等待检验科处理的第一步
    'sampled' => '已采样/待检验',   // 已采样，等待开始实际检验过程
    'processing' => '检验中',       // 正在进行检验
    'completed' => '已完成',       // 检验完成，结果已出
    'cancelled' => '已取消',       // 申请被取消
    'pending' => '待收费'         // 理论上检验科不应直接看到此状态
];
$gender_map_display = ['male' => '男', 'female' => '女', 'other' => '其他'];

// 定义筛选器
$status_filters_lab = [
    'awaiting_sample' => '等待采样',
    'sampled_and_processing' => '检验中', // 合并 'sampled' 和 'processing'
    'completed' => '今日已完成' // 通常只看当天的已完成，或可加日期选择
];
$current_filter = $current_status_filter ?? 'awaiting_sample'; // 默认筛选

?>
<div class="lab-technician-content dashboard-container">
    <h2><?php echo htmlspecialchars($page_title ?? '检验科工作台'); ?></h2>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <div class="table-actions filter-controls">
        <div class="status-filters">
            <span>筛选状态:</span>
            <?php foreach ($status_filters_lab as $key => $label): ?>
                <a href="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_dashboard&status_filter=<?php echo $key; ?>"
                   class="btn btn-sm <?php echo ($current_filter === $key) ? 'btn-primary active' : 'btn-outline-primary'; ?>">
                    <?php echo htmlspecialchars($label); ?>
                </a>
            <?php endforeach; ?>
        </div>
        <button onclick="window.location.href = '<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_dashboard&status_filter=<?php echo $current_filter; ?>';" class="btn btn-sm btn-info">
             <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-arrow-clockwise" viewBox="0 0 16 16" style="margin-right: 5px; vertical-align: text-bottom;">
                <path fill-rule="evenodd" d="M8 3a5 5 0 1 0 4.546 2.914.5.5 0 0 1 .908-.417A6 6 0 1 1 8 2z"/>
                <path d="M8 4.466V.534a.25.25 0 0 1 .41-.192l2.36 1.966c.12.1.12.284 0 .384L8.41 4.658A.25.25 0 0 1 8 4.466"/>
            </svg>
            刷新列表
        </button>
    </div>

    <?php if (!empty($pending_lab_orders)): ?>
        <div class="table-responsive">
            <table class="table-styled lab-orders-table">
                <thead>
                    <tr>
                        <th>检验单号</th>
                        <th>门诊号</th>
                        <th>患者姓名</th>
                        <th>性别</th>
                        <th>年龄</th>
                        <th>检验项目</th>
                        <th>开单医生</th>
                        <th>开单时间</th>
                        <th>当前状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pending_lab_orders as $order): ?>
                        <tr>
                            <!-- [修改] 显示 order_no，并提供回退方案 -->
                            <td><?php echo htmlspecialchars($order['order_no'] ?? ('#' . $order['ordered_lab_test_id'])); ?></td>
                            <td><?php echo htmlspecialchars($order['full_outpatient_id']); ?></td>
                            <td><?php echo htmlspecialchars($order['patient_name']); ?></td>
                            <td><?php echo htmlspecialchars($gender_map_display[$order['patient_gender']] ?? $order['patient_gender']); ?></td>
                            <td><?php echo htmlspecialchars($order['patient_age']); ?></td>
                            <td><?php echo htmlspecialchars($order['item_name']); ?></td>
                            <td><?php echo htmlspecialchars($order['ordered_by_doctor_name']); ?></td>
                            <td><?php echo htmlspecialchars(format_datetime_for_display($order['order_time'])); ?></td>
                            <td>
                                <span class="status-<?php echo htmlspecialchars($order['status']); ?>">
                                    <?php echo htmlspecialchars($status_map_display[$order['status']] ?? $order['status']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($order['status'] === 'awaiting_sample'): ?>
                                    <form action="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_update_status_action" method="POST" style="display:inline;">
                                        <input type="hidden" name="ordered_lab_test_id" value="<?php echo $order['ordered_lab_test_id']; ?>">
                                        <input type="hidden" name="new_status" value="sampled">
                                        <button type="submit" class="btn btn-xs btn-primary">标记已采样</button>
                                    </form>
                                <?php elseif ($order['status'] === 'sampled'): ?>
                                    <form action="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_update_status_action" method="POST" style="display:inline; margin-right: 5px;">
                                        <input type="hidden" name="ordered_lab_test_id" value="<?php echo $order['ordered_lab_test_id']; ?>">
                                        <input type="hidden" name="new_status" value="processing">
                                        <button type="submit" class="btn btn-xs btn-info">开始检验</button>
                                    </form>
                                    <a href="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_enter_result&ordered_lab_test_id=<?php echo $order['ordered_lab_test_id']; ?>" class="btn btn-xs btn-success">录入结果</a>
                                <?php elseif ($order['status'] === 'processing'): ?>
                                    <a href="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_enter_result&ordered_lab_test_id=<?php echo $order['ordered_lab_test_id']; ?>" class="btn btn-xs btn-success">录入/修改结果</a>
                                <?php elseif ($order['status'] === 'completed'): ?>
                                    <a href="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_enter_result&ordered_lab_test_id=<?php echo $order['ordered_lab_test_id']; ?>" class="btn btn-xs btn-outline-info">查看结果</a>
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
        <div class="message info-message" style="margin-top: 20px;">当前筛选条件下没有检验申请。</div>
    <?php endif; ?>
</div>
<style>
    .dashboard-container .table-actions { margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center; }
    .dashboard-container .status-filters { display: flex; gap: 10px; }
    .lab-orders-table th, .lab-orders-table td { font-size: 0.9em; white-space: nowrap; }
    .btn-xs { padding: 0.2rem 0.4rem; font-size: 0.75rem; line-height: 1.5; border-radius: 0.2rem; }
    .status-awaiting_sample { color: #ffc107; font-weight: bold; }
    .status-sampled { color: #17a2b8; font-weight: bold; }
    .status-processing { color: #007bff; font-weight: bold; }
    .status-completed { color: #28a745; font-weight: bold; }
    .btn-outline-primary { color: var(--link-color); border-color: var(--link-color); }
    .btn-outline-primary:hover, .btn-outline-primary.active { color: #fff; background-color: var(--link-color); border-color: var(--link-color); }
</style>
