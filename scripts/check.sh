#!/data/data/com.termux/files/usr/bin/bash
set -e

if command -v php >/dev/null 2>&1; then
  find app_core public_html -name "*.php" -print0 | xargs -0 -n1 php -l
  echo "OK: Semua file PHP valid."
else
  echo "Info: PHP belum terpasang di Termux (opsional: pkg install php)."
fi

if [ -f "app_core/config.local.php" ]; then
  if git ls-files --error-unmatch app_core/config.local.php >/dev/null 2>&1; then
    echo "PERINGATAN: app_core/config.local.php terlacak Git! Jalankan: git rm --cached app_core/config.local.php"
    exit 1
  fi
fi

echo "OK: Pemeriksaan sebelum push selesai."
