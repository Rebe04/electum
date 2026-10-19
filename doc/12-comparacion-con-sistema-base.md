# 12 · Comparación detallada con el sistema base (F20)

Fecha: 2026-10-18. Esta comparación se hizo al final del desarrollo y antes del despliegue (doc 07, F20). Se comparó el sistema base de nuestro socio, ELECTUM DATA 2.0.0 (Node + SQLite), con esta versión en Laravel, que incluye F19 y F14.

**Método.** Seis revisiones en paralelo, una por área:
- Acceso, usuarios y seguridad.
- Referidos, importación y duplicados.
- Informes, Excel, Inicio y mapa.
- Testigos y Día E.
- Consultas y uso sin señal.
- Modelo de datos, interfaz y operación.

Cada una hizo el inventario de las funciones del sistema base y las buscó en esta versión, con evidencia en el código. Después se corrigió todo lo que no necesitaba una decisión del dueño (rama `f20-paridad`).

## 1. Resultado

- **No falta ninguna función del sistema base.** Las cifras de los informes coinciden, salvo donde la spec decidió otra cosa (§4). Desde F20, los porcentajes de las consultas usan el mismo redondeo, así que también coinciden.
- **El esquema está completo.** Cada tabla y columna del SQLite tiene su lugar en PostgreSQL. Solo se descartan, a propósito, el bloqueo de cuentas en curso y las sesiones abiertas.
- **El importador de datos (F17, `legado:importar`) ya está hecho** y se ensayó con bases generadas por el propio sistema base (§6).

## 2. Mejoras sobre el sistema base

**Día E y uso sin señal**
- La app **se abre sin señal**: Mis mesas y Mis barrios, con su última información y su cola. En el sistema base, sin señal, la app caía a la pantalla de ingreso.
- La cola **ya no pierde** reportes ni consultas cuando vence la sesión, cuando el servidor falla (5xx) o con el límite de envíos (429).
- Un doble toque o un reintento no crea correcciones falsas: el `cliente_id` se mantiene y la fila del testigo se bloquea al guardar.
- El tiempo máximo de envío del E-14 crece con el tamaño de la foto, para que funcione con señal EDGE.
- En un celular compartido nunca se abre sin señal la página de otra persona.

**Seguridad**
- Contraseñas con Argon2id (antes scrypt) y CSRF con token.
- CSP con nonce y cabeceras completas.
- Límites de envío por usuario. El de ingreso por IP solo cuenta los fallos, así los testigos detrás de la misma IP del operador no se bloquean.
- Las fotos se vuelven a codificar en el servidor, sin EXIF ni GPS.
- Respaldos cifrados, verificados y copiados fuera del servidor (Spaces).
- Usuario de soporte oculto.
- Lo que está fuera del alcance de alguien le responde "no encontrado".

**Rendimiento**
- Búsqueda con índices trigram.
- Informes en SQL agregado: 100.000 registros en menos de 300 ms por pestaña.
- Todos los Excel se escriben en *streaming* (100.000 filas con 13 MB de memoria).
- Consultas con 50.000 respuestas: Trabajo de campo en 345 ms y el envío desde el celular en 7 ms.

**Funciones**
- Inicio con tablero.
- La anulación de una consulta se puede restaurar (en el sistema base no tenía vuelta).
- El mapa cuenta líderes distintos y siempre muestra el casco urbano.
- Mapas en archivos, con importador y validador.
- Auditoría con "antes → después".
- Filtros guardados en el servidor.
- Validaciones más limpias: no se guardan cédulas de 1 o 2 dígitos y las listas no repiten nombres sin importar mayúsculas.

**Errores del sistema base que esta versión corrige**
- El orden de las mesas alfanuméricas.
- Los puestos con tildes en "Por puesto".
- Los puestos del municipio en el mapa, que a veces salían vacíos.
- El error 500 al borrar un puesto usado en una ficha.

## 3. Lo que la comparación corrigió (rama `f20-paridad`)

| Área | Corrección |
|---|---|
| Consultas | Porcentajes, margen y ventaja con el mismo redondeo del sistema base (23 de 80 = 28,8). |
| Sin señal | Si la sesión terminó, la cola avisa y lleva a ingresar, en vez de detenerse en silencio. Una copia servida sin señal (también con wifi sin internet) no pisa la última información. Se pide almacenamiento persistente. Las copias guardan aparte sus archivos, para seguir abriendo después de una actualización. |
| Testigo | Candidatos y mesas se refrescan al volver a la lista y tras un rechazo. El tiempo de envío depende del tamaño de la foto. |
| Encuestador | Cada paso de la consulta empieza arriba de la pantalla y hay "Cancelar consulta" en todos los pasos. |
| Día E | Título de la hoja "Avance por puesto", enlace a Listas cuando faltan candidatos, y error claro si dos altas de testigo llegan a la vez con la misma cédula. |
| Importación | Ya no rechaza un Excel con miles de filas vacías con formato, y acepta hasta 200 columnas. |
| Registros | Descartar, restaurar y resolver un cruce guardan quién y cuándo en la fila. El chip "Duplicado" sale solo en registros activos. La búsqueda se corta a 60 caracteres. |
| Informes y mapa | "Municipios con gente" cuenta todos los municipios. Quien no exporta y tiene más de 500 filas recibe cómo verlas. |
| Operación | Respaldos: 7 en el disco del servidor y 30 en Spaces. Cookie `Secure` por defecto en producción. Nombre por defecto "ELECTUM DATA". Al imprimir solo sale el contenido. |
| PWA | Íconos PNG (Android) y `apple-touch-icon` (iPhone). |

## 4. Diferencias decididas en la spec (para contarle al socio)

| Diferencia | Dónde se decidió |
|---|---|
| Admin y coordinador entran a Inicio, no a Registrar | MEJORA-07 |
| Menú: barra inferior con 3 entradas fijas más "Menú"; menú lateral agrupado en escritorio | D-9 |
| Un admin crea admins pero no los edita: solo el usuario de soporte | RN-20 |
| Fuera del alcance responde "no encontrado" (antes 403) | RN-05 |
| "Por coordinador" con filtro muestra solo esa fila | RF-INF-03 |
| En "Duplicados", el nombre es el del registro más antiguo | RF-INF-03 |
| La segunda opción de la consulta no ofrece "No sabe / No responde" | D-3 |
| Ver resultados se audita con los filtros | D-8 |
| El Excel de testigos trae activos y retirados, por nombre | RF-TES-09 |
| El administrador inicial se crea con `campana:instalar` | RF-AUT-08 |

## 5. Pendiente: decisiones del dueño

1. **¿El socio tiene datos reales en el sistema base?** F17 ya está lista (opción A de contraseñas: cada quien entra con su clave de siempre). Si los tiene, conviene ensayar con una copia de su respaldo (`--simular`) antes del corte.
2. **Admin frente a admin.** Hoy solo el soporte puede editar, desactivar o cerrar las sesiones de un administrador. ¿Se permite que un admin al menos desactive y cierre las sesiones de otro?
3. **Reportes E-14 rechazados en la cola.** Hoy se descartan (como en el sistema base). ¿Se guardan como borrador con su foto?
4. **Reintento en segundo plano fuera de Mis mesas y Mis barrios.** Hoy la cola solo se envía mientras esas pantallas están abiertas, igual que antes salvo en "Mi cuenta". ¿Se mueve el reintento a toda la app?
5. **`Permissions-Policy: camera=()`.** El sistema base lo tenía. La foto con `<input capture>` no lo necesita, pero conviene confirmarlo en un celular real antes de restaurarlo.
6. ~~**IP real detrás de un proxy.**~~ Resuelta en F16 (RNF-12): con `DETRAS_DE_CLOUDFLARE` la app confía en los rangos de Cloudflare además del Nginx local (doc 09 §7.3).
7. **Una descarga de Excel a la vez por usuario.** Esa regla existe hoy y no está escrita en RF-INF-04. ¿Se confirma?
8. **Guía de uso por rol.** El sistema base tenía una. ¿Se escribe como documento o como pantalla "Ayuda"?
9. **Costo de Argon2id (F16).** Con 64 MB y t=4, cada ingreso cuesta 349 ms de CPU y una ola de ingresos satura 2 vCPU (doc 08 §8.1). Los parámetros mínimos de OWASP (46 MB y t=1, o 19 MB y t=2) cuestan 86 y 45 ms. ¿Se bajan (`ARGON_MEMORY` y `ARGON_TIME`, se aplica al siguiente ingreso de cada cuenta) o se conservan y se confía en la ampliación del Día E?

**Medir en F16 (staging):**
- Lighthouse.
- Rendimiento con la base de pruebas sola.
- Tiempo de un ingreso fallido (`AUTH_TIMEBOX_DURATION`) frente a `pm.max_children`.
- Modo avión en Android e iPhone.
- Señal EDGE en el simulacro del Día E.

## 6. Ensayo con datos del sistema base (F17, 2026-10-18)

Se generaron dos bases con el propio sistema base (su prueba de punta a punta y una campaña de 16.557 registros cargada por su API), se importaron y se compararon sus informes con los de su API (detalle en doc 10 §6).

- **Mismas cifras:** resumen, municipios, barrios, puestos, mesas, líderes, coordinadores, duplicados, sin mesa, Día E y resultados de la consulta. Las únicas diferencias son las uniones de nombres que solo difieren en mayúsculas ("Centro"/"CENTRO", "Coliseo Municipal"/"COLISEO MUNICIPAL", "Candidato Azul"/"CANDIDATO AZUL"), que el comando informa, y el orden de empates ya decidido en la spec.
- **Mismas claves:** las cuentas del socio entran con su contraseña de siempre.
- **Unión de puestos y Día E:** si en el sistema base hay dos puestos con el mismo nombre en distinta capitalización, aquí son uno y su "mesa 1" cuenta una vez. Es lo correcto (es el mismo puesto físico), pero el tablero puede mostrar menos mesas que el sistema base. Revisar el informe de la importación.
- **Límite de ingresos del sistema base:** al generar la campaña, su límite de 30 ingresos por IP cada 15 minutos (que cuenta también los correctos) bloqueó la carga. Esta versión solo cuenta los fallos (MEJORA-08): un puesto con muchos testigos tras la misma red no se bloquea.

**Rendimiento (lo que el ensayo destapó y se corrigió):**

| Pantalla | Antes | Después | Causa |
|---|---|---|---|
| Informes y Registros (filtros) con 100.000 registros y los 1.105 municipios | 9,6 s | 0,12–0,26 s | La lista de municipios usados se resolvía con un EXISTS por municipio que PostgreSQL ejecutaba recorriendo todos los registros. Ahora es un `IN` que lee el índice una vez. Las pruebas de volumen solo creaban un municipio; ahora siembran los 1.105. |
| Inicio del administrador con 100.000 registros | 0,38–0,56 s | 0,13 s | Se agrupaba dos veces toda la tabla para los duplicados (resumen y cruces). Para el administrador sin filtros se cuenta una vez. |

Medido con los datos del ensayo (16.567 registros), con opcache y navegando como lo hace el navegador (Inertia): Informes 0,10–0,24 s, Registros 0,13 s, Día E 0,09 s, consulta 0,09–0,31 s, Mapa 0,14 s. El sistema base responde 5–80 ms a esas mismas consultas (SQLite en el mismo proceso, sin sesión en base de datos ni cabeceras de seguridad); con 100.000 registros esta versión se mantiene bajo 0,3 s por pantalla (pruebas `--group=rendimiento`). Duplicados tarda 0,3–0,6 s solo cuando cada cédula se repite decenas de veces (datos generados); con la repetición normal (2–3) la prueba de 100.000 da 0,13 s.
