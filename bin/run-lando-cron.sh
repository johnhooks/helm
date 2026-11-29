#!/usr/bin/env bash
set -euo pipefail

# Cron starts with a minimal environment rather than Lando's service variables.
export PHP_MEMORY_LIMIT="${PHP_MEMORY_LIMIT:-1G}"
export XDEBUG_MODE="${XDEBUG_MODE:-off}"
export HELM_LOG_DIR=/var/log/helm
export HELM_LOG_LEVEL=debug
export HELM_LOG_BUFFER_SIZE=200

if [ ! -f /app/wp-config.php ]; then
  exit 0
fi

date -u '+[%Y-%m-%dT%H:%M:%SZ] Running scheduled WordPress and Helm work'
wp cron event run --due-now --path=/app
# Run the queue directly too, independent of its WP-Cron trigger's due time.
wp action-scheduler run --batches=1 --path=/app
