<?php
/**
 * 文件路径: app/views/receptionist/appointment_list_view.php (已更新)
 * 描述: 挂号记录查询与管理视图。
 */

// 引入统一的状态助手
require_once __DIR__ . '/../../helpers/status_helper.php';
require_once __DIR__ . '/../../helpers/message_helper.php';

// 默认的搜索参数，用于页面首次加载
$search_date = $search_params['date'] ?? date('Y-m-d');
$search_query = $search_params['query'] ?? '';

?>
<div class="reception-content appointment-list-container">
    <h2><?php echo htmlspecialchars($page_title ?? '挂号记录管理'); ?></h2>

    <form id="appointmentSearchForm" class="form-inline search-form" style="margin-bottom: 20px;">
        <input type="hidden" name="page" value="reception_appointments">
        <div class="form-group">
            <label for="search_date">日期:</label>
            <input type="date" id="search_date" name="search_date" value="<?php echo htmlspecialchars($search_date); ?>" class="form-control-sm">
        </div>
        <div class="form-group">
            <label for="search_query_appt">综合查询:</label>
            <input type="text" id="search_query_appt" name="search_query" value="<?php echo htmlspecialchars($search_query); ?>" placeholder="姓名/门诊号/患者ID/身份证" class="form-control-sm">
        </div>
        <button type="button" id="searchBtn" class="btn btn-primary btn-sm">查询</button>
        <?php // [关键修改] 将 a 标签改为 button 标签，并添加 id ?>
        <button type="button" id="searchTodayBtn" class="btn btn-secondary btn-sm">查询今日</button>
    </form>

    <div class="table-responsive">
        <table class="table-styled appointment-list-table">
            <thead>
                <tr>
                    <th>序号</th>
                    <th>患者唯一ID</th>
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
            <tbody id="appointmentListTableBody">
                <tr>
                    <td colspan="11" style="text-align:center; padding: 20px;">
                        <div id="listLoadingIndicator" style="display: none;">正在加载数据...</div>
                        <div id="listEmptyMessage">请输入查询条件以开始。</div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
