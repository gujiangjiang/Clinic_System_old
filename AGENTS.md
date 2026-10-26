# AGENTS.md — 开发与协作规范

本文件面向在仓库中工作的 AI 代理 / 开发者，规定本项目的开发规范、测试环境与强制流程。

## 项目概述

- 纯 PHP 项目：**无框架、无 Composer、无外部依赖**；前端为原生 JavaScript + CSS，无构建工具
- 数据库：SQLite（默认，`data/clinic.sqlite`）或 MySQL，由 `config/database.php` 中 `DB_DRIVER` 切换
- 入口与路由：`public/index.php` → 页面渲染走 `app/core/router.php`，动作处理走 `app/core/action_handler.php`
- 目录：`app/controllers/`（控制器）、`app/models/`（模型）、`app/views/`（视图）、`app/helpers/`（辅助函数）、`app/database/migrations/`（迁移，首次访问自动执行）
- 角色：admin / receptionist / doctor / nurse / lab_technician / radiology_technician / pharmacist
- ICD-10 诊断库：`config/icd10.db`（默认精简版）；可选 `config/icd10_simple.db` / `config/icd10_full.db`，使用时重命名为 `icd10.db`
- 本项目仅供内部测试使用；住院系统对接预留接口设计见 README 第 9 节

## 强制流程（每次修改必须遵守）

1. **一处修改 = 一次提交**：每完成一个小步骤立即提交一次 commit，提交信息格式（沿用 idcard_generator 约定）：
   `[新增] 中文描述` / `[优化] 中文描述` / `[修复] 中文描述` / `[重构] 中文描述` / `[文档] 中文描述`
2. **同步文档**：每次提交前更新 `docs/CHANGELOG.md`（在文件末尾按 `### YYYY-MM-DD` 日期小节追加编号条目）；
   涉及功能、用法、部署变化时同步更新 `README.md`
3. **自动提交与推送**：修改验证通过后，自动执行 `git add`（忽略规则已覆盖运行时数据）→ `git commit` → `git push origin main`（用户已明确授权）
4. **禁止提交**：`data/clinic.sqlite`（运行时数据库）、`public/storage/uploads/` 运行时文件、日志、`.DS_Store`（均已在 .gitignore）
5. Git 作者信息：`gujiangjiang` / `gujiangjiang@qq.com`

## 本地测试环境（FrankenPHP）

- 启动：`bash tools/start.sh`（前台运行；默认端口 **8001**，`PORT` 环境变量可覆盖）
- 运行时：PATH 中的 `frankenphp` 或 `~/.local/bin/frankenphp`（单二进制，PHP 8.5，已含 pdo_sqlite / pdo_mysql / mbstring / gd 等扩展）
- 语法检查：`~/.local/bin/frankenphp php-cli tools/lint/php-lint.php`
- 服务器健康检查 / 自愈重启：`~/.local/bin/frankenphp php-cli tools/lint/php-server-check.php`
- 首次访问 http://localhost:8001 会自动跳转「首次管理员设置」页（设置 admin 密码、医院名称、时区）
- 冒烟测试参考：

```bash
FP="$HOME/.local/bin/frankenphp"
# 1. 首次安装（设置 admin 密码，创建 users 表管理员记录）
curl -s -X POST -d "new_password=admin123&confirm_password=admin123&hospital_name=中心医院&timezone=Asia/Shanghai" http://127.0.0.1:8001/setup_admin.php
# 2. 登录（保存 Cookie）
curl -s -c /tmp/clinic_ck.txt -X POST -d "username=admin&password=admin123" http://127.0.0.1:8001/login.php
# 3. 访问管理员仪表盘验证
curl -s -b /tmp/clinic_ck.txt "http://127.0.0.1:8001/index.php?page=admin_dashboard" | head -30
```

- 日志位置：`tools/php-error.log`（PHP 错误）、`tools/frankenphp.log`（服务日志，健康检查自愈重启时写入）
- 重置测试数据：停止服务后删除 `data/clinic.sqlite`，下次访问重新进入首次安装流程
- 收尾清理进程时按端口精准匹配（如 `lsof -tiTCP:8001 -sTCP:LISTEN | xargs kill`），**禁止** `pkill -f frankenphp` 误杀开发服务器

## 代码约定

- PHP 8 语法；保持现有中文注释与命名风格
- 全部 SQL 使用 prepared statement；同时兼容 SQLite 与 MySQL，禁止硬编码数据库方言
- 控制器按角色拆分；挂号收费（ReceptionController）按 Traits 拆分于 `app/controllers/partials/_reception_*_trait.php`
- 页面级 CSS/JS 资源在 `public/index.php` 中按 `$page` 登记
- 时间统一使用站点时区（`settings.timezone`）；SQLite 下 `CURRENT_TIMESTAMP` 为 UTC，展示给用户前必须转换
- 药品库存：开方时扣减、删除/退费待缴费处方时恢复，必须成对处理，防止库存漂移
- 状态与选项映射统一维护（`app/helpers/status_helper.php`、`config/options_data.php`），前后端共用，禁止散落硬编码中文状态
