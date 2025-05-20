<?php
// 文件路径: app/controllers/DepartmentController.php
// 描述: 科室模块的控制器

// 引入科室模型
require_once __DIR__ . '/../models/Department.php';

/**
 * 显示科室列表页面。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_departments_list(PDO $pdo): void {
    $page_title = "科室管理";
    $departments = getAllDepartments($pdo); // 获取所有科室
    // 此处 $departments 将在视图文件中可用
    require_once __DIR__ . '/../views/admin/departments_list_view.php';
}

/**
 * 显示添加新科室的表单页面。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_add_department_form(PDO $pdo): void {
    $page_title = "添加新科室";
    // $department (空) 将被 department_form_view.php 使用
    require_once __DIR__ . '/../views/admin/department_form_view.php';
}

/**
 * 处理添加新科室的表单提交。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_create_department(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $departmentData = [
            'name' => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];

        if (empty($departmentData['name'])) {
            $_SESSION['error_message'] = "科室名称不能为空。";
            // 保留用户输入以便回填表单 (如果表单支持)
            $_SESSION['form_data'] = $departmentData;
            header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_department');
            exit;
        }

        $departmentId = createDepartment($pdo, $departmentData);

        if ($departmentId) {
            $_SESSION['success_message'] = "科室 '" . htmlspecialchars($departmentData['name']) . "' 创建成功！";
        } else {
            $_SESSION['error_message'] = "创建科室失败。可能是科室名称已存在或数据库错误。";
            $_SESSION['form_data'] = $departmentData; // 保留输入以便用户修改
        }
        // 无论成功失败，都重定向，通过会话消息提示用户
        // 如果失败，重定向回添加页面；如果成功，重定向到列表页面
        $redirect_page = $departmentId ? 'admin_departments' : 'admin_add_department';
        header('Location: ' . APP_BASE_URL . 'index.php?page=' . $redirect_page);
        exit;
    } else {
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
        exit;
    }
}

/**
 * 显示编辑科室的表单页面。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int|null $departmentId 要编辑的科室ID。
 */
function admin_edit_department_form(PDO $pdo, ?int $departmentId): void {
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
    // $department 数据将传递给视图
    require_once __DIR__ . '/../views/admin/department_form_view.php';
}

/**
 * 处理更新科室信息的表单提交。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_update_department(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['id'])) {
        $departmentId = (int)$_GET['id'];

        $departmentData = [
            'name' => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'is_active' => isset($_POST['is_active_submitted']) ? (isset($_POST['is_active']) ? 1 : 0) : null, // 如果提交了is_active_submitted，则处理is_active
        ];
        
        // 如果 is_active 未通过 is_active_submitted 提交，则不更新它
        if ($departmentData['is_active'] === null) {
            unset($departmentData['is_active']);
        }


        if (empty($departmentData['name'])) {
            $_SESSION['error_message'] = "科室名称不能为空。";
            $_SESSION['form_data'] = $_POST; // 回填所有POST数据
            header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_department&id=' . $departmentId);
            exit;
        }

        if (updateDepartment($pdo, $departmentId, $departmentData)) {
            $_SESSION['success_message'] = "科室信息更新成功！";
        } else {
            $_SESSION['error_message'] = "更新科室信息失败。可能是科室名称已存在或数据库错误。";
            $_SESSION['form_data'] = $_POST;
        }
        
        // 无论成功失败，都重定向
        // 如果失败，重定向回编辑页面；如果成功，重定向到列表页面
        $redirect_page = $_SESSION['error_message'] ? 'admin_edit_department&id=' . $departmentId : 'admin_departments';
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
    if ($departmentId === null || $departmentId <= 0) {
        $_SESSION['error_message'] = "无效的科室ID，无法删除。";
    } else {
        if (deleteDepartment($pdo, $departmentId)) {
            $_SESSION['success_message'] = "科室 ID " . htmlspecialchars($departmentId) . " 已成功删除。相关用户的科室已设为NULL。";
        } else {
            $_SESSION['error_message'] = "删除科室 ID " . htmlspecialchars($departmentId) . " 失败。请检查该科室是否仍被其他关键数据引用。";
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
    exit;
}

?>
