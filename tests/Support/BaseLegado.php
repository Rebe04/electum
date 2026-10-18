<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;

/**
 * Base del sistema anterior (SQLite, esquema 4, ELECTUM DATA 2.0.0) para probar `legado:importar`
 * (RF-SIS-09, doc 10). Las tablas siguen el esquema anterior; los valores por defecto son mínimos.
 */
final class BaseLegado
{
    public readonly string $ruta;

    public readonly string $archivos;

    public readonly PDO $pdo;

    private const string ESQUEMA = <<<'SQL'
        CREATE TABLE municipios (id INTEGER PRIMARY KEY, departamento TEXT NOT NULL, nombre TEXT NOT NULL, UNIQUE (departamento, nombre));
        CREATE TABLE listas (id INTEGER PRIMARY KEY, tipo TEXT NOT NULL CHECK (tipo IN ('puesto','barrio','responsabilidad')),
            nombre TEXT NOT NULL, municipio_id INTEGER REFERENCES municipios(id), mesas INTEGER, activo INTEGER NOT NULL DEFAULT 1);
        CREATE UNIQUE INDEX ux_listas ON listas(tipo, IFNULL(municipio_id, 0), nombre);
        CREATE TABLE usuarios (id INTEGER PRIMARY KEY, codigo TEXT NOT NULL UNIQUE COLLATE NOCASE, nombre TEXT NOT NULL,
            usuario TEXT NOT NULL UNIQUE COLLATE NOCASE, telefono TEXT, clave_hash TEXT NOT NULL,
            rol TEXT NOT NULL CHECK (rol IN ('admin','coordinador','lider','testigo','encuestador')),
            coordinador_id INTEGER REFERENCES usuarios(id) ON DELETE SET NULL, activo INTEGER NOT NULL DEFAULT 1,
            cambiar_clave INTEGER NOT NULL DEFAULT 1, intentos_fallidos INTEGER NOT NULL DEFAULT 0, bloqueado_hasta TEXT,
            creado_en TEXT NOT NULL DEFAULT (datetime('now')), ultimo_acceso TEXT, cedula TEXT,
            municipio_id INTEGER REFERENCES municipios(id), puesto_id INTEGER REFERENCES listas(id), puesto_texto TEXT, mesa TEXT,
            barrio_id INTEGER REFERENCES listas(id), foto TEXT, autorizacion_datos INTEGER NOT NULL DEFAULT 0, ficha_actualizada TEXT);
        CREATE UNIQUE INDEX ux_usuarios_cedula ON usuarios(cedula) WHERE cedula IS NOT NULL;
        CREATE TABLE sesiones (token_hash TEXT PRIMARY KEY, usuario_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
            creada_en TEXT NOT NULL DEFAULT (datetime('now')), ultima_actividad TEXT NOT NULL DEFAULT (datetime('now')), ip TEXT, agente TEXT);
        CREATE TABLE referidos (id INTEGER PRIMARY KEY, nombre_completo TEXT NOT NULL, cedula TEXT NOT NULL, telefono TEXT NOT NULL,
            municipio_id INTEGER NOT NULL REFERENCES municipios(id), puesto_id INTEGER REFERENCES listas(id), puesto_texto TEXT, mesa TEXT,
            barrio_id INTEGER NOT NULL REFERENCES listas(id), lider_id INTEGER NOT NULL REFERENCES usuarios(id),
            registrado_por INTEGER NOT NULL REFERENCES usuarios(id), autorizacion_datos INTEGER NOT NULL DEFAULT 0,
            estado TEXT NOT NULL DEFAULT 'activo' CHECK (estado IN ('activo','descartado')), motivo_descarte TEXT,
            creado_en TEXT NOT NULL DEFAULT (datetime('now')), actualizado_en TEXT, actualizado_por INTEGER REFERENCES usuarios(id),
            CHECK (puesto_id IS NOT NULL OR puesto_texto IS NOT NULL));
        CREATE UNIQUE INDEX ux_referidos_lider_cedula ON referidos(lider_id, cedula) WHERE estado = 'activo';
        CREATE TABLE auditoria (id INTEGER PRIMARY KEY, fecha TEXT NOT NULL DEFAULT (datetime('now')),
            usuario_id INTEGER REFERENCES usuarios(id) ON DELETE SET NULL, accion TEXT NOT NULL, detalle TEXT, ip TEXT);
        CREATE TABLE testigos (id INTEGER PRIMARY KEY, nombre_completo TEXT NOT NULL, cedula TEXT NOT NULL UNIQUE, telefono TEXT NOT NULL,
            correo TEXT, puesto_id INTEGER NOT NULL REFERENCES listas(id), mesas TEXT, responsabilidad_id INTEGER NOT NULL REFERENCES listas(id),
            observaciones TEXT, registrado_por INTEGER NOT NULL REFERENCES usuarios(id), activo INTEGER NOT NULL DEFAULT 1,
            creado_en TEXT NOT NULL DEFAULT (datetime('now')), actualizado_en TEXT, actualizado_por INTEGER REFERENCES usuarios(id),
            usuario_id INTEGER REFERENCES usuarios(id));
        CREATE TABLE candidatos (id INTEGER PRIMARY KEY, nombre TEXT NOT NULL UNIQUE, orden INTEGER NOT NULL DEFAULT 0, activo INTEGER NOT NULL DEFAULT 1);
        CREATE TABLE reportes_mesa (id INTEGER PRIMARY KEY, testigo_id INTEGER NOT NULL REFERENCES testigos(id),
            puesto_id INTEGER NOT NULL REFERENCES listas(id), mesa INTEGER NOT NULL, sufragantes INTEGER, votos_urna INTEGER NOT NULL,
            blanco INTEGER NOT NULL DEFAULT 0, nulos INTEGER NOT NULL DEFAULT 0, no_marcados INTEGER NOT NULL DEFAULT 0, observaciones TEXT,
            foto TEXT NOT NULL, cliente_id TEXT, enviado_por INTEGER NOT NULL REFERENCES usuarios(id),
            creado_en TEXT NOT NULL DEFAULT (datetime('now')), actualizado_en TEXT, UNIQUE (testigo_id, puesto_id, mesa));
        CREATE TABLE reporte_votos (reporte_id INTEGER NOT NULL REFERENCES reportes_mesa(id) ON DELETE CASCADE,
            candidato_id INTEGER NOT NULL REFERENCES candidatos(id), votos INTEGER NOT NULL, PRIMARY KEY (reporte_id, candidato_id));
        CREATE TABLE consultas (id INTEGER PRIMARY KEY, nombre TEXT NOT NULL, candidatos TEXT NOT NULL, problemas TEXT NOT NULL,
            candidato_propio TEXT, estado TEXT NOT NULL DEFAULT 'abierta' CHECK (estado IN ('abierta','cerrada')),
            creada_por INTEGER NOT NULL REFERENCES usuarios(id), creada_en TEXT NOT NULL DEFAULT (datetime('now')), cerrada_en TEXT);
        CREATE TABLE consulta_asignaciones (consulta_id INTEGER NOT NULL REFERENCES consultas(id) ON DELETE CASCADE,
            encuestador_id INTEGER NOT NULL REFERENCES usuarios(id), barrio_id INTEGER NOT NULL REFERENCES listas(id),
            meta INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (consulta_id, encuestador_id, barrio_id));
        CREATE TABLE consulta_respuestas (id INTEGER PRIMARY KEY, consulta_id INTEGER NOT NULL REFERENCES consultas(id) ON DELETE CASCADE,
            encuestador_id INTEGER NOT NULL REFERENCES usuarios(id), barrio_id INTEGER NOT NULL REFERENCES listas(id),
            intencion TEXT NOT NULL, segunda TEXT NOT NULL,
            decision TEXT NOT NULL CHECK (decision IN ('Totalmente decidido','Puede cambiar','No ha decidido')), problema TEXT NOT NULL,
            edad TEXT NOT NULL CHECK (edad IN ('18–29','30–44','45–59','60 o más')), cliente_id TEXT NOT NULL UNIQUE,
            capturada_en TEXT NOT NULL, recibida_en TEXT NOT NULL DEFAULT (datetime('now')), anulada INTEGER NOT NULL DEFAULT 0,
            motivo_anulacion TEXT, anulada_por INTEGER REFERENCES usuarios(id));
        PRAGMA user_version = 4;
        SQL;

    /** Valores mínimos de cada tabla. */
    private const array PREDETERMINADOS = [
        'usuarios' => ['nombre' => 'Persona', 'clave_hash' => HEREDADA_CLAVE, 'rol' => 'lider', 'cambiar_clave' => 0],
        'referidos' => ['nombre_completo' => 'Referido', 'telefono' => '3001234567'],
        'testigos' => ['nombre_completo' => 'Testigo', 'telefono' => '3007654321'],
        'reportes_mesa' => ['votos_urna' => 0, 'foto' => 'e14/00000000000000000000000000000000.jpg'],
        'consultas' => ['nombre' => 'Sondeo', 'candidatos' => '["Azul","Verde","En blanco","No sabe / No responde"]',
            'problemas' => '["Empleo","Vías"]', 'candidato_propio' => 'Azul'],
        'consulta_respuestas' => ['intencion' => 'Azul', 'segunda' => 'Verde', 'decision' => 'Puede cambiar', 'problema' => 'Empleo',
            'edad' => '30–44', 'capturada_en' => '2026-10-10 15:00:00'],
    ];

    private int $secuencia = 0;

    public function __construct()
    {
        $directorio = sys_get_temp_dir().'/legado-'.bin2hex(random_bytes(6));
        mkdir($directorio.'/archivos', 0700, true);
        $this->ruta = $directorio.'/referenciados.db';
        $this->archivos = $directorio.'/archivos';
        $this->pdo = new PDO('sqlite:'.$this->ruta, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec(self::ESQUEMA);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
    }

    /** @param  array<string, mixed>  $fila */
    public function insertar(string $tabla, array $fila = []): int
    {
        $this->secuencia++;
        $fila += self::PREDETERMINADOS[$tabla] ?? [];
        $fila += match ($tabla) {
            'usuarios' => ['codigo' => 'L-'.$this->secuencia, 'usuario' => 'u'.$this->secuencia],
            'referidos' => ['cedula' => (string) (10_000_000 + $this->secuencia)],
            'testigos' => ['cedula' => (string) (70_000_000 + $this->secuencia)],
            'consulta_respuestas' => ['cliente_id' => 'cliente-'.$this->secuencia],
            default => [],
        };
        $columnas = array_keys($fila);
        $this->pdo->prepare(sprintf('INSERT INTO %s (%s) VALUES (%s)', $tabla, implode(', ', $columnas), implode(', ', array_fill(0, count($columnas), '?'))))
            ->execute(array_values($fila));

        return (int) $this->pdo->lastInsertId();
    }

    public function municipio(string $departamento, string $nombre, ?int $id = null): int
    {
        return $this->insertar('municipios', array_filter(['id' => $id, 'departamento' => $departamento, 'nombre' => $nombre]));
    }

    /** @param  array<string, mixed>  $extra */
    public function lista(string $tipo, string $nombre, array $extra = []): int
    {
        return $this->insertar('listas', ['tipo' => $tipo, 'nombre' => $nombre] + $extra);
    }

    /** Foto guardada como lo hacía el sistema anterior; devuelve la ruta que va en la base. */
    public function foto(string $carpeta, string $extension = 'jpg', ?string $contenido = null): string
    {
        $nombre = bin2hex(random_bytes(16)).'.'.$extension;
        @mkdir($this->archivos.'/'.$carpeta, 0700, true);
        file_put_contents($this->archivos.'/'.$carpeta.'/'.$nombre, $contenido ?? self::imagen($extension));

        return $carpeta.'/'.$nombre;
    }

    public static function imagen(string $extension): string
    {
        return match ($extension) {
            'png' => "\x89PNG\r\n\x1a\n".str_repeat("\0", 120),
            'webp' => 'RIFF'.pack('V', 120).'WEBPVP8 '.str_repeat("\0", 120),
            default => "\xFF\xD8\xFF\xE0".str_repeat("\0", 120),
        };
    }

    public function exec(string $sql): void
    {
        $this->pdo->exec($sql);
    }
}
