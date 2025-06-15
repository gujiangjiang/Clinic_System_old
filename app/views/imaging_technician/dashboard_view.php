<?php
// 文件路径: app/views/imaging_technician/dashboard_view.php
// 描述: 影像科工作台 - 待处理检查申请列表视图

// 由 ImagingTechnicianController 中的 imaging_technician_dashboard 函数加载
// 控制器应传递:
// $page_title
// $pending_imaging_orders (根据当前筛选状态获取的检查单列表)
// $current_status_filter (当前激活的筛选器键名, e.g., 'awaiting_exam', 'processing', 'completed')

$status_map_display = [
    'awaiting_exam' => '等待检查',    // 已缴费，等待影像科处理的第一步
    'processing' => '检查中',       // 正在进行检查
    'completed' => '已完成',       // 检查完成，报告已出
    'cancelled' => '已取消',       // 申请被取消
    'pending' => '待收费'         // 影像科通常不直接处理此状态
];
$gender_map_display = ['male' => '男', 'female' => '女', 'other' => '其他'];

// 定义筛选器
$status_filters_imaging = [
    'awaiting_exam' => '等待检查',
    'processing' => '检查中',
    'completed' => '今日已完成' 
];
$current_filter = $current_status_filter ?? 'awaiting_exam'; // 默认筛选

?>
<div class="imaging-technician-content dashboard-container">
    <h2><?php echo htmlspecialchars($page_title ?? '影像科工作台'); ?></h2>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <div class="table-actions filter-controls">
        <div class="status-filters">
            <span>筛选状态:</span>
            <?php foreach ($status_filters_imaging as $key => $label): ?>
                <a href="<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_dashboard&status_filter=<?php echo $key; ?>"
                   class="btn btn-sm <?php echo ($current_filter === $key) ? 'btn-primary active' : 'btn-outline-primary'; ?>">
                    <?php echo htmlspecialchars($label); ?>
                </a>
            <?php endforeach; ?>
        </div>
        <button onclick="window.location.href = '<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_dashboard&status_filter=<?php echo urlencode($current_filter); ?>';" class="btn btn-sm btn-info">
             <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-arrow-clockwise" viewBox="0 0 16 16" style="margin-right: 5px; vertical-align: text-bottom;">
                <path fill-rule="evenodd" d="M8 3a5 5 0 1 0 4.546 2.914.5.5 0 0 1 .908-.417A6 6 0 1 1 8 2z"/>
                <path d="M8 4.466V.534a.25.25 0 0 1 .41-.192l2.36 1.966c.12.1.12.284 0 .384L8.41 4.658A.25.25 0 0 1 8 4.466"/>
            </svg>
            刷新列表
        </button>
    </div>

    <?php if (!empty($pending_imaging_orders)): ?>
        <div class="table-responsive">
            <table class="table-styled imaging-orders-table">
                <thead>
                    <tr>
                        <th>检查单号</th>
                        <th>门诊号</th>
                        <th>患者姓名</th>
                        <th>性别</th>
                        <th>年龄</th>
                        <th>检查项目</th>
                        <th>开单医生</th>
                        <th>开单时间</th>
                        <th>当前状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pending_imaging_orders as $order): ?>
                        <tr>
                            <!-- [修改] 显示 order_no，并提供回退方案 -->
                            <td><?php echo htmlspecialchars($order['order_no'] ?? ('#' . $order['ordered_imaging_exam_id'])); ?></td>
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
                                <?php if ($order['status'] === 'awaiting_exam'): ?>
                                    <form action="<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_update_status_action" method="POST" style="display:inline;">
                                        <input type="hidden" name="ordered_imaging_exam_id" value="<?php echo $order['ordered_imaging_exam_id']; ?>">
                                        <input type="hidden" name="new_status" value="processing">
                                        <input type="hidden" name="current_filter_on_submit" value="<?php echo htmlspecialchars($current_filter); ?>">
                                        <button type="submit" class="btn btn-xs btn-primary">开始检查</button>
                                    </form>
                                <?php elseif ($order['status'] === 'processing'): ?>
                                    <a href="<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_enter_report&ordered_imaging_exam_id=<?php echo $order['ordered_imaging_exam_id']; ?>" class="btn btn-xs btn-success">录入报告</a>
                                <?php elseif ($order['status'] === 'completed'): ?>
                                    <a href="<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_enter_report&ordered_imaging_exam_id=<?php echo $order['ordered_imaging_exam_id']; ?>" class="btn btn-xs btn-outline-info">查看/修改报告</a>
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
        <div class="message info-message" style="margin-top: 20px;">当前筛选条件下没有检查申请。</div>
    <?php endif; ?>
</div>
<style>
    .dashboard-container .table-actions { margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center; }
    .dashboard-container .status-filters { display: flex; gap: 10px; }
    .imaging-orders-table th, .imaging-orders-table td { font-size: 0.9em; white-space: nowrap; }
    .btn-xs { padding: 0.2rem 0.4rem; font-size: 0.75rem; line-height: 1.5; border-radius: 0.2rem; }
    .status-awaiting_exam { color: #ffc107; font-weight: bold; }
    .status-processing { color: #007bff; font-weight: bold; }
    .status-completed { color: #28a745; font-weight: bold; }
    .btn-outline-primary { color: var(--link-color); border-color: var(--link-color); }
    .btn-outline-primary:hover, .btn-outline-primary.active { color: #fff; background-color: var(--link-color); border-color: var(--link-color); }
</style>
