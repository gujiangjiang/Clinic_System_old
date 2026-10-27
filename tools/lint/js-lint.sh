#!/bin/bash
# ============================================================
# tools/lint/js-lint.sh —— JS 语法检查辅助脚本
# ============================================================
# 说明：本机无 Node.js 时，使用 macOS 自带的 JavaScriptCore（osascript -l JavaScript）
# 对 public/assets/js 下全部 JS 文件做语法校验（等价于 node --check）。
# 用法: bash tools/lint/js-lint.sh
# 退出码: 0=全部通过; 1=存在语法错误
# ============================================================
DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$DIR/../.." && pwd)"
BAD=0; COUNT=0

check_file() {
    local f="$1"
    [ -f "$f" ] || return 0
    COUNT=$((COUNT+1))
    local result
    result=$(osascript -l JavaScript -e "
ObjC.import('Foundation');
var src = ObjC.unwrap(\$.NSString.stringWithContentsOfFileEncodingError('$f', \$.NSUTF8StringEncoding, null));
try { new Function(src); 'OK'; } catch (e) { 'ERROR: ' + e.message; }" 2>&1)
    if [ "$result" != "OK" ]; then
        echo "Syntax error in ${f#$ROOT/}: $result"
        BAD=$((BAD+1))
    fi
}

for f in "$ROOT"/public/assets/js/*.js "$ROOT"/public/assets/js/components/*.js; do
    check_file "$f"
done

if [ "$BAD" -eq 0 ]; then
    echo "All JS files OK ($COUNT files)"
    exit 0
fi
echo "$BAD JS file(s) with errors"
exit 1
