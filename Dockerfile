# Stage 1: Build Svelte 5 + Vite static assets
FROM node:22-alpine AS frontend-builder

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY tsconfig.json svelte.config.js vite.config.ts ./
COPY frontend ./frontend
RUN npm run build

# Stage 2: Lightweight PHP 8.6 + FrankenPHP runtime for Cloud Run
FROM dunglas/frankenphp:1-php8.6-alpine AS runtime

WORKDIR /app

# Required PHP extensions
RUN install-php-extensions mbstring curl

# Composer dependencies (production only)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction \
    && rm -f /usr/bin/composer

# Application code
COPY public ./public
COPY src ./src
COPY views ./views

# Built frontend assets from Stage 1
COPY --from=frontend-builder /app/public/assets ./public/assets

# Cloud Run listens on port 8080 by default
ENV SERVER_NAME=:8080
EXPOSE 8080

CMD ["frankenphp", "php-server", "--root", "public/", "--listen", ":8080"]
