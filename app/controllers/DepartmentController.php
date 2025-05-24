<?php
// 文件路径: app/controllers/DepartmentController.php
// 描述: 科室模块的控制器 (清理后，不包含管理员操作)

// 如果未来有非管理员的科室相关操作（例如，供其他角色查询科室列表的特定接口），
// 可以在此文件中添加。
// 目前，所有科室的增删改查管理功能均已移至 AdminController.php。

// require_once __DIR__ . '/../models/Department.php';
// require_once __DIR__ . '/../helpers/auth_helper.php';

// 示例：如果需要一个公共的获取科室列表的接口（通常模型函数会直接被其他控制器调用）
/*
function public_get_departments_list(PDO $pdo) {
    // 权限检查（例如，只允许登录用户访问）
    // if (!is_logged_in()) {
    //     header('HTTP/1.1 403 Forbidden');
    //     echo json_encode(['error' => 'Access denied']);
    //     exit;
    // }
    // $departments = getAllDepartments($pdo, true); // 获取所有激活的科室
    // header('Content-Type: application/json');
    // echo json_encode($departments);
    // exit;
}
*/

?>
