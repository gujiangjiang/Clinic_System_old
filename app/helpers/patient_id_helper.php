<?php
// 文件路径: app/helpers/new_patient_id_helper.php
// 描述: 根据“类型+年份+年流水+校验码”方案生成和管理患者唯一ID (patient_uid) 的辅助函数。
// [V2] 移除了内部的事务管理，以支持在外部事务中被安全调用。
// [V3] 增加了ID唯一性循环检查，确保生成的ID在数据库中绝对唯一。

/**
 * =====================================================================================
 * 重要：数据库准备工作
 * =====================================================================================
 *
 * 请先在您的数据库中创建下方的表，用于存储不同类型患者ID的年度流水号。
 * 这张表是新版ID生成器的核心。
 *
 * CREATE TABLE `patient_id_sequences` (
 * `sequence_year` INT(4) NOT NULL COMMENT '年份，例如 2025',
 * `patient_type` TINYINT(1) NOT NULL COMMENT '患者类型: 1=有身份证, 2=无身份证',
 * `last_sequence` INT(11) NOT NULL DEFAULT 0 COMMENT '该年度该类型的最后一个流水号',
 * PRIMARY KEY (`sequence_year`, `patient_type`)
 * ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='患者ID年度流水号记录表';
 *
 * =====================================================================================
 */


/**
 * 内部辅助函数：为7位ID前缀计算第8位的校验码（Check Digit）。
 * 作用：这是一个内部工具函数，不对外直接调用。它的作用是接收一个7位长的数字字符串，
 * 然后根据Luhn算法（一种广泛用于验证身份证号、银行卡号的算法）的变种，
 * 计算出一位校验数字。这个校验数字可以有效防止手动录入ID时发生的错误。
 *
 * @param string $prefix 必须是7位数字字符串，例如 "1250001"。
 * @return int 返回0-9的个位数校验码。
 * @throws InvalidArgumentException 如果传入的前缀长度不是7位，会抛出异常。
 */
function _calculateCheckDigit(string $prefix): int
{
    // 效验传入的字符串长度是否为7，保障算法的正确性。
    if (strlen($prefix) !== 7) {
        throw new InvalidArgumentException("用于计算校验码的前缀必须是7位数字。");
    }
    
    $sum = 0; // 初始化总和
    $digits = str_split($prefix); // 将字符串拆分为单个数字的数组
    
    // 遍历这7个数字
    for ($i = 0; $i < 7; $i++) {
        $digit = (int)$digits[$i];
        // 根据Luhn算法规则，从左到右，对偶数位（第2, 4, 6位）和奇数位（第1, 3, 5, 7位）进行不同处理
        if (($i + 1) % 2 === 0) { // 索引是0-6, 所以位置是i+1。这里是偶数位。
            $sum += $digit; // 偶数位数字直接累加
        } else { // 这里是奇数位。
            $doubled = $digit * 2; // 奇数位数字乘以2
            // 如果乘积是两位数（即大于9），则将其个位和十位相加。
            // 例如 7*2=14, 变为 1+4=5。这个操作等同于 14-9=5。
            $sum += ($doubled > 9) ? ($doubled - 9) : $doubled;
        }
    }

    // 计算校验码：用10减去总和对10取模的余数，结果再对10取模以处理总和刚好是10倍数的情况。
    $checkDigit = (10 - ($sum % 10)) % 10;
    return $checkDigit;
}


/**
 * 核心函数：为指定类型的患者生成一个全新的、唯一的8位患者ID。
 * 作用：这是整个ID生成机制的心脏。它负责生成一个在数据库中绝对唯一的ID。
 * 为了防止因系统异常或并发操作导致流水号与实际已用ID不一致，
 * 函数内部包含一个循环重试机制，直到找到一个可用的ID为止。
 *
 * @param PDO $pdo 数据库连接对象，由控制器传入。
 * @param int $patientType 患者类型 (1: 有身份证, 2: 无身份证)。
 * @return string|null 成功时返回一个8位的患者UID字符串，失败时返回null。
 * @throws PDOException 如果在与数据库交互时发生错误，会将异常抛出给上层调用者处理。
 */
function generateNewPatientUid(PDO $pdo, int $patientType): ?string
{
    // 验证传入的患者类型是否合法
    if ($patientType !== 1 && $patientType !== 2) {
        error_log("无效的患者类型: {$patientType}");
        return null;
    }

    $year = (int)date('Y'); // 获取完整的4位公历年份，例如 2025
    $year_short = date('y'); // 获取2位的公历年份，例如 25
    $max_attempts = 10; // 设置最大尝试次数，避免因意外错误导致无限循环，耗尽服务器资源。
    $attempt = 0; // 初始化尝试计数器

    // 使用do-while循环，确保至少执行一次ID生成和检查
    do {
        $attempt++; // 每次循环，尝试次数加1
        // 如果尝试次数超过上限，记录严重错误并退出，防止程序卡死。
        if ($attempt > $max_attempts) {
            error_log("严重错误：尝试生成唯一患者ID {$max_attempts} 次后失败。请检查 patient_id_sequences 表与 patients 表的数据同步性。");
            return null;
        }

        // 步骤1：获取并更新年度流水号
        // 从 patient_id_sequences 表中查找当年、当类型的记录
        $stmt_get = $pdo->prepare("SELECT last_sequence FROM patient_id_sequences WHERE sequence_year = ? AND patient_type = ?");
        $stmt_get->execute([$year, $patientType]);
        $row = $stmt_get->fetch(PDO::FETCH_ASSOC);

        $new_sequence = 1; // 默认为新年或新类型的第一个流水号
        if ($row) {
            // 如果记录存在，则在最后一个流水号的基础上加1
            $new_sequence = (int)$row['last_sequence'] + 1;
            // 更新数据库中的流水号记录
            $stmt_update = $pdo->prepare("UPDATE patient_id_sequences SET last_sequence = ? WHERE sequence_year = ? AND patient_type = ?");
            $stmt_update->execute([$new_sequence, $year, $patientType]);
        } else {
            // 如果记录不存在（比如新的一年刚开始），则插入一条新的流水号记录，从1开始。
            $stmt_insert = $pdo->prepare("INSERT INTO patient_id_sequences (sequence_year, patient_type, last_sequence) VALUES (?, ?, ?)");
            $stmt_insert->execute([$year, $patientType, $new_sequence]);
        }
        
        // 检查流水号是否超出4位允许的最大值 (9999)
        if ($new_sequence > 9999) {
            error_log("警告：{$year}年度类型为{$patientType}的患者ID流水号已耗尽！");
            return null; // 流水号耗尽，返回null
        }
        
        // 步骤2：根据规则组装成候选ID
        $sequence_padded = str_pad((string)$new_sequence, 4, '0', STR_PAD_LEFT); // 将流水号补全为4位，例如 1 -> "0001"
        $prefix = $patientType . $year_short . $sequence_padded; // 拼接成7位前缀，例如 "1250001"
        $candidate_uid = $prefix . _calculateCheckDigit($prefix); // 加上校验码，形成8位候选ID

        // 步骤3：[核心修复] 检查这个ID是否已在 patients 表中存在，以防万一
        $stmt_check_uid = $pdo->prepare("SELECT 1 FROM patients WHERE patient_uid = ? LIMIT 1");
        $stmt_check_uid->execute([$candidate_uid]);
        $is_duplicate = $stmt_check_uid->fetchColumn(); // 如果查到记录，$is_duplicate会是1(true)，否则是false

    } while ($is_duplicate); // 如果ID是重复的（$is_duplicate为true），则循环继续，生成下一个ID

    return $candidate_uid; // 循环结束，返回一个保证唯一的ID
}


/**
 * 公开函数：为有身份证的患者获取或创建ID。
 * 作用：这是给外部代码（如控制器）调用的标准接口。它首先检查该身份证是否已有关联的ID，
 * 如果有，直接返回；如果没有，则调用核心函数生成一个新的ID。
 *
 * @param PDO $pdo 数据库连接对象。
 * @param string $idCardNumber 患者的身份证号。
 * @return string|null 成功时返回8位患者UID，失败或参数无效时返回null。
 * @throws PDOException 如果发生数据库错误。
 */
function getOrCreatePatientUidByIdCard(PDO $pdo, string $idCardNumber): ?string 
{
    // 如果传入的身份证号为空，则直接返回null
    if (empty($idCardNumber)) {
        return null;
    }

    // 1. 优先检查此身份证号是否已在系统中存在并有关联的patient_uid
    $stmt_check = $pdo->prepare("SELECT patient_uid FROM patients WHERE id_card_number = ? AND patient_uid IS NOT NULL LIMIT 1");
    $stmt_check->execute([$idCardNumber]);
    $existing = $stmt_check->fetch(PDO::FETCH_ASSOC);
    
    // 如果找到了，并且patient_uid不为空，直接返回已有的ID，确保一个身份证号只有一个ID。
    if ($existing && !empty($existing['patient_uid'])) {
        return $existing['patient_uid'];
    }

    // 2. 如果系统中没有这个身份证号的记录，或者记录没有ID，则调用核心函数生成一个类型为 '1' 的新ID。
    return generateNewPatientUid($pdo, 1);
}

/**
 * 公开函数：为无身份证的患者创建新ID。
 * 作用：这是为无身份证患者（如新生儿、无名氏等）生成ID的接口。
 * 每次调用都会生成一个全新的、类型为 '2' 的ID。
 *
 * @param PDO $pdo 数据库连接对象。
 * @return string|null 成功时返回8位患者UID，失败时返回null。
 * @throws PDOException 如果发生数据库错误。
 */
function generatePatientUidForNoIdCard(PDO $pdo): ?string 
{
    // 直接调用核心函数，并指定患者类型为 '2'。
    return generateNewPatientUid($pdo, 2);
}


/**
 * 附加功能：验证一个8位的患者ID是否有效。
 * 作用：这是一个便利工具，可以用来验证一个给定的ID是否符合我们制定的编码规则，
 * 主要通过检查其校验码是否正确。可以在需要手动输入ID的界面使用，以减少录入错误。
 *
 * @param string $patientUid 需要验证的8位患者ID字符串。
 * @return bool 如果ID有效，返回true；否则返回false。
 */
function validatePatientUid(string $patientUid): bool
{
    // 检查输入是否为8位纯数字
    if (!preg_match('/^\d{8}$/', $patientUid)) {
        return false;
    }

    // 分离出前7位前缀和最后1位校验码
    $prefix = substr($patientUid, 0, 7);
    $providedCheckDigit = (int)substr($patientUid, 7, 1);
    
    try {
        // 根据前7位重新计算一次校验码
        $calculatedCheckDigit = _calculateCheckDigit($prefix);
        // 比较计算出的校验码和ID中自带的校验码是否一致
        return $providedCheckDigit === $calculatedCheckDigit;
    } catch (InvalidArgumentException $e) {
        // 如果_calculateCheckDigit因为前缀格式错误抛出异常，说明ID无效
        return false;
    }
}
