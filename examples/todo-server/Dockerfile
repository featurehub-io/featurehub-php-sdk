# build from the root of the repository: docker build -f examples/todo-server/Dockerfile .
FROM composer:2 AS build
WORKDIR /sdk
COPY composer.json ./
COPY src src
COPY examples/todo-server/composer.json examples/todo-server/
RUN composer install --working-dir=examples/todo-server --no-dev --no-interaction --optimize-autoloader

FROM php:8.5-cli-alpine
WORKDIR /app
COPY --from=build /sdk/examples/todo-server/vendor vendor
COPY examples/todo-server/public public
# PHP's built in web server is for development only: use PHP-FPM or FrankenPHP in production
ENV PHP_CLI_SERVER_WORKERS=4
EXPOSE 8099
USER www-data
CMD ["php", "-S", "0.0.0.0:8099", "public/index.php"]
