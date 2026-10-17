import { useId, useState } from 'react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { horaCorta } from '@/lib/formato';
import { cn } from '@/lib/utils';
import type { MisMesas } from '@/types/dia-e';

type Props = {
    datos: MisMesas;
    /** Mesas con un reporte guardado en el celular esperando señal. */
    enCola: number[];
    sinSenal: boolean;
    sincronizando: boolean;
    onAbrir: (mesa: number) => void;
    onReintentar: () => void;
};

const MESA_MAXIMA = 500;

/** Lista de Mis mesas (RF-DIA-02): puesto, avisos y un botón por mesa (o entrada libre). */
export default function ListaMesas({
    datos,
    enCola,
    sinSenal,
    sincronizando,
    onAbrir,
    onReintentar,
}: Props) {
    const id = useId();
    const [libre, setLibre] = useState('');
    const [errorLibre, setErrorLibre] = useState<string>();
    const { testigo, candidatos } = datos;
    const sinCandidatos = candidatos.length === 0;
    const enviadas = new Map(datos.reportes.map((r) => [r.mesa, r.hora]));
    const mesas =
        datos.mesas ??
        [...new Set([...enviadas.keys(), ...enCola])].sort((a, b) => a - b);

    function abrirLibre(evento: FormEvent) {
        evento.preventDefault();
        const numero = Number(libre.trim());

        if (!/^\d+$/.test(libre.trim()) || numero < 1 || numero > MESA_MAXIMA) {
            setErrorLibre(
                `Escriba un número de mesa entre 1 y ${MESA_MAXIMA}.`,
            );

            return;
        }

        setErrorLibre(undefined);
        onAbrir(numero);
    }

    return (
        <div className="mx-auto grid max-w-[720px] gap-4">
            <h1 className="font-display text-xl font-semibold">Mis mesas</h1>

            <section className="grid gap-1 rounded-tarjeta bg-superficie p-4 shadow-tarjeta">
                <p className="font-display text-lg font-semibold">
                    {testigo.puesto}
                </p>
                <p className="text-suave">
                    {testigo.municipio} · {testigo.responsabilidad}
                </p>
                {testigo.mesas_asignadas && (
                    <p className="text-suave">
                        Mesas asignadas: {testigo.mesas_asignadas}
                    </p>
                )}
            </section>

            {sinSenal && (
                <Alert>
                    <AlertDescription>
                        Sin señal: está viendo la última información descargada.
                    </AlertDescription>
                </Alert>
            )}

            {enCola.length > 0 && (
                <Alert className="border-alerta bg-alerta-fondo">
                    <AlertDescription className="grid gap-2 text-alerta">
                        <span>
                            {enCola.length} reporte(s) guardado(s) en este
                            celular esperando señal. Se enviarán solos; no
                            cierre la app.
                        </span>
                        <Button
                            type="button"
                            variant="outline"
                            className="min-h-11 justify-self-start"
                            disabled={sincronizando}
                            onClick={onReintentar}
                        >
                            {sincronizando && <Spinner />}
                            Reintentar ahora
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            {sinCandidatos ? (
                <Alert>
                    <AlertDescription>
                        La coordinación aún no ha cargado los candidatos del
                        E-14. Podrá reportar cuando estén listos.
                    </AlertDescription>
                </Alert>
            ) : (
                <p className="text-suave">
                    Cuando el jurado termine el conteo y firme el formulario
                    E-14, tome la foto y digite los votos de cada mesa.
                </p>
            )}

            {mesas.length > 0 && (
                <ul className="grid grid-cols-[repeat(auto-fill,minmax(140px,1fr))] gap-3">
                    {mesas.map((mesa) => {
                        const pendiente = enCola.includes(mesa);
                        const hora = enviadas.get(mesa);

                        return (
                            <li key={mesa}>
                                <button
                                    type="button"
                                    disabled={sinCandidatos}
                                    onClick={() => onAbrir(mesa)}
                                    className={cn(
                                        'grid min-h-[72px] w-full content-center gap-0.5 rounded-control border-2 px-3 py-2 text-left disabled:opacity-60',
                                        pendiente
                                            ? 'border-alerta bg-alerta-fondo'
                                            : hora
                                              ? 'border-ok bg-ok-fondo'
                                              : 'border-borde bg-superficie',
                                    )}
                                >
                                    <span className="font-display text-lg font-semibold">
                                        Mesa {mesa}
                                    </span>
                                    <span
                                        className={cn(
                                            'text-sm font-semibold',
                                            pendiente
                                                ? 'text-alerta'
                                                : hora
                                                  ? 'text-ok'
                                                  : 'text-suave',
                                        )}
                                    >
                                        {pendiente
                                            ? 'Pendiente de envío'
                                            : hora
                                              ? `Enviada ${horaCorta(hora)}`
                                              : 'Sin reportar'}
                                    </span>
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}

            {datos.mesas === null && !sinCandidatos && (
                <form
                    onSubmit={abrirLibre}
                    noValidate
                    className="grid gap-3 rounded-tarjeta bg-superficie p-4 shadow-tarjeta sm:grid-cols-[1fr_auto] sm:items-end"
                >
                    <Campo
                        id={`${id}-mesa`}
                        etiqueta="Mesa a reportar"
                        error={errorLibre}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                inputMode="numeric"
                                pattern="[0-9]*"
                                placeholder="Número de mesa"
                                maxLength={3}
                                value={libre}
                                onChange={(e) => setLibre(e.target.value)}
                            />
                        )}
                    </Campo>
                    <Button type="submit" size="lg">
                        Reportar esta mesa
                    </Button>
                </form>
            )}
        </div>
    );
}
