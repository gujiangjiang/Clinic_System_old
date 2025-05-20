<?php
// 文件路径: app/models/Prescription.php
// 描述: 处方及其明细相关的数据库操作 (版本4 - 删除待支付处方时恢复药品库存)

/**
 * 创建一个新的处方主记录，并保存其明细，同时扣减药品库存。
 *
 * @param PDO $pdo
 * @param array $prescriptionData (medical_record_id, appointment_id, patient_id, doctor_id)
 * @param array $detailsData 包含处方明细的数组
 * @return string|false 新创建的处方ID (prescriptions.id)，或在失败时返回false。
 */
function createPrescriptionWithDetails(PDO $pdo, array $prescriptionData, array $detailsData) {
    if (empty($prescriptionData['medical_record_id']) || empty($prescriptionData['appointment_id']) || 
        empty($prescriptionData['patient_id']) || empty($prescriptionData['doctor_id']) || empty($detailsData)) {
        error_log("创建处方失败：缺少主记录信息或处方明细为空。");
        return false;
    }

    $pdo->beginTransaction(); // 确保整个操作是原子的
    try {
        $total_price = 0;
        $processed_details = []; 

        if (!function_exists('getDrugById')) { 
            require_once __DIR__ . '/Drug.php'; // 确保 Drug 模型函数可用
        }
        if (!function_exists('decreaseDrugStock')) { // 确保库存扣减函数可用
             require_once __DIR__ . '/Drug.php'; // 通常 Drug.php 应该只被包含一次
        }


        foreach ($detailsData as $detail) {
            if (empty($detail['drug_id']) || empty($detail['quantity']) || (int)$detail['quantity'] <= 0) {
                throw new Exception("处方明细无效：药品ID和数量为必填项，且数量必须大于0。");
            }
            $drug_id = (int)$detail['drug_id'];
            $quantity_ordered = (int)$detail['quantity'];

            $drug_info = getDrugById($pdo, $drug_id);
            if (!$drug_info || !isset($drug_info['price'])) {
                throw new Exception("无法获取药品ID " . $drug_id . " 的信息或价格。");
            }
            if ((int)$drug_info['stock'] < $quantity_ordered) { // 先检查库存是否足够
                throw new Exception("药品 '" . htmlspecialchars($drug_info['name']) . "' 库存不足 (需求: {$quantity_ordered}, 当前: {$drug_info['stock']})。");
            }
            
            $price_at_order = (float)$drug_info['price'];
            $total_price += $price_at_order * $quantity_ordered;

            $processed_details[] = [
                'drug_id' => $drug_id,
                'drug_name_at_order' => $drug_info['name'], 
                'strength_at_order' => $drug_info['strength'], 
                'quantity' => $quantity_ordered,
                'unit_at_order' => $drug_info['unit'], 
                'price_at_order' => $price_at_order,
                'dosage' => trim($detail['dosage'] ?? ''),
                'frequency' => trim($detail['frequency'] ?? ''),
                'route' => trim($detail['route'] ?? ''),
                'notes' => trim($detail['notes'] ?? '')
            ];
        }

        $sql_prescription = "INSERT INTO prescriptions 
                                (medical_record_id, appointment_id, patient_id, doctor_id, status, payment_status, total_price, prescription_text) 
                             VALUES 
                                (:medical_record_id, :appointment_id, :patient_id, :doctor_id, :status, :payment_status, :total_price, :prescription_text)";
        $stmt_prescription = $pdo->prepare($sql_prescription);
        $stmt_prescription->execute([
            ':medical_record_id' => (int)$prescriptionData['medical_record_id'],
            ':appointment_id' => (int)$prescriptionData['appointment_id'],
            ':patient_id' => (int)$prescriptionData['patient_id'],
            ':doctor_id' => (int)$prescriptionData['doctor_id'],
            ':status' => 'pending_pharmacy', 
            ':payment_status' => 'pending',    
            ':total_price' => $total_price,
            ':prescription_text' => $prescriptionData['prescription_text'] ?? null 
        ]);
        $prescriptionId = $pdo->lastInsertId();
        if (!$prescriptionId || $prescriptionId === "0") {
            throw new Exception("创建处方主记录失败。");
        }
        $prescriptionId = (string)$prescriptionId;

        $sql_details = "INSERT INTO prescription_details 
                            (prescription_id, drug_id, drug_name_at_order, strength_at_order, quantity, unit_at_order, price_at_order, dosage, frequency, route, notes)
                        VALUES 
                            (:prescription_id, :drug_id, :drug_name_at_order, :strength_at_order, :quantity, :unit_at_order, :price_at_order, :dosage, :frequency, :route, :notes)";
        $stmt_details = $pdo->prepare($sql_details);

        foreach ($processed_details as $p_detail) {
            $stmt_details->execute(array_merge([':prescription_id' => $prescriptionId], $p_detail));
            // 扣减库存
            if (!decreaseDrugStock($pdo, $p_detail['drug_id'], $p_detail['quantity'])) {
                // decreaseDrugStock 内部会抛出异常如果失败，这里理论上不需要再次检查返回值
                // 但如果它返回false而不是抛异常，则需要处理
                throw new Exception("扣减药品ID " . $p_detail['drug_id'] . " 库存失败。");
            }
        }

        $pdo->commit();
        return $prescriptionId;

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("创建处方及明细并扣减库存失败: " . $e->getMessage());
        // 将具体的库存不足信息传递给控制器，以便在前端显示
        if (strpos($e->getMessage(), "库存不足") !== false) {
             $_SESSION['prescription_error_specific'] = $e->getMessage();
        }
        return false;
    }
}

/**
 * 获取指定预约ID下的所有处方及其明细。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return array
 */
function getPrescriptionsForAppointment(PDO $pdo, int $appointmentId): array {
    $prescriptions = [];
    try {
        $stmt_main = $pdo->prepare("SELECT * FROM prescriptions WHERE appointment_id = ? ORDER BY created_at DESC");
        $stmt_main->execute([$appointmentId]);
        
        while ($prescription = $stmt_main->fetch(PDO::FETCH_ASSOC)) {
            $stmt_details = $pdo->prepare("SELECT * FROM prescription_details WHERE prescription_id = ?");
            $stmt_details->execute([$prescription['id']]);
            $prescription['details'] = $stmt_details->fetchAll(PDO::FETCH_ASSOC);
            $prescriptions[] = $prescription;
        }
        return $prescriptions;
    } catch (PDOException $e) {
        error_log("获取预约 {$appointmentId} 的处方失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 更新处方主记录的状态。
 * @param PDO $pdo
 * @param int $prescriptionId
 * @param string $newStatus
 * @param int|null $pharmacistId
 * @return bool
 */
function updatePrescriptionStatus(PDO $pdo, int $prescriptionId, string $newStatus, ?int $pharmacistId = null): bool {
    $allowed_statuses = ['pending_pharmacy', 'dispensed', 'pending_nursing', 'administered', 'cancelled'];
    if (!in_array($newStatus, $allowed_statuses)) {
        error_log("更新处方状态为无效值: {$newStatus}");
        return false;
    }
    try {
        $fields_to_update = "status = :new_status";
        $params = [':new_status' => $newStatus, ':id' => $prescriptionId];
        if ($newStatus === 'dispensed' && $pharmacistId !== null) {
            $fields_to_update .= ", dispensed_at = CURRENT_TIMESTAMP, dispensed_by_pharmacist_id = :pharmacist_id";
            $params[':pharmacist_id'] = $pharmacistId;
        }
        $stmt = $pdo->prepare("UPDATE prescriptions SET {$fields_to_update} WHERE id = :id");
        $stmt->execute($params);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log("更新处方 (ID: {$prescriptionId}) 状态为 {$newStatus} 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 更新处方支付状态。
 * @param PDO $pdo
 * @param int $prescriptionId
 * @param string $newPaymentStatus (e.g., 'paid', 'refunded')
 * @return bool
 */
function updatePrescriptionPaymentStatus(PDO $pdo, int $prescriptionId, string $newPaymentStatus): bool {
    $allowed_payment_statuses = ['pending', 'paid', 'refund_requested', 'refunded'];
     if (!in_array($newPaymentStatus, $allowed_payment_statuses)) {
        error_log("更新处方支付状态为无效值: {$newPaymentStatus}");
        return false;
    }
    try {
        // 只允许从未支付 'pending' 更新为 'paid'
        $sql = "UPDATE prescriptions SET payment_status = :new_payment_status WHERE id = :id AND payment_status = 'pending'";
        if ($newPaymentStatus === 'refunded') { // 如果是退费，则可能需要从 'paid' 状态更新
            $sql = "UPDATE prescriptions SET payment_status = :new_payment_status WHERE id = :id AND payment_status = 'paid'";
        }
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':new_payment_status' => $newPaymentStatus, ':id' => $prescriptionId]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log("更新处方 (ID: {$prescriptionId}) 支付状态为 {$newPaymentStatus} 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 删除一个指定的待支付处方及其所有明细，并恢复药品库存。
 * @param PDO $pdo
 * @param int $prescriptionId
 * @return bool
 */
function deletePendingPrescription(PDO $pdo, int $prescriptionId): bool {
    $pdo->beginTransaction();
    try {
        // 1. 检查处方支付状态是否为 'pending'
        $stmt_check = $pdo->prepare("SELECT payment_status FROM prescriptions WHERE id = ?");
        $stmt_check->execute([$prescriptionId]);
        $prescription = $stmt_check->fetch(PDO::FETCH_ASSOC);

        if (!$prescription || $prescription['payment_status'] !== 'pending') {
            error_log("删除处方 (ID: {$prescriptionId}) 失败：处方不存在或不是待支付状态。");
            $pdo->rollBack(); // 确保回滚
            return false;
        }

        // 2. 获取处方明细以恢复库存
        $stmt_details = $pdo->prepare("SELECT drug_id, quantity FROM prescription_details WHERE prescription_id = ?");
        $stmt_details->execute([$prescriptionId]);
        $details_to_restore = $stmt_details->fetchAll(PDO::FETCH_ASSOC);

        if (!function_exists('increaseDrugStock')) { // 确保 Drug 模型函数可用
            require_once __DIR__ . '/Drug.php'; 
        }

        foreach ($details_to_restore as $detail) {
            if (!increaseDrugStock($pdo, (int)$detail['drug_id'], (int)$detail['quantity'])) {
                // increaseDrugStock 内部会抛出异常，这里理论上不需要再次检查返回值
                // 但为了健壮性，可以添加一个检查
                throw new Exception("恢复药品ID " . $detail['drug_id'] . " 库存失败。");
            }
        }

        // 3. 删除处方明细 (由于外键设置了 ON DELETE CASCADE, 理论上这一步会自动发生，但显式删除更安全)
        // $stmt_delete_details = $pdo->prepare("DELETE FROM prescription_details WHERE prescription_id = ?");
        // $stmt_delete_details->execute([$prescriptionId]);

        // 4. 删除处方主记录 (这将由于CASCADE约束自动删除明细)
        $stmt_delete_main = $pdo->prepare("DELETE FROM prescriptions WHERE id = ?");
        $stmt_delete_main->execute([$prescriptionId]);
        
        $pdo->commit();
        return true;
    } catch (Exception $e) { // 捕获 PDOException 和自定义 Exception
        $pdo->rollBack();
        error_log("删除待支付处方并恢复库存 (ID: {$prescriptionId}) 失败: " . $e->getMessage());
        return false;
    }
}

?>
