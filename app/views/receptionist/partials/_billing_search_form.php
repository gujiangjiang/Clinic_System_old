<?php // ============================================================== ?>
<?php // 文件: app/views/receptionist/partials/_billing_search_form.php ?>
<?php // ============================================================== ?>
<fieldset class="form-fieldset">
    <legend>查询患者待处理项目</legend>
    <form action="<?php echo APP_BASE_URL; ?>index.php" method="GET" class="form-inline search-form">
        <input type="hidden" name="page" value="reception_billing">
        <div class="form-group">
            <label for="billing_search_term">门诊号/患者ID/身份证号:</label>
            <input type="text" id="billing_search_term" name="billing_search_term" value="<?php echo htmlspecialchars($search_term); ?>" placeholder="输入门诊号、患者ID或身份证号" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary btn-sm">查询</button>
        <?php if (!empty($search_term)): ?>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_billing" class="btn btn-secondary btn-sm">清空查询</a>
        <?php endif; ?>
    </form>
</fieldset>