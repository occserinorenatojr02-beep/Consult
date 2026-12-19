FROM node:20 AS build
WORKDIR /app/frontend
COPY frontend/package*.json ./
RUN npm install
COPY frontend/ ./


# Kinahanglan dinhi (build stage), sa wala pa ang npm run build
ARG VITE_PORTAL
ENV VITE_PORTAL=$VITE_PORTAL

RUN npm run build

FROM php:8.2-apache
RUN docker-php-ext-install mysqli pdo pdo_mysql
RUN a2enmod rewrite
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf
RUN echo "UseCanonicalName Off" >> /etc/apache2/apache2.conf

COPY . /var/www/html/
COPY --from=build /app/frontend/dist/ /var/www/html/
RUN rm -f /var/www/html/index.php

CMD sed -i "s/80/${PORT:-80}/g" /etc/apache2/ports.conf /etc/apache2/sites-enabled/000-default.conf && apache2-foreground