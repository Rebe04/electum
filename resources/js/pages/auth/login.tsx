import { Form, Head } from '@inertiajs/react';
import AvisoFormulario from '@/components/aviso-formulario';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useErrorDeRed } from '@/hooks/use-error-de-red';

type Props = { mensaje: string | null };

// RF-AUT-01 · doc 06 §5.1 (app.js:170).
export default function Login({ mensaje }: Props) {
    const errorDeRed = useErrorDeRed();

    return (
        <>
            <Head title="Ingresar" />

            <Form action="/login" method="post" className="grid gap-5">
                {({ processing, errors }) => {
                    const error = errorDeRed ?? errors.error ?? mensaje;

                    return (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="usuario">Usuario</Label>
                                <Input
                                    id="usuario"
                                    name="usuario"
                                    required
                                    autoFocus
                                    autoComplete="username"
                                    autoCapitalize="none"
                                    autoCorrect="off"
                                    spellCheck={false}
                                    className="h-12 text-base md:text-base"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="clave">Contraseña</Label>
                                <PasswordInput
                                    id="clave"
                                    name="clave"
                                    required
                                    autoComplete="current-password"
                                    className="h-12 text-base md:text-base"
                                />
                            </div>

                            {error && (
                                <AvisoFormulario tipo="error">
                                    {error}
                                </AvisoFormulario>
                            )}

                            <Button
                                type="submit"
                                className="h-12 w-full text-base"
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                Ingresar
                            </Button>
                        </>
                    );
                }}
            </Form>
        </>
    );
}
