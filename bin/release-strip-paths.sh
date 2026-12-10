#!/usr/bin/env bash
#
# What a Statute SEO release leaves out. Sourced by bin/release.sh (the release
# zip) and bin/wp-org-publish.sh (the wp.org SVN tag), so both ship the same
# plugin. The readable sources, build configuration and source maps are
# published in the SVN trunk only.

# Paths, relative to the plugin folder, removed from a release.
RELEASE_STRIP_PATHS=(
    "assets/js"
    "assets/css"
    "package.json"
    "package-lock.json"
    "vite.config.js"
    "vite.licensio-kb.config.js"
)

# Source map patterns removed from assets/dist/ in a release.
RELEASE_STRIP_SOURCEMAP_PATTERNS=( "*.js.map" "*.css.map" )
