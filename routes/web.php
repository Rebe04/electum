<?php

declare(strict_types=1);

use App\Http\Controllers\AccesoTestigoController;
use App\Http\Controllers\AgendaController;
use App\Http\Controllers\AjustesAgendaController;
use App\Http\Controllers\AlmacenController;
use App\Http\Controllers\AnulacionConsultaController;
use App\Http\Controllers\AsignacionConsultaController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\Auth\CambioClaveController;
use App\Http\Controllers\Auth\SesionController;
use App\Http\Controllers\AyudaController;
use App\Http\Controllers\BarrioController;
use App\Http\Controllers\BarrioOficialController;
use App\Http\Controllers\BuscarPersonaAlmacenController;
use App\Http\Controllers\CandidatoController;
use App\Http\Controllers\CargaMasivaUsuarioController;
use App\Http\Controllers\ConsultaController;
use App\Http\Controllers\CuentaController;
use App\Http\Controllers\DevolucionAlmacenController;
use App\Http\Controllers\DiaEController;
use App\Http\Controllers\DuplicadoController;
use App\Http\Controllers\EntradaAlmacenController;
use App\Http\Controllers\EntregaAlmacenController;
use App\Http\Controllers\EstadoEventoController;
use App\Http\Controllers\ExportacionController;
use App\Http\Controllers\FichaController;
use App\Http\Controllers\FotoLiderController;
use App\Http\Controllers\ImportacionController;
use App\Http\Controllers\ImportacionPuestoController;
use App\Http\Controllers\InformeAgendaController;
use App\Http\Controllers\InformeController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\InsumoController;
use App\Http\Controllers\ListaController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\MapaController;
use App\Http\Controllers\MapaEntregasController;
use App\Http\Controllers\MisBarriosController;
use App\Http\Controllers\MisInsumosController;
use App\Http\Controllers\MisMesasController;
use App\Http\Controllers\MovimientoAlmacenController;
use App\Http\Controllers\PuestoController;
use App\Http\Controllers\ReferidoController;
use App\Http\Controllers\ReporteMesaController;
use App\Http\Controllers\ResponsabilidadController;
use App\Http\Controllers\RespuestaConsultaController;
use App\Http\Controllers\RevisionConsultaController;
use App\Http\Controllers\TableroController;
use App\Http\Controllers\TestigoController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VerificarCedulaController;
use App\Http\Controllers\VerificarTelefonoController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IniciarSesion;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// RF-SIS-04: manifest de la PWA (público, el navegador lo pide para instalar la app).
Route::get('/manifest.webmanifest', ManifestController::class)->name('manifest')
    // El navegador lo pide sin cookies: sin sesión ni cookies (no abre una sesión por cada pedido).
    ->withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, IniciarSesion::class, ShareErrorsFromSession::class, PreventRequestForgery::class, HandleInertiaRequests::class, AddLinkHeadersForPreloadedAssets::class]);

Route::middleware('guest')->group(function () {
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->middleware('throttle:login-ip')->name('login.store');
});

// RN-23: `solo.lectura` rechaza las escrituras del candidato (salvo salir, su clave y sus recordatorios).
Route::middleware(['auth', 'limite.sesion', 'solo.lectura'])->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');

    Route::get('/cambiar-clave', [CambioClaveController::class, 'edit'])->name('clave.edit');
    // RF-AUT-05: 6 intentos por minuto y usuario (adivinar la contraseña actual con la sesión abierta).
    Route::put('/cuenta/clave', [CambioClaveController::class, 'update'])->middleware('throttle:6,1')->name('clave.update');

    Route::middleware('clave.cambiada')->group(function () {
        Route::get('/', InicioController::class)->name('inicio');
        Route::get('/cuenta', [CuentaController::class, 'show'])->name('cuenta');
        Route::put('/cuenta/recordatorios', [CuentaController::class, 'recordatorios'])->middleware('can:recibir-recordatorios')->name('cuenta.recordatorios');
        Route::get('/ayuda', AyudaController::class)->name('ayuda');

        // doc 05 §2.3 · Registro y consulta. Las rutas literales de /referidos van antes que /referidos/{referido}.
        // Lectura: también el candidato (RF-CAN-03).
        Route::middleware('can:ver-campana')->group(function () {
            // Mismas consultas que Informes: comparte su límite (la página y sus cargas diferidas cuentan).
            Route::get('/inicio', TableroController::class)->middleware('throttle:informes')->name('tablero');
            Route::get('/registros', [ReferidoController::class, 'index'])->name('referidos.index');
            Route::get('/informes', [InformeController::class, 'index'])->middleware('throttle:informes')->name('informes.index');
        });

        Route::middleware('can:registrar')->group(function () {
            Route::get('/registrar', [ReferidoController::class, 'create'])->name('referidos.create');
            Route::post('/referidos', [ReferidoController::class, 'store'])->name('referidos.store');
            Route::get('/referidos/verificar', VerificarCedulaController::class)->middleware('throttle:verificar-cedula')->name('referidos.verificar');
            Route::get('/referidos/verificar-telefono', VerificarTelefonoController::class)->middleware('throttle:verificar-telefono')->name('referidos.verificar-telefono');
            Route::get('/referidos/plantilla', [ImportacionController::class, 'plantilla'])->middleware('descarga')->name('importacion.plantilla');
            Route::post('/referidos/importar', [ImportacionController::class, 'store'])->middleware('throttle:importaciones')->name('importacion.store');
            Route::put('/referidos/{referido}', [ReferidoController::class, 'update'])->name('referidos.update')
                ->whereNumber('referido')->can('update', 'referido');
        });

        // doc 05 §2.4 · Supervisores.
        // Lectura de supervisión: también el candidato (RF-CAN-03).
        Route::middleware('can:ver-supervision')->group(function () {
            // Recorre los registros del alcance como un informe: comparte su límite.
            Route::get('/mapa', [MapaController::class, 'index'])->middleware('throttle:informes')->name('mapa.index');
            Route::get('/exportar/{tipo}', ExportacionController::class)->middleware(['throttle:exportaciones', 'descarga'])->name('exportar')
                ->where('tipo', '[a-z_]+');
            Route::get('/dia-e', [DiaEController::class, 'index'])->name('diae.index');
            Route::get('/dia-e/exportar', [DiaEController::class, 'exportar'])->middleware(['throttle:exportaciones', 'descarga'])->name('diae.exportar');
            Route::get('/dia-e/reportes/{reporte}/foto', [DiaEController::class, 'foto'])->middleware('descarga')->name('diae.foto')
                ->whereNumber('reporte');
        });

        // Usuarios y fichas: también el candidato, en solo lectura (RF-CAN-02).
        Route::middleware('can:ver-usuarios')->group(function () {
            Route::get('/usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
            Route::get('/usuarios/exportar', [UsuarioController::class, 'exportar'])->middleware(['throttle:exportaciones', 'descarga'])->name('usuarios.exportar');
            Route::get('/usuarios/{usuario}/foto', [FotoLiderController::class, 'show'])->middleware('descarga')->name('fichas.foto.show')
                ->whereNumber('usuario')->can('verFicha', 'usuario');
        });

        Route::middleware('can:supervisar')->group(function () {
            Route::get('/duplicados', [DuplicadoController::class, 'index'])->name('duplicados.index');
            Route::post('/duplicados/resolver', [DuplicadoController::class, 'resolver'])->name('duplicados.resolver');
            Route::get('/testigos', [TestigoController::class, 'index'])->name('testigos.index');
            Route::get('/testigos/exportar', [TestigoController::class, 'exportar'])->middleware(['throttle:exportaciones', 'descarga'])->name('testigos.exportar');
            Route::post('/testigos', [TestigoController::class, 'store'])->name('testigos.store');
            Route::put('/testigos/{testigo}', [TestigoController::class, 'update'])->name('testigos.update')
                ->whereNumber('testigo')->can('gestionar', 'testigo');
            Route::post('/testigos/{testigo}/estado', [TestigoController::class, 'estado'])->name('testigos.estado')
                ->whereNumber('testigo')->can('gestionar', 'testigo');
            Route::post('/testigos/{testigo}/acceso', AccesoTestigoController::class)->name('testigos.acceso')
                ->whereNumber('testigo')->can('gestionar', 'testigo');
            Route::put('/usuarios/{usuario}/ficha', [FichaController::class, 'update'])->middleware('throttle:fichas')->name('fichas.update')
                ->whereNumber('usuario')->can('verFicha', 'usuario');
            Route::post('/usuarios/{usuario}/foto', [FotoLiderController::class, 'store'])->middleware('throttle:fichas')->name('fichas.foto.store')
                ->whereNumber('usuario')->can('verFicha', 'usuario');
            Route::delete('/usuarios/{usuario}/foto', [FotoLiderController::class, 'destroy'])->middleware('throttle:fichas')->name('fichas.foto.destroy')
                ->whereNumber('usuario')->can('verFicha', 'usuario');
            Route::post('/usuarios/{usuario}/restablecer-clave', [UsuarioController::class, 'restablecerClave'])->name('usuarios.restablecer')
                ->whereNumber('usuario')->can('restablecerClave', 'usuario');
            Route::post('/referidos/{referido}/descartar', [ReferidoController::class, 'descartar'])->name('referidos.descartar')
                ->whereNumber('referido')->can('descartar', 'referido');
            Route::post('/referidos/{referido}/restaurar', [ReferidoController::class, 'restaurar'])->name('referidos.restaurar')
                ->whereNumber('referido')->can('restaurar', 'referido');
        });

        // doc 05 §2.6 · Testigo. Mis mesas es una página; el resto responde JSON (cola sin señal).
        Route::middleware('can:reportar-e14')->group(function () {
            Route::get('/mesas', [MisMesasController::class, 'index'])->name('mesas.index');
            Route::get('/mis-mesas', [MisMesasController::class, 'datos'])->name('mesas.datos');
            Route::get('/mis-mesas/{mesa}', [MisMesasController::class, 'show'])->name('mesas.show')->whereNumber('mesa');
            Route::post('/reportes', [ReporteMesaController::class, 'store'])->middleware('throttle:reportes')->name('reportes.store');
        });

        // doc 05 §2.6-bis · Encuestador (RN-18). Mis barrios es una página; el resto responde JSON (cola sin señal).
        Route::middleware('can:encuestar')->group(function () {
            Route::get('/mis-barrios', [MisBarriosController::class, 'index'])->name('barrios.mios');
            Route::get('/mis-barrios/datos', [MisBarriosController::class, 'datos'])->name('barrios.mios.datos');
            Route::post('/mis-barrios/respuestas', [RespuestaConsultaController::class, 'store'])->middleware('throttle:respuestas-consulta')->name('respuestas.store');
        });

        // RF-AGE: agenda del candidato (admin y coordinador de agenda, RN-22).
        Route::middleware('can:ver-agenda')->prefix('agenda')->name('agenda.')->group(function () {
            Route::get('/', [AgendaController::class, 'index'])->name('index');

            Route::middleware('can:gestionar-agenda')->group(function () {
                Route::post('/eventos', [AgendaController::class, 'store'])->name('eventos.store');
                Route::put('/eventos/{evento}', [AgendaController::class, 'update'])->name('eventos.update')->whereNumber('evento');
                Route::post('/eventos/{evento}/reprogramar', [EstadoEventoController::class, 'reprogramar'])->name('eventos.reprogramar')->whereNumber('evento');
                Route::post('/eventos/{evento}/realizado', [EstadoEventoController::class, 'realizado'])->name('eventos.realizado')->whereNumber('evento');
                Route::post('/eventos/{evento}/cancelar', [EstadoEventoController::class, 'cancelar'])->name('eventos.cancelar')->whereNumber('evento');
            });

            Route::put('/ajustes', AjustesAgendaController::class)->middleware('can:administrar')->name('ajustes');

            Route::middleware('can:informe-agenda')->group(function () {
                Route::get('/informe', [InformeAgendaController::class, 'index'])->name('informe');
                Route::get('/informe/excel', [InformeAgendaController::class, 'excel'])->middleware(['throttle:exportaciones', 'descarga'])->name('informe.excel');
            });
        });

        // RF-ALM-09: Mis insumos (coordinador y líder con entregas a su nombre).
        Route::middleware('can:recibir-insumos')->group(function () {
            Route::get('/mis-insumos', [MisInsumosController::class, 'index'])->name('insumos.mios');
            Route::post('/mis-insumos/{movimiento}/confirmar', [MisInsumosController::class, 'confirmar'])->name('insumos.confirmar')->whereNumber('movimiento');
        });

        // RF-ALM: almacén (admin y almacenista, RN-21); los insumos y el mapa, solo el admin.
        Route::prefix('almacen')->name('almacen.')->group(function () {
            // Lectura: también el candidato (RF-CAN-03).
            Route::middleware('can:ver-almacen')->group(function () {
                Route::get('/', [AlmacenController::class, 'index'])->name('index');
                Route::get('/movimientos', [MovimientoAlmacenController::class, 'index'])->name('movimientos.index');
                Route::get('/movimientos/excel', [MovimientoAlmacenController::class, 'excel'])->middleware(['throttle:exportaciones', 'descarga'])->name('movimientos.excel');
            });
            Route::get('/mapa', MapaEntregasController::class)->middleware('can:ver-mapa-entregas')->name('mapa');

            Route::middleware('can:operar-almacen')->group(function () {
                Route::get('/entrada', [EntradaAlmacenController::class, 'create'])->name('entradas.create');
                Route::post('/entradas', [EntradaAlmacenController::class, 'store'])->name('entradas.store');
                Route::get('/entrega', [EntregaAlmacenController::class, 'create'])->name('entregas.create');
                Route::post('/entregas', [EntregaAlmacenController::class, 'store'])->name('entregas.store');
                Route::get('/devolucion', [DevolucionAlmacenController::class, 'create'])->name('devoluciones.create');
                Route::post('/persona', BuscarPersonaAlmacenController::class)->middleware('throttle:buscar-cedula-almacen')->name('persona.buscar');
                Route::post('/devoluciones', [DevolucionAlmacenController::class, 'store'])->name('devoluciones.store');
                Route::post('/movimientos/{movimiento}/anular', [MovimientoAlmacenController::class, 'anular'])->name('movimientos.anular')->whereNumber('movimiento');

                Route::middleware('can:administrar')->group(function () {
                    Route::get('/insumos', [InsumoController::class, 'index'])->name('insumos.index');
                    Route::post('/insumos', [InsumoController::class, 'store'])->name('insumos.store');
                    Route::put('/insumos/{insumo}', [InsumoController::class, 'update'])->name('insumos.update')->whereNumber('insumo');
                });
            });
        });

        // RF-CON, RN-19: las consultas las ven el administrador y el candidato (RN-23).
        Route::middleware('can:ver-consultas')->group(function () {
            Route::resource('consultas', ConsultaController::class)->only(['index', 'show'])->whereNumber('consulta');
            // Cada descarga lee toda la consulta: comparte el límite de las exportaciones.
            Route::get('/consultas/{consulta}/exportar', [ConsultaController::class, 'exportar'])->middleware(['throttle:exportaciones', 'descarga'])
                ->name('consultas.exportar')->whereNumber('consulta');
        });

        // doc 05 §2.5 · Administrador.
        Route::middleware('can:administrar')->group(function () {
            Route::post('/usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
            Route::post('/usuarios/importar', CargaMasivaUsuarioController::class)->name('usuarios.importar');
            Route::put('/usuarios/{usuario}', [UsuarioController::class, 'update'])->name('usuarios.update')
                ->whereNumber('usuario')->can('update', 'usuario');
            Route::post('/usuarios/{usuario}/cerrar-sesiones', [UsuarioController::class, 'cerrarSesiones'])->name('usuarios.cerrar-sesiones')
                ->whereNumber('usuario')->can('cerrarSesiones', 'usuario');
            Route::put('/usuarios/{usuario}/estado', [UsuarioController::class, 'estado'])->name('usuarios.estado')
                ->whereNumber('usuario')->can('cambiarEstado', 'usuario');
            Route::delete('/testigos/{testigo}', [TestigoController::class, 'destroy'])->name('testigos.destroy')
                ->whereNumber('testigo')->can('gestionar', 'testigo');
            Route::delete('/referidos/{referido}', [ReferidoController::class, 'destroy'])->name('referidos.destroy')
                ->whereNumber('referido')->can('delete', 'referido');

            Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria.index');
            Route::get('/listas', [ListaController::class, 'index'])->name('listas.index');
            Route::get('/puestos/plantilla', [ImportacionPuestoController::class, 'plantilla'])->middleware('descarga')->name('puestos.plantilla');
            Route::post('/puestos/importar', [ImportacionPuestoController::class, 'store'])->middleware('throttle:importaciones')->name('puestos.importar');
            Route::resource('puestos', PuestoController::class)->only(['store', 'update', 'destroy']);
            Route::post('/barrios/oficiales', BarrioOficialController::class)->name('barrios.oficiales');
            Route::resource('barrios', BarrioController::class)->only(['store', 'update', 'destroy']);
            Route::resource('responsabilidades', ResponsabilidadController::class)->only(['store', 'update', 'destroy'])
                ->parameters(['responsabilidades' => 'responsabilidad']);
            Route::resource('candidatos', CandidatoController::class)->only(['store', 'update', 'destroy']);

            // doc 05 §2.5 · Consultas internas (RF-CON, RN-19: solo el administrador).
            Route::resource('consultas', ConsultaController::class)->only(['store', 'update', 'destroy'])
                ->whereNumber('consulta');
            Route::post('/consultas/{consulta}/estado', [ConsultaController::class, 'estado'])->name('consultas.estado')
                ->whereNumber('consulta');
            Route::put('/consultas/{consulta}/asignaciones', AsignacionConsultaController::class)->name('consultas.asignaciones')
                ->whereNumber('consulta');
            Route::post('/consultas/{consulta}/anulaciones', [AnulacionConsultaController::class, 'store'])->name('consultas.anular')
                ->whereNumber('consulta');
            Route::post('/consultas/{consulta}/restaurar', [ConsultaController::class, 'restaurar'])->name('consultas.recuperar')
                ->whereNumber('consulta')->withTrashed();
            Route::post('/consultas/{consulta}/revisiones/{revision}/aceptar', [RevisionConsultaController::class, 'aceptar'])->name('consultas.revisiones.aceptar')
                ->whereNumber(['consulta', 'revision']);
            Route::delete('/consultas/{consulta}/revisiones/{revision}', [RevisionConsultaController::class, 'destroy'])->name('consultas.revisiones.descartar')
                ->whereNumber(['consulta', 'revision']);
            Route::delete('/consultas/{consulta}/anulaciones/{respuesta}', [AnulacionConsultaController::class, 'destroy'])->name('consultas.restaurar')
                ->whereNumber(['consulta', 'respuesta'])->scopeBindings();
        });
    });
});
