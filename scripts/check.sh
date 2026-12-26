#!/data/data/com.termux/files/usr/bin/bash
set -e

if command -v php >/dev/null 2>&1; then
  find app_core public_html -name "*.php" -print0 | xargs -0 -n1 php -l
  echo "OK: Semua file PHP valid."
fi

if command -v node >/dev/null 2>&1; then
  node --check public_html/assets/app.js
  node --check public_html/sw.js
  echo "OK: Sintaks JavaScript valid."
fi

if grep -Eq '([^0-9a-zA-Z,(]|^)1fr' public_html/assets/style.css; then
  echo "GAGAL: Ditemukan bare 1fr pada style.css"
  exit 1
fi

if grep -Eq 'content-visibility:\s*auto' public_html/assets/style.css; then
  echo "GAGAL: Ditemukan content-visibility: auto pada style.css"
  exit 1
fi

if grep -RqiE 'googletagmanager\.com|gtag\(|fbevents\.js' app_core public_html; then
  echo "GAGAL: Ditemukan pelacak pihak ketiga"
  exit 1
fi

if [ -f "app_core/config.local.php" ]; then
  if git ls-files --error-unmatch app_core/config.local.php >/dev/null 2>&1; then
    echo "PERINGATAN: app_core/config.local.php terlacak Git!"
    exit 1
  fi
fi

echo "OK: Seluruh pemeriksaan DEDS 1.0, sintaks, dan keamanan lulus."
