import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

// Fase 0: solo la pantalla. El ingreso (SesionController@store, RF-AUT-01) llega en la Fase 2.
export default function Login() {
    return (
        <>
            <Head title="Ingresar" />

            <Form
                action="/login"
                method="post"
                resetOnSuccess={['clave']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <div className="grid gap-6">
                        <div className="grid gap-2">
                            <Label htmlFor="usuario">Usuario</Label>
                            <Input
                                id="usuario"
                                name="usuario"
                                required
                                autoFocus
                                autoComplete="username"
                                autoCapitalize="none"
                            />
                            <InputError message={errors.usuario} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="clave">Contraseña</Label>
                            <PasswordInput
                                id="clave"
                                name="clave"
                                required
                                autoComplete="current-password"
                            />
                            <InputError message={errors.clave} />
                        </div>

                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Ingresar
                        </Button>
                    </div>
                )}
            </Form>
        </>
    );
}

Login.layout = {
    title: 'Referenciados',
};
