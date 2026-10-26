# Clinic_System
# 简易门诊一体化系统

### 本网站使用 [Google Gemini 2.5](https://gemini.google.com/) 生成并优化
### 更新日志：[CHANGELOG](./docs/CHANGELOG.md)
### 开发与协作规范：[AGENTS.md](./AGENTS.md)

# **简易门诊一体化系统 \- 设计方案**

## **1\. 引言**

本文档旨在为“简易门诊一体化系统”提供一个全面的设计方案。该系统旨在满足挂号收费、护士、医生、放射科、检验科、药房等多个角色的日常工作需求，并实现数据互通。系统管理员拥有最高权限，负责系统的基础配置和用户管理。

## **2\. 技术栈**

* **后端**: PHP  
* **数据库**: SQLite (数据文件存放于项目根目录下的 data/ 目录)  
* **前端**: Vue.js (用于构建动态用户界面), JavaScript, CSS  
* **Web 服务器**: Nginx

## **3\. 系统架构**

系统将采用前后端分离或半分离的架构：

* **后端 (PHP)**: 提供 RESTful API 接口，处理业务逻辑和数据库交互。  
* **前端 (Vue.js)**: 负责用户界面的展示和交互，通过 API 与后端通信。  
* **public/index.php**: 作为所有请求的统一入口，由自定义路由逻辑分发请求到相应的控制器。

## **4\. 目录结构**

建议采用以下目录结构，以保持代码的清晰和可维护性：
```
/clinic\_system/  
├── public/                  \# Web 服务器根目录 (Nginx 指向此目录)  
│   ├── index.php            \# 应用程序主入口文件  
│   ├── assets/              \# 存放 CSS, JS, 图片, 字体等静态资源  
│   │   ├── css/             \# 样式文件 (全局样式, 主题样式)  
│   │   ├── js/              \# JavaScript 文件  
│   │   │   └── app.js       \# Vue.js 应用主文件  
│   │   │   └── components/  \# Vue.js 组件 (可按模块组织)  
│   │   ├── images/          \# 图片资源 (如医院 LOGO 默认图)  
│   │   └── fonts/           \# 字体文件  
│   └── favicon.ico  
├── app/                     \# 应用程序核心代码目录  
│   ├── controllers/         \# 控制器 (处理 HTTP 请求)  
│   ├── models/              \# 数据模型 (与数据库表对应，处理数据逻辑)  
│   ├── views/               \# 视图模板 (如果 PHP 也负责部分页面渲染) 或 Vue 应用的宿主 HTML  
│   ├── services/            \# 服务层 (封装复杂业务逻辑)  
│   ├── helpers/             \# 辅助函数库  
│   ├── middleware/          \# 中间件 (请求过滤、权限验证等)  
│   └── routes/              \# 路由定义文件 (api.php, web.php)  
├── config/                  \# 配置文件目录  
│   ├── database.php         \# 数据库连接配置 (SQLite 文件路径)  
│   ├── app.php              \# 应用程序全局配置 (医院名称, 时区等)  
│   └── auth.php             \# 认证相关配置  
├── data/                    \# SQLite 数据库文件存放目录  
│   └── clinic.sqlite        \# SQLite 数据库文件  
├── storage/                 \# 存储目录  
│   ├── logs/                \# 日志文件  
│   ├── cache/               \# 缓存文件  
│   └── uploads/             \# 用户上传文件 (如医院 LOGO)  
│       └── logos/  
└── templates/               \# 打印模板、邮件模板等  
    └── medical\_record\_template.html \# 病历打印模板示例
```

## **5\. 数据库设计 (SQLite)**

所有时间戳字段建议存储为 TEXT 类型，格式为 YYYY-MM-DD HH:MM:SS，并考虑使用 UTC 时间存储，在应用层根据系统设置的时区进行转换。DEFAULT CURRENT\_TIMESTAMP 在 SQLite 中会存储 UTC 时间。

**1\. settings (系统设置表)**

* id (INTEGER PRIMARY KEY AUTOINCREMENT)  
* hospital\_name (TEXT NOT NULL, DEFAULT '中心医院') \- 医院名称  
* hospital\_secondary\_name (TEXT NULLABLE) \- 医院第二名称  
* hospital\_logo\_path (TEXT NULLABLE) \- 医院 LOGO 存储路径  
* timezone (TEXT NOT NULL, DEFAULT 'Asia/Shanghai') \- 系统时区  
* admin\_username (TEXT NOT NULL, DEFAULT 'admin') \- 管理员固定用户名  
* admin\_password\_hash (TEXT) \- 管理员密码哈希 (首次设置)  
* initial\_setup\_complete (INTEGER DEFAULT 0\) \- 初始设置是否完成 (0:未完成, 1:已完成)

**2\. users (系统用户表 \- 医务人员等)**

* id (INTEGER PRIMARY KEY AUTOINCREMENT)  
* username (TEXT UNIQUE NOT NULL) \- 用户名 (登录使用)  
* password\_hash (TEXT NOT NULL) \- 密码哈希  
* full\_name (TEXT NOT NULL) \- 真实姓名  
* role (TEXT NOT NULL CHECK(role IN ('admin', 'receptionist', 'doctor', 'nurse', 'lab\_technician', 'radiology\_technician', 'pharmacist'))) \- 角色  
* department\_id (INTEGER NULLABLE, FOREIGN KEY (department\_id) REFERENCES departments(id)) \- 所属科室ID (医生、护士等)  
* title (TEXT NULLABLE) \- 职称 (如: 主任医师)  
* is\_active (INTEGER DEFAULT 1\) \- 是否启用 (0:禁用, 1:启用)  
* theme\_preference (TEXT DEFAULT 'auto' CHECK(theme\_preference IN ('light', 'dark', 'auto'))) \- 主题偏好  
* created\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)  
* updated\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)

**3\. departments (科室表)**

* id (INTEGER PRIMARY KEY AUTOINCREMENT)  
* name (TEXT UNIQUE NOT NULL) \- 科室名称  
* description (TEXT NULLABLE) \- 科室描述  
* is\_active (INTEGER DEFAULT 1\)  
* created\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)  
* updated\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)

**4\. patients (患者信息表)**

* id (INTEGER PRIMARY KEY AUTOINCREMENT) \- 患者内部唯一ID  
* id\_card\_number (TEXT NULLABLE UNIQUE) \- 身份证号码  
* name (TEXT NOT NULL) \- 姓名  
* age (INTEGER NOT NULL) \- 年龄  
* gender (TEXT NOT NULL CHECK(gender IN ('male', 'female', 'other'))) \- 性别 (男, 女, 其他)  
* address (TEXT NULLABLE) \- 地址  
* marital\_status (TEXT NULLABLE CHECK(marital\_status IN ('single', 'married', 'divorced', 'widowed', 'unknown'))) \- 婚姻状况  
* phone\_number (TEXT NULLABLE) \- 手机号码  
* occupation (TEXT NULLABLE) \- 职业  
* work\_unit (TEXT NULLABLE) \- 工作单位  
* first\_visit\_date (TEXT DEFAULT CURRENT\_TIMESTAMP) \- 首次登记日期  
* last\_visit\_date (TEXT DEFAULT CURRENT\_TIMESTAMP)  
* created\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)  
* updated\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)

**5\. appointments (挂号/就诊记录表)**

* id (INTEGER PRIMARY KEY AUTOINCREMENT)  
* patient\_id (INTEGER NOT NULL, FOREIGN KEY (patient\_id) REFERENCES patients(id)) \- 患者ID  
* department\_id (INTEGER NOT NULL, FOREIGN KEY (department\_id) REFERENCES departments(id)) \- 挂号科室ID  
* doctor\_id (INTEGER NULLABLE, FOREIGN KEY (doctor\_id) REFERENCES users(id)) \- 接诊医生ID (可在后续流程中分配)  
* appointment\_date (TEXT NOT NULL) \- 挂号日期 (YYYY-MM-DD)  
* outpatient\_id\_prefix (TEXT NOT NULL) \- 门诊号前缀 (YYMMDD)  
* outpatient\_id\_sequence (INTEGER NOT NULL) \- 当日流水号  
* full\_outpatient\_id (TEXT UNIQUE NOT NULL) \- 完整门诊号 (YYMMDDXXXX, 如 2503110001\)  
* status (TEXT DEFAULT 'pending\_payment' CHECK(status IN ('pending\_payment', 'awaiting\_consultation', 'in\_consultation', 'consultation\_completed', 'treatment\_completed', 'cancelled'))) \- 状态 (等待缴费, 等待就诊, 就诊中, 就诊完毕, 治疗完毕, 已取消)  
* payment\_confirmed\_at (TEXT NULLABLE) \- 缴费确认时间  
* registered\_by\_user\_id (INTEGER NOT NULL, FOREIGN KEY (registered\_by\_user\_id) REFERENCES users(id)) \- 登记操作员ID  
* created\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)  
* updated\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)

**6\. medical\_records (门急诊病历表)**

* id (INTEGER PRIMARY KEY AUTOINCREMENT)  
* appointment\_id (INTEGER NOT NULL UNIQUE, FOREIGN KEY (appointment\_id) REFERENCES appointments(id)) \- 对应就诊记录ID  
* patient\_id (INTEGER NOT NULL, FOREIGN KEY (patient\_id) REFERENCES patients(id))  
* doctor\_id (INTEGER NOT NULL, FOREIGN KEY (doctor\_id) REFERENCES users(id)) \- 书写医生ID  
* chief\_complaint (TEXT) \- 主诉  
* history\_present\_illness (TEXT) \- 现病史  
* past\_medical\_history (TEXT) \- 既往史  
* physical\_examination (TEXT) \- 体格检查  
* preliminary\_diagnosis\_icd\_code (TEXT NULLABLE) \- 初步诊断 (ICD编码, 可选)  
* preliminary\_diagnosis\_text (TEXT) \- 初步诊断 (文本描述)  
* doctor\_signature (TEXT) \- 医生签名 (可为医生姓名或ID)  
* status (TEXT DEFAULT 'draft' CHECK(status IN ('draft', 'finalized'))) \- 病历状态 (草稿, 已定稿)  
* created\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)  
* updated\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)

**7\. lab\_test\_items (检验项目字典表 \- 由管理员设置)**

* id (INTEGER PRIMARY KEY AUTOINCREMENT)  
* name (TEXT UNIQUE NOT NULL) \- 检验项目名称 (如: 血常规)  
* category (TEXT NULLABLE) \- 项目分类 (如: 血液检验)  
* unit (TEXT NULLABLE) \- 单位  
* reference\_range (TEXT NULLABLE) \- 参考范围  
* is\_active (INTEGER DEFAULT 1\)  
* created\_by\_user\_id (INTEGER NOT NULL, FOREIGN KEY (created\_by\_user\_id) REFERENCES users(id))  
* created\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)  
* updated\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)

**8\. imaging\_exam\_items (检查项目字典表 \- 由管理员设置)**

* id (INTEGER PRIMARY KEY AUTOINCREMENT)  
* name (TEXT UNIQUE NOT NULL) \- 检查项目名称 (如: 胸部DR, 头部CT)  
* category (TEXT NULLABLE) \- 项目分类 (如: DR, CT, MRI)  
* description (TEXT NULLABLE) \- 描述  
* is\_active (INTEGER DEFAULT 1\)  
* created\_by\_user\_id (INTEGER NOT NULL, FOREIGN KEY (created\_by\_user\_id) REFERENCES users(id))  
* created\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)  
* updated\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)

**9\. ordered\_lab\_tests (已开具检验申请表)**

* id (INTEGER PRIMARY KEY AUTOINCREMENT)  
* medical\_record\_id (INTEGER NOT NULL, FOREIGN KEY (medical\_record\_id) REFERENCES medical\_records(id))  
* appointment\_id (INTEGER NOT NULL, FOREIGN KEY (appointment\_id) REFERENCES appointments(id))  
* patient\_id (INTEGER NOT NULL, FOREIGN KEY (patient\_id) REFERENCES patients(id))  
* lab\_test\_item\_id (INTEGER NOT NULL, FOREIGN KEY (lab\_test\_item\_id) REFERENCES lab\_test\_items(id)) \- 检验项目ID  
* ordered\_by\_doctor\_id (INTEGER NOT NULL, FOREIGN KEY (ordered\_by\_doctor\_id) REFERENCES users(id))  
* status (TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'sampled', 'processing', 'completed', 'cancelled'))) \- 状态 (待执行, 已采样, 检验中, 已完成, 已取消)  
* result\_text (TEXT NULLABLE) \- 检验结果 (文本)  
* result\_attachment\_path (TEXT NULLABLE) \- 检验结果附件路径 (如PDF报告)  
* completed\_at (TEXT NULLABLE) \- 完成时间  
* completed\_by\_user\_id (INTEGER NULLABLE, FOREIGN KEY (completed\_by\_user\_id) REFERENCES users(id)) \- 检验技师ID  
* created\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)  
* updated\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)

10\. ordered\_imaging\_exams (已开具检查申请表)  
\* id (INTEGER PRIMARY KEY AUTOINCREMENT)  
\* medical\_record\_id (INTEGER NOT NULL, FOREIGN KEY (medical\_record\_id) REFERENCES medical\_records(id))  
\* appointment\_id (INTEGER NOT NULL, FOREIGN KEY (appointment\_id) REFERENCES appointments(id))  
\* patient\_id (INTEGER NOT NULL, FOREIGN KEY (patient\_id) REFERENCES patients(id))  
\* imaging\_exam\_item\_id (INTEGER NOT NULL, FOREIGN KEY (imaging\_exam\_item\_id) REFERENCES imaging\_exam\_items(id)) \- 检查项目ID  
\* ordered\_by\_doctor\_id (INTEGER NOT NULL, FOREIGN KEY (ordered\_by\_doctor\_id) REFERENCES users(id))  
\* status (TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'processing', 'completed', 'cancelled'))) \- 状态 (待执行, 检查中, 已完成, 已取消)  
\* report\_text (TEXT NULLABLE) \- 检查报告 (文本)  
\* image\_attachment\_path (TEXT NULLABLE) \- 影像附件路径 (如DICOM链接或图片)  
\* completed\_at (TEXT NULLABLE) \- 完成时间  
\* completed\_by\_user\_id (INTEGER NULLABLE, FOREIGN KEY (completed\_by\_user\_id) REFERENCES users(id)) \- 放射技师ID  
\* created\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)  
\* updated\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)  
11\. prescriptions (处方表)  
\* id (INTEGER PRIMARY KEY AUTOINCREMENT)  
\* medical\_record\_id (INTEGER NOT NULL, FOREIGN KEY (medical\_record\_id) REFERENCES medical\_records(id))  
\* appointment\_id (INTEGER NOT NULL, FOREIGN KEY (appointment\_id) REFERENCES appointments(id))  
\* patient\_id (INTEGER NOT NULL, FOREIGN KEY (patient\_id) REFERENCES patients(id))  
\* doctor\_id (INTEGER NOT NULL, FOREIGN KEY (doctor\_id) REFERENCES users(id)) \- 开方医生ID  
\* prescription\_text (TEXT NOT NULL) \- 处方内容 (由医生手动录入文字信息)  
\* status (TEXT DEFAULT 'pending\_pharmacy' CHECK(status IN ('pending\_pharmacy', 'dispensed', 'pending\_nursing', 'administered', 'cancelled'))) \- 状态 (待药房发药, 已发药, 待护士执行, 已执行, 已取消)  
\* dispensed\_at (TEXT NULLABLE) \- 发药时间  
\* dispensed\_by\_pharmacist\_id (INTEGER NULLABLE, FOREIGN KEY (dispensed\_by\_pharmacist\_id) REFERENCES users(id)) \- 发药药师ID  
\* administered\_at (TEXT NULLABLE) \- 执行时间 (如注射)  
\* administered\_by\_nurse\_id (INTEGER NULLABLE, FOREIGN KEY (administered\_by\_nurse\_id) REFERENCES users(id)) \- 执行护士ID  
\* nurse\_signature (TEXT NULLABLE) \- 护士签名 (可为护士姓名或ID)  
\* created\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)  
\* updated\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)  
12\. notifications (系统通知表)  
\* id (INTEGER PRIMARY KEY AUTOINCREMENT)  
\* user\_id\_receiver (INTEGER NOT NULL, FOREIGN KEY (user\_id\_receiver) REFERENCES users(id)) \- 接收通知的用户ID  
\* message (TEXT NOT NULL) \- 通知内容  
\* related\_entity\_type (TEXT NULLABLE) \- 关联实体类型 (如: 'prescription', 'lab\_test', 'appointment')  
\* related\_entity\_id (INTEGER NULLABLE) \- 关联实体ID  
\* is\_read (INTEGER DEFAULT 0\) \- 是否已读 (0:未读, 1:已读)  
\* created\_at (TEXT DEFAULT CURRENT\_TIMESTAMP)

## **6\. 核心功能模块设计**

### **6.1. 管理员 (Admin)**

* **首次登录与密码设置**:  
  * 系统首次运行时，检查 settings 表中的 initial\_setup\_complete 标志。  
  * 若为 0，则强制跳转到管理员密码设置页面。  
  * 管理员用户名为固定的 admin (存储在 settings.admin\_username)。  
  * 用户设置密码后，密码哈希存储到 settings.admin\_password\_hash，并将 initial\_setup\_complete 设置为 1。  
  * SQLite 数据库文件本身不通过此用户名密码进行加密，此用户名密码是应用层面的管理员认证。  
* **登录**: 使用 admin 用户名和设置的密码登录。  
* **仪表盘**: 显示系统概览信息。  
* **医院信息设置**:  
  * 设置医院 LOGO (上传图片，路径存入 settings.hospital\_logo\_path)。  
  * 设置医院名称 (settings.hospital\_name)。  
  * 设置医院第二名称 (settings.hospital\_secondary\_name)。  
* **科室管理**:  
  * 增删改查 departments 表。  
* **医务人员管理**:  
  * 增删改查 users 表。  
  * 设置用户角色 (role)、所属科室 (department\_id)、职称 (title)、激活状态 (is\_active)。  
  * 不同角色对应不同系统模块的访问权限，在后端 API 和前端路由/组件层面进行控制。  
* **检查/检验项目设置**:  
  * 管理 lab\_test\_items 表 (检验项目)。  
  * 管理 imaging\_exam\_items 表 (检查项目，如 DR, CT)。  
* **系统时区设置**:  
  * 设置 settings.timezone。  
  * PHP 后端使用 date\_default\_timezone\_set() 应用此时区。所有时间显示均以此为准。  
  * 默认时区可尝试通过 JavaScript 获取管理员浏览器时区 Intl.DateTimeFormat().resolvedOptions().timeZone 并在首次设置时预填。

### **6.2. 挂号收费处 (Receptionist)**

* **默认界面**: 挂号收费界面。  
* **患者信息录入/查询**:  
  * 输入身份证号码 (建议但非必须): 点击“查询”按钮。  
    * 后端根据身份证号码在 patients 表中查询。  
    * 若找到，自动填充患者姓名、年龄、性别等所有既往数据。显示患者过往就诊历史门诊号列表。  
    * 若未找到，提示“新患者，请手动录入”。  
  * 姓名 (必须)、年龄 (必须)、性别 (必须)。  
  * 地址、婚姻、手机号码、职业、工作单位 (非必须)。  
* **挂号流程**:  
  * 选择科室: 从 departments 表中选择一个科室。  
  * 生成门诊号:  
    1. 获取当前日期，格式为 YYMMDD (如 250311)。此为 outpatient\_id\_prefix。  
    2. 查询 appointments 表中，对于此 outpatient\_id\_prefix 的最大 outpatient\_id\_sequence。  
    3. 新流水号 \= 最大流水号 \+ 1 (如果当天无记录，则为 1)。  
    4. 将流水号格式化为4位，不足补零 (如 0001)。  
    5. 完整门诊号 full\_outpatient\_id \= YYMMDD \+ XXXX (如 2503110001)。  
  * 创建/更新患者记录:  
    * 如果是新患者，在 patients 表中创建新记录。  
    * 如果是老患者，更新 patients 表中的 last\_visit\_date 等信息。  
  * 创建挂号记录: 在 appointments 表中插入一条新记录，包含患者ID、科室ID、门诊号相关字段、登记操作员ID，状态为 pending\_payment。  
* **收费流程**:  
  * 系统提示“等待收费中”。  
  * 人工收费完成后，操作员点击页面上的【患者已缴费】按钮。  
  * 后端将对应 appointments 记录的 status 更新为 awaiting\_consultation，并记录 payment\_confirmed\_at 时间。  
  * 此时患者信息正式进入系统，可供医生站等调取。

### **6.3. 医生工作站 (Doctor)**

* **患者列表**:  
  * 显示分配到当前医生所在科室且状态为 awaiting\_consultation 或 in\_consultation 的患者列表 (从 appointments 表关联 patients 和 departments 查询)。  
  * 列表信息包含：门诊号、姓名、性别、年龄、挂号科室。  
  * 提供“刷新患者列表”按钮。  
* **就诊页面**:  
  * 点击患者姓名后进入。  
  * 页面顶部显示医院 LOGO、医院名称、医院第二名称 (从 settings 表获取)。  
  * 显示患者基本信息 (从 patients 表和当前 appointments 记录获取)。  
  * **门急诊病历输入**:  
    * 创建或加载 medical\_records 表中对应 appointment\_id 的记录。  
    * 固定字段: 主诉、现病史、既往史、体格检查、初步诊断。  
    * 初步诊断参考 ICD 诊断代码 (可提供搜索接口或下拉选择，初期可仅为文本输入)。  
    * 医生签名 (可自动填写当前登录医生姓名)。  
  * **病历操作按钮**:  
    * 【保存病历】: 保存当前病历内容到 medical\_records 表，状态可为 draft 或 finalized。  
    * 【开检查】:  
      * 弹出检查项目选择界面 (从 imaging\_exam\_items 表加载管理员启用的项目)。  
      * 选择后保存，在 ordered\_imaging\_exams 表中创建记录，关联当前病历和患者。  
      * 向相应检查科室推送通知 (更新检查科室的任务列表或通过 notifications 表)。  
    * 【开检验】:  
      * 弹出检验项目选择界面 (从 lab\_test\_items 表加载管理员启用的项目)。  
      * 选择后保存，在 ordered\_lab\_tests 表中创建记录。  
      * 向相应检验科室推送通知。  
    * 【开处方】:  
      * 显示处方格式页面 (抬头信息同病历)。  
      * 医生手动录入处方文字信息。  
      * 保存后在 prescriptions 表中创建记录。  
      * 处方信息推送至药房和护士站 (如果处方包含需要护士执行的项目，如注射)。  
    * 【诊毕】: 结束本次就诊，更新 appointments 状态为 consultation\_completed。  
    * 【打印病历】: 调用病历打印功能，可生成 HTML 页面供浏览器打印。  
* **接收通知**:  
  * 查看护士执行、检验/检查科室完成等反馈信息 (通过 notifications 表或轮询相关数据表状态)。  
  * 查询患者的检查/检验结果 (从 ordered\_lab\_tests, ordered\_imaging\_exams 表获取)。

### **6.4. 护士站 (Nurse)**

* **任务列表**:  
  * 显示需要护士执行的任务，主要是医生开具的处方中需要注射、输液等操作的部分。  
  * 查询 prescriptions 表中状态为 pending\_nursing (药房已发药，等待护士执行) 或医生直接指定需要护士处理的医嘱。  
* **执行操作**:  
  * 选择一个任务。  
  * 核对患者信息和医嘱内容。  
  * 执行完毕后，录入执行护士的姓名 (自动获取当前登录护士) 和执行时间。  
  * 更新 prescriptions 表中对应记录的状态为 administered，记录 administered\_at 和 administered\_by\_nurse\_id，nurse\_signature。  
  * 向开嘱医生工作站发送通知 (通过 notifications 表或更新状态供医生查询)。

### **6.5. 检验科 (Lab Technician) / 检查科 (Radiology Technician)**

* **申请单列表**:  
  * 检验科: 显示 ordered\_lab\_tests 表中状态为 pending 或 sampled 的申请单。  
  * 检查科: 显示 ordered\_imaging\_exams 表中状态为 pending 的申请单。  
  * 列表包含患者门诊号、姓名、申请项目、开单医生等。  
* **执行与结果录入**:  
  * 选择一条申请。  
  * 执行检验/检查操作。  
  * 点击【已检验】/【已检查】按钮。  
  * 更新对应 ordered\_lab\_tests / ordered\_imaging\_exams 记录的状态为 completed。  
  * 记录完成时间 completed\_at 和操作员 completed\_by\_user\_id。  
  * **结果反馈**:  
    * 检验科: 录入 result\_text (检验结果)，可选上传 result\_attachment\_path (报告附件)。  
    * 影像科: 录入 report\_text (影像报告)，可选上传 image\_attachment\_path (影像文件或链接)。  
    * 信息反馈到医生工作站 (医生可查询这些结果，或通过 notifications 表收到通知)。

### **6.6. 药房 (Pharmacist)**

* **处方列表**:  
  * 显示 prescriptions 表中状态为 pending\_pharmacy 的处方。  
  * 列表包含患者门诊号、姓名、处方内容、开方医生等。  
* **发药操作**:  
  * 选择一张处方。  
  * 核对处方内容并配药。  
  * 点击【已发药】/【完成】按钮。  
  * 更新 prescriptions 表中对应记录的状态为 dispensed (如果无需护士执行) 或 pending\_nursing (如果需要护士后续操作，如注射)。  
  * 记录发药时间 dispensed\_at 和发药药师 dispensed\_by\_pharmacist\_id。  
  * 信息反馈到医生工作站 (医生可查询处方状态)。

## **7\. UI/UX 注意事项**

* **主题切换**:  
  * 提供明亮模式 (Light Mode)、夜间模式 (Dark Mode)、自动模式 (Auto \- 跟随操作系统)。  
  * 用户选择的偏好设置 (theme\_preference) 存储在 users 表中。  
  * 前端根据用户偏好或系统设置动态切换 CSS 样式。可以使用 CSS 变量和在 \<body\> 标签上切换 class (如 theme-light, theme-dark) 来实现。  
* **响应式设计**: 确保在不同屏幕尺寸设备上的可用性。  
* **导航清晰**: 各个模块和功能入口明确。  
* **操作反馈**: 重要的操作应有明确的视觉反馈 (如保存成功、失败提示)。

## **8\. Nginx 基础配置示例**

server {  
    listen 80;  
    server\_name your\_clinic\_domain.com; \# 替换为您的域名或 IP  
    root /path/to/your/clinic\_system/public; \# 指向 public 目录

    index index.php index.html;

    location / {  
        try\_files $uri $uri/ /index.php?$query\_string;  
    }

    location \~ \\.php$ {  
        include fastcgi\_params;  
        \# 根据您的 PHP-FPM 配置调整  
        \# 例如: fastcgi\_pass unix:/var/run/php/php8.2-fpm.sock;  
        \# 或 fastcgi\_pass 127.0.0.1:9000;  
        fastcgi\_pass unix:/var/run/php/php-fpm.sock; \# 示例路径  
        fastcgi\_param SCRIPT\_FILENAME $document\_root$fastcgi\_script\_name;  
        fastcgi\_index index.php;  
        \# fastcgi\_buffer\_size 128k;  
        \# fastcgi\_buffers 4 256k;  
        \# fastcgi\_busy\_buffers\_size 256k;  
    }

    \# 禁止访问 .ht 文件  
    location \~ /\\.ht {  
        deny all;  
    }

    \# 错误日志和访问日志  
    error\_log /var/log/nginx/clinic\_error.log;  
    access\_log /var/log/nginx/clinic\_access.log;  
}

确保 Nginx 用户有权限读取项目文件，PHP-FPM 配置正确。

## **9\. 为未来住院系统预留的 API 接口考虑**

为了后期与住院系统联通，可以预留以下方面的 API 接口：

* **患者信息同步**:  
  * GET /api/external/patients/{id\_card\_number}: 根据身份证号查询患者基本信息。  
  * GET /api/external/patients/by-outpatient-id/{outpatient\_id}: 根据门诊号查询患者当次就诊信息。  
* **门诊记录查询**:  
  * GET /api/external/medical-records?patient\_id={patient\_id}\&date\_range={start\_date\_to\_end\_date}: 查询指定患者在日期范围内的门诊病历摘要。  
* **检查/检验结果共享**:  
  * GET /api/external/lab-results?patient\_id={patient\_id}\&appointment\_id={appointment\_id}: 获取指定门诊就诊的检验结果。  
  * GET /api/external/imaging-reports?patient\_id={patient\_id}\&appointment\_id={appointment\_id}: 获取指定门诊就诊的影像报告。  
* **医嘱/处方信息**:  
  * GET /api/external/prescriptions?patient\_id={patient\_id}\&appointment\_id={appointment\_id}: 获取指定门诊就诊的处方信息。  
* **认证与授权**:  
  * 需要设计安全的 API 认证机制 (如 OAuth 2.0 或 API Keys) 来保护这些接口。

这些接口的设计应遵循标准化的数据格式 (如 JSON)，并有清晰的文档。

## **10\. 后续步骤**

1. **环境搭建**: 配置 Nginx, PHP, SQLite 环境。  
2. **数据库初始化**: 根据上述设计创建 SQLite 数据库和表结构。  
3. **后端 API 开发 (分模块)**:  
   * 用户认证与权限管理。  
   * 管理员模块 API。  
   * 挂号收费模块 API。  
   * ... 其他模块 API。  
4. **前端 Vue.js 应用开发 (分模块)**:  
   * 搭建 Vue 项目结构。  
   * 开发登录、布局、各功能模块的组件和页面。  
   * 实现与后端 API 的交互。  
5. **集成与测试**: 逐步集成前后端，进行单元测试和集成测试。

这是一个庞大的项目，建议采用敏捷开发的方式，小步快跑，逐步迭代完善。

## **11\. 本地测试环境（FrankenPHP）**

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

详细开发规范与提交流程见 [AGENTS.md](./AGENTS.md)。
