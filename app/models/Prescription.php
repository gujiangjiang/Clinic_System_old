<?php
require_once __DIR__ . '/../helpers/datetime_helper.php';
// 文件路径: app/models/Prescription.php
// 描述: 处方及其明细相关的数据库操作 (版本7 - 集成 number_helper)

// [修改] 新增对单号生成助手的引用
require_once __DIR__ . '/../helpers/number_helper.php';

/**
 * 创建一个新的处方主记录，并保存其明细，同时扣减药品库存。
 * [已修改] 此函数现在调用助手文件来生成格式为 YYMMDD04XXXX 的可读处方号。
 *
 * @param PDO $pdo
 * @param array $prescriptionData (medical_record_id, appointment_id, patient_id, doctor_id, prescription_text)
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
        $total_price = 0;
        $processed_details = []; 

        if (!function_exists('getDrugById') || !function_exists('decreaseDrugStock')) { 
            require_once __DIR__ . '/Drug.php'; 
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
            if ((int)$drug_info['stock'] < $quantity_ordered) { 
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
        
        // --- [修改] 调用助手函数生成新的处方号 ---
        $date_prefix = date('ymd');
        $type_prefix = '04'; // 04 代表处方
        $full_prefix = $date_prefix . $type_prefix;
        $new_prescription_no = generateDailySequentialNumber($pdo, $full_prefix, 'prescriptions', 'prescription_no');
        // --- 结束生成新的处方号 ---

        // [修改] 在SQL语句中增加了 prescription_no 字段
        $sql_prescription = "INSERT INTO prescriptions 
                                (prescription_no, medical_record_id, appointment_id, patient_id, doctor_id, status, payment_status, total_price, prescription_text) 
                             VALUES 
                                (:prescription_no, :medical_record_id, :appointment_id, :patient_id, :doctor_id, :status, :payment_status, :total_price, :prescription_text)";
        $stmt_prescription = $pdo->prepare($sql_prescription);
        $stmt_prescription->execute([
            ':prescription_no' => $new_prescription_no, // 绑定新的处方号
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

        $sql_details = "INSERT INTO prescription_details 
                            (prescription_id, drug_id, drug_name_at_order, strength_at_order, quantity, unit_at_order, price_at_order, dosage, frequency, route, notes)
                        VALUES 
                            (:prescription_id, :drug_id, :drug_name_at_order, :strength_at_order, :quantity, :unit_at_order, :price_at_order, :dosage, :frequency, :route, :notes)";
        $stmt_details = $pdo->prepare($sql_details);

        foreach ($processed_details as $p_detail) {
            $stmt_details->execute(array_merge([':prescription_id' => $prescriptionId], $p_detail));
            decreaseDrugStock($pdo, $p_detail['drug_id'], $p_detail['quantity']);
        }

        $pdo->commit();
        // [修改] 返回一个包含ID和处方号的数组
        return ['id' => (string)$prescriptionId, 'no' => $new_prescription_no];

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("创建处方及明细并扣减库存失败: " . $e->getMessage());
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
        // [修改] 增加查询 prescription_no 字段
        $stmt_main = $pdo->prepare("SELECT pr.*, u.full_name as doctor_name 
                                    FROM prescriptions pr
                                    JOIN users u ON pr.doctor_id = u.id
                                    WHERE pr.appointment_id = ? ORDER BY pr.created_at DESC");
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
        $set_clauses = "status = :new_status";
        $params = [':new_status' => $newStatus, ':id' => $prescriptionId];

        if ($newStatus === 'dispensed' && $pharmacistId !== null) {
            $set_clauses .= ", dispensed_at = CURRENT_TIMESTAMP, dispensed_by_pharmacist_id = :pharmacist_id";
            $params[':pharmacist_id'] = $pharmacistId;
        }
        
        $stmt = $pdo->prepare("UPDATE prescriptions SET {$set_clauses} WHERE id = :id");
        // 可以添加条件，例如 AND status = 'pending_pharmacy' AND payment_status = 'paid'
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
        $sql = "UPDATE prescriptions SET payment_status = :new_payment_status WHERE id = :id";
        // 只允许从未支付 'pending' 更新为 'paid'
        if ($newPaymentStatus === 'paid') {
            $sql .= " AND payment_status = 'pending'";
        } elseif ($newPaymentStatus === 'refunded') { // 如果是退费，则可能需要从 'paid' 状态更新
             $sql .= " AND payment_status = 'paid'";
        }
        // 其他状态转换可能需要更复杂的逻辑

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
        $stmt_check = $pdo->prepare("SELECT payment_status FROM prescriptions WHERE id = ?");
        $stmt_check->execute([$prescriptionId]);
        $prescription = $stmt_check->fetch(PDO::FETCH_ASSOC);

        if (!$prescription || $prescription['payment_status'] !== 'pending') {
            error_log("删除处方 (ID: {$prescriptionId}) 失败：处方不存在或不是待支付状态。");
            $pdo->rollBack();
            return false;
        }

        $stmt_details = $pdo->prepare("SELECT drug_id, quantity FROM prescription_details WHERE prescription_id = ?");
        $stmt_details->execute([$prescriptionId]);
        $details_to_restore = $stmt_details->fetchAll(PDO::FETCH_ASSOC);

        if (!function_exists('increaseDrugStock')) { 
            require_once __DIR__ . '/Drug.php'; 
        }

        // 先执行条件删除并以 rowCount 作为唯一成功判定（并发/重复调用时仅一个成功，防止库存双恢复）；
        // 由于外键设置了 ON DELETE CASCADE，删除主处方记录时其明细会自动删除，无需显式删除 prescription_details
        $stmt_delete_main = $pdo->prepare("DELETE FROM prescriptions WHERE id = ? AND payment_status = 'pending'");
        $stmt_delete_main->execute([$prescriptionId]);
        if ($stmt_delete_main->rowCount() === 0) {
            $pdo->rollBack();
            error_log("删除处方 (ID: {$prescriptionId}) 失败：记录已被其他操作删除或状态已变化。");
            return false;
        }

        foreach ($details_to_restore as $detail) {
            if (!increaseDrugStock($pdo, (int)$detail['drug_id'], (int)$detail['quantity'])) {
                throw new Exception("恢复药品ID " . $detail['drug_id'] . " 库存失败。");
            }
        }
        
        $pdo->commit();
        return true;
    } catch (Exception $e) { 
        $pdo->rollBack();
        error_log("删除待支付处方并恢复库存 (ID: {$prescriptionId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 根据状态获取处方列表 (用于药房工作台)。
 * @param PDO $pdo
 * @param string $status 处方业务状态 (e.g., 'pending_pharmacy', 'dispensed')
 * @param string|null $paymentStatus 处方支付状态 (e.g., 'paid')
 * @return array
 */
function getPrescriptionsByStatusAndPayment(PDO $pdo, string $status, ?string $paymentStatus = null, ?string $dispensedLocalDate = null): array {
    try {
        $sql = "SELECT 
                    pr.id, 
                    pr.prescription_no, -- [新增] 在查询中也获取新的处方号
                    pr.appointment_id,
                    pr.status, 
                    pr.payment_status,
                    pr.total_price,
                    pr.created_at,
                    a.full_outpatient_id,
                    p.name as patient_name,
                    p.gender as patient_gender,
                    p.age as patient_age,
                    u_doc.full_name as doctor_name,
                    u_phar.full_name as pharmacist_name,
                    pr.dispensed_at
                FROM prescriptions pr
                JOIN appointments a ON pr.appointment_id = a.id
                JOIN patients p ON pr.patient_id = p.id
                JOIN users u_doc ON pr.doctor_id = u_doc.id
                LEFT JOIN users u_phar ON pr.dispensed_by_pharmacist_id = u_phar.id
                WHERE pr.status = :status";
        
        $params = [':status' => $status];

        if ($paymentStatus !== null) {
            $sql .= " AND pr.payment_status = :payment_status";
            $params[':payment_status'] = $paymentStatus;
        }

        // 可选：按站点本地发药日期过滤（dispensed_at 为 UTC 存储，需换算为 UTC 范围比较）
        if ($dispensedLocalDate !== null) {
            [$range_start, $range_end] = get_utc_range_for_local_date($dispensedLocalDate);
            $sql .= " AND pr.dispensed_at >= :disp_start AND pr.dispensed_at < :disp_end";
            $params[':disp_start'] = $range_start;
            $params[':disp_end'] = $range_end;
        }
        
        $sql .= " ORDER BY pr.created_at ASC"; 
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("按状态获取处方列表失败 (Status: {$status}, PaymentStatus: {$paymentStatus}): " . $e->getMessage());
        return [];
    }
}

/**
 * 获取单个处方的完整信息，包括明细、患者、开方医生。
 * @param PDO $pdo
 * @param int $prescriptionId
 * @return array|false
 */
function getPrescriptionByIdWithDetailsAndPatient(PDO $pdo, int $prescriptionId) {
    try {
        $stmt_main = $pdo->prepare("
            SELECT 
                pr.*, 
                p.name as patient_name, 
                p.age as patient_age, 
                p.gender as patient_gender, 
                p.id_card_number,
                a.full_outpatient_id,
                u_doc.full_name as doctor_name,
                u_phar.full_name as dispensed_by_pharmacist_name 
            FROM prescriptions pr
            JOIN patients p ON pr.patient_id = p.id
            JOIN appointments a ON pr.appointment_id = a.id
            JOIN users u_doc ON pr.doctor_id = u_doc.id
            LEFT JOIN users u_phar ON pr.dispensed_by_pharmacist_id = u_phar.id
            WHERE pr.id = ?
        ");
        $stmt_main->execute([$prescriptionId]);
        $prescription = $stmt_main->fetch(PDO::FETCH_ASSOC);

        if ($prescription) {
            $stmt_details = $pdo->prepare("SELECT pd.*, d.strength as drug_strength, d.unit as drug_unit 
                                           FROM prescription_details pd 
                                           JOIN drugs d ON pd.drug_id = d.id
                                           WHERE pd.prescription_id = ?");
            $stmt_details->execute([$prescriptionId]);
            $prescription['details'] = $stmt_details->fetchAll(PDO::FETCH_ASSOC);
        }
        return $prescription === false ? false : $prescription;
    } catch (PDOException $e) {
        error_log("获取处方详情 (ID: {$prescriptionId}) 失败: " . $e->getMessage());
        return false;
    }
}

/**
 * [新增] 根据处方号获取单个处方的完整信息，包括明细、患者、开方医生。
 * @param PDO $pdo
 * @param string $prescriptionNo 处方号
 * @return array|false
 */
function getPrescriptionByNoWithDetailsAndPatient(PDO $pdo, string $prescriptionNo) {
    try {
        $stmt_main = $pdo->prepare("
            SELECT 
                pr.*, p.name as patient_name, p.age as patient_age, p.gender as patient_gender, 
                p.id_card_number, a.full_outpatient_id, u_doc.full_name as doctor_name,
                u_phar.full_name as dispensed_by_pharmacist_name 
            FROM prescriptions pr
            JOIN patients p ON pr.patient_id = p.id
            JOIN appointments a ON pr.appointment_id = a.id
            JOIN users u_doc ON pr.doctor_id = u_doc.id
            LEFT JOIN users u_phar ON pr.dispensed_by_pharmacist_id = u_phar.id
            WHERE pr.prescription_no = ?
        ");
        $stmt_main->execute([$prescriptionNo]);
        $prescription = $stmt_main->fetch(PDO::FETCH_ASSOC);

        if ($prescription) {
            $stmt_details = $pdo->prepare("SELECT pd.*, d.strength as drug_strength, d.unit as drug_unit 
                                           FROM prescription_details pd 
                                           JOIN drugs d ON pd.drug_id = d.id
                                           WHERE pd.prescription_id = ?");
            // 注意：关联明细仍然使用内部的 'id'
            $stmt_details->execute([$prescription['id']]);
            $prescription['details'] = $stmt_details->fetchAll(PDO::FETCH_ASSOC);
        }
        return $prescription === false ? false : $prescription;
    } catch (PDOException $e) {
        error_log("获取处方详情 (No: {$prescriptionNo}) 失败: " . $e->getMessage());
        return false;
    }
}

?>
