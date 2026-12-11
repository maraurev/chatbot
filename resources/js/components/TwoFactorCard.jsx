import { router, useForm } from '@inertiajs/react';
import QRCode from 'qrcode';
import { useEffect, useState } from 'react';
import Icon from './Icon';
import { toast } from './Toasts';
import { Button, Card, Chip, Input, Modal } from './ui';
import { route } from '../lib/route';

/** Activar, desactivar y renovar códigos del doble factor desde "Mi perfil". */
export default function TwoFactorCard({ twoFactor, recoveryCodes }) {
    const [qr, setQr] = useState(null);
    const [confirmAction, setConfirmAction] = useState(null); // 'disable' | 'codes'
    const confirm = useForm({ code: '' });
    const pass = useForm({ password: '' });

    useEffect(() => {
        if (twoFactor.pending) QRCode.toDataURL(twoFactor.pending.uri, { margin: 1, width: 220 }).then(setQr);
        else setQr(null);
    }, [twoFactor.pending?.uri]);

    const sendPass = () => pass[confirmAction === 'disable' ? 'delete' : 'post'](
        route(confirmAction === 'disable' ? 'two-factor.disable' : 'two-factor.codes'),
        { errorBag: 'twoFactor', preserveScroll: true, onSuccess: () => { setConfirmAction(null); pass.reset(); } },
    );

    return (
        <Card className="p-6 lg:col-span-2">
            <div className="flex flex-wrap items-start gap-3 mb-4">
                <div className="flex-1 min-w-[220px]">
                    <div className="font-semibold flex items-center gap-2">
                        Doble factor
                        {twoFactor.enabled ? <Chip tone="brand"><Icon name="check" className="w-3 h-3" />Activado</Chip> : <Chip>Desactivado</Chip>}
                    </div>
                    <p className="text-sm text-muted mt-1 max-w-2xl">
                        Además de la contraseña, al ingresar se te pedirá un código de 6 dígitos de una app en tu celular
                        (Google Authenticator, Microsoft Authenticator, Authy…). Si alguien roba tu contraseña, no podrá entrar.
                    </p>
                </div>
                {!twoFactor.enabled && !twoFactor.pending && (
                    <Button onClick={() => router.post(route('two-factor.start'), {}, { preserveScroll: true })}>Activar doble factor</Button>
                )}
            </div>

            {recoveryCodes && <RecoveryCodes codes={recoveryCodes} />}

            {twoFactor.pending && (
                <div className="grid md:grid-cols-[auto_1fr] gap-6 items-start border-t border-line pt-5">
                    <div className="bg-white p-2 rounded-panel border border-line w-fit">
                        {qr ? <img src={qr} alt="Código QR para la app de autenticación" className="w-[200px] h-[200px]" /> : <div className="w-[200px] h-[200px]" />}
                    </div>
                    <div className="space-y-4 text-sm max-w-md">
                        <ol className="list-decimal pl-5 space-y-1.5">
                            <li>Abre tu app de autenticación y toca <strong>Agregar cuenta</strong> o <strong>+</strong>.</li>
                            <li>Escanea este código QR. Si no puedes, escribe esta clave: <code className="block mt-1 bg-raised border border-line rounded px-2 py-1 font-mono text-xs select-all">{twoFactor.pending.secret}</code></li>
                            <li>Escribe aquí el código de 6 dígitos que aparece en la app.</li>
                        </ol>
                        <form onSubmit={(e) => { e.preventDefault(); confirm.post(route('two-factor.confirm'), { preserveScroll: true, onSuccess: () => confirm.reset() }); }} className="flex flex-wrap items-start gap-2">
                            <Input form={confirm} name="code" inputMode="numeric" autoComplete="one-time-code" placeholder="000000" maxLength={7} aria-label="Código de la app"
                                   inputClassName="w-40! text-center text-lg! tracking-[0.3em] tabular-nums" className="flex-none" />
                            <Button type="submit" loading={confirm.processing}>Confirmar y activar</Button>
                            <Button variant="ghost" onClick={() => router.delete(route('two-factor.cancel'), { preserveScroll: true })}>Cancelar</Button>
                        </form>
                    </div>
                </div>
            )}

            {twoFactor.enabled && (
                <div className="border-t border-line pt-4 flex flex-wrap items-center gap-x-6 gap-y-3 text-sm">
                    <span className="text-muted">Activo desde el {twoFactor.since}. Te quedan <strong className="text-ink">{twoFactor.codesLeft}</strong> códigos de recuperación.</span>
                    <span className="flex-1" />
                    <Button variant="quiet" size="sm" onClick={() => setConfirmAction('codes')}>Generar códigos nuevos</Button>
                    <Button variant="ghost" size="sm" className="text-danger!" onClick={() => setConfirmAction('disable')}>Desactivar</Button>
                </div>
            )}

            <Modal open={!!confirmAction} onClose={() => { setConfirmAction(null); pass.reset(); pass.clearErrors(); }} size="sm"
                   title={confirmAction === 'disable' ? 'Desactivar doble factor' : 'Códigos de recuperación nuevos'}
                   footer={<><Button variant="quiet" onClick={() => setConfirmAction(null)}>Cancelar</Button>
                       <Button variant={confirmAction === 'disable' ? 'danger' : 'primary'} loading={pass.processing} onClick={sendPass}>{confirmAction === 'disable' ? 'Desactivar' : 'Generar'}</Button></>}>
                <form onSubmit={(e) => { e.preventDefault(); sendPass(); }} className="space-y-3 text-sm">
                    <p>{confirmAction === 'disable' ? 'Tu cuenta quedará protegida solo con la contraseña.' : 'Los códigos anteriores dejarán de servir.'} Confirma con tu contraseña.</p>
                    <Input form={pass} name="password" type="password" autoComplete="current-password" label="Contraseña" required />
                </form>
            </Modal>
        </Card>
    );
}

function RecoveryCodes({ codes }) {
    const text = codes.join('\n');
    return (
        <div className="rounded-panel border border-pool/40 bg-pool-soft p-4 mb-5">
            <div className="font-semibold mb-1">Guarda estos códigos de recuperación</div>
            <p className="text-sm text-muted mb-3">Si pierdes el celular, cada código te deja ingresar una vez. No volverán a mostrarse: cópialos o descárgalos ahora.</p>
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 font-mono text-sm mb-3">
                {codes.map((c) => <span key={c} className="bg-surface border border-line rounded px-2 py-1 text-center">{c}</span>)}
            </div>
            <div className="flex gap-2">
                <Button variant="quiet" size="sm" onClick={() => { navigator.clipboard?.writeText(text); toast('Códigos copiados'); }}><Icon name="copy" className="w-4 h-4" />Copiar</Button>
                <a className="inline-flex items-center gap-2 rounded-control font-semibold px-3 py-1.5 text-xs bg-surface border border-line hover:bg-raised"
                   href={`data:text/plain;charset=utf-8,${encodeURIComponent('Códigos de recuperación de AndeanBot\n\n' + text)}`} download="codigos-recuperacion-andeanbot.txt">
                    <Icon name="download" className="w-4 h-4" />Descargar
                </a>
            </div>
        </div>
    );
}
