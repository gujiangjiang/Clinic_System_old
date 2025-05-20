<?php
// 文件路径: app/views/receptionist/appointment_list_view.php
// 描述: 挂号记录查询与管理视图

// 由 ReceptionController 中的 reception_appointment_list 函数加载
// 控制器应传递:
// $page_title
// $appointments (查询到的挂号记录列表)
// $search_params (当前的搜索参数，用于回填表单)

$search_date = $search_params['date'] ?? date('Y-m-d'); // 默认查询当天
$search_query = $search_params['query'] ?? ''; // 用于患者姓名、门诊号、身份证号的模糊查询

$status_map = [
    'pending_payment' => '等待缴费',
    'awaiting_consultation' => '等待就诊',
    'in_consultation' => '就诊中',
    'consultation_completed' => '就诊完毕',
    'treatment_completed' => '治疗完毕',
    'cancelled' => '已取消',
    'refund_requested' => '退费申请中',
    'refunded' => '已退费'
];
$payment_status_map = [
    'pending' => '待支付',
    'paid' => '已支付',
    'refund_requested' => '退费申请中',
    'refunded' => '已退费',
    'not_applicable' => '不适用'
];

?>
<div class="reception-content appointment-list-container">
    <h2><?php echo htmlspecialchars($page_title ?? '挂号记录查询'); ?></h2>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_appointments" method="GET" class="form-inline search-form">
        <input type="hidden" name="page" value="reception_appointments"> <div class="form-group">
            <label for="search_date">挂号日期:</label>
            <input type="date" id="search_date" name="search_date" value="<?php echo htmlspecialchars($search_date); ?>" class="form-control">
        </div>
        <div class="form-group">
            <label for="search_query">综合查询:</label>
            <input type="text" id="search_query" name="search_query" value="<?php echo htmlspecialchars($search_query); ?>" placeholder="姓名/门诊号/身份证号" class="form-control">
        </div>
        <button type="submit" class="btn btn-primary btn-sm">查询</button>
        <a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_appointments&search_date=<?php echo date('Y-m-d'); ?>" class="btn btn-secondary btn-sm">查询今日</a>
    </form>

    <?php if (isset($appointments) && !empty($appointments)): ?>
        <div class="table-responsive" style="margin-top: 20px;">
            <table class="table-styled appointment-table">
                <thead>
                    <tr>
                        <th>序号</th>
                        <th>门诊号</th>
                        <th>患者姓名</th>
                        <th>性别</th>
                        <th>年龄</th>
                        <th>挂号科室</th>
                        <th>挂号时间</th>
                        <th>就诊状态</th>
                        <th>支付状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($appointments as $index => $appt): ?>
                        <tr>
                            <td><?php echo $index + 1; ?></td>
                            <td><?php echo htmlspecialchars($appt['full_outpatient_id']); ?></td>
                            <td><?php echo htmlspecialchars($appt['patient_name']); ?></td>
                            <td><?php echo htmlspecialchars($appt['patient_gender'] === 'male' ? '男' : ($appt['patient_gender'] === 'female' ? '女' : '其他')); ?></td>
                            <td><?php echo htmlspecialchars($appt['patient_age']); ?></td>
                            <td><?php echo htmlspecialchars($appt['department_name']); ?></td>
                            <td><?php echo htmlspecialchars(date('Y-m-d H:i', strtotime($appt['created_at']))); ?></td>
                            <td><span class="status-<?php echo htmlspecialchars($appt['status']); ?>"><?php echo htmlspecialchars($status_map[$appt['status']] ?? $appt['status']); ?></span></td>
                            <td><span class="payment-status-<?php echo htmlspecialchars($appt['payment_status']); ?>"><?php echo htmlspecialchars($payment_status_map[$appt['payment_status']] ?? $appt['payment_status']); ?></span></td>
                            <td>
                                <?php if ($appt['status'] === 'pending_payment' || $appt['status'] === 'awaiting_consultation'): ?>
                                    <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_cancel_appointment_action" method="POST" style="display: inline;" onsubmit="return confirm('确定要取消该挂号吗？');">
                                        <input type="hidden" name="appointment_id_to_cancel" value="<?php echo $appt['id']; ?>">
                                        <button type="submit" class="btn btn-warning btn-xs">取消挂号</button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($appt['payment_status'] === 'paid' && ($appt['status'] === 'cancelled' || $appt['status'] === 'awaiting_consultation' /*某些情况下已缴费但未就诊也可能退费*/)): ?>
                                    <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_process_refund_action" method="POST" style="display: inline; margin-left:5px;" onsubmit="return confirm('确定要为该挂号办理退费吗？');">
                                        <input type="hidden" name="appointment_id_for_refund" value="<?php echo $appt['id']; ?>">
                                        <button type="submit" class="btn btn-danger btn-xs">办理退费</button>
                                    </form>
                                <?php elseif ($appt['payment_status'] === 'refund_requested'): ?>
                                     <span class="text-muted btn-xs">退费处理中</span>
                                <?php elseif ($appt['payment_status'] === 'refunded'): ?>
                                     <span class="text-success btn-xs">已退费</span>
                                <?php endif; ?>
                                
                                </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif ($_SERVER['REQUEST_METHOD'] === 'GET' && (isset($_GET['search_date']) || isset($_GET['search_query']))): // 只有在执行了搜索后才显示无结果 ?>
        <div class="message info-message" style="margin-top: 20px;">没有找到符合条件的挂号记录。</div>
    <?php else: ?>
        <div class="message info-message" style="margin-top: 20px;">请输入查询条件以查看挂号记录。</div>
    <?php endif; ?>
</div>
<style>
    .appointment-list-container .search-form { margin-bottom: 20px; padding: 15px; background-color: var(--bg-color-table-row-even); border-radius: 5px; }
    .appointment-list-container .search-form .form-group { margin-right: 15px; margin-bottom: 10px; /* 增加底部间距以便换行时好看 */}
    .appointment-list-container .search-form label { margin-right: 5px; font-weight: normal; }
    .appointment-table th, .appointment-table td { font-size: 0.9em; }
    .btn-xs { padding: 0.2rem 0.4rem; font-size: 0.75rem; line-height: 1.5; border-radius: 0.2rem; }
    .text-success { color: var(--status-active-color) !important; } /* 确保覆盖其他样式 */

    /* 状态和支付状态的颜色标记 */
    <?php foreach ($status_map as $key => $value): ?>
    .status-<?php echo htmlspecialchars($key); ?> {
        padding: 3px 7px;
        border-radius: 4px;
        font-weight: bold;
        color: #fff; /* 默认白色文字 */
        background-color: #6c757d; /* 默认灰色背景 */
    }
    <?php endforeach; ?>
    .status-pending_payment { background-color: #ffc107; color: #333; }
    .status-awaiting_consultation { background-color: #17a2b8; }
    .status-in_consultation { background-color: #007bff; }
    .status-consultation_completed { background-color: #28a745; }
    .status-cancelled { background-color: #dc3545; }
    .status-refund_requested { background-color: #fd7e14; }
    .status-refunded { background-color: #20c997; }

    <?php foreach ($payment_status_map as $key => $value): ?>
    .payment-status-<?php echo htmlspecialchars($key); ?> {
        /* 可以为支付状态定义不同的细微样式，例如边框或小图标 */
    }
    <?php endforeach; ?>
    .payment-status-paid { color: var(--status-active-color); }
    .payment-status-refunded { color: #17a2b8; }
</style>

