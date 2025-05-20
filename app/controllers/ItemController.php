<?php
// 文件路径: app/controllers/ItemController.php
// 描述: 检验与检查项目及分类管理的控制器 (版本6 - 完整代码，包含价格处理)

require_once __DIR__ . '/../models/LabTestItem.php';
require_once __DIR__ . '/../models/ImagingExamItem.php';
require_once __DIR__ . '/../models/LabTestCategory.php'; 
require_once __DIR__ . '/../models/ImagingExamCategory.php'; 
require_once __DIR__ . '/../helpers/auth_helper.php'; 

/**
 * 显示项目设置的主仪表盘页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_items_dashboard(PDO $pdo): void {
    if (!is_admin()) { 
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }
    $page_title = "检查、检验与药品设置";
    require_once __DIR__ . '/../views/admin/items_dashboard_view.php';
}

// --- 检验项目分类 (Lab Test Categories) ---

/**
 * 显示检验项目分类列表。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_lab_test_categories_list(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "检验项目分类管理";
    $categories = getAllLabTestCategories($pdo);
    require_once __DIR__ . '/../views/admin/lab_test_categories_list_view.php';
}

/**
 * 显示添加检验项目分类的表单。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_add_lab_test_category_form(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "添加新检验分类";
    require_once __DIR__ . '/../views/admin/lab_test_category_form_view.php';
}

/**
 * 处理创建检验项目分类的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_create_lab_test_category(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_categories'); exit; }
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
            $categoryId = createLabTestCategory($pdo, $categoryData);
            if ($categoryId) {
                $_SESSION['success_message'] = "检验分类 '" . htmlspecialchars($categoryData['name']) . "' 创建成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_categories');
                exit;
            } else {
                $_SESSION['error_message'] = "创建检验分类失败。可能是名称已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_lab_test_category');
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_categories');
    exit;
}

/**
 * 显示编辑检验项目分类的表单。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $categoryId 分类ID
 */
function admin_edit_lab_test_category_form(PDO $pdo, ?int $categoryId): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    if ($categoryId === null || $categoryId <= 0) { $_SESSION['error_message'] = "无效的检验分类ID。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_categories'); exit; }
    $category = getLabTestCategoryById($pdo, $categoryId);
    if (!$category) { $_SESSION['error_message'] = "未找到ID为 " . htmlspecialchars($categoryId) . " 的检验分类。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_categories'); exit; }
    $page_title = "编辑检验分类: " . htmlspecialchars($category['name']);
    require_once __DIR__ . '/../views/admin/lab_test_category_form_view.php';
}

/**
 * 处理更新检验项目分类的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_update_lab_test_category(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_categories'); exit; }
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
            if (updateLabTestCategory($pdo, $categoryId, $categoryData)) {
                $_SESSION['success_message'] = "检验分类更新成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_categories');
                exit;
            } else {
                $_SESSION['error_message'] = "更新检验分类失败。可能是名称已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_lab_test_category&id=' . $categoryId);
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_categories');
    exit;
}

/**
 * 处理删除检验项目分类的请求。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $categoryId 分类ID
 */
function admin_delete_lab_test_category(PDO $pdo, ?int $categoryId): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_categories'); exit; }
    if ($categoryId === null || $categoryId <= 0) {
        $_SESSION['error_message'] = "无效的检验分类ID。";
    } else {
        if (deleteLabTestCategory($pdo, $categoryId)) {
            $_SESSION['success_message'] = "检验分类 ID " . htmlspecialchars($categoryId) . " 已成功删除。";
        } else {
            $_SESSION['error_message'] = "删除检验分类 ID " . htmlspecialchars($categoryId) . " 失败。";
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_categories');
    exit;
}


// --- 检验项目 (Lab Test Items) ---

/**
 * 显示检验项目列表。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_lab_test_items_list(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "检验项目管理";
    $lab_test_items = getAllLabTestItems($pdo);
    require_once __DIR__ . '/../views/admin/lab_test_items_list_view.php';
}

/**
 * 显示添加检验项目的表单。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_add_lab_test_item_form(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "添加新检验项目";
    $categories = getAllLabTestCategories($pdo, true);
    require_once __DIR__ . '/../views/admin/lab_test_item_form_view.php';
}

/**
 * 处理创建检验项目的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_create_lab_test_item(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_items'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $current_user_id = get_current_user_id();
        $itemData = [
            'name' => trim($_POST['name'] ?? ''),
            'category_id' => !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null,
            'unit' => trim($_POST['unit'] ?? ''),
            'reference_range' => trim($_POST['reference_range'] ?? ''),
            'price' => isset($_POST['price']) && is_numeric($_POST['price']) ? (float)$_POST['price'] : 0.00,
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'created_by_user_id' => $current_user_id, 
        ];
        $_SESSION['form_input_data'] = $_POST;

        if (empty($itemData['name'])) { 
            $_SESSION['error_message'] = "项目名称不能为空。";
        } elseif ($itemData['created_by_user_id'] === null) { 
            $_SESSION['error_message'] = "无法确定项目创建者，请重新登录后尝试。";
        } else {
            $itemId = createLabTestItem($pdo, $itemData);
            if ($itemId) {
                $_SESSION['success_message'] = "检验项目 '" . htmlspecialchars($itemData['name']) . "' 创建成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_items');
                exit;
            } else {
                $_SESSION['error_message'] = "创建检验项目失败。可能是名称已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_lab_test_item');
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_items');
    exit;
}

/**
 * 显示编辑检验项目的表单。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $itemId 项目ID
 */
function admin_edit_lab_test_item_form(PDO $pdo, ?int $itemId): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    if ($itemId === null || $itemId <= 0) { $_SESSION['error_message'] = "无效的检验项目ID。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_items'); exit; }
    $item = getLabTestItemById($pdo, $itemId);
    if (!$item) { $_SESSION['error_message'] = "未找到ID为 " . htmlspecialchars($itemId) . " 的检验项目。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_items'); exit; }
    $page_title = "编辑检验项目: " . htmlspecialchars($item['name']);
    $categories = getAllLabTestCategories($pdo, true);
    require_once __DIR__ . '/../views/admin/lab_test_item_form_view.php';
}

/**
 * 处理更新检验项目的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_update_lab_test_item(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_items'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['id'])) {
        $itemId = (int)$_GET['id'];
        $itemData = [
            'name' => trim($_POST['name'] ?? ''),
            'category_id' => !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null,
            'unit' => trim($_POST['unit'] ?? ''),
            'reference_range' => trim($_POST['reference_range'] ?? ''),
            'price' => isset($_POST['price']) && is_numeric($_POST['price']) ? (float)$_POST['price'] : null,
            'is_active' => isset($_POST['is_active_submitted']) ? (isset($_POST['is_active']) ? 1 : 0) : null,
        ];
        if ($itemData['is_active'] === null) unset($itemData['is_active']);
        if ($itemData['price'] === null) unset($itemData['price']); 
        $_SESSION['form_input_data'] = $_POST;

        if (empty($itemData['name'])) {
            $_SESSION['error_message'] = "项目名称不能为空。";
        } else {
            if (updateLabTestItem($pdo, $itemId, $itemData)) {
                $_SESSION['success_message'] = "检验项目更新成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_items');
                exit;
            } else {
                $_SESSION['error_message'] = "更新检验项目失败。可能是名称已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_lab_test_item&id=' . $itemId);
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_items');
    exit;
}

/**
 * 处理删除检验项目的请求。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $itemId 项目ID
 */
function admin_delete_lab_test_item(PDO $pdo, ?int $itemId): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_items'); exit; }
    if ($itemId === null || $itemId <= 0) {
        $_SESSION['error_message'] = "无效的检验项目ID。";
    } else {
        if (deleteLabTestItem($pdo, $itemId)) {
            $_SESSION['success_message'] = "检验项目 ID " . htmlspecialchars($itemId) . " 删除成功。";
        } else {
            $_SESSION['error_message'] = "删除检验项目 ID " . htmlspecialchars($itemId) . " 失败 (可能已被医嘱引用)。";
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_lab_test_items');
    exit;
}


// --- 检查项目分类 (Imaging Exam Categories) ---

/**
 * 显示检查项目分类列表。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_imaging_exam_categories_list(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "检查项目分类管理";
    $categories = getAllImagingExamCategories($pdo);
    require_once __DIR__ . '/../views/admin/imaging_exam_categories_list_view.php';
}

/**
 * 显示添加检查项目分类的表单。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_add_imaging_exam_category_form(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "添加新检查分类";
    require_once __DIR__ . '/../views/admin/imaging_exam_category_form_view.php';
}

/**
 * 处理创建检查项目分类的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_create_imaging_exam_category(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_categories'); exit; }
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
            $categoryId = createImagingExamCategory($pdo, $categoryData);
            if ($categoryId) {
                $_SESSION['success_message'] = "检查分类 '" . htmlspecialchars($categoryData['name']) . "' 创建成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_categories');
                exit;
            } else {
                $_SESSION['error_message'] = "创建检查分类失败。可能是名称已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_imaging_exam_category');
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_categories');
    exit;
}

/**
 * 显示编辑检查项目分类的表单。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $categoryId 分类ID
 */
function admin_edit_imaging_exam_category_form(PDO $pdo, ?int $categoryId): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    if ($categoryId === null || $categoryId <= 0) { $_SESSION['error_message'] = "无效的检查分类ID。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_categories'); exit; }
    $category = getImagingExamCategoryById($pdo, $categoryId);
    if (!$category) { $_SESSION['error_message'] = "未找到ID为 " . htmlspecialchars($categoryId) . " 的检查分类。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_categories'); exit; }
    $page_title = "编辑检查分类: " . htmlspecialchars($category['name']);
    require_once __DIR__ . '/../views/admin/imaging_exam_category_form_view.php';
}

/**
 * 处理更新检查项目分类的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_update_imaging_exam_category(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_categories'); exit; }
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
            if (updateImagingExamCategory($pdo, $categoryId, $categoryData)) {
                $_SESSION['success_message'] = "检查分类更新成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_categories');
                exit;
            } else {
                $_SESSION['error_message'] = "更新检查分类失败。可能是名称已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_imaging_exam_category&id=' . $categoryId);
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_categories');
    exit;
}

/**
 * 处理删除检查项目分类的请求。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $categoryId 分类ID
 */
function admin_delete_imaging_exam_category(PDO $pdo, ?int $categoryId): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_categories'); exit; }
    if ($categoryId === null || $categoryId <= 0) {
        $_SESSION['error_message'] = "无效的检查分类ID。";
    } else {
        if (deleteImagingExamCategory($pdo, $categoryId)) {
            $_SESSION['success_message'] = "检查分类 ID " . htmlspecialchars($categoryId) . " 已成功删除。";
        } else {
            $_SESSION['error_message'] = "删除检查分类 ID " . htmlspecialchars($categoryId) . " 失败。";
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_categories');
    exit;
}


// --- 检查项目 (Imaging Exam Items) ---

/**
 * 显示检查项目列表。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_imaging_exam_items_list(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "检查项目管理";
    $imaging_exam_items = getAllImagingExamItems($pdo);
    require_once __DIR__ . '/../views/admin/imaging_exam_items_list_view.php';
}

/**
 * 显示添加检查项目的表单。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_add_imaging_exam_item_form(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "添加新检查项目";
    $categories = getAllImagingExamCategories($pdo, true);
    require_once __DIR__ . '/../views/admin/imaging_exam_item_form_view.php';
}

/**
 * 处理创建检查项目的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_create_imaging_exam_item(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_items'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $current_user_id = get_current_user_id();
        $itemData = [
            'name' => trim($_POST['name'] ?? ''),
            'category_id' => !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null,
            'description' => trim($_POST['description'] ?? ''),
            'price' => isset($_POST['price']) && is_numeric($_POST['price']) ? (float)$_POST['price'] : 0.00,
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'created_by_user_id' => $current_user_id,
        ];
        $_SESSION['form_input_data'] = $_POST;

        if (empty($itemData['name'])) { 
            $_SESSION['error_message'] = "项目名称不能为空。";
        } elseif ($itemData['created_by_user_id'] === null) { 
             $_SESSION['error_message'] = "无法确定项目创建者，请重新登录后尝试。";
        } else {
            $itemId = createImagingExamItem($pdo, $itemData);
            if ($itemId) {
                $_SESSION['success_message'] = "检查项目 '" . htmlspecialchars($itemData['name']) . "' 创建成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_items');
                exit;
            } else {
                $_SESSION['error_message'] = "创建检查项目失败。可能是名称已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_imaging_exam_item');
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_items');
    exit;
}

/**
 * 显示编辑检查项目的表单。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $itemId 项目ID
 */
function admin_edit_imaging_exam_item_form(PDO $pdo, ?int $itemId): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    if ($itemId === null || $itemId <= 0) { $_SESSION['error_message'] = "无效的检查项目ID。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_items'); exit; }
    $item = getImagingExamItemById($pdo, $itemId);
    if (!$item) { $_SESSION['error_message'] = "未找到ID为 " . htmlspecialchars($itemId) . " 的检查项目。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_items'); exit; }
    $page_title = "编辑检查项目: " . htmlspecialchars($item['name']);
    $categories = getAllImagingExamCategories($pdo, true);
    require_once __DIR__ . '/../views/admin/imaging_exam_item_form_view.php';
}

/**
 * 处理更新检查项目的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_update_imaging_exam_item(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_items'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['id'])) {
        $itemId = (int)$_GET['id'];
        $itemData = [
            'name' => trim($_POST['name'] ?? ''),
            'category_id' => !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null,
            'description' => trim($_POST['description'] ?? ''),
            'price' => isset($_POST['price']) && is_numeric($_POST['price']) ? (float)$_POST['price'] : null,
            'is_active' => isset($_POST['is_active_submitted']) ? (isset($_POST['is_active']) ? 1 : 0) : null,
        ];
        if ($itemData['is_active'] === null) unset($itemData['is_active']);
        if ($itemData['price'] === null) unset($itemData['price']);
        $_SESSION['form_input_data'] = $_POST;

        if (empty($itemData['name'])) {
            $_SESSION['error_message'] = "项目名称不能为空。";
        } else {
            if (updateImagingExamItem($pdo, $itemId, $itemData)) {
                $_SESSION['success_message'] = "检查项目更新成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_items');
                exit;
            } else {
                $_SESSION['error_message'] = "更新检查项目失败。可能是名称已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_imaging_exam_item&id=' . $itemId);
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_items');
    exit;
}

/**
 * 处理删除检查项目的请求。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $itemId 项目ID
 */
function admin_delete_imaging_exam_item(PDO $pdo, ?int $itemId): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_items'); exit; }
    if ($itemId === null || $itemId <= 0) {
        $_SESSION['error_message'] = "无效的检查项目ID。";
    } else {
        if (deleteImagingExamItem($pdo, $itemId)) {
            $_SESSION['success_message'] = "检查项目 ID " . htmlspecialchars($itemId) . " 已成功删除。";
        } else {
            $_SESSION['error_message'] = "删除检查项目 ID " . htmlspecialchars($itemId) . " 失败 (可能已被医嘱引用)。";
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_imaging_exam_items');
    exit;
}

?>
