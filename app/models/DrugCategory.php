<?php
// 文件路径: app/models/DrugCategory.php
// 描述: 药品分类模型

/**
 * 获取所有药品分类。
 * @param PDO $pdo PDO数据库连接对象。
 * @param bool $only_active 是否只获取激活的分类。
 * @return array
 */
function getAllDrugCategories(PDO $pdo, bool $only_active = false): array {
    try {
        $sql = "SELECT id, name, description, is_active, created_at FROM drug_categories";
        if ($only_active) {
            $sql .= " WHERE is_active = 1";
        }
        $sql .= " ORDER BY is_active DESC, id ASC";
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取所有药品分类失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 根据ID获取单个药品分类。
 * @param PDO $pdo
 * @param int $categoryId
 * @return array|false
 */
function getDrugCategoryById(PDO $pdo, int $categoryId) {
    try {
        $stmt = $pdo->prepare("SELECT id, name, description, is_active FROM drug_categories WHERE id = ?");
        $stmt->execute([$categoryId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取药品分类失败: " . $e->getMessage());
        return false;
    }
}

/**
 * 创建一个新的药品分类。
 * @param PDO $pdo
 * @param array $categoryData (name, description, is_active)
 * @return string|false Inserted ID or false on failure.
 */
function createDrugCategory(PDO $pdo, array $categoryData) {
    if (empty($categoryData['name'])) {
        error_log("创建药品分类失败：分类名称不能为空。");
        return false;
    }

    $sql = "INSERT INTO drug_categories (name, description, is_active)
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
        $logMessage = "创建药品分类数据库操作失败。输入名称: '" . htmlspecialchars($categoryData['name'] ?? 'N/A') . "'. ";
        if ($e->getCode() == 23000 || (strpos(strtolower($e->getMessage()), 'unique constraint failed') !== false)) {
            $logMessage .= "错误类型: 名称已存在 (UNIQUE constraint violation). ";
        }
        $logMessage .= "PDO Code: " . $e->getCode() . ". PDO Message: " . $e->getMessage();
        error_log($logMessage);
        return false;
    }
}

/**
 * 更新一个现有的药品分类。
 * @param PDO $pdo
 * @param int $categoryId
 * @param array $categoryData
 * @return bool
 */
function updateDrugCategory(PDO $pdo, int $categoryId, array $categoryData): bool {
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

    $sql = "UPDATE drug_categories SET " . implode(', ', $fields) . ", updated_at = CURRENT_TIMESTAMP WHERE id = :id";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        $logMessage = "更新药品分类数据库操作失败 (ID: {$categoryId}). 输入名称: '" . htmlspecialchars($categoryData['name'] ?? 'N/A') . "'. ";
         if ($e->getCode() == 23000 || (strpos(strtolower($e->getMessage()), 'unique constraint failed') !== false)) {
            $logMessage .= "错误类型: 名称已存在 (UNIQUE constraint violation). ";
        }
        $logMessage .= "PDO Code: " . $e->getCode() . ". PDO Message: " . $e->getMessage();
        error_log($logMessage);
        return false;
    }
}

/**
 * 删除一个药品分类。
 * 注意: 删除分类时，关联到此分类的 drugs 表的 category_id 会被设为 NULL (ON DELETE SET NULL)。
 * @param PDO $pdo
 * @param int $categoryId
 * @return bool
 */
function deleteDrugCategory(PDO $pdo, int $categoryId): bool {
    // 检查是否有药品关联到此分类
    $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM drugs WHERE category_id = ?");
    $stmt_check->execute([$categoryId]);
    if ($stmt_check->fetchColumn() > 0) {
        // 根据业务逻辑，可以选择不允许删除，或者允许删除并让外键的 ON DELETE SET NULL 生效
        // error_log("删除药品分类ID {$categoryId} 失败：该分类下仍有药品。请先处理这些药品。");
        // return false; 
        // 当前外键设置为 ON DELETE SET NULL，所以允许删除，关联药品的 category_id 会变 NULL
    }

    $sql = "DELETE FROM drug_categories WHERE id = ?";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([$categoryId]);
    } catch (PDOException $e) {
        error_log("删除药品分类失败: " . $e->getMessage());
        return false;
    }
}
?>
