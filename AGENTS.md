# AGENTS.md — 开发与协作规范

本文件面向在仓库中工作的 AI 代理 / 开发者，规定本项目的开发规范、测试环境与强制流程。

## 项目概述

- 纯 PHP 项目：**无框架、无 Composer、无外部依赖**；前端为原生 JavaScript + CSS，无构建工具
- 数据库：SQLite（默认，`data/clinic.sqlite`）或 MySQL，由 `config/database.php` 中 `DB_DRIVER` 切换
- 入口与路由：`public/index.php` → 页面渲染走 `app/core/router.php`，动作处理走 `app/core/action_handler.php`
- 目录：`app/controllers/`（控制器）、`app/models/`（模型）、`app/views/`（视图）、`app/helpers/`（辅助函数）、`app/database/migrations/`（迁移，首次访问自动执行）
- 角色：admin / receptionist / doctor / nurse / lab_technician / radiology_technician / pharmacist
- ICD-10 诊断库：`config/icd10.db`（默认精简版）；可选 `config/icd10_simple.db` / `config/icd10_full.db`，使用时重命名为 `icd10.db`
- 本项目仅供内部测试使用；住院系统对接预留接口设计见 README 第 11 节

## 强制流程（每次修改必须遵守）

1. **一处修改 = 一次提交**：每完成一个小步骤立即提交一次 commit，提交信息格式（Angular Conventional Commits + 中文简述）：
   `<type>(<scope>): 中文描述`，type ∈ `feat`（新功能）/ `fix`（缺陷修复）/ `refactor`（重构）/ `docs`（文档）/ `chore`（杂项）/ `perf` / `style`；
   示例：`fix(billing): 退费流程幂等加固`、`refactor(models): Appointment 拆分加载器`
2. **验证后再提交**：提交前必须通过语法检查（`tools/lint/php-lint.php`）；涉及页面、权限、CSRF、流程的改动需在本地测试环境完成冒烟测试
3. **同步文档**：每次提交前更新 `docs/CHANGELOG.md`（在文件末尾按 `### YYYY-MM-DD` 日期小节追加编号条目）；
   涉及功能、用法、部署变化时同步更新 `README.md`
4. **自动提交与推送**：修改验证通过后，自动执行 `git add`（忽略规则已覆盖运行时数据）→ `git commit` → `git push origin main`（用户已明确授权）
5. **禁止提交**：`data/clinic.sqlite`（运行时数据库）、`public/storage/uploads/` 运行时文件、日志、`.DS_Store`（均已在 .gitignore）
6. Git 作者信息：`gujiangjiang` / `gujiangjiang@qq.com`

## 本地测试环境（FrankenPHP）

- 启动：`bash tools/start.sh`（前台运行；默认端口 **8001**，`PORT` 环境变量可覆盖）
- 运行时：PATH 中的 `frankenphp` 或 `~/.local/bin/frankenphp`（单二进制，PHP 8.5，已含 pdo_sqlite / pdo_mysql / mbstring / gd 等扩展）
- 语法检查：`~/.local/bin/frankenphp php-cli tools/lint/php-lint.php`（PHP）、`bash tools/lint/js-lint.sh`（JS，基于 macOS JavaScriptCore）
- 冒烟测试：`bash tools/lint/smoke.sh`（可重复；`--reset` 走完整首次安装流程）
- 服务器健康检查 / 自愈重启：`~/.local/bin/frankenphp php-cli tools/lint/php-server-check.php`
- 首次访问 http://localhost:8001 会自动跳转「首次管理员设置」页（设置 admin 密码、医院名称、时区）
- 冒烟测试参考（已启用全局 CSRF，需先取页面 meta 中的令牌再做 POST）：

```bash
FP="$HOME/.local/bin/frankenphp"
CK=/tmp/clinic_ck.txt
get_token() { grep -oE 'name="csrf-token" content="[a-f0-9]+"' | grep -oE '[a-f0-9]{64}'; }

# 1. 首次安装（先访问页面拿令牌，再提交）
TOKEN=$(curl -s -c $CK http://127.0.0.1:8001/setup_admin.php | get_token)
curl -s -b $CK -c $CK -X POST \
  -d "new_password=admin123&confirm_password=admin123&hospital_name=中心医院&timezone=Asia/Shanghai&csrf_token=$TOKEN" \
  http://127.0.0.1:8001/setup_admin.php
# 2. 登录（保存 Cookie）
TOKEN=$(curl -s -b $CK -c $CK http://127.0.0.1:8001/login.php | get_token)
curl -s -b $CK -c $CK -X POST -d "username=admin&password=admin123&csrf_token=$TOKEN" http://127.0.0.1:8001/login.php
# 3. 访问管理员仪表盘验证
curl -s -b $CK "http://127.0.0.1:8001/index.php?page=admin_dashboard" | head -30
# 4. 手工调用动作接口（*_action）必须带令牌（表单字段或请求头任选）
TOKEN=$(curl -s -b $CK http://127.0.0.1:8001/index.php?page=admin_users | get_token)
curl -s -b $CK -X POST -H "X-CSRF-Token: $TOKEN" "http://127.0.0.1:8001/index.php?page=xxx_action"
```

- 日志位置：`tools/php-error.log`（PHP 错误）、`tools/frankenphp.log`（服务日志，健康检查自愈重启时写入）
- 重置测试数据：停止服务后删除 `data/clinic.sqlite`，下次访问重新进入首次安装流程
- 收尾清理进程时按端口精准匹配（如 `lsof -tiTCP:8001 -sTCP:LISTEN | xargs kill`），**禁止** `pkill -f frankenphp` 误杀开发服务器

## 代码约定

- PHP 8 语法；保持现有中文注释与命名风格
- 全部 SQL 使用 prepared statement；同时兼容 SQLite 与 MySQL，禁止硬编码数据库方言
- 控制器按角色拆分；挂号收费（`ReceptionController`）与医生工作站（`DoctorController`）均为「类 + Traits」结构，
  Traits 位于 `app/controllers/partials/_reception_*_trait.php` / `_doctor_*_trait.php`；路由与动作分发按类方法调用
- **页面渲染函数（经 router 调用）中的错误跳转必须使用 `redirect_with_message_view.php` 视图**（此时 header.php 已输出，`header('Location:')` 会静默失效）；
  仅动作函数（经 action_handler 在输出前调用）可直接 `header()` 跳转
- 模型层：`Appointment.php` 为加载器，子模块位于 `app/models/Appointment/`；分类字典表统一走 `DictionaryCategoryRepository` 薄壳
- 前端公共脚本：`assets/js/format_utils.js`（escHtml/日期格式化）、`assets/js/csrf.js`（自动令牌）由 `layouts/footer.php`/`header.php` 统一引入；
  **任何将服务端数据拼接进 innerHTML 前必须 `escHtml()` 转义**（禁止裸模板串）
- 页面级 CSS/JS 资源在 `public/index.php` 中按 `$page` 登记
- 时间统一使用站点时区（`settings.timezone`）；SQLite 下 `CURRENT_TIMESTAMP` 为 UTC，展示给用户前必须转换
- **按「本地日期」筛选 UTC 时间戳列（created_at/dispensed_at 等）时必须使用 `get_utc_range_for_local_date()` 换算为 UTC 范围比较**，
  禁止 `DATE(列) = 本地日期` 直接比较（本地 0-8 点区间会跨日错位）
- 药品库存：开方时扣减、删除/退费待缴费处方时恢复，必须成对处理，防止库存漂移
- 状态与选项映射统一维护（`app/helpers/status_helper.php`、`config/options_data.php`），前后端共用，禁止散落硬编码中文状态
- 新增迁移文件放 `app/database/migrations/`（`NNN_描述.php`），**只写 SQLite 方言**（禁止写 `$driver === 'mysql'` 分支），
  执行统一走 `migration_exec($pdo, $driver, $sql)`（MySQL 自动经 `app/database/sql_dialect.php` 翻译）；
  updated_at 自动更新在 SQLite 触发器书写、MySQL 由翻译器转为 ON UPDATE 列属性；
  列存在性判断用 `migration_column_exists()`；禁止修改已执行历史迁移的语义（如需调整请新增迁移）
- **底层配置一律走独立配置库（ConfigStore）**：`config/database.php` 是固化的默认值文件，
  运行期配置（驱动/凭据/密钥）存放在 `data/config.db`（永远为 SQLite、已 gitignore），
  读写用 `app_config()` / `ConfigStore`，修改用 `tools/config_cli.php`；禁止为改运行配置而修改 `database.php`

## 安全约定（必须遵守）

- **CSRF（全局防护）**：所有状态变更请求必须为 **POST** 且携带有效令牌（表单字段 `csrf_token` 或请求头 `X-CSRF-Token`）
  - 动作接口（`*_action`，经 `app/core/action_handler.php` 分发）已统一强制校验，无需重复处理；
    新增独立入口（如 `public/xxx.php`）必须自行调用 `csrf_helper.php` 中的 `verify_csrf_token()` / `require_valid_csrf()`
  - 前端无需手工附带令牌：`assets/js/csrf.js` 自动为全部 POST 表单（含动态创建、程序化 submit）与 fetch/XHR 附加令牌；
    新页面须引入该脚本并输出 `csrf_meta_tag()`（`layouts/header.php`、`login.php`、`setup_admin.php` 已内置）
  - **禁止**使用 GET 链接 / GET 请求触发任何状态变更（删除、收费、退费、执行等），一律使用 POST 表单；
    唯一例外：`doctor_switch_department` 仅重置会话中的工作科室，允许 GET（见 `action_handler.php`）
- **输出转义**：所有用户数据输出必须 `htmlspecialchars`（含 `ENT_QUOTES`）；注入 JS 的字符串使用 `json_encode`
- **上传校验**：文件上传必须校验真实 MIME（finfo）并对 SVG 做脚本清洗，参考 `validation_helper.php` 的 `validate_logo_upload_content()`
- **权限**：权限校验写在后端（路由层 + 动作层双重），前端隐藏按钮不能替代服务端校验；打印接口按类型限定角色（见 `print_handler.php`）
- **超级管理员**：用户名 `admin`（`SUPER_ADMIN_USERNAME`）不可改名、不可停用、不可删除；密码修改需同时更新 `settings` 与 `users`（事务）
