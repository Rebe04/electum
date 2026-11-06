import { ArrowDown, ArrowUp, Trash2 } from 'lucide-react';
import Campo from '@/components/campo';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { errorDeLista, lineas } from '@/lib/consultas';
import type { PreguntaFormulario } from '@/types/consultas';

/** Una pregunta en el formulario: las opciones como texto, una por línea. */
export type PreguntaEnEdicion = {
    /** Identifica la tarjeta en la pantalla, aunque la pregunta aún no exista en el servidor. */
    clave: string;
    id: number | null;
    texto: string;
    opciones: string;
    principal: boolean;
};

/** Lo que edita el formulario. */
export type DatosConsulta = {
    nombre: string;
    preguntas: PreguntaEnEdicion[];
    opcion_campana: string;
};

type Props = {
    id: string;
    datos: DatosConsulta;
    errores: Partial<Record<string, string>>;
    /** Con respuestas: se agregan opciones y se reordena, nada más (RF-CON-03). */
    conRespuestas?: boolean;
    onCambiar: (cambios: Partial<DatosConsulta>) => void;
};

let siguienteClave = 0;

const nuevaClave = () => `pregunta-${++siguienteClave}`;

/** Las preguntas del servidor (o de la plantilla), listas para editar. */
export function paraEditar(
    preguntas: PreguntaFormulario[],
): PreguntaEnEdicion[] {
    return preguntas.map((p) => ({
        clave: nuevaClave(),
        id: p.id,
        texto: p.texto,
        opciones: p.opciones.join('\n'),
        principal: p.principal,
    }));
}

/** Lo que se envía al servidor (RF-CON-03). */
export function paraEnviar(datos: DatosConsulta) {
    return {
        nombre: datos.nombre,
        preguntas: datos.preguntas.map((p) => ({
            id: p.id,
            texto: p.texto,
            opciones: lineas(p.opciones),
            principal: p.principal,
        })),
        opcion_campana: datos.opcion_campana || null,
    };
}

/**
 * Campos de una consulta (RF-CON-01, RF-CON-03), compartidos por "Nueva consulta" y la pestaña
 * Configuración: el nombre, la lista de preguntas con sus opciones, la pregunta principal y la
 * opción de la campaña.
 */
export default function CamposConsulta({
    id,
    datos,
    errores,
    conRespuestas = false,
    onCambiar,
}: Props) {
    const principal = datos.preguntas.find((p) => p.principal);
    const opcionesPrincipal = principal ? lineas(principal.opciones) : [];

    function cambiarPregunta(
        clave: string,
        cambios: Partial<PreguntaEnEdicion>,
    ) {
        onCambiar({
            preguntas: datos.preguntas.map((p) =>
                p.clave === clave ? { ...p, ...cambios } : p,
            ),
        });
    }

    function marcarPrincipal(clave: string, marcada: boolean) {
        onCambiar({
            preguntas: datos.preguntas.map((p) => ({
                ...p,
                principal: marcada && p.clave === clave,
            })),
            opcion_campana: '',
        });
    }

    function mover(indice: number, destino: number) {
        const preguntas = [...datos.preguntas];
        const [pregunta] = preguntas.splice(indice, 1);

        if (pregunta) {
            preguntas.splice(destino, 0, pregunta);
            onCambiar({ preguntas });
        }
    }

    function quitar(clave: string) {
        const quitada = datos.preguntas.find((p) => p.clave === clave);

        onCambiar({
            preguntas: datos.preguntas.filter((p) => p.clave !== clave),
            ...(quitada?.principal && { opcion_campana: '' }),
        });
    }

    function agregar() {
        onCambiar({
            preguntas: [
                ...datos.preguntas,
                {
                    clave: nuevaClave(),
                    id: null,
                    texto: '',
                    opciones: '',
                    principal: false,
                },
            ],
        });
    }

    return (
        <div className="grid gap-4">
            <Campo id={`${id}-nombre`} etiqueta="Nombre" error={errores.nombre}>
                {(control) => (
                    <Input
                        {...control}
                        value={datos.nombre}
                        maxLength={80}
                        required
                        placeholder="Ej.: Sondeo octubre — San Martín"
                        onChange={(e) => onCambiar({ nombre: e.target.value })}
                    />
                )}
            </Campo>

            <p className="rounded-lg bg-consulta-fondo p-3 text-sm">
                Las respuestas son anónimas: no pregunte datos que identifiquen
                a la persona.
            </p>
            {errores.preguntas && (
                <p role="alert" className="text-sm text-peligro">
                    {errores.preguntas}
                </p>
            )}

            <ol className="grid gap-3">
                {datos.preguntas.map((p, i) => (
                    <li
                        key={p.clave}
                        className="grid gap-3 rounded-xl border border-borde p-3"
                    >
                        <Campo
                            id={`${id}-${p.clave}-texto`}
                            etiqueta={`Pregunta ${i + 1}`}
                            error={errores[`preguntas.${i}.texto`]}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    value={p.texto}
                                    maxLength={200}
                                    disabled={conRespuestas && p.id !== null}
                                    onChange={(e) =>
                                        cambiarPregunta(p.clave, {
                                            texto: e.target.value,
                                        })
                                    }
                                />
                            )}
                        </Campo>
                        <Campo
                            id={`${id}-${p.clave}-opciones`}
                            etiqueta={`Opciones de la pregunta ${i + 1}, una por línea`}
                            error={errorDeLista(
                                errores,
                                `preguntas.${i}.opciones`,
                            )}
                        >
                            {(control) => (
                                <Textarea
                                    {...control}
                                    rows={5}
                                    value={p.opciones}
                                    onChange={(e) =>
                                        cambiarPregunta(p.clave, {
                                            opciones: e.target.value,
                                        })
                                    }
                                />
                            )}
                        </Campo>
                        <div className="flex min-h-11 items-center gap-2">
                            <Checkbox
                                id={`${id}-${p.clave}-principal`}
                                checked={p.principal}
                                onCheckedChange={(marcada) =>
                                    marcarPrincipal(p.clave, marcada === true)
                                }
                            />
                            <Label htmlFor={`${id}-${p.clave}-principal`}>
                                Pregunta principal
                            </Label>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={i === 0}
                                aria-label={`Subir la pregunta ${i + 1}`}
                                onClick={() => mover(i, i - 1)}
                            >
                                <ArrowUp aria-hidden="true" />
                                Subir
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={i === datos.preguntas.length - 1}
                                aria-label={`Bajar la pregunta ${i + 1}`}
                                onClick={() => mover(i, i + 1)}
                            >
                                <ArrowDown aria-hidden="true" />
                                Bajar
                            </Button>
                            {!conRespuestas && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    aria-label={`Quitar la pregunta ${i + 1}`}
                                    onClick={() => quitar(p.clave)}
                                >
                                    <Trash2 aria-hidden="true" />
                                    Quitar
                                </Button>
                            )}
                        </div>
                    </li>
                ))}
            </ol>

            {!conRespuestas && (
                <Button
                    type="button"
                    variant="outline"
                    className="justify-self-start"
                    onClick={agregar}
                >
                    + Agregar pregunta
                </Button>
            )}

            {principal && (
                <Campo
                    id={`${id}-campana`}
                    etiqueta="Opción de la campaña"
                    nota="Sirve para calcular los barrios para reforzar."
                    opcional
                    error={errores.opcion_campana}
                >
                    {(control) => (
                        <NativeSelect
                            {...control}
                            value={datos.opcion_campana}
                            onChange={(e) =>
                                onCambiar({ opcion_campana: e.target.value })
                            }
                        >
                            <option value="">Sin definir</option>
                            {datos.opcion_campana !== '' &&
                                !opcionesPrincipal.includes(
                                    datos.opcion_campana,
                                ) && (
                                    <option value={datos.opcion_campana}>
                                        {datos.opcion_campana}
                                    </option>
                                )}
                            {opcionesPrincipal.map((o) => (
                                <option key={o} value={o}>
                                    {o}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                </Campo>
            )}
        </div>
    );
}
