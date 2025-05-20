<?php
// 文件路径: app/controllers/DrugController.php
// 描述: 药品分类与药品信息管理的控制器 (版本3 - 添加药品信息管理函数)

require_once __DIR__ . '/../models/DrugCategory.php';
require_once __DIR__ . '/../models/Drug.php'; // 现在我们将使用这个模型
require_once __DIR__ . '/../helpers/auth_helper.php'; 

// --- 药品分类管理 (Drug Category Management) ---
// ... (药品分类相关的函数保持不变，此处省略以保持简洁) ...
/**
 * 显示药品分类列表页面。
 * @param PDO $pdo
 */
function admin_drug_categories_list(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "药品分类管理";
    $categories = getAllDrugCategories($pdo);
    require_once __DIR__ . '/../views/admin/drug_categories_list_view.php';
}
/**
 * 显示添加新药品分类的表单页面。
 * @param PDO $pdo
 */
function admin_add_drug_category_form(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "添加新药品分类";
    require_once __DIR__ . '/../views/admin/drug_category_form_view.php';
}
/**
 * 处理创建新药品分类的请求。
 * @param PDO $pdo
 */
function admin_create_drug_category(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drug_categories'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $categoryData = [
            'name' => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        $_SESSION['form_input_data'] = $_POST;
        if (empty($categoryData['name'])) {
            $_SESSION['error_message'] = "分类名称不能为空。";
        } else {
            $categoryId = createDrugCategory($pdo, $categoryData);
            if ($categoryId) {
                $_SESSION['success_message'] = "药品分类 '" . htmlspecialchars($categoryData['name']) . "' 创建成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drug_categories');
                exit;
            } else {
                $_SESSION['error_message'] = "创建药品分类失败。可能是名称已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_drug_category');
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drug_categories');
    exit;
}
/**
 * 显示编辑药品分类的表单页面。
 * @param PDO $pdo
 * @param int|null $categoryId
 */
function admin_edit_drug_category_form(PDO $pdo, ?int $categoryId): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    if ($categoryId === null || $categoryId <= 0) { $_SESSION['error_message'] = "无效的药品分类ID。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drug_categories'); exit; }
    $category = getDrugCategoryById($pdo, $categoryId);
    if (!$category) { $_SESSION['error_message'] = "未找到ID为 " . htmlspecialchars($categoryId) . " 的药品分类。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drug_categories'); exit; }
    $page_title = "编辑药品分类: " . htmlspecialchars($category['name']);
    require_once __DIR__ . '/../views/admin/drug_category_form_view.php';
}
/**
 * 处理更新药品分类的请求。
 * @param PDO $pdo
 */
function admin_update_drug_category(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drug_categories'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['id'])) {
        $categoryId = (int)$_GET['id'];
        $categoryData = [
            'name' => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'is_active' => isset($_POST['is_active_submitted']) ? (isset($_POST['is_active']) ? 1 : 0) : null,
        ];
        if ($categoryData['is_active'] === null) unset($categoryData['is_active']);
        $_SESSION['form_input_data'] = $_POST;
        if (empty($categoryData['name'])) {
            $_SESSION['error_message'] = "分类名称不能为空。";
        } else {
            if (updateDrugCategory($pdo, $categoryId, $categoryData)) {
                $_SESSION['success_message'] = "药品分类更新成功！";
                unset($_SESSION['form_input_data']);
                 header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drug_categories'); // 成功后返回列表
                exit;
            } else {
                $_SESSION['error_message'] = "更新药品分类失败。可能是名称已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_drug_category&id=' . $categoryId); // 失败时返回编辑页
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drug_categories');
    exit;
}
/**
 * 处理删除药品分类的请求。
 * @param PDO $pdo
 * @param int|null $categoryId
 */
function admin_delete_drug_category(PDO $pdo, ?int $categoryId): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drug_categories'); exit; }
    if ($categoryId === null || $categoryId <= 0) {
        $_SESSION['error_message'] = "无效的药品分类ID。";
    } else {
        if (deleteDrugCategory($pdo, $categoryId)) {
            $_SESSION['success_message'] = "药品分类 ID " . htmlspecialchars($categoryId) . " 已成功删除。";
        } else {
            $_SESSION['error_message'] = "删除药品分类 ID " . htmlspecialchars($categoryId) . " 失败。";
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drug_categories');
    exit;
}

// --- 药品信息管理 (Drug Management) ---

/**
 * 显示药品信息列表页面。
 * @param PDO $pdo
 */
function admin_drugs_list(PDO $pdo): void {
    if (!is_admin()) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }
    $page_title = "药品信息管理";
    $drugs = getAllDrugs($pdo); // 从 Drug.php 模型获取数据
    require_once __DIR__ . '/../views/admin/drugs_list_view.php'; // 需要创建此视图
}

/**
 * 显示添加新药品的表单页面。
 * @param PDO $pdo
 */
function admin_add_drug_form(PDO $pdo): void {
    if (!is_admin()) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }
    $page_title = "添加新药品";
    $drug_categories = getAllDrugCategories($pdo, true); // 获取激活的药品分类用于下拉选择
    require_once __DIR__ . '/../views/admin/drug_form_view.php'; // 需要创建此视图
}

/**
 * 处理创建新药品的请求。
 * @param PDO $pdo
 */
function admin_create_drug(PDO $pdo): void {
    if (!is_admin()) {
        $_SESSION['error_message'] = "您没有权限执行此操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drugs');
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $drugData = [
            'name' => trim($_POST['name'] ?? ''),
            'generic_name' => trim($_POST['generic_name'] ?? ''),
            'manufacturer' => trim($_POST['manufacturer'] ?? ''),
            'dosage_form' => trim($_POST['dosage_form'] ?? ''),
            'strength' => trim($_POST['strength'] ?? ''),
            'unit' => trim($_POST['unit'] ?? ''),
            'route_of_administration' => trim($_POST['route_of_administration'] ?? ''),
            'frequency' => trim($_POST['frequency'] ?? ''),
            'category_id' => !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null,
            'price' => isset($_POST['price']) && is_numeric($_POST['price']) ? (float)$_POST['price'] : 0.00,
            'is_prescription' => isset($_POST['is_prescription']) ? 1 : 0,
            'is_restricted' => isset($_POST['is_restricted']) ? 1 : 0,
            'stock' => isset($_POST['stock']) && is_numeric($_POST['stock']) ? (int)$_POST['stock'] : 0,
            'notes' => trim($_POST['notes'] ?? ''),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'created_by_user_id' => get_current_user_id(),
        ];
        $_SESSION['form_input_data'] = $_POST;

        if (empty($drugData['name']) || $drugData['created_by_user_id'] === null) {
            $_SESSION['error_message'] = "药品名称不能为空，且创建者必须有效。";
        } else {
            $drugId = createDrug($pdo, $drugData);
            if ($drugId) {
                $_SESSION['success_message'] = "药品 '" . htmlspecialchars($drugData['name']) . "' 添加成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drugs');
                exit;
            } else {
                $_SESSION['error_message'] = "添加药品失败。可能是药品名称已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_drug');
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drugs');
    exit;
}

/**
 * 显示编辑药品的表单页面。
 * @param PDO $pdo
 * @param int|null $drugId
 */
function admin_edit_drug_form(PDO $pdo, ?int $drugId): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    if ($drugId === null || $drugId <= 0) { $_SESSION['error_message'] = "无效的药品ID。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drugs'); exit; }
    
    $drug = getDrugById($pdo, $drugId);
    if (!$drug) { $_SESSION['error_message'] = "未找到ID为 " . htmlspecialchars($drugId) . " 的药品。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drugs'); exit; }
    
    $page_title = "编辑药品: " . htmlspecialchars($drug['name']);
    $drug_categories = getAllDrugCategories($pdo, true); // 获取所有激活的药品分类
    require_once __DIR__ . '/../views/admin/drug_form_view.php'; // 需要创建此视图
}

/**
 * 处理更新药品的请求。
 * @param PDO $pdo
 */
function admin_update_drug(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drugs'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['id'])) {
        $drugId = (int)$_GET['id'];
        $drugData = [
            'name' => trim($_POST['name'] ?? ''),
            'generic_name' => trim($_POST['generic_name'] ?? ''),
            'manufacturer' => trim($_POST['manufacturer'] ?? ''),
            'dosage_form' => trim($_POST['dosage_form'] ?? ''),
            'strength' => trim($_POST['strength'] ?? ''),
            'unit' => trim($_POST['unit'] ?? ''),
            'route_of_administration' => trim($_POST['route_of_administration'] ?? ''),
            'frequency' => trim($_POST['frequency'] ?? ''),
            'category_id' => !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null,
            'price' => isset($_POST['price']) && is_numeric($_POST['price']) ? (float)$_POST['price'] : 0.00,
            'is_prescription' => isset($_POST['is_prescription']) ? 1 : 0,
            'is_restricted' => isset($_POST['is_restricted']) ? 1 : 0,
            'stock' => isset($_POST['stock']) && is_numeric($_POST['stock']) ? (int)$_POST['stock'] : 0,
            'notes' => trim($_POST['notes'] ?? ''),
            'is_active' => isset($_POST['is_active_submitted']) ? (isset($_POST['is_active']) ? 1 : 0) : null,
        ];
        if ($drugData['is_active'] === null) unset($drugData['is_active']);
         $_SESSION['form_input_data'] = $_POST;

        if (empty($drugData['name'])) {
            $_SESSION['error_message'] = "药品名称不能为空。";
        } else {
            if (updateDrug($pdo, $drugId, $drugData)) {
                $_SESSION['success_message'] = "药品信息更新成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drugs');
                exit;
            } else {
                $_SESSION['error_message'] = "更新药品信息失败。可能是药品名称已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_drug&id=' . $drugId);
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drugs');
    exit;
}

/**
 * 处理删除药品的请求。
 * @param PDO $pdo
 * @param int|null $drugId
 */
function admin_delete_drug(PDO $pdo, ?int $drugId): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drugs'); exit; }
    if ($drugId === null || $drugId <= 0) {
        $_SESSION['error_message'] = "无效的药品ID。";
    } else {
        if (deleteDrug($pdo, $drugId)) {
            $_SESSION['success_message'] = "药品 ID " . htmlspecialchars($drugId) . " 已成功删除。";
        } else {
            $_SESSION['error_message'] = "删除药品 ID " . htmlspecialchars($drugId) . " 失败。";
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_drugs');
    exit;
}

?>
