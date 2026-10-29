<?php
// 文件路径: app/database/migrations/006_create_patient_id_sequences_table.php
// 描述: V10 - 单一 SQLite 方言书写（MySQL 经 sql_dialect 翻译器转换）
function migrate_create_patient_id_sequences_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS patient_id_sequences (
        sequence_year " . "INTEGER NOT NULL" . ",
        patient_type " . "INTEGER NOT NULL" . ",
        last_sequence " . "INTEGER NOT NULL DEFAULT 0" . ",
        PRIMARY KEY (sequence_year, patient_type)
    ) " . "" . ";
    ";

    migration_exec($pdo, $driver, $sql);
    return true;
}
// 备注:
// 该表是生成 patient_uid 的核心。
// sequence_year, patient_type: 联合主键，用于区分不同年份、不同类型的患者ID流水号。
// last_sequence: 记录了当前流水号的最大值。每次生成新ID时，会读取、锁定、加一、然后更新此值。