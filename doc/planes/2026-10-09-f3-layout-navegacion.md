# F3 · Layout, navegación y componentes base — Plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Reemplazar el *layout* provisional del starter kit por el marco propio de la aplicación (barra azul y menú de píldoras por rol calculado en el servidor, con la identidad visual de doc 06), y dejar listos los componentes base que usan F4–F12 y la página **Mi cuenta** (RF-CTA-01).

**Architecture:**
- El servidor decide el menú. `App\Support\MenuPrincipal` aplica el orden y los rótulos de RF-SIS-07 y filtra por Gate y por las rutas que ya existen. El resultado se comparte como prop `menu`, y `/` (`InicioController`) redirige a la primera entrada.
- El frontend usa un único `AppLayout` persistente con `MenuPildoras`.
- Los tokens de Tailwind 4 se mapean a las variables de shadcn (solo tema claro). Los componentes, con nombres en español, se construyen sobre primitivas shadcn.
- Las utilidades puras del cliente (`formato`, `navegacion`) y los componentes se prueban con Vitest (`vp test`).

**Tech Stack:** Laravel 13, Inertia 3 (inertia-laravel 3.5, @inertiajs/react 3), React 19, TypeScript strict, Tailwind CSS 4, shadcn/ui (new-york), vaul (Drawer), sonner, Vite+ (`vp check`; `vp test` = Vitest), Pest 5, PostgreSQL.

**Spec:**
- `doc/02-especificacion-funcional.md`: RF-SIS-02, RF-SIS-06, RF-SIS-07, RF-CTA-01, RF-AUT-05, RF-AUT-07, RNF-01, RNF-04, RNF-06, RNF-09.
- `doc/06-interfaz-mobile-first.md` §1–§4 y §5.12.
- `doc/03-arquitectura-y-stack.md` §7.
- `doc/05-rutas-controladores-permisos.md` §1 y §2.2.
- `doc/07-plan-de-desarrollo.md` F3.
- Pendientes de F2-bis que tocan a F3: ítems 1–15 de la memoria del proyecto `mejoras-pendientes-f2b`, copiados abajo en cada tarea.

## Decisiones tomadas (el dueño delegó el "cómo")

- **D1 · Menú completo desde ya, filtrado por rutas existentes.**
  - `MenuPrincipal` contiene las 11 entradas de RF-SIS-07 con su ruta de doc 05 §2.
  - Solo se muestran las que tienen ruta registrada (`Route::has`) y cuyo Gate concede el usuario. Así cada fase F4–F12 aparece en el menú al registrar su ruta, sin tocar el menú.
  - Mientras tanto, `/` lleva a **Mi cuenta**, la única pantalla que existe.
  - Costo si está mal: un nombre de ruta mal escrito ocultaría su entrada. Lo evita la prueba que registra las rutas con los nombres exactos de doc 05.
- **D2 · El rótulo del rol viene del servidor.** `auth.user.rol_etiqueta` (`Rol::etiqueta()`) se usa en la barra y en Mi cuenta; el cliente no traduce roles.
- **D3 · Solo tema claro (doc 06 §1).** Se quitan del starter kit:
  - el modo oscuro: `HandleAppearance`, la cookie `appearance`, el script y el estilo en línea de Blade y `use-appearance`;
  - la fuente Instrument Sans (Bunny); se usa la fuente del sistema;
  - el menú lateral: `sidebarOpen` y la cookie `sidebar_state`.
- **D4 · `Confirmar` se construye sobre `Modal`** (bottom sheet en móvil, Dialog en escritorio) en lugar de `AlertDialog`: una sola forma de modal en toda la app y sin dependencia nueva. Se actualiza doc 06 §4.
- **D5 · vaul y la CSP.** vaul inserta su CSS con un `<style>` sin nonce, igual que sonner. Por eso:
  - el plugin de `vite.config.ts` se generaliza (`sinEstiloEnLinea`) para sonner y vaul;
  - el CSS de vaul se importa en `app.css`;
  - el plugin falla en `buildEnd` si no vio un módulo que debía parchear (pendiente 10).
- **D6 · Vitest con Vite+.** `vp test` (Vitest incluido en `vite-plus`, entorno jsdom, Testing Library). `npm test` = `vp test run`. Se agrega a CI y a CLAUDE.md §6; doc 08 ya prevé Vitest para componentes.
- **D7 · Mi cuenta reutiliza `clave.update`.** El formulario "Cambiar contraseña" de Mi cuenta envía a la ruta existente (`PUT /cuenta/clave`, `throttle:6,1`). Como la clave ya es personal, el controlador responde `back()` con el aviso. No hay ruta nueva.
- **D8 · Las páginas nuevas siguen la convención de doc 03 §4** (`pages/Cuenta/Show.tsx`). Las existentes (`auth/*`, `error`) no se renombran.

## Global Constraints

- PHP: `declare(strict_types=1);`, tipado completo, Pint (preset laravel), Larastan nivel 7 (incluye `tests/`).
- TS: `strict: true`; `npm run lint` (`vp check`: Oxlint + Oxfmt, `denyWarnings`) y `npm run types`.
- Textos al usuario en español y tono "usted": en `lang/es/*.php` los del servidor, en `resources/js/lib/textos.ts` los fijos del cliente. Sin literales de UI en PHP.
- Sin estilos en línea en el HTML servido (CSP estricta con nonce, RNF-04). Los anchos dinámicos van solo con `style` de React (CSSOM).
- Mobile first: diseñar a 360 px.
  - Objetivos táctiles ≥ 44 px (botón `chico` de 36 px con separación ≥ 8 px).
  - Inputs ≥ 46 px y fuente de 16 px.
  - Botón principal de formulario `w-full` de 52 px.
  - Respetar `safe-area-inset-*`.
- Tokens exactos de doc 06 §1: `#f4f6f9`, `#ffffff`, `#dde3ea`, `#c5ced9`, `#1b2430`, `#5b6878`, `#16324f`, `#24507d`, `#f2b544`, `#1e7b4d`, `#e3f4ea`, `#9a5b00`, `#fff2d6`, `#b3261e`, `#fde8e6`, `#f0f3f7`, `#e6eef7`; radios de 12 px (tarjeta) y 10 px (control).
- Números con `toLocaleString('es-CO')`; fechas y horas mostradas en `America/Bogota` (RNF-09, CLAUDE.md §5).
- La autorización siempre se verifica en el servidor; `auth.can` y `menu` solo deciden qué se muestra.
- Pruebas Pest con `describe('RF-…')`, factories, `ingresarComo()` y PostgreSQL real. Antes de `php artisan test`, correr `npm run build` (sin `public/hot`).
- Commits: uno por tarea, con mensaje `feat|fix|refactor|test|docs(F3): …` y terminado en `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Nunca citar el sistema anterior en código, pruebas ni commits.

## Review Focus

1. **Nombres largos a 360 px.** Un nombre de campaña o de usuario largo no debe causar scroll horizontal en la página; se recorta con elipsis. Lo comprueba la verificación en vivo de la Tarea 9, con nombres de 60 caracteres.
2. **Admin con 10 píldoras a 360 px.** El desplazamiento horizontal ocurre solo dentro del `<nav>`, la píldora activa queda visible (`scrollIntoView` centrado) y la página no se desplaza a lo ancho. Lo cubren las Tareas 5 y 9.
3. **Pantalla actual con query y subrutas** (Tarea 4, `esActual`):
   - `/registros?pagina=2` marca "Registros".
   - Una subruta `/usuarios/…` marca "Usuarios".
   - `/registrar` no marca "Registros".
4. **Testigo** (Tarea 2). Su menú es exactamente "Mis mesas" y "Mi cuenta" (CLAUDE.md §7). Abrir `/registrar` responde 403, no una redirección silenciosa.
5. **Cambiar la contraseña desde Mi cuenta** (Tarea 2 en el servidor, Tarea 7 en la página):
   - Con la clave actual errada, el error aparece bajo "Contraseña actual", no hay aviso de éxito y el usuario sigue en `/cuenta`.
   - Con éxito, se queda en `/cuenta`, el formulario se limpia y aparece "Contraseña actualizada.".

---

## Mapa de archivos

| Archivo | Acción | Tarea |
|---|---|---|
| `doc/02`, `doc/03`, `doc/05`, `doc/06`, `doc/07`, `doc/08`, `doc/11`, `CLAUDE.md` | Modificar | 1 |
| `app/Support/MenuPrincipal.php`, `lang/es/menu.php` | Crear | 2 |
| `app/Http/Controllers/InicioController.php`, `app/Http/Controllers/CuentaController.php` | Crear | 2 |
| `app/Http/Middleware/HandleInertiaRequests.php`, `routes/web.php`, `config/inertia.php` | Modificar | 2 |
| `resources/js/pages/Cuenta/Show.tsx` | Crear (mínima en la 2, completa en la 7) | 2, 7 |
| `resources/js/pages/dashboard.tsx` | Borrar | 2 |
| `tests/Feature/Navegacion/MenuTest.php`, `tests/Feature/Navegacion/InicioTest.php`, `tests/Feature/Cuenta/CuentaTest.php` | Crear | 2 |
| `tests/Feature/Acceso/{PropsCompartidasTest,SesionTest,ErroresTest,RutasTest}.php` | Modificar | 2 |
| `resources/css/app.css`, `resources/views/app.blade.php`, `bootstrap/app.php`, `vite.config.ts` | Modificar | 3, 6 |
| `app/Http/Middleware/HandleAppearance.php` y componentes y hooks del starter kit (lista en la Tarea 3) | Borrar | 3 |
| `resources/js/components/ui/{button,input,select,sonner}.tsx`, `resources/js/layouts/acceso-layout.tsx` | Modificar | 3 |
| `resources/js/lib/{formato,navegacion}.ts` + `*.test.ts`, `resources/js/test/setup.ts` | Crear | 4 |
| `package.json`, `.github/workflows/tests.yml` | Modificar | 4 |
| `resources/js/layouts/app-layout.tsx`, `resources/js/components/menu-pildoras.tsx`, `resources/js/app.tsx`, `resources/js/lib/avisos.ts`, `resources/js/types/*` | Crear/Modificar | 5 |
| `resources/js/components/{campo,modal,confirmar,mostrar-clave,chip,kpi,barrita,paginacion}.tsx` + pruebas, `resources/js/components/ui/drawer.tsx`, `resources/js/hooks/use-es-escritorio.ts`, `build/sin-estilo-en-linea.ts` | Crear | 6 |
| `tests/Feature/Acceso/CabecerasTest.php` | Modificar | 6 |
| `tests/**` (higiene) | Modificar | 8 |
| `doc/07` | Modificar | 9 |

---

### Task 1: Documentación de F3 (spec primero) y pendientes de documentación

**Files:**
- Modify: `doc/03-arquitectura-y-stack.md`, `doc/05-rutas-controladores-permisos.md`, `doc/06-interfaz-mobile-first.md`, `doc/07-plan-de-desarrollo.md`, `doc/08-pruebas.md`, `doc/11-entorno-local-wsl.md`, `CLAUDE.md`

**Interfaces:**
- Produces: la documentación de lo que construyen las Tareas 2–9 (nombres `MenuPrincipal`, `menu`, `rol_etiqueta`, `InicioController`, `CuentaController`, `Cuenta/Show`, `npm test`).

- [ ] **Step 1: doc 03 §7 (props compartidas).**
  - En el bloque `type Compartido`, agregar `rol_etiqueta: string;` a `auth.user`, después de `rol`.
  - Dejar `menu: Array<{ id: string; titulo: string; href: string }>` con el comentario "calculado en servidor por rol y por las pantallas que existen (`App\Support\MenuPrincipal`)".
  - Borrar la viñeta de `sidebarOpen`.
  - Agregar la viñeta: "`menu` sigue el orden y los rótulos de RF-SIS-07; una entrada aparece cuando su ruta existe y el Gate del usuario la concede; para el invitado es `[]`."
- [ ] **Step 2: doc 03 ADR-02 y ADR-11 (pendientes 1 y 2).** En ADR-02, cambiar "`STRING_AGG` (= `GROUP_CONCAT`)" por "`STRING_AGG`". En ADR-11, borrar "(antes era obligatorio tenerla abierta)".
- [ ] **Step 3: doc 03 §1 y §4.**
  - En la estructura de `resources/js/`, agregar `lib/ (formato.ts, navegacion.ts, avisos.ts, textos.ts, …)` y `test/setup.ts`.
  - En `app/Support/`, agregar `MenuPrincipal`; en Controladores, `InicioController`.
  - Donde se describa el frontend, indicar "solo tema claro; fuente del sistema".
- [ ] **Step 4: doc 05 (pendientes 3 y 6).**
  - §2.4, fila `/testigos`: escribir `` `?vista=lista\|cobertura` `` (barra escapada) para no romper la tabla.
  - §1, tabla de middleware, fila `auth.session`: agregar "Se aplica a todo el grupo `web` (`authenticateSessions()` en `bootstrap/app.php`)".
  - §2.2, fila `/`: Controlador `InicioController`, "redirect a la primera entrada de `menu` (RF-SIS-07)"; RF `RF-SIS-07`.
- [ ] **Step 5: doc 06.**
  - §3 `AppLayout`: "La barra muestra `auth.user.rol_etiqueta` debajo de `{código} · {nombre}`; el `<nav>` es `MenuPildoras`; `flash.credenciales` abre `MostrarClave` desde el layout."
  - §4 `Confirmar`: "Modal (Drawer/Dialog, el mismo `Modal`) con 'Cancelar' + confirmación (variante `peligro` opcional); `role="alertdialog"`." En la frase de primitivas, cambiar "`AlertDialog` para confirmar" por "`Modal` también para confirmar".
  - §1: agregar "Sin modo oscuro ni selector de apariencia; fuente del sistema (sin fuentes web)."
- [ ] **Step 6: doc 07 F2 (pendiente 4).** Reemplazar "La restablecida de clave por un administrador y la desactivación inmediata se repiten en F5." por "El restablecimiento de la clave por un administrador y la desactivación inmediata se prueban de nuevo en F5."
- [ ] **Step 7: doc 07 F3.** Reemplazar la lista de tareas de F3 por las 9 tareas de este plan (una línea cada una) y agregar "Plan: `doc/planes/2026-10-09-f3-layout-navegacion.md`". En "Pendientes heredados de F2", dejar solo la MEJORA candidata del límite por IP (se decide con el dueño antes de F12).
- [ ] **Step 8: doc 08.**
  - §1, fila Componentes: "Vitest (`vp test`, jsdom) + Testing Library — `npm test`".
  - §2, nueva viñeta: "**Cliente:** pruebas en `resources/js/**/*.test.ts(x)` junto al archivo que prueban; importan de `vite-plus/test`."
  - §4, sección "Acceso y seguridad", agregar las líneas:
    - "RF-SIS-07: el menú de cada rol tiene exactamente sus pantallas en el orden de la spec; `/` lleva a la primera; una pantalla fuera del menú responde 403."
    - "RF-CTA-01: Mi cuenta para los cuatro roles; cambiar la contraseña desde allí deja al usuario en Mi cuenta con el aviso."
- [ ] **Step 9: doc 11 (pendiente 5).** Quitar la línea `echo "legacy/" >> .prettierignore` (y su comentario, si lo tiene); el proyecto no usa Prettier.
- [ ] **Step 10: CLAUDE.md §6.** Después de `npm run lint && npm run types`, agregar la línea `npm test                              # Vitest (vp test): utilidades y componentes del cliente`.
- [ ] **Step 11: Verificar y commit**

Run: `grep -n "GROUP_CONCAT\|antes era obligatorio\|prettierignore\|La restablecida\|sidebarOpen" doc/0*.md CLAUDE.md`
Expected: sin resultados.

```bash
git add doc CLAUDE.md
git commit -m "docs(F3): menú por rol en el servidor, Mi cuenta, Vitest y pendientes de documentación

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 2: Navegación en el servidor — menú por rol, inicio y Mi cuenta

**Files:**
- Create: `app/Support/MenuPrincipal.php`, `lang/es/menu.php`, `app/Http/Controllers/InicioController.php`, `app/Http/Controllers/CuentaController.php`, `resources/js/pages/Cuenta/Show.tsx`, `tests/Feature/Navegacion/MenuTest.php`, `tests/Feature/Navegacion/InicioTest.php`, `tests/Feature/Cuenta/CuentaTest.php`
- Modify: `app/Http/Middleware/HandleInertiaRequests.php`, `routes/web.php`, `config/inertia.php` (`testing.ensure_pages_exist`), `tests/Pest.php`, `tests/Feature/Acceso/PropsCompartidasTest.php`, `tests/Feature/Acceso/SesionTest.php`, `tests/Feature/Acceso/ErroresTest.php`, `tests/Feature/Acceso/RutasTest.php`, `resources/js/types/compartido.ts`, `resources/js/types/global.d.ts`
- Delete: `resources/js/pages/dashboard.tsx`

**Interfaces:**
- Consumes: Gates `registrar`, `supervisar`, `administrar` y `reportar-e14` (`AppServiceProvider::CAPACIDADES`), `Rol::etiqueta()`, `ingresarComo()`, `cabecerasInertia()` y `UsuarioFactory::CLAVE`.
- Produces:
  - `App\Support\MenuPrincipal::para(Usuario $usuario): list<array{id: string, titulo: string, href: string}>` (inyectable, sin estado).
  - La prop compartida `menu` (la lista anterior; `[]` para el invitado) y `auth.user.rol_etiqueta: string`.
  - Las rutas `inicio` (`GET /`, `InicioController`, invocable) y `cuenta` (`GET /cuenta`, `CuentaController@show`, página `Cuenta/Show`).
  - El helper de pruebas `registrarPantallasDelMenu(): void` en `tests/Pest.php`.
  - Los tipos TS `EntradaMenu = { id: string; titulo: string; href: string }`, `Usuario.rol_etiqueta: string` y `sharedPageProps.menu: EntradaMenu[]`.

- [ ] **Step 1: Helper de pruebas en `tests/Pest.php`.** Va al final del archivo; agregar `use Illuminate\Support\Facades\Route;`:

```php
/**
 * Registra las pantallas del menú (RF-SIS-07) con los nombres y capacidades de doc 05 §2, como
 * quedarán en F4–F12. Responden "ok"; solo sirven para el menú, el inicio y los 403.
 */
function registrarPantallasDelMenu(): void
{
    $pantallas = [
        'referidos.create' => ['/registrar', 'registrar'],
        'referidos.index' => ['/registros', 'registrar'],
        'duplicados.index' => ['/duplicados', 'supervisar'],
        'testigos.index' => ['/testigos', 'supervisar'],
        'diae.index' => ['/dia-e', 'supervisar'],
        'informes.index' => ['/informes', 'registrar'],
        'usuarios.index' => ['/usuarios', 'supervisar'],
        'listas.index' => ['/listas', 'administrar'],
        'auditoria.index' => ['/auditoria', 'administrar'],
        'mesas.index' => ['/mesas', 'reportar-e14'],
    ];

    foreach ($pantallas as $nombre => [$uri, $gate]) {
        Route::middleware(['web', 'auth', 'limite.sesion', 'clave.cambiada', "can:{$gate}"])
            ->get($uri, fn () => 'ok')->name($nombre);
    }

    Route::getRoutes()->refreshNameLookups();
}
```

- [ ] **Step 2: Pruebas del menú** — `tests/Feature/Navegacion/MenuTest.php`:

```php
<?php

declare(strict_types=1);

use App\Models\Usuario;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\get;

dataset('menú por rol', [
    'admin' => ['admin', [
        ['registrar', 'Registrar', '/registrar'],
        ['registros', 'Registros', '/registros'],
        ['duplicados', 'Duplicados', '/duplicados'],
        ['testigos', 'Testigos', '/testigos'],
        ['diae', 'Día E', '/dia-e'],
        ['informes', 'Informes', '/informes'],
        ['usuarios', 'Usuarios', '/usuarios'],
        ['listas', 'Listas', '/listas'],
        ['auditoria', 'Auditoría', '/auditoria'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
    'coordinador' => ['coordinador', [
        ['registrar', 'Registrar', '/registrar'],
        ['registros', 'Registros', '/registros'],
        ['duplicados', 'Duplicados', '/duplicados'],
        ['testigos', 'Testigos', '/testigos'],
        ['diae', 'Día E', '/dia-e'],
        ['informes', 'Informes', '/informes'],
        ['usuarios', 'Mis líderes', '/usuarios'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
    'lider' => ['lider', [
        ['registrar', 'Registrar', '/registrar'],
        ['registros', 'Mis registros', '/registros'],
        ['informes', 'Mi resumen', '/informes'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
    'testigo' => ['testigo', [
        ['mesas', 'Mis mesas', '/mesas'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
]);

describe('RF-SIS-07 Menú por rol', function () {
    it('muestra solo las pantallas del rol, en el orden y con los rótulos de la spec', function (string $rol, array $esperado) {
        registrarPantallasDelMenu();
        $usuario = Usuario::factory()->{$rol}()->create();

        $menu = array_map(fn (array $e) => ['id' => $e[0], 'titulo' => $e[1], 'href' => $e[2]], $esperado);

        ingresarComo($usuario)->get(route('cuenta'))
            ->assertInertia(fn (Assert $p) => $p->where('menu', $menu));
    })->with('menú por rol');

    it('omite las pantallas que aún no tienen ruta', function () {
        ingresarComo(Usuario::factory()->admin()->create())->get(route('cuenta'))
            ->assertInertia(fn (Assert $p) => $p->where('menu', [
                ['id' => 'cuenta', 'titulo' => 'Mi cuenta', 'href' => '/cuenta'],
            ]));
    });

    it('el invitado no recibe menú', function () {
        get(route('login'))->assertInertia(fn (Assert $p) => $p->where('menu', []));
    });

    it('una pantalla que no está en el menú del rol responde 403', function (string $rol, string $uri) {
        registrarPantallasDelMenu();

        ingresarComo(Usuario::factory()->{$rol}()->create())->get($uri)->assertForbidden();
    })->with([
        'testigo en Registrar' => ['testigo', '/registrar'],
        'testigo en Usuarios' => ['testigo', '/usuarios'],
        'líder en Listas' => ['lider', '/listas'],
        'líder en Duplicados' => ['lider', '/duplicados'],
        'coordinador en Auditoría' => ['coordinador', '/auditoria'],
        'administrador en Mis mesas' => ['admin', '/mesas'],
    ]);

    it('el 403 de una pantalla ajena es la página de error, no una redirección', function () {
        registrarPantallasDelMenu();

        ingresarComo(Usuario::factory()->testigo()->create())->withHeaders(cabecerasInertia())->get('/registrar')
            ->assertForbidden()
            ->assertJsonPath('component', 'error');
    });
});
```

- [ ] **Step 3: Pruebas del inicio** — `tests/Feature/Navegacion/InicioTest.php`:

```php
<?php

declare(strict_types=1);

use App\Models\Usuario;

describe('RF-SIS-07 Pantalla de inicio', function () {
    it('lleva a la primera pantalla del menú del rol', function (string $rol, string $destino) {
        registrarPantallasDelMenu();

        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('inicio'))->assertRedirect($destino);
    })->with([
        'admin' => ['admin', '/registrar'],
        'coordinador' => ['coordinador', '/registrar'],
        'lider' => ['lider', '/registrar'],
        'testigo' => ['testigo', '/mesas'],
    ]);

    it('sin pantallas construidas lleva a Mi cuenta', function () {
        ingresarComo(Usuario::factory()->lider()->create())->get(route('inicio'))->assertRedirect('/cuenta');
    });

    it('con la contraseña temporal pendiente lleva a cambiarla', function () {
        ingresarComo(Usuario::factory()->conClaveTemporal()->create())->get(route('inicio'))
            ->assertRedirect(route('clave.edit'));
    });
});
```

- [ ] **Step 4: Pruebas de Mi cuenta** — `tests/Feature/Cuenta/CuentaTest.php`:

```php
<?php

declare(strict_types=1);

use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\get;

describe('RF-CTA-01 Mi cuenta', function () {
    it('la ven los cuatro roles', function (string $rol) {
        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('cuenta'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Cuenta/Show'));
    })->with(['admin', 'coordinador', 'lider', 'testigo']);

    it('el invitado va al ingreso', function () {
        get(route('cuenta'))->assertRedirect(route('login'));
    });

    it('con la contraseña temporal pendiente lleva a cambiarla', function () {
        ingresarComo(Usuario::factory()->testigo()->conClaveTemporal()->create())->get(route('cuenta'))
            ->assertRedirect(route('clave.edit'));
    });

    it('auth.user trae la etiqueta del rol', function (string $rol, string $etiqueta) {
        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('cuenta'))
            ->assertInertia(fn (Assert $p) => $p->where('auth.user.rol_etiqueta', $etiqueta));
    })->with([
        ['admin', 'Administrador'],
        ['coordinador', 'Coordinador'],
        ['lider', 'Líder'],
        ['testigo', 'Testigo'],
    ]);

    it('no consulta el coordinador de quien no tiene', function () {
        $admin = Usuario::factory()->admin()->create();
        DB::enableQueryLog();

        ingresarComo($admin)->get(route('cuenta'))->assertOk();

        $consultasDeUsuarios = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $sql) => str_contains($sql, 'from "usuarios"'))
            ->values()->all();

        expect($consultasDeUsuarios)->toBe([]);
    });
});

describe('RF-AUT-05 Cambiar la contraseña desde Mi cuenta', function () {
    it('con éxito vuelve a Mi cuenta con el aviso', function () {
        $u = Usuario::factory()->create();

        ingresarComo($u)->from(route('cuenta'))->put(route('clave.update'), [
            'current_password' => UsuarioFactory::CLAVE,
            'password' => 'Nueva2026x',
            'password_confirmation' => 'Nueva2026x',
        ])->assertRedirect(route('cuenta'))
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Contraseña actualizada.']);
    });

    it('con la contraseña actual errada vuelve con el error en ese campo y sin aviso', function () {
        $u = Usuario::factory()->create();

        ingresarComo($u)->from(route('cuenta'))->put(route('clave.update'), [
            'current_password' => 'otra-cosa-1',
            'password' => 'Nueva2026x',
            'password_confirmation' => 'Nueva2026x',
        ])->assertRedirect(route('cuenta'))
            ->assertSessionHasErrors('current_password')
            ->assertInertiaFlashMissing('toast');
    });
});
```

Si `assertInertiaFlash` o `assertInertiaFlashMissing` no aceptan esos argumentos en inertia-laravel 3.5, usar la forma que ya usan `ErroresTest` y `CambioClaveTest` (buscarla con `grep -rn "assertInertiaFlash" tests/`).

- [ ] **Step 5: Correr y ver fallar**

Run: `php artisan test --filter='RF-SIS-07|RF-CTA-01'`
Expected: FAIL (`Route [cuenta] not defined`, falta `menu`).

- [ ] **Step 6: Textos del menú** — `lang/es/menu.php`:

```php
<?php

declare(strict_types=1);

// Rótulos del menú principal (RF-SIS-07). `<id>_<rol>` reemplaza el rótulo para ese rol.
return [
    'registrar' => 'Registrar',
    'registros' => 'Registros',
    'registros_lider' => 'Mis registros',
    'duplicados' => 'Duplicados',
    'testigos' => 'Testigos',
    'diae' => 'Día E',
    'informes' => 'Informes',
    'informes_lider' => 'Mi resumen',
    'usuarios' => 'Usuarios',
    'usuarios_coordinador' => 'Mis líderes',
    'listas' => 'Listas',
    'auditoria' => 'Auditoría',
    'mesas' => 'Mis mesas',
    'cuenta' => 'Mi cuenta',
];
```

- [ ] **Step 7: `app/Support/MenuPrincipal.php`**

```php
<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Usuario;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;

/**
 * Menú principal por rol (RF-SIS-07). Una entrada aparece cuando su pantalla ya existe
 * (ruta registrada) y el Gate del usuario la concede; el orden es el de la spec.
 */
final class MenuPrincipal
{
    /** @var list<array{id: string, ruta: string, gate: string|null}> */
    private const ENTRADAS = [
        ['id' => 'registrar', 'ruta' => 'referidos.create', 'gate' => 'registrar'],
        ['id' => 'registros', 'ruta' => 'referidos.index', 'gate' => 'registrar'],
        ['id' => 'duplicados', 'ruta' => 'duplicados.index', 'gate' => 'supervisar'],
        ['id' => 'testigos', 'ruta' => 'testigos.index', 'gate' => 'supervisar'],
        ['id' => 'diae', 'ruta' => 'diae.index', 'gate' => 'supervisar'],
        ['id' => 'informes', 'ruta' => 'informes.index', 'gate' => 'registrar'],
        ['id' => 'usuarios', 'ruta' => 'usuarios.index', 'gate' => 'supervisar'],
        ['id' => 'listas', 'ruta' => 'listas.index', 'gate' => 'administrar'],
        ['id' => 'auditoria', 'ruta' => 'auditoria.index', 'gate' => 'administrar'],
        ['id' => 'mesas', 'ruta' => 'mesas.index', 'gate' => 'reportar-e14'],
        ['id' => 'cuenta', 'ruta' => 'cuenta', 'gate' => null],
    ];

    /** @return list<array{id: string, titulo: string, href: string}> */
    public function para(Usuario $usuario): array
    {
        $menu = [];

        foreach (self::ENTRADAS as $entrada) {
            if (! Route::has($entrada['ruta'])) {
                continue;
            }

            if ($entrada['gate'] !== null && Gate::forUser($usuario)->denies($entrada['gate'])) {
                continue;
            }

            $menu[] = [
                'id' => $entrada['id'],
                'titulo' => $this->titulo($entrada['id'], $usuario),
                'href' => route($entrada['ruta'], absolute: false),
            ];
        }

        return $menu;
    }

    private function titulo(string $id, Usuario $usuario): string
    {
        $propio = "menu.{$id}_{$usuario->rol->value}";

        return (string) (Lang::has($propio) ? __($propio) : __("menu.{$id}"));
    }
}
```

- [ ] **Step 8: Controladores**

`app/Http/Controllers/InicioController.php`:

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Support\MenuPrincipal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class InicioController extends Controller
{
    /** RF-SIS-07: la pantalla de inicio es la primera del menú del rol (Mi cuenta siempre está). */
    public function __invoke(Request $request, MenuPrincipal $menu): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        return redirect($menu->para($usuario)[0]['href']);
    }
}
```

`app/Http/Controllers/CuentaController.php`:

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

final class CuentaController extends Controller
{
    /** RF-CTA-01: los datos vienen en `auth.user`; el cambio de contraseña usa `clave.update`. */
    public function show(): Response
    {
        return Inertia::render('Cuenta/Show');
    }
}
```

- [ ] **Step 9: Rutas.** En `routes/web.php`, dentro del grupo `clave.cambiada`, reemplazar `Route::inertia('/', 'dashboard')->name('inicio');` y su comentario por:

```php
        Route::get('/', InicioController::class)->name('inicio');
        Route::get('/cuenta', [CuentaController::class, 'show'])->name('cuenta');
```

con `use App\Http\Controllers\CuentaController;` y `use App\Http\Controllers\InicioController;`. Borrar `resources/js/pages/dashboard.tsx`.

- [ ] **Step 10: Props compartidas.** En `HandleInertiaRequests::share()`:
  - Agregar después de `auth`: `'menu' => fn () => $request->user() === null ? [] : app(MenuPrincipal::class)->para($request->user()),`.
  - En `usuario()`, agregar `'rol_etiqueta' => $usuario->rol->etiqueta(),` después de `'rol'` y actualizar el `@return` con `rol_etiqueta: string`.
  - **Pendiente 8:** reemplazar `$coordinador = $usuario->coordinador()->first(['codigo', 'nombre']);` por `$coordinador = $usuario->coordinador;`. Eloquent no consulta un `belongsTo` cuya llave es nula.
  - No tocar `sidebarOpen` aquí (es de la Tarea 3).

- [ ] **Step 11: Página mínima** — `resources/js/pages/Cuenta/Show.tsx` (la Tarea 7 la completa):

```tsx
import { Head, usePage } from '@inertiajs/react';

// RF-CTA-01 · doc 06 §5.12 (la Tarea 7 agrega cerrar sesión y el cambio de contraseña).
export default function CuentaShow() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Mi cuenta" />
            <h1 className="text-xl font-semibold">{auth.user?.nombre}</h1>
        </>
    );
}
```

Tipos: en `resources/js/types/compartido.ts`, agregar `rol_etiqueta: string;` a `Usuario` y

```ts
/** Entrada del menú principal (`menu`, RF-SIS-07). */
export type EntradaMenu = { id: string; titulo: string; href: string };
```

En `resources/js/types/global.d.ts`, dentro de `sharedPageProps`, agregar `menu: EntradaMenu[];` (importando el tipo).

- [ ] **Step 12: `config/inertia.php`.** Poner `testing.ensure_pages_exist` en `true`, así un componente mal escrito falla en las pruebas. Verificar que `paths` apunte a `resource_path('js/pages')` y que `extensions` incluya `tsx`.

- [ ] **Step 13: Pruebas existentes que usaban `/` como página.** Ahora `/` redirige.
  - En `PropsCompartidasTest`, `SesionTest` y `ErroresTest`, las pruebas que esperan **200 o una página Inertia** de `/` o `route('inicio')` (`->assertOk()`, `->assertInertia(...)`, `assertJsonPath('component', …)`) pasan a `route('cuenta')`.
  - Las que esperan **redirect al ingreso** o 401 pueden quedar con `inicio`.
  - En `PropsCompartidasTest`, la prueba exacta de `auth.user` suma `'rol_etiqueta' => 'Líder'`.
  - En `RutasTest`, agregar `'cuenta'` a `RUTAS_DE_TODOS`.

Para ver la lista:

Run: `grep -n "get('/')\|route('inicio')" tests/Feature/Acceso/*.php`

- [ ] **Step 14: Correr todo**

Run: `npm run build && php artisan test && ./vendor/bin/pint && ./vendor/bin/phpstan analyse && npm run lint && npm run types`
Expected: todo en verde.

- [ ] **Step 15: Commit**

```bash
git add -A app lang routes config resources/js tests
git commit -m "feat(F3): menú por rol en el servidor, inicio en la primera pantalla y Mi cuenta

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 3: Identidad visual (tokens, solo tema claro) y limpieza del starter kit

**Files:**
- Modify: `resources/css/app.css`, `resources/views/app.blade.php`, `bootstrap/app.php`, `vite.config.ts`, `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/app.tsx`, `resources/js/types/global.d.ts`, `resources/js/types/ui.ts`, `resources/js/types/navigation.ts`, `resources/js/components/ui/{button,input,select,sonner}.tsx`, `resources/js/components/input-error.tsx`, `resources/js/layouts/acceso-layout.tsx`, `resources/js/layouts/app-layout.tsx`, `resources/js/pages/auth/{login,cambiar-clave}.tsx`, `tests/Feature/Acceso/PropsCompartidasTest.php`, `tests/Feature/Acceso/CabecerasTest.php`
- Delete:
  - `app/Http/Middleware/HandleAppearance.php`.
  - `resources/js/hooks/{use-appearance.tsx,use-mobile.tsx,use-mobile-navigation.ts,use-initials.tsx,use-current-url.ts}`.
  - `resources/js/components/{app-content,app-header,app-logo,app-logo-icon,app-shell,app-sidebar-header,app-sidebar,breadcrumbs,nav-footer,nav-main,nav-user,user-info,user-menu-content,heading,text-link,alert-error}.tsx`, solo los que no use ninguna página que quede (comprobar con grep).
  - `resources/js/layouts/app/`.
  - `resources/js/components/ui/{sidebar,breadcrumb,navigation-menu,placeholder-pattern,collapsible,toggle,toggle-group,tooltip,sheet,dropdown-menu,avatar,icon}.tsx`, los que queden sin uso.

**Interfaces:**
- Consumes: nada nuevo.
- Produces:
  - Utilidades de Tailwind con los tokens de doc 06 §1: `bg-fondo`, `bg-superficie`, `border-borde`, `border-borde-input`, `text-texto`, `text-suave`, `bg-primario`, `bg-primario-2`, `bg-primario-oscuro`, `bg-acento`, `text-ok`/`bg-ok-fondo`, `text-alerta`/`bg-alerta-fondo`, `text-peligro`/`bg-peligro-fondo`, `bg-neutro-fondo`, `bg-chip-rol`, `rounded-tarjeta`, `rounded-control` y `shadow-tarjeta`.
  - La utilidad `sin-barra`, que oculta la barra de desplazamiento.
  - Las variables de shadcn mapeadas a esos tokens.
  - `Button` con tamaños `default` de 44 px, `sm` (chico) de 36 px y `lg` (grande) de 52 px y ancho completo; `Input` y `SelectTrigger` de 46 px y 16 px.

- [ ] **Step 1: Pruebas.** En `PropsCompartidasTest`, agregar `->missing('sidebarOpen')` al `it('no comparte yo ni los nombres del starter kit'…)`. En `tests/Feature/Acceso/CabecerasTest.php`:

```php
it('la página servida no trae modo oscuro ni fuentes externas (doc 06 §1)', function () {
    $html = (string) get(route('login'))->getContent();

    expect($html)->not->toContain('prefers-color-scheme')
        ->and($html)->not->toContain('fonts.bunny.net')
        ->and($html)->not->toContain('appearance');
});
```

Run: `php artisan test --filter='starter kit|modo oscuro'`
Expected: FAIL.

- [ ] **Step 2: `app.css` (tokens y mapeo de shadcn).** Reemplazar el bloque `@theme { --font-sans… }` y los bloques `:root` y `.dark` por:

```css
@theme {
    --color-fondo: #f4f6f9;
    --color-superficie: #ffffff;
    --color-borde: #dde3ea;
    --color-borde-input: #c5ced9;
    --color-texto: #1b2430;
    --color-suave: #5b6878;
    --color-primario: #16324f;
    --color-primario-2: #24507d;
    --color-primario-oscuro: #0e2238;
    --color-acento: #f2b544;
    --color-ok: #1e7b4d;
    --color-ok-fondo: #e3f4ea;
    --color-alerta: #9a5b00;
    --color-alerta-fondo: #fff2d6;
    --color-peligro: #b3261e;
    --color-peligro-fondo: #fde8e6;
    --color-neutro-fondo: #f0f3f7;
    --color-chip-rol: #e6eef7;
    --radius-tarjeta: 12px;
    --radius-control: 10px;
    --shadow-tarjeta: 0 1px 2px rgb(16 24 40 / 0.06), 0 1px 3px rgb(16 24 40 / 0.08);
    --font-sans: system-ui, -apple-system, 'Segoe UI', Roboto, Ubuntu, sans-serif;
    --font-mono: ui-monospace, Menlo, Consolas, monospace;

    --radius-lg: var(--radius);
    --radius-md: calc(var(--radius) - 2px);
    --radius-sm: calc(var(--radius) - 4px);

    --color-background: var(--background);
    --color-foreground: var(--foreground);
    --color-card: var(--card);
    --color-card-foreground: var(--card-foreground);
    --color-popover: var(--popover);
    --color-popover-foreground: var(--popover-foreground);
    --color-primary: var(--primary);
    --color-primary-foreground: var(--primary-foreground);
    --color-secondary: var(--secondary);
    --color-secondary-foreground: var(--secondary-foreground);
    --color-muted: var(--muted);
    --color-muted-foreground: var(--muted-foreground);
    --color-accent: var(--accent);
    --color-accent-foreground: var(--accent-foreground);
    --color-destructive: var(--destructive);
    --color-destructive-foreground: var(--destructive-foreground);
    --color-border: var(--border);
    --color-input: var(--input);
    --color-ring: var(--ring);
}

/* Variables de shadcn apuntando a los tokens de la campaña (doc 06 §1). Solo tema claro. */
:root {
    color-scheme: light;
    --background: var(--color-fondo);
    --foreground: var(--color-texto);
    --card: var(--color-superficie);
    --card-foreground: var(--color-texto);
    --popover: var(--color-superficie);
    --popover-foreground: var(--color-texto);
    --primary: var(--color-primario);
    --primary-foreground: #ffffff;
    --secondary: var(--color-neutro-fondo);
    --secondary-foreground: var(--color-texto);
    --muted: var(--color-neutro-fondo);
    --muted-foreground: var(--color-suave);
    --accent: var(--color-chip-rol);
    --accent-foreground: var(--color-primario);
    --destructive: var(--color-peligro);
    --destructive-foreground: #ffffff;
    --border: var(--color-borde);
    --input: var(--color-borde-input);
    --ring: var(--color-primario-2);
    --radius: var(--radius-control);
}

@utility sin-barra {
    scrollbar-width: none;

    &::-webkit-scrollbar {
        display: none;
    }
}

@layer base {
    * {
        @apply border-border;
    }

    html {
        -webkit-text-size-adjust: 100%;
        text-size-adjust: 100%;
    }

    body {
        @apply bg-background text-foreground;
        font-size: 16px;
        line-height: 1.45;
    }

    h1 {
        font-size: 1.35rem;
    }

    h2 {
        font-size: 1.15rem;
    }

    h3 {
        font-size: 1rem;
    }
}
```

Borrar `@custom-variant dark …` y las variables `--chart-*` y `--sidebar-*`. Conservar los `@import` y `@source` de arriba.

- [ ] **Step 3: Blade.** En `resources/views/app.blade.php`, dejar `<html lang="…">` sin el `@class` de `dark` y borrar el `<script @cspNonce>` de apariencia, el `<style @cspNonce>` del fondo y `@fonts`. El resto queda igual.

- [ ] **Step 4: Middleware y Vite.**
  - Borrar `app/Http/Middleware/HandleAppearance.php`.
  - En `bootstrap/app.php`, quitar su `use` y su entrada en `$middleware->web(append: …)`, y borrar la línea `$middleware->encryptCookies(except: ['appearance', 'sidebar_state']);`.
  - En `HandleInertiaRequests::share()`, borrar `sidebarOpen` y su comentario.
  - En `vite.config.ts`, quitar `fonts: [bunny(...)]` y el `import { bunny }`.
  - En `global.d.ts`, quitar `sidebarOpen`.

- [ ] **Step 5: Componentes ui con los tamaños de doc 06 §2.**
  - `ui/button.tsx` (`size`): `default: "min-h-11 px-4 py-2 has-[>svg]:px-3"`, `sm: "min-h-9 rounded-md px-3 has-[>svg]:px-2.5"`, `lg: "min-h-13 w-full rounded-md px-6 text-base has-[>svg]:px-4"` e `icon: "size-11"`. Quitar las clases `dark:` de las variantes.
  - `ui/input.tsx`: altura `h-[46px]`, `text-base` (quitar `md:text-sm`), `rounded-control` y `border-input`; quitar `dark:`.
  - `ui/select.tsx` (`SelectTrigger`): `min-h-[46px]`, `text-base` y `rounded-control`; quitar `dark:`.
  - `ui/sonner.tsx`: quitar `useAppearance` y pasar `theme="light"`.
  - `components/input-error.tsx`: `text-peligro` en lugar de `text-red-600 dark:text-red-400`.
  - Páginas `auth/login.tsx` y `auth/cambiar-clave.tsx`: quitar los `h-12 text-base md:text-base` que sobran en los inputs (el `Input` ya los trae) y usar `size="lg"` en el botón principal en lugar de `className="h-12 w-full text-base"`.

- [ ] **Step 6: `AccesoLayout` con tokens (pendiente 11).** Reemplazar `from-[#16324f] to-[#0e2238]` por `from-primario to-primario-oscuro`, y `rounded-2xl bg-card` por `rounded-tarjeta bg-superficie shadow-tarjeta`.

- [ ] **Step 7: Layout provisional hasta la Tarea 5.** `resources/js/layouts/app-layout.tsx` queda así (la Tarea 5 lo reemplaza):

```tsx
import type { ReactNode } from 'react';

export default function AppLayout({ children }: { children: ReactNode }) {
    return <main className="mx-auto max-w-[1180px] p-4">{children}</main>;
}
```

En `app.tsx`: quitar `initializeTheme` y su import; quitar `TooltipProvider` (dejar `{app}<Toaster />` dentro de un fragmento); poner `progress: { color: '#f2b544' }`.

- [ ] **Step 8: Borrar lo que quedó sin uso.** Borrar los archivos listados en *Delete* y comprobar:

Run: `grep -rln "sidebar\|use-appearance\|use-mobile\|breadcrumb\|nav-main\|app-shell\|tooltip\|dropdown-menu\|avatar" resources/js`
Expected: sin resultados. Si alguno aparece, se reemplaza su uso o se conserva el archivo, con la justificación en el informe.

- Quitar de `package.json` las dependencias Radix que ya no importa nadie: `npm uninstall @radix-ui/react-avatar @radix-ui/react-collapsible @radix-ui/react-dropdown-menu @radix-ui/react-navigation-menu @radix-ui/react-toggle @radix-ui/react-toggle-group @radix-ui/react-tooltip`. Antes, comprobar con `grep -rn "@radix-ui/react-<x>" resources/js` que ninguna se usa.
- En `types/ui.ts` y `types/navigation.ts`, borrar los tipos que ya no usa nadie (`AppVariant`, `BreadcrumbItem`, `NavItem`, `AppLayoutProps`). Si un archivo queda vacío, borrarlo y quitar su `export type *` de `types/index.ts`.

- [ ] **Step 9: Correr todo**

Run: `npm run build && php artisan test && ./vendor/bin/pint && ./vendor/bin/phpstan analyse && npm run lint && npm run types`
Expected: verde.

- [ ] **Step 10: Commit**

```bash
git add -A
git commit -m "refactor(F3): tokens de la campaña, solo tema claro y sin restos del starter kit

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 4: Pruebas del cliente (Vitest) y utilidades `formato` y `navegacion`

**Files:**
- Create: `resources/js/test/setup.ts`, `resources/js/lib/formato.ts`, `resources/js/lib/formato.test.ts`, `resources/js/lib/navegacion.ts`, `resources/js/lib/navegacion.test.ts`
- Modify: `package.json` (script `test` y devDependencies), `vite.config.ts` (bloque `test`), `.github/workflows/tests.yml`

**Interfaces:**
- Produces:
  - `num(n: number): string`, `fechaCorta(iso: string): string` (`dd/mm/aaaa`), `horaCorta(iso: string): string` (`h:mm a. m.` o `p. m.`) y `fechaHora(iso: string): string`, todas en `America/Bogota`.
  - `esActual(href: string, url: string): boolean`, donde `url` es `page.url` de Inertia (ruta + query).
  - El comando `npm test` (= `vp test run`).

- [ ] **Step 1: Dependencias y configuración.**

Run: `npm install -D jsdom @testing-library/react @testing-library/user-event @testing-library/jest-dom`

En `package.json` `scripts`: `"test": "vp test run"`. En `vite.config.ts`, dentro de `defineConfig({...})`, agregar:

```ts
    test: {
        environment: 'jsdom',
        include: ['resources/js/**/*.test.{ts,tsx}', 'build/**/*.test.ts'],
        setupFiles: ['resources/js/test/setup.ts'],
    },
```

`resources/js/test/setup.ts`:

```ts
import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach } from 'vite-plus/test';

afterEach(() => {
    cleanup();
});
```

Si `@testing-library/jest-dom/vitest` no resuelve con `vite-plus`, usar `import * as matchers from '@testing-library/jest-dom/matchers'; expect.extend(matchers);`, importando `expect` de `vite-plus/test`.

- [ ] **Step 2: Pruebas de `formato`** — `resources/js/lib/formato.test.ts`:

```ts
import { describe, expect, it } from 'vite-plus/test';
import { fechaCorta, fechaHora, horaCorta, num } from '@/lib/formato';

// Intl usa espacios finos (U+202F/U+00A0) en "p. m."; se normalizan para comparar.
const plano = (texto: string) => texto.replace(/[  ]/g, ' ');

describe('RNF-09 formato es-CO', () => {
    it('separa miles con punto', () => {
        expect(num(1234567)).toBe('1.234.567');
        expect(num(0)).toBe('0');
    });

    it('muestra la fecha local de Colombia (UTC-5)', () => {
        // 04:30 UTC del 10 de octubre = 23:30 del 9 de octubre en Bogotá.
        expect(fechaCorta('2026-10-10T04:30:00Z')).toBe('09/10/2026');
    });

    it('muestra la hora local de Colombia en formato de 12 horas', () => {
        expect(plano(horaCorta('2026-10-10T04:30:00Z'))).toBe('11:30 p. m.');
        expect(plano(horaCorta('2026-10-09T13:05:00Z'))).toBe('8:05 a. m.');
    });

    it('une fecha y hora', () => {
        expect(plano(fechaHora('2026-10-10T04:30:00Z'))).toBe('09/10/2026 11:30 p. m.');
    });
});
```

- [ ] **Step 3: Pruebas de `navegacion`** — `resources/js/lib/navegacion.test.ts`:

```ts
import { describe, expect, it } from 'vite-plus/test';
import { esActual } from '@/lib/navegacion';

describe('RF-SIS-07 pantalla actual', () => {
    it('marca la misma ruta, con o sin query', () => {
        expect(esActual('/registros', '/registros')).toBe(true);
        expect(esActual('/registros', '/registros?pagina=2&q=ana')).toBe(true);
    });

    it('marca las subrutas de la pantalla', () => {
        expect(esActual('/usuarios', '/usuarios/12')).toBe(true);
    });

    it('no confunde pantallas con prefijo común', () => {
        expect(esActual('/registros', '/registrar')).toBe(false);
        expect(esActual('/mesas', '/mesas-x')).toBe(false);
    });

    it('acepta href absoluto', () => {
        expect(esActual('http://localhost/cuenta', '/cuenta')).toBe(true);
    });
});
```

- [ ] **Step 4: Ver fallar.** Run: `npm test` → FAIL (los módulos no existen).

- [ ] **Step 5: Implementar.** `resources/js/lib/formato.ts`:

```ts
// Formatos de presentación (RNF-09): es-CO y hora de Colombia (CLAUDE.md §5).
const ZONA = 'America/Bogota';

const numero = new Intl.NumberFormat('es-CO');
const fecha = new Intl.DateTimeFormat('es-CO', {
    timeZone: ZONA,
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
});
const hora = new Intl.DateTimeFormat('es-CO', {
    timeZone: ZONA,
    hour: 'numeric',
    minute: '2-digit',
    hour12: true,
});

export function num(valor: number): string {
    return numero.format(valor);
}

export function fechaCorta(iso: string): string {
    return fecha.format(new Date(iso));
}

export function horaCorta(iso: string): string {
    return hora.format(new Date(iso));
}

export function fechaHora(iso: string): string {
    return `${fechaCorta(iso)} ${horaCorta(iso)}`;
}
```

`resources/js/lib/navegacion.ts`:

```ts
/**
 * ¿La URL actual (`page.url`, con query) pertenece a la pantalla `href`? Coincide la ruta
 * exacta o una subruta (`/usuarios/12`), nunca un prefijo de otra palabra (`/registrar`).
 */
export function esActual(href: string, url: string): boolean {
    const ruta = new URL(href, 'http://x').pathname;
    const actual = new URL(url, 'http://x').pathname;

    return actual === ruta || actual.startsWith(`${ruta}/`);
}
```

Si la salida exacta de `Intl` en Node difiere de las cadenas esperadas (por ejemplo, `p.m.` sin espacio), ajustar **la implementación** (no la prueba) para producir `dd/mm/aaaa` y `h:mm a. m.` o `p. m.`, y anotar el ajuste en el informe.

- [ ] **Step 6: Ver pasar.** Run: `npm test` → PASS.

- [ ] **Step 7: CI.** En `.github/workflows/tests.yml`, después del paso `Types`, agregar:

```yaml
      - name: Pruebas del cliente (Vitest)
        run: npm test
```

- [ ] **Step 8: Correr todo y commit**

Run: `npm run lint && npm run types && npm test`

```bash
git add -A
git commit -m "test(F3): Vitest con Vite+, formato es-CO y pantalla actual del menú

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 5: `AppLayout` con barra, menú de píldoras y avisos

**Files:**
- Create: `resources/js/components/menu-pildoras.tsx`, `resources/js/components/menu-pildoras.test.tsx`, `resources/js/lib/avisos.test.ts`
- Modify: `resources/js/layouts/app-layout.tsx`, `resources/js/app.tsx`, `resources/js/lib/avisos.ts`

**Interfaces:**
- Consumes: las props compartidas `app`, `auth.user` (con `rol_etiqueta`) y `menu: EntradaMenu[]` (Tarea 2); `esActual` (Tarea 4); los tokens (Tarea 3).
- Produces: `MenuPildoras({ entradas, url }: { entradas: EntradaMenu[]; url: string })` (export por defecto); `AppLayout({ children })` persistente; `mostrarAviso(t: Toast)` sin cambios de firma.

- [ ] **Step 1: Prueba de `MenuPildoras`** — `resources/js/components/menu-pildoras.test.tsx`. Como `Link` de Inertia necesita el router, la prueba usa `vi.mock('@inertiajs/react', …)` con un `Link` que renderiza `<a>`:

```tsx
import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import MenuPildoras from '@/components/menu-pildoras';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...resto }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...resto}>
            {children}
        </a>
    ),
}));

const entradas = [
    { id: 'registrar', titulo: 'Registrar', href: '/registrar' },
    { id: 'registros', titulo: 'Mis registros', href: '/registros' },
    { id: 'cuenta', titulo: 'Mi cuenta', href: '/cuenta' },
];

describe('RF-SIS-07 menú de píldoras', () => {
    beforeEach(() => {
        Element.prototype.scrollIntoView = vi.fn();
    });

    it('muestra las entradas en orden dentro de una navegación con nombre', () => {
        render(<MenuPildoras entradas={entradas} url="/registrar" />);

        expect(screen.getByRole('navigation', { name: 'Menú principal' })).toBeInTheDocument();
        expect(screen.getAllByRole('link').map((a) => a.textContent)).toEqual([
            'Registrar',
            'Mis registros',
            'Mi cuenta',
        ]);
    });

    it('marca la pantalla actual con aria-current y la lleva a la vista', () => {
        render(<MenuPildoras entradas={entradas} url="/registros?pagina=2" />);

        const actual = screen.getByRole('link', { name: 'Mis registros' });
        expect(actual).toHaveAttribute('aria-current', 'page');
        expect(screen.getByRole('link', { name: 'Registrar' })).not.toHaveAttribute('aria-current');
        expect(Element.prototype.scrollIntoView).toHaveBeenCalledWith({ inline: 'center', block: 'nearest' });
    });

    it('sin entradas no dibuja nada', () => {
        const { container } = render(<MenuPildoras entradas={[]} url="/cuenta" />);

        expect(container).toBeEmptyDOMElement();
    });
});
```

- [ ] **Step 2: Prueba de los avisos (pendiente 7)** — `resources/js/lib/avisos.test.ts`. Comprueba tres cosas: que solo un error de red muestra "Sin conexión", que el aviso lleva un `id` fijo (así no se apila) y que otro error no se silencia:

```ts
import { HttpNetworkError } from '@inertiajs/core';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { escucharAvisos } from '@/lib/avisos';
import { TEXTOS } from '@/lib/textos';

const toast = vi.hoisted(() => ({ success: vi.fn(), warning: vi.fn(), error: vi.fn() }));
vi.mock('sonner', () => ({ toast }));

const manejadores = vi.hoisted(() => new Map<string, (evento: unknown) => unknown>());
vi.mock('@inertiajs/react', () => ({
    router: { on: (nombre: string, fn: (evento: unknown) => unknown) => manejadores.set(nombre, fn) },
}));

describe('avisos globales', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        manejadores.clear();
        escucharAvisos();
    });

    it('un error de red avisa "Sin conexión" con un id fijo y no lanza', () => {
        const resultado = manejadores.get('networkError')!({
            detail: { error: new HttpNetworkError('Network error', '/x') },
        });

        expect(toast.error).toHaveBeenCalledWith(TEXTOS.sinConexion, expect.objectContaining({ id: 'sin-conexion' }));
        expect(resultado).toBe(false);
    });

    it('un error que no es de red no se disfraza de "Sin conexión"', () => {
        const resultado = manejadores.get('networkError')!({ detail: { error: new TypeError('fallo al dibujar') } });

        expect(toast.error).not.toHaveBeenCalled();
        expect(resultado).not.toBe(false);
    });

    it('muestra el flash toast de la visita', () => {
        manejadores.get('flash')!({ detail: { flash: { toast: { tipo: 'exito', mensaje: 'Listo.' } } } });

        expect(toast.success).toHaveBeenCalledWith('Listo.');
    });
});
```

`HttpNetworkError` se exporta desde `@inertiajs/core` (ver `node_modules/@inertiajs/core/types/index.d.ts`).

- [ ] **Step 3: Ver fallar.** Run: `npm test` → FAIL.

- [ ] **Step 4: `avisos.ts`.** Reemplazar el manejador de `networkError`:

```ts
    router.on('networkError', (event) => {
        // Solo la falta de conexión: un error al dibujar la página no es "sin conexión" y debe verse.
        if (!(event.detail.error instanceof HttpNetworkError)) {
            return;
        }

        toast.error(TEXTOS.sinConexion, {
            id: 'sin-conexion',
            duration: DURACION_ERROR,
        });

        // Ya se avisó: la visita no se rechaza con un error sin capturar.
        return false;
    });
```

con `import { HttpNetworkError } from '@inertiajs/core';`. Inertia emite `networkError` para cualquier error que no sea una respuesta HTTP (también una excepción al dibujar la página), por eso se filtra por la clase.

- [ ] **Step 5: `menu-pildoras.tsx`**

```tsx
import { Link } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { esActual } from '@/lib/navegacion';
import { cn } from '@/lib/utils';
import type { EntradaMenu } from '@/types';

type Props = { entradas: EntradaMenu[]; url: string };

/** Menú principal (doc 06 §2): píldoras con desplazamiento horizontal; la actual, centrada. */
export default function MenuPildoras({ entradas, url }: Props) {
    const actual = useRef<HTMLAnchorElement>(null);

    useEffect(() => {
        actual.current?.scrollIntoView({ inline: 'center', block: 'nearest' });
    }, [url]);

    if (entradas.length === 0) {
        return null;
    }

    return (
        <nav aria-label="Menú principal">
            <ul className="sin-barra mx-auto flex max-w-[1180px] gap-2 overflow-x-auto px-4 pb-2.5">
                {entradas.map((entrada) => {
                    const activa = esActual(entrada.href, url);

                    return (
                        <li key={entrada.id} className="shrink-0">
                            <Link
                                ref={activa ? actual : undefined}
                                href={entrada.href}
                                aria-current={activa ? 'page' : undefined}
                                className={cn(
                                    'inline-flex min-h-11 items-center rounded-full px-4 text-sm font-semibold whitespace-nowrap outline-none focus-visible:ring-[3px] focus-visible:ring-acento/60',
                                    activa ? 'bg-acento text-texto' : 'bg-white/10 text-white hover:bg-white/20',
                                )}
                            >
                                {entrada.titulo}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
```

- [ ] **Step 6: `app-layout.tsx`**

```tsx
import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import MenuPildoras from '@/components/menu-pildoras';

/** Marco de las pantallas con menú (doc 06 §3, RF-SIS-07). Persistente entre visitas. */
export default function AppLayout({ children }: { children: ReactNode }) {
    const { props, url } = usePage();
    const { app, auth, menu } = props;
    const usuario = auth.user;

    return (
        <div className="min-h-svh bg-fondo">
            <header className="sticky top-0 z-40 bg-primario pt-[env(safe-area-inset-top)] text-white shadow-tarjeta">
                <div className="mx-auto flex max-w-[1180px] items-center gap-3 px-4 py-2.5">
                    <img src="/icono.svg" alt="" className="size-7 shrink-0" />
                    <p className="min-w-0 flex-1 truncate font-semibold">{app.nombre}</p>
                    {usuario && (
                        <div className="max-w-[55%] min-w-0 text-right text-sm leading-tight">
                            <p className="truncate font-semibold">
                                {usuario.codigo} · {usuario.nombre}
                            </p>
                            <p className="truncate text-white/80">{usuario.rol_etiqueta}</p>
                        </div>
                    )}
                </div>
                <MenuPildoras entradas={menu} url={url} />
            </header>
            <main className="mx-auto max-w-[1180px] p-4 pb-[max(1rem,env(safe-area-inset-bottom))]">{children}</main>
        </div>
    );
}
```

- [ ] **Step 7: `app.tsx` sin cast (pendiente 9).** En `title`, usar `page.props.app.nombre` sin `as AppInfo` (el tipo llega por `sharedPageProps` de `global.d.ts`) y quitar el import de `AppInfo` si queda sin uso. Si TypeScript no infiere el tipo dentro de `title`, tipar el parámetro con los tipos de página de `@inertiajs/core`, sin `as`.

- [ ] **Step 8: Ver pasar y correr todo**

Run: `npm test && npm run lint && npm run types && npm run build && php artisan test`
Expected: verde.

- [ ] **Step 9: Commit**

```bash
git add -A
git commit -m "feat(F3): barra con menú de píldoras por rol y aviso de conexión sin falsos positivos

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 6: Componentes base y CSP de vaul

**Files:**
- Create: `build/sin-estilo-en-linea.ts`, `build/sin-estilo-en-linea.test.ts`, `resources/js/components/ui/drawer.tsx`, `resources/js/hooks/use-es-escritorio.ts`, `resources/js/components/{campo,modal,confirmar,mostrar-clave,chip,kpi,barrita,paginacion}.tsx`, `resources/js/components/componentes-base.test.tsx`
- Modify: `vite.config.ts`, `tsconfig.json` (si no incluye `build/`), `resources/css/app.css`, `resources/js/layouts/app-layout.tsx`, `resources/js/lib/textos.ts`, `resources/js/types/compartido.ts`, `resources/js/types/global.d.ts`, `tests/Feature/Acceso/CabecerasTest.php`

**Interfaces:**
- Consumes: `num` (Tarea 4), los tokens (Tarea 3), `Button`, `Label`, `Dialog*` (shadcn), `InputError` y `Spinner`.
- Produces (todos los componentes con export por defecto):
  - `sinEstiloEnLinea(paquetes: Array<{ nombre: string; archivo: RegExp }>): Plugin` y `PAQUETES_CON_ESTILO` (Vite).
  - `useEsEscritorio(): boolean` (≥ 640 px).
  - `Campo({ id, etiqueta, nota?, error?, opcional?, className?, children: (control: { id: string; 'aria-invalid'?: true; 'aria-describedby'?: string }) => ReactNode })`.
  - `Modal({ abierto, onCerrar, titulo, descripcion?, children?, acciones?, rol? })`.
  - `Confirmar({ abierto, onCerrar, titulo, mensaje, textoConfirmar?, peligro?, onConfirmar: () => unknown })`: cierra salvo que `onConfirmar` devuelva `false` (o una promesa que resuelve en `false`).
  - `MostrarClave({ credenciales: Credenciales | null, onCerrar })`, con el tipo `Credenciales = { titulo: string; usuario: string; clave: string }` en `flash.credenciales`.
  - `Chip({ variante: 'dup' | 'sinmesa' | 'ok' | 'mal' | 'rol', children })`, `Kpi({ valor: number; texto: string; alerta?: boolean })`, `Barrita({ valor: number; maximo: number; etiqueta: string })` y `Paginacion({ paginador: Paginador<unknown> })`.
  - El tipo `Paginador<T> = { data: T[]; from: number | null; to: number | null; total: number; prev_page_url: string | null; next_page_url: string | null }`.

- [ ] **Step 1: Prueba del plugin (pendiente 10 y D5)** — `build/sin-estilo-en-linea.test.ts`:

```ts
import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vite-plus/test';
import { PAQUETES_CON_ESTILO, sinEstiloEnLinea } from './sin-estilo-en-linea';

type Contexto = { error: (m: string) => never };
const contexto: Contexto = {
    error: (m: string) => {
        throw new Error(m);
    },
};

function transformar(id: string, code: string) {
    const plugin = sinEstiloEnLinea(PAQUETES_CON_ESTILO);
    const transform = plugin.transform as (this: Contexto, code: string, id: string) => { code: string } | null;

    return transform.call(contexto, code, id);
}

describe('RNF-04 sin <style> en línea (sonner y vaul)', () => {
    it.each([
        ['sonner', 'node_modules/sonner/dist/index.mjs'],
        ['vaul', 'node_modules/vaul/dist/index.mjs'],
    ])('quita la inserción de CSS de %s', (_nombre, archivo) => {
        const salida = transformar(`/app/${archivo}`, readFileSync(archivo, 'utf8'));

        expect(salida?.code).not.toMatch(/__insertCSS\("/);
    });

    it('no toca otros módulos', () => {
        expect(transformar('/app/resources/js/app.tsx', 'x')).toBeNull();
    });

    it('falla si una versión nueva cambia la llamada', () => {
        expect(() => transformar('/app/node_modules/vaul/dist/index.mjs', 'nada que quitar')).toThrow(/vaul/);
    });

    it('falla al terminar la compilación si no vio un paquete', () => {
        const plugin = sinEstiloEnLinea(PAQUETES_CON_ESTILO);
        const buildEnd = plugin.buildEnd as (this: Contexto) => void;

        expect(() => buildEnd.call(contexto)).toThrow(/sonner|vaul/);
    });
});
```

- [ ] **Step 2: Implementar el plugin.** Mover la función de `vite.config.ts` a `build/sin-estilo-en-linea.ts`:

```ts
import type { Plugin } from 'vite';

type Paquete = { nombre: string; archivo: RegExp };

/** Paquetes que insertan su CSS con un <style> sin nonce; su CSS se importa en app.css. */
export const PAQUETES_CON_ESTILO: Paquete[] = [
    { nombre: 'sonner', archivo: /[\\/]node_modules[\\/]sonner[\\/]dist[\\/]index\.mjs$/ },
    { nombre: 'vaul', archivo: /[\\/]node_modules[\\/]vaul[\\/]dist[\\/]index\.mjs$/ },
];

/**
 * La CSP (sin 'unsafe-inline') bloquea el <style> sin nonce que sonner y vaul crean al
 * importarse. Se quita la llamada que lo inserta; si una versión nueva la cambia, o si un
 * paquete esperado no pasó por la compilación, la compilación falla en lugar de romper la
 * CSP sin avisar (RNF-04, doc 06 §7).
 */
export function sinEstiloEnLinea(paquetes: Paquete[]): Plugin {
    const llamada = /__insertCSS\("(?:[^"\\]|\\.)*"\);?/g;
    const vistos = new Set<string>();

    return {
        name: 'sin-estilo-en-linea',
        enforce: 'pre',
        buildStart() {
            vistos.clear();
        },
        transform(code, id) {
            const paquete = paquetes.find((p) => p.archivo.test(id));

            if (!paquete) {
                return null;
            }

            const llamadas = code.match(llamada)?.length ?? 0;

            if (llamadas !== 1) {
                this.error(
                    `${paquete.nombre}: se esperaba 1 llamada a __insertCSS y hay ${llamadas}. Revise el plugin sinEstiloEnLinea.`,
                );
            }

            vistos.add(paquete.nombre);

            return { code: code.replace(llamada, ''), map: null };
        },
        buildEnd() {
            const faltan = paquetes.filter((p) => !vistos.has(p.nombre)).map((p) => p.nombre);

            if (faltan.length > 0) {
                this.error(
                    `sinEstiloEnLinea: no pasó por la compilación ${faltan.join(', ')}. Si ya no se usa, quítelo de PAQUETES_CON_ESTILO.`,
                );
            }
        },
    };
}
```

**Ojo con `buildEnd`:**
- En `vp dev`, Vite no transforma igual los módulos de `node_modules` ya pre-empaquetados, así que la comprobación de `buildEnd` debe limitarse a `vp build`. Usar `apply: 'build'` **solo si** con él el plugin sigue quitando la llamada en `vp build` y la prueba RNF-04 de `CabecerasTest` pasa. Si no, limitar solo la comprobación (por ejemplo, guardando `config.command` en `configResolved` y saltando el chequeo cuando no es `build`). Explicar la decisión en un comentario.
- Mientras ningún componente use vaul, `buildEnd` fallaría con "vaul". Por eso en esta misma tarea `AppLayout` monta `MostrarClave` (Step 8), que usa `Modal` → `Drawer` → vaul, y vaul siempre entra al bundle.

En `vite.config.ts`: borrar la función local, importar `import { PAQUETES_CON_ESTILO, sinEstiloEnLinea } from './build/sin-estilo-en-linea';` y en `plugins` usar `sinEstiloEnLinea(PAQUETES_CON_ESTILO)`. En `app.css`, junto al import de sonner, agregar `@import 'vaul/style.css';` con el comentario "CSS del Drawer (vaul) en el paquete; su JS ya no lo inserta (vite.config.ts)". Si `tsconfig.json` no incluye `build/`, agregarlo a `include` para que `vp check` lo vea.

- [ ] **Step 3: Prueba de la CSP sobre el build.** En `tests/Feature/Acceso/CabecerasTest.php`, renombrar el `describe('RNF-04 Avisos (sonner) sin estilos en línea'…)` a `'RNF-04 Avisos (sonner) y Drawer (vaul) sin estilos en línea'` y agregar:

```php
    it('el JS compilado no inserta el CSS de vaul y el CSS compilado sí lo incluye', function () {
        // Fragmento del CSS que vaul trae dentro de su JS (también está en vaul/style.css).
        $fragmento = 'touch-action:none;will-change:transform';

        /** @var array<string, array{file: string, css?: list<string>}> $manifiesto */
        $manifiesto = json_decode((string) file_get_contents(public_path('build/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $archivos = collect($manifiesto)
            ->flatMap(fn (array $entrada): array => [$entrada['file'], ...($entrada['css'] ?? [])])
            ->unique();
        $contenido = fn (string $extension): string => $archivos
            ->filter(fn (string $archivo): bool => str_ends_with($archivo, $extension))
            ->map(fn (string $archivo): string => (string) file_get_contents(public_path('build/'.$archivo)))
            ->implode("\n");

        expect($contenido('.js'))->not->toContain($fragmento)
            ->and($contenido('.js'))->toContain('data-vaul-drawer')
            ->and($contenido('.css'))->toContain('data-vaul-drawer');
    });
```

Si el CSS minificado reescribe el fragmento (por ejemplo, con espacios), elegir otro fragmento literal que aparezca tanto en `node_modules/vaul/dist/index.mjs` (dentro de `__insertCSS`) como en el `.css` compilado.

- [ ] **Step 4: Drawer de shadcn.** Run: `npx shadcn@latest add drawer --yes`, que crea `resources/js/components/ui/drawer.tsx` sobre vaul. Si el CLI no puede, escribir a mano el componente estándar de shadcn new-york (`Drawer`, `DrawerContent`, `DrawerHeader`, `DrawerFooter`, `DrawerTitle`, `DrawerDescription`, `DrawerClose`). Quitar sus clases `dark:`. `DrawerContent` queda con `max-h-[92vh]` y `rounded-t-2xl` (16 px).

- [ ] **Step 5: `use-es-escritorio.ts`**

```ts
import { useSyncExternalStore } from 'react';

const consulta = '(min-width: 640px)';

function suscribir(avisar: () => void): () => void {
    const medios = window.matchMedia(consulta);
    medios.addEventListener('change', avisar);

    return () => medios.removeEventListener('change', avisar);
}

/** ≥ 640 px (doc 06 §2): modales como Dialog; por debajo, bottom sheet. */
export function useEsEscritorio(): boolean {
    return useSyncExternalStore(suscribir, () => window.matchMedia(consulta).matches, () => false);
}
```

- [ ] **Step 6: Pruebas de los componentes** — `resources/js/components/componentes-base.test.tsx`. Como jsdom no tiene `matchMedia`, el archivo lo define antes de cada prueba:

```tsx
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import Barrita from '@/components/barrita';
import Campo from '@/components/campo';
import Chip from '@/components/chip';
import Confirmar from '@/components/confirmar';
import Kpi from '@/components/kpi';
import MostrarClave from '@/components/mostrar-clave';
import Paginacion from '@/components/paginacion';

vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...resto }: { href: string; children: React.ReactNode }) => (
        <a href={href} {...resto}>
            {children}
        </a>
    ),
}));

function pantalla(escritorio: boolean) {
    window.matchMedia = vi.fn().mockImplementation((q: string) => ({
        matches: escritorio,
        media: q,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
    }));
}

describe('Campo (RNF-06)', () => {
    it('asocia etiqueta, nota y error al control', () => {
        render(
            <Campo id="cedula" etiqueta="Cédula" nota="Solo números." error="La cédula es obligatoria.">
                {(control) => <input {...control} />}
            </Campo>,
        );

        const input = screen.getByLabelText('Cédula');
        expect(input).toHaveAttribute('aria-invalid', 'true');
        expect(input).toHaveAccessibleDescription('Solo números. La cédula es obligatoria.');
    });

    it('marca "(opcional)" y no declara error sin error', () => {
        render(
            <Campo id="mesa" etiqueta="Mesa" opcional>
                {(control) => <input {...control} />}
            </Campo>,
        );

        expect(screen.getByText('(opcional)')).toBeInTheDocument();
        expect(screen.getByRole('textbox')).not.toHaveAttribute('aria-invalid');
    });
});

describe('Confirmar (RNF-06, doc 06 §4)', () => {
    beforeEach(() => pantalla(true));

    it('cierra al confirmar', async () => {
        const onCerrar = vi.fn();
        render(<Confirmar abierto onCerrar={onCerrar} titulo="¿Eliminar?" mensaje="No se puede deshacer." onConfirmar={() => undefined} />);

        await userEvent.click(screen.getByRole('button', { name: 'Confirmar' }));

        expect(onCerrar).toHaveBeenCalled();
    });

    it('no cierra si la acción devuelve false y deshabilita mientras corre', async () => {
        const onCerrar = vi.fn();
        let terminar: (v: boolean) => void = () => undefined;
        const accion = () =>
            new Promise<boolean>((resolver) => {
                terminar = resolver;
            });
        render(<Confirmar abierto onCerrar={onCerrar} titulo="¿Eliminar?" mensaje="x" onConfirmar={accion} />);

        await userEvent.click(screen.getByRole('button', { name: 'Confirmar' }));
        expect(screen.getByRole('button', { name: /Confirmar/ })).toBeDisabled();

        terminar(false);
        await vi.waitFor(() => expect(screen.getByRole('button', { name: /Confirmar/ })).toBeEnabled());
        expect(onCerrar).not.toHaveBeenCalled();
    });

    it('Escape cierra', async () => {
        const onCerrar = vi.fn();
        render(<Confirmar abierto onCerrar={onCerrar} titulo="¿Salir?" mensaje="x" onConfirmar={() => undefined} />);

        await userEvent.keyboard('{Escape}');

        expect(onCerrar).toHaveBeenCalled();
    });

    it('es un alertdialog con su título', () => {
        render(<Confirmar abierto onCerrar={vi.fn()} titulo="¿Eliminar?" mensaje="x" onConfirmar={() => undefined} />);

        expect(screen.getByRole('alertdialog', { name: '¿Eliminar?' })).toBeInTheDocument();
    });
});

describe('MostrarClave (RF-AUT-07)', () => {
    beforeEach(() => pantalla(false));

    it('muestra usuario y contraseña con los avisos de la spec', () => {
        render(
            <MostrarClave credenciales={{ titulo: 'Usuario creado', usuario: 'ana.perez', clave: 'abcde-fghjk' }} onCerrar={vi.fn()} />,
        );

        expect(screen.getByRole('dialog', { name: 'Usuario creado' })).toBeInTheDocument();
        expect(screen.getByText('ana.perez')).toBeInTheDocument();
        expect(screen.getByText('abcde-fghjk')).toBeInTheDocument();
        expect(
            screen.getByText('Entregue estos datos a la persona de forma privada. Deberá cambiar la contraseña en su primer ingreso.'),
        ).toBeInTheDocument();
        expect(screen.getByText('Esta contraseña no se volverá a mostrar.')).toBeInTheDocument();
    });

    it('sin credenciales no muestra nada', () => {
        render(<MostrarClave credenciales={null} onCerrar={vi.fn()} />);

        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });
});

describe('Chip, Kpi, Barrita y Paginacion (RNF-09)', () => {
    it('Chip muestra su texto', () => {
        render(<Chip variante="dup">Duplicado</Chip>);

        expect(screen.getByText('Duplicado')).toBeInTheDocument();
    });

    it('Kpi formatea el número es-CO', () => {
        render(<Kpi valor={12345} texto="Registrados" />);

        expect(screen.getByText('12.345')).toBeInTheDocument();
        expect(screen.getByText('Registrados')).toBeInTheDocument();
    });

    it('Barrita es proporcional y nunca pasa de 100 % ni baja de 0', () => {
        const { rerender, getByTestId } = render(<Barrita valor={25} maximo={100} etiqueta="25 de 100" />);
        expect(getByTestId('barrita-relleno').style.width).toBe('25%');

        rerender(<Barrita valor={5} maximo={0} etiqueta="sin datos" />);
        expect(getByTestId('barrita-relleno').style.width).toBe('0%');

        rerender(<Barrita valor={150} maximo={100} etiqueta="más" />);
        expect(getByTestId('barrita-relleno').style.width).toBe('100%');
    });

    it('Paginacion muestra el rango y los enlaces que existen', () => {
        render(
            <Paginacion paginador={{ data: [], from: 51, to: 100, total: 1234, prev_page_url: '/registros?page=1', next_page_url: null }} />,
        );

        expect(screen.getByRole('navigation', { name: 'Paginación' })).toHaveTextContent('51–100 de 1.234');
        expect(screen.getByRole('link', { name: /Anterior/ })).toHaveAttribute('href', '/registros?page=1');
        expect(screen.queryByRole('link', { name: /Siguiente/ })).not.toBeInTheDocument();
    });

    it('Paginacion sin resultados no dibuja nada', () => {
        const { container } = render(
            <Paginacion paginador={{ data: [], from: null, to: null, total: 0, prev_page_url: null, next_page_url: null }} />,
        );

        expect(container).toBeEmptyDOMElement();
    });
});
```

Run: `npm test` → FAIL (los componentes no existen).

- [ ] **Step 7: Implementar los componentes.**

`campo.tsx`:

```tsx
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type Control = { id: string; 'aria-invalid'?: true; 'aria-describedby'?: string };

type Props = {
    id: string;
    etiqueta: string;
    nota?: string;
    error?: string;
    opcional?: boolean;
    className?: string;
    children: (control: Control) => ReactNode;
};

/** Etiqueta asociada, control, nota y error en línea (doc 06 §4, RNF-06). */
export default function Campo({ id, etiqueta, nota, error, opcional, className, children }: Props) {
    const describe = [nota && `${id}-nota`, error && `${id}-error`].filter(Boolean).join(' ');

    return (
        <div className={cn('grid gap-1.5', className)}>
            <Label htmlFor={id}>
                {etiqueta}
                {opcional && <span className="font-normal text-suave"> (opcional)</span>}
            </Label>
            {children({ id, 'aria-invalid': error ? true : undefined, 'aria-describedby': describe || undefined })}
            {nota && (
                <p id={`${id}-nota`} className="text-sm text-suave">
                    {nota}
                </p>
            )}
            <InputError id={`${id}-error`} role="alert" message={error} />
        </div>
    );
}
```

`modal.tsx`:

```tsx
import type { ReactNode } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Drawer, DrawerContent, DrawerDescription, DrawerFooter, DrawerHeader, DrawerTitle } from '@/components/ui/drawer';
import { useEsEscritorio } from '@/hooks/use-es-escritorio';

type Props = {
    abierto: boolean;
    onCerrar: () => void;
    titulo: string;
    descripcion?: string;
    children?: ReactNode;
    acciones?: ReactNode;
    rol?: 'dialog' | 'alertdialog';
};

/**
 * Modal responsivo (doc 06 §2 y §4): bottom sheet en móvil, Dialog centrado desde 640 px.
 * Radix/vaul dan foco al primer control, Escape y clic en el velo cierran, y el foco vuelve
 * al cerrar (RNF-06). Al cambiar de pantalla se desmonta con la página (RF-SIS-06).
 */
export default function Modal({ abierto, onCerrar, titulo, descripcion, children, acciones, rol = 'dialog' }: Props) {
    const escritorio = useEsEscritorio();
    const cambiar = (abiertoAhora: boolean) => {
        if (!abiertoAhora) {
            onCerrar();
        }
    };
    // Sin descripción, Radix pide decirlo explícitamente con aria-describedby={undefined}.
    const sinDescripcion = descripcion ? {} : { 'aria-describedby': undefined };

    if (escritorio) {
        return (
            <Dialog open={abierto} onOpenChange={cambiar}>
                <DialogContent role={rol} className="max-w-[560px] rounded-2xl" {...sinDescripcion}>
                    <DialogHeader>
                        <DialogTitle>{titulo}</DialogTitle>
                        {descripcion && <DialogDescription>{descripcion}</DialogDescription>}
                    </DialogHeader>
                    {children}
                    {acciones && <DialogFooter className="gap-2">{acciones}</DialogFooter>}
                </DialogContent>
            </Dialog>
        );
    }

    return (
        <Drawer open={abierto} onOpenChange={cambiar}>
            <DrawerContent role={rol} className="max-h-[92vh]" {...sinDescripcion}>
                <DrawerHeader className="text-left">
                    <DrawerTitle>{titulo}</DrawerTitle>
                    {descripcion && <DrawerDescription>{descripcion}</DrawerDescription>}
                </DrawerHeader>
                {children && <div className="overflow-y-auto px-4">{children}</div>}
                {acciones && (
                    <DrawerFooter className="flex-row justify-end gap-2 pb-[max(1rem,env(safe-area-inset-bottom))]">{acciones}</DrawerFooter>
                )}
            </DrawerContent>
        </Drawer>
    );
}
```

`confirmar.tsx`:

```tsx
import { useState } from 'react';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    abierto: boolean;
    onCerrar: () => void;
    titulo: string;
    mensaje: string;
    textoConfirmar?: string;
    peligro?: boolean;
    /** Si devuelve `false` (o una promesa que resuelve en `false`), el modal queda abierto. */
    onConfirmar: () => unknown;
};

export default function Confirmar({ abierto, onCerrar, titulo, mensaje, textoConfirmar = 'Confirmar', peligro = false, onConfirmar }: Props) {
    const [ocupado, setOcupado] = useState(false);

    async function confirmar() {
        setOcupado(true);

        try {
            if ((await onConfirmar()) !== false) {
                onCerrar();
            }
        } finally {
            setOcupado(false);
        }
    }

    return (
        <Modal
            abierto={abierto}
            onCerrar={onCerrar}
            titulo={titulo}
            descripcion={mensaje}
            rol="alertdialog"
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar} disabled={ocupado}>
                        Cancelar
                    </Button>
                    <Button variant={peligro ? 'destructive' : 'default'} onClick={() => void confirmar()} disabled={ocupado}>
                        {ocupado && <Spinner />}
                        {textoConfirmar}
                    </Button>
                </>
            }
        />
    );
}
```

`mostrar-clave.tsx`:

```tsx
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { TEXTOS } from '@/lib/textos';
import type { Credenciales } from '@/types';

type Props = { credenciales: Credenciales | null; onCerrar: () => void };

const caja = 'rounded-control bg-neutro-fondo p-3 font-mono text-[1.3rem] select-all';

/** Usuario y contraseña temporal, una sola vez (RF-AUT-07, doc 06 §4). */
export default function MostrarClave({ credenciales, onCerrar }: Props) {
    if (!credenciales) {
        return null;
    }

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo={credenciales.titulo}
            descripcion={TEXTOS.entregarCredenciales}
            acciones={<Button onClick={onCerrar}>Listo</Button>}
        >
            <dl className="grid gap-3">
                <div>
                    <dt className="text-sm text-suave">Usuario</dt>
                    <dd className={caja}>{credenciales.usuario}</dd>
                </div>
                <div>
                    <dt className="text-sm text-suave">Contraseña</dt>
                    <dd className={caja}>{credenciales.clave}</dd>
                </div>
            </dl>
            <p className="mt-3 text-sm font-semibold text-alerta">{TEXTOS.claveUnaVez}</p>
        </Modal>
    );
}
```

En `lib/textos.ts`, agregar a `TEXTOS`:

```ts
    entregarCredenciales:
        'Entregue estos datos a la persona de forma privada. Deberá cambiar la contraseña en su primer ingreso.',
    claveUnaVez: 'Esta contraseña no se volverá a mostrar.',
```

`chip.tsx`:

```tsx
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

const VARIANTES = {
    dup: 'bg-alerta-fondo text-alerta',
    sinmesa: 'bg-neutro-fondo text-suave',
    ok: 'bg-ok-fondo text-ok',
    mal: 'bg-peligro-fondo text-peligro',
    rol: 'bg-chip-rol text-primario',
} as const;

type Props = { variante: keyof typeof VARIANTES; children: ReactNode };

/** Etiqueta corta de estado (doc 06 §4): texto oscuro sobre fondo claro (contraste AA). */
export default function Chip({ variante, children }: Props) {
    return (
        <span className={cn('inline-flex items-center rounded-full px-2 py-0.5 text-[0.72rem] font-semibold uppercase', VARIANTES[variante])}>
            {children}
        </span>
    );
}
```

`kpi.tsx`:

```tsx
import { num } from '@/lib/formato';
import { cn } from '@/lib/utils';

type Props = { valor: number; texto: string; alerta?: boolean };

/** Cifra grande + texto (doc 06 §4); la variante alerta usa el ámbar oscuro (contraste AA). */
export default function Kpi({ valor, texto, alerta = false }: Props) {
    return (
        <div className="rounded-tarjeta bg-superficie p-3 shadow-tarjeta">
            <p className={cn('text-2xl font-bold tabular-nums', alerta ? 'text-alerta' : 'text-primario')}>{num(valor)}</p>
            <p className="text-sm text-suave">{texto}</p>
        </div>
    );
}
```

`barrita.tsx`:

```tsx
type Props = { valor: number; maximo: number; etiqueta: string };

/** Barra proporcional; el ancho va por `style` de React (CSSOM, permitido por la CSP). */
export default function Barrita({ valor, maximo, etiqueta }: Props) {
    const porcentaje = maximo > 0 ? Math.min(100, Math.max(0, (valor / maximo) * 100)) : 0;

    return (
        <div className="h-2 w-full rounded-full bg-neutro-fondo" role="img" aria-label={etiqueta}>
            <div data-testid="barrita-relleno" className="h-full rounded-full bg-primario-2" style={{ width: `${porcentaje}%` }} />
        </div>
    );
}
```

`paginacion.tsx`:

```tsx
import { Link } from '@inertiajs/react';
import { num } from '@/lib/formato';
import type { Paginador } from '@/types';

const enlace = 'inline-flex min-h-11 items-center rounded-control px-3 font-semibold text-primario-2 hover:bg-neutro-fondo';

/** "‹ Anterior · {desde}–{hasta} de {total} · Siguiente ›" (doc 06 §4). */
export default function Paginacion({ paginador }: { paginador: Paginador<unknown> }) {
    const { from, to, total, prev_page_url: anterior, next_page_url: siguiente } = paginador;

    if (total === 0) {
        return null;
    }

    return (
        <nav aria-label="Paginación" className="flex flex-wrap items-center justify-center gap-2 py-3 text-sm">
            {anterior && (
                <Link href={anterior} className={enlace}>
                    ‹ Anterior
                </Link>
            )}
            <span className="text-suave tabular-nums">
                {num(from ?? 0)}–{num(to ?? 0)} de {num(total)}
            </span>
            {siguiente && (
                <Link href={siguiente} className={enlace}>
                    Siguiente ›
                </Link>
            )}
        </nav>
    );
}
```

Tipos en `resources/js/types/compartido.ts`:

```ts
/** Credenciales que se muestran una sola vez (`flash.credenciales`, RF-AUT-07). */
export type Credenciales = { titulo: string; usuario: string; clave: string };

/** Paginador de Laravel tal como llega en las props (`->paginate()`). */
export type Paginador<T> = {
    data: T[];
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
```

En `global.d.ts`, dentro de `flashDataType`, agregar `credenciales?: Credenciales;`.

- [ ] **Step 8: `flash.credenciales` en el layout.** En `app-layout.tsx`, dentro del componente:

```tsx
    const [credenciales, setCredenciales] = useState<Credenciales | null>(null);

    // RF-AUT-07: el flash de la visita abre las credenciales; se ven una sola vez.
    useEffect(
        () =>
            router.on('flash', (event) => {
                const nuevas = event.detail.flash.credenciales;

                if (nuevas) {
                    setCredenciales(nuevas);
                }
            }),
        [],
    );
```

y, antes de cerrar el `<div>` raíz, `<MostrarClave credenciales={credenciales} onCerrar={() => setCredenciales(null)} />`. Imports: `router` de `@inertiajs/react`, `useEffect`, `useState`, `MostrarClave` y el tipo `Credenciales`.

- [ ] **Step 9: Ver pasar y correr todo**

Run: `npm test && npm run lint && npm run types && npm run build && php artisan test`
Expected: verde. La prueba de vaul de `CabecerasTest` pasa porque `AppLayout` incluye `MostrarClave` → `Modal` → `Drawer`.

- [ ] **Step 10: Commit**

```bash
git add -A
git commit -m "feat(F3): componentes base (Campo, Modal, Confirmar, MostrarClave, Chip, Kpi, Barrita, Paginacion) y vaul compatible con la CSP

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 7: Página Mi cuenta (RF-CTA-01)

**Files:**
- Modify: `resources/js/pages/Cuenta/Show.tsx`
- Create: `resources/js/pages/Cuenta/Show.test.tsx`

**Interfaces:**
- Consumes: `auth.user` (`nombre`, `rol_etiqueta`, `codigo`, `usuario`, `coordinador`), las rutas Wayfinder `logout` (`@/routes`) y `update` (`@/routes/clave`), `Campo`, `PasswordInput`, `Button` y `Spinner`.
- Produces: la página final de Mi cuenta.

- [ ] **Step 1: Prueba** — `resources/js/pages/Cuenta/Show.test.tsx`. Renderiza la página con `usePage` simulado y comprueba los textos de RF-CTA-01:

```tsx
import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import CuentaShow from '@/pages/Cuenta/Show';

const usuario = vi.hoisted(() => ({
    id: 1,
    codigo: 'L-007',
    nombre: 'Ana Pérez',
    usuario: 'ana.perez',
    rol: 'lider',
    rol_etiqueta: 'Líder',
    cambiar_clave: false,
    coordinador: { codigo: 'C-002', nombre: 'Luis Gómez' },
}));

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    usePage: () => ({ props: { auth: { user: usuario } } }),
    Form: ({ children }: { children: (s: { processing: boolean; errors: Record<string, string> }) => React.ReactNode }) => (
        <form>{children({ processing: false, errors: {} })}</form>
    ),
    Link: ({ children }: { children: React.ReactNode }) => <button type="button">{children}</button>,
}));
vi.mock('@/routes', () => ({ logout: () => '/logout' }));
vi.mock('@/routes/clave', () => ({ update: { form: () => ({ action: '/cuenta/clave', method: 'put' }) } }));

describe('RF-CTA-01 Mi cuenta', () => {
    it('muestra los datos de la cuenta y el coordinador', () => {
        render(<CuentaShow />);

        expect(screen.getByRole('heading', { name: 'Ana Pérez' })).toBeInTheDocument();
        expect(screen.getByText('Líder · Código L-007 · Usuario ana.perez')).toBeInTheDocument();
        expect(screen.getByText('Coordinador: C-002 · Luis Gómez')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Cerrar sesión' })).toBeInTheDocument();
    });

    it('tiene el formulario de cambio de contraseña con sus campos', () => {
        render(<CuentaShow />);

        expect(screen.getByRole('heading', { name: 'Cambiar contraseña' })).toBeInTheDocument();
        expect(screen.getByLabelText('Contraseña actual')).toBeInTheDocument();
        expect(screen.getByLabelText('Nueva contraseña')).toHaveAccessibleDescription('Mínimo 8 caracteres, con letras y números.');
        expect(screen.getByLabelText('Repita la nueva contraseña')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Guardar contraseña' })).toBeInTheDocument();
    });
});
```

Si `PasswordInput` incluye un botón "mostrar contraseña" con nombre accesible, `getByLabelText` puede encontrar más de un elemento; en ese caso usar `getByLabelText('…', { selector: 'input' })`.

Run: `npm test` → FAIL.

- [ ] **Step 2: Implementar `Cuenta/Show.tsx`**

```tsx
import { Form, Head, Link, usePage } from '@inertiajs/react';
import Campo from '@/components/campo';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { update } from '@/routes/clave';

const tarjeta = 'rounded-tarjeta bg-superficie p-4 shadow-tarjeta';

// RF-CTA-01 · doc 06 §5.12. El cambio de contraseña usa la misma ruta del cambio obligatorio (RF-AUT-05).
export default function CuentaShow() {
    const usuario = usePage().props.auth.user;

    if (!usuario) {
        return null;
    }

    return (
        <>
            <Head title="Mi cuenta" />

            <div className="mx-auto grid max-w-[560px] gap-4">
                <section className={tarjeta}>
                    <h1 className="font-semibold">{usuario.nombre}</h1>
                    <p className="text-suave">
                        {usuario.rol_etiqueta} · Código {usuario.codigo} · Usuario {usuario.usuario}
                    </p>
                    {usuario.coordinador && (
                        <p className="text-suave">
                            Coordinador: {usuario.coordinador.codigo} · {usuario.coordinador.nombre}
                        </p>
                    )}
                    <Button asChild variant="outline" className="mt-4 w-full sm:w-auto">
                        <Link href={logout()} as="button">
                            Cerrar sesión
                        </Link>
                    </Button>
                </section>

                <section className={tarjeta} aria-labelledby="titulo-clave">
                    <h2 id="titulo-clave" className="mb-3 font-semibold">
                        Cambiar contraseña
                    </h2>
                    <Form {...update.form()} resetOnError resetOnSuccess preserveScroll className="grid gap-4">
                        {({ processing, errors }) => (
                            <>
                                <Campo id="current_password" etiqueta="Contraseña actual" error={errors.current_password}>
                                    {(control) => <PasswordInput {...control} name="current_password" required autoComplete="current-password" />}
                                </Campo>
                                <Campo id="password" etiqueta="Nueva contraseña" nota="Mínimo 8 caracteres, con letras y números." error={errors.password}>
                                    {(control) => (
                                        <PasswordInput {...control} name="password" required minLength={8} maxLength={200} autoComplete="new-password" />
                                    )}
                                </Campo>
                                <Campo id="password_confirmation" etiqueta="Repita la nueva contraseña">
                                    {(control) => <PasswordInput {...control} name="password_confirmation" required autoComplete="new-password" />}
                                </Campo>
                                <Button type="submit" size="lg" disabled={processing}>
                                    {processing && <Spinner />}
                                    Guardar contraseña
                                </Button>
                            </>
                        )}
                    </Form>
                </section>
            </div>
        </>
    );
}
```

Comprobar en `node_modules/@inertiajs/react/types` que `<Form>` acepta `preserveScroll` como prop. Si no, pasarlo como lo indique su API (por ejemplo, `options={{ preserveScroll: true }}`).

- [ ] **Step 3: Ver pasar y correr todo**

Run: `npm test && npm run lint && npm run types && npm run build && php artisan test`
Expected: verde.

- [ ] **Step 4: Commit**

```bash
git add -A
git commit -m "feat(F3): página Mi cuenta con cerrar sesión y cambio de contraseña (RF-CTA-01)

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 8: Higiene de pruebas heredada de F2-bis (pendientes 13, 14 y 15)

**Files:**
- Modify: `tests/Pest.php`, `tests/Unit/ReglasTest.php`, `tests/Feature/Acceso/{SesionTest,LoginTest}.php`, `tests/Feature/ArquitecturaTest.php`, `tests/Feature/Dominio/EsquemaTest.php`, `app/Http/Controllers/Auth/SesionController.php` (solo un comentario)
- Create: `tests/Support/ReglasDePrueba.php` (comprobar el `autoload-dev` de `composer.json`)

**Interfaces:**
- Consumes: los helpers existentes de `tests/Pest.php`.
- Produces: ningún cambio de comportamiento de la aplicación.

Antes de empezar, anotar el total de pruebas (`php artisan test | tail -3`).

- [ ] **Step 1: `ingresarComo` con el tipo correcto.** Cambiar su tipo de retorno a `Tests\TestCase` si PHPStan lo acepta (`actingAs()` de Pest devuelve el caso de prueba en curso). Si PHPStan nivel 7 no lo acepta, dejar `FoundationTestCase` con `@return TestCase` en PHPDoc y un `assert($caso instanceof TestCase)`. El objetivo es que el editor y PHPStan vean `Tests\TestCase`. Correr `./vendor/bin/phpstan analyse`.
- [ ] **Step 2: `ReglasDePrueba` fuera del archivo de pruebas.** Mover `final class ReglasDePrueba` de `tests/Unit/ReglasTest.php` a `tests/Support/ReglasDePrueba.php` con `namespace Tests\Support;` e importarla en la prueba. Si `autoload-dev` tiene `"Tests\\": "tests/"`, no hace falta tocar `composer.json`.
- [ ] **Step 3: `describe('RF-AUT-03')` en un solo archivo.** Ver dónde aparece con `grep -rn "describe('RF-AUT-03" tests`. Dejar el `describe` en el archivo que prueba el cierre de sesión y renombrar el otro bloque con el RF que de verdad prueba (o fusionar los casos), sin perder ninguna prueba.
- [ ] **Step 4: Cabeceras Inertia con el helper.** En `LoginTest`, reemplazar cualquier arreglo `['X-Inertia' => 'true', …]` escrito a mano por `cabecerasInertia()`.
- [ ] **Step 5: `ArquitecturaTest`.**
  - La exclusión por nombre de archivo pasa a una lista de rutas exactas, relativas a la raíz.
  - El escaneo solo lee archivos de texto por extensión (`php`, `ts`, `tsx`, `js`, `css`, `json`, `md`, `yml`, `yaml`) y salta los binarios.
  - Agregar una prueba que demuestre que no se leen otras extensiones (por ejemplo, que la lista de archivos escaneados no contiene `.png` aunque existan en `public/`).
- [ ] **Step 6: Pruebas de 3 días sin solaparse.** En `SesionTest`, las pruebas "exactamente a los 3 días" y "3 días y 1 s" pasan a un solo `it` con *dataset* de dos casos que conserva las dos fronteras: exactamente 3 días ⇒ la sesión sigue válida; 3 días + 1 s ⇒ termina. Se quita la parte que repetían.
- [ ] **Step 7: EsquemaTest (pendiente 14).**
  - Rehacer la prueba "rechaza como barrio el id de una responsabilidad": crear una responsabilidad real cuyo id **no** exista en `barrios` (si coincide con un barrio, borrar ese barrio) y comprobar la violación de FK al usarlo como `barrio_id`.
  - Agregar pruebas de FK para `testigos.puesto_id`, `testigos.responsabilidad_id` y `reportes_mesa.puesto_id`: insertar con un id inexistente ⇒ `QueryException` con SQLSTATE `23503`.
- [ ] **Step 8: `SesionController` (pendiente 15).** Leer `vendor/laravel/framework/src/Illuminate/Session/Store.php` (`regenerate()`, `migrate()`) y `SessionGuard::login` (`updateSession`). Encima de `$request->session()->regenerate();`, agregar un comentario de una línea que diga por qué se conserva aunque `Auth::attempt` ya cambió el id, por ejemplo: "Igual que el starter kit: …". El código no cambia.
- [ ] **Step 9: Correr todo**

Run: `php artisan test && ./vendor/bin/pint && ./vendor/bin/phpstan analyse`
Expected: verde. El total de pruebas solo baja por la fusión de casos repetidos; anotar el número de antes y de después en el informe.

- [ ] **Step 10: Commit**

```bash
git add -A
git commit -m "test(F3): higiene de pruebas heredada (tipos, clases de apoyo, RF-AUT-03, FK del esquema)

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 9: Verificación en vivo y cierre de la fase

**Files:**
- Modify: `doc/07-plan-de-desarrollo.md`
- Create (fuera del repo, en el scratchpad): un script de verificación con Playwright o con las herramientas de Chrome DevTools

**Interfaces:**
- Consumes: todo lo anterior.

- [ ] **Step 1: Datos.** Usar una base temporal (`referenciados_e2e`, que se crea y se borra) o la de pruebas. **Nunca** la base `referenciados` del usuario.
  - Correr `migrate:fresh --seed` y `DemoSeeder`.
  - Crear un usuario de cada rol, uno de ellos con nombre de 60 caracteres, y servir con `APP_NAME` de 60 caracteres para el punto 1 del Review Focus.
  - Las 10 píldoras del administrador no se pueden ver en vivo hasta F4–F12 (las pantallas no existen). Quedan cubiertas por la prueba de Vitest de `MenuPildoras`, por la de servidor de la Tarea 2 y por el `overflow-x-auto` del `<nav>`. Anotarlo en el informe.
- [ ] **Step 2: Recorrido a 360 × 740 y a 1280 × 800.** Servir con `php artisan serve` y `npm run build` (sin `public/hot`). Para cada rol:
  - Ingreso → `/` redirige a `/cuenta`. La barra muestra el nombre de la campaña, `{código} · {nombre}` y el rol, con la píldora "Mi cuenta" activa.
  - Con los nombres largos, `document.documentElement.scrollWidth <= window.innerWidth` (sin scroll horizontal).
  - En Mi cuenta:
    - Cambiar la contraseña con la actual errada ⇒ error bajo "Contraseña actual".
    - Con la correcta ⇒ aviso "Contraseña actualizada." y sigue en `/cuenta`.
  - Pulsar de verdad "Cerrar sesión" ⇒ ingreso; el botón Atrás del navegador no muestra la página anterior (pendiente 12).
  - Página 404 (`/no-existe`) sin scroll horizontal (pendiente 12).
  - Ingreso con clave temporal ⇒ cambio obligatorio (AccesoLayout con tokens) ⇒ inicio.
  - Cero violaciones de CSP (escuchar `securitypolicyviolation` en la página) y cero errores de consola.
- [ ] **Step 3: doc 07.** Marcar F3 como completada en el mapa de fases ("F3 | Layout, navegación y componentes base (completada)") y en su sección, y anotar lo que quede pendiente.
- [ ] **Step 4: Verificación final**

Run: `npm run build && php artisan test && ./vendor/bin/pint --test && ./vendor/bin/phpstan analyse && npm run lint && npm run types && npm test`
Expected: todo verde.

- [ ] **Step 5: Commit**

```bash
git add doc/07-plan-de-desarrollo.md
git commit -m "docs(F3): F3 completada

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```
