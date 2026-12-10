#!/bin/bash
#
# bin/wp-org-publish.sh — End-to-end publish workflow for Statute SEO releases
# to the WordPress.org plugin repository.
#
# Run via: npm run wporg:publish        (uses Stable tag from readme.txt)
#          npm run wporg:publish -- 1.0.0    (explicit version override)
#
# Production composer dependencies are NOT tracked in git; they are built fresh
# INTO the SVN trunk/ stage at publish time (from composer.json + composer.lock),
# exactly like bin/release.sh builds them into the zip stage. The working tree is
# never mutated and nothing is committed to git — the wp.org payload is assembled
# entirely in /tmp.
#
# Pipeline:
#   1. Resolve + validate version, assets, working tree.
#   2. Refresh build artifacts (npm run build).
#   3. Check out / refresh the wp.org SVN working copy at /tmp/<slug>.
#   4. git archive HEAD -> /tmp/<slug>-clean, then overlay the freshly built
#      assets/dist/, build the .pot and the .mo and script translation JSON
#      of every committed languages/*.po INTO the stage (translate.wordpress.org
#      language packs cannot hold the built scripts' strings, so translations
#      ship with the plugin), and composer install --no-dev INTO the stage to
#      produce a pristine production vendor/. rsync the stage into trunk/.
#      Sync .wordpress.org/ into assets/ (if present), except the src/ sources.
#   5. svn cp trunk -> tags/<version>, then svn rm the readable sources and
#      build-time-only files from the tag (bin/release-strip-paths.sh: assets/js,
#      assets/css, package*.json, the vite configs, dist/*.map). Trunk keeps them
#      as the published source code, so trunk and the tag always differ.
#   6. Print `svn status` and the exact `svn ci` command. STOPS HERE — you run
#      `svn commit` so the wp.org credential prompt is interactive.
#
# Requires: bash 4+, git, svn (>= 1.7), rsync, npm, composer, and a WP-CLI
# binary (wpp / wp / vendor/bin/wp — searched in that order).
#

set -e

SLUG="statute-seo"
SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" &> /dev/null && pwd )"
GITPATH="$( cd "$SCRIPT_DIR/.." &> /dev/null && pwd )"
ASSETS_DIR=".wordpress.org"
SVN_URL="https://plugins.svn.wordpress.org/${SLUG}/"
SVN_DIR="/tmp/${SLUG}"
TMP_DIR="/tmp/${SLUG}-clean"

# Default wp.org committer username. Override with `WP_ORG_USERNAME=other npm run wporg:publish`.
WP_ORG_USERNAME="${WP_ORG_USERNAME:-mahlamusa}"

# Files / directories that ship in trunk/ but are stripped from tags/<version>/,
# shared with bin/release.sh so the tag and the release zip hold the same files.
# shellcheck source=bin/release-strip-paths.sh
source "$SCRIPT_DIR/release-strip-paths.sh"

# Allowed-dirty paths in `git status --porcelain` output. The build steps below
# regenerate assets/dist/, and vendor/ is untracked, so those are
# tolerated. Anything else is an unrelated change the user must commit or stash.
DIRTY_ALLOW_REGEX="^.. (vendor/|assets/dist/)"

# ---------------------------------------------------------------------------
# 1. Resolve version.
# ---------------------------------------------------------------------------
if [[ -n "${1:-}" ]]; then
    VERSION="$1"
elif [[ -f "$GITPATH/readme.txt" ]]; then
    VERSION="$( grep "^Stable tag:" "$GITPATH/readme.txt" | awk '{print $NF}' | tr -d '\r' )"
else
    # Fall back to package.json version when readme.txt doesn't exist yet.
    VERSION="$( node -p "require('$GITPATH/package.json').version" )"
fi

if [[ -z "$VERSION" ]]; then
    echo "ERROR: version not provided and could not be resolved from readme.txt or package.json" >&2
    exit 1
fi

echo "==> Slug:     $SLUG"
echo "==> Version:  $VERSION"
echo "==> Repo:     $GITPATH"
echo "==> SVN URL:  $SVN_URL"
echo "==> SVN WC:   $SVN_DIR"

# ---------------------------------------------------------------------------
# 2. Sanity checks.
# ---------------------------------------------------------------------------
if [[ ! -d "$GITPATH/$ASSETS_DIR" ]]; then
    echo "WARNING: wp.org assets directory not found at $GITPATH/$ASSETS_DIR"
    echo "         Skipping assets/ sync. Create $ASSETS_DIR/ with banners,"
    echo "         icons, and screenshots before your first wp.org release."
    SKIP_ASSETS=1
else
    SKIP_ASSETS=0
fi

if ! grep -q "^ \* Version: *${VERSION}\$" "$GITPATH/statute-seo.php"; then
    echo "ERROR: statute-seo.php Plugin Header Version: line does not match ${VERSION}" >&2
    echo "       Update it (and STATUTE_SEO_VERSION below it) before re-running." >&2
    exit 1
fi

# Refuse to proceed if the working tree has changes outside the regenerated
# build artifacts. Nothing here is committed, but an unexpected change signals
# the tree isn't in a clean release state.
UNRELATED_DIRTY="$( git -C "$GITPATH" status --porcelain | { grep -vE "$DIRTY_ALLOW_REGEX" || true; } )"
if [[ -n "$UNRELATED_DIRTY" ]]; then
    echo "ERROR: working tree has changes outside vendor/ and assets/dist/:" >&2
    echo "$UNRELATED_DIRTY" >&2
    echo "" >&2
    echo "Commit, stash, or revert them, then re-run." >&2
    exit 1
fi

# ---------------------------------------------------------------------------
# 3. Pick a WP-CLI binary for the translation file steps.
# ---------------------------------------------------------------------------
if command -v wpp > /dev/null 2>&1; then
    POT_CMD="wpp"
elif command -v wp > /dev/null 2>&1; then
    POT_CMD="wp"
elif [[ -x "$GITPATH/vendor/bin/wp" ]]; then
    POT_CMD="$GITPATH/vendor/bin/wp"
else
    echo "ERROR: WP-CLI not found (need 'wpp', 'wp', or vendor/bin/wp)." >&2
    exit 1
fi
echo "==> WP-CLI:   $POT_CMD"

# ---------------------------------------------------------------------------
# 4. Refresh build artifacts in the working tree (assets/dist/). These
#    are overlaid into the stage below; they are NOT committed.
# ---------------------------------------------------------------------------
echo "==> Building frontend (vite)..."
( cd "$GITPATH" && npm run build )

# ---------------------------------------------------------------------------
# 5. Set up the SVN working copy. --depth immediates keeps the checkout cheap;
#    we expand only the directories we touch.
# ---------------------------------------------------------------------------
echo "==> Setting up SVN working copy..."
if [[ -d "$SVN_DIR/.svn" ]]; then
    echo "    reusing existing working copy"
    svn cleanup "$SVN_DIR" || true
    svn revert -R "$SVN_DIR" > /dev/null 2>&1 || true
else
    echo "    fresh checkout (--depth immediates)"
    svn checkout --depth immediates "$SVN_URL" "$SVN_DIR"
fi
cd "$SVN_DIR"
svn update --set-depth infinity assets || true
svn update --set-depth infinity trunk
svn update --depth immediates tags

if [[ -d "$SVN_DIR/tags/$VERSION" ]]; then
    echo "ERROR: tags/$VERSION already exists in $SVN_URL." >&2
    echo "       wp.org release tags are immutable. Bump the version" >&2
    echo "       (readme.txt 'Stable tag:' + statute-seo.php header)" >&2
    echo "       and re-run." >&2
    exit 1
fi

# ---------------------------------------------------------------------------
# 6. Assemble the trunk payload in a clean staging dir:
#    git archive (source) + freshly built assets/dist/ and translation files + a production
#    vendor/ installed from composer.json + composer.lock. `.gitattributes`
#    export-ignore drops dev-only paths from the archive; we add back exactly
#    what ships.
# ---------------------------------------------------------------------------
echo "==> Exporting git HEAD to $TMP_DIR/ ..."
rm -rf "$TMP_DIR"
mkdir -p "$TMP_DIR"
git -C "$GITPATH" archive HEAD | tar x --directory="$TMP_DIR"

echo "==> Overlaying freshly built assets/dist/..."
rm -rf "$TMP_DIR/assets/dist"
mkdir -p "$TMP_DIR/assets"
cp -R "$GITPATH/assets/dist" "$TMP_DIR/assets/dist"

echo "==> Building translation files into the stage..."
# bin/i18n.mjs is the only extractor that reads .vue strings, and the script
# translation JSON maps its sources from that .pot.
mkdir -p "$TMP_DIR/languages"
( cd "$GITPATH" && STATUTE_WP_CLI="$POT_CMD" STATUTE_I18N_LANGUAGES="$TMP_DIR/languages" npm run i18n:pot )
( cd "$GITPATH" && STATUTE_WP_CLI="$POT_CMD" STATUTE_I18N_LANGUAGES="$TMP_DIR/languages" npm run i18n:json )
( cd "$GITPATH" && STATUTE_WP_CLI="$POT_CMD" STATUTE_I18N_LANGUAGES="$TMP_DIR/languages" npm run i18n:mo )

echo "==> Installing production composer dependencies into the stage..."
# vendor/ is not tracked and wp.org does not run composer, so the production
# autoloader must ship in trunk/ and the tag. Build it fresh from composer.json +
# composer.lock with --no-dev: a clean target dir guarantees production-only deps
# (no chance of dev packages leaking in) and never touches the working tree.
cp "$GITPATH/composer.json" "$GITPATH/composer.lock" "$TMP_DIR/"
composer install --no-dev --optimize-autoloader --no-scripts --working-dir="$TMP_DIR" --quiet

echo "==> Writing minimal production composer.json..."
# Plugin Check flags vendor/ shipped without a composer.json
# (missing_composer_json_file). Replace the full manifest with a runtime-only one
# and drop the lock so no dev dependencies or tooling references ship.
cat > "$TMP_DIR/composer.json" <<EOF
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
rm -f "$TMP_DIR/composer.lock"

# ---------------------------------------------------------------------------
# 7. Sync trunk/ and assets/. rsync -rc uses content checksums (not just mtime)
#    for accurate change detection; --delete catches removals so svn status
#    reports them as missing (!), which we convert to svn rm.
# ---------------------------------------------------------------------------
echo "==> Syncing trunk/ from $TMP_DIR/ ..."
rsync -rc "$TMP_DIR/" "$SVN_DIR/trunk/" --delete

if [[ "$SKIP_ASSETS" -eq 0 ]]; then
    echo "==> Syncing assets/ from $ASSETS_DIR/ ..."
    # src/ holds the banner and icon sources; only the rendered files go to SVN.
    rsync -rc --exclude=src/ "$GITPATH/$ASSETS_DIR/" "$SVN_DIR/assets/" --delete
fi

# ---------------------------------------------------------------------------
# 8. Reconcile add/rm with SVN.
# ---------------------------------------------------------------------------
echo "==> Reconciling svn add/rm..."
cd "$SVN_DIR"
svn add . --force > /dev/null
MISSING="$( svn status | { grep '^!' || true; } | awk '{ $1=""; sub(/^ +/, ""); print }' )"
if [[ -n "$MISSING" ]]; then
    while IFS= read -r path; do
        [[ -n "$path" ]] && svn rm "$path" > /dev/null
    done <<< "$MISSING"
fi

# ---------------------------------------------------------------------------
# 9. Create tags/<version> as a working-copy copy of trunk, then strip the
#    build-time-only paths and sourcemaps. The svn cp + svn rm operations bundle
#    into the same revision as the trunk update at commit time, so the tag is
#    "born slim" — readers never see the stripped files in any revision.
# ---------------------------------------------------------------------------
echo "==> Creating tags/$VERSION as a copy of trunk/..."
svn cp "$SVN_DIR/trunk" "$SVN_DIR/tags/$VERSION"

# `svn cp trunk tags/$VERSION` copies trunk's working-copy state, which still
# carries the uncommitted local modifications from the rsync sync above. The
# copied tag files therefore show as locally modified, and a plain `svn rm`
# aborts with E195006 ("local modifications may be lost"). Since the whole point
# is to delete these build-time-only files from the tag, --force is correct.
echo "==> Slimming tags/$VERSION/ (removing build configs + sourcemaps)..."
TAG_DIR="$SVN_DIR/tags/$VERSION"
for p in "${RELEASE_STRIP_PATHS[@]}"; do
    if [[ -e "$TAG_DIR/$p" ]]; then
        svn rm --force "$TAG_DIR/$p" > /dev/null
    fi
done
if [[ -d "$TAG_DIR/assets/dist" ]]; then
    for pattern in "${RELEASE_STRIP_SOURCEMAP_PATTERNS[@]}"; do
        while IFS= read -r mp; do
            [[ -n "$mp" ]] && svn rm --force "$mp" > /dev/null
        done < <( find "$TAG_DIR/assets/dist" -name "$pattern" )
    done
fi

# ---------------------------------------------------------------------------
# 10. Summary + commit instructions.
# ---------------------------------------------------------------------------
echo ""
echo "==> Pending SVN changes (review before commit):"
echo "------------------------------------------------------------"
svn status
echo "------------------------------------------------------------"
echo ""
echo "NEXT STEPS:"
echo ""
echo "    cd \"$SVN_DIR\""
echo "    svn ci -m \"Release $VERSION\" --username $WP_ORG_USERNAME"
echo ""
echo "    SVN will prompt for your wp.org password."
echo "    After commit, allow ~15 minutes for wp.org to refresh."
echo ""
echo "==> Working copy ready at $SVN_DIR"
