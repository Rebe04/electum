# 11 · Entorno local en WSL (Ubuntu) — primer paso de la Fase 0

Objetivo: trabajar en un entorno igual al servidor de producción (Ubuntu + PHP-FPM + PostgreSQL + Redis), con el proyecto dentro del sistema de archivos de Linux.

> **Regla**: el proyecto vive en `~/electo` (Linux). **No** trabajar desde `/mnt/c` ni `/mnt/d`: el acceso a disco de Windows desde WSL es muchas veces más lento y la recarga automática de Vite no detecta cambios.

## 0. Verificar WSL

En **PowerShell (Windows)**:

```powershell
wsl -l -v            # Ubuntu debe aparecer con VERSION 2
wsl --update
```

Si aparece VERSION 1: `wsl --set-version Ubuntu 2`.

Opcional — limitar recursos de WSL creando `C:\Users\<usuario>\.wslconfig`:

```ini
[wsl2]
memory=8GB
processors=4
```

En **Ubuntu**, comprobar que systemd está activo (necesario para que PostgreSQL y Redis arranquen como servicios):

```bash
cat /etc/wsl.conf      # debe contener:  [boot]  systemd=true
```

Si no está, crearlo y reiniciar WSL:

```bash
printf "[boot]\nsystemd=true\n" | sudo tee /etc/wsl.conf
# luego en PowerShell:  wsl --shutdown   y abrir Ubuntu de nuevo
```

Versión de Ubuntu: `lsb_release -a`. Esta guía asume **24.04** (con 22.04 ver la nota de PostgreSQL en §2.4).

## 1. Herramientas base

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y git curl unzip zip build-essential ca-certificates software-properties-common rsync

git config --global user.name "Esteban Benítez"
git config --global user.email "estebanbenitez1996@gmail.com"
git config --global core.autocrlf input      # finales de línea LF, como en el servidor
git config --global init.defaultBranch main
```

## 2. Stack del proyecto

### 2.1 PHP 8.4 y extensiones

```bash
sudo add-apt-repository ppa:ondrej/php -y
sudo apt update
sudo apt install -y php8.4-cli php8.4-pgsql php8.4-sqlite3 php8.4-redis php8.4-mbstring php8.4-xml \
  php8.4-curl php8.4-zip php8.4-bcmath php8.4-intl php8.4-gd php8.4-readline

php -v
php -m | grep -Ei 'pdo_pgsql|redis|intl|pcntl|mbstring|zip'
php -r 'var_dump(defined("PASSWORD_ARGON2ID"));'    # debe ser bool(true)
```

`pdo_sqlite` (php8.4-sqlite3) solo se usa para leer la base del sistema anterior en la migración de datos (doc 10).

### 2.2 Composer e instalador de Laravel

```bash
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
composer -V

composer global require laravel/installer
echo 'export PATH="$HOME/.config/composer/vendor/bin:$PATH"' >> ~/.bashrc
source ~/.bashrc
laravel --version
```

### 2.3 Node.js 24 LTS (con nvm)

```bash
curl -o- https://raw.githubusercontent.com/nvm-sh/nvm/v0.40.3/install.sh | bash
source ~/.bashrc
nvm install 24
nvm alias default 24
node -v && npm -v
```

Node 24 es la versión del CI y la recomendada para los servidores (Node 22 deja de recibir parches en abril de 2027). La app también funciona con **Node 22.22.2 o más**: jsdom 30 (pruebas del cliente) y Vite+ 1.3 no aceptan versiones anteriores.

Vite+ reemplaza a Vite: en `package.json`, `vite` es un alias de `@voidzero-dev/vite-plus-core` y `overrides` fija ese alias y la versión de Vitest que trae Vite+. Al actualizar `vite-plus` se cambian juntas las tres versiones (`vite-plus`, `vite` y `overrides`) y se regenera el `package-lock.json`.

### 2.4 PostgreSQL

```bash
sudo apt install -y postgresql postgresql-contrib     # Ubuntu 24.04 trae PostgreSQL 16
sudo systemctl enable --now postgresql

sudo -u postgres psql -c "CREATE USER referenciados WITH PASSWORD 'secret' CREATEDB;"
sudo -u postgres createdb -O referenciados referenciados
sudo -u postgres createdb -O referenciados referenciados_test

psql "postgresql://referenciados:secret@127.0.0.1:5432/referenciados" -c "select version();"
```

Con Ubuntu 22.04 (trae PostgreSQL 14) instalar 16/17 desde el repositorio oficial PGDG (`apt.postgresql.org`). Si hay un PostgreSQL instalado en **Windows** usando el puerto 5432, detenerlo o cambiar el puerto en uno de los dos.

### 2.5 Redis

```bash
sudo apt install -y redis-server
sudo systemctl enable --now redis-server
redis-cli ping      # PONG
```

### 2.6 Editor y Claude Code

- En Windows, instalar en VS Code la extensión **WSL** (Microsoft). Desde Ubuntu, `code .` abre el proyecto con VS Code conectado a WSL (las extensiones de PHP/Oxc/Tailwind se instalan "en WSL").
- Claude Code dentro de Ubuntu:

  ```bash
  curl -fsSL https://claude.ai/install.sh | bash
  claude --version
  ```

  La configuración y memoria de Claude Code en Windows no se comparten con WSL; el contexto del proyecto viaja en `CLAUDE.md` y `doc/`.
- Navegador: se usa el de Windows. WSL 2 reenvía `localhost`, así que `http://localhost:8000` funciona directo.

## 3. Traer el proyecto a WSL y reorganizarlo

```bash
ORIGEN="/mnt/d/Escritorio/e-benitez/Jobs/Electo"
mkdir -p ~/electo
cp -r "$ORIGEN/CLAUDE.md" "$ORIGEN/doc" ~/electo/
cd ~/electo
ls          # CLAUDE.md  doc
```

A partir de aquí la copia de `D:\Escritorio\...\Electo` queda solo como respaldo: **no editarla** para no tener dos versiones. Desde Windows se puede ver el proyecto en `\\wsl.localhost\Ubuntu\home\<usuario>\electo`.

**Copia del sistema anterior (opcional).** Solo si se quiere consultar cómo funcionaba una pantalla, se puede dejar una copia local en `~/electo/legacy/` (ignorada por git, ver §4.2). No es necesaria para trabajar, no forma parte del repositorio y la fuente de verdad es `doc/02`.

## 4. Instalar Laravel en la raíz

El instalador necesita una carpeta vacía, así que se crea en una temporal y se mueve.

```bash
cd ~
laravel new electo-tmp
```

Respuestas en el asistente interactivo (los textos pueden variar según la versión del instalador; ver `laravel new --help`):

| Pregunta | Respuesta |
|---|---|
| Starter kit | **React** |
| Autenticación | La propia de Laravel (no WorkOS) |
| Testing framework | **Pest** |
| Laravel Boost (si lo ofrece) | **No** por ahora (escribe su propio `CLAUDE.md`; se evalúa más adelante, ver §6) |
| Base de datos | **PostgreSQL** (si lo pregunta) |
| ¿Ejecutar migraciones? | **No** (primero se configura `.env`) |
| ¿`npm install` y build? | Sí |

Mover a la raíz **sin pisar** `CLAUDE.md` ni `doc/`:

```bash
rsync -a --ignore-existing electo-tmp/ electo/
rm -rf electo-tmp
cd electo
ls -a       # app bootstrap config database public resources routes tests ... CLAUDE.md doc .env .gitignore
```

### 4.1 `.env` local

```dotenv
APP_NAME="ELECTUM DATA"
APP_URL=http://localhost:8000
APP_TIMEZONE=UTC
APP_LOCALE=es

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=referenciados
DB_USERNAME=referenciados
DB_PASSWORD=secret

SESSION_DRIVER=database
SESSION_LIFETIME=480
CACHE_STORE=redis
REDIS_CLIENT=phpredis
HASH_DRIVER=argon2id

MUNICIPIO_PREDETERMINADO="Meta/San Martín"
AUTORIZACION_DATOS=1
SESION_DIAS_MAXIMO=3
REGISTRADURIA_URL=https://wsp.registraduria.gov.co/censo/consultar/
ZONA_HORARIA_LOCAL=America/Bogota
```

Para las pruebas, en `phpunit.xml`: `DB_CONNECTION=pgsql`, `DB_DATABASE=referenciados_test` (no SQLite en memoria; ver doc 08 §1).

### 4.2 Exclusiones de la copia opcional (`legacy/`) y `.gitignore`

```bash
cat >> .gitignore <<'EOF'

# Copia local opcional del sistema anterior (solo consulta)
/legacy/*.zip
/legacy/referenciados-app/datos
/legacy/**/node_modules
EOF
```

- `resources/css/app.css`: agregar `@source not "../../legacy";` debajo de `@import "tailwindcss";`.
- `vite.config.ts`: `'legacy/**'` en `lint.ignorePatterns` y `fmt.ignorePatterns` (el starter kit usa Vite+: `npm run lint` = `vp check`, con Oxlint y Oxfmt; no hay ESLint ni Prettier).

### 4.3 Primer arranque

```bash
php artisan key:generate        # si el instalador no lo hizo
php artisan migrate
composer run dev                # servidor + Vite (+ cola y logs según el starter kit)
```

Abrir `http://localhost:8000` en el navegador de Windows: debe verse la página de inicio del starter kit.

### 4.4 Git

```bash
git init
git add .
git status                      # verificar que no entren .env, vendor, node_modules ni legacy/
git commit -m "chore: instalación base de Laravel (React starter kit) + especificación"
```

Luego crear el repositorio privado en GitHub y hacer `git remote add origin … && git push -u origin main` (Forge despliega desde ahí).

## 5. Verificación del entorno

| Comprobación | Comando | Esperado |
|---|---|---|
| PHP | `php -v` | 8.4.x |
| Extensiones | `php -m` | pdo_pgsql, redis, intl, pcntl, mbstring, zip, gd |
| Composer | `composer -V` | 2.x |
| Node | `node -v` | v24.x (o v22.22.2 o más) |
| PostgreSQL | `psql … -c "select 1"` | 1 |
| Redis | `redis-cli ping` | PONG |
| Laravel | `php artisan about` | Driver de BD `pgsql`, caché `redis` |
| Ubicación | `pwd` | `/home/<usuario>/electo` (no `/mnt/...`) |

## 6. Laravel Boost (opcional, después de F0)

Boost agrega un servidor MCP para Claude Code (esquema de BD, documentación de Laravel según versiones instaladas, consultas, logs) y escribe guías propias. Si se instala (`composer require laravel/boost --dev && php artisan boost:install`), **no permitir que reemplace** nuestro `CLAUDE.md`: integrar sus guías al final del archivo, debajo de una sección "Guías de Laravel Boost".

## 7. Problemas comunes

| Síntoma | Causa / solución |
|---|---|
| `npm install` o `composer install` muy lentos; Vite no recarga | El proyecto está en `/mnt/...`. Moverlo a `~/electo`. |
| `systemctl` falla / PostgreSQL no arranca | systemd desactivado: ver §0 y `wsl --shutdown`. |
| `Connection refused` en 5432 | `sudo systemctl status postgresql`; otro PostgreSQL de Windows ocupando el puerto. |
| `could not find driver (pgsql)` | Falta `php8.4-pgsql`. |
| `Class "Redis" not found` | Falta `php8.4-redis` o usar `REDIS_CLIENT=predis`. |
| Error de permisos en `storage/` | `chmod -R ug+rw storage bootstrap/cache`. |
| Archivos con `^M` o cambios en todo el repo | `core.autocrlf input` y no editar desde la copia de Windows. |
