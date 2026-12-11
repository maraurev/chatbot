import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Icon from '../../components/Icon';
import Logo from '../../components/Logo';
import { Button } from '../../components/ui';
import { route } from '../../lib/route';

/** Segundo paso del ingreso: el código de 6 dígitos de la app de autenticación. */
export default function TwoFactor() {
    const { platform } = usePage().props;
    const [recovery, setRecovery] = useState(false);
    const form = useForm({ code: '' });
    const submit = (e) => {
        e.preventDefault();
        form.post(route('two-factor.challenge'), { onError: () => form.reset('code') });
    };
    const onCode = (v) => {
        const clean = recovery ? v.toUpperCase().slice(0, 11) : v.replace(/\D/g, '').slice(0, 6);
        form.setData('code', clean);
    };

    return (
        <main className="min-h-dvh flex flex-col px-6 sm:px-10 py-8">
            <Head title="Verificación" />
            <Logo name={platform} className="[--logo-eye:rgb(var(--canvas))]" />
            <div className="flex-1 flex items-center justify-center py-10">
                <form onSubmit={submit} className="w-full max-w-sm">
                    <div className="w-12 h-12 rounded-panel bg-brand-soft text-brand grid place-items-center mb-6"><Icon name="phone" className="w-6 h-6" /></div>
                    <h1 className="text-3xl font-extrabold tracking-tight">Verifica que eres tú</h1>
                    <p className="text-muted mt-1.5 mb-8">
                        {recovery ? 'Escribe uno de los códigos de recuperación que guardaste. Cada uno sirve una sola vez.' : 'Abre tu app de autenticación y escribe el código de 6 dígitos de tu cuenta.'}
                    </p>

                    <label className="label" htmlFor="code">{recovery ? 'Código de recuperación' : 'Código'}</label>
                    <input id="code" value={form.data.code} onChange={(e) => onCode(e.target.value)} autoFocus required
                           inputMode={recovery ? 'text' : 'numeric'} autoComplete="one-time-code" placeholder={recovery ? 'XXXXX-XXXXX' : '000000'}
                           className={`w-full py-3! text-center ${recovery ? 'text-lg! tracking-[0.15em]' : 'text-2xl! tracking-[0.5em] tabular-nums'} font-semibold ${form.errors.code ? 'border-danger!' : ''}`} />
                    {form.errors.code && <p className="text-sm text-danger mt-2" role="alert">{form.errors.code}</p>}

                    <Button type="submit" loading={form.processing} disabled={!recovery && form.data.code.length !== 6} className="w-full py-3! text-base mt-5">Verificar e ingresar</Button>

                    <div className="mt-6 flex flex-col gap-2 text-sm">
                        <button type="button" className="link text-left" onClick={() => { setRecovery(!recovery); form.reset(); form.clearErrors(); }}>
                            {recovery ? 'Usar el código de la app' : '¿No tienes tu celular? Usa un código de recuperación'}
                        </button>
                        <Link href={route('login')} className="text-muted hover:text-ink">Volver al inicio de sesión</Link>
                    </div>
                    <p className="text-xs text-muted mt-6">Si perdiste el celular y los códigos, pídele al administrador de tu empresa que quite tu doble factor.</p>
                </form>
            </div>
        </main>
    );
}
TwoFactor.layout = null;
