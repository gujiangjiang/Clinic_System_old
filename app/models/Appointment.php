<?php
// 文件路径: app/models/Appointment.php
// 描述: 挂号/就诊记录模型（加载器）—— 已按职责拆分为 app/models/Appointment/ 下的子模块，
//       对外暴露的全部全局函数接口保持不变（零调用方改动）：
//         - Numbering.php          门诊号与科室当日序号生成
//         - Registration.php       挂号写入、查询、状态流转与转科
//         - Billing.php            账单聚合、批量收费与退费
//         - OrderedLabTest.php     检验医嘱全生命周期
//         - OrderedImagingExam.php 检查医嘱全生命周期
//         - OrderedDisposal.php    处置医嘱全生命周期

require_once __DIR__ . '/Appointment/Numbering.php';
require_once __DIR__ . '/Appointment/Registration.php';
require_once __DIR__ . '/Appointment/Billing.php';
require_once __DIR__ . '/Appointment/OrderedLabTest.php';
require_once __DIR__ . '/Appointment/OrderedImagingExam.php';
require_once __DIR__ . '/Appointment/OrderedDisposal.php';
