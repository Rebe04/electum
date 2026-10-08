# Documentación — Migración de Referenciados a Laravel

Especificación y plan de desarrollo bajo **SDD (Spec-Driven Development)**: primero se especifica, luego se planifica, luego se prueba y se implementa. El sistema legado en `../legacy/referenciados-app/` es la fuente de verdad funcional.

| # | Documento | Contenido |
|---|---|---|
| 01 | [Análisis del sistema actual](01-analisis-sistema-actual.md) | Ingeniería inversa: arquitectura, módulos, flujos, inventario de endpoints, pantallas y particularidades del legado. |
| 02 | [Especificación funcional](02-especificacion-funcional.md) | Requisitos funcionales (RF), reglas de negocio (RN), requisitos no funcionales (RNF) y criterios de aceptación. Incluye mensajes literales. |
| 03 | [Arquitectura y stack](03-arquitectura-y-stack.md) | Stack elegido y justificación (ADR), estructura de carpetas Laravel, servicios, configuración. |
| 04 | [Modelo de datos](04-modelo-de-datos.md) | Esquema PostgreSQL, migraciones, índices, enums, modelos y equivalencia con SQLite. |
| 05 | [Rutas, controladores y permisos](05-rutas-controladores-permisos.md) | Mapa endpoint legado → ruta Laravel, controlador, middleware, policy y tipo de respuesta. Matriz de permisos. |
| 06 | [Interfaz mobile first](06-interfaz-mobile-first.md) | Páginas Inertia, componentes, comportamiento de cada pantalla, tokens de diseño, accesibilidad, offline. |
| 07 | [Plan de desarrollo](07-plan-de-desarrollo.md) | Fases, tareas, dependencias, entregables, DoD y estimación. |
| 08 | [Estrategia de pruebas](08-pruebas.md) | Pirámide de pruebas y mapeo 1:1 de las 105 verificaciones del legado a pruebas Pest. |
| 09 | [Despliegue Forge + DigitalOcean](09-despliegue-forge-digitalocean.md) | Servidor, Forge, variables, deploy script, respaldos, Día E, operación y montaje de nuevas campañas. |
| 10 | [Migración de datos](10-migracion-de-datos.md) | (Condicional) Paso de una instalación Node/SQLite en uso a Laravel/PostgreSQL. |
| 11 | [Entorno local en WSL](11-entorno-local-wsl.md) | Instalación de Ubuntu/WSL, PHP 8.4, Composer, Node, PostgreSQL, Redis, Claude Code; traslado del proyecto e instalación de Laravel en la raíz. **Primer paso de la Fase 0.** |

## Convenciones de IDs

- `RF-MOD-nn` requisito funcional (MOD = AUT, USU, REF, DUP, INF, IMP, FIC, LIS, TES, DIA, AUD, CTA, SIS).
- `RN-nn` regla de negocio transversal.
- `RNF-nn` requisito no funcional.
- `MEJORA-nn` cambio respecto al legado (aprobado explícitamente).
- `T-nnn` prueba de paridad (ver doc 08).

## Flujo de trabajo por tarea

1. Leer el RF y el código legado citado.
2. Escribir/ajustar las pruebas Pest del RF (deben fallar).
3. Implementar backend → pruebas en verde.
4. Implementar la pantalla (mobile first) y verificar en 360 px y en escritorio.
5. `pint`, `phpstan`, `lint`, `types`, `test` en verde → PR con referencia al RF.
