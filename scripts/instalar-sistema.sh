#!/usr/bin/env bash
# Instala/configura los servicios del sistema para Referenciados (doc/11 §1–§2).
# Uso:  sudo bash scripts/instalar-sistema.sh
# Idempotente: se puede ejecutar varias veces sin efectos adicionales.
#
# Puertos: bella-app y photo-speed (Laravel Sail/Docker) publican 5432 y 6379
# en el host, así que los servicios nativos usan otros puertos:
#   PostgreSQL 16 nativo -> 5433   Redis nativo -> 6380
set -euo pipefail

if [[ $EUID -ne 0 ]]; then
  echo "Ejecute con sudo: sudo bash scripts/instalar-sistema.sh" >&2
  exit 1
fi

export DEBIAN_FRONTEND=noninteractive
cd /tmp   # evita avisos de "could not change directory" con sudo -u postgres

DB_USER="referenciados"
DB_PASS="secret"
DB_NAMES=("referenciados" "referenciados_test")
PG_VER="16"
PG_CLUSTER="main"
PG_PORT="5433"
REDIS_PORT="6380"

paso() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }

# ---------------------------------------------------------------------------
paso "1. Herramientas base (doc/11 §1)"
apt-get update
apt-get upgrade -y
apt-get install -y git curl unzip zip build-essential ca-certificates \
  software-properties-common rsync

# ---------------------------------------------------------------------------
paso "2. PHP 8.4 y extensiones (doc/11 §2.1)"
if ! grep -rqs 'ondrej/php' /etc/apt/sources.list.d/; then
  add-apt-repository ppa:ondrej/php -y
  apt-get update
fi
apt-get install -y php8.4-cli php8.4-pgsql php8.4-sqlite3 php8.4-redis \
  php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-bcmath \
  php8.4-intl php8.4-gd php8.4-readline
# PHP 8.3 queda instalado; solo cambia la versión por defecto de `php`.
update-alternatives --set php /usr/bin/php8.4

# ---------------------------------------------------------------------------
paso "3. PostgreSQL ${PG_VER} en el puerto ${PG_PORT} (doc/11 §2.4)"
apt-get install -y postgresql postgresql-contrib
systemctl enable --now postgresql

puerto_actual="$(pg_conftool "$PG_VER" "$PG_CLUSTER" show port | awk -F' = ' '{print $2}' | tr -d "'")"
if [[ "$puerto_actual" != "$PG_PORT" ]]; then
  echo "Cambiando puerto del clúster ${PG_VER}/${PG_CLUSTER}: ${puerto_actual} -> ${PG_PORT}"
  pg_conftool "$PG_VER" "$PG_CLUSTER" set port "$PG_PORT"
  systemctl restart "postgresql@${PG_VER}-${PG_CLUSTER}"
fi

psql_pg() { sudo -u postgres psql -p "$PG_PORT" -v ON_ERROR_STOP=1 -tAc "$1"; }

if [[ "$(psql_pg "SELECT 1 FROM pg_roles WHERE rolname='${DB_USER}'")" == "1" ]]; then
  psql_pg "ALTER USER ${DB_USER} WITH PASSWORD '${DB_PASS}' CREATEDB;"
  echo "Usuario ${DB_USER}: ya existía (contraseña y CREATEDB reafirmados)."
else
  psql_pg "CREATE USER ${DB_USER} WITH PASSWORD '${DB_PASS}' CREATEDB;"
  echo "Usuario ${DB_USER}: creado."
fi

for db in "${DB_NAMES[@]}"; do
  if [[ "$(psql_pg "SELECT 1 FROM pg_database WHERE datname='${db}'")" == "1" ]]; then
    echo "Base ${db}: ya existía."
  else
    sudo -u postgres createdb -p "$PG_PORT" -O "$DB_USER" "$db"
    echo "Base ${db}: creada."
  fi
done

# ---------------------------------------------------------------------------
paso "4. Redis en el puerto ${REDIS_PORT} (doc/11 §2.5)"
if ! dpkg -s redis-server >/dev/null 2>&1; then
  # Impide que el paquete arranque Redis en 6379 (chocaría con Sail) antes de configurarlo.
  printf '#!/bin/sh\nexit 101\n' > /usr/sbin/policy-rc.d
  chmod +x /usr/sbin/policy-rc.d
  trap 'rm -f /usr/sbin/policy-rc.d' EXIT
  apt-get install -y redis-server
  rm -f /usr/sbin/policy-rc.d
  trap - EXIT
fi
if ! grep -qE "^port ${REDIS_PORT}\$" /etc/redis/redis.conf; then
  sed -i -E "s/^port [0-9]+/port ${REDIS_PORT}/" /etc/redis/redis.conf
fi
systemctl enable redis-server
systemctl restart redis-server

# ---------------------------------------------------------------------------
paso "5. Verificación"
php -v | head -1
php -m | grep -Ei '^(pdo_pgsql|redis|intl|pcntl|mbstring|zip|gd|sqlite3)$' | tr '\n' ' '; echo
php -r 'echo "argon2id: ", var_export(defined("PASSWORD_ARGON2ID"), true), PHP_EOL;'
psql "postgresql://${DB_USER}:${DB_PASS}@127.0.0.1:${PG_PORT}/referenciados" -tAc "select version();"
psql "postgresql://${DB_USER}:${DB_PASS}@127.0.0.1:${PG_PORT}/referenciados_test" -tAc "select 'referenciados_test OK';"
redis-cli -p "$REDIS_PORT" ping
unzip -v | head -1

printf '\n\033[1;32mListo.\033[0m PostgreSQL en %s, Redis en %s.\n' "$PG_PORT" "$REDIS_PORT"
