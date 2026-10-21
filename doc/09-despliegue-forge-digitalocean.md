# 09 · Despliegue con Laravel Forge en DigitalOcean

Despliegue con Forge (Nginx + PHP-FPM + PostgreSQL + Redis). Regla: **un servidor (Droplet), un site y un dominio propio por campaña** (RN-01). Forge administra todos los servidores desde una sola cuenta.

Este documento recoge la instalación real del servidor de pruebas (`pruebas.electum.com.co`, 2026-10-19) con la interfaz actual de Forge. Los nombres de menús son los de esa interfaz.

## 1. Arquitectura de despliegue

```
Usuarios (celular) ──HTTPS──► Cloudflare (proxy, §7.3; opcional por campaña)
                                 │
                                 ▼
                     DigitalOcean Droplet NYC3 (Ubuntu 24.04, aprovisionado por Forge)
                       ├─ Nginx (TLS Let's Encrypt gestionado por Forge)
                       ├─ PHP 8.4-FPM → Laravel (releases/<n>, enlace current → /public)
                       ├─ PostgreSQL 16 (local, sin acceso remoto)
                       ├─ Redis (caché y límites de envío)
                       ├─ Scheduler (cron cada minuto → schedule:run)
                       └─ storage/ compartido entre versiones (fotos, respaldos locales, logs)
                     DigitalOcean Spaces SFO3 (privado) ◄── respaldos cifrados (spatie/laravel-backup)
                     Resend (SMTP) ◄── avisos de respaldos y recordatorios de la agenda
                     GitHub (repositorio privado) ──► Forge (deploy key de solo lectura, zero downtime)
```

## 2. Cuentas, servicios y costos

| Servicio | Plan | Costo (USD) | Para qué |
|---|---|---|---|
| Laravel Forge | **Growth** | 19/mes, fijo | Servidores ilimitados y *zero downtime*. Hobby no sirve: solo permite un servidor externo. Business (39) agrega usuarios para el equipo, monitoreo y soporte en 8 h. |
| DigitalOcean Spaces | Base | 5/mes, fijo | Un solo bucket para todas las campañas, cada una en su carpeta. Incluye 250 GB; el excedente cuesta 0,02 por GB. |
| Cloudflare | Free (Pro ≈ 20–25 por dominio, opcional en campaña) | 0 | DNS, protección contra saturación y WAF (§7.3). |
| Resend | Free (100 correos/día, 3.000/mes) | 0 | Avisos de respaldo y recordatorios de la agenda (RF-AGE-07: unos 2 correos por evento) por SMTP. Cada campaña verifica **su dominio** en Resend: sin eso solo se puede enviar al correo del dueño de la cuenta. |
| Sentry | Developer (Team 29/mes) | 0–29 | Errores del servidor y del celular (§10). |
| Dominio | `electum.com.co` (de la empresa) | ≈ 15/año | Servidor de pruebas y avisos de correo. Cada campaña compra su propio dominio. |
| **Por campaña:** Droplet | Premium Intel 2 vCPU / 4 GB / 120 GB | 32/mes | §3. |
| **Por campaña:** respaldos del Droplet | Semanales (20 % del Droplet) | ≈ 6,40/mes | Imagen completa del servidor. |
| **Por campaña:** semana del Día E | Ampliación a 4 vCPU / 8 GB | ≈ 8 | Se cobra por hora (§12). |

Todas las cuentas (Forge, DigitalOcean, GitHub, Cloudflare, Resend, Sentry) con **verificación en dos pasos**, y todas las claves en un gestor de contraseñas.

## 3. Dimensionamiento y región

| Momento | Droplet | Notas |
|---|---|---|
| Operación normal | Basic **Premium Intel 2 vCPU / 4 GB / 120 GB NVMe** (32 USD) | PostgreSQL, Redis, PHP y la compilación del frontend en cada despliegue no caben bien en 2 GB. El disco de 120 GB guarda las fotos y 7 respaldos locales (§9). |
| Semana del Día E | **4 vCPU / 8 GB** (64 USD), solo CPU y RAM | Procedimiento en §12. Con 2 vCPU, 1.000 E-14 en 5 minutos dejaron 40 % de CPU libre, pero una ola de ingresos lo satura (doc 08 §8.1): la ampliación da margen para eso y para campañas departamentales. |

- **Región: NYC3.** DigitalOcean no tiene región en Suramérica. En NYC3 no hay planes *Regular* ni CPU dedicado; en NYC1 (2026-10) no había planes compartidos. CPU compartido es suficiente para esta carga: ráfagas cortas, y la foto del E-14 la comprime el celular. Si la prueba de estrés pidiera CPU dedicado, se crea el servidor en una región que lo tenga (NYC1, ATL1, TOR1): la región no se puede cambiar después.
- **Red privada (VPC):** Forge exige una. Se crea **una por campaña**, en la región del servidor (`campana-x-nyc3`), y no se comparte: si un servidor fuera comprometido, no alcanzaría a otro por la red interna.
- **Spaces en SFO3:** una región distinta a la de los servidores, para que un problema grave en NYC3 no se lleve a la vez el servidor y sus respaldos.

## 4. Estructura del repositorio y Forge

- La raíz del repositorio **es** el proyecto Laravel. *Web directory*: `/public`.
- Con *zero downtime*, cada despliegue crea `releases/<n>` y mueve el enlace `current`. Lo que no esté en las rutas compartidas se reemplaza en cada despliegue. **Ruta compartida: `storage`** (fotos, respaldos locales y logs). Forge comparte el `.env` por su cuenta.
- **Mapas:** `mapas:importar` escribe en `public/geo/`, que se reemplaza en cada despliegue. Los mapas de un municipio nuevo se generan en local y se suben al repositorio (doc 04 §7). Nunca se generan en el servidor.
- `doc/` se despliega, pero no es accesible por web: queda fuera de `public/`.

## 5. Paso a paso (pruebas y producción)

**DigitalOcean y Forge**
1. **Forge → Server providers:** conectar DigitalOcean con un token de API.
2. **Forge → New server:**
   - Tipo *App server*, sin *Laravel VPS*. Región y tamaño según §3. Red privada nueva para la campaña.
   - *Advanced settings*:
     - **Ubuntu 24.04**, **PHP 8.4** y **PostgreSQL 16**. Son las versiones de desarrollo y del CI. Forge propone por defecto Ubuntu 26.04, PHP 8.5 y **MySQL**: hay que cambiarlos. Con MySQL la app no funciona y hay que rehacer el servidor.
     - *Add server's SSH key to source control providers* **encendido**, solo para el primer despliegue (paso 8).
     - *Enable DigitalOcean weekly backups* **encendido**.
   - Guardar en el gestor la contraseña de sudo y la de la base que muestra Forge.
   - **Node 24 LTS.** Forge instala Node 22 desde NodeSource, y Node 22 deja de recibir parches el 30 de abril de 2027, antes de las elecciones. Node solo compila la app en cada despliegue, pero se pasa a 24 una vez, por SSH con el usuario `forge` y su contraseña de sudo:
     ```bash
     sudo sed -i 's/node_22\.x/node_24.x/' /etc/apt/sources.list.d/nodesource.list
     sudo apt-get update && sudo apt-get install -y nodejs
     node -v   # v24.x
     ```
     La app también compila con Node 22.18 o más (las pruebas del cliente piden 22.22.2); el CI usa 24.
3. **Server → Overview → Databases (+):** base `electum` con un usuario propio (`electum`) y una contraseña larga. No usar `forge` para la app.

**Dominio y site**

4. **Cloudflare → DNS:** registro `A` del dominio hacia la IP del Droplet, primero en **DNS only** (nube gris): así se emite el certificado y se prueba todo directo. La nube naranja se activa al final con §7.3. TTL *Auto*. Activar **DNSSEC**.
5. **Server → New site → Laravel:**
   - Repositorio y rama `main`, *Connect to database* `electum`, dominio de la campaña.
   - Sin redirección desde `www` si el dominio es un subdominio.
   - **Generate a site deploy key: encendido.** Queda en GitHub → repositorio → *Deploy keys*, de **solo lectura**.
   - *Advanced settings*:
     - `/public`, PHP 8.4, `npm` y `npm run build`.
     - *Website isolation* apagado: hay un solo site por servidor.
     - **Zero downtime** encendido.
     - *Push to deploy* encendido **solo en pruebas**; en producción se despliega a mano.
6. **Site → Settings → Environment:** **reemplazar todo** por la plantilla de §6. Forge arma el `.env` copiando el `.env.example` del repositorio, que trae los valores de desarrollo (PostgreSQL 5433, Redis 6380, `LOG_LEVEL=debug`). Con el puerto 6380, el ingreso falla con *Connection refused*.
7. **Site → Settings → Deployments:** el script de §7 y **Deploy**.
8. **Después del primer despliegue exitoso:** borrar de GitHub → *Settings* → *SSH and GPG keys* la llave **del servidor** que agregó Forge. Esa llave abre todos los repositorios de la cuenta, con escritura. La *deploy key* del repositorio se queda.
9. **Site → Commands**, una sola vez y en este orden:
   ```bash
   php artisan db:seed --force      # responsabilidades (los municipios los carga el despliegue)
   php artisan campana:instalar     # administrador inicial: la contraseña se muestra UNA vez
   ```
10. **Site → Domains → SSL → Let's Encrypt:** verificación HTTP-01, ECDSA y sin la cadena "ISRG Root X1". Si la campaña va detrás de Cloudflare, mejor DNS-01 desde el principio (§7.3, paso 2).

**Procesos y ajustes**

11. **Site → Processes → Scheduler (+):**
    - Comando `php8.4 /home/forge/<dominio>/current/artisan schedule:run`, usuario `forge`, **cada minuto**. Forge propone *Weekly*.
    - *Monitor with heartbeats* encendido: si el scheduler se detiene, también se detienen los respaldos, su revisión diaria y los recordatorios de la agenda (`agenda:recordatorios`, cada minuto).
    - Comprobar con `php artisan schedule:list`. Las horas salen en UTC: el respaldo de las 02:00 de Colombia aparece a las 07:00.
12. **Sin worker de cola:** la app no tiene trabajos en cola hoy. Si algún día los tiene, se crea en *Background processes*: `php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600`.
13. **PHP y Nginx** (§8).
14. **Firewall:** Forge deja abiertos solo 22, 80 y 443. Comprobar desde fuera que 5432 (PostgreSQL) y 6379 (Redis) están cerrados.
15. **Monitoreo** (§10): alertas de DigitalOcean y Resend.
16. **Respaldos** (§9): `backup:run`, `backup:list` con los dos destinos sanos, y una **restauración de prueba** antes de abrir a usuarios.

## 6. Variables de entorno

Plantilla completa para Forge → Environment. Se conservan `APP_KEY` y `DB_*` que pone Forge. Si `APP_KEY` está vacío, se genera en local con `php artisan key:generate --show` (no cambia nada del proyecto). No debe cambiar una vez que el servidor está en uso.

```dotenv
APP_NAME="ELECTUM DATA"           # nombre visible; también es la carpeta de respaldos
APP_ENV=production                # también en el servidor de pruebas
APP_KEY=base64:...
APP_DEBUG=false
APP_URL=https://campana.dominio.co
APP_TIMEZONE=UTC
APP_LOCALE=es
APP_FALLBACK_LOCALE=es
APP_MAINTENANCE_DRIVER=file

LOG_CHANNEL=daily                 # 14 días; "single" crece sin límite
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=warning

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=electum
DB_USERNAME=electum
DB_PASSWORD=********

SESSION_DRIVER=database
SESSION_LIFETIME=480              # minutos de inactividad (8 h)
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null               # vacío: la cookie queda solo en el dominio de la campaña
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=strict
SESSION_HTTP_ONLY=true

CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

HASH_DRIVER=argon2id
# Tiempo mínimo de un ingreso fallido (µs), apenas por encima de lo que tarda Argon2id en el droplet:
# cada ingreso fallido ocupa un worker de PHP-FPM durante este tiempo. Premium Intel 2 vCPU: 349 ms (F16).
AUTH_TIMEBOX_DURATION=500000
FILESYSTEM_DISK=local
BROADCAST_CONNECTION=log

# Resend por SMTP (llave con permiso "Sending access"; el dominio verificado en Resend)
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.resend.com
MAIL_PORT=2465                    # DigitalOcean bloquea 25, 465 y 587 de salida
MAIL_USERNAME=resend
MAIL_PASSWORD=re_********
MAIL_FROM_ADDRESS=avisos@electum.com.co
MAIL_FROM_NAME="${APP_NAME}"

# Campaña (config/campana.php)
# AUTORIZACION_DATOS: activa salvo 0/false/no/off; vacía o con otro valor queda activa.
# Enteros (SESION_DIAS_MAXIMO, RESPALDO_CADA_HORAS, RESPALDOS_CONSERVAR, RESPALDOS_CONSERVAR_LOCAL): vacíos, no enteros o menores que 1 = valor por defecto.
MUNICIPIO_PREDETERMINADO="Meta/San Martín"
AUTORIZACION_DATOS=1
SESION_DIAS_MAXIMO=3
RESPALDO_CADA_HORAS=24
RESPALDOS_CONSERVAR=30
RESPALDOS_CONSERVAR_LOCAL=7
ADMIN_CLAVE_INICIAL=
REGISTRADURIA_URL=https://wsp.registraduria.gov.co/censo/consultar/
ZONA_HORARIA_LOCAL=America/Bogota
DETRAS_DE_CLOUDFLARE=false        # true con el dominio en la nube naranja de Cloudflare (§7.3)

# Respaldos en Spaces (disco "s3"; sin AWS_BUCKET solo se respalda en el servidor)
AWS_ACCESS_KEY_ID=...
AWS_SECRET_ACCESS_KEY=...
AWS_DEFAULT_REGION=us-east-1      # siempre us-east-1 con Spaces; la región la da AWS_ENDPOINT
AWS_BUCKET=electum-respaldos
AWS_ENDPOINT=https://sfo3.digitaloceanspaces.com
AWS_USE_PATH_STYLE_ENDPOINT=false
BACKUP_ARCHIVE_PASSWORD=********  # cifra los respaldos: sin ella no se pueden abrir
BACKUP_CORREO=avisos@...          # aviso de respaldo fallido o viejo

# Sentry (RNF-11): errores del servidor y del navegador, sin datos personales. Vacíos: no se envía nada.
SENTRY_LARAVEL_DSN=               # proyecto Laravel de Sentry
VITE_SENTRY_DSN=                  # proyecto del navegador; se compila en el frontend: desplegar al cambiarlo
```

- **Servidor de pruebas:** `APP_ENV=production`, para probar con la configuración real, y un `APP_NAME` propio (`"ELECTUM DATA Pruebas"`), para que sus respaldos queden en su propia carpeta de Spaces.
- **Después de cambiar el `.env`:** desplegar o ejecutar `php artisan optimize`. La configuración queda en caché.
- **Sin dominio verificado en Resend:** solo se puede enviar desde `onboarding@resend.dev` y solo al correo de la cuenta de Resend.
- **Puerto del correo:** DigitalOcean bloquea la salida por los puertos 25, 465 y 587 en las cuentas nuevas, y el envío falla con *Connection timed out*. Resend también atiende SMTPS en el **2465**, y por eso la plantilla usa ese puerto. Se comprueba enviando un correo de prueba desde `php artisan tinker` (`Mail::raw`).
- **DNS del correo del dominio:** además de los registros que pide Resend (DKIM y `send`), se agregan un TXT `_dmarc` con `v=DMARC1; p=quarantine; adkim=r; aspf=r` y un TXT en la raíz con `v=spf1 -all`, porque la raíz no envía correo. Sin DMARC, cualquiera puede suplantar `@dominio`. En Gmail, *Mostrar original* debe decir `DMARC: PASS`.
- **Variables que trae `.env.example` y no se usan en producción:** `BCRYPT_ROUNDS` y `LOG_STACK` no tienen efecto aquí.

## 7. Despliegue

### 7.1 Script (zero downtime)

Forge → Site → Settings → Deployments → *Deploy script*:

```bash
set -e
$CREATE_RELEASE()

cd $FORGE_RELEASE_DIRECTORY

$FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader

npm ci
npm run build

$FORGE_PHP artisan migrate --force
$FORGE_PHP artisan db:seed --class=MunicipioSeeder --force
$FORGE_PHP artisan optimize
$FORGE_PHP artisan campana:verificar

$ACTIVATE_RELEASE()

$RESTART_QUEUES()
```

- **`set -e`:** el despliegue se detiene ante el primer error.
- **`campana:verificar` antes de `$ACTIVATE_RELEASE()`:** si el municipio predeterminado, la colación española, las minúsculas con Ñ y tildes o el cifrado de los respaldos fallan, la versión nueva no se activa y la anterior sigue en servicio.
- **`npm ci`, sin `|| npm install`:** instala exactamente las versiones del `package-lock.json`.
- **`MunicipioSeeder` en cada despliegue:** carga los municipios del país en el primero y no duplica nada en los siguientes. Las responsabilidades **no** van en el script, porque volverían a crear las que el administrador cambió; se cargan una vez (§5, paso 9).
- **Sin `storage:link` y sin recargar PHP-FPM:** no hay archivos públicos en `storage`, y *zero downtime* no necesita recargar FPM.
- **Antes de un despliegue con migraciones en producción:** `php artisan backup:run --only-db`.
- **El *service worker*** usa nombres con *hash*: no requiere invalidación manual (§8.2).

### 7.2 Cuándo se despliega

- **Pruebas:** el CI de GitHub (`.github/workflows/tests.yml`, trabajo `desplegar-pruebas`) llama al *deploy hook* de Forge solo cuando todas las pruebas de `main` pasaron (Pest, análisis y E2E). Así el servidor de pruebas nunca recibe código con pruebas en rojo. Para activarlo:
  1. Forge → Site → Settings → Deployments: copiar el *Deploy hook* y **apagar *Push to deploy***.
  2. GitHub → repositorio → *Settings* → *Secrets and variables* → *Actions* → *New repository secret*: `FORGE_DEPLOY_HOOK` con esa URL.

  Sin el secreto, el trabajo termina en verde sin desplegar (revise el nombre del secreto si el servidor no se actualiza). Si Forge rechaza el llamado (URL vieja o regenerada), el trabajo falla en rojo.
- **Producción:** a mano, desde Forge. **Nunca durante un Día E** de ninguna campaña.
- **El *deploy hook*** (Site → Settings → Deployments) es una URL secreta: quien la tenga puede lanzar despliegues. Si se expone, se regenera con ↻.

### 7.3 Cloudflare (nube naranja)

Con el proxy de Cloudflare, todos los usuarios llegan al servidor desde las IP de Cloudflare. La app toma la IP real de `X-Forwarded-For` **solo** si la conexión viene de esos rangos (RNF-12, `App\Support\ProxiesConfiables`). Sin eso, el límite de ingresos fallidos por IP bloquearía a muchos usuarios a la vez y la auditoría guardaría IP equivocadas. Desde cualquier otra dirección la cabecera se ignora, así nadie se pone otra IP para burlar los límites.

Orden para activarlo en una campaña:
1. **`.env`: `DETRAS_DE_CLOUDFLARE=true`** y `php artisan optimize`. Es inofensivo con la nube gris, así que va primero.
2. **Cloudflare → SSL/TLS: Full (strict).** Nunca *Flexible*: provoca redirecciones infinitas y deja un tramo sin cifrar. *Always Use HTTPS* encendido. El certificado de Let's Encrypt del servidor se queda, pero su renovación pasa a **DNS-01** desde el principio: con el firewall del paso 6, la verificación HTTP-01 directa queda bloqueada.
   - Forge → Site → Domains → SSL → Let's Encrypt → **DNS-01**, ECDSA y sin la cadena "ISRG Root X1". Forge no pide token: muestra un registro **CNAME** (`_acme-challenge.<dominio>` → un dominio de `on-forge.com`) que delega la comprobación en Forge. Forge nunca recibe permiso sobre el DNS de la campaña.
   - En Cloudflare → DNS → *Add record*: el CNAME tal cual, en **DNS only (nube gris)**. Con la nube naranja, Cloudflare puede responder con datos guardados y la verificación falla.
   - El registro se crea una vez y sirve para todas las renovaciones. Forge puede tardar varios minutos en marcarlo verificado: se recarga la página, y el certificado se pide con el botón al final del formulario.
3. **Cloudflare → apagar Rocket Loader** (*Speed*) **y Email Obfuscation** (*Scrape Shield*). Insertan scripts que la CSP bloquea.
4. **Cloudflare → Caching → Cache Rules:** *URI Path* igual a `/sw.js` → **Bypass cache**. Cloudflare guarda los `.js` por extensión, y un `sw.js` viejo demora las versiones nuevas en los celulares. Los archivos de `/build/assets/` sí se pueden guardar, porque llevan *hash*.
5. **DNS:** el registro del dominio en **Proxied** (nube naranja).
6. **Firewall: 80 y 443 solo desde Cloudflare.** Así nadie ataca el servidor directo por su IP. Se hace en **DigitalOcean → Networking → Firewalls → Create Firewall**, que filtra antes de llegar al Droplet y admite varias direcciones por regla (en Forge sería una regla por rango).
   - *Inbound*:
     - **SSH (22)** con *All IPv4/All IPv6*, porque Forge entra por ahí.
     - **HTTP (80)** y **HTTPS (443)** con los 22 rangos de Cloudflare, IPv4 e IPv6 (los de `ProxiesConfiables::CLOUDFLARE`, https://www.cloudflare.com/ips/).
   - *Outbound*: **las que trae, sin tocar**. Sin ellas no salen correos, respaldos ni avisos a Sentry.
   - *Apply to Droplets*: el de la campaña.
   - Comprobar:
     - Desde fuera, `IP:80` e `IP:443` no responden.
     - Desde el servidor salen `smtp.resend.com:2465`, Spaces, Sentry, forge.laravel.com y github.com.
   - **Además, *Authenticated Origin Pulls*:** Cloudflare presenta un certificado de cliente y Nginx rechaza (400) las conexiones que no lo traen, aunque el firewall falle. **Orden obligatorio**, porque al revés el sitio se cae:
     1. **Cloudflare → SSL/TLS → Origin Server → Authenticated Origin Pulls → *Global*** encendido. *Zone-level* y *Per-hostname* quedan apagados.
     2. En el servidor, como usuario `forge` (no pide *sudo*):
        `curl -fsS -o ~/cloudflare-origin-pull.pem https://developers.cloudflare.com/ssl/static/authenticated_origin_pull_ca.pem`
        Debe decir `CN = origin-pull.cloudflare.net` en `openssl x509 -in ~/cloudflare-origin-pull.pem -noout -subject`.
     3. **Forge → Site → Nginx** (la configuración general, §8.2), debajo de `ssl_dhparam`:
        `ssl_client_certificate /home/forge/cloudflare-origin-pull.pem;` y `ssl_verify_client on;`
     4. Comprobar:
        - Por Cloudflare responde 200.
        - Desde el servidor, `curl -sk --resolve <dominio>:443:127.0.0.1 https://<dominio>/up` responde **400 "No required SSL certificate was sent"**.
     - Para deshacerlo, se borran las dos líneas de Nginx.
   - **Límite de *Global*:** el certificado es el mismo para todos los clientes de Cloudflare. Detiene a todo lo que no venga de Cloudflare, pero no a otra cuenta de Cloudflare que apunte su dominio a esta IP. Ante eso responde la app: `trustHosts` devuelve 400 a cualquier dominio distinto del de `APP_URL`. *Zone-level*, con un certificado de cliente propio subido a Cloudflare, cierra también ese caso. Es una mejora pendiente para los servidores de campaña.
7. **Comprobar:**
   - Un ingreso fallido aparece en Auditoría con la IP real del celular, no con una de Cloudflare.
   - `curl -kI https://<IP del Droplet>` no responde (firewall). Aunque respondiera, la app rechaza con 400 cualquier dominio distinto al de `APP_URL` (`trustHosts`).
   - Desde Cloudflare solo se aceptan `X-Forwarded-For` y `X-Forwarded-Proto`: un `X-Forwarded-Host` enviado por el cliente no cambia el dominio de los enlaces.
   - `curl -sI https://dominio/sw.js` trae `cf-cache-status: BYPASS` (o `DYNAMIC`).
8. **Durante una prueba de estrés:** *Bot Fight Mode* apagado; si no, bloquea a k6. En campaña, el plan Pro agrega las reglas administradas del WAF.

Si Cloudflare cambia sus rangos, se actualizan en `ProxiesConfiables` y en el firewall.

## 8. Ajustes de PHP, Nginx y PostgreSQL

### 8.1 PHP (Server → Runtime → PHP)

| Ajuste | Valor | Dónde |
|---|---|---|
| `upload_max_filesize` / `post_max_size` | 12M | *Max file upload size* (importación ≤ 9 MB, E-14 ≤ 2,5 MB con foto ≤ 1,5 MB) |
| `max_execution_time` | **60** (Forge trae 30) | *Max execution time* (exportaciones e importación grandes) |
| OPcache de producción | **Encendido** (Forge lo trae apagado) | *OPcache*. Es seguro con *zero downtime*: cada versión usa rutas nuevas. |
| `memory_limit` | 512M (Forge) | *Edit PHP-FPM configuration*. Es un tope por proceso, no un consumo. |
| `pm.*` | ver abajo | *Edit PHP pool configuration* |
| `opcache.jit` | `tracing` (`opcache.jit_buffer_size=64M`), solo si se migran datos del sistema anterior | *Edit PHP-FPM configuration*. Baja de ≈ 2 s a ≈ 0,5 s el primer ingreso de cada cuenta importada (RF-SIS-10, doc 10 §3). |
| Extensión `pdo_sqlite` | viene con PHP | Solo para `legado:importar` (doc 10) |

Pool de PHP-FPM para 4 GB, validado con el simulacro (doc 08 §8.1: memoria holgada con 1.000 testigos). Forge trae `max_children = 20` y 1–3 procesos de reserva. Para 8 GB, `pm.max_children` sube a ≈ 80 (sin medir todavía).

```ini
pm = dynamic
pm.max_children = 35
pm.start_servers = 8
pm.min_spare_servers = 4
pm.max_spare_servers = 12
pm.max_requests = 500
```

- `max_children`: 35 procesos de unos 60 MB son ≈ 2,1 GB; queda RAM para PostgreSQL, Redis y el sistema.
- Procesos de reserva: los picos (cierre de mesas) se atienden sin crear procesos sobre la marcha.
- `max_requests`: recicla cada proceso para que la memoria no crezca. Quitar el `;` inicial que trae Forge.
- PostgreSQL acepta 100 conexiones por defecto, así que caben los 35 procesos más el scheduler.

### 8.2 Nginx (Site → configuración del site)

Forge tiene dos archivos. El del **dominio** es un envoltorio (`listen 443`, certificado, `root …/current/public`) que incluye `forge-conf/<site>/site.conf`, y **no se toca**. Se edita el del **site**: sobre lo que trae Forge, se quitan sus tres `add_header` y se agrega lo siguiente.

```nginx
# Las cabeceras de seguridad las envía la aplicación (doc 09 §8.2), no Nginx.
# (Quitar: add_header X-Frame-Options "SAMEORIGIN"; X-XSS-Protection; X-Content-Type-Options.)

# Importación de Excel (≤ 9 MB) y E-14 con foto (≤ 2,5 MB).
client_max_body_size 12M;

# App sin señal: el service worker nunca se guarda en caché, así los celulares reciben cada versión nueva.
location = /sw.js {
    add_header Cache-Control "no-cache";
    add_header X-Content-Type-Options "nosniff";
    try_files $uri =404;
}

# Archivos del frontend con hash en el nombre: nunca cambian, el navegador los guarda un año.
location /build/assets/ {
    add_header Cache-Control "public, max-age=31536000, immutable";
    add_header X-Content-Type-Options "nosniff";
    access_log off;
    try_files $uri =404;
}
```

- **Las cabeceras de seguridad** las emite Laravel (`CabecerasSeguridad`), para tenerlas también en local. Las de Forge chocan con ellas: `X-Frame-Options` llegaba dos veces (`DENY` de la app y `SAMEORIGIN` de Nginx), y con dos valores distintos algunos navegadores ignoran ambos. Comprobar con `curl -sI https://dominio/login`: debe salir un solo `x-frame-options: DENY`.
- **`server_tokens off`** ya lo trae el archivo del dominio.
- **La app sin señal** solo funciona con HTTPS (o en `localhost`).

### 8.3 PostgreSQL

| Ajuste | Valor | Nota |
|---|---|---|
| `shared_buffers` | 25 % de la RAM | `postgresql.conf` (opcional) |
| Extensión `pg_trgm` | la crea la migración (`CREATE EXTENSION IF NOT EXISTS pg_trgm`) | Es confiable: basta con que el usuario de la base tenga permiso `CREATE` (doc 04 §2.5) |
| Colación ICU | `es-x-icu` disponible | Viene en el paquete de Ubuntu. La usa el orden alfabético español (RF-REF-11), y la revisa `campana:verificar` |
| Colación de la base | UTF-8 (`C.UTF-8`, la que crea Forge) | Con la colación `C`, `lower()` solo cambia la A-Z y los nombres repetidos con Ñ o tildes no se detectan. `campana:verificar` falla si la base no pasa a minúsculas la Ñ y las tildes |

## 9. Respaldos y restauración

- **Automáticos** (RF-SIS-05):
  - `spatie/laravel-backup`, programado en el *scheduler*: por defecto a diario a las 02:00 hora Colombia (07:00 UTC), o cada `RESPALDO_CADA_HORAS`.
  - Genera un zip cifrado (`BACKUP_ARCHIVE_PASSWORD`, AES-256) con el `pg_dump` de la base y `storage/app/private` (fotos).
  - Las tablas `sessions`, `cache` y `cache_locks` van sin contenido.
  - El zip se verifica antes de guardarlo, y sus temporales (`storage/app/backup-temp`) se crean con permisos `0600`/`0700`.
- **Destinos:**
  - Disco `respaldos` (`storage/app/respaldos`, archivos `0600`).
  - Spaces (disco `s3`, privado; **MEJORA-05**), si `AWS_BUCKET` está definido.
  - Carpeta en ambos: el nombre de la campaña sin espacios (`"ELECTUM DATA Pruebas"` ⇒ `electum-data-pruebas`; `electum` si no deja letras ni números). Si se cambia `APP_NAME`, los respaldos anteriores quedan en la carpeta vieja: la limpieza ya no los toca, hay que borrarlos a mano, y la revisión avisa hasta el primer respaldo en la carpeta nueva.
- **Bucket de Spaces:**
  - **Standard Storage**, porque *Cold Storage* cobra 30 días mínimos por archivo y restaura más lento. Sin CDN. *File listing* **Restricted**.
  - Llave de acceso **limitada a ese bucket**, con permiso de lectura, escritura y borrado.
- **Retención:**
  - `backup:clean` (03:30) conserva en Spaces los `RESPALDOS_CONSERVAR` (30) más recientes y en el servidor los `RESPALDOS_CONSERVAR_LOCAL` (7).
  - Cada respaldo trae todas las fotos (≈ 0,5–1 MB por E-14):

    | Campaña | Fotos | 7 respaldos locales |
    |---|---|---|
    | Municipal pequeña (200 mesas) | ≈ 0,2 GB | ≈ 1,5 GB |
    | Municipal grande (1.500) | ≈ 1,5 GB | ≈ 10 GB |
    | Departamental grande (15.000) | ≈ 12 GB | ≈ 84 GB |

  - Para campañas departamentales: `RESPALDOS_CONSERVAR_LOCAL=2`.
  - Después del Día E, revisar el espacio libre (`df -h`). Si un destino no deja borrar (por ejemplo, una llave de Spaces sin permiso de borrado), la limpieza falla y avisa.
- **Revisión:**
  - `backup:monitor` (04:00) avisa por correo a `BACKUP_CORREO` si el último respaldo tiene más del período + 1 día. Un respaldo o una limpieza fallidos también avisan.
  - Sin `BACKUP_CORREO` no se envía nada; hay que revisar con `php artisan backup:list`. Esa salida muestra la edad en días: "0.00 (hace 20 segundos)" es normal.
- **Verificación:** `campana:verificar` (en el despliegue) falla si hay Spaces sin `BACKUP_ARCHIVE_PASSWORD`, y advierte si no hay contraseña en producción.
- **Manual:** `php artisan backup:run` (Site → Commands). Solo la base: `--only-db`.
- **Adicional:** *Droplet backups* semanales de DigitalOcean (imagen completa del servidor; no ocupa su disco).
- **Restauración** (probada en local con una base vacía; repetir en el servidor de pruebas antes de producción):
  1. `php artisan down`.
  2. Descargar el zip desde Spaces (o tomarlo de `storage/app/respaldos/<campaña>/`) y descomprimirlo con la contraseña. El cifrado es AES-256, que `unzip` no abre: usar `7z x respaldo.zip` (paquete `p7zip-full`).
  3. Sobre una base vacía (`dropdb`/`createdb` con el mismo dueño): `psql -v ON_ERROR_STOP=1 -U <usuario> -d <base> -f db-dumps/postgresql-<base>.sql`. El volcado crea la extensión `pg_trgm` y usa la colación `es-x-icu` (§8.3).
  4. Copiar `private/*` del zip a `storage/app/private/` (dueño `forge`, archivos `0600`).
  5. `php artisan migrate --force` (por si el respaldo es anterior a la última versión), `php artisan campana:verificar` y `php artisan optimize:clear && php artisan up`.
  6. Todas las sesiones quedan cerradas, porque la tabla de sesiones se respalda vacía: los usuarios vuelven a ingresar.

## 10. Monitoreo y registros

- **DigitalOcean → Monitoring → alert policies** para el Droplet, al correo del responsable:
  - CPU > 80 % durante 5 min.
  - Memoria > 85 % durante 5 min.
  - Disco > 80 %.

  Es gratis. Forge Growth no trae monitoreo de servidor.
- **Forge → heartbeat del scheduler** (§5, paso 11): avisa si las tareas programadas se detienen.
- **Salud:** Forge (monitor del site) y DigitalOcean (*Uptime check*) usan el endpoint estándar `https://dominio/up` (RF-SIS-01). No existe `/salud`.
- **Logs de Laravel:** `storage/logs/laravel-AAAA-MM-DD.log`, 14 días. Desde Site → Commands: `tail -n 60 $(ls -t storage/logs/*.log | head -1)`.
- **Errores en vivo: Sentry** (RNF-11), con `SENTRY_LARAVEL_DSN` y `VITE_SENTRY_DSN` (§6). Los mismos dos proyectos sirven para todas las campañas: los errores del servidor llevan el nombre del Droplet y los del navegador la dirección (dominio y ruta) de la campaña.
  - **Sin datos personales:** no salen usuario, cookies, cabeceras, formularios, parámetros de la URL ni valores de SQL, y en los mensajes se enmascaran cédulas, teléfonos y correos (`App\Support\MonitoreoErrores` y `resources/js/lib/errores.ts`).
  - **No se reportan los errores esperados:** validación, 403, 404, 419, 429 y sesión vencida.
  - **El SDK del navegador (≈ 140 KB comprimido)** solo se descarga si hay DSN y nunca entra en la descarga anticipada de la app sin señal.
  - **`VITE_SENTRY_DSN` se compila en el frontend:** después de cambiarlo hay que desplegar, no basta con `optimize`.
  - **Las alertas de errores nuevos** se configuran en Sentry; las envía Sentry, sin gastar el cupo de Resend.

## 11. Checklist de salida a producción

- [ ] `APP_DEBUG=false`, `APP_ENV=production`, `APP_KEY` generado; `.env` sin valores de desarrollo (nada de PostgreSQL 5433 ni Redis 6380 del `.env.example`).
- [ ] HTTPS activo con redirección HTTP→HTTPS; HSTS presente.
- [ ] Un solo `X-Frame-Options: DENY` (sin las cabeceras de Nginx); `/sw.js` con `no-cache`.
- [ ] `robots.txt` y `X-Robots-Tag` presentes.
- [ ] Administrador inicial creado y contraseña cambiada; credencial guardada en el gestor.
- [ ] Municipio predeterminado correcto; puestos, mesas, barrios y responsabilidades cargados.
- [ ] Respaldo manual exitoso en los dos destinos y restauración probada.
- [ ] Scheduler cada minuto con heartbeat (`schedule:list` muestra los respaldos).
- [ ] Firewall: solo 22/80/443, comprobado desde fuera.
- [ ] *Deploy key* de solo lectura; la llave del servidor ya no está en la cuenta de GitHub.
- [ ] *Push to deploy* apagado; `set -e` en el script.
- [ ] Correo de prueba recibido (`MAIL_PORT=2465`) con SPF, DKIM y DMARC en PASS.
- [ ] Si va detrás de Cloudflare: §7.3 completo (IP real en Auditoría, firewall de DigitalOcean solo para Cloudflare, *Authenticated Origin Pulls* con 400 directo, `sw.js` sin caché, Let's Encrypt por DNS-01).
- [ ] Alertas de DigitalOcean creadas; verificación en dos pasos en todas las cuentas.
- [ ] Prueba en celular real: registrar, importar, exportar, instalar la app y abrirla sin señal.
- [ ] Política de tratamiento de datos de la campaña publicada o entregada (Ley 1581).

## 12. Runbook del Día E

| Cuándo | Acción |
|---|---|
| D-7 | Candidatos del E-14 cargados en el orden del tarjetón; testigos con acceso entregado; mesas por puesto definidas. |
| D-3 | **Ampliar el servidor** (procedimiento abajo) y respaldo manual. |
| D-2 | **Simulacro** con todos los testigos (o carga sintética): reportar una mesa de prueba con foto, probar modo avión. Después, borrar los reportes de prueba (`DELETE` controlado o restauración del respaldo previo). |
| D-1 | Congelar despliegues. Verificar que cada testigo abrió la app con señal (instaló la PWA). Pedir a los testigos que **ingresen en la mañana del Día E** y no al cierre: el ingreso es lo que más CPU consume (doc 08 §8.1). `RESPALDO_CADA_HORAS=3` y `php artisan optimize`. |
| Día E | Monitorear CPU, RAM y errores; tablero abierto; soporte telefónico a testigos (restablecer acceso desde Testigos). Con respaldos cada 3 horas, una falla grave pierde a lo sumo 3 horas de fotos. Los E-14 físicos y los publicados por la Registraduría siguen siendo la referencia. |
| D+1 | Exportar el Excel del Día E; respaldo manual; `RESPALDO_CADA_HORAS=24`; volver al tamaño normal. |

**Ampliar (D-3), de noche y con poco uso.** Forge no cambia el tamaño de un Droplet:
1. Respaldo manual: `php artisan backup:run`.
2. DigitalOcean → el Droplet → *Power* → *Turn off*. La app queda fuera de servicio unos minutos.
3. *Resize* → **CPU and RAM only** → 4 vCPU / 8 GB. Solo así se puede volver al tamaño anterior; si se amplía el disco, ya no se puede bajar.
4. *Power* → *Turn on*. Comprobar `https://dominio/up` y el ingreso.
5. Forge → Runtime → PHP → *Edit PHP pool configuration*: `pm.max_children` ≈ 80 (y reserva proporcional).

**Volver al tamaño normal (D+1):**
1. **Primero** bajar `pm.max_children` a 35. Si se reduce la RAM antes, el servidor se puede quedar sin memoria.
2. Apagar, *Resize* a 2 vCPU / 4 GB, encender y comprobar.

## 13. Montar la app para otra campaña

1. **El dominio lo compra la campaña** (uno por campaña, nunca un subdominio de `electum.com.co`) y se agrega a Cloudflare (§5, paso 4).
2. Forge → *New server* con la misma receta (§5, pasos 1–3), con su **propia red privada**.
3. Site con el **mismo repositorio**, *deploy key* nueva, *Push to deploy* apagado y un `.env` nuevo con la plantilla de §6:
   - `APP_NAME` de la campaña (es su carpeta en Spaces), `APP_URL` y `MUNICIPIO_PREDETERMINADO`.
   - Base de datos y contraseñas nuevas, `APP_KEY` nuevo y su propio `BACKUP_ARCHIVE_PASSWORD`.
   - Mismo bucket y misma llave de Spaces.
4. Desplegar; después `db:seed --force` y `campana:instalar` (contraseña nueva y distinta). Borrar de GitHub la llave del servidor.
5. Ajustes de §8, scheduler, alertas y respaldos (§5, pasos 10–16), y el checklist de §11.
6. Cargar listas y usuarios propios. Si el municipio de la campaña es otro (no San Martín):
   - **Antes de desplegar**, en local: conseguir los datos geográficos de sus veredas y barrios (alcaldía, IGAC o DANE; doc 04 §7.5), generar el archivo con `php artisan mapas:importar`, revisarlo con `php artisan mapas:validar` y subirlo al repositorio. Sin archivo, la app funciona igual y el mapa muestra solo los rankings. Si el departamento no es el Meta, también va el archivo del departamento por municipios (`--municipios`, capa del DANE).
   - `MUNICIPIO_PREDETERMINADO="Departamento/Municipio"` en el `.env`: con eso cambian solos los títulos del mapa, el municipio preseleccionado en los formularios y la plantilla de Excel. `php artisan campana:verificar` confirma que existe.
   - En Listas, elegir el municipio y cargar sus puestos de votación (luego las mesas de cada uno) y sus barrios y veredas: con mapa, el botón "Cargar los oficiales de {municipio}"; sin mapa, pegándolos. Los barrios son por municipio: una campaña departamental carga los de cada municipio que necesite, y en un municipio sin barrios cargados el barrio se escribe a mano.
7. Registrar la instalación en el inventario: campaña, dominio, IP, Droplet, red privada, carpeta de respaldos y fecha de montaje.
8. Para actualizar el código, desplegar en cada servidor; nunca durante un Día E de alguna campaña.

## 14. Cierre de una campaña

1. Exportar lo necesario a Excel (base, informes, testigos, Día E).
2. Respaldo final y entrega segura al responsable de los datos.
3. Destruir el Droplet y su red privada en Forge/DigitalOcean, y eliminar el site.
4. Borrar la carpeta de la campaña en Spaces según la política de tratamiento de datos (Ley 1581).
5. Borrar la *deploy key* del servidor en GitHub.
