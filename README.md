# Clinic_System — 简易门诊一体化系统

> **当前版本：v1.1.0** ｜ 本项目仅供内部测试使用，不对外公开部署、不提供任何形式的对外服务。

### 本网站使用 [Google Gemini 2.5](https://gemini.google.com/) 生成并优化
### 更新日志：[CHANGELOG](./docs/CHANGELOG.md)
### 开发与协作规范：[AGENTS.md](./AGENTS.md)

---

## 1. 项目简介

本系统面向小型门诊 / 社区医院的日常业务，覆盖 **挂号收费、医生诊疗、护士执行、检验、影像、药房** 等全部角色的工作流，实现数据互通；管理员负责系统基础配置与用户管理。

- 纯 PHP 8 项目：**无框架、无 Composer、无外部依赖**
- 数据库支持 **SQLite（默认）与 MySQL**，切换 `config/database.php` 中的 `DB_DRIVER` 即可
- 前端为原生 JavaScript + CSS（无构建工具），支持明亮 / 夜间 / 自动主题
- 首次访问自动执行数据库迁移并进入「首次管理员设置」向导

## 2. 角色与功能

| 角色 | 工作站 | 主要功能 |
| --- | --- | --- |
| 管理员 admin | 管理后台 | 仪表盘、医院信息与 LOGO、时区、科室、用户、检验 / 检查 / 处置项目、药品与分类、管理员密码 |
| 挂号收费员 receptionist | 挂号收费工作站 | 患者建档（身份证自动识别年龄性别）、挂号、缴费、退费、挂号管理、挂号凭条重打 |
| 医生 doctor | 医生工作站 | 选择工作科室、患者列表、门急诊病历、开检验 / 检查 / 处方 / 处置、转科、病历与处方打印 |
| 护士 nurse | 护士工作站 | 患者查询、生命体征录入、处置项目执行 |
| 检验技师 lab_technician | 检验工作站 | 检验申请单处理、检验结果录入 |
| 影像技师 radiology_technician | 影像工作站 | 检查申请单处理、检查报告录入 |
| 药剂师 pharmacist | 药房工作站 | 处方审核与发药 |

### 核心业务流程

```
挂号（患者建档 / 门诊号生成） → 缴费 → 医生接诊（病历 / 医嘱） → 检验 / 检查 / 处置 / 处方
                                                                    ↓
                                      退费（恢复药品库存） ← 缴费 ← 发药 / 执行
```

### 特色功能

- **患者 8 位 ID 编码**：区分有 / 无身份证患者，含年度流水与校验位，详见 [docs/PATIENT_ID.md](./docs/PATIENT_ID.md)
- **门诊号**：`YYMMDD + 4 位当日流水`，科室就诊序号独立生成，转科后以首次挂号科室为准
- **ICD-10 诊断检索**：`config/icd10.db`（默认精简版），可选 `icd10_simple.db` / `icd10_full.db`
- **统一打印模块**：挂号凭条、病历、处方三类模板，按角色限定打印权限（见 `public/print_handler.php`）
- **申请单号 / 处方号**：检验、检查、处置、处方统一编号且不受删除、退费影响
- **药品库存联动**：开方扣减、删除或退费待缴费处方时恢复，成对处理防止库存漂移
- **全局通知**：Toast 消息 + 卡片式全局通知，登录、挂号、收费等关键动作均有反馈
- **全局 CSRF 防护**：所有状态变更请求（POST）强制校验会话令牌

## 3. 技术栈

- **后端**：PHP 8（无框架、无 Composer、全量 PDO prepared statement）
- **数据库**：SQLite（`data/clinic.sqlite`，默认）/ MySQL，迁移文件位于 `app/database/migrations/`，首次访问自动执行
- **前端**：原生 JavaScript + CSS（无构建工具），主题切换基于 CSS 变量
- **本地测试**：FrankenPHP 单二进制（见第 5 节）
- **生产部署**：Nginx + PHP-FPM（见第 5.2 节示例）

## 4. 目录结构

```
Clinic_System/
├── public/                     # Web 根目录（生产环境将网站根指向此目录）
│   ├── index.php               # 统一入口：页面路由 + 动作分发 + 页面资源登记
│   ├── login.php               # 登录页
│   ├── logout.php              # 退出登录
│   ├── setup_admin.php         # 首次管理员设置向导
│   ├── update_theme.php        # 主题偏好更新接口（AJAX）
│   ├── print_handler.php       # 统一打印入口（挂号凭条 / 病历 / 处方）
│   ├── assets/                 # CSS / JS（含公共 format_utils.js / csrf.js） / 第三方库（chart.js）
│   └── storage/uploads/        # 运行时上传（医院 LOGO 等，不入库）
├── app/
│   ├── core/                   # router.php（页面路由）、action_handler.php（动作分发）
│   ├── controllers/            # 控制器（按角色拆分；挂号收费与医生工作站为「类 + Traits」，partials/ 下放 Traits）
│   ├── database/               # migration_runner.php + migrations/（迁移文件）
│   ├── helpers/                # 认证 / CSRF / 权限 / 数据库 / 时间 / 状态 / 校验 / 消息等辅助函数
│   ├── models/                 # 数据模型（Appointment 为加载器，子模块在 Appointment/；分类字典走 DictionaryCategoryRepository）
│   └── views/                  # 视图：layouts / admin / doctor / receptionist / ... / print_templates
├── config/
│   ├── app.php                 # 全局配置（应用名、角色定义、APP_BASE_URL 推导）
│   ├── database.php            # 数据库配置（驱动切换 / 连接参数 / ICD-10 库路径）
│   ├── options_data.php        # 统一选项字典（民族 / 职业 / 职称 / 婚姻等）
│   └── icd10*.db               # ICD-10 诊断库（默认 / 精简 / 完整）
├── data/                       # SQLite 数据库目录（运行时生成，不入库）
├── docs/                       # CHANGELOG.md / PATIENT_ID.md
└── tools/                      # 本地测试环境（start.sh / lint / 日志，运行时文件不入库）
```

## 5. 快速开始

### 5.1 本地测试环境（FrankenPHP）

本地开发 / 测试推荐使用 [FrankenPHP](https://frankenphp.dev/) 单二进制（无需安装 Nginx / PHP-FPM）：

```bash
# 启动本地测试服务器（默认 http://localhost:8001）
bash tools/start.sh
```

- 运行时定位：PATH 中的 `frankenphp` 或 `~/.local/bin/frankenphp`（PHP 8.5，含 pdo_sqlite / pdo_mysql / mbstring / gd 等扩展）
- 首次访问会自动跳转「首次管理员设置」页，按提示设置管理员密码、医院名称与系统时区
- 端口可通过环境变量覆盖：`PORT=9000 bash tools/start.sh`
- 语法检查：`~/.local/bin/frankenphp php-cli tools/lint/php-lint.php`
- 服务器健康检查（挂了自动重启）：`~/.local/bin/frankenphp php-cli tools/lint/php-server-check.php`
- 重置测试数据：停止服务后删除 `data/clinic.sqlite`，下次访问重新进入首次安装流程

冒烟测试参考（curl，含 CSRF 令牌获取）：

```bash
FP="$HOME/.local/bin/frankenphp"
CK=/tmp/clinic_ck.txt
# 从页面 meta 中提取当前会话的 CSRF 令牌
get_token() { grep -oE 'name="csrf-token" content="[a-f0-9]+"' | grep -oE '[a-f0-9]{64}'; }

# 1. 首次安装（先访问页面拿令牌，再提交）
TOKEN=$(curl -s -c $CK http://127.0.0.1:8001/setup_admin.php | get_token)
curl -s -o /dev/null -w "%{http_code}\n" -b $CK -c $CK -X POST \
  -d "new_password=admin123&confirm_password=admin123&hospital_name=中心医院&timezone=Asia/Shanghai&csrf_token=$TOKEN" \
  http://127.0.0.1:8001/setup_admin.php
# 2. 登录（保存 Cookie）
TOKEN=$(curl -s -b $CK -c $CK http://127.0.0.1:8001/login.php | get_token)
curl -s -o /dev/null -w "%{http_code}\n" -b $CK -c $CK -X POST \
  -d "username=admin&password=admin123&csrf_token=$TOKEN" http://127.0.0.1:8001/login.php
# 3. 访问管理员仪表盘验证
curl -s -b $CK "http://127.0.0.1:8001/index.php?page=admin_dashboard" | head -30
```

> 提示：手工 curl 测试动作接口（`*_action`）时，请附带令牌（表单字段 `csrf_token` 或请求头 `X-CSRF-Token`），否则将被拒绝：
> `curl -b $CK -X POST -H "X-CSRF-Token: $TOKEN" "http://127.0.0.1:8001/index.php?page=xxx_action"`

### 5.2 生产部署（Nginx + PHP-FPM）

将 Web 服务器根目录指向 `public/`，PHP-FPM 处理 `.php` 请求：

```nginx
server {
    listen 80;
    server_name your_clinic_domain.com;      # 替换为您的域名或 IP
    root /path/to/clinic_system/public;      # 指向 public 目录
    index index.php index.html;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass 127.0.0.1:9000;         # 根据 PHP-FPM 配置调整
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_index index.php;
    }

    # 禁止访问 .ht 文件
    location ~ /\.ht {
        deny all;
    }

    error_log /var/log/nginx/clinic_error.log;
    access_log /var/log/nginx/clinic_access.log;
}
```

- 确保 Nginx 用户有权限读取项目文件，PHP-FPM 配置正确
- `data/`、`tools/` 不应暴露到公网可访问路径
- 如部署在子目录，`config/app.php` 中的 `APP_BASE_URL` 会按请求自动推导；反向代理等特殊场景可硬编码覆盖

## 5.3 配置体系（独立配置库 config.db）

底层运行配置与源代码分离：`config/database.php` 是**固化的默认值文件**，实际运行配置统一存放在
本机独立的 SQLite 配置库 **`data/config.db`**（与主数据库类型无关，删除它仅恢复默认配置、不影响业务数据）：

| 配置项 | 说明 | 默认值来源 |
| --- | --- | --- |
| `db_driver` | 主数据库驱动（`sqlite` / `mysql`） | `config/database.php` |
| `db_mysql_host/port/dbname/user/password/charset` | MySQL 连接凭据 | 同上 |
| `app_key` | 应用密钥（对接外部系统凭据加密等，64 位十六进制） | `init` 时自动生成 |

```bash
# 初始化/补全配置库（含生成 app_key；首次使用 MySQL 前建议先执行）
~/.local/bin/frankenphp php-cli tools/config_cli.php init
# 列出配置（敏感项打码）
~/.local/bin/frankenphp php-cli tools/config_cli.php list
# 切换主数据库为 MySQL 并设置凭据
~/.local/bin/frankenphp php-cli tools/config_cli.php set db_driver mysql
~/.local/bin/frankenphp php-cli tools/config_cli.php set db_mysql_host 127.0.0.1
~/.local/bin/frankenphp php-cli tools/config_cli.php set db_mysql_user root
~/.local/bin/frankenphp php-cli tools/config_cli.php set db_mysql_password 'your-password'
```

- 读取优先级：`config.db` 中的键 > `database.php` 默认值；配置库损坏时自动备份为 `config.db.corrupt.<时间戳>` 并降级为默认配置
- `data/config.db` 已被 `.gitignore` 忽略，**禁止提交**（含凭据与密钥）

## 6. 数据库

### 6.1 双驱动与迁移

- 默认 SQLite（`data/clinic.sqlite`）；MySQL 通过 `config/database.php` 中 `DB_DRIVER = 'mysql'` 切换并配置连接参数
- 迁移文件位于 `app/database/migrations/`，以 `NNN_描述.php` 命名，由 `app/database/migration_runner.php` 在首次访问时按序自动执行，已执行记录存于 `migrations` 表
- **迁移代码单一书写**：只需以 SQLite 方言书写一份，执行时由 `app/database/sql_dialect.php` 自动翻译为 MySQL
  （主键自增/类型/NULLABLE/时间列/唯一键键长/默认值/存储引擎；SQLite 触发器自动转换为 ON UPDATE 列属性）
- 新增表结构变更请**新增迁移文件**，不要修改已执行的历史迁移

### 6.2 数据表一览（23 张业务表）

| 分类 | 表 |
| --- | --- |
| 系统 | `settings`（系统设置）、`users`（用户）、`departments`（科室）、`doctor_departments`（医生多科室） |
| 患者 | `patients`、`patient_id_sequences`（8 位 ID 年度流水） |
| 就诊 | `appointments`（挂号 / 就诊记录）、`daily_sequences`（门诊号与科室序号）、`medical_records`（门急诊病历）、`vital_signs`（生命体征） |
| 项目字典 | `lab_test_categories` / `lab_test_items`（检验）、`imaging_exam_categories` / `imaging_exam_items`（检查）、`drug_categories` / `drugs`（药品）、`disposal_items`（处置） |
| 申请单 | `ordered_lab_tests`、`ordered_imaging_exams`、`ordered_disposal_items`、`prescriptions` / `prescription_details`（处方与明细） |
| 其他 | `notifications`（通知）、`migrations`（迁移记录） |

### 6.3 时间约定

- 统一使用站点时区（`settings.timezone`，默认 `Asia/Shanghai`）
- SQLite 下 `CURRENT_TIMESTAMP` 存储为 **UTC**，展示给用户前由 `app/helpers/datetime_helper.php` 转换为站点时区
- MySQL 连接后会话时区固定为 UTC（`SET time_zone = '+00:00'`），与应用层约定保持一致

## 7. 核心模块设计（按角色）

### 7.1 管理员（Admin）

- **首次安装**：检查 `settings.initial_setup_complete`，为 0 时强制跳转设置页；管理员用户名固定（`settings.admin_username`，默认 `admin`），设置密码后写入 `settings.admin_password_hash` 与 `users` 表
- **医院信息**：LOGO 上传（JPG / PNG / GIF / SVG，含 MIME 校验与 SVG 清洗）、医院名称、第二名称、版权文案、系统时区
- **科室管理**：增删改查，区分门诊 / 急诊类型，设置挂号费
- **用户管理**：增删改查、角色、职称、所属科室（医生支持多科室）、激活状态；超级管理员核心属性受保护（用户名不可改、不可停用、不可删除）
- **项目与药品**：检验 / 检查 / 处置项目与分类、药品与分类、价格与库存管理
- **管理员密码**：验证原密码后同时更新 `settings` 与 `users` 两处哈希（事务保证一致）

### 7.2 挂号收费处（Receptionist）

- **患者建档与查询**：支持身份证号查询回填（自动计算年龄 / 性别 / 出生日期）；老患者自动带出既往资料
- **挂号**：选择科室 → 自动生成门诊号（`YYMMDD + 4 位流水`）；同一患者对同一科室重复挂号有防重校验
- **收费**：待缴费项目（挂号费、检验、检查、处置、处方）支持单独或合并收费，缴费后进入后续流程
- **退费**：支持按患者 ID / 门诊号 / 身份证号查询历史费用；退费恢复药品库存；已退费项目单独标记
- **挂号管理**：查询当日 / 指定日期挂号记录，取消挂号、补打挂号凭条

### 7.3 医生工作站（Doctor）

- **工作科室**：登录后选择工作科室（支持多科室医生切换），患者列表按科室 + 状态筛选
- **病历**：主诉、现病史、既往史、体格检查、初步诊断（ICD-10 检索 + 文本）、嘱托、医生签名；草稿 / 定稿状态，诊毕后只读
- **医嘱**：开检验 / 检查 / 处方 / 处置，可删除未缴费项目；处方自动扣减药品库存，库存不足拦截
- **转科**：将患者转入其他科室并生成新科室就诊序号
- **打印**：病历、处方打印（统一打印模块）

### 7.4 护士站（Nurse）

- 患者查询（姓名 / 身份证 / 门诊号）、生命体征录入、处置项目执行（记录执行人与时间）

### 7.5 检验科 / 影像科（Lab / Radiology Technician）

- 申请单列表（按状态筛选）、结果 / 报告录入（支持修改已完成的报告）、完成后反馈至医生工作站

### 7.6 药房（Pharmacist）

- 待发药处方列表、核对发药；需护士执行的处方流转至护士站

## 8. 打印模块

所有打印统一走 `public/print_handler.php`，使用 `assets/css/print.css` 样式，浏览器直接打印：

| 类型 | 参数 | 权限 |
| --- | --- | --- |
| 挂号凭条 | `?type=registration_receipt&id=<预约ID>` | 挂号收费员 |
| 门急诊病历 | `?type=medical_record&id=<预约ID>` | 医生 |
| 处方单 | `?type=prescription&id=<处方ID>` | 医生 |

模板位于 `app/views/print_templates/`，包含医院名称、第二名称、患者信息（出生日期 / 身份证 / 婚姻状况）等；身份证未提供时显示「未提供」。

## 9. UI / UX 约定

- **主题**：明亮 / 夜间 / 自动（跟随系统），偏好存 `users.theme_preference`（管理员存会话）；`theme_init.js` 在 CSS 加载前应用主题防止闪烁
- **布局**：侧边栏 + 顶部导航 + 内容区 + 页脚，收费页面底栏固定显示合计与操作按钮
- **反馈**：统一 Toast 通知（`assets/js/toast.js`）与卡片式全局消息；关键操作有确认对话框
- **响应式**：适配桌面与移动端宽度，针对 Safari 浏览器有专门样式处理
- **状态文案**：统一维护于 `app/helpers/status_helper.php` 与 `config/options_data.php`，前后端共用

## 10. 安全机制

- 密码使用 `password_hash()` 哈希存储；登录会话使用 `session_regenerate_id()` 防固定攻击
- 全部 SQL 使用 PDO prepared statement；`PDO::ATTR_EMULATE_PREPARES = false`
- **全局 CSRF 防护**：`app/helpers/csrf_helper.php` 生成 / 校验会话令牌；`assets/js/csrf.js` 自动为全部 POST 表单与 AJAX 请求附加令牌；所有动作请求必须为 POST 且令牌有效（登录、首次安装、主题接口同步启用）
- 上传安全：LOGO 上传校验真实 MIME 类型（finfo），SVG 拒绝脚本 / 事件属性等可执行内容
- 权限：路由与动作双层角色校验；打印按类型限定角色；超级管理员核心属性服务端强制保护
- 输出转义：视图输出统一 `htmlspecialchars`，消息经 JSON 编码注入脚本

## 11. 为未来住院系统预留的 API 接口

为了后期与住院系统联通，可以预留以下方面的 API 接口：

- **患者信息同步**
  - `GET /api/external/patients/{id_card_number}`：根据身份证号查询患者基本信息
  - `GET /api/external/patients/by-outpatient-id/{outpatient_id}`：根据门诊号查询患者当次就诊信息
- **门诊记录查询**
  - `GET /api/external/medical-records?patient_id={patient_id}&date_range={start_date_to_end_date}`：查询指定患者在日期范围内的门诊病历摘要
- **检查/检验结果共享**
  - `GET /api/external/lab-results?patient_id={patient_id}&appointment_id={appointment_id}`：获取指定门诊就诊的检验结果
  - `GET /api/external/imaging-reports?patient_id={patient_id}&appointment_id={appointment_id}`：获取指定门诊就诊的影像报告
- **医嘱/处方信息**
  - `GET /api/external/prescriptions?patient_id={patient_id}&appointment_id={appointment_id}`：获取指定门诊就诊的处方信息
- **认证与授权**：需设计安全的 API 认证机制（如 OAuth 2.0 或 API Keys）保护接口

接口数据格式遵循标准化 JSON，并提供清晰文档。

## 12. 架构与质量基线（2026-10 重构后）

- **控制器**：`ReceptionController` 与 `DoctorController` 采用「类 + Traits」结构（`app/controllers/partials/_*_trait.php`），
  路由与动作分发按类方法调用；其余控制器保持过程式全局函数风格
- **模型**：`Appointment.php` 为加载器，职责拆分为 `app/models/Appointment/` 下 6 个子模块（Numbering / Registration / Billing / OrderedLabTest / OrderedImagingExam / OrderedDisposal）；
  检验/检查/药品分类表统一沉淀为 `DictionaryCategoryRepository`
- **安全基线**：全局 CSRF（动作请求强制 POST + 令牌）、前端 `escHtml()` 转义约定、上传 MIME/SVG 清洗、
  医生动作与打印的对象级授权（`permission_helper.php`）、退费/收费幂等（条件更新 + rowCount 判定）、药品库存原子扣减
- **时间基线**：UTC 存储 + 站点时区展示；按本地日期筛选时间戳列统一走 `get_utc_range_for_local_date()`
- **测试基线**：`bash tools/lint/smoke.sh`（可重复冒烟：安装/登录/CSRF/CRUD/挂号收费/打印权限/医生工作台）、
  `tools/lint/php-lint.php`、`tools/lint/js-lint.sh`

## 13. 开发与协作

- 开发流程、提交规范、测试环境详见 [AGENTS.md](./AGENTS.md)
- 版本变更记录见 [docs/CHANGELOG.md](./docs/CHANGELOG.md)
- 患者 ID 编码方案见 [docs/PATIENT_ID.md](./docs/PATIENT_ID.md)

> 本项目仅供内部测试使用；系统已完成挂号、收费、诊疗、检验、检查、药房、护士等全部核心模块，后续方向为持续优化与住院系统对接。
