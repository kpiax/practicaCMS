FROM drupal:11-apache

LABEL org.opencontainers.image.title="cc-sentiment" \
      org.opencontainers.image.description="Drupal 11 amb el mòdul cc_sentiment preinstal·lat" \
      org.opencontainers.image.vendor="Coll & Capitán Advocats"

ENV PATH="/opt/drupal/vendor/bin:${PATH}" \
    COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /opt/drupal

RUN apt-get update \
    && apt-get install -y --no-install-recommends mariadb-client \
    && rm -rf /var/lib/apt/lists/* \
    && composer require --no-interaction --no-progress drush/drush:^13 \
    && composer clear-cache \
    && sed -i 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:8080>/' /etc/apache2/sites-available/000-default.conf \
    && echo 'ServerName localhost' > /etc/apache2/conf-enabled/servername.conf \
    && mkdir -p web/sites/default/files config/sync web/modules/custom \
    && chown -R root:root web/sites/default \
    && chown -R www-data:www-data web/sites/default/files config/sync /var/run/apache2 /var/lock/apache2 /var/log/apache2

COPY --chown=root:root docker/settings.php web/sites/default/settings.php
COPY --chown=root:root docker/entrypoint.sh /usr/local/bin/cc-entrypoint.sh
COPY --chown=root:root herramientas/configurar_comentarios.php /opt/drupal/configurar_comentarios.php
COPY --chown=www-data:www-data modules/custom/cc_sentiment /opt/drupal/web/modules/custom/cc_sentiment

USER www-data

EXPOSE 8080

ENTRYPOINT ["cc-entrypoint.sh"]
CMD ["apache2-foreground"]
