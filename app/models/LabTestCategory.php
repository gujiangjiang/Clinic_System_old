<?php
// 文件路径: app/models/LabTestCategory.php
// 描述: 检验项目分类模型（薄壳）—— 统一实现见 DictionaryCategoryRepository（消除三表重复代码）。

require_once __DIR__ . '/DictionaryCategoryRepository.php';

/**
 * 获取所有检验项目分类。
 * @param PDO $pdo PDO数据库连接对象。
 * @param bool $only_active 是否只获取激活的分类。
 * @return array
 */
function getAllLabTestCategories(PDO $pdo, bool $only_active = false): array {
    return (new DictionaryCategoryRepository($pdo, 'lab_test_categories', '检验项目分类'))->getAll($only_active);
}

/**
 * 根据ID获取单个检验项目分类。
 * @param PDO $pdo
 * @param int $categoryId
 * @return array|false
 */
function getLabTestCategoryById(PDO $pdo, int $categoryId) {
    return (new DictionaryCategoryRepository($pdo, 'lab_test_categories', '检验项目分类'))->getById($categoryId);
}

/**
 * 创建一个新的检验项目分类。
 * @param PDO $pdo
 * @param array $categoryData
 * @return string|false Inserted ID or false on failure.
 */
function createLabTestCategory(PDO $pdo, array $categoryData) {
    return (new DictionaryCategoryRepository($pdo, 'lab_test_categories', '检验项目分类'))->create($categoryData);
}

/**
 * 更新一个现有的检验项目分类。
 * @param PDO $pdo
 * @param int $categoryId
 * @param array $categoryData
 * @return bool
 */
function updateLabTestCategory(PDO $pdo, int $categoryId, array $categoryData): bool {
    return (new DictionaryCategoryRepository($pdo, 'lab_test_categories', '检验项目分类'))->update($categoryId, $categoryData);
}

/**
 * 删除一个检验项目分类。
 * 注意: 删除分类时，关联条目的 category_id 会被设为 NULL (ON DELETE SET NULL)。
 * @param PDO $pdo
 * @param int $categoryId
 * @return bool
 */
function deleteLabTestCategory(PDO $pdo, int $categoryId): bool {
    return (new DictionaryCategoryRepository($pdo, 'lab_test_categories', '检验项目分类'))->delete($categoryId);
}
