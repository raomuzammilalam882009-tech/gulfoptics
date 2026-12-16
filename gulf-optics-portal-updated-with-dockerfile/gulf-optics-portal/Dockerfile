FROM php:8.4-apache

# Install the PDO MySQL driver required by the portal
RUN docker-php-ext-install pdo pdo_mysql

# Copy the application into Apache's web root
COPY . /var/www/html/

# Allow the web server to access application files
RUN chown -R www-data:www-data /var/www/html

EXPOSE 80
