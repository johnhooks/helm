#!/usr/bin/env bash
set -euo pipefail

SITE_URL="https://helm.lndo.site"
SITE_TITLE="Helm"
ADMIN_USER="admin"
ADMIN_PASS="password"
ADMIN_EMAIL="admin@lndo.site"
WP_DIR="/app"
WP_VERSION="7.2"
PLUGIN_DIR="/app/wp-content/plugins/helm"

# An existing installation may already load Helm during WP-CLI startup.
# Refresh both autoloaders before booting WordPress after a dependency change.
(
  cd "$PLUGIN_DIR"
  stamp=vendor/.helm-dependencies
  if [[ ! -f vendor/autoload.php || ! -f vendor/vendor-prefixed/autoload.php ]] ||
     ! sha256sum --check --status "$stamp" 2>/dev/null; then
    composer install --no-interaction
    composer strauss
    sha256sum composer.json composer.lock > "$stamp"
  fi
)

# ------------------------------------------------------------------
# Download WordPress if not present
# ------------------------------------------------------------------
if [ ! -f "$WP_DIR/wp-includes/version.php" ]; then
  echo "Downloading WordPress $WP_VERSION..."
  wp core download --path="$WP_DIR" --version="$WP_VERSION" --skip-content
fi

# ------------------------------------------------------------------
# Create wp-config.php if missing
# ------------------------------------------------------------------
if [ ! -f "$WP_DIR/wp-config.php" ]; then
  echo "Creating wp-config.php..."
  wp config create \
    --path="$WP_DIR" \
    --dbname=wordpress \
    --dbuser=wordpress \
    --dbpass=wordpress \
    --dbhost=database \
    --skip-check

  wp config set WP_DEBUG true --raw --path="$WP_DIR"
  wp config set WP_DEBUG_LOG true --raw --path="$WP_DIR"
  wp config set WP_DEBUG_DISPLAY true --raw --path="$WP_DIR"
  wp config set SCRIPT_DEBUG true --raw --path="$WP_DIR"
  wp config set WP_ENVIRONMENT_TYPE 'local' --path="$WP_DIR"
fi

# Real cron in the appserver replaces page-load WP-Cron triggering.
wp config set DISABLE_WP_CRON true --raw --path="$WP_DIR"
# Keep the local bridge available when cron runs overdue WordPress jobs.
wp config set AUTOMATIC_UPDATER_DISABLED true --raw --path="$WP_DIR"

# ------------------------------------------------------------------
# Install WordPress if not already installed
# ------------------------------------------------------------------
if ! wp core is-installed --path="$WP_DIR" 2>/dev/null; then
  echo "Installing WordPress..."
  wp core install \
    --path="$WP_DIR" \
    --url="$SITE_URL" \
    --title="$SITE_TITLE" \
    --admin_user="$ADMIN_USER" \
    --admin_password="$ADMIN_PASS" \
    --admin_email="$ADMIN_EMAIL" \
    --skip-email
fi

# ------------------------------------------------------------------
# Install a theme (--skip-content removes defaults)
# ------------------------------------------------------------------
if ! wp theme is-installed twentytwentyfive --path="$WP_DIR" 2>/dev/null; then
  echo "Installing theme..."
  wp theme install twentytwentyfive --activate --path="$WP_DIR"
fi

# ------------------------------------------------------------------
# Activate the plugin
# ------------------------------------------------------------------
if ! wp plugin is-active helm --path="$WP_DIR" 2>/dev/null; then
  echo "Activating Helm plugin..."
  wp plugin activate helm --path="$WP_DIR"
fi

# ------------------------------------------------------------------
# Ensure database tables exist (idempotent via dbDelta)
# ------------------------------------------------------------------
echo "Ensuring Helm database tables..."
wp helm db migrate --path="$WP_DIR"

# ------------------------------------------------------------------
# Set up log directory
# ------------------------------------------------------------------
if [ ! -d /var/log/helm ]; then
  echo "Creating log directory..."
  mkdir -p /var/log/helm
fi

echo "Helm development environment ready."
echo "Visit: $SITE_URL/wp-admin"
echo "Login: $ADMIN_USER / $ADMIN_PASS"
