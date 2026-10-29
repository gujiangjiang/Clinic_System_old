#!/bin/bash
# ============================================================
# tools/lint/smoke.sh —— 可重复冒烟测试（重构回归基线）
# ============================================================
# 用法:
#   bash tools/lint/smoke.sh           # 使用现有数据库（自动登录 admin/admin123）
#   bash tools/lint/smoke.sh --reset   # 删除数据库后走完整首次安装流程
# 覆盖: 首次安装 → 登录 → 管理页面 → CSRF 拒绝/放行 → 科室/用户 CRUD
#       → 挂号 → 确认缴费 → 收费查询 → 打印权限 → 医生工作台
# 退出码: 0=全部通过; 1=存在失败项
# ============================================================
BASE="${BASE_URL:-http://127.0.0.1:8001}"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
DB="$ROOT/data/clinic.sqlite"
FP="${FRANKENPHP:-$HOME/.local/bin/frankenphp}"
TMP="$(mktemp -d -t clinic_smoke.XXXXXX)"
CK_ADMIN="$TMP/admin.ck"; CK_RECEP="$TMP/recep.ck"; CK_DOC="$TMP/doc.ck"
PASS=0; FAIL=0

pass() { PASS=$((PASS+1)); echo "  [PASS] $1"; }
fail() { FAIL=$((FAIL+1)); echo "  [FAIL] $1"; }
info() { echo "== $1"; }

get_token() { grep -oE 'name="csrf-token" content="[a-f0-9]+"' | grep -oE '[a-f0-9]{64}'; }
sqlrun() { sqlite3 "$DB" "PRAGMA foreign_keys=ON; $1" 2>/dev/null; }
ajax_post() { # $1=url $2=token $3..=data
    local url="$1" token="$2"; shift 2
    local args=()
    for d in "$@"; do args+=(-d "$d"); done
    curl -s -b "$CK_RECEP" -c "$CK_RECEP" -X POST -H "X-CSRF-Token: $token" -H "X-Requested-With: XMLHttpRequest" "${args[@]}" "$url"
}
redirect_of() { curl -s -o /dev/null -w "%{redirect_url}" "$@"; }

cleanup() {
    # 尽力清理本次产生的测试数据（按身份证号兜底，无论流程在哪一步中断；失败不影响退出码）
    if [ -f "$DB" ]; then
        sqlrun "DELETE FROM appointments WHERE patient_id IN (SELECT id FROM patients WHERE id_card_number='110101199001011237');" >/dev/null
        sqlrun "DELETE FROM patients WHERE id_card_number='110101199001011237';" >/dev/null
        sqlrun "DELETE FROM doctor_departments WHERE user_id IN (SELECT id FROM users WHERE username IN ('smoke_recep','smoke_doc'));" >/dev/null
        sqlrun "DELETE FROM users WHERE username IN ('smoke_recep','smoke_doc');" >/dev/null
        sqlrun "DELETE FROM departments WHERE name='冒烟测试科室';" >/dev/null
    fi
    rm -rf "$TMP"
}
trap cleanup EXIT

# ---------- 0. 服务器健康 ----------
info "0. 服务器健康检查"
if ! curl -s -o /dev/null --max-time 3 "$BASE/"; then
    echo "  服务器未运行，尝试自动启动..."
    (cd "$ROOT" && PORT="${BASE##*:}" nohup bash tools/start.sh >> tools/frankenphp.log 2>&1 &)
    sleep 2
fi
if curl -s -o /dev/null --max-time 3 "$BASE/"; then pass "服务器存活 ($BASE)"; else fail "无法连接 $BASE"; echo "中止：服务器不可达"; exit 1; fi

# ---------- 1. 首次安装（--reset 或数据库不存在时） ----------
info "1. 首次安装流程"
if [ "$1" = "--reset" ] || [ ! -f "$DB" ]; then
    [ "$1" = "--reset" ] && rm -f "$DB"
    # 1a. CSRF 负向（必须在正式安装前测试）：未安装状态下无令牌 POST 应被拒绝且不产生安装状态
    curl -s -o /dev/null -c "$TMP/x.ck" -X POST -d "new_password=hackme1&confirm_password=hackme1" "$BASE/setup_admin.php"
    SETUP_FLAG="$(sqlrun "SELECT initial_setup_complete FROM settings;")"
    [ "$SETUP_FLAG" = "0" ] && pass "安装 POST 无令牌被拒绝（未写库）" || fail "安装 POST 无令牌未被拒绝（initial_setup_complete=$SETUP_FLAG）"
    # 1b. 正式安装
    TOKEN="$(curl -s -c "$CK_ADMIN" "$BASE/setup_admin.php" | get_token)"
    if [ -n "$TOKEN" ]; then
        LOC="$(redirect_of -b "$CK_ADMIN" -c "$CK_ADMIN" -X POST \
            -d "new_password=admin123" -d "confirm_password=admin123" -d "hospital_name=中心医院" \
            -d "timezone=Asia/Shanghai" -d "csrf_token=$TOKEN" "$BASE/setup_admin.php")"
        case "$LOC" in *login.php*) pass "首次安装完成，跳转登录页";; *) fail "首次安装失败 (redirect=$LOC)";; esac
    else
        fail "无法获取安装页 CSRF 令牌"
    fi
else
    pass "使用现有数据库（跳过安装流程，--reset 可重置）"
fi

# ---------- 2. 登录 ----------
info "2. 管理员登录"
TOKEN="$(curl -s -b "$CK_ADMIN" -c "$CK_ADMIN" "$BASE/login.php" | get_token)"
LOC="$(redirect_of -b "$CK_ADMIN" -c "$CK_ADMIN" -X POST -d "username=admin" -d "password=admin123" -d "csrf_token=$TOKEN" "$BASE/login.php")"
case "$LOC" in *admin_dashboard*) pass "管理员登录成功";; *) fail "管理员登录失败 (redirect=$LOC)";; esac
# 无令牌登录应被拒绝（停留在登录页）
CODE="$(curl -s -o /dev/null -w "%{http_code}" -c "$TMP/bad.ck" -X POST -d "username=admin" -d "password=admin123" "$BASE/login.php")"
[ "$CODE" = "200" ] && pass "登录 POST 无令牌被拒绝" || fail "登录 POST 无令牌未被拒绝 (HTTP $CODE)"

# ---------- 3. 管理页面可访问性 ----------
info "3. 管理页面可访问性"
for p in admin_dashboard admin_users admin_departments admin_items_dashboard admin_system_settings admin_lab_test_items admin_imaging_exam_items admin_drugs admin_disposal_items; do
    CODE="$(curl -s -o /dev/null -w "%{http_code}" -b "$CK_ADMIN" "$BASE/index.php?page=$p")"
    [ "$CODE" = "200" ] && pass "页面 $p = 200" || fail "页面 $p = $CODE"
done

# ---------- 4. CSRF 拒绝与放行 ----------
info "4. CSRF 防护"
sqlrun "DELETE FROM departments WHERE name='冒烟测试科室';" >/dev/null
LOC="$(redirect_of -b "$CK_ADMIN" -X POST -d "name=冒烟测试科室" -d "type=outpatient" -d "registration_fee=10" "$BASE/index.php?page=admin_create_department_action")"
CNT="$(sqlrun "SELECT COUNT(*) FROM departments WHERE name='冒烟测试科室';")"
if [ "$CNT" = "0" ]; then pass "动作 POST 无令牌被拒绝（未写库）"; else fail "动作 POST 无令牌未被拒绝（已写库）"; fi
TOKEN="$(curl -s -b "$CK_ADMIN" "$BASE/index.php?page=admin_users" | get_token)"
LOC="$(redirect_of -b "$CK_ADMIN" -X POST -d "name=冒烟测试科室" -d "description=冒烟" -d "type=outpatient" -d "registration_fee=10" -d "is_active=1" -d "csrf_token=$TOKEN" "$BASE/index.php?page=admin_create_department_action")"
DEPT_ID="$(sqlrun "SELECT id FROM departments WHERE name='冒烟测试科室';")"
case "$LOC" in *admin_departments*) [ -n "$DEPT_ID" ] && pass "带令牌创建科室成功 (id=$DEPT_ID)";; *) fail "带令牌创建科室失败 (redirect=$LOC)";; esac

# ---------- 5. 用户 CRUD（创建挂号员与医生，供后续流程使用） ----------
info "5. 用户创建"
TOKEN="$(curl -s -b "$CK_ADMIN" "$BASE/index.php?page=admin_users" | get_token)"
LOC="$(redirect_of -b "$CK_ADMIN" -X POST -d "username=smoke_recep" -d "password=smoke123" -d "full_name=冒烟挂号员" -d "role=receptionist" -d "is_active=1" -d "is_active_submitted=1" -d "csrf_token=$TOKEN" "$BASE/index.php?page=admin_create_user_action")"
sqlrun "SELECT id FROM users WHERE username='smoke_recep';" | grep -q . && pass "创建挂号员成功" || fail "创建挂号员失败"
LOC="$(redirect_of -b "$CK_ADMIN" -X POST -d "username=smoke_doc" -d "password=smoke123" -d "full_name=冒烟医生" -d "role=doctor" -d "title=主任医师" -d "departments[]=$DEPT_ID" -d "is_active=1" -d "is_active_submitted=1" -d "csrf_token=$TOKEN" "$BASE/index.php?page=admin_create_user_action")"
sqlrun "SELECT id FROM users WHERE username='smoke_doc';" | grep -q . && pass "创建医生成功" || fail "创建医生失败"

# ---------- 6. 挂号 → 确认缴费 → 收费查询 ----------
info "6. 挂号收费链路"
TOKEN="$(curl -s -b "$CK_RECEP" -c "$CK_RECEP" "$BASE/login.php" | get_token)"
LOC="$(redirect_of -b "$CK_RECEP" -c "$CK_RECEP" -X POST -d "username=smoke_recep" -d "password=smoke123" -d "csrf_token=$TOKEN" "$BASE/login.php")"
case "$LOC" in *dashboard*) pass "挂号员登录成功";; *) fail "挂号员登录失败 (redirect=$LOC)";; esac
TOKEN="$(curl -s -b "$CK_RECEP" "$BASE/index.php?page=reception_register" | get_token)"
RESP="$(ajax_post "$BASE/index.php?page=reception_ajax_process_registration_action" "$TOKEN" \
    "name=冒烟患者" "id_card_number=110101199001011237" "date_of_birth=1990-01-01" "gender=male" \
    "fee_category=自费" "department_id_to_register=$DEPT_ID" "phone_number=13800000000")"
echo "$RESP" | grep -q '"success":true' && pass "患者挂号成功" || fail "患者挂号失败 ($RESP)"
APPT_ID="$(echo "$RESP" | grep -oE '"appointment_id":"?[0-9]+' | head -1 | grep -oE '[0-9]+')"
[ -n "$APPT_ID" ] && pass "获得预约ID ($APPT_ID)" || fail "未能解析预约ID"
RESP="$(ajax_post "$BASE/index.php?page=reception_ajax_confirm_payment_action" "$TOKEN" "appointment_id_for_payment=$APPT_ID")"
echo "$RESP" | grep -q '"success":true' && pass "确认缴费成功" || fail "确认缴费失败 ($RESP)"
RESP="$(curl -s -b "$CK_RECEP" "$BASE/index.php?page=reception_ajax_search_billing_info&billing_search_term=$APPT_ID")"
echo "$RESP" | grep -q '"error"' && fail "收费信息查询返回错误 ($RESP)" || pass "收费信息查询正常"
# 重复挂号应被拒绝（防重校验）
RESP="$(ajax_post "$BASE/index.php?page=reception_ajax_process_registration_action" "$TOKEN" \
    "name=冒烟患者" "id_card_number=110101199001011237" "date_of_birth=1990-01-01" "gender=male" \
    "fee_category=自费" "department_id_to_register=$DEPT_ID")"
echo "$RESP" | grep -q '"success":false' && pass "同科室重复挂号被拒绝" || fail "重复挂号未被拒绝 ($RESP)"

# ---------- 7. 打印权限 ----------
info "7. 打印权限"
CODE="$(curl -s -o /dev/null -w "%{http_code}" -b "$CK_ADMIN" "$BASE/print_handler.php?type=registration_receipt&id=$APPT_ID")"
[ "$CODE" = "403" ] && pass "管理员打印挂号凭条被拒绝 (403)" || fail "管理员打印挂号凭条未被拒绝 ($CODE)"
CODE="$(curl -s -o /dev/null -w "%{http_code}" -b "$CK_RECEP" "$BASE/print_handler.php?type=registration_receipt&id=$APPT_ID")"
[ "$CODE" = "200" ] && pass "挂号员打印挂号凭条成功 (200)" || fail "挂号员打印挂号凭条失败 ($CODE)"
CODE="$(curl -s -o /dev/null -w "%{http_code}" -b "$CK_RECEP" "$BASE/print_handler.php?type=medical_record&id=$APPT_ID")"
[ "$CODE" = "403" ] && pass "挂号员打印病历被拒绝 (403)" || fail "挂号员打印病历未被拒绝 ($CODE)"

# ---------- 8. 医生工作台 ----------
info "8. 医生工作台"
TOKEN="$(curl -s -b "$CK_DOC" -c "$CK_DOC" "$BASE/login.php" | get_token)"
LOC="$(redirect_of -b "$CK_DOC" -c "$CK_DOC" -X POST -d "username=smoke_doc" -d "password=smoke123" -d "csrf_token=$TOKEN" "$BASE/login.php")"
case "$LOC" in *dashboard*) pass "医生登录成功";; *) fail "医生登录失败 (redirect=$LOC)";; esac
TOKEN="$(curl -s -b "$CK_DOC" "$BASE/index.php?page=doctor_dashboard" | get_token)"
LOC="$(redirect_of -b "$CK_DOC" -c "$CK_DOC" -X POST -d "selected_department_id=$DEPT_ID" -d "csrf_token=$TOKEN" "$BASE/index.php?page=doctor_set_working_department_action")"
case "$LOC" in *dashboard*) pass "医生选择工作科室成功";; *) fail "医生选择工作科室失败 (redirect=$LOC)";; esac
HTML="$(curl -s -b "$CK_DOC" "$BASE/index.php?page=doctor_patient_list")"
echo "$HTML" | grep -q "冒烟患者" && pass "医生患者列表包含挂号患者" || fail "医生患者列表未包含挂号患者"
CODE="$(curl -s -o /dev/null -w "%{http_code}" -b "$CK_DOC" "$BASE/index.php?page=doctor_consultation&appointment_id=$APPT_ID")"
[ "$CODE" = "200" ] && pass "医生就诊页可访问 (200)" || fail "医生就诊页异常 ($CODE)"

# ---------- 9. 语法检查 ----------
info "9. PHP 语法检查"
if "$FP" php-cli "$ROOT/tools/lint/php-lint.php" >/dev/null 2>&1; then pass "php-lint 通过"; else fail "php-lint 失败"; fi

# ---------- 汇总 ----------
echo
echo "=================================="
echo "冒烟结果: PASS=$PASS FAIL=$FAIL"
echo "=================================="
[ "$FAIL" -eq 0 ] || exit 1
