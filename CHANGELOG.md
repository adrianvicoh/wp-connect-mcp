# Changelog

Cambios por versión publicada. El día a día (pruebas, decisiones, pendientes) está en [ESTADO.md](ESTADO.md).

## 0.5.9 (sin publicar)

- **El comando de conexión ya no dice «no tienes acceso» ante cualquier 403**, en Bash y en PowerShell. Solo lo dice si la respuesta es la del plugin (`wp_connect_mcp_no_access`); con `wp_connect_mcp_passwords_unavailable` avisa de las contraseñas de aplicación; cualquier otro 403 (nginx, hosting, cortafuegos o plugin de seguridad) se presenta como un bloqueo del servidor y pide permitir la API REST del plugin. Visto el 21/12/2026 en un sitio de cliente.
- **`update-post` pasa de 120 a 400 usos por hora**, para cambiar las imágenes de un lote grande o con traducciones sin esperar. Los demás límites no cambian.

## 0.5.8 (sin publicar)

- **Los administradores tienen todos los paquetes por defecto**, a petición de Adrián: un usuario con `manage_options` (o superadministrador en multisitio) al que nadie ha asignado paquetes puede conectarse desde *WP Connect → Conectar con Claude* sin pasar antes por *Acceso de Claude*. En cuanto se guardan sus paquetes en *Acceso de Claude* (también ninguno), valen los guardados. *Acceso de Claude* lo indica en «Último cambio». Se desactiva con `add_filter('wp_connect_mcp_admin_all_packages', '__return_false');`.
- No cambia nada para los demás roles, que siguen sin acceso por defecto. Los administradores ya quedaban fuera del bloqueo de la API (0.5.2), así que sus contraseñas creadas a mano, XML-RPC y Novamira siguen funcionando.

## 0.5.7 (sin publicar)

Puntos 39 y 40 de los requisitos del plugin de posts (su 0.8.0, 18/12/2026: sin Python ni Node, también en Windows sin Git Bash) y un menú propio, a petición de Adrián.

- **Menú propio «WP Connect» en el escritorio**, con «Conectar con Claude» (cualquier usuario con `edit_posts`) y «Acceso de Claude» (solo administradores, `promote_users`). Antes estaban en *Herramientas* y en *Usuarios*. Los enlaces antiguos llevan a las páginas nuevas, y los mensajes del plugin dicen *WP Connect → …*.
- **Texto de conexión también para PowerShell** (punto 39): además del bloque de Bash, trae uno de PowerShell para Windows sin Git Bash (Windows PowerShell 5.1 o PowerShell 7, con `curl.exe`). Hace lo mismo: responde `OK`, `YA_EXISTE` o `ERROR`, pasa la credencial a `curl.exe` por la entrada estándar y no la muestra ni la guarda en archivos. El texto pide ejecutar solo uno de los dos.
- **`prepare-upload` y `prepare-content` dan también `curl_powershell`** (punto 40): el mismo comando con `curl.exe`, porque en Windows PowerShell 5.1 `curl` a secas es `Invoke-WebRequest`. La URL y las cabeceras ya venían por separado (`upload_url`, `headers`).
- No cambian los permisos, los paquetes, las rutas REST ni lo que acepta el MCP.

## 0.5.6 (sin publicar)

- **El aviso por correo al publicarse una entrada programada es opcional y viene desactivado.** En *Herramientas → Conectar con Claude* hay una casilla «Activar el aviso por correo», desmarcada por defecto. Sin marcarla no se envía ningún correo, aunque haya direcciones guardadas. Para activarlo hay que escribir al menos una dirección. Al desactivarlo, las direcciones se conservan.
- Numeración: la versión anterior, con `find-media`, *Medios compartidos* y el aviso, se llamó 0.6.0 en su commit (`9eedb86`) y queda como 0.5.5.

## 0.5.5 (sin publicar)

Puntos 36, 37 y 38 de los requisitos del plugin de posts (reunión del 09/12/2026 y lote del 26/11/2026 en la web de la agencia).

- **Nueva herramienta `find-media`** (solo lectura, paquetes *Escribir* y *Medios compartidos*): busca imágenes de *Medios* por nombre de archivo y da `id`, URL, tamaño, `alt` y autor. Sin *Medios compartidos*, solo las del usuario. Con `check_usage`, dice si cada imagen propia se usa en el sitio (`in_use`, `used_in`) para retirar a mano las copias sin uso. Veintiuna herramientas.
- **Paquete nuevo *Medios compartidos*** (`medios-compartidos`), que no se da a nadie automáticamente: `find-media` con las imágenes de todos los usuarios y `featured_image` con una imagen subida por otro usuario (por ejemplo, subida a mano a *Medios*). Exige `upload_files`. No permite cambiar ni borrar imágenes ajenas. Ocho paquetes.
- Quien tiene *Escribir* recibe con él `find-media`, solo con sus imágenes.
- **Aviso por correo al publicarse una entrada programada:** en *Herramientas → Conectar con Claude*, cada usuario puede poner hasta 5 direcciones. Cuando una entrada programada suya pasa a publicada, el sitio les envía un correo con `wp_mail` (título, dirección, fecha y si lleva imagen destacada) y lo anota en el registro de uso. No es una herramienta del MCP.
- No se añade una herramienta para borrar medios: en WordPress, enviar una imagen a la papelera suele borrarla definitivamente (`MEDIA_TRASH` desactivado por defecto), y el plugin no borra nada definitivamente.

## 0.5.4 (sin publicar)

Lote del 26/11/2026: el límite por hora obligó a subir los posts en tandas de 30 y a esperar horas entre una y otra.

- **Límites por hora más altos:** `create-post` y `create-translation` pasan de 30 a 200; `prepare-content`, `prepare-upload` y `update-media`, de 60 a 400. Alcanzan para un lote de unos 50 posts con dos idiomas en la misma hora y siguen cortando un agente en bucle. Los demás límites no cambian.
- Documentado que los contadores se reinician a cada hora en punto (UTC) y que el filtro `wp_connect_mcp_rate_limits` con 0 quita el límite de una herramienta.
- No cambian los paquetes, los permisos ni las herramientas.

## 0.5.3 (sin publicar)

Choque con Novamira en un sitio de cliente (01/12/2026): con la 0.5.2 activa, toda conexión a Novamira daba un error 500 por memoria agotada.

- **Corregido un bucle infinito al autenticar contraseñas de aplicación creadas a mano.** Con un administrador con paquetes, la comprobación de la 0.5.2 llamaba a `user_can()` mientras WordPress autenticaba la contraseña. Si otro plugin del sitio pide el usuario actual dentro de un filtro de capacidades, WordPress volvía a autenticar y el ciclo se repetía hasta agotar la memoria. Ahora la exención de los administradores se decide por las capacidades de su rol, sin filtros de capacidades (sigue el filtro `wp_connect_mcp_api_exempt`), y la comprobación tiene un candado contra la reentrada (`wp_connect_mcp_api_reentry`).
- **Cambia el comportamiento en un caso raro:** un `manage_options` que un plugin conceda solo por filtro ya no deja exento al usuario.
- Corregido en la documentación: Novamira no necesita `wp_connect_mcp_keep_default_server`; lleva su propia copia del MCP Adapter y sus propios servidores.
- No cambian la contraseña de la conexión, lo que acepta el MCP, los paquetes ni las herramientas.

## 0.5.2 (sin publicar)

Reunión del 30/11/2026: un administrador con paquetes no podía conectar Novamira con su contraseña de aplicación.

- **Los administradores quedan fuera del bloqueo de la API (cambia el comportamiento).** Un usuario que puede `manage_options` conserva sus contraseñas de aplicación creadas a mano y XML-RPC aunque tenga paquetes, así que puede usar a la vez este MCP y Novamira u otras integraciones. Para Autores y Editores con paquetes no cambia nada (`wp_connect_mcp_api_blocked`). Filtro nuevo `wp_connect_mcp_api_exempt` (valor por defecto y `WP_User`) para cambiar quién queda exento. *Usuarios → Acceso de Claude* lo avisa.
- No cambian la contraseña de la conexión (solo vale para el MCP), lo que acepta el MCP, los paquetes ni las herramientas. Para Novamira sigue haciendo falta `wp_connect_mcp_keep_default_server` si usa el servidor por defecto del adapter.

## 0.5.1 (sin publicar)

Mejoras vistas al revisar el plugin de posts `post-create-wwwarcelona` 0.7.6 (27/11/2026), a petición de Adrián.

- **`get-current-user` dice cuándo caduca la conexión** (`connection`: `expires`, `expires_at` en UTC y `days_left`; `expires: false` si no caduca). Así el agente puede avisar unos días antes en lugar de encontrarse el 401 `wp_connect_mcp_connection_expired` a mitad de una subida. Solo la conexión usada en la llamada.
- **`get-current-user` da datos básicos del sitio** (`site`): `timezone`, `gmt_offset`, `wordpress_version`, `yoast_active`, `elementor_active`, `elementor_pro_active` y `languages_plugin` (`wpml`, `polylang` o `none`). Hasta ahora el agente los leía del índice público de la API, que algunos plugins de seguridad bloquean.
- No cambian los permisos, los paquetes ni las demás herramientas.

## 0.5.0 (sin publicar)

Puntos 33, 12 y 31 de `post-create-wwwarcelona/docs/requisitos-wp-connect-mcp.md` (reunión del 24/11/2026 y piloto de la web de la agencia del 19 al 23/11/2026), a petición de Adrián.

- **Conectar sin que la contraseña pase por el chat** (punto 33). *Herramientas → Conectar con Claude* ya no muestra la contraseña ni da bloques de terminal: da un único texto para pegar en Claude Code con un **código de un solo uso** (10 minutos). El comando del texto lo canjea en la ruta nueva **`/wp-json/wp-connect-mcp/connect`**, que crea entonces la contraseña de aplicación y la devuelve, y la guarda con `claude mcp add` sin mostrarla. Si el texto queda en un historial o en un acta, ya no sirve. **Cambia la forma de conectar:** se quitan las pestañas *Mac y Linux*, *Windows (PowerShell)* y *Claude Code (chat)*, y los bloques «Alternativa: desde la terminal» del README.
- **Caducidad, renovar y revocar** (punto 33). Las conexiones caducan a los 30 días de crearse o renovarse (filtro `wp_connect_mcp_connection_days`; 0, sin caducidad): caducada, el MCP responde 401 `wp_connect_mcp_connection_expired` y sus enlaces de subida dejan de valer. Las que ya existen reciben los 30 días desde su primer uso tras actualizar. La tabla «Tus conexiones con Claude» muestra la caducidad y tiene botones **Renovar** y **Revocar**.
- **Nueva herramienta `prepare-content`** (punto 12; paquete *Escribir*, ampliado; 60 por hora): enlace de un solo uso para enviar el HTML de una entrada con `curl` a la ruta nueva **`/wp-json/wp-connect-mcp/content`**, sin pasarlo por el contexto del agente. El envío devuelve `content_ref` (1 hora, solo para ese usuario), que `create-post`, `update-post` y `create-translation` aceptan en lugar de `content`. Sustituye a la receta «Enviar el contenido desde un archivo», que necesitaba la contraseña.
- **`update-media` con `language` crea la versión de la imagen en ese idioma si aún no existe** (punto 31): otro adjunto que apunta al mismo archivo, sin copiarlo, conectado en WPML, y responde `created: true`. Sin probar con un WPML real.
- `prepare-upload` comparte con `prepare-content` los enlaces de un solo uso (`Support/UploadLink.php`) y también los anula si la conexión ha caducado.
- **Dependencias:** `wordpress/mcp-adapter` de `v0.7.1` a `v0.7.2` y `automattic/jetpack-autoloader` de `v6.0.3` a `v6.0.4`. Con la 0.7.2, el adapter valida la entrada contra el esquema antes del `permission_callback`: una llamada con datos mal formados recibe el error del esquema antes que `Permission denied`. El plugin no usa los filtros `mcp_adapter_pre_*` afectados. `composer audit` sin vulnerabilidades.
- Punto 32 (error crítico con Autor y Editor en la web de la agencia): revisado el código sin encontrar un error que dependa del rol; queda por reproducir en el sitio.

## 0.4.11 (sin publicar)

Pedido por Adrián el 17/11/2026: conectar sin usar la terminal.

- **Nueva pestaña «Claude Code (chat)»** en *Herramientas → Conectar con Claude*, junto a *Mac y Linux* y *Windows (PowerShell)*: un texto para pegar en el chat de Claude Code con el sitio, el endpoint, el nombre de la conexión, el usuario y la contraseña de aplicación (y la cabecera `Authorization: Basic` ya calculada). Pide a Claude que compruebe la contraseña con un `initialize` contra el MCP, que pregunte antes de sustituir una conexión que ya exista y que la guarde con `claude mcp add --transport http --scope user`, como los bloques de la terminal. La pestaña avisa de que la contraseña queda en el historial de esa conversación y de que no se pegue en ningún otro chat; no se abre sola (por defecto sigue la de la terminal del sistema).
- Los pasos «Pégalo en la terminal» y «pega la contraseña» solo se muestran con las pestañas de la terminal.
- No cambia el servidor ni ningún permiso.

## 0.4.10 (sin publicar)

Petición 30 de `post-create-wwwarcelona/docs/requisitos-wp-connect-mcp.md` (prueba 8, 16 y 17/11/2026: 6 imágenes WebP de un piloto, 884 KB, eran unos 1,2 MB de base64 que pasaban dos veces por el contexto del agente).

- **Nueva herramienta `prepare-upload`** (paquete *Escribir*, ampliado; límite de 60 por hora): con `filename`, `alt`, `title` y `post_id`, da un enlace de un solo uso que caduca a los 15 minutos y el comando `curl` para enviar el archivo tal cual, sin base64 y sin pasarlo por el contexto. La respuesta del envío es la de `upload-media`. El enlace va ligado al usuario, a su conexión y a esos datos; al recibir el archivo se vuelven a comprobar el paquete, `upload_files`, la conexión y la entrada propia, y se anota en el registro.
- **Nueva ruta `/wp-json/wp-connect-mcp/upload`** (POST o PUT), solo con el token del enlace en la cabecera `X-WP-Connect-Upload`. La contraseña de la conexión sigue valiendo solo para el MCP (403 en esta ruta).
- **`upload-media`** devuelve `file_hash` (MD5 del archivo recibido) y su descripción recomienda usarla solo con imágenes de hasta unos 60 KB. Comparte la validación con `prepare-upload`.
- Quien ya tiene *Escribir* recibe `prepare-upload` sin hacer nada. No cambia ningún otro permiso.

## 0.4.9 (sin publicar)

Punto 29 de `post-create-wwwarcelona/docs/requisitos-wp-connect-mcp.md` (prueba 6, 09 y 10/11/2026: tres borradores del piloto aparecieron publicados sin saber quién lo hizo).

- **`status_changed`** en `get-post`, `list-posts` y las respuestas que resumen entradas, solo en las propias: último cambio de estado (`from`, `to`, `date`, `user_id`, `user` y `via`: `mcp`, `wordpress`, `cron` u `other`). El plugin lo registra en cada cambio de estado de una entrada, venga del MCP, del escritorio o de la publicación programada, en un campo oculto. Los cambios anteriores a esta versión no constan (`null`).
- No cambia ningún permiso ni paquete.

## 0.4.8 (sin publicar)

Puntos 24 a 28 de `post-create-wwwarcelona/docs/requisitos-wp-connect-mcp.md` (peticiones de marketing del 10/11/2026: traducciones con WPML sin créditos de traducción automática). Probada fuera de WordPress con WPML simulado; falta probarla en un sitio con WPML.

- **Nueva herramienta `get-languages`** (paquete *Leer*, ampliado): plugin de idiomas (`wpml`, `polylang` o `none`) y su versión, idiomas activos con el de por defecto, editor de traducción de WPML (`ate`, `classic` o `wordpress`), si «Traducir todo automáticamente» está activo y si el usuario puede crear traducciones. Solo lectura.
- **Nueva herramienta `create-translation`** (paquete nuevo *Traducciones*, `traducciones-escritura`; límite de 30 por hora): crea la traducción de una entrada propia en otro idioma activo con los mismos campos que `create-post`, la conecta con el original en WPML y la marca como traducción manual completa. No crea trabajos de traducción ni gasta créditos. Una por idioma: si ya existe, error con su ID; se cambia con `update-post` (también `replace`). Las categorías deben ser del idioma de la traducción.
- **Idioma en las lecturas:** con WPML, `list-posts`, `list-categories`, `list-pages`, `list-published-posts` y `list-templates` aceptan `lang` (código o `all`; sin él, como antes), y las entradas, páginas, categorías y plantillas devueltas (también por `get-post`, `get-published`, `create-post`, `update-post` y `schedule-posts`) llevan `language` y `translations` (solo las versiones que el usuario puede ver). Sin WPML no cambia nada, salvo que `lang` da error.
- **`create-category` con `language` y `source_id`:** crea la traducción de una categoría, conectada con la original (mismo paquete *Categorías y etiquetas*). Si ya existe en ese idioma, la devuelve con `created: false`.
- **`update-media` con `language`:** cambia el `alt` y el título de la versión de una imagen propia en ese idioma (WPML Media Translation).
- El paquete *Traducciones* no se da a nadie automáticamente; quien tiene *Leer* recibe `get-languages`.

## 0.4.7 (sin publicar)

- Actualiza `automattic/jetpack-autoloader` de `v6.0.2` a `v6.0.3` y regenera los autoloaders versionados de `vendor/`.
- `wordpress/mcp-adapter` se mantiene en `v0.7.1` y `wordpress/php-mcp-schema` en `v0.2.0`.
- `composer audit` no encuentra vulnerabilidades ni paquetes abandonados.

## 0.4.6 (sin publicar)

Puntos 19 a 23 de `post-create-wwwarcelona/docs/requisitos-wp-connect-mcp.md` (reunión del 04/11/2026 y prueba del 05/11/2026).

- **`update-post` con `replace`:** sustituciones `{search, replace}` sobre el contenido guardado, en orden, sin reenviar el contenido entero. Cada búsqueda debe aparecer exactamente una vez; si una falla, no se cambia nada (`wp_connect_mcp_replace_not_unique`, con su número y cuántas veces aparece). No se admite junto a `content`. La respuesta trae `content_hash`, como siempre.
- **Nueva herramienta `list-templates`** (paquete nuevo *Plantillas de Elementor*, `plantillas-elementor`): plantillas guardadas de Elementor publicadas de tipo sección, contenedor o página, con `id`, `title`, `type`, `modified` y `shortcode`, sin su contenido.
- **Insertar plantillas guardadas en las entradas:** con ese paquete, `create-post` y `update-post` aceptan `<!-- wp:shortcode -->[elementor-template id="N"]<!-- /wp:shortcode -->` en el contenido, solo con el atributo `id` y solo de plantillas publicadas de esos tipos. **Cambia el comportamiento:** sin el paquete, añadir ese shortcode da error (`wp_connect_mcp_templates_not_allowed`), y con una plantilla no válida, `wp_connect_mcp_invalid_template`. Los que ya estaban en la entrada no se comprueban.
- **Nueva herramienta `update-media`** (paquete *Escribir*, ampliado): cambia el `alt` y el título de una imagen subida por el mismo usuario. Límite de 60 por hora.
- **Campo `reviewed_by`** en `create-post` y `update-post` (y en la respuesta de `get-post`): quién firma o revisa la entrada, para el E-E-A-T. Se guarda en el campo personalizado `wp_connect_mcp_reviewed_by` (filtro `wp_connect_mcp_reviewed_by_meta_key`) y no cambia el autor.
- La descripción del servidor MCP y la de `update-post` indican al agente que use `replace` para cambiar fragmentos.
- El paquete nuevo no se da a nadie automáticamente; quien tiene *Escribir* recibe `update-media`.

## 0.4.5 (sin publicar)

Peticiones de la reunión «Automatització IA Posts» (02/11/2026), recogidas en los puntos 15 a 18 de `post-create-wwwarcelona/docs/requisitos-wp-connect-mcp.md`.

- **Nueva herramienta `create-category`** (paquete nuevo *Categorías y etiquetas*, `categorias-escritura`): crea una categoría con `name`, `slug` y `parent`. Si ya existe una con ese slug, o con ese nombre bajo el mismo padre, devuelve la existente con `created: false`. Límite de 10 por hora.
- **Etiquetas (cambia el comportamiento):** `create-post` y `update-post` solo crean etiquetas nuevas si el usuario tiene el paquete *Categorías y etiquetas* o `manage_categories`. Si no, la operación se rechaza (`wp_connect_mcp_tags_not_found`) y el error dice qué etiquetas faltan.
- **Nuevas herramientas de lectura del sitio** (paquete nuevo *Leer el sitio*, `sitio-lectura`), para el enlazado interno. Solo devuelven contenido publicado y sin contraseña, de cualquier autor:
  - `list-pages`: páginas, sin el contenido;
  - `list-published-posts`: entradas, con categorías y extracto, sin el contenido;
  - `get-published`: por defecto solo el esquema (encabezados, enlaces y palabras); el contenido completo con `include_content: true`.
- **`get-current-user`** devuelve `version` (la del plugin) y `password_scope: "mcp"`.
- **Acceso a la API (cambia el comportamiento):** un usuario con algún paquete solo puede usar la API de WordPress por el MCP. Sus contraseñas de aplicación creadas a mano se rechazan en la API REST y en XML-RPC, y XML-RPC con su contraseña normal también (`wp_connect_mcp_api_blocked`). No hay excepción por usuario, y el rechazo queda en el registro. El escritorio no cambia. *Usuarios → Acceso de Claude* lo avisa.
- Los paquetes nuevos no se dan a nadie automáticamente: los otorga un administrador.

## 0.4.0 (sin publicar)

Cambios tras la tercera prueba con el plugin de Claude `post-create-wwwarcelona` (02/11/2026), en la que CrowdSec bloqueó la IP tras 10 `update-post` en paralelo.

- **Nueva herramienta `schedule-posts`** (paquete *Escribir*, ampliado): programa hasta 20 entradas propias en una sola llamada, cada una con su fecha. Valida todas antes de cambiar nada: si una no es propia, no existe, tiene una fecha pasada o está repetida, no programa ninguna y dice cuál falla. Exige `publish_posts` (Autor o superior). Responde con un resumen por entrada, sin contenido.
- **Límite por hora:** `schedule-posts` tiene su propio límite de 120, y cuenta cada entrada del lote, no cada llamada.
- **Descripción del servidor MCP y de `update-post`:** indican al agente que use `schedule-posts` para programar varias entradas y que no lance muchas llamadas en paralelo.
- **README:** cómo reconocer un bloqueo del cortafuegos (la respuesta es una página HTML) y qué hacer. El plugin no puede cambiar esa respuesta, porque no llega a WordPress.

## 0.3.1 (sin publicar)

Cambios tras la segunda prueba con el plugin de Claude `post-create-wwwarcelona` (02/11/2026).

- **Comprobar la conexión:** la página *Conectar con Claude*, sus dos bloques y los del README ya no dicen solo «escribe /mcp». Ahora piden preguntar a Claude con qué usuario está conectado a WordPress, porque en la app de escritorio `/mcp` solo dice cuántas conexiones hay. En la terminal, `/mcp` sigue sirviendo.
- **README:** nueva receta «Enviar el contenido desde un archivo» (en «Probar con curl»), para que un script local suba el contenido sin pasarlo por el contexto de Claude y lo compare con `content_hash`.

## 0.3.0 (sin publicar)

Seguridad: aplica la alternativa A de [docs/ALTERNATIVAS.md](docs/ALTERNATIVAS.md). Probada fuera de WordPress; falta probarla en el sitio antes de usarla en producción.

- **La contraseña de la conexión solo vale para el MCP.** Las creadas desde *Conectar con Claude* responden 403 (`wp_connect_mcp_password_scope`) en el resto de la API REST y en XML-RPC. El MCP solo acepta esas contraseñas: las creadas a mano en el perfil dan 403.
- **Paquetes por usuario:** *Leer*, *Escribir* y *Papelera*. Los otorga un administrador en la nueva página *Usuarios → Acceso de Claude*. Sin paquetes no se abre sesión ni se puede crear la conexión; con ellos, `tools/list` solo muestra sus herramientas. Al quitar todos los paquetes se revocan las conexiones del usuario. Al actualizar, quien ya tenía una conexión recibe los tres paquetes una sola vez.
- **Registro de uso:** herramientas usadas, accesos denegados y cambios de permisos, en *Usuarios → Acceso de Claude* (últimos 500, en la base de datos).
- **Límite por hora y usuario** en las herramientas que escriben (filtro `wp_connect_mcp_rate_limits`).
- **Servidor MCP por defecto del adapter desactivado** (`/wp-json/mcp/mcp-adapter-default-server`, con `execute-ability` y acceso con solo `read`). Se mantiene con el filtro `wp_connect_mcp_keep_default_server` (por ejemplo, para Novamira).
- `get-current-user` devuelve `packages`.
- `upload-media`: rechaza un envío demasiado grande antes de decodificarlo y las imágenes de más de 40 megapíxeles (filtro `wp_connect_mcp_max_upload_pixels`).
- **Página *Conectar con Claude*:**
  - muestra los paquetes del usuario;
  - propone revocar las conexiones anteriores (casilla marcada por defecto);
  - no crea nada si las contraseñas de aplicación no están disponibles;
  - valida también la dirección del sitio que se inserta en los comandos y deja de admitir `&` y `%`;
  - avisa de no pegar la contraseña si el comando se detiene antes.
- **Bloques de la terminal (página y README):**
  - mensaje claro con 403 (sin acceso);
  - `curl` recibe la contraseña por la entrada estándar (`-K -`), no como argumento;
  - los del README validan contra el MCP, no contra `wp/v2/users/me`, y rechazan direcciones `http://` salvo `localhost`.

## 0.2.2 (sin publicar)

No usar en producción, por el mismo motivo que la 0.2.1.

Cambios pedidos tras la primera prueba real con el plugin de Claude `post-create-wwwarcelona` (30–31/10/2026).

- **`get-template-status` ya no da falsos negativos:** reconoce todas las condiciones de Elementor Pro que cubren el blog (`include/archive`, `include/archive/post_archive`, categorías y etiquetas con o sin ID, `include/general`; en la entrada, `include/singular` e `include/singular/post`). Antes, una plantilla de Archivo con `include/archive` salía como inexistente. Nuevo campo `templates`, con todas las plantillas publicadas de cada tipo, sus condiciones y `covers_blog`.
- **`create-post` y `update-post` responden sin el contenido:** devuelven los campos de la entrada más `content_length`, `content_hash` (MD5), `headings` y `links`. Con el nuevo campo `return_content: true`, también el contenido. `get-post` no cambia.
- **Página *Conectar con Claude*:**
  - los comandos ya no llevan la contraseña: se muestra aparte, con su botón «Copiar» y el aviso de no pegarla en ningún chat;
  - hay un bloque para Mac y Linux y otro para Windows (PowerShell), en pestañas, que piden la contraseña sin mostrarla, la comprueban, preguntan antes de sustituir una conexión y la guardan en Claude Code. Deja de admitirse el Símbolo del sistema (cmd);
  - muestra destacados el usuario y el rol, avisa si el usuario puede gestionar entradas de otros y exige marcar una casilla de confirmación antes de crear la conexión.
- Bloque de Windows del README: lee la contraseña con `NetworkCredential`, que funciona igual en PowerShell 5.1 y 7.

## 0.2.1 (sin publicar)

No usar en producción: la contraseña de la conexión vale para toda la API REST de WordPress (ver «Seguridad y limitaciones conocidas» en el README).

- Nuevas tools `list-categories`, `get-current-user`, `get-template-status` y `upload-media`. La subida solo admite imágenes JPEG, PNG, WebP o GIF en base64, con límite de 2 MB por defecto y sin URLs remotas.
- `create-post` y `update-post` admiten `slug`, título SEO, metadescripción y frase clave de Yoast, e imagen destacada subida por el mismo usuario. `get-post` devuelve estos campos.
- `list-posts` devuelve categorías y enlace, y admite filtrar por categoría.
- Documentación de herramientas, permisos, campos, límites y pruebas actualizada para las nueve tools.

## 0.2.0 (sin publicar)

No usar en producción: la contraseña de la conexión vale para toda la API REST de WordPress (ver «Seguridad y limitaciones conocidas» en el README).

- **Nuevo nombre: WP Connect MCP** (`wp-connect-mcp`). Cambian la carpeta y el fichero principal (`wp-connect-mcp/wp-connect-mcp.php`), el endpoint (`/wp-json/wp-connect-mcp/mcp`), los nombres de las tools (`wp-connect-mcp-*`) y de las abilities (`wp-connect-mcp/*`), los códigos de error (`wp_connect_mcp_*`), el espacio de nombres (`WpConnectMcp\`) y el nombre de la conexión en Claude Code (`wp-connect-mcp-<dominio>`). Hay que instalarlo como plugin nuevo, borrar el anterior y volver a crear la conexión.
- Nueva tool `trash-post`: envía a la papelera (recuperable) una entrada propia, en cualquier estado, también publicada. Si el sitio tiene la papelera desactivada, no borra nada.
- `create-post` y `update-post` admiten `status: publish`: publican ahora entradas propias, si el usuario puede publicar (Autor o superior). Publicar una programada la publica con la fecha actual. Las propias publicadas se pueden despublicar (pasar a borrador o pendiente).
- `update-post` solo actúa sobre entradas creadas por el usuario de la conexión, sea cual sea su rol (antes, un Editor podía editar las de otros).
- El agente sigue sin borrar definitivamente, sin tocar entradas de otros usuarios y sin tocar páginas.
- Documentación: herramientas por rol («Quién puede usar cada herramienta»), qué permite la API de WordPress frente al plugin con la misma credencial, Elementor y restaurar desde la papelera.

## 0.1.0 (sin publicar)

Tag `v0.1.0`. No usar en producción, por el mismo motivo.

- Servidor MCP propio con cuatro tools: listar, leer, crear y editar entradas.
- El agente solo puede dejar entradas en borrador, pendientes o programadas; no publica, no borra y no toca páginas.
- Página *Herramientas → Conectar con Claude*: crea la conexión con un clic y muestra un comando de una línea para pegar en la terminal (Mac, Linux y Windows), con instrucciones en pantalla, el usuario para el que se crea y la lista de conexiones del usuario.
- Quien no puede editar entradas recibe siempre `Permission denied`, sin revelar si un ID existe.
- Probado en el sitio de pruebas: conexión, herramientas, creación, edición, programación, rechazos, usuarios Suscriptor y Autor, y tareas reales desde Claude Code conectado con la página.
- Documentación: campos de cada herramienta, permisos por rol, uso con Claude Code, cómo quitar una conexión, seguridad y limitaciones conocidas, y pruebas con `curl` y `php -r` sin dependencias extra.
