<?php
// 文件路径: app/models/LabTestItem.php
// 描述: 检验项目模型

/**
 * 获取所有检验项目。
 * @param PDO $pdo PDO数据库连接对象。
 * @param bool $only_active 是否只获取激活的项目。
 * @return array
 */
function getAllLabTestItems(PDO $pdo, bool $only_active = false): array {
    try {
        $sql = "SELECT id, name, category, unit, reference_range, is_active, created_at FROM lab_test_items";
        if ($only_active) {
            $sql .= " WHERE is_active = 1";
        }
        $sql .= " ORDER BY name ASC";
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取所有检验项目失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 根据ID获取单个检验项目。
 * @param PDO $pdo
 * @param int $itemId
 * @return array|false
 */
function getLabTestItemById(PDO $pdo, int $itemId) {
    try {
        $stmt = $pdo->prepare("SELECT id, name, category, unit, reference_range, is_active FROM lab_test_items WHERE id = ?");
        $stmt->execute([$itemId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取检验项目失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 创建一个新的检验项目。
 * @param PDO $pdo
 * @param array $itemData
 * @return string|false Inserted ID or false on failure.
 */
function createLabTestItem(PDO $pdo, array $itemData) {
    if (empty($itemData['name']) || !isset($itemData['created_by_user_id'])) {
        error_log("创建检验项目失败：项目名称和创建者ID不能为空。");
        return false;
    }

    $sql = "INSERT INTO lab_test_items (name, category, unit, reference_range, is_active, created_by_user_id)
            VALUES (:name, :category, :unit, :reference_range, :is_active, :created_by_user_id)";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':name' => trim($itemData['name']),
            ':category' => trim($itemData['category'] ?? ''),
            ':unit' => trim($itemData['unit'] ?? ''),
            ':reference_range' => trim($itemData['reference_range'] ?? ''),
            ':is_active' => $itemData['is_active'] ?? 1,
            ':created_by_user_id' => (int)$itemData['created_by_user_id'],
        ]);
        $lastId = $pdo->lastInsertId();
        return ($lastId && $lastId !== "0") ? $lastId : false;
    } catch (PDOException $e) {
        if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
            error_log("创建检验项目失败：项目名称 '" . htmlspecialchars($itemData['name']) . "' 已存在。");
        } else {
            error_log("创建检验项目数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 更新一个现有的检验项目。
 * @param PDO $pdo
 * @param int $itemId
 * @param array $itemData
 * @return bool
 */
function updateLabTestItem(PDO $pdo, int $itemId, array $itemData): bool {
    $fields = [];
    $params = [':id' => $itemId];

    if (isset($itemData['name']) && trim($itemData['name']) !== '') {
        $fields[] = 'name = :name';
        $params[':name'] = trim($itemData['name']);
    }
    if (array_key_exists('category', $itemData)) {
        $fields[] = 'category = :category';
        $params[':category'] = trim($itemData['category']);
    }
    if (array_key_exists('unit', $itemData)) {
        $fields[] = 'unit = :unit';
        $params[':unit'] = trim($itemData['unit']);
    }
    if (array_key_exists('reference_range', $itemData)) {
        $fields[] = 'reference_range = :reference_range';
        $params[':reference_range'] = trim($itemData['reference_range']);
    }
    if (isset($itemData['is_active'])) {
        $fields[] = 'is_active = :is_active';
        $params[':is_active'] = (int)$itemData['is_active'];
    }
    // created_by_user_id 通常不更新

    if (empty($fields)) {
        return true; // 没有要更新的字段
    }

    $sql = "UPDATE lab_test_items SET " . implode(', ', $fields) . ", updated_at = CURRENT_TIMESTAMP WHERE id = :id";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
            error_log("更新检验项目失败：项目名称 '" . htmlspecialchars($itemData['name'] ?? '') . "' 可能已存在。");
        } else {
            error_log("更新检验项目数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 删除一个检验项目。
 * @param PDO $pdo
 * @param int $itemId
 * @return bool
 */
function deleteLabTestItem(PDO $pdo, int $itemId): bool {
    // 检查是否被 ordered_lab_tests 引用
    $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM ordered_lab_tests WHERE lab_test_item_id = ?");
    $stmt_check->execute([$itemId]);
    if ($stmt_check->fetchColumn() > 0) {
        error_log("删除检验项目ID {$itemId} 失败：该项目已被医嘱引用。");
        return false;
    }

    $sql = "DELETE FROM lab_test_items WHERE id = ?";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$itemId]);
    } catch (PDOException $e) {
        error_log("删除检验项目失败: " . $e->getMessage());
        return false;
    }
}
?>
