#!/usr/bin/env bash
#
# Build a distributable Statute SEO release zip.
#
# Production composer dependencies are NOT tracked in git. They are built fresh
# INTO the staging copy at package time, so the working tree is never mutated
# (your dev dependencies stay intact) and dev packages can never leak into the
# release. Steps:
#   1. Vite production build -> assets/dist/.
#   2. Stage git-tracked, non-export-ignored files (git archive HEAD).
#   3. Overlay the freshly built assets/dist/.
#   4. Build the .pot (Vue strings included), and the script translation JSON
#      and .mo of every committed languages/*.po, into the stage, leaving the
#      working tree's languages/ untouched.
#   5. composer install --no-dev INTO the stage (from composer.json + lock),
#      producing a pristine production vendor/ with an optimized autoloader.
#   6. Replace the staged composer.json with a minimal runtime manifest and
#      drop composer.lock.
#   7. Leave out the readable sources, build configuration and source maps
#      (bin/release-strip-paths.sh), as the wp.org SVN tag does.
#   8. Zip the stage into releases/statute-seo-<version>.zip.

set -euo pipefail

SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" &> /dev/null && pwd )"
ROOT="$( cd "$SCRIPT_DIR/.." &> /dev/null && pwd )"
SLUG="statute-seo"
STAGING="$ROOT/.release"
STAGE_DIR="$STAGING/$SLUG"

cd "$ROOT"

VERSION=$(node -p "require('./package.json').version")
ZIP="$ROOT/releases/${SLUG}-${VERSION}.zip"

cleanup() {
    [[ -d "$STAGING" ]] && rm -rf "$STAGING"
}
trap cleanup EXIT

echo "==> Building frontend (vite)..."
npm run build

# Try the LocalWP wrapper first (so this works inside ~/Local Sites/), then the
# global wp-cli, then a vendor/bin/wp if the project pulls one in.
if command -v wpp > /dev/null 2>&1; then
    POT_CMD="wpp"
elif command -v wp > /dev/null 2>&1; then
    POT_CMD="wp"
elif [[ -x "$ROOT/vendor/bin/wp" ]]; then
    POT_CMD="$ROOT/vendor/bin/wp"
else
    echo "ERROR: Neither 'wpp', 'wp', nor 'vendor/bin/wp' is available — install WP-CLI before running release." >&2
    exit 1
fi

echo "==> Staging release files..."
rm -rf "$STAGING"
mkdir -p "$STAGE_DIR"
git archive --format=tar HEAD | tar -x -C "$STAGE_DIR"

echo "==> Overlaying freshly built assets/dist/..."
# assets/dist/ is gitignored, so git archive won't include it; copy the freshly
# built one into the stage.
rm -rf "$STAGE_DIR/assets/dist"
mkdir -p "$STAGE_DIR/assets"
cp -R "$ROOT/assets/dist" "$STAGE_DIR/assets/dist"

echo "==> Building translation files into the stage..."
# bin/i18n.mjs is the only extractor that reads .vue strings. Point it at the
# staged languages/ so a release never rewrites the committed .pot.
mkdir -p "$STAGE_DIR/languages"
STATUTE_WP_CLI="$POT_CMD" STATUTE_I18N_LANGUAGES="$STAGE_DIR/languages" npm run i18n:pot
STATUTE_WP_CLI="$POT_CMD" STATUTE_I18N_LANGUAGES="$STAGE_DIR/languages" npm run i18n:json
STATUTE_WP_CLI="$POT_CMD" STATUTE_I18N_LANGUAGES="$STAGE_DIR/languages" npm run i18n:mo

echo "==> Installing production composer dependencies into the stage..."
# vendor/ is not tracked; build it fresh INSIDE the stage from composer.json +
# composer.lock. --no-dev plus a clean target directory guarantees production-
# only dependencies with no chance of dev packages leaking in, and never touches
# the working tree (so phpcs/phpstan/phpunit keep working locally).
cp "$ROOT/composer.json" "$ROOT/composer.lock" "$STAGE_DIR/"
composer install --no-dev --optimize-autoloader --no-scripts --working-dir="$STAGE_DIR" --quiet

echo "==> Writing minimal production composer.json..."
# Plugin Check (missing_composer_json_file) flags a vendor/ shipped without a
# composer.json. Replace the full manifest with a runtime-only one and drop the
# lock so no dev dependencies, scripts, or tooling references ship.
cat > "$STAGE_DIR/composer.json" <<EOF
{
    "name": "statute-seo/plugin",
    "description": "Statute SEO — The Standard of Search. AI-powered SEO authority for WordPress.",
    "type": "wordpress-plugin",
    "license": "GPL-2.0-or-later",
    "require": {
        "php": ">=8.1",
        "woocommerce/action-scheduler": "^4.2"
    },
    "autoload": {
        "psr-4": {
            "StatuteSeo\\\\": "src/PHP/"
        }
    }
}
EOF
rm -f "$STAGE_DIR/composer.lock"

echo "==> Leaving out the readable sources, build configuration and source maps..."
# They are published in the wp.org SVN trunk; the zip holds the same files as the
# SVN release tag.
# shellcheck source=bin/release-strip-paths.sh
source "$SCRIPT_DIR/release-strip-paths.sh"
for p in "${RELEASE_STRIP_PATHS[@]}"; do
    rm -rf "${STAGE_DIR:?}/$p"
done
for pattern in "${RELEASE_STRIP_SOURCEMAP_PATTERNS[@]}"; do
    find "$STAGE_DIR/assets/dist" -name "$pattern" -delete
done

echo "==> Writing zip..."
mkdir -p "$ROOT/releases"
rm -f "$ZIP"
( cd "$STAGING" && zip -rq "$ZIP" "$SLUG" )

echo ""
echo "Created: $ZIP"
echo "Size:    $(du -h "$ZIP" | cut -f1)"
