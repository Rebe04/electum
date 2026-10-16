# 06 · Interfaz mobile first (Inertia + React + Tailwind 4)

La identidad visual la definen los tokens de §1. Se diseña primero para **360 × 640 px** (celular de gama media, una mano) y se amplía en `sm` (640), `md` (720/768) y `lg` (1024+). Ancho máximo del contenido: **1180 px**.

## 1. Tokens de diseño (Tailwind 4 `@theme` en `resources/css/app.css`)

```css
@import "tailwindcss";

@theme {
  --color-fondo: #f4f6f9;
  --color-superficie: #ffffff;
  --color-borde: #dde3ea;
  --color-borde-input: #c5ced9;
  --color-texto: #1b2430;
  --color-suave: #5b6878;
  --color-primario: #16324f;
  --color-primario-2: #24507d;
  --color-acento: #f2b544;
  --color-ok: #1e7b4d;
  --color-ok-fondo: #e3f4ea;
  --color-alerta: #9a5b00;
  --color-alerta-fondo: #fff2d6;
  --color-peligro: #b3261e;
  --color-peligro-fondo: #fde8e6;
  --color-neutro-fondo: #f0f3f7;   /* th, dato, cuadre, clave temporal */
  --color-chip-rol: #e6eef7;
  --radius-tarjeta: 12px;
  --radius-control: 10px;
  --shadow-tarjeta: 0 1px 2px rgb(16 24 40 / .06), 0 1px 3px rgb(16 24 40 / .08);
  --font-sans: system-ui, -apple-system, "Segoe UI", Roboto, Ubuntu, sans-serif;
  --font-mono: ui-monospace, Menlo, Consolas, monospace;
}
```

- Mapear las variables de shadcn (`--primary`, `--background`, `--destructive`, `--ring`, `--radius`…) a estos tokens para que los componentes del starter kit hereden la identidad.
- Solo tema claro (`color-scheme: light`). Sin modo oscuro ni selector de apariencia; fuente del sistema (sin fuentes web).
- Tipografía base 16 px / 1.45. `h1` 1.35 rem, `h2` 1.15 rem, `h3` 1 rem.
- Números: `font-variant-numeric: tabular-nums` y formato `es-CO`.

**Marca ELECTUM DATA (2.0.0).** El icono nuevo (RF-SIS-04) usa fondo `#0A0F2C` y degradados azul (`#27C4FF` → `#2F7BFF` → `#3B3FE0`) y azul–violeta (`#4F6BFF` → `#8A4DFF` → `#E04BF0`). Los tokens de la interfaz de esta sección **no cambian por ahora**: la identidad visual está en revisión **(decidir D-9)**.

## 2. Reglas mobile first

| Elemento | Móvil (base) | ≥ 640 px | ≥ 720 px |
|---|---|---|---|
| Formularios | 1 columna | — | 2 columnas (`.form-2`); campos anchos (`col-span-full`): nombre, Registraduría, líder responsable, autorización, observaciones |
| Filtros | 1 columna | grid `auto-fit minmax(170px,1fr)` | — |
| KPIs | 2 columnas | — | 4 columnas |
| Modales | **bottom sheet** (pegado abajo, esquinas superiores 16 px, `max-h 92vh`, scroll interno, padding con `safe-area-inset-bottom`) — usar `vaul` Drawer | Dialog centrado, `max-w 560px`, radio 16 px | — |
| Navegación | Barra superior *sticky* azul `primario` con marca + "código · nombre / rol"; debajo, **píldoras desplazables horizontalmente** sin scrollbar; la activa en `acento` y se desplaza a la vista (`scrollIntoView({inline:'center'})`) | igual | igual |
| Listas de datos | **Tarjetas** (`fila`) con chips y meta en línea envolvente | igual | Tablas solo en informes/auditoría/cobertura (contenedor con scroll horizontal y `th` *sticky*) |
| Botones | `min-h 44px`; botón principal de formulario `w-full min-h 52px` (`.grande`); `chico` 36 px | — | — |
| Inputs/select/textarea | `min-h 46px`, `text-base` (16 px), borde `borde-input`, radio 10 px, foco `outline 3px rgb(36 80 125/.25)` | — | — |
| Avisos (toasts) | Arriba al centro, `min(92vw, 420px)`, respetando `safe-area-inset-top`; máx. 2 visibles; 3,5 s / 6 s error — `sonner` con `position="top-center"`, `visibleToasts={2}` | — | — |

Otras reglas: `viewport-fit=cover`, `meta theme-color #16324f`, sin zoom forzado, `-webkit-text-size-adjust: 100%`, `inputmode="numeric"` (cédula, mesa, votos), `inputmode="tel"` (teléfono), `autocapitalize="words"` (nombres), `autocapitalize="characters"` (código), `autocomplete="off"` en datos de terceros, `capture` en cámaras. Impresión: ocultar barra, acciones, filtros, pestañas, avisos (RNF-10).

## 3. Layouts

### `AccesoLayout`
Fondo degradado `linear-gradient(160deg, primario, #0e2238)`, tarjeta centrada `max-w 380px`, marca (icono 36 px + nombre de la app). Usado por **Login** y **Cambiar contraseña (obligatorio)**.

### `AppLayout`
- `<header>` sticky: marca (icono 28 px + `app.nombre` con elipsis) · bloque derecho "`{código} · {nombre}`" en negrita y, debajo, el rol (`auth.user.rol_etiqueta`).
- `<nav>` con `menu` (prop compartida, doc 03 §7); el `<nav>` es `MenuPildoras`. Etiquetas por rol: líder "Mis registros", "Mi resumen"; coordinador "Mis líderes".
- `<main>` `max-w-[1180px] mx-auto p-4`.
- `flash.credenciales` abre `MostrarClave` desde el layout.
- Avisos (sonner): un solo `<Toaster />` montado en `app.tsx` para todas las páginas; `lib/avisos.ts` muestra el `flash.toast` (`{tipo: exito|aviso|error, mensaje}`) de cada visita y el aviso global "Sin conexión. Revise el internet e intente de nuevo." (`router.on('networkError')`).
- Al navegar: se cierran modales (estado local se desmonta) y se detiene el *polling* (RF-SIS-06).

## 4. Componentes compartidos

Se construyen como **composición de primitivas shadcn** del starter kit (`Dialog`/`Drawer`, `Modal` también para confirmar, `Badge`, `Card`, `Table`, `Pagination`, `Sonner`); los nombres en español son los de la composición, no librerías aparte.

| Componente | Descripción |
|---|---|
| `Campo` | `label` asociado (`htmlFor`), control, nota opcional, error en línea; marca "(opcional)" en gris. |
| `SelectorLugar` | Departamento → Municipio → Puesto (select de puestos activos del municipio o input de texto). Preselecciona `municipio_predeterminado`; al editar conserva el puesto actual aunque esté inactivo. Devuelve `{municipio_id, puesto_id, puesto_texto}`. |
| `EstadoCedula` | Verificación `onBlur` (≥ 3 dígitos, no repetir la última), `aria-live="polite"`, colores ok/alerta/peligro; se limpia en `onInput`. |
| `BotonRegistraduria` | Enlace `target=_blank rel="noopener noreferrer"`, copia cédula al portapapeles y avisa. |
| `ConfirmarDuplicado` | Flujo: enviar ⇒ si vuelve `errors.confirmar_duplicado` ⇒ `Confirmar` "Persona ya registrada" ⇒ reenviar con `confirmar_duplicado: true`. Si el error es de `cedula` (el mismo líder ya la tiene), se muestra en el campo. |
| `Modal` | Wrapper responsivo (Drawer en móvil, Dialog en escritorio). Foco al primer input, `Escape` y clic en el velo cierran, botones en `acciones` alineados a la derecha; botón con acción asíncrona se deshabilita mientras corre y solo cierra si la acción no devuelve `false`. |
| `Confirmar` | Modal (Drawer/Dialog, el mismo `Modal`) con "Cancelar" + confirmación (variante `peligro` opcional); `role="alertdialog"`. |
| `MostrarClave` | Usuario y contraseña temporal en caja monoespaciada 1.3 rem, `user-select: all`, textos RF-AUT-07. Se abre automáticamente con `flash.credenciales`. |
| `Chip` | Variantes `dup`, `sinmesa`, `ok`, `mal`, `rol`; mayúsculas 0.72 rem. |
| `Kpi` | Número grande `primario` (ámbar en variante alerta) + texto. |
| `Barrita` | Barra horizontal proporcional (ancho por `style` React; CSSOM permitido por CSP). |
| `GraficaDias` | SVG 640 × 200, 30 barras, hoy en `acento`, etiquetas `dd/mm` cada 5 días, valor sobre máximos y último, `<title>` por barra, `role="img"`. |
| `TablaInforme` | Columnas dinámicas, numéricas a la derecha, columna-barra, fila de totales (doc 02 RF-INF-03). |
| `Paginacion` | "‹ Anterior · {desde}–{hasta} de {total} · Siguiente ›" (o textos de auditoría). |
| `FilaReferido`, `FilaUsuario`, `FilaTestigo`, `FilaLista`, `FilaCandidato`, `GrupoDuplicado`, `TarjetaReporte` | Tarjetas de lista con sus acciones según rol. |
| `CamaraFoto` | `<input type=file accept="image/*" capture>` oculto + botón; reduce con canvas (`prepararFoto(file, maxLado, calidad)` → `Blob`). Variante E-14: segundo botón "Subir desde la galería" (sin `capture`), reducción 2.000 px con calidades 0,8 → 0,7 → 0,6 hasta quedar ≤ 1,5 MB, y muestra el peso (RF-DIA-04). |
| `MapaZonas` | SVG con `viewBox` del lienzo, zonas como `<path>` coloreadas por un mapa `{zona: color}`, rótulos que no se enciman, ficha de la zona tocada, controles "+" / "−" / "Todo", rueda, arrastre y pellizco (RF-MAP-03). Lo usan Mapa y Consultas. Los trazados llegan de `public/geo/*.json` (estáticos, cacheados). |
| `EscalaColor` | Leyenda con degradado y extremos (RF-MAP-03) o lista de colores por candidato (RF-CON-09). |
| `SelloInterno` | Chip "USO INTERNO — NO PUBLICAR" (fondo `peligro-fondo`, texto `peligro`) en las pantallas de Consultas (RN-19). |

## 5. Páginas (contrato de props y comportamiento)

> Los filtros de listados viven en la **URL** (`?q=&barrio=&pagina=`) usando `router.get(url, filtros, { preserveState: true, replace: true })`; así se conservan al volver y se pueden compartir. Búsqueda con *debounce* (350 ms registros, 300 ms usuarios/testigos).

### 5.1 `Auth/Login`
Props: `mensaje?`. Campos Usuario (`autocomplete=username`, `autocapitalize=none`) y Contraseña; botón "Ingresar" ancho completo; los errores (credenciales incorrectas, cuenta bloqueada, límite por conexión) se muestran dentro del formulario, bajo el campo Usuario (`errors.usuario`). Enfoca Usuario. Tras éxito: `cambiar_clave` ⇒ `/cambiar-clave`; si no ⇒ `/`.

### 5.2 `Auth/CambiarClave`
Aviso info obligatorio, campos "Contraseña temporal", "Nueva contraseña" (nota), "Repita la nueva contraseña", botón "Guardar contraseña", enlace "Salir". Campos `current_password`, `password` y `password_confirmation`; la coincidencia se valida en cliente y también en servidor.

### 5.3 `Registrar/Create`
Props: `catalogos {puestos, barrios, municipio_predeterminado, autorizacion_datos, registraduria_url}`, `municipios` (deferred). Contenido según RF-REF-03. Orden de campos: Nombre completo (ancho) · Cédula + EstadoCedula · Teléfono · Departamento · Municipio · Puesto · Botón Registraduría (ancho) · Mesa (opcional) · Barrio o vereda · Autorización (ancho) · error · "Guardar registro". Tras guardar: `reset()` y foco en Nombre.

### 5.4 `Registros/Index`
Props: `filas` (paginador Laravel: `data`, `total`, `current_page`, `per_page`), `filtros`, `catalogos` (municipios usados, barrios, puestos, líderes [sup.]). Encabezado con "Importar desde Excel" (abre `ModalImportar`) y "+ Registrar". Tarjeta por registro (RF-REF-05). Acciones: Editar (modal con `FormularioReferido` + "Líder responsable" para sup.), Descartar (modal con motivo), Restaurar, Eliminar (admin, confirmación peligro).

### 5.5 `Duplicados/Index`
Props: `grupos`. Tarjeta por grupo con cada registro y botón "Asignar a este líder" (si `puede_resolver`) o nota ámbar.

### 5.6 `Informes/Index`
Props: `tipo`, `tipos` (según rol), `filtros`, `catalogos`, y `resumen` **o** `tabla {titulo, columnas, filas}`. Pestañas con scroll horizontal; cambiar pestaña o filtro ⇒ visita parcial (`only: ['resumen','tabla','tipo','filtros']`). Enlaces de descarga (sup.) construidos con la misma query. Título "Informes" o "Mi resumen".

### 5.7 `Usuarios/Index`
Props: `filas`, `filtros`, `siguiente` (admin), `coordinadores`, `catalogosFicha` (barrios, puestos). Admin: "+ Nuevo usuario", "Carga masiva", filtros. Coordinador: título "Mis líderes", sin filtros. Modales: `FormUsuario` (crear/editar), `CargaMasiva` (textarea con placeholder de ejemplo, lista de errores en `<ul>`, luego modal de credenciales con descarga CSV generada en cliente), `Ficha` (RF-FIC-02; se abre con una recarga parcial `router.reload({ only: ['ficha'], data: { ficha: id } })`, sin ruta JSON), restablecer clave (confirmación + `MostrarClave`).

### 5.8 `Listas/Index` (admin)
Props: `puestos`, `barrios`, `responsabilidades`, `candidatos`, `municipios`, `municipio_predeterminado`. Grid de 2 columnas en ≥ 720 px con las 4 tarjetas (RF-LIS-01). Cada tarjeta: textarea "Uno por línea" + "Agregar", lista de elementos con acciones. Puestos: selector Departamento/Municipio arriba del textarea.

### 5.9 `Testigos/Index`
Props: `vista` (`lista`|`cobertura`), `filas` o `cobertura`, `filtros`, `catalogos` (puestos con municipio y mesas, responsabilidades, municipio predeterminado). Pestañas "Listado de testigos" / "Cobertura de mesas" (filtros ocultos en cobertura). Modal `FormTestigo` con nota dinámica de mesas del puesto. Al guardar: aviso ok o alerta con avisos de mesas.

### 5.10 `DiaE/Index`
Props: `tablero` (RF-DIA-07). `usePoll(30000, { only: ['tablero'] })` + botón "Actualizar". Modal `VerReporte` (el detalle llega por recarga parcial `?reporte={id}`, sin ruta JSON) con foto `<img src="/dia-e/reportes/{id}/foto">` dentro de enlace a la imagen completa.

### 5.11 `Auditoria/Index`
Props: `filas`, `total`, `pagina`, `acciones`, `usuarios`, `filtros`. Tabla con scroll horizontal; etiquetas de acción del diccionario RF-AUD-02 (+ MEJORA-01).

### 5.12 `Cuenta/Show`
Tarjeta de datos + botón "Cerrar sesión" (enlace Inertia que envía `POST /logout`) y tarjeta "Cambiar contraseña" (envía a `clave.update`; con éxito vuelve a Mi cuenta con el aviso "Contraseña actualizada.").

### 5.13 `Mesas/Index` (testigo) — crítica para el Día E
- Props iniciales: `datos` (= `GET /mis-mesas`). Se guardan en IndexedDB (`ultima_info`) para uso sin señal.
- Estado local: `vista: 'lista' | {mesa:number}`.
- **Lista**: tarjeta del puesto, avisos (cola pendiente + "Reintentar ahora", candidatos faltantes), ayuda, grid `repeat(auto-fill, minmax(140px,1fr))` de botones de mesa (`min-h 72px`, borde 2 px; verde enviada, ámbar en cola) o entrada libre de mesa.
- **Formulario E-14** (RF-DIA-04): reemplaza la lista y hace `scrollTo(0,0)`. Carga el previo con `GET /mis-mesas/{mesa}` (si falla por red, continúa sin previo). Precarga desde la cola si existe. Inputs de votos grandes (1.15 rem, negrita, tabulares) en grid `minmax(150px,1fr)`. Indicador de cuadre en vivo. Envío `multipart` con `cliente_id = crypto.randomUUID()`.
- **Cola offline** (`resources/js/lib/cola-offline.ts`): API `guardar(item)`, `quitar(cliente_id)`, `todos(usuarioId)`, `sincronizar()`; IndexedDB `referenciados`/`pendientes` (keyPath `cliente_id`); *fallback* en memoria; sincroniza en `online`, cada 20 s y al montar; un solo proceso a la vez; reglas de error RF-DIA-05.
- Detección de "sin red": el cliente HTTP (`useHttp` de Inertia 3 o `fetch`) falla sin respuesta del servidor.

### 5.14 `Mapa/Index` (admin, coordinador)
Props: `nivel`, `niveles` (los disponibles según el municipio predeterminado), `datos` (RF-MAP-02 con filtros), `filtros`, `coordinadores` (admin), `lideres`. Filtros en la URL (`router.get` con `preserveState`). Diseño: < 960 px una columna; ≥ 960 px mapa + panel de 320 px (KPIs de 2 columnas, ranking con `Barrita`, leyenda). Pestañas por nivel. Aviso de nombres no ubicados (RF-MAP-03).

### 5.15 `Consultas/Index` y `Consultas/Show` (admin)
Index: lista con chips de estado y botón "+ Nueva consulta" (modal `FormConsulta`). Show: `SelloInterno`, pestañas (`?pestana=`) Trabajo de campo · Resultados · Mapa · Barrios y metas · Configuración; cada pestaña es una prop que se carga con recarga parcial (`only`) para no calcular todo en cada visita. Resultados y Mapa comparten filtros (`barrio`, `desde`, `hasta`) en la URL; botón "⬇ Descargar Excel". Barrios y metas: tabla editable (estado local) que se envía completa (`PUT …/asignaciones`); modal "Asignar varios barrios". Anular: modal con motivo; "Restaurar" en la tabla de anuladas.

### 5.16 `MisBarrios/Index` (encuestador) — uso en la calle
- Props iniciales: `datos` (= `GET /mis-barrios/datos`), guardados en IndexedDB para uso sin señal.
- Estado local: `vista: 'barrios' | 'aviso' | 'barrio' | {pregunta: 1..5} | 'revision'`. Botones de opción a todo el ancho (`min-h 56px`, 1,05 rem, borde 2 px, seleccionado en `acento`), barra de progreso, pregunta en 1,3 rem.
- Cola sin señal: el mismo módulo `cola-offline.ts` con un almacén por tipo (`consultas`), reglas de RF-CON-12; sincroniza al montar, en `online` y cada 60 s.

## 6. Accesibilidad (WCAG 2.2 AA)

- Todos los controles con `label` visible; agrupaciones con `fieldset/legend` (opciones de duplicados en importación).
- `aria-live="polite"` en el contenedor de avisos y en `EstadoCedula`; `role="status"` en avisos.
- Modales con `role="dialog"`, `aria-modal`, foco atrapado y retorno de foco al cerrar (Radix/vaul lo hacen).
- Pestañas con `role="tablist"`/`tab` y `aria-selected`.
- Contraste: textos `suave` sobre blanco ≥ 4.5:1 (verificar con axe); chips con texto oscuro sobre fondos claros.
- Objetivos táctiles ≥ 44 × 44 px (excepto botones `chico` en filas, 36 px con separación ≥ 8 px).
- Gráfica con `aria-label` y `<title>` por barra.
- Mapa (`MapaZonas`): `role="img"` con `aria-label` descriptivo; los rankings y tablas laterales son la alternativa textual; controles con etiqueta accesible; la ficha de la zona en `aria-live="polite"`.

## 7. Seguridad en el cliente

- CSP sin `unsafe-inline`: Vite con nonce (`Vite::useCspNonce()`), sin `style="…"` en el HTML servido; estilos dinámicos solo vía `style` de React (CSSOM).
- sonner inserta su CSS con un `<style>` sin nonce al importarse. Su CSS se importa en `resources/css/app.css` y el plugin `sonnerSinEstiloEnLinea` de `vite.config.ts` quita esa llamada al compilar (la compilación falla si una versión nueva de sonner la cambia). La prueba RNF-04 de `CabecerasTest` comprueba que el JS compilado no lleva el CSS de sonner y el CSS compilado sí. `setNonce` de `get-nonce` da el nonce a los `<style>` de Radix.
- `img-src 'self' data: blob:` (vista previa de fotos con `URL.createObjectURL`), `connect-src 'self'`, `worker-src 'self'` (service worker), `manifest-src 'self'`.
- Nunca renderizar HTML del servidor con `dangerouslySetInnerHTML`.
- CSV de credenciales con protección de fórmulas (RF-USU-04).

## 8. PWA (RF-SIS-08)

- `manifest.webmanifest` (RF-SIS-04) generado por `vite-plugin-pwa`; `start_url: '/'`, `scope: '/'`, `display: 'standalone'`.
- Service worker: `registerType: 'prompt'` (no recargar a mitad de un reporte o de una consulta); *precache* de assets de Vite y de los datos geográficos estáticos; `NetworkFirst` para navegaciones (`/mesas`, `/mis-barrios`, `/login`) con *fallback* a la última respuesta; nunca cachear `POST` ni respuestas JSON con datos de la campaña (los datos sin señal de `/mis-mesas` y `/mis-barrios` los guarda la propia página en IndexedDB, por usuario).
- Pruebas manuales del modo avión en Android (Chrome) e iOS (Safari) antes del Día E.

## 9. Rendimiento

- *Code splitting* por página (Inertia `resolvePageComponent` con `import.meta.glob`).
- Municipios (≈ 30 KB) como prop *deferred* y en caché del cliente.
- Imágenes de fotos con `loading="lazy"`.
- Paginación del lado del servidor (50 registros, 100 eventos de auditoría).
- Objetivo Lighthouse móvil ≥ 90 en Rendimiento y Accesibilidad para Login, Registrar, Mis mesas y Mis barrios.
- Datos geográficos: se cargan solo en Mapa y Consultas (import dinámico o `fetch` del JSON estático); el plano del casco urbano (≈ 850 KB) solo en el nivel 3.
