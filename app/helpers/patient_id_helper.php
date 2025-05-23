<?php
// 文件路径: app/helpers/patient_id_helper.php
// 描述: 生成和管理患者唯一ID (patient_uid) 的辅助函数

/**
 * 为有身份证号的患者生成或获取唯一的8位患者ID (patient_uid)。
 * 简单实现：如果该身份证号已有关联的patient_uid，则返回它。
 * 否则，生成一个新的8位数字序列号作为patient_uid，并（理想情况下）将其与身份证号关联存储以便后续查找。
 * 注意：此简化版本仅检查patients表中是否已有此身份证号的记录并返回其patient_uid（如果已生成）。
 * 如果没有，它会生成一个新的序列号，但不直接在此函数中将其与身份证号关联存储到新表，
 * 而是期望在 createPatient 时将此生成的ID存入 patients.patient_uid。
 *
 * 更健壮的实现可能需要一个单独的 id_card_to_patient_uid_mapping 表，
 * 或者一个更复杂的基于身份证号生成相对唯一的8位ID的算法（需注意冲突和隐私）。
 *
 * 当前简化策略：
 * 1. 检查 patients 表中此身份证号是否已有 patient_uid。
 * 2. 如果没有，生成一个新的全局唯一的8位数字ID。
 *
 * @param PDO $pdo
 * @param string $idCardNumber
 * @return string|null 返回8位患者UID，或在无法生成时返回null。
 */
function generateOrGetPatientUidByIdCard(PDO $pdo, string $idCardNumber): ?string {
    if (empty($idCardNumber)) {
        return null;
    }

    try {
        // 1. 检查此身份证号是否已有关联的 patient_uid
        $stmt_check = $pdo->prepare("SELECT patient_uid FROM patients WHERE id_card_number = ? AND patient_uid IS NOT NULL LIMIT 1");
        $stmt_check->execute([$idCardNumber]);
        $existing = $stmt_check->fetch(PDO::FETCH_ASSOC);
        if ($existing && !empty($existing['patient_uid'])) {
            return $existing['patient_uid'];
        }

        // 2. 如果没有，生成一个新的全局唯一的8位数字ID
        // 这是一个非常简化的序列号生成器，依赖 settings 表。
        // 需要确保 settings 表有 'last_patient_uid_sequence' 字段。
        $stmt_seq = $pdo->query("SELECT last_patient_uid_sequence FROM settings WHERE id = 1 LIMIT 1");
        $current_seq_row = $stmt_seq->fetch(PDO::FETCH_ASSOC);
        $current_sequence = 0;
        if ($current_seq_row && isset($current_seq_row['last_patient_uid_sequence'])) {
            $current_sequence = (int)$current_seq_row['last_patient_uid_sequence'];
        }
        
        $new_sequence = $current_sequence + 1;
        // 更新 settings 表中的序列号
        $stmt_update_seq = $pdo->prepare("UPDATE settings SET last_patient_uid_sequence = ? WHERE id = 1");
        $stmt_update_seq->execute([$new_sequence]);

        return str_pad((string)$new_sequence, 8, '0', STR_PAD_LEFT);

    } catch (PDOException $e) {
        error_log("生成或获取有身份证患者UID失败 (ID Card: {$idCardNumber}): " . $e->getMessage());
        return null;
    }
}

/**
 * 为没有身份证号的患者生成 YYMMDDXX 格式的患者ID (patient_uid)。
 * @param PDO $pdo
 * @return string|null 返回生成的患者UID，或在失败时返回null。
 */
function generatePatientUidForNoIdCard(PDO $pdo): ?string {
    try {
        $today_short = date('ymd'); // 例如 250302
        
        // 从 settings 表获取当天的最后一个序列号
        $stmt_settings = $pdo->query("SELECT last_no_id_patient_date, last_no_id_patient_sequence FROM settings WHERE id = 1 LIMIT 1");
        $settings = $stmt_settings->fetch(PDO::FETCH_ASSOC);

        $current_sequence = 0;
        if ($settings && $settings['last_no_id_patient_date'] === $today_short) {
            $current_sequence = (int)$settings['last_no_id_patient_sequence'];
        } else {
            // 如果日期变化，或者还没有当天的记录，序列号从0开始
            $current_sequence = 0; 
        }

        $new_sequence = $current_sequence + 1;
        if ($new_sequence > 99) { // 假设每天最多99个无身份证患者
            error_log("警告：当日无身份证患者ID序列号已超过99！日期: " . $today_short);
            // 此处可以考虑更复杂的处理，例如增加位数或提示管理员
            return null; // 或者抛出异常
        }

        // 更新 settings 表
        $stmt_update = $pdo->prepare("UPDATE settings SET last_no_id_patient_date = ?, last_no_id_patient_sequence = ? WHERE id = 1");
        $stmt_update->execute([$today_short, $new_sequence]);

        return $today_short . str_pad((string)$new_sequence, 2, '0', STR_PAD_LEFT);

    } catch (PDOException $e) {
        error_log("生成无身份证患者UID失败: " . $e->getMessage());
        return null;
    }
}

?>
