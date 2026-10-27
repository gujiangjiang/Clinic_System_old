<?php
/**
 * 文件路径: app/views/receptionist/partials/_register_search_form.php (已更新)
 * 描述: 患者查询组件，已为AJAX操作进行修改。
 */
?>

<fieldset class="form-fieldset">
    <legend>患者查询 (通过身份证号)</legend>
    <?php // [关键修改] 移除了 form 的 action 和 method，并添加了 id。 ?>
    <form id="patientSearchForm" class="form-inline search-patient-form">
        <div class="form-group">
            <label for="id_card_number_search">身份证号:</label>
            <?php // 回填值来自 register_view.php 在清除会话前提取的本地变量 $id_card_autofill ?>
            <input type="text" id="id_card_number_search" name="id_card_number_search" value="<?php echo htmlspecialchars($id_card_autofill ?? ''); ?>" placeholder="输入18位身份证号查询">
        </div>
        <?php // [关键修改] 将 button 类型从 "submit" 改为 "button"，并添加了 id。 ?>
        <button type="button" id="searchPatientBtn" class="btn btn-info btn-sm">查询患者</button>
    </form>
    
    <?php
    // 此处显示消息的逻辑已被移除，将由JavaScript动态处理。
    // [新增] 添加一个容器，用于显示AJAX返回的消息
    ?>
    <div id="patientSearchMessageContainer" class="message-container" style="margin-top: 10px;"></div>
</fieldset>
