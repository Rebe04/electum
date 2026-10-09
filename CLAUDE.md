# CLAUDE.md — Referenciados (Electo)

Guía para Claude Code y para cualquier desarrollador que trabaje en este repositorio.

## 1. Qué es este proyecto

**Referenciados** es una aplicación web *mobile first* para campañas políticas en Colombia. Permite:

- Registrar **referenciados** (votantes) desde el celular, con control de **cédulas duplicadas** entre líderes.
- Gestionar la jerarquía **Administrador → Coordinador → Líder**, más el rol **Testigo** electoral.
- Cargar personas desde **Excel/CSV** con revisión previa, generar **informes** y **exportar a Excel**.
- Gestionar **testigos electorales** (puesto, mesas, responsabilidad) y su **cobertura de mesas**.
- El **día de la elección (Día E)**: los testigos reportan el **formulario E-14** (foto + votos) desde el celular, **incluso sin señal** (cola offline), y la campaña ve un **tablero consolidado** con alertas.
- **Auditoría** completa de acciones y **respaldos** automáticos.

Regla de negocio de despliegue: **una instalación por campaña** (servidor, dominio, base de datos y administrador propios). Los datos de campañas distintas nunca se mezclan.

## 2. Estado del repositorio

El repositorio **es** el proyecto Laravel (instalado en la raíz, se crea en la Fase 0):

| Ruta | Qué es |
|---|---|
| `app/`, `bootstrap/`, `config/`, `database/`, `public/`, `resources/`, `routes/`, `tests/`… | **Proyecto Laravel** (raíz del repositorio = raíz que despliega Forge, *web directory* `/public`). |
| `doc/` | Especificación (SDD) y plan de desarrollo. **Leer antes de programar.** |
| `legacy/referenciados-app/` | **Sistema de referencia (legado)** en Node.js 22 puro + SQLite + SPA vanilla JS. Es la **fuente de verdad funcional**. No se modifica; solo se consulta. **No se versiona en git** (se extrae localmente de `legacy/referenciados-app.zip`). Excluido de Tailwind, ESLint, Prettier y PHPStan. |
| `legacy/referenciados-app.zip` | Copia original del legado (no se versiona en git). |

Objetivo actual: **portar el sistema a Laravel con paridad funcional total** ("no se pierde ni un detalle") y desplegarlo con **Laravel Forge en DigitalOcean**.

### Entorno de desarrollo
- Se trabaja en **WSL 2 (Ubuntu)**, con el proyecto en el sistema de archivos de Linux: `~/electo`. **Nunca** en `/mnt/c` o `/mnt/d` (muy lento y rompe la recarga de Vite).
- Editor: VS Code con la extensión *WSL* (`code .` desde Ubuntu). Claude Code se ejecuta dentro de WSL.
- Servicios locales en Ubuntu: PHP 8.4, Composer, Node 22, PostgreSQL, Redis. Guía de instalación: `doc/11-entorno-local-wsl.md`.

## 3. Stack (decidido — ver `doc/03-arquitectura-y-stack.md`)

- **Backend:** Laravel 13 (13.35 instalado), PHP 8.4, Pest 5 para pruebas, Pint, Larastan.
- **Frontend:** Inertia.js 3 (inertia-laravel 3.5, `@inertiajs/react` 3) + React 19 + TypeScript + Tailwind CSS 4 + shadcn/ui (React starter kit oficial de Laravel), Vite.
- **Base de datos:** PostgreSQL 16/17 (índices únicos parciales y por expresión, `AT TIME ZONE`, `STRING_AGG`).
- **Caché / rate limiting:** Redis (instalado por Forge). Sesiones en driver `database`.
- **Excel:** `openspout/openspout` (lectura y escritura en streaming).
- **Respaldos:** `spatie/laravel-backup` → DigitalOcean Spaces (S3).
- **Seguridad:** cabeceras/CSP con nonce (`spatie/laravel-csp` o middleware propio), Argon2id para contraseñas.
- **PWA:** manifest + service worker (vite-plugin-pwa) para que el testigo abra la app sin señal; cola offline en IndexedDB.
- **Infraestructura:** DigitalOcean Droplet (Ubuntu 24.04) aprovisionado por Laravel Forge (Nginx, PHP-FPM, PostgreSQL, Redis, Let's Encrypt, scheduler).

## 4. Metodología: SDD (Spec-Driven Development)

1. **Spec primero.** Todo cambio parte de un requisito con ID en `doc/02-especificacion-funcional.md` (`RF-xxx`, `RN-xxx`, `RNF-xxx`). Si algo no está especificado, se especifica antes de programarlo.
2. **Plan.** `doc/07-plan-de-desarrollo.md` define fases, tareas y criterios de terminado (DoD).
3. **Pruebas primero (TDD).** Cada requisito tiene pruebas Pest que lo verifican (`doc/08-pruebas.md` mapea las 105 verificaciones del legado). Se escribe la prueba, falla, se implementa, pasa.
4. **Paridad.** Ante cualquier duda de comportamiento, **el código de `legacy/referenciados-app/` manda**. Citar el archivo/línea de origen en el PR (ej. `server/routes/referidos.js:186`).
5. **Mejoras** sobre el legado solo si están marcadas como `MEJORA` en la spec.

## 5. Convenciones de código

- **Idioma del dominio: español.** Tablas, columnas, modelos, rutas URL, textos de UI, mensajes de error y acciones de auditoría en español, tal como el legado (`referidos`, `lider_id`, `cruce_resuelto`). Plomería del framework en inglés según convención Laravel (`ReferidoController@store`, `FormRequest`, `Policy`).
- **Mensajes al usuario:** copiar **literalmente** los textos del legado (están en la spec). Tono "usted".
- **Zona horaria:** se guarda todo en **UTC** (`timestamptz`); se muestra en **America/Bogota** (UTC-5, sin horario de verano). Agrupaciones por día con `AT TIME ZONE 'America/Bogota'`.
- **Alcance (quién ve qué):** siempre vía *scopes* Eloquent (`Referido::visiblePara($usuario)`) y *Policies*. Nunca filtrar solo en el frontend. Registro fuera de alcance ⇒ **404** (no 403), igual que el legado.
- **Auditoría:** toda acción relevante llama a `Auditoria::registrar($usuario, 'accion', 'detalle', $ip)`; el detalle se corta a 2000 caracteres. Lista de acciones en la spec.
- **Validación:** `FormRequest` + reglas propias (`Cedula`, `Telefono`, `TextoNormalizado`, `Mesas`) que **normalizan** como el legado (cédula sin puntos ni ceros a la izquierda, teléfono sin `57`, espacios colapsados).
- **Controladores delgados**, lógica en `app/Services/` (Duplicados, Importacion, Informes, Cobertura, DiaE, ExcelWriter) y `app/Support/`.
- **Frontend:** páginas Inertia en `resources/js/pages/<Modulo>/`, componentes en `resources/js/components/`, tipos en `resources/js/types/`. Mobile first: diseñar a 360 px y ampliar con `sm:`/`md:`/`lg:`. Objetivos táctiles ≥ 44 px, inputs ≥ 46 px y fuente 16 px.
- **Sin estilos en línea en HTML** (CSP estricta). Anchos dinámicos de barras: vía `style` de React (CSSOM, permitido).
- PHP: `declare(strict_types=1);`, tipado completo, Pint (preset laravel), Larastan nivel 7.
- TS: `strict: true`, ESLint + Prettier del starter kit.

## 6. Comandos habituales (en la raíz del repositorio, dentro de WSL)

```bash
composer install && npm ci
cp .env.example .env && php artisan key:generate
php artisan migrate --seed            # crea esquema, municipios y responsabilidades
php artisan campana:instalar          # crea el administrador inicial (muestra la clave una vez)
composer run dev                      # servidor + vite + cola + logs
php artisan test                      # Pest (paridad con las 105 verificaciones del legado)
./vendor/bin/pint && ./vendor/bin/phpstan analyse
npm run lint && npm run types && npm run build
php artisan campana:crear-admin admin "Nombre"   # crear/restablecer administrador
php artisan backup:run                # respaldo manual
```

Sistema legado (solo para comparar comportamiento): `cd legacy/referenciados-app && npm test && PORT=3100 npm start` (Node 22+; puerto 3100 para no chocar con Laravel).

## 7. Reglas que nunca se rompen

- Los **líderes no exportan** ni ven con quién está un duplicado; nunca exponer `otros`, nombres de otros líderes ni fichas a un líder.
- El **testigo** solo accede a: Mis mesas, reporte E-14, candidatos activos, Mi cuenta, salir.
- Contraseña temporal obligatoria de cambiar; mientras `cambiar_clave = true` todo responde "Debe cambiar su contraseña." salvo cuenta/salir.
- Desactivar un usuario o retirar un testigo **cierra sus sesiones al instante**.
- Nada se borra si tiene registros asociados (se desactiva); los descartes no borran.
- Las fotos (fichas y E-14) **nunca** son públicas: disco privado y entrega por controlador con permisos, `Cache-Control: private, no-store`.
- `noindex, nofollow` en todo; HTTPS obligatorio.
- Datos personales (Ley 1581 de 2012): casilla de autorización cuando `AUTORIZACION_DATOS=1`.

## 8. Documentación

`doc/README.md` es el índice. Orden de lectura recomendado: 11 (entorno) → 01 → 02 → 03 → 04 → 05 → 06 → 07 → 08 → 09 (→ 10 solo si hay datos que migrar).
