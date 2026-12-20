# ---- stage 1: install PHP dependencies with Composer (no dev tools in the final image) ----
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --no-scripts

# ---- stage 2: runtime image (Apache + PHP) ----
FROM php:8.3-apache AS runtime

COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
COPY composer.json ./
COPY src ./src
COPY public ./public
COPY bin ./bin
COPY --from=vendor /app/vendor ./vendor

# SQLite database lives on a mounted volume
ENV DB_PATH=/data/app.db
RUN mkdir -p /data && chown -R www-data:www-data /data

EXPOSE 80
HEALTHCHECK --interval=10s --timeout=5s --start-period=10s --retries=5 \
  CMD php -r "exit(@file_get_contents('http://127.0.0.1/api/health') === false ? 1 : 0);"

# Create the schema and load the dataset sample, then start Apache
CMD ["sh", "-c", "chown -R www-data:www-data /data && runuser -u www-data -- php bin/init.php && exec apache2-foreground"]
