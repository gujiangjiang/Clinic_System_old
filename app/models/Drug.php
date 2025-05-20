<?php
// 文件路径: app/models/Drug.php
// 描述: 药品信息模型

/**
 * 获取所有药品信息，并可选择包含分类名称。
 * @param PDO $pdo PDO数据库连接对象。
 * @param bool $only_active 是否只获取激活的药品。
 * @return array
 */
function getAllDrugs(PDO $pdo, bool $only_active = false): array {
    try {
        $sql = "SELECT 
                    d.id, 
                    d.name, 
                    d.generic_name, 
                    d.manufacturer,
                    d.dosage_form,
                    d.strength,
                    d.unit,
                    d.route_of_administration,
                    d.frequency,
                    d.price,
                    d.is_prescription,
                    d.is_restricted,
                    d.stock,
                    d.is_active, 
                    d.created_at,
                    dc.name as category_name,
                    d.category_id
                FROM drugs d
                LEFT JOIN drug_categories dc ON d.category_id = dc.id";
        
        $conditions = [];
        if ($only_active) {
            $conditions[] = "d.is_active = 1";
        }
        // 如果有其他筛选条件，可以在这里添加
        // 예를 들어, if (!empty($filter_category_id)) { $conditions[] = "d.category_id = " . (int)$filter_category_id; }

        if (!empty($conditions)) {
            $sql .= " WHERE " . implode(" AND ", $conditions);
        }
        $sql .= " ORDER BY d.name ASC";
        
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取所有药品信息失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 根据ID获取单个药品信息。
 * @param PDO $pdo
 * @param int $drugId
 * @return array|false
 */
function getDrugById(PDO $pdo, int $drugId) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM drugs WHERE id = ?");
        $stmt->execute([$drugId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取药品信息失败 (ID: {$drugId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 创建一个新的药品记录。
 * @param PDO $pdo
 * @param array $drugData 包含药品数据的数组。
 * @return string|false Inserted ID or false on failure.
 */
function createDrug(PDO $pdo, array $drugData) {
    if (empty($drugData['name']) || !isset($drugData['created_by_user_id'])) {
        error_log("创建药品失败：药品名称和创建者ID不能为空。");
        return false;
    }
    if (!isset($drugData['price']) || !is_numeric($drugData['price']) || $drugData['price'] < 0) {
        $drugData['price'] = 0.00; // 确保价格有效，或设为默认
    }


    $sql = "INSERT INTO drugs (
                name, generic_name, manufacturer, dosage_form, strength, unit, 
                route_of_administration, frequency, category_id, price, 
                is_prescription, is_restricted, stock, notes, is_active, created_by_user_id
            ) VALUES (
                :name, :generic_name, :manufacturer, :dosage_form, :strength, :unit, 
                :route_of_administration, :frequency, :category_id, :price, 
                :is_prescription, :is_restricted, :stock, :notes, :is_active, :created_by_user_id
            )";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':name' => trim($drugData['name']),
            ':generic_name' => trim($drugData['generic_name'] ?? ''),
            ':manufacturer' => trim($drugData['manufacturer'] ?? ''),
            ':dosage_form' => trim($drugData['dosage_form'] ?? ''),
            ':strength' => trim($drugData['strength'] ?? ''),
            ':unit' => trim($drugData['unit'] ?? ''),
            ':route_of_administration' => trim($drugData['route_of_administration'] ?? ''),
            ':frequency' => trim($drugData['frequency'] ?? ''),
            ':category_id' => isset($drugData['category_id']) && $drugData['category_id'] !== '' ? (int)$drugData['category_id'] : null,
            ':price' => (float)$drugData['price'],
            ':is_prescription' => isset($drugData['is_prescription']) ? (int)$drugData['is_prescription'] : 1,
            ':is_restricted' => isset($drugData['is_restricted']) ? (int)$drugData['is_restricted'] : 0,
            ':stock' => isset($drugData['stock']) ? (int)$drugData['stock'] : 0,
            ':notes' => trim($drugData['notes'] ?? ''),
            ':is_active' => $drugData['is_active'] ?? 1,
            ':created_by_user_id' => (int)$drugData['created_by_user_id'],
        ]);
        $lastId = $pdo->lastInsertId();
        return ($lastId && $lastId !== "0") ? $lastId : false;
    } catch (PDOException $e) {
        $logMessage = "创建药品数据库操作失败。输入名称: '" . htmlspecialchars($drugData['name'] ?? 'N/A') . "'. ";
        if ($e->getCode() == 23000 || (strpos(strtolower($e->getMessage()), 'unique constraint failed') !== false)) {
            // 假设 name 字段有 UNIQUE 约束
            $logMessage .= "错误类型: 药品名称已存在 (UNIQUE constraint violation). ";
        } elseif (strpos(strtolower($e->getMessage()), 'foreign key constraint failed') !== false) {
            $logMessage .= "错误类型: 外键约束失败 (FOREIGN KEY constraint failed). 检查 category_id 或 created_by_user_id 是否有效. ";
        }
        $logMessage .= "PDO Code: " . $e->getCode() . ". PDO Message: " . $e->getMessage();
        error_log($logMessage);
        return false;
    }
}

/**
 * 更新一个现有的药品记录。
 * @param PDO $pdo
 * @param int $drugId
 * @param array $drugData
 * @return bool
 */
function updateDrug(PDO $pdo, int $drugId, array $drugData): bool {
    $fields = [];
    $params = [':id' => $drugId];

    if (isset($drugData['name']) && trim($drugData['name']) !== '') { $fields[] = 'name = :name'; $params[':name'] = trim($drugData['name']); }
    if (array_key_exists('generic_name', $drugData)) { $fields[] = 'generic_name = :generic_name'; $params[':generic_name'] = trim($drugData['generic_name']); }
    if (array_key_exists('manufacturer', $drugData)) { $fields[] = 'manufacturer = :manufacturer'; $params[':manufacturer'] = trim($drugData['manufacturer']); }
    if (array_key_exists('dosage_form', $drugData)) { $fields[] = 'dosage_form = :dosage_form'; $params[':dosage_form'] = trim($drugData['dosage_form']); }
    if (array_key_exists('strength', $drugData)) { $fields[] = 'strength = :strength'; $params[':strength'] = trim($drugData['strength']); }
    if (array_key_exists('unit', $drugData)) { $fields[] = 'unit = :unit'; $params[':unit'] = trim($drugData['unit']); }
    if (array_key_exists('route_of_administration', $drugData)) { $fields[] = 'route_of_administration = :route_of_administration'; $params[':route_of_administration'] = trim($drugData['route_of_administration']); }
    if (array_key_exists('frequency', $drugData)) { $fields[] = 'frequency = :frequency'; $params[':frequency'] = trim($drugData['frequency']); }
    if (array_key_exists('category_id', $drugData)) { $fields[] = 'category_id = :category_id'; $params[':category_id'] = ($drugData['category_id'] === '' || $drugData['category_id'] === null) ? null : (int)$drugData['category_id']; }
    if (isset($drugData['price']) && is_numeric($drugData['price']) && $drugData['price'] >= 0) { $fields[] = 'price = :price'; $params[':price'] = (float)$drugData['price']; }
    if (isset($drugData['is_prescription'])) { $fields[] = 'is_prescription = :is_prescription'; $params[':is_prescription'] = (int)$drugData['is_prescription']; }
    if (isset($drugData['is_restricted'])) { $fields[] = 'is_restricted = :is_restricted'; $params[':is_restricted'] = (int)$drugData['is_restricted']; }
    if (isset($drugData['stock']) && is_numeric($drugData['stock'])) { $fields[] = 'stock = :stock'; $params[':stock'] = (int)$drugData['stock']; }
    if (array_key_exists('notes', $drugData)) { $fields[] = 'notes = :notes'; $params[':notes'] = trim($drugData['notes']); }
    if (isset($drugData['is_active'])) { $fields[] = 'is_active = :is_active'; $params[':is_active'] = (int)$drugData['is_active']; }

    if (empty($fields)) {
        return true; // 没有要更新的字段
    }

    $sql = "UPDATE drugs SET " . implode(', ', $fields) . ", updated_at = CURRENT_TIMESTAMP WHERE id = :id";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        $logMessage = "更新药品信息数据库操作失败 (ID: {$drugId}). 输入名称: '" . htmlspecialchars($drugData['name'] ?? 'N/A') . "'. ";
        if ($e->getCode() == 23000) {
            if (strpos(strtolower($e->getMessage()), 'unique constraint failed') !== false) {
                $logMessage .= "错误类型: 药品名称可能已存在 (UNIQUE constraint violation). ";
            } elseif (strpos(strtolower($e->getMessage()), 'foreign key constraint failed') !== false) {
                $logMessage .= "错误类型: 外键约束失败 (FOREIGN KEY constraint failed). ";
            } else {
                $logMessage .= "错误类型: 完整性约束冲突. ";
            }
        }
        $logMessage .= "PDO Code: " . $e->getCode() . ". PDO Message: " . $e->getMessage();
        error_log($logMessage);
        return false;
    }
}

/**
 * 删除一个药品记录。
 * @param PDO $pdo
 * @param int $drugId
 * @return bool
 */
function deleteDrug(PDO $pdo, int $drugId): bool {
    // 检查是否被处方引用 (如果 prescriptions 表将来会直接关联 drug_id)
    // $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM prescription_details WHERE drug_id = ?"); // 假设有 prescription_details 表
    // $stmt_check->execute([$drugId]);
    // if ($stmt_check->fetchColumn() > 0) {
    //     error_log("删除药品ID {$drugId} 失败：该药品已被处方引用。");
    //     return false;
    // }

    $sql = "DELETE FROM drugs WHERE id = ?";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$drugId]);
    } catch (PDOException $e) {
        error_log("删除药品信息失败 (ID: {$drugId}): " . $e->getMessage());
        return false;
    }
}
?>
