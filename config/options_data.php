<?php
// 文件路径: config/options_data.php
// 描述: 存储应用程序中常用的选项列表。

// 确保角色常量已定义 (通常在 config/app.php)
// 如果尚未定义，可以在这里临时定义或确保 app.php 先被加载
if (!defined('ROLE_DOCTOR')) define('ROLE_DOCTOR', 'doctor');
if (!defined('ROLE_NURSE')) define('ROLE_NURSE', 'nurse');
if (!defined('ROLE_LAB_TECHNICIAN')) define('ROLE_LAB_TECHNICIAN', 'lab_technician');
if (!defined('ROLE_RADIOLOGY_TECHNICIAN')) define('ROLE_RADIOLOGY_TECHNICIAN', 'radiology_technician');
if (!defined('ROLE_PHARMACIST')) define('ROLE_PHARMACIST', 'pharmacist');
// 其他角色常量如 ROLE_ADMIN, ROLE_RECEPTIONIST 也应已定义

return [
    'ethnicities' => [
        '汉族', '蒙古族', '回族', '藏族', '维吾尔族', '苗族', '彝族', '壮族', '布依族', 
        '朝鲜族', '满族', '侗族', '瑶族', '白族', '土家族', '哈尼族', '哈萨克族', '傣族', 
        '黎族', '傈僳族', '佤族', '畲族', '高山族', '拉祜族', '水族', '东乡族', '纳西族', 
        '景颇族', '柯尔克孜族', '土族', '达斡尔族', '仫佬族', '羌族', '布朗族', '撒拉族', 
        '毛南族', '仡佬族', '锡伯族', '阿昌族', '普米族', '塔吉克族', '怒族', '乌孜别克族', 
        '俄罗斯族', '鄂温克族', '德昂族', '保安族', '裕固族', '京族', '塔塔尔族', '独龙族', 
        '鄂伦春族', '赫哲族', '门巴族', '珞巴族', '基诺族', '其他', '外国血统中国籍人士'
    ],

    'occupations' => [
        '国家公务员', '专业技术人员', '职员', '企业管理人员', '工人', '农民', 
        '学生', '现役军人', '自由职业者', '个体经营者', '无业人员', '退（离）休人员', '其他'
    ],
    
    'marital_statuses' => [
        'single' => '未婚', 
        'married' => '已婚', 
        'divorced' => '离异', 
        'widowed' => '丧偶', 
        'unknown' => '未知'
    ],

    'genders' => [
        'male' => '男', 
        'female' => '女', 
        'other' => '其他'
    ],

    'fee_categories' => [
        '自费', '居民医保', '职工医保', '其他'
    ],

    // 按角色类别细分的职称列表
    'titles_doctor' => [
        '主任医师', '副主任医师', '主治医师', '住院医师', '助理医师', '实习医师'
    ],
    'titles_nurse' => [
        '主任护师', '副主任护师', '主管护师', '护师', '护士', '助理护士'
    ],
    'titles_technician' => [ // 检验、影像等技师通用
        '主任技师', '副主任技师', '主管技师', '技师', '技士'
    ],
    'titles_pharmacist' => [
        '主任药师', '副主任药师', '主管药师', '药师', '药士'
    ],
    'titles_other' => [ // 其他通用或行政职称，如果需要
        '科员', '办事员', '研究员', '助理研究员', '实习研究员', '其他职称'
    ],

    // 定义哪些角色需要必填职称
    // 使用之前在 config/app.php 中定义的角色常量
    'roles_requiring_title' => [
        ROLE_DOCTOR, 
        ROLE_NURSE,
        ROLE_LAB_TECHNICIAN,
        ROLE_RADIOLOGY_TECHNICIAN,
        ROLE_PHARMACIST
    ],
    // 辅助映射，将角色映射到其对应的职称列表键名
    'role_to_titles_key_map' => [
        ROLE_DOCTOR => 'titles_doctor',
        ROLE_NURSE => 'titles_nurse',
        ROLE_LAB_TECHNICIAN => 'titles_technician',
        ROLE_RADIOLOGY_TECHNICIAN => 'titles_technician', // 影像技师也使用通用技师职称
        ROLE_PHARMACIST => 'titles_pharmacist',
        // 其他角色可以映射到 titles_other 或不映射（表示不需要职称）
    ]
];
