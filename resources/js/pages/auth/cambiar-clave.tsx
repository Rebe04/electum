import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import AvisoFormulario from '@/components/aviso-formulario';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useErrorDeRed } from '@/hooks/use-error-de-red';

// RF-AUT-04/05 · doc 06 §5.2 (app.js:193-224).
export default function CambiarClave() {
    const { errors } = usePage().props;
    const form = useForm({ actual: '', nueva: '', repetir: '' });
    const [noCoinciden, setNoCoinciden] = useState(false);
    const errorDeRed = useErrorDeRed();

    const enviar = (e: FormEvent) => {
        e.preventDefault();

        if (form.data.nueva !== form.data.repetir) {
            setNoCoinciden(true);
            return;
        }

        setNoCoinciden(false);
        form.put('/cuenta/clave');
    };

    const error = noCoinciden
        ? 'Las contraseñas nuevas no coinciden.'
        : (errorDeRed ?? errors.error);

    return (
        <>
            <Head title="Cambiar contraseña" />

            <form onSubmit={enviar} className="grid gap-5">
                <AvisoFormulario tipo="info">
                    Por seguridad, cree una contraseña personal antes de
                    continuar.
                </AvisoFormulario>

                <div className="grid gap-2">
                    <Label htmlFor="actual">Contraseña temporal</Label>
                    <PasswordInput
                        id="actual"
                        autoFocus
                        required
                        autoComplete="current-password"
                        value={form.data.actual}
                        onChange={(e) => form.setData('actual', e.target.value)}
                        className="h-12 text-base md:text-base"
                    />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="nueva">Nueva contraseña</Label>
                    <PasswordInput
                        id="nueva"
                        required
                        minLength={8}
                        autoComplete="new-password"
                        aria-describedby="nota-nueva"
                        value={form.data.nueva}
                        onChange={(e) => form.setData('nueva', e.target.value)}
                        className="h-12 text-base md:text-base"
                    />
                    <p
                        id="nota-nueva"
                        className="text-sm text-muted-foreground"
                    >
                        Mínimo 8 caracteres, con letras y números.
                    </p>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="repetir">Repita la nueva contraseña</Label>
                    <PasswordInput
                        id="repetir"
                        required
                        autoComplete="new-password"
                        value={form.data.repetir}
                        onChange={(e) =>
                            form.setData('repetir', e.target.value)
                        }
                        className="h-12 text-base md:text-base"
                    />
                </div>

                {error && (
                    <AvisoFormulario tipo="error">{error}</AvisoFormulario>
                )}

                <Button
                    type="submit"
                    className="h-12 w-full text-base"
                    disabled={form.processing}
                >
                    {form.processing && <Spinner />}
                    Guardar contraseña
                </Button>

                <Link
                    href="/logout"
                    method="post"
                    as="button"
                    className="mx-auto min-h-11 px-4 text-sm text-muted-foreground underline underline-offset-4"
                >
                    Salir
                </Link>
            </form>
        </>
    );
}

CambiarClave.layout = { titulo: 'Cambiar contraseña' };
