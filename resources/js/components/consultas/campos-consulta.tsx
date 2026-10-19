import Campo from '@/components/campo';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { errorDeLista, lineas } from '@/lib/consultas';

/** Lo que edita el formulario: las listas como texto, una opción por línea. */
export type DatosConsulta = {
    nombre: string;
    candidatos: string;
    problemas: string;
    candidato_propio: string;
};

type Props = {
    id: string;
    datos: DatosConsulta;
    errores: Partial<Record<string, string>>;
    onCambiar: (campo: keyof DatosConsulta, valor: string) => void;
};

/** Lo que se envía al servidor (RF-CON-03). */
export function paraEnviar(datos: DatosConsulta) {
    return {
        nombre: datos.nombre,
        candidatos: lineas(datos.candidatos),
        problemas: lineas(datos.problemas),
        candidato_propio: datos.candidato_propio || null,
    };
}

/**
 * Campos de una consulta (RF-CON-03), compartidos por "Nueva consulta" y la pestaña
 * Configuración. Las preguntas 3 y 5 son fijas: solo se informan.
 */
export default function CamposConsulta({
    id,
    datos,
    errores,
    onCambiar,
}: Props) {
    const candidatos = lineas(datos.candidatos);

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
                        onChange={(e) => onCambiar('nombre', e.target.value)}
                    />
                )}
            </Campo>
            <Campo
                id={`${id}-candidatos`}
                etiqueta="Candidatos (preguntas 1 y 2), uno por línea"
                nota='Incluya "En blanco" y "No sabe / No responde". La pregunta 2 agrega la opción "Ninguna".'
                error={errorDeLista(errores, 'candidatos')}
            >
                {(control) => (
                    <Textarea
                        {...control}
                        rows={6}
                        value={datos.candidatos}
                        onChange={(e) =>
                            onCambiar('candidatos', e.target.value)
                        }
                    />
                )}
            </Campo>
            <Campo
                id={`${id}-propio`}
                etiqueta="Candidato de la campaña"
                nota="Sirve para calcular el voto blando y los barrios para reforzar."
                opcional
                error={errores.candidato_propio}
            >
                {(control) => (
                    <NativeSelect
                        {...control}
                        value={datos.candidato_propio}
                        onChange={(e) =>
                            onCambiar('candidato_propio', e.target.value)
                        }
                    >
                        <option value="">Sin definir</option>
                        {datos.candidato_propio !== '' &&
                            !candidatos.includes(datos.candidato_propio) && (
                                <option value={datos.candidato_propio}>
                                    {datos.candidato_propio}
                                </option>
                            )}
                        {candidatos.map((c) => (
                            <option key={c} value={c}>
                                {c}
                            </option>
                        ))}
                    </NativeSelect>
                )}
            </Campo>
            <Campo
                id={`${id}-problemas`}
                etiqueta="Problemas del municipio (pregunta 4), uno por línea"
                error={errorDeLista(errores, 'problemas')}
            >
                {(control) => (
                    <Textarea
                        {...control}
                        rows={6}
                        value={datos.problemas}
                        onChange={(e) => onCambiar('problemas', e.target.value)}
                    />
                )}
            </Campo>
            <div className="grid gap-1 rounded-lg bg-neutro-fondo p-3 text-sm text-suave">
                <p>
                    <strong className="text-texto">Pregunta 3.</strong> ¿Qué tan
                    decidido está? — Totalmente decidido · Puede cambiar · No ha
                    decidido.
                </p>
                <p>
                    <strong className="text-texto">Pregunta 5.</strong> Rango de
                    edad — 18–29 · 30–44 · 45–59 · 60 o más.
                </p>
            </div>
        </div>
    );
}
