import { Head, useForm, usePage } from '@inertiajs/react';
import Logo from '../../components/Logo';
import { Button } from '../../components/ui';

export default function PlatformLogin() {
    const { platform } = usePage().props;
    const form = useForm({ email: '', password: '', remember: false });
    return (
        <main className="min-h-dvh flex flex-col px-6 sm:px-10 py-8">
            <Head title="Panel de la plataforma" />
            <Logo name={platform} className="[--logo-eye:rgb(var(--canvas))]" />
            <div className="flex-1 grid place-items-center py-10">
                <form onSubmit={(e) => { e.preventDefault(); form.post('/admin/login', { onFinish: () => form.reset('password') }); }} className="w-full max-w-sm">
                    <h1 className="text-3xl font-extrabold tracking-tight">Panel de {platform}</h1>
                    <p className="text-muted mt-1.5 mb-8">Empresas, consumo de IA y estado de cada cuenta.</p>
                    {form.errors.email && <div className="mb-5 rounded-panel border px-4 py-3 text-sm bg-danger-soft border-danger/30 text-danger" role="alert">{form.errors.email}</div>}
                    <div className="space-y-5">
                        <div>
                            <label className="label" htmlFor="email">Correo</label>
                            <input id="email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} required autoFocus autoComplete="username" className="w-full py-3!" />
                        </div>
                        <div>
                            <label className="label" htmlFor="password">Contraseña</label>
                            <input id="password" type="password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} required autoComplete="current-password" className="w-full py-3!" />
                        </div>
                        <Button type="submit" loading={form.processing} className="w-full py-3! text-base">Ingresar</Button>
                    </div>
                </form>
            </div>
        </main>
    );
}
PlatformLogin.layout = null;
