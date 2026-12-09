# Usada pelo Render (produção) e pelo compose.yaml (desenvolvimento).

# 1) Recursos CSS/JS compilados com o Vite (npm run build)
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
RUN npm run build

# 2) Aplicação PHP
FROM php:8.4-cli-alpine

# Extensões: PostgreSQL (Supabase e compose), bcmath (Stripe/Cashier), intl, zip e opcache
COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql bcmath intl zip opcache

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app

# 1. só os ficheiros de dependências: esta camada só muda quando elas mudam
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --prefer-dist --no-interaction

# 2. o código, que muda a toda a hora: só as pastas de que a aplicação precisa
COPY artisan ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY docker ./docker
COPY public ./public
COPY resources ./resources
COPY routes ./routes
COPY storage ./storage
COPY --from=assets /app/public/build ./public/build

# Autoload otimizado, link public/storage criado na imagem
# e permissões de escrita só onde o Laravel precisa
RUN composer dump-autoload --optimize --no-dev \
    && sed -i 's/\r$//' docker/start.sh \
    && ln -sfn /app/storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache

# Correr sem privilégios de administrador (root)
USER www-data

# Vários processos PHP a atender pedidos em paralelo
ENV PHP_CLI_SERVER_WORKERS=4
EXPOSE 8000

# Migrar, otimizar e servir (ver docker/start.sh)
CMD ["sh", "docker/start.sh"]