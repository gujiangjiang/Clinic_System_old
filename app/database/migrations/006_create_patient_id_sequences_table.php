<?php
// 文件路径: app/database/migrations/006_create_patient_id_sequences_table.php
// 描述: V8 - 增加 IF NOT EXISTS
function migrate_create_patient_id_sequences_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS patient_id_sequences (
        sequence_year " . ($driver === 'mysql' ? "INT NOT NULL COMMENT '年份, 例如 2025'" : "INTEGER NOT NULL") . ",
        patient_type " . ($driver === 'mysql' ? "TINYINT(1) NOT NULL COMMENT '患者类型: 1=有身份证, 2=无身份证'" : "INTEGER NOT NULL") . ",
        last_sequence " . ($driver === 'mysql' ? "INT NOT NULL DEFAULT 0 COMMENT '该年度该类型的最后一个流水号'" : "INTEGER NOT NULL DEFAULT 0") . ",
        PRIMARY KEY (sequence_year, patient_type)
    ) " . ($driver === 'mysql' ? "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='患者ID生成器序列号表'" : "") . ";
    ";

    $pdo->exec($sql);
    return true;
}
// 备注:
// 该表是生成 patient_uid 的核心。
// sequence_year, patient_type: 联合主键，用于区分不同年份、不同类型的患者ID流水号。
// last_sequence: 记录了当前流水号的最大值。每次生成新ID时，会读取、锁定、加一、然后更新此值。