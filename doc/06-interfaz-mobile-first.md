# 06 · Interfaz mobile first (Inertia + React + Tailwind 4)

La identidad visual la definen los tokens de §1. Se diseña primero para **360 × 640 px** (celular de gama media, una mano) y se amplía en `sm` (640), `md` (720/768) y `lg` (1024+, menú lateral). Ancho máximo del contenido: **1180 px** (1440 px en el panel de quienes supervisan).

## 1. Identidad visual y tokens (Tailwind 4 `@theme` en `resources/css/app.css`)

La identidad de ELECTUM DATA sale del ícono de la marca y la aprobó el dueño (D-9); esta sección resume su guía de estilo. Concepto: el **azul noche** del ícono da la estructura (barra superior, menú lateral, pantalla de acceso), el **azul** es la acción, el **violeta** marca el módulo interno de consultas y los degradados quedan para la marca (ícono, logotipo y, como mucho, una cifra destacada por pantalla). La interfaz usa colores sólidos.

```css
@theme {
  /* Marca */
  --color-noche: #0a0f2c;        /* barra superior, menú lateral, acceso */
  --color-noche-2: #131b47;      /* cajas sobre el menú lateral */
  --color-noche-3: #1d2760;
  --color-primario: #1e5bff;     /* botones, enlaces y pantalla actual (5,3:1 sobre blanco) */
  --color-primario-hover: #1648d6;
  --color-indigo: #3b3fe0;       /* "hoy" en gráficas, extremo de la escala del mapa */
  --color-cian: #27c4ff;         /* solo sobre azul noche (foco, barra de progreso) */
  --color-consulta: #7c3aed;     /* módulo de consultas */
  --color-consulta-fondo: #f1eafe;

  /* Neutros con tono azul */
  --color-fondo: #f4f6fb;
  --color-superficie: #ffffff;
  --color-neutro-fondo: #eef2f9;  /* th, dato, cuadre, clave temporal */
  --color-borde: #dce2ee;
  --color-borde-input: #c3ccdb;
  --color-texto: #0e1530;
  --color-suave: #55607a;
  --color-sobre-noche: #aeb8d8;   /* texto secundario sobre azul noche */
  --color-menu: #c9d2ec;          /* entradas del menú lateral */
  --color-menu-grupo: #7f8bb3;    /* títulos de grupo del menú lateral */

  /* Estados (texto oscuro sobre fondo claro) */
  --color-ok: #0f7a55;       --color-ok-fondo: #e2f5ec;
  --color-alerta: #9a5300;   --color-alerta-fondo: #fff1db;
  --color-peligro: #c0263a;  --color-peligro-fondo: #fde7ea;
  --color-info: #1840b8;     --color-info-fondo: #e7eeff;

  --radius-control: 10px;   /* campos y botones */
  --radius-tarjeta: 14px;
  --radius-hoja: 20px;      /* hoja inferior y tarjeta de acceso */
  --shadow-tarjeta: 0 1px 2px rgb(10 15 44 / .06), 0 1px 3px rgb(10 15 44 / .08);
  --font-display: "Lexend Variable", "Segoe UI", system-ui, sans-serif;
  --font-sans: "Source Sans 3 Variable", "Segoe UI", system-ui, -apple-system, sans-serif;
  --font-mono: ui-monospace, Menlo, Consolas, monospace;
}
```

- **Marca**: ícono `public/icono.svg` (cuadro redondeado `#0A0F2C`, "E" en degradado `#27C4FF` → `#2F7BFF` → `#3B3FE0`, trazo medio `#1E5BFF` → `#27C4FF` y tres barras `#4F6BFF` → `#8A4DFF` → `#E04BF0`) y `public/marca.svg` (el mismo dibujo sin el cuadro, para fondos azul noche) junto al logotipo "ELECTUM DATA" en Lexend 600 con espaciado amplio. El ícono no se deforma, no se recolorea ni se pone sobre fondos claros sin su cuadro.
- **Fuentes**: Lexend (títulos y cifras, 500–600) y Source Sans 3 (texto, formularios y tablas, 400–700), servidas por la propia aplicación desde `@fontsource-variable/*` (solo el subconjunto latino, ≈ 70 KB en total; `font-display: swap`). No dependen de servicios externos y funcionan sin señal (las precachea el service worker, §8).
- **Escala tipográfica** (celular / computador): cifra grande Lexend 600 28 / 32 px; título de página (`h1`) Lexend 600 22 / 28 px; título de sección (`h2`) Lexend 600 18 / 20 px; texto Source Sans 3 400 16 px; rótulo de campo 600 14 px; tabla 14 px; encabezado de tabla 600 12 px en mayúsculas. Los campos de formulario siempre en 16 px en el celular (el teléfono no amplía la pantalla al tocarlos).
- **Medidas**: múltiplos de 4 px (4 entre ícono y texto, 8 entre chips, 12 entre campos relacionados, 16 margen del celular, 24 entre bloques, 32 entre secciones en el computador).
- Mapear las variables de shadcn (`--primary`, `--background`, `--destructive`, `--ring`, `--radius`…) a estos tokens para que los componentes del starter kit hereden la identidad. Variantes de `Button`: principal en `primario` (hover `primario-hover`), secundario con borde `borde-input` y texto `noche`, fantasma en texto `primario`, peligro en `peligro`; en consultas, el botón principal va en `consulta`.
- **Solo tema claro** (`color-scheme: light`): la app se usa en la calle y al sol. Sin modo oscuro ni selector de apariencia.
- Números: `font-variant-numeric: tabular-nums` y formato `es-CO`.
- **Colores de datos**: escala del mapa en azules (RF-MAP-03) y paleta de candidatos por posición `#1E5BFF`, `#E0582B`, `#0E9F8E`, `#8A4DFF`, `#D69A00`, `#D63C8A`, `#2F8F3A`, con gris `#8A94AA` para "Ninguno" y "No sabe / No responde" (gráficas, E-14 y RF-CON-09).

## 2. Reglas mobile first

| Elemento | Móvil (base) | ≥ 640 px | ≥ 720 px |
|---|---|---|---|
| Formularios | 1 columna | — | 2 columnas (`.form-2`); campos anchos (`col-span-full`): nombre, Registraduría, líder responsable, autorización, observaciones |
| Filtros | 1 columna | grid `auto-fit minmax(170px,1fr)` | — |
| KPIs | 2 columnas | — | 4 columnas |
| Modales | **bottom sheet** (pegado abajo, esquinas superiores 20 px (`radius-hoja`), `max-h 92dvh`, scroll interno, padding con `safe-area-inset-bottom`; con el teclado abierto queda justo encima de él y baja de alto para caber en lo visible, calculado con `visualViewport` incluido el desplazamiento del navegador, sin el `repositionInputs` de vaul; solo se cierra arrastrando su barra —`handleOnly`—, con el botón, con Escape o tocando fuera: deslizar el dedo sobre el contenido lo desplaza, nunca cierra la hoja) — usar `vaul` Drawer | Dialog centrado, `max-w 560px` (768 px con `amplio`, para formularios largos: editar registro, ficha, usuario), radio 16 px, alto máximo el de la pantalla con scroll interno (título y botones siempre visibles) | — |
| Navegación | Barra superior *sticky* en `noche` con marca + campaña + "código · nombre / rol"; **barra inferior** fija con hasta cuatro destinos (ícono + rótulo, la actual en `primario` con píldora `info-fondo`); si el rol tiene más, tres fijos y "Menú" (§3) | igual | igual; desde **1024 px**, **menú lateral** de 232 px en `noche` y sin barras (§3) |
| Listas de datos | **Tarjetas** (`fila`) con chips y meta en línea envolvente | igual | Tablas solo en informes/auditoría/cobertura (contenedor con scroll horizontal y `th` *sticky*) |
| Botones | `min-h 44px`, Source Sans 3 600 16 px; botón principal de formulario `w-full min-h 52px` (`.grande`); `chico` 36 px y 14 px | — | — |
| Inputs/select/textarea | `min-h 46px`, `text-base` (16 px), borde `borde-input`, radio 10 px, foco con borde `primario` y anillo `3px rgb(30 91 255/.22)` | — | — |
| Avisos (toasts) | Arriba al centro, `min(92vw, 420px)`, respetando `safe-area-inset-top`; máx. 2 visibles; 3,5 s / 6 s error — `sonner` con `position="top-center"`, `visibleToasts={2}` | — | — |

Ancho máximo del contenido: 1.180 px; en el panel de quienes supervisan (administrador y coordinador), 1.440 px desde 1024 px. Datos: tarjetas en el celular y tablas compactas en el computador.

Otras reglas: `viewport-fit=cover`, `meta theme-color #0a0f2c`, barra de progreso de Inertia en `cian`, sin zoom forzado, `-webkit-text-size-adjust: 100%`, `inputmode="numeric"` (cédula, mesa, votos), `inputmode="tel"` (teléfono), `autocapitalize="words"` (nombres), `autocapitalize="characters"` (código), `autocomplete="off"` en datos de terceros, `capture` en cámaras. Impresión: ocultar barras y menús, acciones, filtros, pestañas, avisos (RNF-10).

## 3. Layouts

### `AccesoLayout`
Fondo `noche` con un brillo índigo suave arriba (`radial-gradient`), marca (`marca.svg` 36 px + logotipo "ELECTUM DATA") y debajo una tarjeta blanca centrada `max-w 380px`, radio `hoja`, con el nombre de la app (`APP_NAME`) como título. Usado por **Login**, **Cambiar contraseña (obligatorio)** y la página de error.

### `AppLayout`
- **Celular y tableta (< 1024 px)**: `<header>` *sticky* en `noche`: `marca.svg` 28 px + `app.nombre` (Lexend, con elipsis) · bloque derecho "`{código} · {nombre}`" en negrita y, debajo, el rol (`auth.user.rol_etiqueta`) en `sobre-noche`. Abajo, `MenuInferior` fijo (respeta `safe-area-inset-bottom`; el `<main>` deja su alto libre).
- **Computador (≥ 1024 px)**: `MenuLateral` fijo a la izquierda (232 px, `noche`): marca + logotipo, caja con el nombre de la campaña, las pantallas del menú y, abajo, "`{código} · {nombre}`" con el rol. No hay barra superior ni inferior.
- `<nav>` con `menu` (prop compartida, doc 03 §7) en los dos componentes; mismos rótulos por rol (líder "Mis registros", "Mi resumen"; coordinador "Mis líderes"). Cada pantalla tiene un ícono (lucide) en `components/icono-menu.tsx`.
- **Grupos** (`lib/navegacion.ts`): Operación (Registrar, Registros, Duplicados, Mis mesas, Mis barrios), Equipo (Testigos, Día E, Usuarios), Inteligencia (Informes, Mapa, Consultas) y Sistema (Listas, Auditoría); "Mi cuenta" va aparte, al final. Dentro de cada grupo se respeta el orden de RF-SIS-07. Los títulos de grupo solo se muestran si el menú tiene más de cuatro entradas (administrador y coordinador).
- **`MenuInferior`**: con cuatro entradas o menos (líder, testigo, encuestador) van todas fijas; con más, las tres primeras del orden de RF-SIS-07 y "Menú", que abre un `Modal` con todas las entradas agrupadas y se marca cuando la pantalla actual está dentro.
- `<main>` `max-w-[1180px] mx-auto p-4` (`lg:p-8`; `lg:max-w-[1440px]` si `auth.can.supervisar`).
- `flash.credenciales` abre `MostrarClave` desde el layout.
- Avisos (sonner): un solo `<Toaster />` montado en `app.tsx` para todas las páginas; `lib/avisos.ts` muestra el `flash.toast` (`{tipo: exito|aviso|error, mensaje}`) de cada visita y el aviso global "Sin conexión. Revise el internet e intente de nuevo." (`router.on('networkError')`).
- Al navegar: se cierran modales (estado local se desmonta) y se detiene el *polling* (RF-SIS-06).

## 4. Componentes compartidos

Se construyen como **composición de primitivas shadcn** del starter kit (`Dialog`/`Drawer`, `Modal` también para confirmar, `Badge`, `Card`, `Table`, `Pagination`, `Sonner`); los nombres en español son los de la composición, no librerías aparte.

| Componente | Descripción |
|---|---|
| `Campo` | `label` asociado (`htmlFor`), control, nota opcional, error en línea; marca "(opcional)" en gris. |
| `SelectorLugar` | Departamento → Municipio → Puesto (select de puestos activos del municipio o input de texto). Preselecciona `municipio_predeterminado`; al editar conserva el puesto actual aunque esté inactivo. Devuelve `{municipio_id, puesto_id, puesto_texto}`. |
| `SelectorBarrio` | Barrio o vereda del municipio de votación, como el puesto: select de los barrios activos de ese municipio o, si no tiene, input de texto; sin municipio, deshabilitado. Al editar conserva el barrio actual aunque esté inactivo o sea de otro municipio. Devuelve `{barrio_id, barrio_texto}`; quien lo usa lo borra al cambiar de municipio. Los filtros de Registros e Informes también muestran solo los barrios del municipio elegido. |
| Teléfono repetido (RF-REF-12) | En `CamposReferido`, bajo el teléfono: al salir del campo `useVerificarTelefono` consulta `/referidos/verificar-telefono` y muestra en ámbar (`aria-live`) "⚠ Este teléfono ya está registrado con otra persona. Puede continuar."; se borra al escribir. En Registros, solo para sup.: chip "Teléfono repetido" en la tarjeta y casilla de filtro con su pill. |
| `EstadoCedula` | Verificación `onBlur` (≥ 3 dígitos, no repetir la última), `aria-live="polite"`, colores ok/alerta/peligro; se limpia en `onInput`. |
| `BotonRegistraduria` | Enlace `target=_blank rel="noopener noreferrer"`, copia cédula al portapapeles y avisa. |
| `ConfirmarDuplicado` | Flujo: enviar ⇒ si vuelve `errors.confirmar_duplicado` ⇒ `Confirmar` "Persona ya registrada" ⇒ reenviar con `confirmar_duplicado: true`. Si el error es de `cedula` (el mismo líder ya la tiene), se muestra en el campo. |
| `Modal` | Wrapper responsivo (Drawer en móvil, Dialog en escritorio). Foco al primer input, `Escape` y clic en el velo cierran, botones en `acciones` alineados a la derecha; botón con acción asíncrona se deshabilita mientras corre y solo cierra si la acción no devuelve `false`. |
| `Confirmar` | Modal (Drawer/Dialog, el mismo `Modal`) con "Cancelar" + confirmación (variante `peligro` opcional); `role="alertdialog"`. |
| `MostrarClave` | Usuario y contraseña temporal en caja monoespaciada 1.3 rem, `user-select: all`, textos RF-AUT-07. Se abre automáticamente con `flash.credenciales`. |
| `Chip` | Variantes `dup` (alerta), `sinmesa` (neutro), `ok`, `mal` (peligro), `rol` (`info` sobre `info-fondo`); mayúsculas 0.72 rem. |
| `Kpi` | Tarjeta con borde; cifra grande en Lexend 600 (`texto`; `alerta` en la variante alerta) + texto. La cifra más importante de una pantalla puede ir en la variante destacada (fondo `noche`, cifra con el degradado de la "E"); solo una por pantalla. |
| `Barrita` | Barra horizontal proporcional (ancho por `style` React; CSSOM permitido por CSP). |
| `GraficaDias` | SVG 640 × 200, 30 barras en `primario`, hoy en `indigo`, etiquetas `dd/mm` cada 5 días, valor sobre máximos y último, `<title>` por barra, `role="img"`. |
| `TablaInforme` | Columnas dinámicas, numéricas a la derecha, columna-barra, fila de totales (doc 02 RF-INF-03). |
| `Paginacion` | "‹ Anterior · {desde}–{hasta} de {total} · Siguiente ›" (o textos de auditoría). |
| `FilaReferido`, `FilaUsuario`, `FilaTestigo`, `FilaLista`, `FilaCandidato`, `GrupoDuplicado`, `TarjetaReporte` | Tarjetas de lista con sus acciones según rol. |
| `CamaraFoto` | `<input type=file accept="image/*" capture>` oculto + botón; reduce con canvas (`prepararFoto(file, maxLado, calidad)` → `Blob`). Variante E-14: segundo botón "Subir desde la galería" (sin `capture`), reducción 2.000 px con calidades 0,8 → 0,7 → 0,6 hasta quedar ≤ 1,5 MB, y muestra el peso (RF-DIA-04). |
| `MapaZonas` | SVG con `viewBox` del lienzo, zonas como `<path>` coloreadas por un mapa `{zona: color}`, rótulos que no se enciman, ficha de la zona tocada, controles "+" / "−" / "Todo", rueda, arrastre y pellizco (RF-MAP-03). Lo usan Mapa y Consultas. Los trazados llegan de `public/geo/*.json` (estáticos, cacheados). |
| `EscalaColor` | Leyenda con degradado y extremos (RF-MAP-03) o lista de colores por candidato (RF-CON-09). |
| `SelloInterno` | Sello "USO INTERNO — NO PUBLICAR" (borde punteado `consulta`, fondo `consulta-fondo`, texto violeta oscuro `#5B21B6`, Lexend 700 mayúsculas) en las pantallas de Consultas (RN-19). |

## 5. Páginas (contrato de props y comportamiento)

> Los filtros de listados viven en la **URL** (`?q=&barrio=&pagina=`) usando `router.get(url, filtros, { preserveState: true, replace: true })`; así se conservan al volver y se pueden compartir. Búsqueda con *debounce* (350 ms registros, 300 ms usuarios/testigos).

### 5.1 `Auth/Login`
Props: `mensaje?`. Campos Usuario (`autocomplete=username`, `autocapitalize=none`) y Contraseña; botón "Ingresar" ancho completo; los errores (credenciales incorrectas, cuenta bloqueada, límite por conexión) se muestran dentro del formulario, bajo el campo Usuario (`errors.usuario`). Enfoca Usuario. Tras éxito: `cambiar_clave` ⇒ `/cambiar-clave`; si no ⇒ `/`.

### 5.2 `Auth/CambiarClave`
Aviso info obligatorio, campos "Contraseña temporal", "Nueva contraseña" (nota), "Repita la nueva contraseña", botón "Guardar contraseña", enlace "Salir". Campos `current_password`, `password` y `password_confirmation`; la coincidencia se valida en cliente y también en servidor.

### 5.3 `Registrar/Create`
Props: `catalogos {puestos, barrios, municipio_predeterminado}` (puestos y barrios activos), `municipios` (diferida, `once`); `app.autorizacion_datos` y `app.registraduria_url` son props compartidas. Contenido según RF-REF-03. Orden de campos: Nombre completo (ancho) · Cédula + EstadoCedula · Teléfono · Departamento · Municipio · Puesto · Botón Registraduría (ancho) · Mesa (opcional) · Barrio o vereda · Autorización (ancho) · error · "Guardar registro". Tras guardar: `reset()` y foco en Nombre.

### 5.4 `Registros/Index`
Props: `filas` (paginador Laravel: `data`, `total`, `current_page`, `per_page`; página en `?pagina=`), `filtros`, `catalogos` (municipios usados, barrios y puestos —también inactivos—, líderes [sup.], coordinadores [admin]). Filtros: la búsqueda siempre visible y, a su lado, el botón "Filtros" que abre y cierra el panel con los demás (cerrado al entrar, para dejar espacio a las tarjetas). Con filtros aplicados el botón se resalta en azul y muestra cuántos ("Filtros (2)"), y cada filtro sale como pill ("Municipio: San Martín", "Sin mesa"…) con su × para quitarlo; la búsqueda y "Activos" no salen como pill. "Limpiar filtros" va junto a las pills y visita `?limpiar=1` (RF-REF-05). `municipios` (lista completa para el lugar al editar) es opcional (`Inertia::optional(...)->once()`): el modal de edición la pide con `router.reload({ only: ["municipios"] })` la primera vez que se abre. Encabezado con "Importar desde Excel" (abre `ModalImportar`) y "+ Registrar". Tarjeta por registro (RF-REF-05). Acciones: Editar (modal con `FormularioReferido` + "Líder responsable" para sup.), Descartar (modal con motivo), Restaurar (confirmación), Eliminar (admin, confirmación peligro). El botón "Importar desde Excel" aparece con la importación (F9).

### 5.5 `Duplicados/Index`
Props: `grupos` (paginador de 50 cruces por página; su `total` son todos los cruces visibles). Tarjeta por grupo con cada registro y botón "Asignar a este líder" (si `puede_resolver`) o nota ámbar. "Asignar a este líder" abre la confirmación "Resolver cruce"; al confirmar se envía `cedula` y `conservar_id` con un formulario Inertia y la página se recarga con el aviso.

### 5.6 `Informes/Index`
Props: `tipo`, `tipos` (según rol), `filtros`, `catalogos`, y `resumen` **o** `tabla {titulo, columnas, filas}`. Pestañas con scroll horizontal; cambiar pestaña o filtro ⇒ visita parcial (`only: ['resumen','tabla','tipo','filtros']`). Enlaces de descarga (sup.) construidos con la misma query. Título "Informes" o "Mi resumen".

### 5.6-bis `Inicio/Index` (RF-INF-06, MEJORA-07)
Props: `supervisor`, `admin`, `actualizado` (ISO), `resumen` (RF-INF-02), sup.: `cruces`, `mesas {con_testigo, definidas}`; diferidas: `barrios {filas, total}` y sup. `lideres {filas, total}` y `mapa {niveles, municipio, datos}` (null si el municipio no tiene mapa de barrios ni de veredas; la tarjeta de barrios lo dibuja con `MapaNivel` encima de la lista, con las pestañas "Casco urbano" y "Veredas"). Fila de cuatro cifras (dos columnas en el celular; la primera en azul noche), gráfica con selector de período (estado local, sin pedir datos), tarjeta de barrios al lado de la gráfica desde `lg:` y tabla de líderes (lista apilada en el celular). Mientras llegan las diferidas, un bloque gris del mismo alto. "Actualizar" = `router.reload()`.

### 5.7 `Usuarios/Index`
Props: `filas`, `filtros`, `siguiente` (admin), `coordinadores`, `catalogosFicha` (barrios, puestos). Admin: "+ Nuevo usuario", "Carga masiva", filtros (con "Solo fichas pendientes"). Chip "Ficha pendiente" y botón "Completar ficha" en los líderes y coordinadores con la ficha incompleta. Coordinador: título "Mis líderes", sin filtros. Modales: `FormUsuario` (crear/editar; al crear un líder o coordinador, ventana amplia con la sección "Datos de la ficha": cédula, mesa, `SelectorLugar`, `SelectorBarrio` y autorización, con las opciones de `catalogosFicha` pedidas por recarga parcial al abrirlo), `CargaMasiva` (textarea con placeholder de ejemplo, lista de errores en `<ul>`, luego modal de credenciales con descarga CSV generada en cliente), `Ficha` (RF-FIC-02; se abre con una recarga parcial `router.reload({ only: ['ficha'], data: { ficha: id } })`, sin ruta JSON), restablecer clave (confirmación + `MostrarClave`).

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
- Props iniciales: los mismos campos de `GET /mis-mesas` (`testigo`, `mesas`, `reportes`, `candidatos`). Se guardan en IndexedDB (`ultima_info`, por usuario) para uso sin señal.
- Estado local: `vista: 'lista' | {mesa:number}`.
- **Lista**: tarjeta del puesto, avisos (cola pendiente + "Reintentar ahora", candidatos faltantes), ayuda, grid `repeat(auto-fill, minmax(140px,1fr))` de botones de mesa (`min-h 72px`, borde 2 px; verde `ok` enviada, `alerta` en cola: el aviso "sin señal" va en ámbar y no en rojo porque el reporte no se perdió) o entrada libre de mesa.
- **Formulario E-14** (RF-DIA-04): reemplaza la lista y hace `scrollTo(0,0)`. Carga el previo con `GET /mis-mesas/{mesa}` (si falla por red, continúa sin previo). Precarga desde la cola si existe. Inputs de votos grandes (1.15 rem, negrita, tabulares) en grid `minmax(150px,1fr)`. Indicador de cuadre en vivo. Envío `multipart` con `cliente_id = crypto.randomUUID()`.
- **Cola offline** (`resources/js/lib/cola-offline.ts`): API `guardar(item)`, `quitar(cliente_id)`, `todos(usuarioId)`, `sincronizar()`; IndexedDB `referenciados`/`pendientes` (keyPath `cliente_id`); *fallback* en memoria; sincroniza en `online`, cada 20 s y al montar; un solo proceso a la vez; reglas de error RF-DIA-05.
- Detección de "sin red": el cliente HTTP (`useHttp` de Inertia 3 o `fetch`) falla sin respuesta del servidor.

### 5.14 `Mapa/Index` (admin, coordinador)
Props: `nivel`, `niveles` (los disponibles según el municipio predeterminado), `datos` (RF-MAP-02 con filtros), `filtros`, `coordinadores` (admin), `lideres`. Filtros en la URL (`router.get` con `preserveState`). Diseño: < 960 px una columna; ≥ 960 px mapa + panel de 320 px (KPIs de 2 columnas, ranking con `Barrita`, leyenda). Pestañas por nivel. Aviso de nombres no ubicados (RF-MAP-03).

### 5.15 `Consultas/Index` y `Consultas/Show` (admin)
Index: lista con chips de estado, "{n} por revisar", aviso de consultas eliminadas a las que les llegaron respuestas y botón "+ Nueva consulta" (modal `FormConsulta`). Las preguntas se editan en `CamposConsulta`: una tarjeta por pregunta con texto, opciones (una por línea), casilla "Pregunta principal" y botones subir, bajar y quitar. Show: `SelloInterno`, pestañas (`?pestana=`) Trabajo de campo · Resultados · Mapa · Barrios y metas · Configuración; cada pestaña es una prop que se carga con recarga parcial (`only`) para no calcular todo en cada visita. Resultados y Mapa comparten filtros (`barrio`, `desde`, `hasta`) en la URL; el cruce se elige con un selector (`cruce`); botón "⬇ Descargar Excel". Barrios y metas: tabla editable (estado local) que se envía completa (`PUT …/asignaciones`); modal "Asignar varios barrios". Anular: modal con motivo; "Restaurar" en la tabla de anuladas. Por revisar: tarjeta en Trabajo de campo con "Aceptar" y "Descartar" (modal con motivo).

### 5.16 `MisBarrios/Index` (encuestador) — uso en la calle
- Props iniciales: `datos` (= `GET /mis-barrios/datos`), guardados en IndexedDB para uso sin señal.
- Estado local: `paso: 'aviso' | 'barrio' | número de pregunta | 'revision'`. Botones de opción a todo el ancho (`min-h 56px`, 1,05 rem, borde 2 px, seleccionado con borde `consulta` y fondo `consulta-fondo`), barra de progreso, pregunta en 1,3 rem. Cada toque guarda el borrador en `ultima_info` (`borrador-consulta:{usuario}`).
- Cola sin señal: el mismo módulo `cola-offline.ts` con un almacén por tipo (`consultas`), reglas de RF-CON-12: al guardar se escribe primero en el celular y se envía por la cola (`guardarConsultaPendiente` dice si quedó guardado de verdad; `almacenamientoDisponible` revisa antes de abrir el flujo). Solo sale del celular si el servidor confirma que la tiene. Sincroniza al montar, en `online` y cada 60 s.

### 5.17 `Ayuda/Index` (todos los roles, RF-SIS-11)
Props: `intro`, `secciones` (`{titulo, texto|null, pasos[]}`). Columna de 720 px como máximo. Cada sección es un `<details>` nativo (accesible sin JavaScript) con el título en un `<h2>` dentro del `<summary>` (≥ 44 px de alto) y un chevrón que gira al abrir; la primera viene abierta. Los pasos van en una lista numerada. Testigos y encuestadores guardan la página para abrirla sin señal (`prepararPaginaSinSenal`).

### 5.18 Almacén (admin y almacenista, RF-ALM)
- `Almacen/Index`: acciones arriba (Registrar entrada, Entregar en azul; las demás en contorno), tres cifras y una tarjeta por insumo con la existencia grande y su chip ("Agotado" rojo, "Quedan pocas" ámbar, "Inactivo" gris).
- `Almacen/Entrada`, `Almacen/Entrega`, `Almacen/Devolucion`: una tarjeta para buscar la cédula (`BuscarCedula`: POST de la búsqueda; el servidor recuerda la persona hasta guardar) y otra con el formulario: fecha, acta, nota y las líneas (`LineasInsumo`: select del insumo con lo disponible, cantidad y quitar; "+ Agregar insumo" hasta 30 sin repetir). La persona externa agrega nombre, teléfono y el lugar opcional con `SelectorMunicipio` y `SelectorBarrio`.
- `Almacen/Movimientos`: filtros en dos columnas en el celular, tarjetas con chips de tipo y estado, "Anular" con un modal que pide el motivo; "Descargar Excel" con `BotonDescarga`.
- `Almacen/Insumos` (admin): lista y modal para crear o editar. `Almacen/Mapa` (admin): `MapaNivel` con `TEXTOS_UNIDADES` y un ranking por nivel.
- `MisInsumos/Index` (coordinador, líder): cifras "En su poder" y la lista con "Confirmar que recibí" (confirmación).

### 5.19 Agenda (admin y coordinador de agenda, RF-AGE)
- `Agenda/Index`: "Informe" (admin) y "+ Nuevo evento" arriba; el interruptor de recordatorios para el admin. Desde 1024 px, botones "Semana" y "Mes" (`?vista=mes`): el mes es `MesAgenda`, una tabla de lunes a domingo con hasta 3 eventos por día y "+n más" (2026-10-21). En el celular, una tarjeta con el botón "{Mes} de {año}" (flecha arriba o abajo, `aria-expanded`) que despliega `MiniMes`: los días con un punto por evento (hasta 3, sin cancelados), hoy en círculo azul y la semana que se ve marcada; "‹" y "›" cambian de mes con una recarga parcial de `calendario`. Navegación "‹ Anterior · Esta semana · Siguiente ›" y el rango. Siete tarjetas de día (una columna en el celular, siete desde 1024 px; hoy con borde azul) con los eventos como botones: hora, título, lugar, responsable, chip del tipo y del estado. Tocar abre el detalle (`DetalleEvento`) con "Avisar por WhatsApp" y las acciones; cada acción abre su modal (`FormEvento`, `ReprogramarEvento`, `CerrarEvento`, `CancelarEvento`). El cruce de horario se confirma con `Confirmar`.
- `Agenda/Informe` (admin): fechas, cuatro cifras, la tabla por responsable (desplazable y enfocable en el celular) y la lista "Sin programar"; "Descargar Excel".
- `Cuenta/Show`: tarjeta "Recordatorios de la agenda" para el coordinador de agenda (RF-CTA-02).

### 5.20 Candidato (solo consulta, RN-23)
- Las mismas páginas que el administrador, sin ningún botón de cambio: las páginas lo deciden con `auth.can['solo-lectura']` (acciones) y `auth.can['ver-todo']` (filtros y vistas del administrador). En Consultas solo aparecen las pestañas que manda el servidor (`pestanas`: Resultados y Mapa). En Inicio ve las cifras sin los enlaces a Duplicados y Testigos.

## 6. Accesibilidad (WCAG 2.2 AA)

- Todos los controles con `label` visible; agrupaciones con `fieldset/legend` (opciones de duplicados en importación).
- `aria-live="polite"` en el contenedor de avisos y en `EstadoCedula`; `role="status"` en avisos.
- Modales con `role="dialog"`, `aria-modal`, foco atrapado y retorno de foco al cerrar (Radix/vaul lo hacen).
- Pestañas con `role="tablist"`/`tab` y `aria-selected`.
- Contraste: textos `suave` sobre blanco ≥ 4.5:1 (verificar con axe); chips con texto oscuro sobre fondos claros; `cian` y `magenta` nunca como texto sobre fondo claro.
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

- **Manifest** (RF-SIS-04): lo sirve Laravel en `/manifest.webmanifest` con el nombre de la campaña (`APP_NAME`), sin recompilar. Valores: `start_url: '/'`, `scope: '/'`, `display: 'standalone'`, `theme_color #0A0F2C`, `background_color #0A0F2C` e icono `/icono.svg`.
- **Service worker** (`resources/js/sw.ts`, estrategia `injectManifest` de `vite-plugin-pwa`):
  - Se publica en `/sw.js` (alcance `/`) y lo registra `lib/pwa.ts` con `workbox-window`, solo en producción.
  - Una versión nueva no recarga sola: un aviso persistente ofrece "Actualizar", para no interrumpir un reporte ni una consulta a medias.
  - **Precache** de los archivos de Vite (JS, CSS, fuentes, iconos).
  - **Datos geográficos estáticos** (`/geo/`): copia que se actualiza en segundo plano.
  - **Navegaciones:** primero la red. Las de `/mesas`, `/mis-barrios` y `/login` se guardan solo con estado 200, bajo la ruta final (si `/` redirige a `/mis-barrios`, se guarda como `/mis-barrios`). Sin señal se abre la copia de la página pedida y, si no la hay (por ejemplo `/`, el inicio de la app instalada), la de Mis barrios, Mis mesas o el ingreso, en ese orden. Si no hay ninguna copia, una página mínima "Sin señal".
  - **Nunca guarda** `POST` ni respuestas JSON (visitas de Inertia, `/mis-mesas`, `/mis-barrios/datos`): esos datos los guarda la propia página en IndexedDB, por usuario.
- **Copias de las páginas:**
  - Inertia navega por XHR después de ingresar, así que Mis mesas y Mis barrios piden su propio HTML al abrirse con señal y lo dejan en el almacén `paginas`, también la primera vez, cuando el service worker toma el control.
  - Las copias son de un solo usuario. El almacén guarda el id del dueño (`/__usuario`). Con señal, se borra cuando ninguna sesión está abierta (salió, venció o lo desactivaron) o cuando ingresa otra persona. "Salir" también lo borra cuando el servidor confirma. Las colas en IndexedDB se conservan: están separadas por usuario.
  - Si hay copia, la red tiene 5 s; un 5xx también abre la copia (solo en las páginas sin señal y en `/`).
  - Los archivos con hash que pida una página guardada y no estén en el precache (otra versión) se guardan aparte (`archivos`, hasta 300), para que una copia nunca apunte a archivos borrados.
- **Servidor:** `/sw.js` se sirve sin caché larga (doc 09). El manifest tiene `Cache-Control: public, max-age=3600`.
- **Pruebas:**
  - E2E `tests/e2e/app-sin-senal.spec.ts`: el encuestador y el testigo abren la app sin señal después de usarla con señal, y al salir se borra la copia.
  - Prueba manual del modo avión en Android (Chrome) e iOS (Safari) antes del Día E.

## 9. Rendimiento

- *Code splitting* por página (Inertia `resolvePageComponent` con `import.meta.glob`).
- Municipios (≈ 30 KB) como prop *deferred* y en caché del cliente.
- Imágenes de fotos con `loading="lazy"`.
- Paginación del lado del servidor (50 registros, 100 eventos de auditoría).
- Objetivo Lighthouse móvil ≥ 90 en Rendimiento y Accesibilidad para Login, Registrar, Mis mesas y Mis barrios.
- Datos geográficos: se cargan solo en Mapa y Consultas (import dinámico o `fetch` del JSON estático); el plano del casco urbano (≈ 850 KB) solo en el nivel 3.

### Descargas de Excel
Todas las descargas de Excel (informes, Inicio, fichas, testigos, Día E y consultas) son enlaces con aspecto de botón (`components/boton-descarga.tsx`). El servidor arma el archivo completo antes de enviar el primer byte, y con muchos registros tarda: al pulsarlo, el botón muestra "Generando el Excel…" y no se puede volver a pulsar hasta que llega el archivo. Si se pasa el límite de descargas (429) avisa "Ya pidió varias descargas seguidas. Espere un minuto y vuelva a intentarlo."; si falla, "No se pudo generar el archivo. Intente de nuevo."; con la sesión vencida abre el enlace, que lleva al ingreso. Con Ctrl, Cmd, Shift o el botón del medio el navegador abre el enlace como siempre.
