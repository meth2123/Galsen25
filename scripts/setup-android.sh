#!/usr/bin/env bash
# Prépare le projet Android : dépendances, projet natif, google-services.json, lien profond.
set -euo pipefail
cd "$(dirname "$0")/.."

if [ ! -d node_modules ]; then
  npm install @capacitor/core @capacitor/app @capacitor/browser @capacitor-firebase/messaging firebase
  npm install -D @capacitor/cli @capacitor/android @capacitor/ios typescript
fi

[ -d android ] || npx cap add android

if [ -n "${GOOGLE_SERVICES_JSON_BASE64:-}" ]; then
  echo "$GOOGLE_SERVICES_JSON_BASE64" | base64 -d > android/app/google-services.json
elif [ -f google-services.json ]; then
  cp google-services.json android/app/google-services.json
else
  echo "ATTENTION : google-services.json absent. L'application se construit mais SANS notifications natives."
fi

node scripts/patch-android.mjs
npx cap sync android
echo "Projet Android prêt dans mobile/android"
