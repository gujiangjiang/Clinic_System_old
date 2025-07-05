<?php // =============================================================== ?>
<?php // 文件: app/views/doctor/partials/_ordered_items_list.php ?>
<?php // 描述: 已开具项目列表组件 ?>
<?php // =============================================================== ?>

<?php
// 引入新的视图助手
require_once __DIR__ . '/../../../helpers/view_helper.php';

// 准备数据
$ordered_lab_tests = $ordered_lab_tests ?? [];
$ordered_imaging_exams = $ordered_imaging_exams ?? [];
$ordered_prescriptions = $ordered_prescriptions ?? [];
$ordered_disposal_items = $ordered_disposal_items ?? [];

$has_items = !empty($ordered_lab_tests) || !empty($ordered_imaging_exams) || !empty($ordered_prescriptions) || !empty($ordered_disposal_items);
?>

<div class="results-section" style="margin-top: 30px;">
    <h4>已开具项目与结果</h4>
    <div id="orderedItemsContainer">
        <?php if (!$has_items): ?>
            <p><em>暂无已开具的检验、检查、处方或处置。</em></p>
        <?php else: ?>

            <?php // --- 检验项目 --- ?>
            <?php if (!empty($ordered_lab_tests)): ?>
                <h5>已开检验单:</h5>
                <ul class="ordered-items-list">
                    <?php foreach ($ordered_lab_tests as $test): ?>
                        <?php render_ordered_item_row($test, 'lab_test', $appointment_id_val, $is_record_finalized, $status_map, 'doctor_delete_ordered_lab_test_action'); ?>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php // --- 检查项目 --- ?>
            <?php if (!empty($ordered_imaging_exams)): ?>
                <h5 style="margin-top:15px;">已开检查单:</h5>
                <ul class="ordered-items-list">
                    <?php foreach ($ordered_imaging_exams as $exam): ?>
                        <?php render_ordered_item_row($exam, 'imaging_exam', $appointment_id_val, $is_record_finalized, $status_map, 'doctor_delete_ordered_imaging_exam_action'); ?>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php // --- 处置项目 --- ?>
            <?php if (!empty($ordered_disposal_items)): ?>
                <h5 style="margin-top:15px;">已开处置项目:</h5>
                <ul class="ordered-items-list">
                    <?php foreach ($ordered_disposal_items as $item): ?>
                        <?php render_ordered_item_row($item, 'disposal', $appointment_id_val, $is_record_finalized, $status_map, 'doctor_delete_ordered_disposal_action'); ?>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php // --- 处方 (已重构) --- ?>
            <?php if (!empty($ordered_prescriptions)): ?>
                <h5 style="margin-top:15px;">已开处方:</h5>
                <?php foreach ($ordered_prescriptions as $prescription): ?>
                    <?php render_prescription_summary($prescription, $appointment_id_val, $is_record_finalized, $status_map, $payment_status_map); ?>
                <?php endforeach; ?>
            <?php endif; ?>

        <?php endif; ?>
    </div>
</div>