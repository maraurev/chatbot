import { Head, useForm, usePage } from '@inertiajs/react';
import Icon from '../../components/Icon';
import { Button } from '../../components/ui';
import { route } from '../../lib/route';

const WAVE = [8, 14, 20, 11, 18, 24, 15, 9, 17, 22, 12, 7, 16, 21, 10, 14, 19, 8];

export default function Login() {
    const { company } = usePage().props;
    const form = useForm({ email: '', password: '', remember: false });
    const submit = (e) => {
        e.preventDefault();
        form.post(route('login'), { onFinish: () => form.reset('password') });
    };
    const logo = <div className="w-10 h-10 rounded-control bg-brand text-brand-ink grid place-items-center font-extrabold">{company.slice(0, 2).toUpperCase()}</div>;

    return (
        <div className="min-h-dvh grid lg:grid-cols-[1.1fr_1fr]">
            <Head title="Ingresar" />
            {/* Lo que hace el sistema, contado con una conversación real */}
            <section className="hidden lg:flex flex-col justify-between bg-chat p-12 xl:p-16 border-r border-line" aria-hidden="true">
                <div className="flex items-center gap-3">{logo}<div className="font-bold text-lg">{company}</div></div>

                <div className="max-w-md w-full space-y-3 text-[15px]">
                    <div className="demo-step flex" style={{ animationDelay: '.15s' }}>
                        <div className="bg-chat-in rounded-2xl rounded-tl-sm px-4 py-3 shadow-sm flex items-center gap-3">
                            <span className="w-8 h-8 rounded-full bg-brand text-brand-ink grid place-items-center"><Icon name="play" className="w-3.5 h-3.5" /></span>
                            <span className="wave text-brand flex items-center h-6">{WAVE.map((h, i) => <span key={i} style={{ height: h }} />)}</span>
                            <span className="text-xs text-muted tabular-nums">0:07</span>
                        </div>
                    </div>
                    <div className="demo-step text-xs text-muted italic pl-2" style={{ animationDelay: '.7s' }}>
                        “Necesito una excavadora para una obra en San Sebastián, desde el lunes”
                    </div>
                    <div className="demo-step flex justify-end" style={{ animationDelay: '1.3s' }}>
                        <div className="bg-chat-out rounded-2xl rounded-tr-sm px-4 py-3 shadow-sm max-w-[85%]">
                            ¡Claro! La <strong>CAT 320</strong> está disponible desde el lunes a S/ 1,800 por día con operador. ¿Por cuántos días la necesitas?
                        </div>
                    </div>
                    <div className="demo-step pt-3" style={{ animationDelay: '2s' }}>
                        <div className="bg-surface border border-line rounded-panel p-4 is-pool">
                            <div className="flex items-center justify-between mb-2">
                                <span className="font-semibold">Juan Quispe</span>
                                <span className="rounded-full px-2.5 py-0.5 text-xs font-medium bg-pool-soft text-pool">En la bolsa</span>
                            </div>
                            <dl className="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                                <dt className="text-muted">Equipo</dt><dd>Excavadora CAT 320</dd>
                                <dt className="text-muted">Obra</dt><dd>San Sebastián</dd>
                                <dt className="text-muted">Inicio</dt><dd>Lunes</dd>
                            </dl>
                        </div>
                    </div>
                </div>

                <p className="text-sm text-muted max-w-sm">El bot atiende, entiende notas de voz y deja cada cliente listo para que tu equipo cierre la venta.</p>
            </section>

            <main className="flex items-center justify-center p-6 sm:p-10">
                <form onSubmit={submit} className="w-full max-w-sm space-y-5">
                    <div className="lg:hidden flex items-center gap-3 mb-2">{logo}<div className="font-bold text-lg">{company}</div></div>
                    <div>
                        <h1 className="text-3xl font-extrabold">Ingresa al panel</h1>
                        <p className="text-muted mt-1">Leads, conversaciones y configuración del bot.</p>
                    </div>

                    {form.errors.email && <div className="rounded-panel border px-4 py-3 text-sm bg-danger-soft border-danger/30 text-danger" role="alert">{form.errors.email}</div>}

                    <div>
                        <label className="label" htmlFor="email">Correo</label>
                        <input id="email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} required autoFocus autoComplete="username" className="w-full px-3.5! py-2.5!" />
                    </div>
                    <div>
                        <label className="label" htmlFor="password">Contraseña</label>
                        <input id="password" type="password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} required autoComplete="current-password" className="w-full px-3.5! py-2.5!" />
                    </div>
                    <label className="flex items-center gap-2 text-sm text-muted">
                        <input type="checkbox" checked={form.data.remember} onChange={(e) => form.setData('remember', e.target.checked)} /> Mantener la sesión iniciada
                    </label>
                    <Button type="submit" loading={form.processing} className="w-full py-2.5 text-base">Ingresar</Button>
                </form>
            </main>
        </div>
    );
}
Login.layout = null;
