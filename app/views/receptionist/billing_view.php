<?php
/**
 * 文件路径: app/views/receptionist/billing_view.php (已更新为AJAX版本)
 * 描述: 患者收费与退费界面 - 主视图文件。
 */

require_once __DIR__ . '/../../helpers/message_helper.php';

// 默认的搜索词，用于页面首次加载时填充输入框
$search_term = trim($_GET['billing_search_term'] ?? '');

// 组件路径
$partials_path = __DIR__ . '/partials/';
?>

<div class="reception-content billing-container">
    <h2><?php echo htmlspecialchars($page_title ?? '患者缴费与退费'); ?></h2>

    <?php // 1. 查询模块 (HTML结构保持不变，但功能将由JS驱动) ?>
    <fieldset class="form-fieldset">
        <legend>查询患者待处理项目</legend>
        <form id="billingSearchForm" class="form-inline search-form">
            <input type="hidden" name="page" value="reception_billing">
            <div class="form-group">
                <label for="billing_search_term">门诊号/患者ID/身份证号:</label>
                <input type="text" id="billing_search_term" name="billing_search_term" value="<?php echo htmlspecialchars($search_term); ?>" placeholder="输入门诊号、患者ID或身份证号" class="form-control" required>
            </div>
            <button type="button" id="billingSearchBtn" class="btn btn-primary btn-sm">查询</button>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_billing" class="btn btn-secondary btn-sm">清空查询</a>
        </form>
    </fieldset>

    <?php // 2. [关键修改] 动态内容容器 ?>
    <div id="billingDetailsContainer">
        <?php // 初始状态下，这里是空的，或者可以放一个提示信息 ?>
        <div id="billingEmptyMessage" class="message info-message" style="margin-top: 20px;">
            请输入患者的标识信息进行查询。
        </div>
        <div id="billingLoadingIndicator" style="display: none; text-align: center; padding: 20px;">
            正在查询，请稍候...
        </div>
    </div>

</div>

<?php // 3. 底部固定结算栏 (保持不变，JS会控制其显隐) ?>
<?php include $partials_path . '_billing_footer.php'; ?>
