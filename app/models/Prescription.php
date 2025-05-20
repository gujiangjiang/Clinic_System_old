<?php
// 文件路径: app/models/Prescription.php
// 描述: 处方及其明细相关的数据库操作

/**
 * 创建一个新的处方主记录，并保存其明细。
 *
 * @param PDO $pdo
 * @param array $prescriptionData (medical_record_id, appointment_id, patient_id, doctor_id)
 * @param array $detailsData 包含处方明细的数组，每个元素是一个包含药品信息的数组:
 * [ 'drug_id', 'quantity', 'dosage', 'frequency', 'route', 'notes' ]
 * @return string|false 新创建的处方ID (prescriptions.id)，或在失败时返回false。
 */
function createPrescriptionWithDetails(PDO $pdo, array $prescriptionData, array $detailsData) {
    if (empty($prescriptionData['medical_record_id']) || empty($prescriptionData['appointment_id']) || 
        empty($prescriptionData['patient_id']) || empty($prescriptionData['doctor_id']) || empty($detailsData)) {
        error_log("创建处方失败：缺少主记录信息或处方明细为空。");
        return false;
    }

    $pdo->beginTransaction();
    try {
        // 1. 获取药品信息并计算总价
        $total_price = 0;
        $processed_details = []; // 用于存储包含价格和名称的明细

        if (!function_exists('getDrugById')) { // 确保 Drug 模型函数可用
            require_once __DIR__ . '/Drug.php';
        }

        foreach ($detailsData as $detail) {
            if (empty($detail['drug_id']) || empty($detail['quantity']) || (int)$detail['quantity'] <= 0) {
                throw new Exception("处方明细无效：药品ID和数量为必填项，且数量必须大于0。");
            }
            $drug_info = getDrugById($pdo, (int)$detail['drug_id']);
            if (!$drug_info || !isset($drug_info['price'])) {
                throw new Exception("无法获取药品ID " . $detail['drug_id'] . " 的信息或价格。");
            }
            
            $price_at_order = (float)$drug_info['price'];
            $quantity = (int)$detail['quantity'];
            $total_price += $price_at_order * $quantity;

            $processed_details[] = [
                'drug_id' => (int)$detail['drug_id'],
                'drug_name_at_order' => $drug_info['name'], // 从药品主数据获取当前名称
                'strength_at_order' => $drug_info['strength'], // 从药品主数据获取当前规格
                'quantity' => $quantity,
                'unit_at_order' => $drug_info['unit'], // 从药品主数据获取当前包装单位
                'price_at_order' => $price_at_order,
                'dosage' => trim($detail['dosage'] ?? ''),
                'frequency' => trim($detail['frequency'] ?? ''),
                'route' => trim($detail['route'] ?? ''),
                'notes' => trim($detail['notes'] ?? '')
            ];
        }

        // 2. 插入处方主记录 (prescriptions)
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
            ':status' => 'pending_pharmacy', // 初始状态：等待药房处理
            ':payment_status' => 'pending',    // 初始支付状态：等待支付
            ':total_price' => $total_price,
            ':prescription_text' => $prescriptionData['prescription_text'] ?? null // 整体处方备注
        ]);
        $prescriptionId = $pdo->lastInsertId();
        if (!$prescriptionId || $prescriptionId === "0") {
            throw new Exception("创建处方主记录失败。");
        }
        $prescriptionId = (string)$prescriptionId;

        // 3. 插入处方明细记录 (prescription_details)
        $sql_details = "INSERT INTO prescription_details 
                            (prescription_id, drug_id, drug_name_at_order, strength_at_order, quantity, unit_at_order, price_at_order, dosage, frequency, route, notes)
                        VALUES 
                            (:prescription_id, :drug_id, :drug_name_at_order, :strength_at_order, :quantity, :unit_at_order, :price_at_order, :dosage, :frequency, :route, :notes)";
        $stmt_details = $pdo->prepare($sql_details);

        foreach ($processed_details as $p_detail) {
            $stmt_details->execute(array_merge([':prescription_id' => $prescriptionId], $p_detail));
        }

        $pdo->commit();
        return $prescriptionId;

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("创建处方及明细失败: " . $e->getMessage());
        return false;
    }
}


/**
 * 获取指定预约ID下的所有处方及其明细。
 * @param PDO $pdo
 * @param int $appointmentId
 * @return array 返回处方列表，每个处方包含主信息和 details 数组 (包含药品明细)
 */
function getPrescriptionsForAppointment(PDO $pdo, int $appointmentId): array {
    $prescriptions = [];
    try {
        // 1. 获取该预约下的所有处方主记录
        $stmt_main = $pdo->prepare("SELECT * FROM prescriptions WHERE appointment_id = ? ORDER BY created_at DESC");
        $stmt_main->execute([$appointmentId]);
        
        while ($prescription = $stmt_main->fetch(PDO::FETCH_ASSOC)) {
            // 2. 为每个处方主记录获取其明细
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
 * 更新处方主记录的状态 (例如，药房发药后)。
 * @param PDO $pdo
 * @param int $prescriptionId
 * @param string $newStatus (e.g., 'dispensed', 'pending_nursing')
 * @param int|null $pharmacistId (如果适用)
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
        // 后续可以添加 administered 状态的更新逻辑

        $stmt = $pdo->prepare("UPDATE prescriptions SET {$fields_to_update} WHERE id = :id");
        $stmt->execute($params);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log("更新处方 (ID: {$prescriptionId}) 状态为 {$newStatus} 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 更新处方支付状态 (例如，收费处收费后)。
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
        $stmt = $pdo->prepare("UPDATE prescriptions SET payment_status = ? WHERE id = ? AND payment_status = 'pending'"); // 只能从未支付更新
        $stmt->execute([$newPaymentStatus, $prescriptionId]);
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        error_log("更新处方 (ID: {$prescriptionId}) 支付状态为 {$newPaymentStatus} 失败: " . $e->getMessage());
        return false;
    }
}


// 未来可能需要的其他函数：
// getPrescriptionByIdWithDetails(PDO $pdo, int $prescriptionId)
// deletePrescription(PDO $pdo, int $prescriptionId) - 需要考虑是否允许删除已发药或已收费的处方
// updatePrescriptionDetails(...) - 如果允许修改已开处方的明细 (通常不建议，应作废重开)

?>
