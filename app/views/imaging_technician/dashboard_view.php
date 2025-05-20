<?php
// 文件路径: app/views/imaging_technician/dashboard_view.php
// 描述: 影像科工作台 - 待处理检查申请列表视图

// 由 ImagingTechnicianController 中的 imaging_technician_dashboard 函数加载
// 控制器应传递:
// $page_title
// $pending_imaging_orders (待处理的检查单列表)

$status_map_display = [
    'awaiting_exam' => '等待检查',
    'processing' => '检查中',
    'completed' => '已完成',
    'cancelled' => '已取消',
    'pending' => '待收费' 
];
$gender_map_display = ['male' => '男', 'female' => '女', 'other' => '其他'];

?>
<div class="imaging-technician-content dashboard-container">
    <h2><?php echo htmlspecialchars($page_title ?? '影像科工作台'); ?></h2>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <div class="table-actions">
        <button onclick="window.location.reload();" class="btn btn-sm btn-info">刷新列表</button>
        </div>

    <?php if (!empty($pending_imaging_orders)): ?>
        <div class="table-responsive">
            <table class="table-styled imaging-orders-table">
                <thead>
                    <tr>
                        <th>申请ID</th>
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
                            <td><?php echo htmlspecialchars($order['ordered_imaging_exam_id']); ?></td>
                            <td><?php echo htmlspecialchars($order['full_outpatient_id']); ?></td>
                            <td><?php echo htmlspecialchars($order['patient_name']); ?></td>
                            <td><?php echo htmlspecialchars($gender_map_display[$order['patient_gender']] ?? $order['patient_gender']); ?></td>
                            <td><?php echo htmlspecialchars($order['patient_age']); ?></td>
                            <td><?php echo htmlspecialchars($order['item_name']); ?></td>
                            <td><?php echo htmlspecialchars($order['ordered_by_doctor_name']); ?></td>
                            <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($order['order_time']))); ?></td>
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
        <div class="message info-message" style="margin-top: 20px;">当前没有待处理的检查申请。</div>
    <?php endif; ?>
</div>
<style>
    .dashboard-container .table-actions { margin-bottom: 15px; text-align: right; }
    .imaging-orders-table th, .imaging-orders-table td { font-size: 0.9em; white-space: nowrap; }
    .btn-xs {
        padding: 0.2rem 0.4rem;
        font-size: 0.75rem;
        line-height: 1.5;
        border-radius: 0.2rem;
    }
    .status-awaiting_exam { color: #ffc107; /* 黄色 */ }
    .status-processing { color: #007bff; /* 蓝色 */ }
    .status-completed { color: #28a745; /* 绿色 */ }
</style>
