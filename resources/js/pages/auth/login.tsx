import { Form, Head } from '@inertiajs/react';
import AvisoFormulario from '@/components/aviso-formulario';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useErrorDeRed } from '@/hooks/use-error-de-red';
import { store } from '@/routes/login';

type Props = { mensaje: string | null };

// RF-AUT-01 · doc 06 §5.1.
export default function Login({ mensaje }: Props) {
    const errorDeRed = useErrorDeRed();

    return (
        <>
            <Head title="Ingresar" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="grid gap-5"
            >
                {({ processing, errors }) => {
                    // errors.error: errores generales sin campo (p. ej. CSRF) hasta la Tarea 10.
                    const aviso = errorDeRed ?? errors.error ?? mensaje;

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
                                    aria-invalid={
                                        errors.usuario ? true : undefined
                                    }
                                    aria-describedby={
                                        errors.usuario
                                            ? 'usuario-error'
                                            : undefined
                                    }
                                    className="h-12 text-base md:text-base"
                                />
                                <InputError
                                    id="usuario-error"
                                    role="alert"
                                    message={errors.usuario}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">Contraseña</Label>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    autoComplete="current-password"
                                    aria-invalid={
                                        errors.password ? true : undefined
                                    }
                                    aria-describedby={
                                        errors.password
                                            ? 'password-error'
                                            : undefined
                                    }
                                    className="h-12 text-base md:text-base"
                                />
                                <InputError
                                    id="password-error"
                                    role="alert"
                                    message={errors.password}
                                />
                            </div>

                            {aviso && (
                                <AvisoFormulario tipo="error">
                                    {aviso}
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
