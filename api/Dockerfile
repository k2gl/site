# The tools API: a FrankenPHP container running the k2gl packages themselves.
# Dependencies resolve in the composer image (it has zip/unzip; the vendor tree
# is pure PHP, so it ports over cleanly); the runtime ships no extra extensions —
# everything the packages need (openssl, sodium, hash, json) is in the base.
FROM composer:2@sha256:d301f89c4b4af25be5c735b80cac42e3caaa06c638006b10fa81ab39c4d92646 AS deps

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --ignore-platform-reqs

FROM dunglas/frankenphp:1-php8.5@sha256:b4d48156eddb8f24b56b27f19d046745d2b27c7a576f2d762c31d02937361e93

RUN php -m | grep -qi openssl && php -m | grep -qi sodium && php -m | grep -qi zlib

WORKDIR /app
COPY --from=deps /app/vendor vendor/
COPY bin/ bin/
COPY public/ public/
COPY src/ src/
COPY resources/ resources/
COPY Caddyfile /etc/frankenphp/Caddyfile
