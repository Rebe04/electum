// Simulacro del Día E con k6 (F16, doc 08 §8). Necesita los datos de tests/Carga/datos-volumen.sql
// y la foto de tests/Carga/foto-e14.php.
//
//   k6 run -e URL=https://pruebas.electum.com.co -e CLAVE='…' tests/Carga/dia-e.js
//
// Variables (todas opcionales salvo URL y CLAVE):
//   TESTIGOS=300       testigos que reportan su E-14 (uno por testigo, PT-0001…)
//   LLEGADA=300        segundos en los que llegan los reportes (cierre de mesas)
//   INGRESO=0          si es mayor que 0, los testigos ingresan repartidos en esos segundos (la
//                      mañana del Día E) y luego todos reportan en los LLEGADA segundos siguientes;
//                      con 0, cada testigo ingresa justo antes de reportar (más duro que la realidad)
//   COORDINADORES=10   coordinadores con el tablero del Día E abierto (PC-01…)
//   LIDERES=20         líderes consultando Registros, Informes e Inicio (PL-001…)
//   DURACION=8m        duración de los escenarios de tablero y consultas

import { check, sleep } from 'k6';
import exec from 'k6/execution';
import http from 'k6/http';
import { Trend } from 'k6/metrics';

const URL = (__ENV.URL || '').replace(/\/$/, '');
const CLAVE = __ENV.CLAVE || '';
const TESTIGOS = Number(__ENV.TESTIGOS || 300);
const LLEGADA = Number(__ENV.LLEGADA || 300);
const INGRESO = Number(__ENV.INGRESO || 0);
const COORDINADORES = Number(__ENV.COORDINADORES || 10);
const LIDERES = Number(__ENV.LIDERES || 20);
const DURACION = __ENV.DURACION || '8m';

const foto = open('./e14.jpg', 'b');

const tiempoReporte = new Trend('tiempo_reporte_e14', true);
const tiempoIngreso = new Trend('tiempo_ingreso', true);
const tiempoTablero = new Trend('tiempo_tablero_dia_e', true);
const tiempoConsulta = new Trend('tiempo_consultas', true);

export const options = {
    scenarios: {
        testigos: {
            executor: 'per-vu-iterations',
            exec: 'testigo',
            vus: TESTIGOS,
            iterations: 1,
            maxDuration: `${Math.ceil((INGRESO + LLEGADA) / 60) + 15}m`,
        },
        tablero: {
            executor: 'constant-vus',
            exec: 'coordinador',
            vus: COORDINADORES,
            duration: DURACION,
        },
        consultas: {
            executor: 'constant-vus',
            exec: 'lider',
            vus: LIDERES,
            duration: DURACION,
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'],
        checks: ['rate>0.99'],
        tiempo_reporte_e14: ['p(95)<3000'],
        tiempo_tablero_dia_e: ['p(95)<1500'],
        tiempo_consultas: ['p(95)<1500'],
    },
};

/** Token CSRF de la sesión (cookie XSRF-TOKEN que Laravel acepta en la cabecera X-XSRF-TOKEN). */
function xsrf() {
    const cookies = http.cookieJar().cookiesForURL(URL)['XSRF-TOKEN'];

    return cookies ? decodeURIComponent(cookies[0]) : '';
}

function ingresar(codigo) {
    http.get(`${URL}/login`);
    const res = http.post(
        `${URL}/login`,
        { usuario: codigo, password: CLAVE },
        { headers: { 'X-XSRF-TOKEN': xsrf() }, tags: { name: 'POST /login' } },
    );
    tiempoIngreso.add(res.timings.duration);

    return check(res, {
        'ingreso correcto': (r) =>
            r.status === 200 && !r.url.endsWith('/login'),
    });
}

/** Un testigo entra, abre Mis mesas, envía su E-14 con foto y vuelve a la lista. */
export function testigo() {
    const numero = exec.scenario.iterationInTest + 1;
    const codigo = `PT-${String(numero).padStart(4, '0')}`;
    const mesa = ((numero - 1) % 25) + 1;

    const inicio = exec.scenario.startTime;

    // Los testigos no llegan todos en el mismo segundo: ingresan repartidos en el tiempo.
    sleep(Math.random() * (INGRESO > 0 ? INGRESO : LLEGADA));

    if (!ingresar(codigo)) {
        return;
    }

    http.get(`${URL}/mesas`, { tags: { name: 'GET /mesas' } });
    const datos = http.get(`${URL}/mis-mesas`, {
        headers: { Accept: 'application/json' },
        tags: { name: 'GET /mis-mesas' },
    });
    const cuerpo = datos.json();
    const candidatos = (cuerpo.data || cuerpo).candidatos || [];

    if (INGRESO > 0) {
        // Con la sesión abierta desde la mañana, el reporte llega en la ventana del cierre.
        const reporte = inicio + (INGRESO + Math.random() * LLEGADA) * 1000;
        sleep(Math.max(0, (reporte - Date.now()) / 1000));
    } else {
        sleep(20 + Math.random() * 40); // llenar el formulario y tomar la foto
    }

    const formulario = {
        cliente_id: `carga-${numero}-${Date.now()}`,
        mesa: String(mesa),
        votos_urna: '250',
        blanco: '5',
        nulos: '3',
        no_marcados: '2',
        foto: http.file(foto, 'e14.jpg', 'image/jpeg'),
    };
    let restantes = 240;

    candidatos.forEach((candidato, i) => {
        const votos =
            i === candidatos.length - 1 ? restantes : Math.floor(restantes / 2);
        formulario[`votos[${candidato.id}]`] = String(votos);
        restantes -= votos;
    });

    const res = http.post(`${URL}/reportes`, formulario, {
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrf() },
        tags: { name: 'POST /reportes' },
        timeout: '120s',
    });
    tiempoReporte.add(res.timings.duration);
    check(res, {
        'E-14 guardado': (r) => r.status === 200 || r.status === 201,
    });

    http.get(`${URL}/mis-mesas`, {
        headers: { Accept: 'application/json' },
        tags: { name: 'GET /mis-mesas' },
    });
}

let conSesion = false;

/** Un coordinador con el tablero del Día E abierto, recargándolo cada 15 s. */
export function coordinador() {
    if (!conSesion) {
        const numero = ((exec.vu.idInTest - 1) % 20) + 1;
        conSesion = ingresar(`PC-${String(numero).padStart(2, '0')}`);
    }

    const res = http.get(`${URL}/dia-e`, { tags: { name: 'GET /dia-e' } });
    tiempoTablero.add(res.timings.duration);
    check(res, { 'tablero del Día E': (r) => r.status === 200 });
    sleep(15);
}

/** Un líder que revisa Inicio, Registros e Informes con 100.000 registros. */
export function lider() {
    if (!conSesion) {
        const numero = ((exec.vu.idInTest - 1) % 400) + 1;
        conSesion = ingresar(`PL-${String(numero).padStart(3, '0')}`);
    }

    for (const ruta of ['/inicio', '/registros', '/informes']) {
        const res = http.get(`${URL}${ruta}`, {
            tags: { name: `GET ${ruta}` },
        });
        tiempoConsulta.add(res.timings.duration);
        check(res, { [`${ruta} responde`]: (r) => r.status === 200 });
        sleep(3 + Math.random() * 5);
    }
}
