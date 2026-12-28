# syntax=docker/dockerfile:1
#
# The one image behind every PHP service of docker-compose.production.yml: `web` serves it
# with nginx + PHP-FPM, the others run an artisan command in it instead.
#
# PHP 8.3; the image runs as www-data (uid 33) and listens on 8080. pcntl, pdo_mysql, redis
# and zip ship with it.

# Only for its mysqldump. Keep the version equal to the MySQL server's.
FROM mysql:8.4.11 AS mysql

FROM serversideup/php:8.3-fpm-nginx-bookworm-v5.2.9

USER root

# backup:run and snapshot:create shell out to mysqldump. Not Debian's default-mysql-client:
# that is MariaDB's, which refuses the --set-gtid-purged of config/database.php.
COPY --from=mysql /usr/bin/mysqldump /usr/local/bin/mysqldump
RUN mysqldump --version

# By default the image's nginx replaces the proxy's address with the visitor's before PHP sees
# it. Laravel then no longer recognises the proxy (TRUSTED_PROXIES), ignores its
# X-Forwarded-Proto and writes every link as http://. Laravel resolves both itself.
ENV TRUSTED_PROXY=off

# With OPcache on, the image no longer looks whether a file has changed. `artisan optimize` in a
# running container would then change nothing until a restart.
ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=1

# When the container stops, nginx waits for every open connection, and a player's WebSocket never
# ends by itself. After 5 seconds it closes them; without this Docker has to kill the container.
RUN sed -i '1i worker_shutdown_timeout 5s;' /etc/nginx/nginx.conf.template

COPY --chmod=644 resources/scripts/docker/nginx-reverb.conf /etc/nginx/server-opts.d/reverb.conf
COPY --chmod=755 resources/scripts/docker/check-writable.sh /etc/entrypoint.d/20-check-writable.sh
COPY --chmod=755 resources/scripts/docker/release.sh /usr/local/bin/quizpal-release
COPY --chmod=755 resources/scripts/docker/scheduler.sh /usr/local/bin/quizpal-scheduler

USER www-data
WORKDIR /var/www/html

# Dependencies first, so a change to the code alone reuses this layer. No scripts: they boot
# the application. Packages are discovered on first use instead.
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

# public/build is committed, so there is no Node stage. It holds no address either: the page
# passes the VITE_REVERB_* values to the browser on every request.
COPY --chown=www-data:www-data . .

# database/snapshots is created here so that the volume mounted on it starts out owned by
# www-data rather than root.
RUN composer dump-autoload --optimize --no-dev --no-scripts \
    && mkdir -p database/snapshots
