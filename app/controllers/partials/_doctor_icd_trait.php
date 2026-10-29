<?php
// 文件路径: app/controllers/partials/_doctor_icd_trait.php
// 描述: 医生工作站：ICD-10 检索接口（自 DoctorController.php 拆分，方法接口保持不变）。

trait DoctorIcd_trait
{
    /**
     * 根据关键词搜索ICD-10编码并返回JSON结果。
     */
    public function search_icd_codes_action(): void {
        // 权限检查
        $doctor_id = get_current_user_id();
        if (!$doctor_id || !in_array(get_current_user_role(), ['doctor', 'admin'])) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(403);
            echo json_encode(['error' => '权限不足']);
            exit;
        }

        // 获取独立的ICD数据库连接
        $icd_pdo = get_icd_db_connection();
        if (!$icd_pdo) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(500);
            echo json_encode(['error' => 'ICD数据库服务暂时不可用']);
            exit;
        }

        $searchTerm = $_GET['term'] ?? '';
    
        if (mb_strlen($searchTerm, 'UTF-8') < 1) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([]);
            exit;
        }

        $results = [];
        try {
            // [修改] SQL查询使用新的字段名
            $sql = "SELECT `diagnosis_code`, `diagnosis_name` FROM `icd10` 
                    WHERE `diagnosis_code` LIKE :term OR `diagnosis_name` LIKE :term OR `search_tags` LIKE :term
                    ORDER BY 
                        CASE 
                            WHEN `diagnosis_code` = :exact_term THEN 1
                            WHEN `diagnosis_name` LIKE :prefix_term THEN 2
                            WHEN `diagnosis_code` LIKE :prefix_term THEN 3
                            ELSE 4
                        END,
                        LENGTH(diagnosis_name),
                        `diagnosis_name`
                    LIMIT 20";
                
            $stmt = $icd_pdo->prepare($sql);
        
            $likeTerm = '%' . $searchTerm . '%';
            $prefixTerm = $searchTerm . '%';
        
            $stmt->bindValue(':term', $likeTerm);
            $stmt->bindValue(':exact_term', $searchTerm);
            $stmt->bindValue(':prefix_term', $prefixTerm);
        
            $stmt->execute();
        
            // [修改] PDO::FETCH_ASSOC 将自动使用新的字段名作为key
            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log("ICD Code Search Error: " . $e->getMessage());
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(500);
            echo json_encode(['error' => '数据库查询失败']);
            exit;
        }

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($results);
        exit;
    }

}
