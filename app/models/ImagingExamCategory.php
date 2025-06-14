<?php
// 文件路径: app/models/ImagingExamCategory.php
// 描述: 检查项目分类模型 (版本2 - 修复 PHP 7.x str_contains 错误)

/**
 * 获取所有检查项目分类。
 * @param PDO $pdo PDO数据库连接对象。
 * @param bool $only_active 是否只获取激活的分类。
 * @return array
 */
function getAllImagingExamCategories(PDO $pdo, bool $only_active = false): array {
    try {
        $sql = "SELECT id, name, description, is_active, created_at FROM imaging_exam_categories";
        if ($only_active) {
            $sql .= " WHERE is_active = 1";
        }
        $sql .= " ORDER BY is_active DESC, id ASC";
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取所有检查项目分类失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 根据ID获取单个检查项目分类。
 * @param PDO $pdo
 * @param int $categoryId
 * @return array|false
 */
function getImagingExamCategoryById(PDO $pdo, int $categoryId) {
    try {
        $stmt = $pdo->prepare("SELECT id, name, description, is_active FROM imaging_exam_categories WHERE id = ?");
        $stmt->execute([$categoryId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取检查项目分类失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 创建一个新的检查项目分类。
 * @param PDO $pdo
 * @param array $categoryData
 * @return string|false Inserted ID or false on failure.
 */
function createImagingExamCategory(PDO $pdo, array $categoryData) {
    if (empty($categoryData['name'])) {
        error_log("创建检查项目分类失败：分类名称不能为空。");
        return false;
    }

    $sql = "INSERT INTO imaging_exam_categories (name, description, is_active)
            VALUES (:name, :description, :is_active)";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':name' => trim($categoryData['name']),
            ':description' => trim($categoryData['description'] ?? ''),
            ':is_active' => $categoryData['is_active'] ?? 1,
        ]);
        $lastId = $pdo->lastInsertId();
        return ($lastId && $lastId !== "0") ? $lastId : false;
    } catch (PDOException $e) {
        // 替换 str_contains() 为 PHP 7.x 兼容的 strpos() !== false
        if ($e->getCode() == 23000 || (strpos($e->getMessage(), 'UNIQUE constraint failed') !== false)) {
            error_log("创建检查项目分类失败：分类名称 '" . htmlspecialchars($categoryData['name']) . "' 已存在。");
        } else {
            error_log("创建检查项目分类数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 更新一个现有的检查项目分类。
 * @param PDO $pdo
 * @param int $categoryId
 * @param array $categoryData
 * @return bool
 */
function updateImagingExamCategory(PDO $pdo, int $categoryId, array $categoryData): bool {
    $fields = [];
    $params = [':id' => $categoryId];

    if (isset($categoryData['name']) && trim($categoryData['name']) !== '') {
        $fields[] = 'name = :name';
        $params[':name'] = trim($categoryData['name']);
    }
    if (array_key_exists('description', $categoryData)) {
        $fields[] = 'description = :description';
        $params[':description'] = trim($categoryData['description']);
    }
    if (isset($categoryData['is_active'])) {
        $fields[] = 'is_active = :is_active';
        $params[':is_active'] = (int)$categoryData['is_active'];
    }

    if (empty($fields)) {
        return true; // 没有要更新的字段
    }

    $sql = "UPDATE imaging_exam_categories SET " . implode(', ', $fields) . ", updated_at = CURRENT_TIMESTAMP WHERE id = :id";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        // 替换 str_contains() 为 PHP 7.x 兼容的 strpos() !== false
        if ($e->getCode() == 23000 || (strpos($e->getMessage(), 'UNIQUE constraint failed') !== false)) {
            error_log("更新检查项目分类失败：分类名称 '" . htmlspecialchars($categoryData['name'] ?? '') . "' 可能已存在。");
        } else {
            error_log("更新检查项目分类数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 删除一个检查项目分类。
 * 注意: 删除分类时，关联到此分类的 imaging_exam_items 的 category_id 会被设为 NULL (ON DELETE SET NULL)。
 * @param PDO $pdo
 * @param int $categoryId
 * @return bool
 */
function deleteImagingExamCategory(PDO $pdo, int $categoryId): bool {
    $sql = "DELETE FROM imaging_exam_categories WHERE id = ?";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$categoryId]);
    } catch (PDOException $e) {
        error_log("删除检查项目分类失败: " . $e->getMessage());
        return false;
    }
}
?>
