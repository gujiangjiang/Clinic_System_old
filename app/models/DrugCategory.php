<?php
// 文件路径: app/models/DrugCategory.php
// 描述: 药品分类模型（薄壳）—— 统一实现见 DictionaryCategoryRepository（消除三表重复代码）。

require_once __DIR__ . '/DictionaryCategoryRepository.php';

/**
 * 获取所有药品分类。
 * @param PDO $pdo PDO数据库连接对象。
 * @param bool $only_active 是否只获取激活的分类。
 * @return array
 */
function getAllDrugCategories(PDO $pdo, bool $only_active = false): array {
    return (new DictionaryCategoryRepository($pdo, 'drug_categories', '药品分类'))->getAll($only_active);
}

/**
 * 根据ID获取单个药品分类。
 * @param PDO $pdo
 * @param int $categoryId
 * @return array|false
 */
function getDrugCategoryById(PDO $pdo, int $categoryId) {
    return (new DictionaryCategoryRepository($pdo, 'drug_categories', '药品分类'))->getById($categoryId);
}

/**
 * 创建一个新的药品分类。
 * @param PDO $pdo
 * @param array $categoryData
 * @return string|false Inserted ID or false on failure.
 */
function createDrugCategory(PDO $pdo, array $categoryData) {
    return (new DictionaryCategoryRepository($pdo, 'drug_categories', '药品分类'))->create($categoryData);
}

/**
 * 更新一个现有的药品分类。
 * @param PDO $pdo
 * @param int $categoryId
 * @param array $categoryData
 * @return bool
 */
function updateDrugCategory(PDO $pdo, int $categoryId, array $categoryData): bool {
    return (new DictionaryCategoryRepository($pdo, 'drug_categories', '药品分类'))->update($categoryId, $categoryData);
}

/**
 * 删除一个药品分类。
 * 注意: 删除分类时，关联条目的 category_id 会被设为 NULL (ON DELETE SET NULL)。
 * @param PDO $pdo
 * @param int $categoryId
 * @return bool
 */
function deleteDrugCategory(PDO $pdo, int $categoryId): bool {
    return (new DictionaryCategoryRepository($pdo, 'drug_categories', '药品分类'))->delete($categoryId);
}
