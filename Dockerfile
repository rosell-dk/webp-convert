FROM php:8.4-cli

# System dependencies til image processing + composer tools
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    pkg-config \
    libonig-dev \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libzip-dev \
    libwebp-dev \
    libvips-dev \
    libmagickwand-dev \
    imagemagick \
    graphicsmagick \
    ffmpeg \
 && rm -rf /var/lib/apt/lists/*

# PHP extensions (matcher din CI så tæt som muligt)
RUN docker-php-ext-configure gd \
    --with-freetype \
    --with-jpeg \
    --with-webp \
 && docker-php-ext-install \
    gd \
    exif \
    mbstring \
    fileinfo \
    zip

# Imagick (fra PECL)
RUN pecl install imagick \
 && docker-php-ext-enable imagick

# Vips (fra PECL) - the old C extension API used by the Vips converter
# (deprecated upstream in favour of FFI, but still builds and works)
RUN pecl install vips \
 && docker-php-ext-enable vips

# Composer (direkte i image)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app