# Documentación — Migración de ELECTUM DATA a Laravel

Especificación y plan de desarrollo bajo **SDD (Spec-Driven Development)**: primero se especifica, luego se planifica, luego se prueba y se implementa. La **especificación (doc 02) es la fuente de verdad**. El sistema anterior (Node.js; versión de referencia **ELECTUM DATA 2.0.0**, antes "Referenciados") solo dio origen a las reglas: no es norma ni está en el repositorio. Principio: el sistema anterior define **qué** hace la aplicación; Laravel define **cómo** se construye.

| # | Documento | Contenido |
|---|---|---|
| 01 | [Análisis del sistema actual](01-analisis-sistema-actual.md) | Descripción del sistema anterior: contexto informativo, no normativo (en caso de diferencia manda el doc 02). |
| 02 | [Especificación funcional](02-especificacion-funcional.md) | Requisitos funcionales (RF), reglas de negocio (RN), requisitos no funcionales (RNF) y criterios de aceptación. |
| 03 | [Arquitectura y stack](03-arquitectura-y-stack.md) | Stack elegido y justificación (ADR), estructura de carpetas Laravel, servicios, configuración. |
| 04 | [Modelo de datos](04-modelo-de-datos.md) | Esquema PostgreSQL, migraciones, índices, enums y modelos. |
| 05 | [Rutas, controladores y permisos](05-rutas-controladores-permisos.md) | Rutas, controladores, autorización (Gates y Policies), tipo de respuesta y matriz de permisos. |
| 06 | [Interfaz mobile first](06-interfaz-mobile-first.md) | Páginas Inertia, componentes, comportamiento de cada pantalla, tokens de diseño, accesibilidad, offline. |
| 07 | [Plan de desarrollo](07-plan-de-desarrollo.md) | Fases, tareas, dependencias, entregables, DoD y estimación. |
| 08 | [Estrategia de pruebas](08-pruebas.md) | Estrategia de pruebas: pirámide, pruebas de *feature* por módulo y requisito, lista de comprobación por RF y E2E móvil. |
| 09 | [Despliegue Forge + DigitalOcean](09-despliegue-forge-digitalocean.md) | Servidor, Forge, variables, deploy script, respaldos, Día E, operación y montaje de nuevas campañas. |
| 10 | [Migración de datos](10-migracion-de-datos.md) | (Condicional) Paso de una instalación Node/SQLite en uso a Laravel/PostgreSQL. |
| 11 | [Entorno local en WSL](11-entorno-local-wsl.md) | Instalación de Ubuntu/WSL, PHP 8.4, Composer, Node, PostgreSQL, Redis, Claude Code; traslado del proyecto e instalación de Laravel en la raíz. **Primer paso de la Fase 0.** |
| 12 | [Comparación con el sistema base](12-comparacion-con-sistema-base.md) | F20: función por función frente a ELECTUM DATA 2.0.0, lo corregido y las decisiones pendientes. |

## Convenciones de IDs

- `RF-MOD-nn` requisito funcional (MOD = AUT, USU, REF, DUP, INF, IMP, FIC, LIS, TES, DIA, AUD, CTA, SIS, MAP, CON).
- `RN-nn` regla de negocio transversal.
- `RNF-nn` requisito no funcional.
- `D-n` decisión pendiente del dueño, marcada en la spec como **(decidir D-n)** con la opción recomendada; al decidirse se quita la marca.
- `MEJORA-nn` cambio de **qué** hace el sistema (una función o regla de negocio) respecto al sistema anterior, aprobado explícitamente. Los cambios de **cómo** (implementación idiomática de Laravel, textos de la interfaz, formatos de error, códigos HTTP) no son MEJORA.
- Las pruebas se identifican por el RF que verifican (ver doc 08).

## Flujo de trabajo por tarea

1. Leer el RF (y su contexto en doc 01 si hace falta).
2. Escribir/ajustar las pruebas Pest del RF (deben fallar).
3. Implementar backend → pruebas en verde.
4. Implementar la pantalla (mobile first) y verificar en 360 px y en escritorio.
5. `pint`, `phpstan`, `lint`, `types`, `test` en verde → PR con referencia al RF.
