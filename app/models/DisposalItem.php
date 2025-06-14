<?php
// 文件路径: app/models/DisposalItem.php
// 描述: 处置项目模型，处理与 disposal_items 表相关的数据库操作

/**
 * 获取所有处置项目信息。
 * @param PDO $pdo PDO数据库连接对象。
 * @param bool $only_active (可选) 是否只获取状态为激活的项目，默认为false（获取所有）。
 * @return array 返回包含处置项目信息的数组。
 */
function getAllDisposalItems(PDO $pdo, bool $only_active = false): array {
    try {
        $sql = "SELECT di.id, di.name, di.description, di.price, di.is_active, di.created_at, di.updated_at, u.username as created_by_username
                FROM disposal_items di
                JOIN users u ON di.created_by_user_id = u.id";
        if ($only_active) {
            $sql .= " WHERE di.is_active = 1";
        }
        $sql .= " ORDER BY di.is_active DESC, di.id ASC";
        $stmt = $pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("获取所有处置项目失败: " . $e->getMessage());
        return [];
    }
}

/**
 * 根据ID获取单个处置项目信息。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $itemId 处置项目ID。
 * @return array|false 如果找到则返回项目信息数组，否则返回false。
 */
function getDisposalItemById(PDO $pdo, int $itemId) {
    try {
        $stmt = $pdo->prepare("SELECT id, name, description, price, is_active, created_by_user_id FROM disposal_items WHERE id = ?");
        $stmt->execute([$itemId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result === false ? false : $result;
    } catch (PDOException $e) {
        error_log("根据ID获取处置项目失败 (ID: {$itemId}): " . $e->getMessage());
        return false;
    }
}

/**
 * 创建一个新的处置项目。
 * created_at 和 updated_at 由数据库 DEFAULT CURRENT_TIMESTAMP 和触发器处理。
 * @param PDO $pdo PDO数据库连接对象。
 * @param array $itemData 包含处置项目数据的数组 (name, description, price, is_active, created_by_user_id)。
 * @return string|false 成功则返回新创建项目的ID，失败则返回false。
 */
function createDisposalItem(PDO $pdo, array $itemData) {
    if (empty($itemData['name']) || !isset($itemData['price']) || !isset($itemData['created_by_user_id'])) {
        error_log("创建处置项目失败：项目名称、价格和创建者ID不能为空。传入数据: " . print_r($itemData, true));
        return false;
    }
    if (!is_numeric($itemData['price']) || (float)$itemData['price'] < 0) {
        error_log("创建处置项目失败：价格必须为非负数字。");
        return false;
    }

    $sql = "INSERT INTO disposal_items (name, description, price, is_active, created_by_user_id) 
            VALUES (:name, :description, :price, :is_active, :created_by_user_id)";
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':name' => trim($itemData['name']),
            ':description' => trim($itemData['description'] ?? ''),
            ':price' => (float)$itemData['price'],
            ':is_active' => $itemData['is_active'] ?? 1,
            ':created_by_user_id' => (int)$itemData['created_by_user_id']
        ]);
        $lastId = $pdo->lastInsertId();
        return ($lastId && $lastId !== "0") ? (string)$lastId : false;
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) { 
            error_log("创建处置项目失败：项目名称 '" . htmlspecialchars($itemData['name']) . "' 可能已存在。");
        } else {
            error_log("创建处置项目数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 更新一个已存在的处置项目信息。
 * updated_at 将由数据库触发器自动更新。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $itemId 要更新的项目ID。
 * @param array $itemData 包含要更新的项目数据的数组。
 * @return bool 更新成功返回true，失败返回false。
 */
function updateDisposalItem(PDO $pdo, int $itemId, array $itemData): bool {
    $fields = [];
    $params = [':id' => $itemId];

    if (isset($itemData['name']) && trim($itemData['name']) !== '') {
        $fields[] = 'name = :name';
        $params[':name'] = trim($itemData['name']);
    }
    if (array_key_exists('description', $itemData)) { 
        $fields[] = 'description = :description';
        $params[':description'] = trim($itemData['description']);
    }
    if (isset($itemData['price']) && is_numeric($itemData['price']) && (float)$itemData['price'] >= 0) {
        $fields[] = 'price = :price';
        $params[':price'] = (float)$itemData['price'];
    }
    if (isset($itemData['is_active'])) {
        $fields[] = 'is_active = :is_active';
        $params[':is_active'] = (int)$itemData['is_active'];
    }
    // created_by_user_id 通常不应被更新

    if (empty($fields)) {
        return true; // 没有要更新的字段
    }

    $sql = "UPDATE disposal_items SET " . implode(', ', $fields) . " WHERE id = :id";
    try {
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) { 
            error_log("更新处置项目失败：项目名称 '" . htmlspecialchars($itemData['name'] ?? '') . "' 可能已被其他项目使用。");
        } else {
            error_log("更新处置项目 (ID: {$itemId}) 数据库操作失败: " . $e->getMessage());
        }
        return false;
    }
}

/**
 * 删除一个处置项目。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int $itemId 要删除的项目ID。
 * @return bool 删除成功返回true，失败返回false。
 */
function deleteDisposalItem(PDO $pdo, int $itemId): bool {
    // 未来如果处置项目被其他表引用（例如 "已执行处置表"），需要在此处添加检查
    // 例如:
    // $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM executed_disposals WHERE disposal_item_id = ?");
    // $stmt_check->execute([$itemId]);
    // if ($stmt_check->fetchColumn() > 0) {
    //     error_log("删除处置项目ID {$itemId} 失败：该项目已被使用。");
    //     return false;
    // }
    try {
        $stmt = $pdo->prepare("DELETE FROM disposal_items WHERE id = ?");
        return $stmt->execute([$itemId]);
    } catch (PDOException $e) {
        error_log("删除处置项目 (ID: {$itemId}) 失败: " . $e->getMessage());
        return false;
    }
}

?>
