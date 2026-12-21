#!/bin/sh
# Static analysis of Paywarr (PHPStan with Larastan) inside Paymenter's image,
# so Paymenter's and Laravel's classes are known. Run from the repository:
#   v="$(sed -n 's/^ARG PAYMENTER_VERSION=//p' docker/Dockerfile)"
#   base="$(bash tools/paymenter-build-ref.sh "$v" paymenter-compat.json paymenter-candidate.json dev)"
#   docker run --rm -v "$PWD:/src:ro" --entrypoint sh "$base" /src/tools/phpstan.sh
# To regenerate explicitly reviewed baseline entries, use a writable mount and add --generate-baseline.
set -eu
cd /app
rm -rf extensions/Servers/Wizarr
cp -r /src/extensions/Servers/Paywarr extensions/Servers/Wizarr
mv extensions/Servers/Wizarr/Paywarr.php extensions/Servers/Wizarr/Wizarr.php
cp -r /src/extensions/Others/PaywarrThemeStudio extensions/Others/
export COMPOSER_ALLOW_SUPERUSER=1
# With the image's own security updates: the newest symfony/http-kernel refuses Paymenter 1.6's locked symfony/serializer.
packages="larastan/larastan $(grep -v '^#' /src/docker/php-security-updates.txt | xargs)"
composer require --no-update --no-interaction 'larastan/larastan:^3.0' >/dev/null 2>&1
composer update $packages --with-all-dependencies --no-dev --no-interaction --no-progress --no-scripts >/dev/null 2>&1 \
  || composer update $packages --with-all-dependencies --no-dev --no-interaction --no-progress --no-scripts
# Larastan boots the application: a throwaway key and an in-memory database.
export APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array
exec vendor/bin/phpstan analyse --no-progress --memory-limit=2G -c /src/phpstan.neon "$@"
