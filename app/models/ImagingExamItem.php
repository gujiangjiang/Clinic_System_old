<?php
// 文件路径: app/models/ImagingExamItem.php
// 描述: 检查项目模型

/**
 * 获取所有检查项目。
 * @param PDO $pdo PDO数据库连接对象。
 * @param bool $only_active 是否只获取激活的项目。
 * @return array
 */
function getAllImagingExamItems(PDO $pdo, bool $only_active = false): array {
    try {
        $sql = "SELECT id, name, category, description, is_active, created_at FROM imaging_exam_items";
        if ($only_active) {
            $sql .= " WHERE is_active = 1";
        }
        $sql .= " ORDER BY name ASC";
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取所有检查项目失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 根据ID获取单个检查项目。
 * @param PDO $pdo
 * @param int $itemId
 * @return array|false
 */
function getImagingExamItemById(PDO $pdo, int $itemId) {
    try {
        $stmt = $pdo->prepare("SELECT id, name, category, description, is_active FROM imaging_exam_items WHERE id = ?");
        $stmt->execute([$itemId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取检查项目失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 创建一个新的检查项目。
 * @param PDO $pdo
 * @param array $itemData
 * @return string|false Inserted ID or false on failure.
 */
function createImagingExamItem(PDO $pdo, array $itemData) {
    if (empty($itemData['name']) || !isset($itemData['created_by_user_id'])) {
        error_log("创建检查项目失败：项目名称和创建者ID不能为空。");
        return false;
    }

    $sql = "INSERT INTO imaging_exam_items (name, category, description, is_active, created_by_user_id)
            VALUES (:name, :category, :description, :is_active, :created_by_user_id)";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':name' => trim($itemData['name']),
            ':category' => trim($itemData['category'] ?? ''),
            ':description' => trim($itemData['description'] ?? ''),
            ':is_active' => $itemData['is_active'] ?? 1,
            ':created_by_user_id' => (int)$itemData['created_by_user_id'],
        ]);
        $lastId = $pdo->lastInsertId();
        return ($lastId && $lastId !== "0") ? $lastId : false;
    } catch (PDOException $e) {
        if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
            error_log("创建检查项目失败：项目名称 '" . htmlspecialchars($itemData['name']) . "' 已存在。");
        } else {
            error_log("创建检查项目数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 更新一个现有的检查项目。
 * @param PDO $pdo
 * @param int $itemId
 * @param array $itemData
 * @return bool
 */
function updateImagingExamItem(PDO $pdo, int $itemId, array $itemData): bool {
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
    if (array_key_exists('description', $itemData)) {
        $fields[] = 'description = :description';
        $params[':description'] = trim($itemData['description']);
    }
    if (isset($itemData['is_active'])) {
        $fields[] = 'is_active = :is_active';
        $params[':is_active'] = (int)$itemData['is_active'];
    }

    if (empty($fields)) {
        return true;
    }

    $sql = "UPDATE imaging_exam_items SET " . implode(', ', $fields) . ", updated_at = CURRENT_TIMESTAMP WHERE id = :id";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'UNIQUE constraint failed')) {
            error_log("更新检查项目失败：项目名称 '" . htmlspecialchars($itemData['name'] ?? '') . "' 可能已存在。");
        } else {
            error_log("更新检查项目数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 删除一个检查项目。
 * @param PDO $pdo
 * @param int $itemId
 * @return bool
 */
function deleteImagingExamItem(PDO $pdo, int $itemId): bool {
    // 检查是否被 ordered_imaging_exams 引用
    $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM ordered_imaging_exams WHERE imaging_exam_item_id = ?");
    $stmt_check->execute([$itemId]);
    if ($stmt_check->fetchColumn() > 0) {
        error_log("删除检查项目ID {$itemId} 失败：该项目已被医嘱引用。");
        return false;
    }

    $sql = "DELETE FROM imaging_exam_items WHERE id = ?";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$itemId]);
    } catch (PDOException $e) {
        error_log("删除检查项目失败: " . $e->getMessage());
        return false;
    }
}
?>
