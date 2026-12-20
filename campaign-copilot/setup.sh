#!/usr/bin/env bash
# One-time setup (macOS/Linux/Git Bash). Needs PHP 8.2+ and Composer on PATH.
set -e
if [ ! -f artisan ]; then
  composer create-project laravel/laravel _skel --prefer-dist --no-interaction
  cp -rn _skel/. .          # -n: never overwrite our own files
  rm -rf _skel tests/Feature/ExampleTest.php
fi
[ -f .env ] || cp .env.example .env
grep -q '^LLM_MODEL' .env || cat .env.llm.example >> .env
php artisan key:generate --force
touch database/database.sqlite
php artisan migrate:fresh --seed --force
echo; echo "Done. Put your key in .env (LLM_API_KEY=...), then run in two terminals:"
echo "  php artisan serve"; echo "  php artisan queue:work"
