<?php
// 文件路径: app/views/admin/system_settings_view.php
// 描述: 系统设置表单视图 (版本4 - 验证隐藏字段并保持其他部分不变)

// 由 AdminController 中的 admin_system_settings_form 函数加载
// 控制器应传递: $page_title, $settings (当前设置数组), $timezones (可用时区列表)

require_once __DIR__ . '/../../helpers/message_helper.php'; // <-- 修复: 添加此行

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

    <!-- 全局消息提示 -->
    <?php display_flash_messages(); // <-- 重构后的代码 ?>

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

<script src="<?php echo APP_BASE_URL; ?>assets/js/system_settings.js"></script>