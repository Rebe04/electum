import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { olvidarPaginas } from '@/lib/paginas-sin-senal';
import { logout } from '@/routes';
import { update } from '@/routes/clave';

// RF-AUT-04/05 · doc 06 §5.2. La confirmación la valida el servidor (`confirmed`) y su error sale en `password`.
export default function CambiarClave() {
    return (
        <>
            <Head title="Cambiar contraseña" />

            <Form
                {...update.form()}
                resetOnError
                resetOnSuccess
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <Alert role="status">
                            <AlertDescription>
                                Por seguridad, cree una contraseña personal
                                antes de continuar.
                            </AlertDescription>
                        </Alert>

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
                                    errors.current_password ? true : undefined
                                }
                                aria-describedby={
                                    errors.current_password
                                        ? 'current_password-error'
                                        : undefined
                                }
                            />
                            <InputError
                                id="current_password-error"
                                role="alert"
                                message={errors.current_password}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">Nueva contraseña</Label>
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
                            />
                        </div>

                        <Button type="submit" size="lg" disabled={processing}>
                            {processing && <Spinner />}
                            Guardar contraseña
                        </Button>

                        <Link
                            href={logout()}
                            onSuccess={() => void olvidarPaginas()}
                            as="button"
                            className="mx-auto min-h-11 px-4 text-sm text-muted-foreground underline underline-offset-4"
                        >
                            Salir
                        </Link>
                    </>
                )}
            </Form>
        </>
    );
}

CambiarClave.layout = { titulo: 'Cambiar contraseña' };
