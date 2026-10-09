import { Form, Head, Link } from '@inertiajs/react';
import AvisoFormulario from '@/components/aviso-formulario';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useErrorDeRed } from '@/hooks/use-error-de-red';
import { logout } from '@/routes';
import { update } from '@/routes/clave';

// RF-AUT-04/05 · doc 06 §5.2. La confirmación la valida el servidor (`confirmed`).
export default function CambiarClave() {
    const errorDeRed = useErrorDeRed();

    return (
        <>
            <Head title="Cambiar contraseña" />

            <Form
                {...update.form()}
                resetOnError
                resetOnSuccess
                className="grid gap-5"
            >
                {({ processing, errors }) => {
                    // errors.error: errores generales sin campo (p. ej. CSRF) hasta la Tarea 10.
                    const aviso = errorDeRed ?? errors.error;

                    return (
                        <>
                            <AvisoFormulario tipo="info">
                                Por seguridad, cree una contraseña personal
                                antes de continuar.
                            </AvisoFormulario>

                            <div className="grid gap-2">
                                <Label htmlFor="current_password">
                                    Contraseña temporal
                                </Label>
                                <PasswordInput
                                    id="current_password"
                                    name="current_password"
                                    autoFocus
                                    required
                                    autoComplete="current-password"
                                    aria-invalid={
                                        errors.current_password
                                            ? true
                                            : undefined
                                    }
                                    aria-describedby={
                                        errors.current_password
                                            ? 'current_password-error'
                                            : undefined
                                    }
                                    className="h-12 text-base md:text-base"
                                />
                                <InputError
                                    id="current_password-error"
                                    role="alert"
                                    message={errors.current_password}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">
                                    Nueva contraseña
                                </Label>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    minLength={8}
                                    maxLength={200}
                                    autoComplete="new-password"
                                    aria-invalid={
                                        errors.password ? true : undefined
                                    }
                                    aria-describedby={
                                        errors.password
                                            ? 'nota-password password-error'
                                            : 'nota-password'
                                    }
                                    className="h-12 text-base md:text-base"
                                />
                                <p
                                    id="nota-password"
                                    className="text-sm text-muted-foreground"
                                >
                                    Mínimo 8 caracteres, con letras y números.
                                </p>
                                <InputError
                                    id="password-error"
                                    role="alert"
                                    message={errors.password}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Repita la nueva contraseña
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    required
                                    autoComplete="new-password"
                                    aria-invalid={
                                        errors.password_confirmation
                                            ? true
                                            : undefined
                                    }
                                    aria-describedby={
                                        errors.password_confirmation
                                            ? 'password_confirmation-error'
                                            : undefined
                                    }
                                    className="h-12 text-base md:text-base"
                                />
                                <InputError
                                    id="password_confirmation-error"
                                    role="alert"
                                    message={errors.password_confirmation}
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
                                Guardar contraseña
                            </Button>

                            <Link
                                href={logout()}
                                as="button"
                                className="mx-auto min-h-11 px-4 text-sm text-muted-foreground underline underline-offset-4"
                            >
                                Salir
                            </Link>
                        </>
                    );
                }}
            </Form>
        </>
    );
}

CambiarClave.layout = { titulo: 'Cambiar contraseña' };
