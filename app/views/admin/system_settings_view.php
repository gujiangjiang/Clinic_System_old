<?php
// 文件路径: app/views/admin/system_settings_view.php
// 描述: 系统设置表单视图 (版本2 - 添加页脚版权字段)

$current_settings = $settings ?? [];
$available_timezones = DateTimeZone::listIdentifiers(DateTimeZone::ALL);
$logo_url = '';
if (!empty($current_settings['hospital_logo_path'])) {
    $logo_url = APP_BASE_URL . 'storage/uploads/logos/' . htmlspecialchars($current_settings['hospital_logo_path']);
}
$current_copyright_text = $current_settings['copyright_text'] ?? '版权所有，翻版必究。'; // 提供默认值
?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '系统设置'); ?></h2>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <form action="<?php echo APP_BASE_URL; ?>index.php?page=admin_update_system_settings_action" method="POST" enctype="multipart/form-data" class="form-styled">
        <fieldset>
            <legend>基本信息</legend>
            <div class="form-group">
                <label for="hospital_name">医院名称 <span class="required">*</span></label>
                <input type="text" id="hospital_name" name="hospital_name" value="<?php echo htmlspecialchars($current_settings['hospital_name'] ?? ''); ?>" required>
            </div>
            <div class="form-group">
                <label for="hospital_secondary_name">医院第二名称 (可选)</label>
                <input type="text" id="hospital_secondary_name" name="hospital_secondary_name" value="<?php echo htmlspecialchars($current_settings['hospital_secondary_name'] ?? ''); ?>">
            </div>
        </fieldset>

        <fieldset>
            <legend>医院LOGO</legend>
            <div class="form-group">
                <label for="hospital_logo">上传新LOGO (可选)</label>
                <input type="file" id="hospital_logo" name="hospital_logo" accept="image/png, image/jpeg, image/gif, image/svg+xml">
                <small>建议尺寸：200x80像素。最大2MB。类型：JPG, PNG, GIF, SVG。</small>
            </div>
            <?php if ($logo_url): ?>
            <div class="form-group">
                <label>当前LOGO:</label>
                <img src="<?php echo $logo_url; ?>?t=<?php echo time(); ?>" alt="当前医院LOGO" style="max-height: 80px; border: 1px solid #ddd; padding: 5px; background-color: #f8f8f8;">
                <br>
                <input type="checkbox" id="remove_logo" name="remove_logo" value="1">
                <label for="remove_logo" class="checkbox-label">移除当前LOGO</label>
            </div>
            <?php endif; ?>
        </fieldset>

        <fieldset>
            <legend>区域与时间</legend>
            <div class="form-group">
                <label for="timezone">系统时区 <span class="required">*</span></label>
                <select id="timezone" name="timezone" required>
                    <?php
                    $selected_timezone = $current_settings['timezone'] ?? date_default_timezone_get();
                    foreach ($available_timezones as $tz) {
                        echo '<option value="' . htmlspecialchars($tz) . '"' . ($tz === $selected_timezone ? ' selected' : '') . '>' . htmlspecialchars($tz) . '</option>';
                    }
                    ?>
                </select>
            </div>
        </fieldset>

        <fieldset>
            <legend>页脚信息</legend>
            <div class="form-group">
                <label for="copyright_text">版权信息 (© <?php echo date('Y'); ?> 之后的部分)</label>
                <input type="text" id="copyright_text" name="copyright_text" value="<?php echo htmlspecialchars($current_copyright_text); ?>">
                <small>例如：XXX医院 版权所有。或 保留所有权利。</small>
            </div>
        </fieldset>

        <div class="form-actions">
            <button type="submit" class="btn btn-success">保存设置</button>
        </div>
    </form>
</div>
<style>
    fieldset { border: 1px solid var(--border-color-light); padding: 15px 20px; margin-bottom: 25px; border-radius: 5px; }
    legend { font-weight: bold; color: var(--text-color-primary); padding: 0 10px; font-size: 1.1em; }
</style>
