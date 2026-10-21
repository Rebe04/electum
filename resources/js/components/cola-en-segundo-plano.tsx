import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import type { ResultadoSincronizacion } from '@/lib/cola-offline';
import {
    avisarSesionTerminada,
    enviarColaConsultas,
    enviarColaE14,
    REINTENTO_CONSULTAS_MS,
    REINTENTO_E14_MS,
} from '@/lib/envio-cola';

/** Las páginas que ya envían su propia cola (y refrescan su lista al terminar). */
const PAGINA_E14 = 'Mesas/Index';
const PAGINA_CONSULTAS = 'MisBarrios/Index';

/**
 * Envía lo guardado sin señal (E-14 del testigo, consultas del encuestador) mientras la persona
 * está en cualquier otra pantalla de la app, por ejemplo Mi cuenta (RF-DIA-05, RF-CON-12): al
 * abrirla, cada 20 s o 60 s y al volver la señal. En Mis mesas y Mis barrios lo hace la página.
 */
export default function ColaEnSegundoPlano() {
    const { props, component } = usePage();
    const usuario = props.auth.user?.id ?? 0;
    const conE14 =
        props.auth.can['reportar-e14'] === true && component !== PAGINA_E14;
    const conConsultas =
        props.auth.can.encuestar === true && component !== PAGINA_CONSULTAS;

    useEffect(() => {
        if (usuario === 0 || (!conE14 && !conConsultas)) {
            return;
        }

        // Sin sesión no se reintenta más: se avisa una vez y se lleva a ingresar.
        let sesionTerminada = false;
        const revisar = <T,>(
            resultado: ResultadoSincronizacion<T> | null,
        ): void => {
            if (resultado?.sesionTerminada && !sesionTerminada) {
                sesionTerminada = true;
                avisarSesionTerminada();
            }
        };
        const enviarE14 = () => {
            if (!sesionTerminada) {
                void enviarColaE14(usuario).then(revisar);
            }
        };
        const enviarConsultas = () => {
            if (!sesionTerminada) {
                void enviarColaConsultas(usuario).then(revisar);
            }
        };
        const enviarTodo = () => {
            if (conE14) {
                enviarE14();
            }

            if (conConsultas) {
                enviarConsultas();
            }
        };
        const relojes = [
            conE14 && window.setInterval(enviarE14, REINTENTO_E14_MS),
            conConsultas &&
                window.setInterval(enviarConsultas, REINTENTO_CONSULTAS_MS),
        ];

        enviarTodo();
        window.addEventListener('online', enviarTodo);

        return () => {
            relojes.forEach((reloj) => reloj && window.clearInterval(reloj));
            window.removeEventListener('online', enviarTodo);
        };
    }, [usuario, conE14, conConsultas]);

    return null;
}
