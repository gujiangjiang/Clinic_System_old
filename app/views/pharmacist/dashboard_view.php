<?php
// 文件路径: app/views/pharmacist/dashboard_view.php
// 描述: 药房工作台 - 处方列表视图 (版本2 - 添加状态筛选)

// 由 PharmacistController 中的 pharmacist_dashboard 函数加载
// 控制器应传递:
// $page_title
// $prescriptions_list (根据当前筛选状态获取的处方列表)
// $current_status_filter (当前激活的筛选器键名, e.g., 'pending_dispense', 'dispensed_today')

$status_map_display = [
    'pending_pharmacy' => '等待发药',
    'dispensed' => '已发药',
    'pending_nursing' => '待执行',
    'administered' => '已执行',
    'cancelled' => '已取消',
];
$payment_status_map_display = [
    'pending' => '待支付',
    'paid' => '已支付',
    'refund_requested' => '退费申请中',
    'refunded' => '已退费',
];
$gender_map_display = ['male' => '男', 'female' => '女', 'other' => '其他'];

// 定义筛选器
$status_filters_pharmacist = [
    'pending_dispense' => '待发药 (已缴费)',
    'dispensed_today' => '今日已发药' 
];
$current_filter = $current_status_filter ?? 'pending_dispense'; // 默认筛选

?>
<div class="pharmacist-content dashboard-container">
    <h2><?php echo htmlspecialchars($page_title ?? '药房工作台'); ?></h2>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <div class="table-actions filter-controls">
        <div class="status-filters">
            <span>筛选状态:</span>
            <?php foreach ($status_filters_pharmacist as $key => $label): ?>
                <a href="<?php echo APP_BASE_URL; ?>index.php?page=pharmacist_dashboard&status_filter=<?php echo $key; ?>"
                   class="btn btn-sm <?php echo ($current_filter === $key) ? 'btn-primary active' : 'btn-outline-primary'; ?>">
                    <?php echo htmlspecialchars($label); ?>
                </a>
            <?php endforeach; ?>
        </div>
        <button onclick="window.location.href = '<?php echo APP_BASE_URL; ?>index.php?page=pharmacist_dashboard&status_filter=<?php echo urlencode($current_filter); ?>';" class="btn btn-sm btn-info">
             <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-arrow-clockwise" viewBox="0 0 16 16" style="margin-right: 5px; vertical-align: text-bottom;">
                <path fill-rule="evenodd" d="M8 3a5 5 0 1 0 4.546 2.914.5.5 0 0 1 .908-.417A6 6 0 1 1 8 2z"/>
                <path d="M8 4.466V.534a.25.25 0 0 1 .41-.192l2.36 1.966c.12.1.12.284 0 .384L8.41 4.658A.25.25 0 0 1 8 4.466"/>
            </svg>
            刷新列表
        </button>
    </div>

    <?php if (!empty($prescriptions_list)): ?>
        <div class="table-responsive">
            <table class="table-styled prescription-table">
                <thead>
                    <tr>
                        <th>处方号</th>
                        <th>门诊号</th>
                        <th>患者姓名</th>
                        <th>性别</th>
                        <th>年龄</th>
                        <th>开方医生</th>
                        <th>开方时间</th>
                        <th>总金额 (元)</th>
                        <th>支付状态</th>
                        <th>处方状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($prescriptions_list as $prescription): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($prescription['prescription_no']); ?></td>
                            <td><?php echo htmlspecialchars($prescription['full_outpatient_id'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($prescription['patient_name'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($gender_map_display[$prescription['patient_gender']] ?? ($prescription['patient_gender'] ?? 'N/A')); ?></td>
                            <td><?php echo htmlspecialchars($prescription['patient_age'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($prescription['doctor_name'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars(format_datetime_for_display($prescription['created_at'])); ?></td>
                            <td style="text-align: right;"><?php echo number_format((float)($prescription['total_price'] ?? 0), 2); ?></td>
                            <td>
                                <span class="payment-status-<?php echo htmlspecialchars($prescription['payment_status']); ?>">
                                    <?php echo htmlspecialchars($payment_status_map_display[$prescription['payment_status']] ?? $prescription['payment_status']); ?>
                                </span>
                            </td>
                             <td>
                                <span class="status-<?php echo htmlspecialchars($prescription['status']); ?>">
                                    <?php echo htmlspecialchars($status_map_display[$prescription['status']] ?? $prescription['status']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($prescription['status'] === 'pending_pharmacy' && $prescription['payment_status'] === 'paid'): ?>
                                    <!-- [修改] 链接现在使用处方号 prescription_no -->
                                    <a href="<?php echo APP_BASE_URL; ?>index.php?page=pharmacist_dispense_form&prescription_no=<?php echo urlencode($prescription['prescription_no']); ?>" class="btn btn-xs btn-success">核对并发药</a>
                                <?php elseif ($prescription['status'] === 'dispensed'): ?>
                                     <!-- [修改] 链接现在使用处方号 prescription_no -->
                                     <a href="<?php echo APP_BASE_URL; ?>index.php?page=pharmacist_dispense_form&prescription_no=<?php echo urlencode($prescription['prescription_no']); ?>" class="btn btn-xs btn-outline-info">查看详情</a>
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
        <div class="message info-message" style="margin-top: 20px;">当前筛选条件下没有处方。</div>
    <?php endif; ?>
</div>
<style>
    .dashboard-container .table-actions { margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center; }
    .dashboard-container .status-filters { display: flex; gap: 10px; }
    .prescription-table th, .prescription-table td { font-size: 0.9em; white-space: nowrap; }
    .btn-xs { padding: 0.2rem 0.4rem; font-size: 0.75rem; line-height: 1.5; border-radius: 0.2rem; }
    .text-success { color: var(--status-active-color); font-weight: bold; }
    .payment-status-paid { color: var(--status-active-color); }
    .payment-status-pending { color: #fd7e14; } 
    .status-pending_pharmacy { color: #ffc107; font-weight: bold;}
    .status-dispensed { color: #28a745; font-weight: bold;}
    .btn-outline-primary { color: var(--link-color); border-color: var(--link-color); }
    .btn-outline-primary:hover, .btn-outline-primary.active { color: #fff; background-color: var(--link-color); border-color: var(--link-color); }
</style>
