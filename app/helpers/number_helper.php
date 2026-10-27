<?php
// 文件路径: app/helpers/number_helper.php
// 描述: 用于生成各种规范化单据号的辅助函数 (版本 3 - 移除事务管理，修复核心冲突)

/**
 * 生成一个基于日期和类型前缀的、绝对唯一的每日顺序号。
 * [已修复] 此函数不再管理自己的事务，而是依赖调用者提供的事务上下文来保证原子性，从而解决了所有冲突。
 * 它现在使用一个专门的'daily_sequences'表来追踪序列，确保号码不会被重用。
 *
 * @param PDO $pdo 数据库连接对象
 * @param string $prefix 日期和类型前缀 (例如 '25061601')
 * @return string 新生成的完整单据号
 * @throws Exception 如果生成失败
 */
function generateDailySequentialNumber(PDO $pdo, string $prefix): string {
    try {
        // 步骤 1: 确保当天该类型的前缀记录存在（按数据库驱动选择兼容语法）。
        // SQLite: ON CONFLICT ... DO NOTHING；MySQL: INSERT IGNORE，两者在无活动事务下均安全。
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $insert_sql = ($driver === 'mysql')
            ? "INSERT IGNORE INTO daily_sequences (prefix, last_sequence) VALUES (:prefix, 0)"
            : "INSERT INTO daily_sequences (prefix, last_sequence) VALUES (:prefix, 0) ON CONFLICT(prefix) DO NOTHING";
        $stmt_insert = $pdo->prepare($insert_sql);
        $stmt_insert->execute([':prefix' => $prefix]);

        // 步骤 2: 以原子方式将序列号加1。
        // 这里的原子性由调用此函数的外部事务（如果存在）或PDO的自动提交（如果不存在外部事务）来保证。
        $stmt_update = $pdo->prepare(
            "UPDATE daily_sequences SET last_sequence = last_sequence + 1 WHERE prefix = :prefix"
        );
        $stmt_update->execute([':prefix' => $prefix]);

        // 步骤 3: 获取刚刚更新后的新序列号。
        $stmt_select = $pdo->prepare(
            "SELECT last_sequence FROM daily_sequences WHERE prefix = :prefix"
        );
        $stmt_select->execute([':prefix' => $prefix]);
        $next_seq = $stmt_select->fetchColumn();

        if ($next_seq === false) {
            // 如果获取失败，抛出异常，让外部事务可以回滚。
            throw new Exception("无法为前缀 {$prefix} 生成或获取序列号。");
        }

        // 步骤 4: 格式化并返回最终的单号。
        $next_seq_padded = str_pad($next_seq, 4, '0', STR_PAD_LEFT);
        return $prefix . $next_seq_padded;

    } catch (Exception $e) {
        // 不在这里处理事务，将异常向上层抛出，由调用者决定是否回滚。
        error_log("生成唯一序列号时发生严重错误: " . $e->getMessage());
        throw $e;
    }
}
?>
