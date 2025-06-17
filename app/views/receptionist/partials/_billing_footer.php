<?php
// 文件: app/views/receptionist/partials/_billing_footer.php
// 描述: 底部固定结算栏 (已增加警告信息容器)
?>
<div id="billing-footer" style="display: none;"> 
    <div class="billing-footer-content">
        <div class="total-amount-display">
            选中待支付项目总计: <span id="selectedTotalAmount">0.00</span> 元
        </div>
        <div class="form-actions" style="display: flex; align-items: center; gap: 15px;">
            <!-- 新增: 用于显示警告信息的容器 -->
            <p id="multiApptPaymentWarning" class="message error-message" style="display:none; margin:0; padding: 5px 10px; font-size: 0.9em;"></p>
            
            <button type="button" class="btn btn-success btn-lg" id="confirmPaymentBtnTrigger">确认收费 (选中项目)</button>
        </div>
    </div>
</div>
