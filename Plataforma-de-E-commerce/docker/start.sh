#!/bin/sh
# Corre sempre que o contentor arranca, já com as variáveis de ambiente disponíveis.
set -e

# Só aplica as migrações que faltam (nunca migrate:fresh em produção)
php artisan migrate --force

# Link public/storage -> storage/app/public (usado quando IMAGES_DISK=public, no compose)
php artisan storage:link --force

# Configuração, rotas, vistas e eventos em cache
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# O Render indica a porta na variável PORT; no compose é a 8000
exec php artisan serve --host=0.0.0.0 --port="${PORT:-8000}"