<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title inertia>{{ config('andeanbot.name') }}</title>
    <script>
        // Tema antes de pintar, para que no parpadee
        (function () {
            var t = 'system';
            try { t = localStorage.getItem('theme') || 'system'; } catch (e) {}
            if (t === 'dark' || (t === 'system' && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');
        })();
    </script>
    <script>window.__ROUTES__ = @json(\App\Support\Routes::manifest());</script>
    <link rel="preload" href="/fonts/schibsted-grotesk.woff" as="font" type="font/woff" crossorigin>
    @viteReactRefresh
    @vite(['resources/js/app.jsx'])
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
