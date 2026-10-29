<?php
// 文件路径: app/models/DictionaryCategoryRepository.php
// 描述: 通用「字典分类表」仓库 —— 检验/检查/药品分类三张表结构完全一致，
//       统一在此实现 CRUD，消除三个模型文件中的重复实现（DRY）。
//       各分类模型文件保留原函数名的「薄壳」，对外接口、返回值与错误日志格式保持不变。

class DictionaryCategoryRepository
{
    private PDO $pdo;
    private string $table;
    private string $entity_label; // 日志文案使用的实体名（如：检验项目分类）

    public function __construct(PDO $pdo, string $table, string $entity_label)
    {
        $this->pdo = $pdo;
        $this->table = $table;
        $this->entity_label = $entity_label;
    }

    /** 获取全部分类（可选仅激活；排序与原实现一致：激活优先、ID 升序）。 */
    public function getAll(bool $only_active = false): array
    {
        try {
            $sql = "SELECT id, name, description, is_active, created_at FROM {$this->table}";
            if ($only_active) {
                $sql .= " WHERE is_active = 1";
            }
            $sql .= " ORDER BY is_active DESC, id ASC";
            $stmt = $this->pdo->query($sql);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("获取所有{$this->entity_label}失败: " . $e->getMessage());
            return [];
        }
    }

    /** 根据 ID 获取单个分类。 */
    public function getById(int $categoryId)
    {
        try {
            $stmt = $this->pdo->prepare("SELECT id, name, description, is_active FROM {$this->table} WHERE id = ?");
            $stmt->execute([$categoryId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            return $result === false ? false : $result;
        } catch (PDOException $e) {
            error_log("根据ID获取{$this->entity_label}失败: " . $e->getMessage());
            return false;
        }
    }

    /** 创建新分类，返回插入 ID（字符串）或 false。 */
    public function create(array $categoryData)
    {
        if (empty($categoryData['name'])) {
            error_log("创建{$this->entity_label}失败：分类名称不能为空。");
            return false;
        }

        $sql = "INSERT INTO {$this->table} (name, description, is_active)
                VALUES (:name, :description, :is_active)";
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                ':name' => trim($categoryData['name']),
                ':description' => trim($categoryData['description'] ?? ''),
                ':is_active' => $categoryData['is_active'] ?? 1,
            ]);
            $lastId = $this->pdo->lastInsertId();
            return ($lastId && $lastId !== "0") ? $lastId : false;
        } catch (PDOException $e) {
            if ($e->getCode() == 23000 || (strpos($e->getMessage(), 'UNIQUE constraint failed') !== false)) {
                error_log("创建{$this->entity_label}失败：分类名称 '" . htmlspecialchars($categoryData['name']) . "' 已存在。");
            } else {
                error_log("创建{$this->entity_label}数据库操作失败: " . $e->getMessage());
            }
            return false;
        }
    }

    /** 更新分类（部分字段更新；无字段可更新时返回 true）。 */
    public function update(int $categoryId, array $categoryData): bool
    {
        $fields = [];
        $params = [':id' => $categoryId];

        if (isset($categoryData['name']) && trim($categoryData['name']) !== '') {
            $fields[] = 'name = :name';
            $params[':name'] = trim($categoryData['name']);
        }
        if (array_key_exists('description', $categoryData)) {
            $fields[] = 'description = :description';
            $params[':description'] = trim((string)$categoryData['description']);
        }
        if (isset($categoryData['is_active'])) {
            $fields[] = 'is_active = :is_active';
            $params[':is_active'] = (int)$categoryData['is_active'];
        }

        if (empty($fields)) {
            return true; // 没有要更新的字段
        }

        $sql = "UPDATE {$this->table} SET " . implode(', ', $fields) . ", updated_at = CURRENT_TIMESTAMP WHERE id = :id";
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            if ($e->getCode() == 23000 || (strpos($e->getMessage(), 'UNIQUE constraint failed') !== false)) {
                error_log("更新{$this->entity_label}失败：分类名称 '" . htmlspecialchars($categoryData['name'] ?? '') . "' 可能已存在。");
            } else {
                error_log("更新{$this->entity_label}数据库操作失败: " . $e->getMessage());
            }
            return false;
        }
    }

    /** 删除分类（外键为 ON DELETE SET NULL，关联条目的 category_id 将置空）。 */
    public function delete(int $categoryId): bool
    {
        $sql = "DELETE FROM {$this->table} WHERE id = ?";
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([$categoryId]);
        } catch (PDOException $e) {
            error_log("删除{$this->entity_label}失败: " . $e->getMessage());
            return false;
        }
    }
}
