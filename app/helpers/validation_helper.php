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

/**
 * 校验上传的 LOGO 文件内容是否安全（真实 MIME 类型校验 + SVG 脚本清洗）。
 * 不信任浏览器提交的 Content-Type，使用 finfo 读取文件真实类型；
 * 对 SVG 额外拒绝脚本、事件属性、外部实体等可执行内容，防止存储型 XSS。
 *
 * @param string $tmp_path 上传文件的临时路径
 * @param string $file_ext 已通过扩展名白名单的扩展名（小写）
 * @return string|null 通过校验返回 null，否则返回错误描述
 */
function validate_logo_upload_content(string $tmp_path, string $file_ext): ?string {
    if (!is_file($tmp_path)) {
        return '临时文件不存在。';
    }

    // 1. 检测真实 MIME 类型（finfo 扩展不可用时跳过此步，保留扩展名白名单兜底）
    if (function_exists('finfo_open')) {
        $file_mime = '';
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected = finfo_file($finfo, $tmp_path);
            finfo_close($finfo);
            if (is_string($detected)) {
                $file_mime = $detected;
            }
        }
        // 部分 libmagic 版本会把 SVG 识别为普通文本/XML 类型，一并接受
        $allowed_mime_map = [
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png'  => ['image/png'],
            'gif'  => ['image/gif'],
            'svg'  => ['image/svg+xml', 'text/plain', 'text/html', 'text/xml', 'application/xml'],
        ];
        $allowed_mimes = $allowed_mime_map[$file_ext] ?? [];
        if ($file_mime !== '' && !in_array($file_mime, $allowed_mimes, true)) {
            return "文件内容与扩展名不符（检测到 MIME 类型: {$file_mime}）。";
        }
    }

    // 2. SVG 安全清洗：拒绝含脚本 / 事件属性 / 外部实体等内容的 SVG
    if ($file_ext === 'svg') {
        $content = file_get_contents($tmp_path);
        if ($content === false) {
            return '无法读取 SVG 文件内容。';
        }
        $dangerous_patterns = [
            '/<\s*script/i',            // <script> 标签
            '/<\s*foreignObject/i',     // foreignObject 可嵌入 HTML
            '/<\s*(iframe|embed|object)/i',
            '/javascript\s*:/i',        // javascript: 伪协议
            '/\son[a-z]+\s*=/i',        // onload / onclick 等事件属性
            '/<!ENTITY/i',              // XXE 外部实体
            '/<\?php/i',                // 嵌入 PHP 代码
            '/data\s*:\s*text\/html/i', // data:text/html 伪协议
        ];
        foreach ($dangerous_patterns as $pattern) {
            if (preg_match($pattern, $content)) {
                return 'SVG 文件包含不安全的脚本或事件代码，已拒绝上传。';
            }
        }
    }

    return null;
}

?>
