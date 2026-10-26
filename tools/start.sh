#!/bin/bash
# tools/start.sh —— 本地测试环境启动脚本 (FrankenPHP 单二进制)
# 用法: bash tools/start.sh            # 前台运行，Ctrl+C 退出
#       PORT=9000 bash tools/start.sh  # 自定义端口
DIR="$(cd "$(dirname "$0")" && pwd)"
cd "$DIR/.." || exit 1

PORT="${PORT:-8001}"

# 优先使用 PATH 中的 frankenphp，其次 ~/.local/bin/frankenphp
if command -v frankenphp >/dev/null 2>&1; then
    FP="$(command -v frankenphp)"
elif [ -x "$HOME/.local/bin/frankenphp" ]; then
    FP="$HOME/.local/bin/frankenphp"
else
    echo "未找到 frankenphp（请将单二进制放入 ~/.local/bin/ 或加入 PATH）" >&2
    exit 1
fi

export PHPRC="$DIR/php.ini"
exec "$FP" php-server --root public/ --listen "0.0.0.0:$PORT"
