#!/usr/bin/env bash
# Regenerate the minified theme assets. Source files remain the editable truth.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT/wordpress/astra-child"

JS_FILES=(
  ask-mirror-talk
  ask-mirror-talk-premium
  analytics-addon
  mirror-talk-site
  listen-connect
  intelligence
)

CSS_FILES=(
  ask-mirror-talk
  mirror-talk-site
  ask-mirror-talk-premium
  ask-mirror-talk-redesign
  ask-mirror-talk-enhanced
)

for name in "${JS_FILES[@]}"; do
  echo "Minifying ${name}.js"
  npx --yes terser "${name}.js" -c -m -o "${name}.min.js"
done

for name in "${CSS_FILES[@]}"; do
  echo "Minifying ${name}.css"
  npx --yes -p csso-cli csso "${name}.css" -o "${name}.min.css"
done

echo "Theme assets rebuilt."
