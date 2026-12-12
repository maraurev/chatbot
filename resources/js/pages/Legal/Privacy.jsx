import { Head } from '@inertiajs/react';
import Logo from '../../components/Logo';

/** Política de privacidad de la plataforma (pública, la pide Meta para publicar cada app). */
export default function Privacy({ platform: p, updated }) {
    const mail = <a className="link" href={`mailto:${p.email}`}>{p.email}</a>;
    return (
        <main className="max-w-2xl mx-auto px-5 py-12 sm:py-16 text-[15px] leading-relaxed">
            <Head title="Política de privacidad" />
            <Logo name={p.name} className="mb-10 [--logo-eye:rgb(var(--canvas))]" />

            <h1 className="text-3xl font-extrabold mb-2">Política de privacidad</h1>
            <p className="text-muted mb-10">Última actualización: {updated}</p>

            <div className="space-y-8 [&_h2]:text-lg [&_h2]:font-bold [&_h2]:mb-2 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:space-y-1">
                <section>
                    <h2>Quiénes somos</h2>
                    <p>{p.name} es una plataforma de atención por WhatsApp con un asistente de inteligencia artificial, operada por <strong>{p.legal_name}</strong> (Perú). Las empresas que contratan {p.name} la usan para responder a sus clientes y registrar sus solicitudes.</p>
                    <p className="mt-2">Cuando escribes al WhatsApp de una de esas empresas, <strong>la empresa es la responsable de tus datos</strong> y {p.name} los trata por encargo suyo, solo para prestarle el servicio. El nombre de la empresa aparece en el perfil de WhatsApp al que escribiste.</p>
                </section>
                <section>
                    <h2>Qué datos tratamos</h2>
                    <ul>
                        <li>Tu número de teléfono y el nombre de tu perfil de WhatsApp.</li>
                        <li>Los mensajes que envías: texto, notas de voz, imágenes y documentos.</li>
                        <li>Los datos que das para que te atiendan, por ejemplo nombre, fechas, lugar del servicio o presupuesto.</li>
                        <li>De los usuarios del panel (personal de las empresas): nombre, correo y registro de su actividad.</li>
                    </ul>
                </section>
                <section>
                    <h2>Para qué los usamos</h2>
                    <ul>
                        <li>Responder tus consultas y enviarte la información que pides (precios, fichas, cotizaciones).</li>
                        <li>Registrar tu solicitud para que un asesor de la empresa te contacte y le dé seguimiento.</li>
                        <li>Mantener la plataforma segura y funcionando.</li>
                    </ul>
                    <p className="mt-2">No vendemos tus datos ni los usamos para publicidad ni para fines distintos a atender tu solicitud.</p>
                </section>
                <section>
                    <h2>Asistente virtual con inteligencia artificial</h2>
                    <p>Las respuestas automáticas las genera un servicio de inteligencia artificial de un proveedor externo. Para responderte, ese servicio procesa el contenido de la conversación, incluida la transcripción de notas de voz y la descripción de imágenes. Puedes pedir hablar con una persona en cualquier momento.</p>
                </section>
                <section>
                    <h2>Con quién compartimos datos</h2>
                    <ul>
                        <li><strong>La empresa</strong> a la que escribiste y su equipo de asesores.</li>
                        <li><strong>Meta (WhatsApp)</strong>, que transporta los mensajes.</li>
                        <li>El <strong>proveedor de inteligencia artificial</strong> que genera las respuestas automáticas.</li>
                        <li>El <strong>proveedor de alojamiento</strong> donde funciona la plataforma.</li>
                    </ul>
                    <p className="mt-2">Los datos de cada empresa se guardan separados de los de las demás.</p>
                </section>
                <section>
                    <h2>Cuánto tiempo los guardamos</h2>
                    <p>Conservamos las conversaciones y los datos de tu solicitud mientras la empresa los necesite para atenderte y darle seguimiento, mientras tenga contratado el servicio, o hasta que pidas eliminarlos.</p>
                    <p className="mt-2">Si no llegas a ser cliente de la empresa, los archivos que envíes (audios, fotos, documentos) y las conversaciones se eliminan automáticamente después de un tiempo sin actividad, según los plazos que defina la empresa.</p>
                    <p className="mt-2">Si eres cliente, la empresa puede conservar tu historial de pedidos y una valoración interna de la relación comercial, para atenderte mejor cuando vuelvas a escribir. Esa valoración solo la ve el personal de la empresa: el asistente virtual no la usa. Puedes pedir verla, corregirla o eliminarla en cualquier momento.</p>
                </section>
                <section id="eliminacion">
                    <h2>Tus derechos y cómo eliminar tus datos</h2>
                    <p>De acuerdo con la Ley N.º 29733, Ley de Protección de Datos Personales del Perú, puedes pedir acceder a tus datos, corregirlos, eliminarlos u oponerte a su uso. Para hacerlo:</p>
                    <ul className="mt-2">
                        <li>escribe <strong>“Eliminar mis datos”</strong> en el mismo chat de WhatsApp, o</li>
                        <li>escríbenos a {mail} indicando tu número de teléfono y la empresa a la que escribiste.</li>
                    </ul>
                    <p className="mt-2">Atenderemos tu pedido, junto con la empresa, en un plazo máximo de 20 días hábiles.</p>
                </section>
                <section>
                    <h2>Contacto</h2>
                    <p>{p.legal_name} · {mail} · <a className="link" href={`https://${p.domain}`}>{p.domain}</a></p>
                </section>
            </div>
        </main>
    );
}
Privacy.layout = null;
