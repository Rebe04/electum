# 09 · Despliegue con Laravel Forge en DigitalOcean

Despliegue con Forge (Nginx + PHP-FPM + PostgreSQL + Redis). El sistema anterior no está en el repositorio. Regla: **un servidor (Droplet) y un site por campaña** (RN-01). Forge administra todos los servidores desde una sola cuenta.

## 1. Arquitectura de despliegue

```
Usuarios (celular) ──HTTPS──► DigitalOcean Droplet (Ubuntu 24.04, aprovisionado por Forge)
                                ├─ Nginx (TLS Let's Encrypt gestionado por Forge)
                                ├─ PHP 8.4-FPM  → Laravel (raíz del repositorio, /public)
                                ├─ PostgreSQL 16/17 (local, sin acceso remoto)
                                ├─ Redis (caché, rate limiting, colas)
                                ├─ Scheduler (cron cada minuto → schedule:run)
                                └─ storage/app/private (fotos)
                              DigitalOcean Spaces (privado) ◄── respaldos diarios (spatie/laravel-backup)
                              GitHub (repositorio) ──► Forge deploy (push a main o manual)
```

## 2. Dimensionamiento

| Momento | Droplet | Notas |
|---|---|---|
| Operación normal (cientos de líderes) | Basic 2 GB RAM / 1 vCPU / 50 GB SSD | Holgado para registro, informes y exportaciones. |
| Semana del Día E | 4 GB RAM / 2 vCPU (o más según testigos) | **Redimensionar solo CPU/RAM** (no disco) para poder volver al tamaño anterior después. |
| Región | La más cercana a Colombia disponible (NYC o ATL) | Menor latencia desde Colombia. |

Spaces: un bucket **privado** por cuenta, con prefijo por campaña (`campana-x/`), y política de ciclo de vida acorde a la retención.

## 3. Estructura del repositorio y Forge

La raíz del repositorio **es** el proyecto Laravel (con `doc/` como carpeta adicional). En Forge:

- **Web directory**: `/public` (valor por defecto de Forge).
- El *deploy script* trabaja en la raíz del site, sin `cd` adicionales.
- `doc/` se despliega pero no es accesible por web (está fuera de `public/`). Si se quiere aligerar el servidor, el deploy script puede quitarla tras el `git pull`; no es necesario.

## 4. Paso a paso (staging y producción)

1. **DigitalOcean**: crear un token de API (lectura/escritura) y un bucket de Spaces privado con sus llaves de acceso.
2. **Forge → Server providers**: conectar DigitalOcean con el token.
3. **Forge → New server**:
   - Tipo: *App server*. Proveedor: DigitalOcean. Región y tamaño según §2. Ubuntu 24.04.
   - PHP 8.4. Base de datos: **PostgreSQL** (16 o 17). Redis incluido.
   - Guardar las credenciales de BD y sudo que muestra Forge en el gestor de contraseñas.
4. **Forge → Server → Database**: crear la base `referenciados` y un usuario propio (no usar `forge` en producción).
5. **Forge → Site**: dominio `referenciados.midominio.com` (registro **A** en el DNS hacia la IP del Droplet), tipo Laravel, *web directory* `/public`, PHP 8.4.
6. **Repositorio**: conectar GitHub, rama `main`, sin instalar dependencias en la creación (se hace en el deploy).
7. **SSL**: Let's Encrypt (Forge) con renovación automática.
8. **Environment** (`.env`, ver §5). `php artisan key:generate` desde *Commands* la primera vez.
9. **Deploy script** (§6) y primer despliegue.
10. **Commands** (Forge): `php artisan migrate --force --seed` y luego `php artisan campana:instalar` ⇒ copiar la contraseña del administrador que se muestra **una sola vez**.
11. **Scheduler**: activar el cron de Laravel (`php artisan schedule:run` cada minuto).
12. **Queue worker** (opcional): si `QUEUE_CONNECTION=redis`, crear un *daemon* `php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600`.
13. **PHP y Nginx** (§7): límites de subida y FPM.
14. **Firewall** (Forge → Network): solo 22, 80, 443. PostgreSQL y Redis sin exposición pública.
15. **Monitoreo** (§9) y **respaldos** (§8). Hacer un respaldo manual y una **restauración de prueba** antes de abrir a usuarios.
16. Activar **despliegue automático** en `main` solo en staging; en producción desplegar manualmente (y nunca el Día E).

## 5. Variables de entorno (producción)

```dotenv
APP_NAME="ELECTUM DATA"   # nombre visible (título, Excel, manifest)
APP_ENV=production
APP_KEY=base64:...
APP_DEBUG=false
APP_URL=https://referenciados.midominio.com
APP_TIMEZONE=UTC
APP_LOCALE=es
APP_FALLBACK_LOCALE=es

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=referenciados
DB_USERNAME=referenciados
DB_PASSWORD=********

SESSION_DRIVER=database
SESSION_LIFETIME=480            # minutos de inactividad (8 h)
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=strict
SESSION_HTTP_ONLY=true

CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1

HASH_DRIVER=argon2id
# Tiempo mínimo de un ingreso fallido (µs). Medir Argon2id en el droplet y fijarlo apenas por encima:
# cada ingreso fallido ocupa un worker de PHP-FPM durante este tiempo (1 s por defecto).
AUTH_TIMEBOX_DURATION=1000000
FILESYSTEM_DISK=local

# Campaña (se leen con env() y valores por defecto en config/campana.php)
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

# Respaldos en DigitalOcean Spaces (disco "s3"; sin AWS_BUCKET solo se respalda en el servidor)
AWS_ACCESS_KEY_ID=...
AWS_SECRET_ACCESS_KEY=...
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=referenciados-respaldos
AWS_ENDPOINT=https://nyc3.digitaloceanspaces.com
AWS_USE_PATH_STYLE_ENDPOINT=false
BACKUP_ARCHIVE_PASSWORD=********   # cifrado del zip de respaldo (obligatorio con Spaces)
BACKUP_CORREO=                      # aviso de respaldo fallido o viejo (vacío = sin aviso; necesita MAIL_*)
```

## 6. Deploy script

```bash
cd $FORGE_SITE_PATH

git pull origin $FORGE_SITE_BRANCH

$FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader

npm ci
npm run build

$FORGE_PHP artisan down --retry=15 --refresh=15 || true
$FORGE_PHP artisan migrate --force
$FORGE_PHP artisan optimize
$FORGE_PHP artisan campana:verificar   # verifica el municipio predeterminado; si falla, el sitio queda en mantenimiento
$FORGE_PHP artisan storage:link || true
$FORGE_PHP artisan queue:restart || true
$FORGE_PHP artisan up

( flock -w 10 9 || exit 1
    echo 'Restarting FPM...'; sudo -S service $FORGE_PHP_FPM reload ) 9>/tmp/fpmlock
```

- Si la cuenta de Forge ofrece **despliegues sin caída (zero-downtime)**, activarlos y eliminar `down/up`.
- Antes de un despliegue con migraciones: `php artisan backup:run --only-db`.
- El *service worker* usa nombres con *hash*; no requiere invalidación manual.

## 7. Ajustes de PHP, Nginx y PostgreSQL

| Ajuste | Valor | Dónde |
|---|---|---|
| `upload_max_filesize` | 10M | Forge → Server → PHP → Max file upload size |
| `post_max_size` | 12M | Ídem (importación ≤ 9 MB, reporte E-14 ≤ 2,5 MB con foto ≤ 1,5 MB) |
| `client_max_body_size` (Nginx) | 12M | Forge → Site → Nginx config |
| `memory_limit` | 256M | PHP (exportaciones/importación de 5.000 filas) |
| `max_execution_time` | 60 | PHP (tiempo máximo por petición) |
| PHP-FPM `pm.max_children` | 2 GB ≈ 15 · 4 GB ≈ 35 | Forge → PHP-FPM config (calcular ~60 MB por proceso) |
| OPcache | activado (por defecto en Forge) | — |
| `opcache.jit` | `tracing` (`opcache.jit_buffer_size=64M`) — solo si se migran datos del sistema anterior | Forge → PHP → Edit FPM Configuration. Baja de ≈ 2 s a ≈ 0,5 s el primer ingreso de cada cuenta importada (RF-SIS-10, doc 10 §3) |
| Extensión `pdo_sqlite` | viene con PHP en Forge | Solo para `legado:importar` (doc 10) |
| PostgreSQL `shared_buffers` | 25 % de la RAM | `postgresql.conf` (opcional) |
| Extensión `pg_trgm` | la crea la migración (`CREATE EXTENSION IF NOT EXISTS pg_trgm`); es confiable, basta con que el usuario de la base tenga permiso `CREATE` sobre ella | Viene en el paquete de PostgreSQL de Ubuntu; índices de búsqueda de referidos (doc 04 §2.5) |
| PostgreSQL con ICU | colación `es-x-icu` disponible (`select 1 from pg_collation where collname = 'es-x-icu'`) | Viene en el paquete de Ubuntu; la usa el orden alfabético español (RF-REF-11) |

Cabeceras de seguridad: las emite Laravel (middleware), no Nginx, para tenerlas también en local; Nginx solo agrega `server_tokens off` (Forge ya lo trae).

Service worker (RF-SIS-08, doc 06 §8): `/sw.js` es un archivo de `public/` generado por `npm run build`. Para que los celulares reciban una versión nueva sin esperar, Nginx no debe guardarlo en caché. Agregue al bloque `server` del site, en Forge → Site → Nginx config:

```nginx
location = /sw.js {
    add_header Cache-Control "no-cache";
    try_files $uri =404;
}
```

La app sin señal solo funciona con HTTPS (o en `localhost`).

## 8. Respaldos y restauración

- **Automáticos** (RF-SIS-05): `spatie/laravel-backup` programado en el *scheduler* (por defecto diario a las 02:00 hora Colombia; `RESPALDO_CADA_HORAS`) ⇒ zip cifrado (`BACKUP_ARCHIVE_PASSWORD`, AES-256) con el `pg_dump` de la base y `storage/app/private` (fotos). Las tablas `sessions`, `cache` y `cache_locks` van sin contenido. El zip se verifica antes de guardarlo y sus temporales (`storage/app/backup-temp`) se crean `0600`/`0700`.
- **Destinos**: disco `respaldos` (`storage/app/respaldos`, archivos `0600`) y, si `AWS_BUCKET` está definido, Spaces (disco `s3`, privado; **MEJORA-05**). Carpeta: el nombre de la campaña sin espacios (`APP_NAME` ⇒ `electum-data`; `electum` si no deja letras). Si se cambia `APP_NAME`, los respaldos anteriores quedan en la carpeta vieja (la limpieza ya no los toca: borrarlos a mano) y la revisión avisa hasta el primer respaldo en la carpeta nueva.
- **Retención**: `backup:clean` (03:30) conserva en Spaces los `RESPALDOS_CONSERVAR` (30) más recientes y en el disco del servidor los `RESPALDOS_CONSERVAR_LOCAL` (7): cada respaldo trae todas las fotos. Después del Día E revise el espacio libre (`df -h`); si un destino no deja borrar (p. ej. la llave de Spaces sin permiso de borrado), la limpieza falla y avisa.
- **Revisión**: `backup:monitor` (04:00) avisa por correo a `BACKUP_CORREO` si el último respaldo tiene más del período + 1 día; un respaldo o una limpieza fallidos también avisan. Sin `BACKUP_CORREO` no se envía nada: revisar `php artisan backup:list`.
- **Verificación**: `campana:verificar` (en el deploy) falla si hay Spaces sin `BACKUP_ARCHIVE_PASSWORD` y advierte si no hay contraseña en producción.
- **Manual**: `php artisan backup:run` (Forge → Commands); solo la base: `--only-db`. Listado y estado: `php artisan backup:list`.
- **Adicional recomendado**: *Droplet backups* semanales de DigitalOcean (instantánea completa del servidor).
- **Restauración** (probada en local con una base vacía; repetir en staging antes de producción):
  1. `php artisan down`.
  2. Descargar el zip desde Spaces (o tomarlo de `storage/app/respaldos/<campaña>/`) y descomprimirlo con la contraseña: el cifrado es AES-256, que `unzip` no abre; usar `7z x respaldo.zip` (paquete `p7zip-full`).
  3. Sobre una base vacía (`dropdb`/`createdb` con el mismo dueño): `psql -v ON_ERROR_STOP=1 -U <usuario> -d <base> -f db-dumps/postgresql-<base>.sql`. El volcado crea la extensión `pg_trgm` y usa la colación `es-x-icu` (doc 09 §7).
  4. Copiar `private/*` del zip a `storage/app/private/` (dueño `forge`, archivos `0600`).
  5. `php artisan migrate --force` (por si el respaldo es anterior a la última versión), `php artisan campana:verificar`, `php artisan optimize:clear && php artisan up`.
  6. Todas las sesiones quedan cerradas (la tabla de sesiones se respalda vacía): los usuarios vuelven a ingresar.

## 9. Monitoreo y registros

- Forge: monitoreo de servidor (CPU, RAM, disco) con alertas; logs de Nginx y Laravel accesibles desde el panel.
- Forge (monitor de salud del site) y DigitalOcean (*Uptime check*) usan el endpoint estándar `https://dominio/up` (RF-SIS-01); no existe `/salud`.
- DigitalOcean: alertas de CPU > 80 % y disco > 80 %.
- Opcional: Sentry/Flare o Laravel Nightwatch para errores en producción.
- `LOG_CHANNEL=daily` con 14 días de retención.

## 10. Checklist de salida a producción

- [ ] `APP_DEBUG=false`, `APP_ENV=production`, `APP_KEY` generado.
- [ ] HTTPS activo y redirección HTTP→HTTPS; HSTS presente.
- [ ] `robots.txt` y `X-Robots-Tag` presentes.
- [ ] Administrador inicial creado y contraseña cambiada; credencial guardada en gestor.
- [ ] Municipio predeterminado correcto; puestos, mesas, barrios y responsabilidades cargados.
- [ ] Respaldo manual exitoso en Spaces y restauración probada.
- [ ] Scheduler activo (`schedule:list` muestra los respaldos).
- [ ] Firewall: solo 22/80/443.
- [ ] Prueba en celular real: registrar, importar, exportar.
- [ ] Política de tratamiento de datos de la campaña publicada/entregada (Ley 1581).

## 11. Runbook del Día E

| Cuándo | Acción |
|---|---|
| D-7 | Candidatos del E-14 cargados en el orden del tarjetón; testigos con acceso entregado; mesas por puesto definidas. |
| D-3 | Redimensionar Droplet (CPU/RAM) a 4 GB/2 vCPU o más; ajustar `pm.max_children`; respaldo manual. |
| D-2 | **Simulacro** con todos los testigos (o carga sintética): reportar una mesa de prueba con foto, probar modo avión. Borrar reportes de prueba después (`DELETE` controlado o restauración del respaldo previo). |
| D-1 | Congelar despliegues. Verificar que cada testigo abrió la app con señal (instaló la PWA). |
| Día E | Monitorear CPU/RAM y errores; tablero abierto; soporte telefónico a testigos (restablecer acceso desde Testigos). |
| D+1 | Exportar Excel del Día E; respaldo manual; redimensionar al tamaño normal. |

## 12. Montar la app para otra campaña

1. Forge → *New server* (mismo proveedor) con la misma receta (§4.3–4.4).
2. Nuevo dominio/subdominio con registro A a la nueva IP.
3. *Site* con el **mismo repositorio**, nuevo `.env` (`APP_NAME`, `MUNICIPIO_PREDETERMINADO`, BD, `APP_KEY` nuevo, prefijo propio en Spaces).
4. Deploy, `migrate --seed`, `campana:instalar` (contraseña nueva y distinta).
5. Cargar listas y usuarios propios.
6. Registrar la instalación en el inventario: campaña, dominio, IP, Droplet, bucket/prefijo de respaldos, fecha de montaje.
7. Actualizar código: desplegar en cada servidor (Forge permite desplegar varios sites; nunca durante un Día E de alguna campaña).

## 13. Cierre de una campaña

1. Exportar lo necesario a Excel (base, informes, testigos, Día E).
2. Respaldo final y entrega segura al responsable de los datos.
3. Destruir el Droplet en Forge/DigitalOcean y eliminar el site.
4. Borrar los respaldos de Spaces según la política de tratamiento de datos (Ley 1581).
