<?php
// 文件路径: app/helpers/validation_helper.php
// 描述: 数据验证相关的辅助函数

/**
 * 校验18位中国大陆居民身份证号码的有效性。
 * 仅做基本格式和校验码验证。不包含地址码的有效性校验。
 *
 * @param string $idCardNumber 要校验的18位身份证号码。
 * @return bool 如果有效返回true，否则返回false。
 */
function isValidChineseIdCard(string $idCardNumber): bool {
    // 1. 长度验证
    if (strlen($idCardNumber) !== 18) {
        return false;
    }

    // 2. 前17位必须是数字
    if (!ctype_digit(substr($idCardNumber, 0, 17))) {
        return false;
    }

    // 3. 校验码验证 (GB11643-1999)
    $factor = [7, 9, 10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2]; // 加权因子
    $verifyCode = ['1', '0', 'X', '9', '8', '7', '6', '5', '4', '3', '2']; // 校验码对应值
    
    $checksum = 0;
    for ($i = 0; $i < 17; $i++) {
        $checksum += (int)$idCardNumber[$i] * $factor[$i];
    }
    
    $lastChar = strtoupper($idCardNumber[17]); // 最后一位校验码，转大写以处理小写x
    
    return $verifyCode[$checksum % 11] === $lastChar;
}

/**
 * 从18位身份证号码中提取出生日期。
 * @param string $idCardNumber
 * @return string|null 'Y-m-d' 格式的出生日期，或在无效时返回null。
 */
function getBirthDateFromIdCard(string $idCardNumber): ?string {
    if (strlen($idCardNumber) !== 18 || !ctype_digit(substr($idCardNumber, 0, 17))) {
        return null;
    }
    $year = substr($idCardNumber, 6, 4);
    $month = substr($idCardNumber, 10, 2);
    $day = substr($idCardNumber, 12, 2);

    if (checkdate((int)$month, (int)$day, (int)$year)) {
        return "{$year}-{$month}-{$day}";
    }
    return null;
}

/**
 * 从18位身份证号码中提取性别。
 * @param string $idCardNumber
 * @return string|null 'male', 'female', 或在无效时返回null。
 */
function getGenderFromIdCard(string $idCardNumber): ?string {
    if (strlen($idCardNumber) !== 18 || !ctype_digit(substr($idCardNumber, 0, 17))) {
        return null;
    }
    $genderCode = (int)$idCardNumber[16]; // 第17位是顺序码，奇数男，偶数女
    return ($genderCode % 2 !== 0) ? 'male' : 'female';
}

?>
