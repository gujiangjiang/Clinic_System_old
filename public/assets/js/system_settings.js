/*
 * 文件路径: public/assets/js/system_settings.js (新建)
 * 描述: 处理系统设置页面中，医院名称与页脚版权信息的动态预览。
 */

document.addEventListener('DOMContentLoaded', function() {
    const hospitalNameInput = document.getElementById('hospital_name');
    const footerPreviewSpan = document.getElementById('dynamic_hospital_name_footer_preview');
    const copyrightTextInput = document.getElementById('copyright_text');

    function updateCopyrightPreview() {
        if (!hospitalNameInput || !footerPreviewSpan || !copyrightTextInput) {
            return;
        }
        const currentHospitalName = hospitalNameInput.value.trim();
        const defaultHospitalName = '医院名称'; // Fallback text

        // 更新预览区域的医院名
        footerPreviewSpan.textContent = currentHospitalName || defaultHospitalName;

        // 如果版权输入框为空，则动态更新其 placeholder
        if (copyrightTextInput.value.trim() === '') {
            copyrightTextInput.placeholder = (currentHospitalName || '默认医院') + ' 版权所有';
        }
    }

    if (hospitalNameInput && footerPreviewSpan && copyrightTextInput) {
        // 添加输入事件监听
        hospitalNameInput.addEventListener('input', updateCopyrightPreview);

        // 页面加载时立即执行一次，以确保初始状态正确
        updateCopyrightPreview();
    }
});
