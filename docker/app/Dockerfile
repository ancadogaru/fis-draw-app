# One image for the API, the queue worker and the scheduler: one build, one version per deploy.
FROM composer:2 AS vendor
WORKDIR /app
COPY api/composer.json api/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY api/ ./
RUN rm -f spec && composer dump-autoload --optimize --classmap-authoritative --no-dev

FROM php:8.4-fpm-alpine
RUN apk add --no-cache fcgi \
 && docker-php-ext-install pdo_mysql opcache pcntl \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/app/php.ini $PHP_INI_DIR/conf.d/zz-app.ini
COPY docker/app/www.conf /usr/local/etc/php-fpm.d/zz-www.conf
COPY docker/app/entrypoint.sh /usr/local/bin/entrypoint
WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app ./
COPY --chown=www-data:www-data spec ./spec
RUN chmod +x /usr/local/bin/entrypoint \
 && mkdir -p storage/app storage/spool storage/logs storage/framework/cache storage/framework/views storage/framework/sessions \
 && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]
HEALTHCHECK --interval=10s --timeout=3s --retries=3 \
  CMD SCRIPT_NAME=/health/live SCRIPT_FILENAME=/var/www/html/public/index.php REQUEST_URI=/health/live REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q '"ok"' || exit 1
