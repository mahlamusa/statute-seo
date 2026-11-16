#!/usr/bin/env bash
# Copy the @fontsource WOFF2 subsets needed by the Statute SEO design system
# into assets/fonts/. Run after `npm install` if @fontsource versions changed.
set -euo pipefail
cd "$(dirname "$0")/.."

mkdir -p assets/fonts

cp node_modules/@fontsource/playfair-display/files/playfair-display-latin-500-normal.woff2 assets/fonts/playfair-display-500.woff2
cp node_modules/@fontsource/playfair-display/files/playfair-display-latin-500-italic.woff2 assets/fonts/playfair-display-500-italic.woff2
cp node_modules/@fontsource/playfair-display/files/playfair-display-latin-600-normal.woff2 assets/fonts/playfair-display-600.woff2
cp node_modules/@fontsource/playfair-display/files/playfair-display-latin-700-normal.woff2 assets/fonts/playfair-display-700.woff2
cp node_modules/@fontsource/inter/files/inter-latin-400-normal.woff2 assets/fonts/inter-400.woff2
cp node_modules/@fontsource/inter/files/inter-latin-500-normal.woff2 assets/fonts/inter-500.woff2
cp node_modules/@fontsource/inter/files/inter-latin-600-normal.woff2 assets/fonts/inter-600.woff2
cp node_modules/@fontsource/inter/files/inter-latin-700-normal.woff2 assets/fonts/inter-700.woff2
cp node_modules/@fontsource/jetbrains-mono/files/jetbrains-mono-latin-400-normal.woff2 assets/fonts/jetbrains-mono-400.woff2
cp node_modules/@fontsource/jetbrains-mono/files/jetbrains-mono-latin-500-normal.woff2 assets/fonts/jetbrains-mono-500.woff2
cp node_modules/@fontsource/jetbrains-mono/files/jetbrains-mono-latin-600-normal.woff2 assets/fonts/jetbrains-mono-600.woff2

# The SIL Open Font License must travel with the font files.
for family in inter jetbrains-mono playfair-display; do
    cp "node_modules/@fontsource/${family}/LICENSE" "assets/fonts/OFL-${family}.txt"
done

echo "Copied 11 WOFF2 subsets and their licences into assets/fonts/"
ls -1 assets/fonts/
