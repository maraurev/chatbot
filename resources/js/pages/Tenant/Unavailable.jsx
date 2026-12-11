import { Head } from '@inertiajs/react';
import Logo from '../../components/Logo';

/** Subdominio sin empresa, o empresa suspendida. */
export default function Unavailable({ platform, suspended, home }) {
    return (
        <main className="min-h-dvh flex flex-col px-6 sm:px-10 py-8">
            <Head title={suspended ? 'Cuenta suspendida' : 'No encontrado'} />
            <Logo name={platform} className="[--logo-eye:rgb(var(--canvas))]" />
            <div className="flex-1 grid place-items-center">
                <div className="max-w-md text-center">
                    <h1 className="text-3xl font-extrabold tracking-tight">{suspended ? 'Esta cuenta está suspendida' : 'Esta dirección no existe'}</h1>
                    <p className="text-muted mt-3">
                        {suspended
                            ? 'El panel y el asistente de esta empresa están pausados. Si eres el responsable, comunícate con AndeanBot para reactivarla.'
                            : 'Revisa que el subdominio de tu empresa esté bien escrito.'}
                    </p>
                    <a href={home} className="link inline-block mt-6">Ir a {platform}</a>
                </div>
            </div>
        </main>
    );
}
Unavailable.layout = null;
