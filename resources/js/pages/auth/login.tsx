import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';

// RF-AUT-01 · doc 06 §5.1. Sin conexión y sesión terminada: avisos globales (lib/avisos.ts).
export default function Login() {
    return (
        <>
            <Head title="Ingresar" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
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
                                aria-invalid={errors.usuario ? true : undefined}
                                aria-describedby={
                                    errors.usuario ? 'usuario-error' : undefined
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

                        <Button
                            type="submit"
                            className="h-12 w-full text-base"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Ingresar
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}
