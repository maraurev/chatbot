import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Icon from '../../components/Icon';
import Logo, { LogoMark } from '../../components/Logo';
import { Button, cx } from '../../components/ui';
import { route } from '../../lib/route';

/** Tres rubros distintos: el mismo asistente sirve a cualquier negocio. */
const SCENES = [
    {
        rubro: 'Maquinaria',
        voice: '0:06',
        ask: '¿Tienen excavadora para el lunes en San Sebastián?',
        reply: 'Sí, la CAT 320 está libre desde el lunes: S/ 1,800 por día con operador. ¿Cuántos días la necesitas?',
        lead: 'Rosa Huamán',
        data: [['Equipo', 'Excavadora CAT 320'], ['Inicio', 'Lunes'], ['Obra', 'San Sebastián']],
    },
    {
        rubro: 'Turismo',
        ask: 'Somos 4 y queremos ir a Machu Picchu en marzo',
        reply: 'Te recomiendo el tour de 2 días con tren incluido: US$ 390 por persona. ¿Qué fecha de marzo prefieren?',
        lead: 'Lucas Martín',
        data: [['Tour', 'Machu Picchu 2 días'], ['Personas', '4'], ['Mes', 'Marzo']],
    },
    {
        rubro: 'Tienda',
        ask: 'Busco una laptop para diseño, hasta 4 mil soles',
        reply: 'Tengo una de 16" con tarjeta de video dedicada a S/ 3,899 y te la enviamos hoy. ¿Te paso la ficha técnica?',
        file: 'Ficha técnica.pdf',
        lead: 'Diego Ccori',
        data: [['Producto', 'Laptop para diseño'], ['Presupuesto', 'S/ 4,000'], ['Entrega', 'Hoy']],
    },
];
const WAVE = [7, 12, 18, 10, 16, 22, 13, 8, 15, 20, 11, 6, 14, 19, 9];
const SCENE_MS = 7000;

/** Curvas de nivel: un guiño discreto a los Andes. */
function Contours() {
    return (
        <svg className="absolute inset-0 w-full h-full" viewBox="0 0 800 900" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
            <g fill="none" stroke="currentColor" strokeWidth="1.2">
                {[0, 1, 2, 3, 4, 5, 6, 7, 8].map((i) => (
                    <path key={i} d={`M-50 ${720 - i * 38} C 120 ${640 - i * 46}, 210 ${520 - i * 30}, 330 ${560 - i * 44} S 520 ${380 - i * 40}, 610 ${430 - i * 36} S 760 ${560 - i * 30}, 860 ${470 - i * 42}`} opacity={0.5 - i * 0.04} />
                ))}
            </g>
        </svg>
    );
}

function Demo() {
    const [i, setI] = useState(0);
    const [auto, setAuto] = useState(true);

    useEffect(() => {
        if (!auto || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const t = setInterval(() => setI((x) => (x + 1) % SCENES.length), SCENE_MS);
        return () => clearInterval(t);
    }, [auto]);

    const s = SCENES[i];
    return (
        <div className="w-full max-w-[440px]">
            <div className="flex gap-1.5 mb-5" role="tablist" aria-label="Ejemplos por rubro">
                {SCENES.map((x, j) => (
                    <button key={x.rubro} type="button" role="tab" aria-selected={i === j} onClick={() => { setI(j); setAuto(false); }}
                            className={cx('relative overflow-hidden rounded-full px-3 py-1 text-xs font-medium transition-colors', i === j ? 'bg-white text-[#0b2e24]' : 'bg-white/10 text-white/70 hover:bg-white/15')}>
                        {x.rubro}
                        {i === j && auto && <span key={i} className="login-progress absolute left-0 bottom-0 h-0.5 bg-[#e9b23a]" style={{ animationDuration: `${SCENE_MS}ms` }} />}
                    </button>
                ))}
            </div>

            <div key={i} className="space-y-2.5 text-[15px]" aria-live="polite">
                <div className="demo-step flex" style={{ animationDelay: '.1s' }}>
                    <div className="bg-white text-[#16211c] rounded-2xl rounded-tl-sm px-4 py-2.5 shadow-sm max-w-[88%]">
                        {s.voice ? (
                            <>
                                <span className="flex items-center gap-3">
                                    <span className="w-7 h-7 rounded-full bg-[#11694f] text-white grid place-items-center shrink-0"><Icon name="play" className="w-3 h-3" /></span>
                                    <span className="wave text-[#11694f] flex items-center h-6">{WAVE.map((h, k) => <span key={k} style={{ height: h }} />)}</span>
                                    <span className="text-xs text-[#5c6b64] tabular-nums">{s.voice}</span>
                                </span>
                                <span className="block mt-1.5 text-xs text-[#5c6b64] italic">“{s.ask}”</span>
                            </>
                        ) : s.ask}
                    </div>
                </div>
                <div className="demo-step flex justify-end" style={{ animationDelay: '.9s' }}>
                    <div className="bg-[#dcf6e4] text-[#16211c] rounded-2xl rounded-tr-sm px-4 py-2.5 shadow-sm max-w-[88%]">
                        {s.reply}
                        {s.file && (
                            <span className="mt-2 flex items-center gap-2 rounded-lg bg-white/70 border border-black/5 px-2.5 py-1.5 text-sm">
                                <span className="w-7 h-7 rounded-md bg-[#e2f1ea] text-[#11694f] grid place-items-center text-[9px] font-bold">PDF</span>{s.file}
                            </span>
                        )}
                    </div>
                </div>
                <div className="demo-step pt-3" style={{ animationDelay: '1.8s' }}>
                    <div className="rounded-2xl bg-[#0b2e24]/70 backdrop-blur border border-white/10 p-4 text-white shadow-[inset_3px_0_0_#e9b23a]">
                        <div className="flex items-center justify-between gap-3 mb-3">
                            <span className="font-semibold">{s.lead}</span>
                            <span className="rounded-full px-2.5 py-0.5 text-xs font-medium bg-[#e9b23a]/15 text-[#f3c867]">Nuevo lead</span>
                        </div>
                        <dl className="grid grid-cols-[auto_1fr] gap-x-5 gap-y-1 text-sm">
                            {s.data.map(([k, v]) => <div key={k} className="contents"><dt className="text-white/55">{k}</dt><dd>{v}</dd></div>)}
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    );
}

export default function Login() {
    const { company, platform } = usePage().props;
    const [show, setShow] = useState(false);
    const form = useForm({ email: '', password: '', remember: false });
    const submit = (e) => {
        e.preventDefault();
        form.post(route('login'), { onFinish: () => form.reset('password') });
    };
    const hasCompany = company && company !== 'Mi empresa';

    return (
        <div className="min-h-dvh grid lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
            <Head title="Ingresar" />

            <section className="relative hidden lg:flex flex-col justify-between overflow-hidden bg-[#0e3b2e] text-white p-12 xl:p-16 [--logo-eye:#0e3b2e]">
                <div className="absolute inset-0 text-[#2c7a60] pointer-events-none"><Contours /></div>
                <Logo name={platform} markClassName="w-9 h-9 text-white" className="relative" />

                <div className="relative max-w-xl">
                    <h2 className="text-4xl xl:text-[2.75rem] font-extrabold leading-[1.08] tracking-tight mb-4 text-balance">
                        Tu WhatsApp atiende, cotiza y registra a cada cliente.
                    </h2>
                    <p className="text-white/70 text-lg max-w-md mb-10">Responde al instante con tu catálogo, entiende notas de voz y deja cada lead listo para que tu equipo cierre la venta.</p>
                    <Demo />
                </div>

                <p className="relative text-sm text-white/50">Una cuenta, varias líneas de WhatsApp y todo tu equipo.</p>
            </section>

            <main className="flex flex-col px-6 sm:px-10 py-8">
                <div className="lg:hidden"><Logo name={platform} /></div>

                <div className="flex-1 flex items-center justify-center py-10">
                    <form onSubmit={submit} className="w-full max-w-sm">
                        <LogoMark className="hidden lg:block w-11 h-11 text-brand mb-8 [--logo-eye:rgb(var(--canvas))]" />
                        <h1 className="text-3xl font-extrabold tracking-tight">Ingresa a tu panel</h1>
                        <p className="text-muted mt-1.5 mb-8">
                            {hasCompany ? <>Atención por WhatsApp de <span className="text-ink font-medium">{company}</span>.</> : 'Leads, conversaciones y configuración de tu asistente.'}
                        </p>

                        {form.errors.email && (
                            <div className="mb-5 flex gap-2.5 rounded-panel border px-4 py-3 text-sm bg-danger-soft border-danger/30 text-danger" role="alert">
                                <Icon name="alert" className="w-5 h-5 shrink-0" />{form.errors.email}
                            </div>
                        )}

                        <div className="space-y-5">
                            <div>
                                <label className="label" htmlFor="email">Correo</label>
                                <input id="email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} required autoFocus autoComplete="username"
                                       placeholder="tu@empresa.com" className="w-full px-3.5! py-3!" />
                            </div>
                            <div>
                                <label className="label" htmlFor="password">Contraseña</label>
                                <div className="relative">
                                    <input id="password" type={show ? 'text' : 'password'} value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} required autoComplete="current-password"
                                           className="w-full px-3.5! py-3! pr-11!" />
                                    <button type="button" onClick={() => setShow(!show)} className="absolute right-1.5 top-1/2 -translate-y-1/2 p-2 rounded-control text-muted hover:text-ink"
                                            aria-label={show ? 'Ocultar contraseña' : 'Mostrar contraseña'} aria-pressed={show}>
                                        <Icon name={show ? 'eye-off' : 'eye'} className="w-[18px] h-[18px]" />
                                    </button>
                                </div>
                            </div>
                            <label className="flex items-center gap-2.5 text-sm text-muted">
                                <input type="checkbox" checked={form.data.remember} onChange={(e) => form.setData('remember', e.target.checked)} /> Mantener la sesión iniciada
                            </label>
                            <Button type="submit" loading={form.processing} className="w-full py-3! text-base">Ingresar</Button>
                        </div>
                        <p className="text-xs text-muted mt-6">¿Olvidaste tu contraseña? Pídele al administrador de tu empresa que la restablezca.</p>
                    </form>
                </div>

                <footer className="flex flex-wrap justify-between gap-2 text-xs text-muted">
                    <span>© {new Date().getFullYear()} {platform}</span>
                    <Link href={route('privacy')} className="hover:text-ink">Política de privacidad</Link>
                </footer>
            </main>
        </div>
    );
}
Login.layout = null;
