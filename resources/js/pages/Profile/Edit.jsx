import { Head, useForm, usePage } from '@inertiajs/react';
import TwoFactorCard from '../../components/TwoFactorCard';
import { Button, Card, Input, Page } from '../../components/ui';
import { route } from '../../lib/route';

export default function Edit({ user, twoFactor, recoveryCodes }) {
    const { auth } = usePage().props;
    const profile = useForm({ name: user.name, email: user.email, current_password: '' });
    const pass = useForm({ current_password: '', password: '', password_confirmation: '' });

    return (
        <Page title="Mi perfil">
            <Head title="Mi perfil" />
            <div className="grid lg:grid-cols-2 gap-6 max-w-5xl">
                <Card className="p-6 h-fit">
                    <form onSubmit={(e) => { e.preventDefault(); profile.put(route('profile.update'), { preserveScroll: true, onSuccess: () => profile.reset('current_password') }); }} className="space-y-4">
                        <div className="flex items-center gap-3 mb-2">
                            <span className="w-12 h-12 rounded-full bg-brand text-brand-ink grid place-items-center text-lg font-bold">{auth.name.slice(0, 1).toUpperCase()}</span>
                            <div>
                                <div className="font-semibold">Datos de acceso</div>
                                <div className="text-xs text-muted">{auth.roleLabel}</div>
                            </div>
                        </div>
                        <Input form={profile} name="name" label="Nombre" required />
                        <Input form={profile} name="email" type="email" label="Correo (con este ingresas)" required />
                        {profile.data.email !== user.email && (
                            <Input form={profile} name="current_password" type="password" autoComplete="current-password" label="Contraseña actual" hint="Por seguridad, para cambiar el correo confirma tu contraseña." />
                        )}
                        <Button type="submit" loading={profile.processing}>Guardar cambios</Button>
                    </form>
                </Card>

                <Card className="p-6 h-fit">
                    <form onSubmit={(e) => { e.preventDefault(); pass.put(route('profile.password'), { errorBag: 'password', preserveScroll: true, onSuccess: () => pass.reset() }); }} className="space-y-4">
                        <div className="font-semibold mb-2">Cambiar contraseña</div>
                        <Input form={pass} name="current_password" type="password" autoComplete="current-password" label="Contraseña actual" required />
                        <Input form={pass} name="password" type="password" minLength={8} autoComplete="new-password" label="Nueva contraseña" required />
                        <Input form={pass} name="password_confirmation" type="password" autoComplete="new-password" label="Repetir nueva contraseña" required />
                        <Button type="submit" variant="dark" loading={pass.processing}>Actualizar contraseña</Button>
                    </form>
                </Card>

                <TwoFactorCard twoFactor={twoFactor} recoveryCodes={recoveryCodes} />
            </div>
        </Page>
    );
}
