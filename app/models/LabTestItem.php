<?php
// 文件路径: app/models/LabTestItem.php
// 描述: 检验项目模型 (版本2 - JOIN 分类名称)

/**
 * 获取所有检验项目，并包含分类名称。
 * @param PDO $pdo PDO数据库连接对象。
 * @param bool $only_active 是否只获取激活的项目。
 * @return array
 */
function getAllLabTestItems(PDO $pdo, bool $only_active = false): array {
    try {
        $sql = "SELECT 
                    li.id, 
                    li.name, 
                    li.unit, 
                    li.reference_range, 
                    li.is_active, 
                    li.created_at,
                    lc.name as category_name,  -- 获取分类名称
                    li.category_id             -- 仍然获取 category_id 以便其他操作
                FROM lab_test_items li
                LEFT JOIN lab_test_categories lc ON li.category_id = lc.id";
        
        if ($only_active) {
            $sql .= " WHERE li.is_active = 1";
        }
        $sql .= " ORDER BY li.name ASC";
        
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取所有检验项目失败 (with category): " . $e->getMessage());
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
        // 如果编辑时也需要显示分类名称，这里也可以JOIN，但通常表单会用ID去匹配下拉列表
        $stmt = $pdo->prepare("SELECT id, name, category_id, unit, reference_range, is_active FROM lab_test_items WHERE id = ?");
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

    $sql = "INSERT INTO lab_test_items (name, category_id, unit, reference_range, is_active, created_by_user_id)
            VALUES (:name, :category_id, :unit, :reference_range, :is_active, :created_by_user_id)";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':name' => trim($itemData['name']),
            ':category_id' => $itemData['category_id'] ?? null, // 允许 category_id 为空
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
    // category_id 可以被设为 null
    if (array_key_exists('category_id', $itemData)) {
        $fields[] = 'category_id = :category_id';
        $params[':category_id'] = $itemData['category_id'] === '' || $itemData['category_id'] === null ? null : (int)$itemData['category_id'];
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

    if (empty($fields)) {
        return true;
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
