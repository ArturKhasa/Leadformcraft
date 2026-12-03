FROM php:8.4-fpm

RUN apt-get update && apt-get install -y \
      apt-utils \
      libpq-dev \
      libzip-dev \
      supervisor \
      zip unzip \
      git && \
      apt-get install -y libxml2-dev && docker-php-ext-install soap &&\
      docker-php-ext-install pdo_pgsql pdo pdo_pgsql pgsql zip exif pcntl calendar && \
      docker-php-ext-configure pgsql && \
      docker-php-ext-install bcmath && \
      docker-php-ext-install zip && \
      docker-php-ext-install sockets && \
      apt-get clean && \
      rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

RUN apt-get update && apt-get install -y \
		libfreetype-dev \
		libjpeg62-turbo-dev \
		libpng-dev \
	&& docker-php-ext-configure gd --with-freetype --with-jpeg \
	&& docker-php-ext-install -j$(nproc) gd

RUN docker-php-ext-install bcmath
RUN apt-get update && apt-get install -y \
    libicu-dev \
    && docker-php-ext-install intl

COPY ./_docker/app/php.ini /usr/local/etc/php/conf.d/php.ini
COPY ./_docker/supervisor/supervisord.conf /etc/supervisor

RUN curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
RUN apt-get install -y nodejs

RUN apt-get install -y tzdata
ENV TZ=Europe/Moscow

RUN pecl install redis \
       && docker-php-ext-enable redis
# Install composer
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN curl -sS https://getcomposer.org/installer | php -- \
    --filename=composer \
    --install-dir=/usr/local/bin


WORKDIR /var/www

CMD ["/usr/bin/supervisord",  "-c",  "/etc/supervisor/supervisord.conf"]
USER root
