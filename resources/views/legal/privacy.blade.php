<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Política de privacidad · {{ $company }}</title>
    <link rel="stylesheet" href="{{ asset('css/panel.css') }}?v={{ @filemtime(public_path('css/panel.css')) }}">
</head>
<body class="bg-canvas">
<main class="max-w-2xl mx-auto px-5 py-12 sm:py-16 text-[15px] leading-relaxed">
    <div class="flex items-center gap-3 mb-10">
        <div class="w-10 h-10 rounded-control bg-brand text-brand-ink grid place-items-center font-extrabold">{{ mb_strtoupper(mb_substr($company, 0, 2)) }}</div>
        <div class="font-bold text-lg">{{ $company }}</div>
    </div>

    <h1 class="text-3xl font-extrabold mb-2">Política de privacidad</h1>
    <p class="text-muted mb-10">Atención a clientes por WhatsApp · Última actualización: {{ now()->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}</p>

    <div class="space-y-8 [&_h2]:text-lg [&_h2]:font-bold [&_h2]:mb-2 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:space-y-1">
        <section>
            <h2>Quiénes somos</h2>
            <p>{{ $company }}@if ($address) ({{ $address }})@endif atiende consultas de sus clientes por WhatsApp con un asistente virtual y con su equipo de asesores. Esta política explica qué datos tratamos en esas conversaciones y cómo puedes ejercer tus derechos.</p>
        </section>

        <section>
            <h2>Qué datos tratamos</h2>
            <ul>
                <li>Tu número de teléfono y el nombre de tu perfil de WhatsApp.</li>
                <li>Los mensajes que nos envías: texto, notas de voz, imágenes y documentos.</li>
                <li>Los datos que nos das para atender tu consulta, por ejemplo nombre, fechas, lugar del servicio o presupuesto.</li>
            </ul>
        </section>

        <section>
            <h2>Para qué los usamos</h2>
            <ul>
                <li>Responder tus consultas y enviarte la información que pides (precios, fichas técnicas, cotizaciones).</li>
                <li>Registrar tu solicitud para que un asesor te contacte y le dé seguimiento.</li>
            </ul>
            <p class="mt-2">No vendemos tus datos ni los usamos para fines distintos a atender tu solicitud.</p>
        </section>

        <section>
            <h2>Asistente virtual con inteligencia artificial</h2>
            <p>Las respuestas automáticas las genera un servicio de inteligencia artificial de un proveedor externo. Para responderte, ese servicio procesa el contenido de la conversación, incluida la transcripción de notas de voz y la descripción de imágenes. En cualquier momento puedes pedir hablar con una persona.</p>
        </section>

        <section>
            <h2>Con quién compartimos datos</h2>
            <ul>
                <li><strong>Meta (WhatsApp)</strong>, que transporta los mensajes.</li>
                <li>El <strong>proveedor de inteligencia artificial</strong> que genera las respuestas automáticas.</li>
                <li>El <strong>proveedor de alojamiento</strong> donde funciona nuestro sistema.</li>
            </ul>
        </section>

        <section>
            <h2>Cuánto tiempo los guardamos</h2>
            <p>Conservamos las conversaciones y los datos de tu solicitud mientras sean necesarios para atenderte y darle seguimiento comercial, o hasta que pidas eliminarlos.</p>
        </section>

        <section id="eliminacion">
            <h2>Tus derechos y cómo eliminar tus datos</h2>
            <p>De acuerdo con la Ley N.º 29733, Ley de Protección de Datos Personales del Perú, puedes pedir acceder a tus datos, corregirlos, eliminarlos u oponerte a su uso. Para hacerlo:</p>
            <ul class="mt-2">
                <li>Escríbenos por el mismo chat de WhatsApp con el mensaje <strong>“Eliminar mis datos”</strong>, o</li>
                @if ($email)<li>escríbenos a <a class="link" href="mailto:{{ $email }}">{{ $email }}</a>.</li>@endif
            </ul>
            <p class="mt-2">Atenderemos tu pedido en un plazo máximo de 20 días hábiles.</p>
        </section>

        <section>
            <h2>Contacto</h2>
            <p>
                {{ $company }}@if ($email) · <a class="link" href="mailto:{{ $email }}">{{ $email }}</a>@endif
                @if ($phone) · {{ $phone }}@endif
                @if ($website) · <a class="link" href="{{ $website }}">{{ $website }}</a>@endif
            </p>
        </section>
    </div>
</main>
</body>
</html>
