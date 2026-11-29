#!/usr/bin/env bash
set -euo pipefail

# Lando also invokes this on the first boot, before build dependencies exist.
if ! command -v cron >/dev/null 2>&1; then
  exit 0
fi

install -d -o www-data -g www-data /var/log/helm
touch /var/log/helm/cron.log
chown www-data:www-data /var/log/helm/cron.log
chmod 600 /var/log/helm/cron.log

cat > /etc/cron.d/helm <<'CRON'
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
MAILTO=""

* * * * * www-data /usr/bin/flock -n /tmp/helm-cron.lock /app/wp-content/plugins/helm/bin/run-lando-cron.sh >> /var/log/helm/cron.log 2>&1
CRON
chmod 644 /etc/cron.d/helm
service cron start
