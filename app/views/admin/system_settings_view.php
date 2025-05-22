<?php
// 文件路径: app/views/admin/system_settings_view.php
// 描述: 系统设置表单视图 (版本4 - 验证隐藏字段并保持其他部分不变)

// 由 AdminController 中的 admin_system_settings_form 函数加载
// 控制器应传递: $page_title, $settings (当前设置数组), $timezones (可用时区列表)

$current_settings = $settings ?? []; // 使用 $settings 变量
$available_timezones = $timezones ?? DateTimeZone::listIdentifiers(DateTimeZone::ALL); // 使用 $timezones 变量

$logo_url = '';
// 确保使用 $current_settings 数组中的 'hospital_logo_path'
if (!empty($current_settings['hospital_logo_path'])) {
    $logo_url = APP_BASE_URL . 'storage/uploads/logos/' . htmlspecialchars($current_settings['hospital_logo_path']);
}

$hospital_name_for_copyright = $current_settings['hospital_name'] ?? (defined('APP_NAME') ? APP_NAME : '医院管理系统');
$default_copyright_placeholder = $hospital_name_for_copyright . ' 版权所有';
$current_copyright_text = $current_settings['copyright_text'] ?? ''; 
$placeholder_copyright = empty($current_copyright_text) ? $default_copyright_placeholder : $current_copyright_text;

?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? '系统设置'); ?></h2>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['info_message'])): ?>
        <div class="message info-message"><?php echo htmlspecialchars($_SESSION['info_message']); unset($_SESSION['info_message']); ?></div>
    <?php endif; ?>

    <form action="<?php echo APP_BASE_URL; ?>index.php?page=admin_update_system_settings_action" method="POST" enctype="multipart/form-data" class="form-styled">
        <fieldset>
            <legend>基本信息</legend>
            <div class="form-group">
                <label for="hospital_name">医院名称 <span class="required">*</span></label>
                <input type="text" id="hospital_name" name="hospital_name" class="form-control" value="<?php echo htmlspecialchars($current_settings['hospital_name'] ?? ''); ?>" required>
            </div>
            <div class="form-group">
                <label for="hospital_secondary_name">医院第二名称 (可选)</label>
                <input type="text" id="hospital_secondary_name" name="hospital_secondary_name" class="form-control" value="<?php echo htmlspecialchars($current_settings['hospital_secondary_name'] ?? ''); ?>">
            </div>
        </fieldset>

        <fieldset>
            <legend>医院LOGO</legend>
            <div class="form-group">
                <label for="hospital_logo">上传新LOGO (可选)</label>
                <input type="file" id="hospital_logo" name="hospital_logo" class="form-control" accept="image/png, image/jpeg, image/gif, image/svg+xml">
                <small>建议尺寸：200x80像素。最大2MB。类型：JPG, PNG, GIF, SVG。</small>
            </div>
            <?php if ($logo_url): // 只有当当前设置了LOGO时才显示这部分 ?>
            <div class="form-group">
                <label>当前LOGO:</label>
                <img src="<?php echo $logo_url; ?>?t=<?php echo time(); ?>" alt="当前医院LOGO" style="max-height: 80px; border: 1px solid #ddd; padding: 5px; background-color: #f8f8f8;">
                <br>
                <input type="checkbox" id="remove_logo" name="remove_logo" value="1">
                <label for="remove_logo" class="checkbox-label">移除当前LOGO</label>
                
                <input type="hidden" name="current_logo_path" value="<?php echo htmlspecialchars($current_settings['hospital_logo_path'] ?? ''); ?>">
            </div>
            <?php else: ?>
                 <input type="hidden" name="current_logo_path" value="">
            <?php endif; ?>
        </fieldset>

        <fieldset>
            <legend>区域与时间</legend>
            <div class="form-group">
                <label for="timezone">系统时区 <span class="required">*</span></label>
                <select id="timezone" name="timezone" class="form-control" required>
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
                <label for="copyright_text">版权信息 (© <?php echo date('Y'); ?> <span id="dynamic_hospital_name_footer_preview"><?php echo htmlspecialchars($hospital_name_for_copyright); ?></span> ...)</label>
                <input type="text" id="copyright_text" name="copyright_text" 
                       class="form-control"
                       value="<?php echo htmlspecialchars($current_copyright_text); ?>" 
                       placeholder="<?php echo htmlspecialchars($default_copyright_placeholder); ?>">
                <small>输入版权所有者信息，例如“XXX 版权所有”。如果留空，将使用默认的“<?php echo htmlspecialchars($default_copyright_placeholder); ?>”。页脚将显示为：© <?php echo date('Y'); ?> {您输入的内容}</small>
            </div>
        </fieldset>

        <div class="form-actions">
            <button type="submit" class="btn btn-success">保存设置</button>
        </div>
    </form>
</div>
<script>
    // 如果医院名称字段变化，可以动态更新页脚版权预览中的医院名部分
    const hospitalNameInput = document.getElementById('hospital_name');
    const footerPreviewSpan = document.getElementById('dynamic_hospital_name_footer_preview');
    const copyrightTextInput = document.getElementById('copyright_text');

    if (hospitalNameInput && footerPreviewSpan && copyrightTextInput) {
        hospitalNameInput.addEventListener('input', function() {
            const currentHospitalName = this.value.trim();
            if (footerPreviewSpan) {
                footerPreviewSpan.textContent = currentHospitalName || '医院名称';
            }
            // 如果版权文本框为空，则更新其 placeholder
            if (copyrightTextInput.value.trim() === '') {
                copyrightTextInput.placeholder = (currentHospitalName || '默认医院') + ' 版权所有';
            }
        });
        // 初始化时也设置一次
        if (footerPreviewSpan) {
             footerPreviewSpan.textContent = hospitalNameInput.value.trim() || '医院名称';
        }
         if (copyrightTextInput.value.trim() === '') {
            copyrightTextInput.placeholder = (hospitalNameInput.value.trim() || '默认医院') + ' 版权所有';
        }
    }
</script>
<style>
    fieldset { border: 1px solid var(--border-color-light); padding: 15px 20px; margin-bottom: 25px; border-radius: 5px; }
    legend { font-weight: bold; color: var(--text-color-primary); padding: 0 10px; font-size: 1.1em; }
    .form-control { /* 确保 form-control 有基本样式 */
        display: block;
        width: 100%;
        padding: 0.375rem 0.75rem;
        font-size: 1rem;
        font-weight: 400;
        line-height: 1.5;
        color: var(--text-color-input);
        background-color: var(--bg-color-input);
        background-clip: padding-box;
        border: 1px solid var(--border-color-input);
        border-radius: 0.25rem;
        transition: border-color .15s ease-in-out,box-shadow .15s ease-in-out;
    }
    .form-control:focus {
        color: var(--text-color-input);
        background-color: var(--bg-color-input-focus);
        border-color: var(--border-color-input-focus);
        outline: 0;
        box-shadow: 0 0 0 0.2rem var(--shadow-color-input-focus);
    }
    .checkbox-label {
        font-weight: normal;
        margin-left: 0.25rem;
    }
</style>
