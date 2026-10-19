-- Datos de volumen para el simulacro del Día E en el servidor de pruebas (F16, doc 08 §8).
-- Solo para el servidor de pruebas: se niega si la base tiene algo más que administradores.
-- {{clave}} es el hash Argon2id de la contraseña de todas las cuentas de carga (ver doc 08 §8).
--
-- Crea, en el municipio predeterminado de pruebas (Meta/San Martín):
--   40 puestos × 25 mesas = 1.000 mesas, 60 barrios, 6 candidatos,
--   20 coordinadores (PC-01…), 400 líderes (PL-001…), 1.000 testigos (PT-0001…, una mesa cada uno),
--   100.000 referidos repartidos en 90 días, con 4.000 cédulas repetidas entre líderes (2.000 cruces activos) y 2 % descartados.

DO $$
BEGIN
    -- Una instalación recién montada solo tiene administradores (y el soporte): si ya hay otras
    -- cuentas, listas o candidatos, puede ser una campaña real y no se toca.
    IF EXISTS (SELECT 1 FROM referidos)
        OR EXISTS (SELECT 1 FROM testigos)
        OR EXISTS (SELECT 1 FROM puestos)
        OR EXISTS (SELECT 1 FROM barrios)
        OR EXISTS (SELECT 1 FROM candidatos)
        OR EXISTS (SELECT 1 FROM usuarios WHERE rol <> 'admin') THEN
        RAISE EXCEPTION 'La base ya tiene datos: los datos de carga solo van en una base de pruebas vacía.';
    END IF;

    IF NOT EXISTS (SELECT 1 FROM municipios WHERE departamento = 'Meta' AND nombre = 'San Martín') THEN
        RAISE EXCEPTION 'Falta el municipio Meta/San Martín (MunicipioSeeder).';
    END IF;
END $$;

CREATE TEMP TABLE carga_parametros AS
SELECT (SELECT id FROM municipios WHERE departamento = 'Meta' AND nombre = 'San Martín') AS municipio,
       (SELECT id FROM usuarios WHERE rol = 'admin' AND NOT soporte ORDER BY id LIMIT 1) AS admin,
       (SELECT id FROM responsabilidades WHERE activo ORDER BY id LIMIT 1) AS responsabilidad;

INSERT INTO puestos (nombre, municipio_id, mesas, activo)
SELECT 'Puesto de carga ' || lpad(g::text, 2, '0'), p.municipio, 25, true
FROM generate_series(1, 40) AS g, carga_parametros AS p;

INSERT INTO barrios (nombre, activo)
SELECT 'Barrio de carga ' || lpad(g::text, 2, '0'), true
FROM generate_series(1, 60) AS g;

INSERT INTO candidatos (nombre, orden, activo)
SELECT 'Candidato de carga ' || g, g, true
FROM generate_series(1, 6) AS g;

INSERT INTO usuarios (codigo, usuario, nombre, password, rol, activo, cambiar_clave)
SELECT 'PC-' || lpad(g::text, 2, '0'), 'PC-' || lpad(g::text, 2, '0'), 'Coordinador de carga ' || g, '{{clave}}', 'coordinador', true, false
FROM generate_series(1, 20) AS g;

INSERT INTO usuarios (codigo, usuario, nombre, password, rol, coordinador_id, activo, cambiar_clave)
SELECT 'PL-' || lpad(g::text, 3, '0'), 'PL-' || lpad(g::text, 3, '0'), 'Líder de carga ' || g, '{{clave}}', 'lider', c.id, true, false
FROM generate_series(1, 400) AS g
JOIN usuarios AS c ON c.codigo = 'PC-' || lpad(((g - 1) % 20 + 1)::text, 2, '0');

INSERT INTO usuarios (codigo, usuario, nombre, password, rol, activo, cambiar_clave)
SELECT 'PT-' || lpad(g::text, 4, '0'), 'PT-' || lpad(g::text, 4, '0'), 'Testigo de carga ' || g, '{{clave}}', 'testigo', true, false
FROM generate_series(1, 1000) AS g;

-- Testigo g: puesto (g - 1) / 25 + 1, mesa (g - 1) % 25 + 1.
INSERT INTO testigos (nombre_completo, cedula, telefono, puesto_id, mesas, responsabilidad_id, registrado_por, activo, usuario_id)
SELECT u.nombre, (90000000 + g)::text, '310' || lpad(g::text, 7, '0'), pu.id,
       jsonb_build_array((g - 1) % 25 + 1), p.responsabilidad, p.admin, true, u.id
FROM generate_series(1, 1000) AS g
CROSS JOIN carga_parametros AS p
JOIN usuarios AS u ON u.codigo = 'PT-' || lpad(g::text, 4, '0')
JOIN puestos AS pu ON pu.nombre = 'Puesto de carga ' || lpad(((g - 1) / 25 + 1)::text, 2, '0');

CREATE TEMP TABLE carga_ids AS
SELECT (SELECT array_agg(id ORDER BY codigo) FROM usuarios WHERE codigo LIKE 'PL-%') AS lideres,
       (SELECT array_agg(id ORDER BY nombre) FROM puestos WHERE nombre LIKE 'Puesto de carga %') AS puestos,
       (SELECT array_agg(id ORDER BY nombre) FROM barrios WHERE nombre LIKE 'Barrio de carga %') AS barrios;

-- Cada 25.ª cédula repite la anterior con otro líder (cruce); cada 50.º registro está descartado.
INSERT INTO referidos (nombre_completo, cedula, telefono, municipio_id, puesto_id, mesa, barrio_id,
                       lider_id, registrado_por, autorizacion_datos, estado, creado_en)
SELECT (ARRAY['Ana','Beto','Carla','Diego','Elena','Fabio','Gloria','Hugo','Inés','Jorge','Karen','Luis','María','Nelson','Olga','Pedro','Rosa','Sergio','Tania','Víctor'])[g % 20 + 1]
       || ' ' || (ARRAY['López','Ruiz','Díaz','Gómez','Pérez','Rojas','Vega','Gil','Castro','Muñoz','Ortiz','Silva','Reyes','Mora','Vargas','Herrera','Medina','Cruz','Ríos','Sáenz','Peña','Rincón','Parra','Suárez','Mejía','Acosta','Duarte','Niño','Ibáñez','Zapata'])[g / 20 % 30 + 1]
       || ' ' || (ARRAY['Arango','Bernal','Cuervo','Delgado','Escobar','Franco','Guerrero','Hoyos','Jaramillo','Londoño','Montoya','Naranjo','Osorio','Patiño','Quintero','Restrepo','Salazar','Toro','Uribe','Valencia','Zuluaga','Álvarez','Ospina','Cárdenas','Bedoya'])[g / 600 % 25 + 1],
       (10000000 + CASE WHEN g % 25 = 0 THEN g - 1 ELSE g END)::text,
       '300' || lpad(g::text, 7, '0'),
       p.municipio,
       i.puestos[g % 40 + 1],
       CASE WHEN g % 7 = 0 THEN NULL ELSE (g % 25 + 1)::text END,
       i.barrios[g % 60 + 1],
       i.lideres[g % 400 + 1],
       i.lideres[g % 400 + 1],
       true,
       CASE WHEN g % 50 = 0 THEN 'descartado' ELSE 'activo' END,
       now() - make_interval(mins => (g * 37) % (90 * 24 * 60))
FROM generate_series(1, 100000) AS g, carga_parametros AS p, carga_ids AS i;

DROP TABLE carga_parametros;
DROP TABLE carga_ids;

ANALYZE puestos;
ANALYZE barrios;
ANALYZE usuarios;
ANALYZE testigos;
ANALYZE referidos;
