#!/usr/bin/env bash
#
# Pembaruan Folder Kerja SPI (Langkah 6b). Dijalankan sebagai pengguna aplikasi, tanpa sudo di dalam skrip dan tanpa
# reload PHP-FPM:
#
#   sudo -u spi bash /var/www/spi-vidatra/deploy/update.sh
#
# Aplikasi masuk mode pemeliharaan selama pembaruan. Pool PHP-FPM SPI memakai opcache.validate_timestamps=1 dengan
# revalidate_freq=2, jadi kode baru terbaca paling lambat 2 detik setelah berkasnya berubah (README bagian Deploy).
# Queue worker dijalankan ulang di setiap deploy agar tidak menjalankan kode lama. Bila satu langkah gagal, aplikasi
# tetap dalam mode pemeliharaan sampai diperbaiki.

set -euo pipefail

APP_USER=${APP_USER:-spi}
APP_DIR=${APP_DIR:-/var/www/spi-vidatra}
BRANCH=${BRANCH:-main}

step() { printf '\n==> %s\n' "$1"; }
fail() { printf '\nGAGAL: %s\n' "$1" >&2; exit 1; }

[[ $(id -un) == "$APP_USER" ]] || fail "Jalankan sebagai pengguna ${APP_USER}: sudo -u ${APP_USER} bash $0"
umask 027
cd "$APP_DIR"

node_major=$(node --version 2> /dev/null | sed -E 's/^v([0-9]+).*/\1/' || true)
[[ -n $node_major && $node_major -ge 20 ]] || fail 'Node.js 20 atau lebih baru dibutuhkan untuk build aset.'
git diff --quiet && git diff --cached --quiet || fail 'Ada perubahan lokal di folder aplikasi; server tidak boleh diubah langsung.'

git fetch --quiet origin "$BRANCH"
# Pemasangan pertama belum punya aset build, jadi tetap dijalankan walau kode sudah terbaru.
if [[ $(git rev-parse HEAD) == $(git rev-parse "origin/${BRANCH}") && -f public/build/manifest.json && ${FORCE:-0} != 1 ]]; then
    echo "Sudah versi terbaru ($(git rev-parse --short HEAD)). FORCE=1 untuk tetap menjalankan langkah pembaruan."
    exit 0
fi

step 'Mode pemeliharaan'
php artisan down --retry=15
trap 'printf "\nPembaruan berhenti. Aplikasi tetap dalam mode pemeliharaan; perbaiki lalu jalankan php artisan up.\n" >&2' ERR

step "Kode ${BRANCH}"
git merge --ff-only --quiet "origin/${BRANCH}"
echo "    Sekarang di $(git log -1 --format='%h %s')"

step 'Dependensi dan aset'
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --quiet
npm ci --no-audit --no-fund --silent
npm run build --silent

step 'Migrasi, data referensi, dan cache'
php artisan migrate --force
# Peran, unit, templat subfolder, folder umum, hari libur, dan pernyataan kerahasiaan. Seeder hanya mengisi yang
# belum ada, jadi perubahan dari H-13 tidak ditimpa (README bagian Deploy).
php artisan db:seed --force
php artisan optimize
php artisan filament:optimize

step 'Queue worker memuat kode baru'
php artisan queue:restart

php artisan up
trap - ERR

step 'Pemeriksaan kesiapan (tidak menghentikan pembaruan)'
php artisan sistem:cek-produksi || echo '    Ada pemeriksaan yang gagal; lihat daftar di atas.'
