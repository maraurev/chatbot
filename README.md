# Chatbot de WhatsApp con IA (Laravel)

Panel para atender clientes por WhatsApp con IA, con varias líneas (números), perfiles de bot y una bolsa de leads compartida entre asesores.

## Módulos

| Módulo | Quién | Para qué |
|---|---|---|
| **Inicio** | Todos | Resumen: leads, bolsa, requieren atención, consumo de IA del mes (admin) |
| **Leads** | Permiso *Leads* | Una pestaña por perfil de bot con sus propias columnas + pestaña "Todos". Filtros por línea, asesor, estado y fechas. Vistas *Mis leads* / *📥 Bolsa*. Exportar CSV |
| **Conversaciones** | Permiso *Conversaciones* | Chats por línea. Tomar de la bolsa, pausar el bot y responder (sale por la línea del cliente) |
| **Simulador** | Permiso *Simulador* | Probar el bot eligiendo la línea (y su perfil), sin WhatsApp |
| **Catálogo / Información** | Permisos propios | Productos, máquinas, paquetes y FAQ de la empresa (compartidos por todos los perfiles) |
| **Perfiles de bot** | Permiso *Perfiles* | Tono, saludo, instrucciones, campos del lead y qué parte del catálogo usa. Plantillas: crear perfiles desde plantillas base o propias, exportar/importar |
| **Líneas WhatsApp** | Solo admin | Cada número: Phone Number ID, token, perfil, asesores, bot encendido/apagado y consumo de IA |
| **Usuarios** | Solo admin | Roles, permisos por módulo y líneas que atiende cada asesor |
| **Configuración** | Permiso *Configuración* | Empresa, interruptor general del bot, IA (proveedor/modelo/API key) y datos de la app de Meta |

### Cómo se reparten los leads (bolsa compartida)
1. Un cliente escribe a una línea → el bot atiende y registra el lead **sin asesor** (bolsa de esa línea).
2. Todos los asesores de esa línea lo ven en **📥 Bolsa**; el primero que pulsa **Tomar** (o responde) se lo queda. La toma es atómica: si dos lo toman a la vez, gana uno.
3. El admin ve todo, filtra por línea y asesor, reasigna o devuelve a la bolsa, y puede responder cualquier conversación. La respuesta siempre sale por el número al que escribió el cliente y queda registrado quién la escribió.

## Diseño y actualizaciones en tiempo real
- **Modo claro y oscuro** (botones abajo en el menú; "Automático" sigue la configuración del equipo). Funciona en celular: menú lateral desplegable y barra inferior con Inicio, Leads y Chats.
- **Sin recargar la página:** `public/js/live.js` intercepta enlaces y formularios, pide la página por detrás y reemplaza solo el contenido. Los mensajes de éxito/error salen como avisos flotantes.
- **En vivo:** las zonas con `data-live="ms"` se actualizan solas (chat cada 3 s, bandeja y leads cada 6–8 s, inicio cada 8–15 s, contador del menú cada 20 s). No necesita servidores extra: funciona en XAMPP y en cualquier hosting. Más adelante se puede cambiar por WebSockets (Laravel Reverb) sin tocar las vistas.
- **Estilos compilados:** `public/css/panel.css` ya viene compilado (no necesitas Node). Si cambias clases en las vistas, recompila con el ejecutable standalone de Tailwind 3 (descárgalo de las *releases* de tailwindlabs/tailwindcss en GitHub, por ejemplo `tailwindcss-windows-x64.exe`):
  ```bash
  tailwindcss -c resources/panel/tailwind.config.js -i resources/panel/panel.css -o public/css/panel.css --minify
  ```
- Tipografía: Schibsted Grotesk (licencia OFL) servida desde `public/fonts`, sin depender de Google Fonts.

## Multimedia (Fase 2)
- **Notas de voz del cliente:** se descargan de WhatsApp y Gemini las transcribe; el bot responde a lo que dijo. La transcripción se ve en el chat.
- **Fotos del cliente:** la IA las describe (qué máquina, lugar, documento o problema se ve) y el bot responde con ese contexto.
- **Documentos y videos del cliente:** se guardan y se ven en el panel (la IA solo sabe que llegaron).
- **El bot envía archivos:** en *Catálogo* cada ítem puede tener archivos (ficha técnica, fotos, itinerario) y hay *Archivos generales* (brochure, lista de precios). El bot los envía con la herramienta `enviar_archivo` cuando el cliente los pide (máx. 3 por respuesta; solo los de ítems que su perfil usa + los generales).
- **El asesor envía archivos** desde la conversación (📎); el texto va como pie del archivo.
- **Simulador:** el botón 📎 permite probar como cliente enviando una nota de voz (mp3/ogg), una foto o un documento.
- Formatos: PDF, Word, Excel, PowerPoint, TXT, JPG, PNG, MP3, OGG, M4A, AAC, AMR, MP4, 3GP. Máximo 16 MB (imágenes 5 MB, límite de WhatsApp).
- Los archivos se guardan en `storage/app/private/media` (no son públicos: solo los ve quien puede ver la conversación). **Inclúyelos en tus copias de seguridad.**
- Con Gemini, el audio se envía a su API nativa (acepta el `audio/ogg` de WhatsApp tal cual); con otros proveedores se usa el formato `input_audio` de OpenAI.

## Instalación local (XAMPP)

```bash
composer install
cp .env.example .env        # configurar DB_* (MySQL de XAMPP), APP_LOCALE=es, APP_TIMEZONE=America/Lima
php artisan key:generate
php artisan migrate --seed  # crea admin@admin.com / admin123, un perfil "Ventas" y la "Línea 1"
php artisan serve
php artisan queue:work      # en otra terminal: procesa los mensajes de WhatsApp
```

### Actualizar una instalación existente (Fase 1 y Fase 2)
```bash
git pull
composer install
php artisan migrate
php artisan optimize:clear
```
La migración convierte la configuración actual del bot en el perfil **"Principal"**, el número de *Configuración → WhatsApp* en la **"Línea 1"** (con su token), asigna todos los usuarios a esa línea y conserva todas las conversaciones y leads. **Haz una copia de la base de datos antes** (phpMyAdmin → Exportar).

## WhatsApp (Cloud API)
- Una sola URL de webhook para todas las líneas: `https://TU-DOMINIO/webhook/whatsapp` (en local, con ngrok). Suscribirse al campo **messages**.
- El sistema identifica la línea por el `phone_number_id` que envía Meta. Si llega un mensaje de un número no registrado como línea activa, se ignora (queda en el log).
- *Configuración → WhatsApp*: Verify Token, App Secret y versión de la Graph API (comunes a la app de Meta).
- *Líneas*: Phone Number ID y Access Token de cada número.

## Pruebas
```bash
php artisan test
```
`tests/Feature/Fase2MultimediaTest.php` cubre notas de voz (descarga + transcripción), imágenes en el simulador, envío de archivos del catálogo por el bot, archivos desde el panel y permisos para ver archivos.
`tests/Feature/Fase1LineasPerfilesTest.php` cubre: ruteo del webhook por línea, respuesta por la línea correcta, una conversación por cliente y línea, bolsa y toma de leads, visibilidad por asesor, pestañas por perfil, simulador, bot apagado por línea y plantillas. La IA y WhatsApp se simulan con `Http::fake`.

## Estructura
```
app/Services/ChatbotService.php   motor: perfil de la línea, IA, herramientas, registro de consumo
app/Services/PromptBuilder.php    instrucciones = empresa + perfil + catálogo + información
app/Services/LeadAssignment.php   bolsa: tomar / asignar / devolver
app/Services/TemplateManager.php  plantillas ↔ perfiles
app/Services/MediaProcessor.php   descarga, transcripción/descripción y archivos salientes
app/Support/Media.php             formatos y límites de WhatsApp
app/Models/WhatsAppLine.php, BotProfile.php, ProfileField.php, AiUsage.php
```

## Ahorro de tokens

La IA recibe solo lo necesario en cada mensaje:

- **Catálogo:** si tiene hasta 15 ítems va completo; si es más grande, solo va un índice (categorías y etiquetas con su cantidad). El bot usa `buscar_catalogo` (texto, categoría, etiqueta, precio máximo; 5 resultados cortos, sin tildes, por relevancia) y `ver_item` para la ficha completa de un ítem.
- **Archivos:** solo se listan los generales; los de cada ítem aparecen al buscarlo.
- **Información adicional:** completa si es corta (≤ 2500 caracteres); si no, solo los títulos y el bot usa `leer_info`.
- **Historial:** los últimos 10 mensajes (recortados a 700 caracteres) más un resumen de lo anterior, que se actualiza cada 10 mensajes.
- **Orden del prompt:** primero lo fijo y al final lo que cambia, para aprovechar el caché de Gemini.
- **Consumo:** por línea (Líneas → promedio por llamada) y por conversación (`conversations.ai_tokens`).
