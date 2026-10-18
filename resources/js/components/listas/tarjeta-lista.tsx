import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import Campo from '@/components/campo';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { num } from '@/lib/formato';
import type { RouteFormDefinition } from '@/wayfinder';

type Props = {
    /** `puestos`, `barrios`…: identifica los campos y separa los errores de cada tarjeta. */
    clave: string;
    titulo: string;
    total: number;
    ayuda?: string;
    /** Contenido entre el título y la carga en bloque (p. ej. cargar los oficiales, RF-LIS-07). */
    extra?: ReactNode;
    etiqueta: string;
    placeholder: string;
    nota?: string;
    accion: RouteFormDefinition<'post'>;
    /** Campos antes del texto (p. ej. el municipio de los puestos), con los errores de la tarjeta. */
    antes?: (errores: Record<string, string>) => ReactNode;
    vacio: string;
    children: ReactNode[];
};

/** Tarjeta de un catálogo (RF-LIS-01, RF-LIS-02): carga en bloque arriba y elementos abajo. */
export default function TarjetaLista({
    clave,
    titulo,
    total,
    ayuda,
    extra,
    etiqueta,
    placeholder,
    nota,
    accion,
    antes,
    vacio,
    children,
}: Props) {
    return (
        <section
            aria-labelledby={`titulo-${clave}`}
            className="grid content-start gap-3 rounded-tarjeta bg-superficie p-4 shadow-tarjeta"
        >
            <div>
                <h2 id={`titulo-${clave}`} className="font-semibold">
                    {`${titulo} (${num(total)})`}
                </h2>
                {ayuda && <p className="text-sm text-suave">{ayuda}</p>}
            </div>

            {extra}

            <Form
                {...accion}
                errorBag={clave}
                resetOnSuccess={['nombres']}
                options={{ preserveScroll: true }}
                className="grid gap-3"
            >
                {({ processing, errors }) => (
                    <>
                        {antes?.(errors)}
                        <Campo
                            id={`${clave}-nombres`}
                            etiqueta={etiqueta}
                            nota={nota}
                            error={errors.nombres}
                        >
                            {(control) => (
                                <Textarea
                                    {...control}
                                    name="nombres"
                                    rows={4}
                                    placeholder={placeholder}
                                    autoCapitalize="sentences"
                                />
                            )}
                        </Campo>
                        <Button type="submit" disabled={processing}>
                            {processing && <Spinner />}
                            Agregar
                        </Button>
                    </>
                )}
            </Form>

            {children.length > 0 ? (
                <ul aria-label={titulo}>{children}</ul>
            ) : (
                <p className="text-sm text-suave">{vacio}</p>
            )}
        </section>
    );
}
