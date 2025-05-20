<?php
// 文件路径: app/controllers/DepartmentController.php
// 描述: 科室模块的控制器 (版本2 - 移除重复声明的 doctor_dashboard_or_select_department 函数)

// 引入科室模型
require_once __DIR__ . '/../models/Department.php';
// 确保 auth_helper.php 在需要的地方引入，例如 index.php 或调用控制器函数的地方
// require_once __DIR__ . '/../helpers/auth_helper.php'; 

/**
 * 显示科室列表页面。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_departments_list(PDO $pdo): void {
    // 权限检查：确保只有管理员可以访问
    if (!is_admin()) { // is_admin() 应该在 auth_helper.php 中定义
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }
    $page_title = "科室管理";
    $departments = getAllDepartments($pdo); // 获取所有科室
    require_once __DIR__ . '/../views/admin/departments_list_view.php';
}

/**
 * 显示添加新科室的表单页面。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_add_department_form(PDO $pdo): void {
    if (!is_admin()) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }
    $page_title = "添加新科室";
    require_once __DIR__ . '/../views/admin/department_form_view.php';
}

/**
 * 处理添加新科室的表单提交。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_create_department(PDO $pdo): void {
    if (!is_admin()) {
        $_SESSION['error_message'] = "您没有权限执行此操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $departmentData = [
            'name' => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        $_SESSION['form_input_data'] = $_POST;

        if (empty($departmentData['name'])) {
            $_SESSION['error_message'] = "科室名称不能为空。";
        } else {
            $departmentId = createDepartment($pdo, $departmentData);
            if ($departmentId) {
                $_SESSION['success_message'] = "科室 '" . htmlspecialchars($departmentData['name']) . "' 创建成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
                exit;
            } else {
                $_SESSION['error_message'] = "创建科室失败。可能是科室名称已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_department');
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
    exit;
}

/**
 * 显示编辑科室的表单页面。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int|null $departmentId 要编辑的科室ID。
 */
function admin_edit_department_form(PDO $pdo, ?int $departmentId): void {
    if (!is_admin()) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }
    if ($departmentId === null || $departmentId <= 0) {
        $_SESSION['error_message'] = "无效的科室ID。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
        exit;
    }

    $department = getDepartmentById($pdo, $departmentId);

    if (!$department) {
        $_SESSION['error_message'] = "未找到ID为 " . htmlspecialchars($departmentId) . " 的科室。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
        exit;
    }

    $page_title = "编辑科室: " . htmlspecialchars($department['name']);
    require_once __DIR__ . '/../views/admin/department_form_view.php';
}

/**
 * 处理更新科室信息的表单提交。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_update_department(PDO $pdo): void {
    if (!is_admin()) {
        $_SESSION['error_message'] = "您没有权限执行此操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['id'])) {
        $departmentId = (int)$_GET['id'];

        $departmentData = [
            'name' => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'is_active' => isset($_POST['is_active_submitted']) ? (isset($_POST['is_active']) ? 1 : 0) : null, 
        ];
        if ($departmentData['is_active'] === null) unset($departmentData['is_active']);
        $_SESSION['form_input_data'] = $_POST;

        if (empty($departmentData['name'])) {
            $_SESSION['error_message'] = "科室名称不能为空。";
        } else {
            if (updateDepartment($pdo, $departmentId, $departmentData)) {
                $_SESSION['success_message'] = "科室信息更新成功！";
                unset($_SESSION['form_input_data']);
            } else {
                $_SESSION['error_message'] = "更新科室信息失败。可能是科室名称已存在或数据库错误。";
            }
        }
        // 无论成功失败，都重定向回编辑页面或列表页面
        $redirect_page = isset($_SESSION['error_message']) ? 'admin_edit_department&id=' . $departmentId : 'admin_departments';
        header('Location: ' . APP_BASE_URL . 'index.php?page=' . $redirect_page);
        exit;
    } else {
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
        exit;
    }
}

/**
 * 处理删除科室的请求。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int|null $departmentId 要删除的科室ID。
 */
function admin_delete_department(PDO $pdo, ?int $departmentId): void {
    if (!is_admin()) {
        $_SESSION['error_message'] = "您没有权限执行此操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
        exit;
    }
    if ($departmentId === null || $departmentId <= 0) {
        $_SESSION['error_message'] = "无效的科室ID，无法删除。";
    } else {
        if (deleteDepartment($pdo, $departmentId)) {
            $_SESSION['success_message'] = "科室 ID " . htmlspecialchars($departmentId) . " 已成功删除。相关用户的科室已设为NULL。";
        } else {
            $_SESSION['error_message'] = "删除科室 ID " . htmlspecialchars($departmentId) . " 失败。请检查该科室是否仍被其他关键数据引用或无用户关联。";
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
    exit;
}

// 移除了错误的 doctor_dashboard_or_select_department 函数声明

?>
