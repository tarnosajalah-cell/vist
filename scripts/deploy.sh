#!/data/data/com.termux/files/usr/bin/bash
set -e

MSG="${1:-update hunian}"

bash scripts/check.sh
git add -A
if git diff --cached --quiet; then
  echo "Tidak ada perubahan baru untuk dikirim."
  exit 0
fi
git commit -m "$MSG"
git push origin main
echo "Selesai! Perubahan sudah terkirim ke GitHub dan siap dideploy ke cPanel."
