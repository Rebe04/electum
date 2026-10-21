import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Campo from '@/components/campo';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { olvidarPaginas } from '@/lib/paginas-sin-senal';
import { logout } from '@/routes';
import { update } from '@/routes/clave';
import { recordatorios as guardarRecordatorios } from '@/routes/cuenta';

const tarjeta = 'rounded-tarjeta bg-superficie p-4 shadow-tarjeta';

// RF-CTA-01 · doc 06 §5.12. El cambio de contraseña usa la misma ruta que el cambio obligatorio
// (RF-AUT-05); con la clave ya personal, el servidor vuelve aquí con el aviso.
type Props = {
    /** Solo para quien recibe los recordatorios de la agenda (RF-CTA-02). */
    recordatorios?: { correo: string | null; recibir: boolean } | null;
};

export default function CuentaShow({ recordatorios = null }: Props) {
    const usuario = usePage().props.auth.user;

    if (!usuario) {
        return null;
    }

    return (
        <>
            <Head title="Mi cuenta" />

            <div className="mx-auto grid max-w-[560px] gap-4">
                <section className={tarjeta}>
                    <h1 className="font-semibold">{usuario.nombre}</h1>
                    <p className="text-suave">
                        {`${usuario.rol_etiqueta} · Código ${usuario.codigo} · Usuario ${usuario.usuario}`}
                    </p>
                    {usuario.coordinador && (
                        <p className="text-suave">
                            {`Coordinador: ${usuario.coordinador.codigo} · ${usuario.coordinador.nombre}`}
                        </p>
                    )}
                    <Button
                        asChild
                        variant="outline"
                        className="mt-4 w-full sm:w-auto"
                    >
                        <Link
                            href={logout()}
                            onSuccess={() => void olvidarPaginas()}
                            as="button"
                        >
                            Cerrar sesión
                        </Link>
                    </Button>
                </section>

                <section className={tarjeta} aria-labelledby="titulo-clave">
                    <h2 id="titulo-clave" className="mb-3 font-semibold">
                        Cambiar contraseña
                    </h2>
                    <Form
                        {...update.form()}
                        resetOnError
                        resetOnSuccess
                        options={{ preserveScroll: true }}
                        className="grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <Campo
                                    id="current_password"
                                    etiqueta="Contraseña actual"
                                    error={errors.current_password}
                                >
                                    {(control) => (
                                        <PasswordInput
                                            {...control}
                                            name="current_password"
                                            required
                                            autoComplete="current-password"
                                        />
                                    )}
                                </Campo>
                                <Campo
                                    id="password"
                                    etiqueta="Nueva contraseña"
                                    nota="Mínimo 8 caracteres, con letras y números."
                                    error={errors.password}
                                >
                                    {(control) => (
                                        <PasswordInput
                                            {...control}
                                            name="password"
                                            required
                                            minLength={8}
                                            maxLength={200}
                                            autoComplete="new-password"
                                        />
                                    )}
                                </Campo>
                                <Campo
                                    id="password_confirmation"
                                    etiqueta="Repita la nueva contraseña"
                                >
                                    {(control) => (
                                        <PasswordInput
                                            {...control}
                                            name="password_confirmation"
                                            required
                                            autoComplete="new-password"
                                        />
                                    )}
                                </Campo>
                                <Button
                                    type="submit"
                                    size="lg"
                                    disabled={processing}
                                >
                                    {processing && <Spinner />}
                                    Guardar contraseña
                                </Button>
                            </>
                        )}
                    </Form>
                </section>

                {recordatorios && <Recordatorios inicial={recordatorios} />}
            </div>
        </>
    );
}

/** RF-CTA-02: correo para los recordatorios de la agenda y la casilla para salirse. */
function Recordatorios({
    inicial,
}: {
    inicial: { correo: string | null; recibir: boolean };
}) {
    const [recibir, setRecibir] = useState(inicial.recibir);

    return (
        <section className={tarjeta} aria-labelledby="titulo-recordatorios">
            <h2 id="titulo-recordatorios" className="mb-3 font-semibold">
                Recordatorios de la agenda
            </h2>
            <Form
                action={guardarRecordatorios()}
                options={{ preserveScroll: true }}
                transform={(datos) => ({ ...datos, recibir })}
                className="grid gap-4"
            >
                {({ errors, processing }) => (
                    <>
                        <Campo
                            id="recordatorios-correo"
                            etiqueta="Correo"
                            opcional
                            error={errors.correo}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    name="correo"
                                    type="email"
                                    inputMode="email"
                                    defaultValue={inicial.correo ?? ''}
                                    maxLength={120}
                                    autoComplete="email"
                                />
                            )}
                        </Campo>
                        <div className="flex items-center gap-3">
                            <Checkbox
                                id="recordatorios-recibir"
                                checked={recibir}
                                onCheckedChange={(v) => setRecibir(v === true)}
                            />
                            <Label htmlFor="recordatorios-recibir">
                                Recibir los recordatorios de la agenda en mi
                                correo
                            </Label>
                        </div>
                        <Button
                            type="submit"
                            className="justify-self-start"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Guardar
                        </Button>
                    </>
                )}
            </Form>
        </section>
    );
}
