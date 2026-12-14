#!/bin/bash
# PHP API on 8773, Vite on 5173 (never 8765)
cd "$(dirname "$0")"
php -S 127.0.0.1:8773 -t . &
PHP_PID=$!
trap 'kill $PHP_PID' EXIT
npx vite
