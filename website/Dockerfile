
FROM php:8.2-apache

RUN docker-php-ext-install mysqli pdo_mysql

RUN a2enmod rewrite

WORKDIR /var/www/html

COPY --chown=www-data:www-data . /var/www/html/

EXPOSE 80
