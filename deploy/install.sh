#!/usr/bin/env bash
#
# Pemasangan Folder Kerja SPI di Ubuntu 24.04 yang dipakai bersama SIGAP Vidatra (srv1.vidatra.sch.id), Langkah 6b.
# Jalankan sekali oleh Admin IT dengan sudo dari salinan repositori mana pun:
#
#   sudo LETSENCRYPT_EMAIL=admin-it@vidatra.sch.id bash deploy/install.sh
#
# Aman dijalankan ulang: yang sudah ada dilewati. Konfigurasi SIGAP tidak diubah. Bagian bersama (PHP, MySQL, Redis,
# ClamAV, Nginx) dipasang bila belum ada; konfigurasinya hanya diperiksa, dan yang perlu diubah dicetak di akhir.
# Yang dibuat untuk aplikasi ini: pengguna sistem spi, basis data dan pengguna MySQL sendiri (ditambah basis data uji
# pulihkan), pool PHP-FPM sendiri, vhost Nginx dengan Let's Encrypt, worker Supervisor, cron scheduler, dan .env awal.
# Langkah sesudahnya ada di README bagian Deploy.

set -euo pipefail

APP_USER=${APP_USER:-spi}
APP_DIR=${APP_DIR:-/var/www/spi-vidatra}
DOMAIN=${DOMAIN:-spi.vidatra.sch.id}
REPOSITORY=${REPOSITORY:-git@github.com:Yayasan-Vidatra/spi-vidatra.git}
BRANCH=${BRANCH:-main}
PHP_VERSION=${PHP_VERSION:-8.3}
DB_NAME=${DB_NAME:-spi_vidatra}
DB_USER=${DB_USER:-spi}
DB_RESTORE_NAME=${DB_RESTORE_NAME:-spi_vidatra_uji_pulih}
REDIS_DB_NUMBER=${REDIS_DB_NUMBER:-4}
REDIS_CACHE_DB_NUMBER=${REDIS_CACHE_DB_NUMBER:-5}
SIGAP_ENV=${SIGAP_ENV:-/var/www/sigap/.env}
LETSENCRYPT_EMAIL=${LETSENCRYPT_EMAIL:-}
CONFIG_DIR=/etc/spi-vidatra
FPM_POOL=/etc/php/${PHP_VERSION}/fpm/pool.d/spi-vidatra.conf
FPM_SOCKET=/run/php/php${PHP_VERSION}-fpm-spi-vidatra.sock
NGINX_SITE=/etc/nginx/sites-available/spi-vidatra
SUPERVISOR_PROGRAM=/etc/supervisor/conf.d/spi-vidatra-worker.conf
CRON_FILE=/etc/cron.d/spi-vidatra

WARNINGS=()

step() { printf '\n==> %s\n' "$1"; }
warn() { WARNINGS+=("$1"); printf '    PERHATIAN: %s\n' "$1"; }
fail() { printf '\nGAGAL: %s\n' "$1" >&2; exit 1; }
as_app() { sudo -u "$APP_USER" -H bash -c "umask 027; cd '$APP_DIR' && $1"; }

# Ganti atau tambahkan KUNCI=nilai di .env aplikasi.
set_env() {
    local key=$1 value=$2 file=$APP_DIR/.env
    if grep -q "^${key}=" "$file"; then
        sed -i "s|^${key}=.*|${key}=${value}|" "$file"
    else
        printf '%s=%s\n' "$key" "$value" >> "$file"
    fi
}

step 'Memeriksa server'
[[ $EUID -eq 0 ]] || fail 'Jalankan dengan sudo.'
[[ -n $LETSENCRYPT_EMAIL ]] || fail 'Isi LETSENCRYPT_EMAIL (surel pemberitahuan sertifikat Let'"'"'s Encrypt).'
# shellcheck disable=SC1091
. /etc/os-release
[[ ${VERSION_ID:-} == "24.04" ]] || warn "Skrip ini disiapkan untuk Ubuntu 24.04; server ini ${PRETTY_NAME:-tidak dikenal}."

step 'Memasang paket yang belum ada (paket yang sudah terpasang tidak diubah)'
packages=(
    nginx redis-server clamav-daemon clamav-freshclam ghostscript restic rclone supervisor certbot python3-certbot-nginx
    git unzip composer "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-gd"
    "php${PHP_VERSION}-mbstring" "php${PHP_VERSION}-xml" "php${PHP_VERSION}-zip" "php${PHP_VERSION}-bcmath"
    "php${PHP_VERSION}-intl" "php${PHP_VERSION}-curl" "php${PHP_VERSION}-redis"
)
command -v mysqld > /dev/null || packages+=(mysql-server)
missing=()
for package in "${packages[@]}"; do
    dpkg-query -W -f='${Status}' "$package" 2> /dev/null | grep -q 'install ok installed' || missing+=("$package")
done
if ((${#missing[@]} > 0)); then
    echo "    Dipasang: ${missing[*]}"
    apt-get update -q
    DEBIAN_FRONTEND=noninteractive apt-get install -y -q "${missing[@]}"
else
    echo '    Semua paket sudah ada.'
fi

node_major=$(node --version 2> /dev/null | sed -E 's/^v([0-9]+).*/\1/' || true)
if [[ -z $node_major || $node_major -lt 20 ]]; then
    fail "Node.js 20 atau lebih baru dibutuhkan untuk build aset (sekarang: ${node_major:-tidak ada}). Paket nodejs Ubuntu 24.04 masih versi 18; pasang Node 22 LTS (misalnya dari NodeSource, sama dengan SIGAP), lalu jalankan ulang skrip ini."
fi

step 'Memeriksa konfigurasi bersama (tidak diubah)'
# cadangan:jalankan memakai mysqldump --set-gtid-purged=OFF, yang hanya ada di klien MySQL, bukan MariaDB.
mysql_version=$(mysqld --version 2> /dev/null || true)
if grep -qi mariadb <<< "$mysql_version"; then
    fail "Server memakai MariaDB (${mysql_version}). Folder Kerja SPI membutuhkan MySQL 8 karena cadangan memakai mysqldump --set-gtid-purged=OFF."
fi
grep -Eq 'Ver 8\.' <<< "$mysql_version" \
    || fail "MySQL 8 dibutuhkan (terdeteksi: ${mysql_version:-tidak ada}); cadangan memakai mysqldump --set-gtid-purged=OFF."
clamd_conf=/etc/clamav/clamd.conf
for setting in 'StreamMaxLength 105M' 'MaxFileSize 105M' 'MaxScanSize 105M' 'AlertEncryptedArchive yes'; do
    grep -Eqi "^${setting// /[[:space:]]+}" "$clamd_conf" 2> /dev/null \
        || warn "ClamAV: baris \"${setting}\" belum ada di ${clamd_conf} (README bagian ClamAV); ubah bersama pengelola SIGAP lalu restart clamav-daemon."
done
grep -Eqi '^LocalSocketMode[[:space:]]+666' "$clamd_conf" 2> /dev/null \
    || warn "ClamAV: pastikan soket clamd bisa dipakai pengguna ${APP_USER} (LocalSocketMode 666 atau grup clamav)."

redis_conf=/etc/redis/redis.conf
grep -Eq '^[[:space:]]*requirepass[[:space:]]+[^[:space:]]' "$redis_conf" 2> /dev/null \
    || warn "Redis tanpa requirepass (${redis_conf}). Rancangan r2 6.6 meminta kata sandi; atur bersama pengelola SIGAP, lalu isi REDIS_PASSWORD di .env kedua aplikasi."
if [[ -r $SIGAP_ENV ]]; then
    for key in REDIS_DB REDIS_CACHE_DB; do
        sigap_value=$(grep -E "^${key}=" "$SIGAP_ENV" | cut -d= -f2 || true)
        sigap_value=${sigap_value:-$([[ $key == REDIS_DB ]] && echo 0 || echo 1)}
        if [[ $sigap_value == "$REDIS_DB_NUMBER" || $sigap_value == "$REDIS_CACHE_DB_NUMBER" ]]; then
            fail "Nomor Redis ${sigap_value} sudah dipakai SIGAP (${key}); jalankan ulang dengan REDIS_DB_NUMBER dan REDIS_CACHE_DB_NUMBER lain."
        fi
    done
else
    warn "Tidak bisa membaca ${SIGAP_ENV}; pastikan REDIS_DB=${REDIS_DB_NUMBER} dan REDIS_CACHE_DB=${REDIS_CACHE_DB_NUMBER} tidak dipakai SIGAP (atur SIGAP_ENV bila letaknya lain)."
fi

grep -RhsEq '^[[:space:]]*bind-address[[:space:]]*=[[:space:]]*127\.0\.0\.1' /etc/mysql/ \
    || warn 'MySQL: bind-address bukan 127.0.0.1; basis data tidak boleh bisa diakses dari internet (Rancangan r2 6.6).'

step "Pengguna sistem ${APP_USER} dan folder"
id "$APP_USER" > /dev/null 2>&1 || useradd --system --create-home --home-dir "/home/${APP_USER}" --shell /bin/bash "$APP_USER"
# Pemilik spi, grup www-data agar Nginx bisa membaca public/; pengguna lain (termasuk SIGAP) tidak bisa masuk.
install -d -o "$APP_USER" -g www-data -m 2750 "$APP_DIR"
install -d -o "$APP_USER" -g "$APP_USER" -m 0700 "$CONFIG_DIR"

step 'Kode aplikasi (deploy key GitHub baca saja)'
deploy_key=/home/${APP_USER}/.ssh/id_ed25519
if [[ ! -f $deploy_key ]]; then
    sudo -u "$APP_USER" -H bash -c "install -d -m 0700 ~/.ssh && ssh-keygen -q -t ed25519 -N '' -C 'spi-vidatra-deploy@${HOSTNAME}' -f ${deploy_key}"
fi
sudo -u "$APP_USER" -H bash -c 'ssh-keygen -F github.com > /dev/null || ssh-keyscan -t ed25519 github.com >> ~/.ssh/known_hosts 2> /dev/null'
if [[ ! -d $APP_DIR/.git ]]; then
    if ! sudo -u "$APP_USER" -H git clone --branch "$BRANCH" "$REPOSITORY" "$APP_DIR"; then
        echo
        echo 'Tambahkan kunci publik berikut sebagai Deploy key (tanpa izin tulis) di GitHub:'
        echo "  Repositori > Settings > Deploy keys > Add deploy key"
        echo
        cat "${deploy_key}.pub"
        fail 'Clone gagal. Setelah deploy key ditambahkan, jalankan ulang skrip ini.'
    fi
fi

step "Basis data MySQL ${DB_NAME} dan ${DB_RESTORE_NAME}"
db_password=
if ! mysql -N -e "SELECT 1 FROM mysql.user WHERE user = '${DB_USER}' AND host = 'localhost'" | grep -q 1; then
    db_password=$(openssl rand -base64 33 | tr -d '/+=' | cut -c1-40)
    mysql -e "CREATE USER '${DB_USER}'@'localhost' IDENTIFIED BY '${db_password}'"
fi
mysql -e "CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
# Hak penuh hanya di basis data aplikasi dan basis data uji pulihkan (cadangan:uji-pulihkan membuat dan menghapusnya).
mysql -e "GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost'; GRANT ALL PRIVILEGES ON \`${DB_RESTORE_NAME}\`.* TO '${DB_USER}'@'localhost'"

step '.env awal'
if [[ ! -f $APP_DIR/.env ]]; then
    install -o "$APP_USER" -g "$APP_USER" -m 0600 "$APP_DIR/.env.example" "$APP_DIR/.env"
    # UAT dulu di staging (Rencana Langkah 7); production saat peluncuran.
    set_env APP_ENV staging
    set_env APP_DEBUG false
    set_env APP_URL "https://${DOMAIN}"
    set_env LOG_STACK daily
    set_env LOG_LEVEL info
    set_env DB_CONNECTION mysql
    set_env DB_HOST localhost
    set_env DB_PORT 3306
    set_env DB_DATABASE "$DB_NAME"
    set_env DB_USERNAME "$DB_USER"
    [[ -n $db_password ]] && set_env DB_PASSWORD "$db_password"
    set_env SESSION_SECURE_COOKIE true
    # Menunggu persetujuan pimpinan (PRD r3 A-5, A-6, A-7); .env.example mengisinya true untuk lokal.
    set_env KEPALA_SPI_ATUR_BIDANG false
    set_env PENGURUS_BACA_PERMINTAAN false
    set_env AUDITOR_LIHAT_SEMUA_PERMINTAAN false
    set_env QUEUE_CONNECTION redis
    set_env CACHE_STORE redis
    set_env REDIS_DB "$REDIS_DB_NUMBER"
    set_env REDIS_CACHE_DB "$REDIS_CACHE_DB_NUMBER"
    set_env BERKAS_SCANNER clamav
    set_env CLAMAV_SOCKET unix:///var/run/clamav/clamd.ctl
    set_env BERKAS_KEY_PATH "${CONFIG_DIR}/berkas-rahasia.key"
    set_env GHOSTSCRIPT_PATH /usr/bin/gs
    set_env LOG_DRIVE_CREDENTIALS_PATH "${CONFIG_DIR}/drive-service-account.json"
    set_env BACKUP_RESTIC_PASSWORD_FILE "${CONFIG_DIR}/restic.pass"
    set_env BACKUP_RCLONE_CONFIG "${CONFIG_DIR}/rclone.conf"
    set_env BACKUP_RESTORE_DATABASE "$DB_RESTORE_NAME"
elif [[ -n $db_password ]]; then
    warn "Pengguna MySQL ${DB_USER} baru dibuat tetapi .env sudah ada; isi DB_PASSWORD=${db_password} di .env."
fi

step 'Dependensi PHP dan APP_KEY'
as_app 'composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --quiet'
grep -q '^APP_KEY=base64:' "$APP_DIR/.env" || as_app 'php artisan key:generate --force'
# Berkas, log, dan cache hanya untuk pengguna spi; folder sementara PHP-FPM di luar /tmp bersama.
install -d -o "$APP_USER" -g "$APP_USER" -m 0700 "$APP_DIR/storage/tmp"
chmod 0700 "$APP_DIR/storage"

step "Pool PHP-FPM ${FPM_POOL}"
cat > "$FPM_POOL" << EOF
; Pool Folder Kerja SPI (deploy/install.sh). Pool SIGAP tidak disentuh.
[spi-vidatra]
user = ${APP_USER}
group = ${APP_USER}
listen = ${FPM_SOCKET}
listen.owner = www-data
listen.group = www-data
listen.mode = 0660

pm = ondemand
pm.max_children = 10
pm.process_idle_timeout = 30s
pm.max_requests = 500

php_admin_value[open_basedir] = ${APP_DIR}:${CONFIG_DIR}
php_admin_value[upload_tmp_dir] = ${APP_DIR}/storage/tmp
php_admin_value[sys_temp_dir] = ${APP_DIR}/storage/tmp
; proc_open tetap ada: Ghostscript untuk baca saja ber-watermark (US-21) dijalankan lewat Symfony Process.
php_admin_value[disable_functions] = exec,passthru,shell_exec,system,popen,pcntl_exec
php_admin_value[upload_max_filesize] = 50M
php_admin_value[post_max_size] = 55M
php_admin_value[memory_limit] = 256M
php_admin_value[max_execution_time] = 60
php_admin_flag[expose_php] = off

; Tanpa sudo dan tanpa reload saat deploy: OPcache memeriksa perubahan berkas setiap 2 detik, hanya di pool ini
; (README bagian Deploy, trade-off).
php_admin_flag[opcache.validate_timestamps] = on
php_admin_value[opcache.revalidate_freq] = 2
EOF
"php-fpm${PHP_VERSION}" -t
systemctl reload "php${PHP_VERSION}-fpm"

step "Vhost Nginx ${DOMAIN}"
if [[ ! -f $NGINX_SITE ]]; then
    cat > "$NGINX_SITE" << EOF
# Folder Kerja SPI (deploy/install.sh). Header keamanan (CSP, HSTS, X-Frame-Options) dikirim aplikasi.
server {
    listen 80;
    listen [::]:80;
    server_name ${DOMAIN};
    root ${APP_DIR}/public;
    index index.php;

    client_max_body_size 55M;
    server_tokens off;
    add_header X-Robots-Tag "noindex, nofollow" always;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:${FPM_SOCKET};
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
        fastcgi_read_timeout 60s;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
EOF
    ln -sf "$NGINX_SITE" /etc/nginx/sites-enabled/spi-vidatra
fi
nginx -t
systemctl reload nginx
if ! grep -q 'ssl_certificate' "$NGINX_SITE"; then
    certbot --nginx --non-interactive --agree-tos --redirect -m "$LETSENCRYPT_EMAIL" -d "$DOMAIN" \
        || warn "Let's Encrypt gagal; pastikan A record ${DOMAIN} sudah mengarah ke server ini lalu jalankan ulang skrip."
fi

step 'Queue worker (Supervisor) dan scheduler (cron)'
cat > "$SUPERVISOR_PROGRAM" << EOF
[program:spi-vidatra-worker]
command=/usr/bin/php ${APP_DIR}/artisan queue:work --tries=5 --timeout=60 --sleep=3 --max-time=3600
directory=${APP_DIR}
user=${APP_USER}
umask=027
numprocs=1
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=70
redirect_stderr=true
stdout_logfile=/var/log/supervisor/spi-vidatra-worker.log
stdout_logfile_maxbytes=10MB
stdout_logfile_backups=5
EOF
supervisorctl reread > /dev/null
supervisorctl update

cat > "$CRON_FILE" << EOF
# Scheduler Folder Kerja SPI (deploy/install.sh), termasuk cadangan 01.30 WITA dan uji pulihkan tiap 3 bulan.
* * * * * ${APP_USER} cd ${APP_DIR} && umask 027 && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
EOF
chmod 0644 "$CRON_FILE"

step 'Selesai'
if ((${#WARNINGS[@]} > 0)); then
    echo 'Perlu ditindaklanjuti:'
    printf '  - %s\n' "${WARNINGS[@]}"
fi
cat << EOF

Langkah berikutnya (README bagian Deploy):
  1. Lengkapi ${APP_DIR}/.env: GOOGLE_CLIENT_ID/SECRET, surel (MAIL_*), REDIS_PASSWORD, LOG_DRIVE_FOLDER_ID,
     LOG_HASH_RECIPIENTS, BACKUP_RESTIC_REPOSITORY.
  2. Kunci enkripsi: sudo -u ${APP_USER} php ${APP_DIR}/artisan berkas:buat-kunci (salinannya ke Dewan Pengawas).
  3. Service account, rclone, dan restic init di ${CONFIG_DIR}.
  4. sudo -u ${APP_USER} bash ${APP_DIR}/deploy/update.sh
  5. sudo -u ${APP_USER} php ${APP_DIR}/artisan sistem:cek-produksi
EOF
