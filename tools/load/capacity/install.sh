#!/usr/bin/env bash
# PHP 8.4 (CLI and FPM, the extensions production runs) and Apache on the runner (issue #191).
set -euo pipefail

grep -E '^(PRETTY_NAME|VERSION_CODENAME)=' /etc/os-release
sudo add-apt-repository -y ppa:ondrej/php
sudo apt-get update
apt-cache policy php8.4-cli | head -5
sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -qq --no-install-recommends \
  php8.4-cli php8.4-fpm php8.4-common php8.4-mysql php8.4-redis php8.4-mbstring php8.4-intl \
  php8.4-gd php8.4-xml php8.4-curl php8.4-zip php8.4-bcmath php8.4-opcache apache2 > /dev/null
sudo update-alternatives --set php /usr/bin/php8.4
sudo systemctl stop nginx apache2 php8.4-fpm 2> /dev/null || true
php -v | head -1
apache2 -v | head -1
