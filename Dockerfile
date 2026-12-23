FROM php:8.4-fpm

ENV TZ=UTC

# Install system dependencies
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    zip \
    unzip \
    nodejs \
    npm \
    default-mysql-client \
    python3 \
    python3-venv \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip opcache

# Copy custom PHP configuration (OPcache, memory/upload limits, expose_php=Off)
COPY docker/php/custom.ini /usr/local/etc/php/conf.d/99-custom.ini

# Get latest Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy existing application directory contents
COPY . /var/www/html

# Ensure proper permissions
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 775 /var/www/html/storage \
    && chmod -R 775 /var/www/html/bootstrap/cache

# Install dependencies
ENV COMPOSER_ALLOW_SUPERUSER=1
ENV COMPOSER_MEMORY_LIMIT=-1
RUN composer install --no-interaction --optimize-autoloader --no-dev

# Install NPM dependencies and build assets
RUN npm install && npm run build

# Create backup of public folder for volume sync
RUN cp -rp public /opt/public_backup

# Install Python dependencies in an isolated virtualenv (PEP 668 safe)
RUN python3 -m venv /opt/venv \
    && /opt/venv/bin/pip install --no-cache-dir pandas openpyxl xlrd mysql-connector-python dbfread tqdm pyxlsb
ENV PATH="/opt/venv/bin:$PATH"

EXPOSE 9000
CMD ["php-fpm"]
