<?php // =============================================================== ?>
<?php // 文件: app/views/doctor/partials/_ordered_items_list.php ?>
<?php // 描述: 已开具项目列表组件 ?>
<?php // =============================================================== ?>

<div class="results-section" style="margin-top: 30px;">
    <h4>已开具项目与结果</h4>
    <div id="orderedItemsContainer">
        <?php 
        $ordered_lab_tests = $ordered_lab_tests ?? [];
        $ordered_imaging_exams = $ordered_imaging_exams ?? [];
        $ordered_prescriptions = $ordered_prescriptions ?? [];
        $ordered_disposal_items = $ordered_disposal_items ?? [];

        if (empty($ordered_lab_tests) && empty($ordered_imaging_exams) && empty($ordered_prescriptions) && empty($ordered_disposal_items)): 
        ?>
            <p><em>暂无已开具的检验、检查、处方或处置。</em></p>
        <?php else: ?>
            <?php if (!empty($ordered_lab_tests)): ?> 
                <h5>已开检验单:</h5> <ul class="ordered-items-list"> <?php foreach($ordered_lab_tests as $test): ?> <li> <?php echo htmlspecialchars($test['item_name']); ?> (价格: <?php echo number_format($test['price_at_order'], 2); ?>元) - 状态: <span class="status-<?php echo htmlspecialchars($test['status']); ?>"><?php echo htmlspecialchars($status_map[$test['status']] ?? $test['status']); ?></span> <?php if ($test['status'] === 'pending' && !$is_record_finalized): ?> <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_delete_ordered_lab_test_action&appointment_id=<?php echo $appointment_id_val; ?>" method="POST" style="display: inline; margin-left: 10px;" onsubmit="return confirm('确定删除吗？');"> <input type="hidden" name="ordered_item_id" value="<?php echo $test['id']; ?>"> <button type="submit" class="btn btn-danger btn-xs">删除</button> </form> <?php endif; ?> <?php if(!empty($test['result_text'])): ?><br><em>结果: <?php echo nl2br(htmlspecialchars($test['result_text'])); ?></em><?php endif; ?> </li> <?php endforeach; ?> </ul> 
            <?php endif; ?>

            <?php if (!empty($ordered_imaging_exams)): ?> 
                <h5 style="margin-top:15px;">已开检查单:</h5> <ul class="ordered-items-list"> <?php foreach($ordered_imaging_exams as $exam): ?> <li> <?php echo htmlspecialchars($exam['item_name']); ?> (价格: <?php echo number_format($exam['price_at_order'], 2); ?>元) - 状态: <span class="status-<?php echo htmlspecialchars($exam['status']); ?>"><?php echo htmlspecialchars($status_map[$exam['status']] ?? $exam['status']); ?></span> <?php if ($exam['status'] === 'pending' && !$is_record_finalized): ?> <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_delete_ordered_imaging_exam_action&appointment_id=<?php echo $appointment_id_val; ?>" method="POST" style="display: inline; margin-left: 10px;" onsubmit="return confirm('确定删除吗？');"> <input type="hidden" name="ordered_item_id" value="<?php echo $exam['id']; ?>"> <button type="submit" class="btn btn-danger btn-xs">删除</button> </form> <?php endif; ?> <?php if(!empty($exam['report_text'])): ?><br><em>报告: <?php echo nl2br(htmlspecialchars($exam['report_text'])); ?></em><?php endif; ?> </li> <?php endforeach; ?> </ul> 
            <?php endif; ?>

            <?php if (!empty($ordered_prescriptions)): ?> 
                <h5 style="margin-top:15px;">已开处方:</h5> <?php foreach($ordered_prescriptions as $prescription): ?> <div class="prescription-summary"> <p> <strong>处方号 #<?php echo htmlspecialchars($prescription['prescription_no'] ?? $prescription['id']); ?></strong> (总价: <?php echo number_format($prescription['total_price'], 2); ?>元) - 状态: <span class="status-<?php echo htmlspecialchars($prescription['status']); ?>"><?php echo htmlspecialchars($status_map[$prescription['status']] ?? $prescription['status']); ?></span> (支付: <span class="payment-status-<?php echo htmlspecialchars($prescription['payment_status']); ?>"><?php echo htmlspecialchars($payment_status_map[$prescription['payment_status']] ?? $prescription['payment_status']); ?></span>) <a href="#" onclick="window.open('<?php echo APP_BASE_URL; ?>print_handler.php?type=prescription&id=<?php echo $prescription['id']; ?>', '_blank', 'width=800,height=600'); return false;" class="btn btn-xs btn-outline-info" style="margin-left: 10px;" title="打印处方">打印</a> <?php if ($prescription['payment_status'] === 'pending' && !$is_record_finalized): ?> <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_delete_prescription_action&appointment_id=<?php echo $appointment_id_val; ?>" method="POST" style="display: inline; margin-left: 10px;" onsubmit="return confirm('确定删除吗？');"> <input type="hidden" name="prescription_id" value="<?php echo $prescription['id']; ?>"> <button type="submit" class="btn btn-danger btn-xs">删除</button> </form> <?php endif; ?> </p> <?php if(!empty($prescription['prescription_text'])): ?><p><em>备注: <?php echo nl2br(htmlspecialchars($prescription['prescription_text'])); ?></em></p><?php endif; ?> <ul class="ordered-items-list drug-details-list"> <?php foreach($prescription['details'] as $detail): ?> <li><?php echo htmlspecialchars($detail['drug_name_at_order']); ?> (<?php echo htmlspecialchars($detail['strength_at_order']); ?>) - 数量: <?php echo htmlspecialchars($detail['quantity']); ?> <?php echo htmlspecialchars($detail['unit_at_order']); ?>, 用法: <?php echo htmlspecialchars($detail['dosage'] ?? ''); ?> <?php echo htmlspecialchars($detail['frequency'] ?? ''); ?> <?php echo htmlspecialchars($detail['route'] ?? ''); ?> <?php if(!empty($detail['notes'])): ?><i>备注: <?php echo htmlspecialchars($detail['notes']); ?></i><?php endif; ?> </li> <?php endforeach; ?> </ul> </div> <?php endforeach; ?> 
            <?php endif; ?>

            <?php if (!empty($ordered_disposal_items)): ?>
                <h5 style="margin-top:15px;">已开处置项目:</h5> <ul class="ordered-items-list"> <?php foreach($ordered_disposal_items as $item): ?> <li> <?php echo htmlspecialchars($item['item_name']); ?> (数量: <?php echo htmlspecialchars($item['quantity']); ?>, 单价: <?php echo number_format($item['price_at_order'], 2); ?>元) - 状态: <span class="status-<?php echo htmlspecialchars($item['status']); ?>"><?php echo htmlspecialchars($status_map[$item['status']] ?? $item['status']); ?></span> <?php if(!empty($item['notes'])): ?> <br><em>备注: <?php echo nl2br(htmlspecialchars($item['notes'])); ?></em> <?php endif; ?> <?php if ($item['status'] === 'pending' && !$is_record_finalized): ?> <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_delete_ordered_disposal_action&appointment_id=<?php echo $appointment_id_val; ?>" method="POST" style="display: inline; margin-left: 10px;" onsubmit="return confirm('确定删除吗？');"> <input type="hidden" name="ordered_item_id" value="<?php echo $item['id']; ?>"> <button type="submit" class="btn btn-danger btn-xs">删除</button> </form> <?php endif; ?> </li> <?php endforeach; ?> </ul>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>