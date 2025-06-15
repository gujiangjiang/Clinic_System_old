<?php
// 文件路径: app/helpers/number_helper.php
// 描述: 用于生成各种规范化单据号的辅助函数

/**
 * 生成一个基于日期和类型前缀的每日顺序号。
 * 例如，可以生成 '250601010001' 这样的单据号。
 * 注意：此函数依赖于一个用于存储此单据号的VARCHAR列。
 *
 * @param PDO $pdo 数据库连接对象
 * @param string $prefix 日期和类型前缀 (例如 '25060101')
 * @param string $tableName 要查询的表名
 * @param string $columnName 用于查询的列名 (例如 'order_no')
 * @return string 新生成的完整单据号
 */
function generateDailySequentialNumber(PDO $pdo, string $prefix, string $tableName, string $columnName): string {
    // SQL查询当天已存在的最大单号
    $sql = "SELECT MAX($columnName) as max_no FROM $tableName WHERE $columnName LIKE :prefix";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':prefix' => $prefix . '%']);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    $next_seq = 1;
    // 如果今天已经有单据了，就在最大单据号的基础上加1
    if ($result && !empty($result['max_no'])) {
        // 从 '250601010001' 中提取末尾的 '0001'
        $last_seq_str = substr($result['max_no'], -4);
        $next_seq = (int)$last_seq_str + 1;
    }

    // 将新的流水号格式化为4位数，不足则在前面补0
    $next_seq_padded = str_pad($next_seq, 4, '0', STR_PAD_LEFT);

    // 拼接成完整的单据号
    return $prefix . $next_seq_padded;
}
?>
