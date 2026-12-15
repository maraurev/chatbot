# Chatbot de WhatsApp con IA (Laravel)

Panel para atender clientes por WhatsApp con IA, con varias líneas (números), perfiles de bot y una bolsa de leads compartida entre asesores.

## Módulos

| Módulo | Quién | Para qué |
|---|---|---|
| **Inicio** | Todos | Resumen: leads, bolsa, requieren atención, consumo de IA del mes (admin) |
| **Leads** | Permiso *Leads* | Una pestaña por perfil de bot con sus propias columnas + pestaña "Todos". Filtros por línea, asesor, estado y fechas. Vistas *Míos* / *Bolsa*. Exportar CSV |
| **Conversaciones** | Permiso *Conversaciones* | Chats por línea. Tomar de la bolsa, pausar el bot y responder (sale por la línea del cliente) |
| **Simulador** | Permiso *Simulador* | Probar el bot eligiendo la línea (y su perfil), sin WhatsApp |
| **Catálogo / Información** | Permisos propios | Productos, máquinas, paquetes y FAQ de la empresa (compartidos por todos los perfiles) |
| **Perfiles de bot** | Permiso *Perfiles* | Tono, saludo, instrucciones, campos del lead y qué parte del catálogo usa. Plantillas: crear perfiles desde plantillas base o propias, exportar/importar |
| **Líneas WhatsApp** | Solo admin | Cada número: Phone Number ID, token, perfil, asesores, bot encendido/apagado y consumo de IA |
| **Usuarios** | Solo admin | Roles, permisos por módulo y líneas que atiende cada asesor |
| **Configuración** | Permiso *Configuración* | Empresa, interruptor general del bot, IA (proveedor/modelo/API key) y datos de la app de Meta |

### Cómo se reparten los leads (bolsa compartida)
1. Un cliente escribe a una línea → el bot atiende y registra el lead **sin asesor** (bolsa de esa línea).
2. Todos los asesores de esa línea lo ven en **Bolsa**; el primero que pulsa **Tomar** (o responde) se lo queda. La toma es atómica: si dos lo toman a la vez, gana uno.
3. El admin ve todo, filtra por línea y asesor, reasigna o devuelve a la bolsa, y puede responder cualquier conversación. La respuesta siempre sale por el número al que escribió el cliente y queda registrado quién la escribió.

## Panel en React (Inertia)
- **Laravel + Inertia.js + React 19 + Tailwind 4.** Laravel sigue manejando rutas, login, permisos y validación; cada pantalla es un componente de React en `resources/js/pages`. No hay una API aparte.
- **Nada recarga la página:** guardar, editar, tomar, eliminar o filtrar se hace en segundo plano. Los errores de validación aparecen junto a cada campo y los mensajes de éxito/error como avisos.
- **En vivo:** las pantallas piden solo sus datos cada pocos segundos (chat 3 s, bandeja 6 s, leads 8 s, inicio 10 s, contador del menú 20 s). Más adelante se puede pasar a WebSockets (Laravel Reverb) sin rehacer pantallas.
- **No necesitas Node para usar el sistema:** `public/build` va compilado en el repositorio. Node (18+) solo hace falta si modificas el frontend:
  ```bash
  npm install
  npm run dev     # mientras desarrollas (recarga al guardar)
  npm run build   # antes de subir cambios: actualiza public/build
  ```
- Rutas en React: `route('leads.show', id)` (`resources/js/lib/route.js`) usa los nombres de `routes/web.php`.
- Modo claro y oscuro; en celular, menú lateral desplegable y barra inferior. Tipografía Schibsted Grotesk (OFL) servida desde `public/fonts`.

## Catálogo (cientos de ítems)
- **Categorías en árbol** sin límite de niveles (Maquinaria → Excavadoras → De orugas). Panel a la izquierda del catálogo: filtrar una rama, crear subcategorías, renombrar, mover y eliminar (sus ítems y subcategorías suben un nivel, no se borran). Cada categoría puede tener una descripción corta para el bot.
- El bot solo recibe el primer nivel y baja con `ver_categoria`; `buscar_catalogo` acepta `categoria_id` para buscar solo en esa rama. Los perfiles pueden limitarse a ramas del árbol.
- Búsqueda (sin importar tildes), filtro por categoría, estado y **etiquetas** (varias a la vez), 25 ítems por página.
- Crear y editar en un **panel lateral** sin salir de la lista; ahí mismo se suben sus archivos.
- **Acciones en lote:** agregar/quitar etiqueta, cambiar categoría, activar, desactivar, eliminar.
- **Archivos de hasta 30 MB** con etiquetas. WhatsApp acepta imágenes de hasta 5 MB y audio/video de hasta 16 MB: los audios y videos más pesados se envían como documento.
- En **XAMPP** sube el límite de PHP en `C:\xampp\php\php.ini` y reinicia Apache: `upload_max_filesize = 32M` y `post_max_size = 32M`.

## Seguridad de acceso
- **Doble factor (opcional por usuario):** en *Mi perfil → Doble factor* se escanea un QR con Google Authenticator, Microsoft Authenticator, Authy, etc. Desde entonces, al ingresar se pide la contraseña y un código de 6 dígitos (cada código sirve una sola vez). Se entregan 8 **códigos de recuperación** de un solo uso.
- **El admin, en *Usuarios* (menú ⋯ de cada fila):** cerrar sus sesiones en todos sus dispositivos, bloquear/desbloquear el acceso (sale del panel al instante) y quitar su doble factor si perdió el celular. La tabla muestra quién tiene doble factor y sus sesiones abiertas (con `SESSION_DRIVER=database`).
- Si el admin cambia la contraseña de un usuario o lo desactiva, también se cierran sus sesiones.

## Eliminar líneas y perfiles
- **Línea:** si tiene conversaciones o leads, se elige la línea destino; pasan con todo su historial (si el cliente ya tenía chat en el destino, los mensajes se juntan). Opcionalmente sus asesores pasan también. La línea queda archivada para conservar su consumo de IA y su número queda libre.
- **Perfil:** se elige el perfil destino; sus líneas y leads pasan a ese perfil. Los datos de los leads se conservan; los campos que el destino no pide se ven en el lead como «otro perfil». No se puede eliminar el último perfil.

## Multimedia (Fase 2)
- **Notas de voz del cliente:** se descargan de WhatsApp y Gemini las transcribe; el bot responde a lo que dijo. La transcripción se ve en el chat.
- **Fotos del cliente:** la IA las describe (qué máquina, lugar, documento o problema se ve) y el bot responde con ese contexto.
- **Documentos y videos del cliente:** se guardan y se ven en el panel (la IA solo sabe que llegaron).
- **El bot envía archivos:** en *Catálogo* cada ítem puede tener archivos (ficha técnica, fotos, itinerario) y hay *Archivos generales* (brochure, lista de precios). El bot los envía con la herramienta `enviar_archivo` cuando el cliente los pide (máx. 3 por respuesta; solo los de ítems que su perfil usa + los generales).
- **El asesor envía archivos** desde la conversación (📎); el texto va como pie del archivo.
- **Simulador:** el botón 📎 permite probar como cliente enviando una nota de voz (mp3/ogg), una foto o un documento.
- Formatos: PDF, Word, Excel, PowerPoint, TXT, JPG, PNG, MP3, OGG, M4A, AAC, AMR, MP4, 3GP. Máximo 30 MB (imágenes 5 MB; audio y video de más de 16 MB se envían como documento).
- Los archivos se guardan en `storage/app/private/media` (no son públicos: solo los ve quien puede ver la conversación). **Inclúyelos en tus copias de seguridad.**
- Con Gemini, el audio se envía a su API nativa (acepta el `audio/ogg` de WhatsApp tal cual); con otros proveedores se usa el formato `input_audio` de OpenAI.

## Notas de voz

En Conversaciones (y en el Simulador), con la caja de texto vacía aparece el botón de micrófono: grabar → detener → escuchar → enviar. Funciona en laptop y celular (Chrome, Edge, Firefox, Safari de iPhone).

- Cada navegador graba en su formato (WebM, Ogg o MP4). El servidor lo convierte con **ffmpeg** a OGG/Opus mono, que es como WhatsApp muestra una nota de voz. Máximo 5 minutos.
- El micrófono solo funciona con **https** (o en `localhost`).
- Servidor: `apt-get install -y ffmpeg` (ya incluido en `root-setup.sh` y `provision.sh`). Windows/XAMPP: `winget install Gyan.FFmpeg` y, si no queda en el PATH, `FFMPEG_PATH=C:\ruta\ffmpeg.exe` en `.env`.
- Sin ffmpeg, los audios de Firefox o iPhone se envían igual; los de Chrome (WebM) muestran un aviso pidiendo instalarlo.

## Clientes y números personales

Cada contacto es de uno de tres tipos:

- **Desconocido:** el bot lo atiende normal.
- **Cliente:** una persona del equipo lo marca con «Guardar como cliente» (en la conversación o en el lead), con calificación (bueno / regular / no recomendable) y notas. Cuando vuelve a escribir, el bot lo saluda por su nombre, conoce sus pedidos anteriores y no le vuelve a pedir datos; si escribe a otra línea, va directo al asesor que lo atendió. **La calificación y las notas nunca van a la IA**: solo el asesor ve el aviso. Historial en *Clientes*, con correo y RUC/DNI tomados de sus leads, cuadro estadístico (cuántos concretan, recurrentes, calificaciones, lo más pedido por categoría del catálogo) y exportación a Excel. Al eliminar la conversación o un lead de un cliente, sale de la lista de clientes (con aviso previo).
- **Personal:** familiares y conocidos (*Números personales*, solo administradores, o «Es un familiar o conocido» en la conversación). *Silenciar*: el mensaje llega a Conversaciones › Personales, sin IA, sin lead, sin bolsa. *Ignorar*: no se guarda nada.

**Eliminar conversaciones o leads** (solo administradores), con motivo obligatorio. Conversación y leads van amarrados: eliminar uno elimina el otro (mensajes, archivos y todos sus leads), con un aviso previo de lo que se borra. El motivo, quién y cuándo quedan en *Conversaciones › Eliminadas*, que se limpia solo (120 días por defecto).

**Limpieza automática** (`php artisan app:limpiar`, cada día a las 04:10 con el cron de `schedule:run`; plazos en Configuración › Limpieza, 0 = nunca): archivos de no clientes a los 90 días, conversaciones de no clientes sin movimiento a los 180 días (los leads se conservan), conversaciones personales a los 7 días, historial de eliminadas a los 120 días. Los clientes nunca se borran. `--dry-run` solo cuenta.

## Contactos por pestañas

*Contactos* tiene una pestaña por tipo: **Clientes** (la del sistema, la que reconoce el bot; se puede renombrar, no eliminar), **Proveedores**, **Transportistas**… (solo admin crea, renombra, ordena o elimina). Cada pestaña es su propia tabla: columnas, calificación, notas, filtros, gráficos elegibles («Personalizar gráficos», incluido uno por columna) y exportación. Un contacto puede estar en varias pestañas, con datos propios en cada una; desde la tabla o la ficha se puede **mover** (conserva las columnas con el mismo nombre), **agregar también a** otra o **quitar** de una pestaña, siempre con aviso. En conversación y lead, «Guardar como…» pregunta en qué pestaña. Eliminar una pestaña borra su tabla (columnas y fichas) con aviso y confirmación; los contactos conservan sus conversaciones y leads. Guardado en cualquier pestaña, un contacto no se limpia automáticamente.

## Ficha del cliente

En *Clientes › Columnas* (solo admin) se crean columnas propias (RUC/DNI y Correo vienen de inicio): texto, número, fecha, correo, teléfono, RUC/DNI o lista. Se completan solas, sin IA, desde los datos de sus pedidos y, para correo/RUC/DNI/teléfono, desde sus mensajes; las demás con el botón **Detectar con IA** en la ficha o a mano. Lo que escribe una persona nunca se sobrescribe (un punto azul/violeta marca lo detectado). Las columnas salen en la exportación.

En cada perfil de bot, **Usar la ficha del cliente al atender** le da al bot los datos (solo columnas marcadas «el bot puede verla»), su historial en números y su calificación, con la instrucción de no mencionarlos nunca. Las notas internas no se envían.

Las pantallas con pestañas o filtros (Leads, Conversaciones, Clientes, Catálogo, Configuración…) recuerdan lo último elegido en cada navegador; «Limpiar filtros» lo borra.

## Reactivar el bot

Cuando un asesor atiende, el bot se pausa en esa conversación. Al pulsar **Reactivar bot** siempre se pregunta, primero, cómo terminó la atención (se concretó / no se concretó / fue un reclamo / fue una observación; o sigue abierto si hay un pedido en curso) y, después, con qué perfil sigue atendiendo. La respuesta queda en el lead de esa atención (si no hubo lead, se crea uno) y alimenta las estadísticas de Clientes. El bot deja de leer los mensajes de la atención anterior y recibe solo una nota corta de cómo terminó: no repite la derivación y gasta menos tokens.

Cada línea puede tener un **perfil para clientes que vuelven** (Líneas WhatsApp), por ejemplo uno de postventa: se propone al reactivar y atiende a los clientes guardados cuando escriben a una línea por primera vez.

## Multiempresa (un código, una base por empresa, un subdominio por empresa)
- Se activa con `TENANCY_ENABLED=true` y `CENTRAL_DOMAIN=andeanbot.tech`. Sin eso, el sistema funciona como una sola empresa (así corren los tests y la instalación local).
- **Dominio principal** (`andeanbot.tech/admin`): panel de AndeanBot para crear y suspender empresas y ver su consumo de IA. Se entra con `php artisan platform:admin tu@correo.com`.
- **Cada empresa** entra por `<subdominio>.andeanbot.tech`, con su propia base `andeanbot_<subdominio>`, sus usuarios, sesiones, caché y archivos (`storage/app/private/tenants/<subdominio>`). El webhook de su app de Meta es `https://<subdominio>.andeanbot.tech/webhook/whatsapp`.
- La cola es una sola (base central) y cada trabajo se ejecuta con la base de su empresa.
- Comandos: `tenants:create`, `tenants:migrate`, `platform:admin`, `app:migrate` (lo usa `deploy.sh`).
- Local: `http://localhost:8000/admin` y `http://<subdominio>.localhost:8000` (Chrome resuelve `*.localhost` solo).

### Pasar el servidor a multiempresa (CloudPanel)
1. **Root**: permitir que el usuario de MySQL del sitio cree las bases `andeanbot_*`. Credenciales de MySQL root con `clpctl db:show:master-credentials`, y luego:
   ```sql
   GRANT ALL PRIVILEGES ON `andeanbot\_%`.* TO 'andeanbot'@'localhost';
   FLUSH PRIVILEGES;
   ```
2. **Usuario del sitio**: `bash deploy/cloudpanel/enable-multiempresa.sh tu@correo.com pdmaquinaria "PDMaquinaria"` (la base actual pasa a ser esa empresa, con sus datos).
3. **CloudPanel → Vhost**: en `server_name` agregar `*.andeanbot.tech`. **DNS**: registro `A` `*` → IP del VPS.
4. **Certificado**: en SSL/TLS, emitir el de Let's Encrypt incluyendo cada subdominio (`pdmaquinaria.andeanbot.tech`, …). Se repite al crear cada empresa.
5. **Root**: volver a correr `root-setup.sh` para que las copias incluyan todas las bases.

## Producción con CloudPanel (Hostinger)
1. En CloudPanel: **Add Site → Create a PHP Site**, plantilla **Laravel**, PHP **8.3**, dominio, usuario del sitio. Crear la base de datos en **Databases**. Certificado en **SSL/TLS → Let's Encrypt**.
2. En **Settings → PHP Settings** del sitio: `upload_max_filesize 32M`, `post_max_size 34M`, `memory_limit 256M`, `max_execution_time 120`. En **Vhost**: `client_max_body_size 40M;`.
3. Por SSH como usuario del sitio: clonar en `~/htdocs/<dominio>` y ejecutar `bash deploy/cloudpanel/site-setup.sh <dominio> <base> <usuario_bd> '<clave_bd>'`.
4. Como root: `bash deploy/cloudpanel/root-setup.sh <usuario_sitio> /home/<usuario_sitio>/htdocs/<dominio>` (cola con Supervisor, tareas programadas, copias diarias, swap).
5. Actualizar: `bash ~/htdocs/<dominio>/deploy/deploy.sh` como usuario del sitio.

## Producción (VPS con Ubuntu 24.04 sin panel)
Todo está en `deploy/`:
- `provision.sh` prepara un VPS limpio (como root): `bash provision.sh andeanbot.com`. Instala Nginx, PHP 8.3 + OPcache, MySQL 8, Redis (cola y caché), Supervisor (2 procesos de cola), firewall, Fail2ban, swap, copias diarias y el proyecto en `/var/www/andeanbot`. Crea el admin con una contraseña aleatoria que muestra al final.
- HTTPS: `certbot --nginx -d andeanbot.com -d www.andeanbot.com --redirect`.
- `deploy.sh` publica la última versión de `main` (`sudo -u deploy bash /var/www/andeanbot/deploy/deploy.sh`) y reinicia la cola con `queue:restart`.
- `backup.sh` corre cada día a las 3:30 y guarda 14 días en `/var/backups/andeanbot` (bases de datos y archivos subidos).
- `env.production` es la plantilla del `.env` de producción.

## Instalación local (XAMPP)

```bash
composer install
cp .env.example .env        # configurar DB_* (MySQL de XAMPP), APP_LOCALE=es, APP_TIMEZONE=America/Lima
php artisan key:generate
php artisan migrate --seed  # crea admin@admin.com / admin123, un perfil "Ventas" y la "Línea 1"
php artisan serve
php artisan queue:work      # en otra terminal: procesa los mensajes de WhatsApp
```

### Actualizar una instalación existente
```bash
git pull
composer install            # si avisa que el lock no está al día: composer update inertiajs/inertia-laravel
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
`tests/Feature/CatalogoYEliminacionTest.php` cubre etiquetas, filtros, lotes, archivos de 30 MB y eliminar líneas/perfiles con destino. `tests/Feature/AhorroTokensTest.php` cubre el índice del catálogo, la búsqueda corta y el historial con resumen.
`tests/Feature/Fase2MultimediaTest.php` cubre notas de voz (descarga + transcripción), imágenes en el simulador, envío de archivos del catálogo por el bot, archivos desde el panel y permisos para ver archivos.
`tests/Feature/Fase1LineasPerfilesTest.php` cubre: ruteo del webhook por línea, respuesta por la línea correcta, una conversación por cliente y línea, bolsa y toma de leads, visibilidad por asesor, pestañas por perfil, simulador, bot apagado por línea y plantillas. La IA y WhatsApp se simulan con `Http::fake`.

## Estructura
```
app/Services/ChatbotService.php   motor: perfil de la línea, IA, herramientas, registro de consumo
app/Services/PromptBuilder.php    instrucciones = empresa + perfil + catálogo + información
app/Services/LeadAssignment.php   bolsa: tomar / asignar / devolver
app/Services/TemplateManager.php  plantillas ↔ perfiles
app/Services/MediaProcessor.php   descarga, transcripción/descripción y archivos salientes
app/Services/CatalogSearch.php    índice y búsqueda del catálogo para la IA (ahorro de tokens)
app/Services/Reassignment.php     eliminar líneas/perfiles pasando sus chats y leads a un destino
app/Support/Present.php           datos de los modelos para las pantallas de React
resources/js/pages/               pantallas (React)
resources/js/components/          componentes compartidos (botones, modales, chat, etiquetas…)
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
