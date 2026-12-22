# WP Connect MCP

Plugin de WordPress que expone un servidor MCP propio para que Claude u otros agentes trabajen con **entradas (posts)** con permisos muy limitados.

## Qué puede hacer el agente

| Tool MCP | Qué hace |
|---|---|
| `wp-connect-mcp-list-posts` | Lista entradas editables por el usuario (búsqueda, estado, paginación). |
| `wp-connect-mcp-list-categories` | Lista categorías con sus IDs, jerarquía y enlaces. |
| `wp-connect-mcp-get-post` | Lee una entrada: contenido sin procesar, extracto, estado, fechas, categorías y etiquetas. En las propias, quién cambió el estado por última vez (`status_changed`). |
| `wp-connect-mcp-get-current-user` | Indica el usuario, sus roles, las capacidades relevantes y los paquetes de herramientas que tiene otorgados. Desde la 0.5.1, también cuándo caduca la conexión (`connection`) y datos básicos del sitio (`site`): zona horaria, versión de WordPress y si están activos Yoast, Elementor, Elementor Pro y WPML o Polylang. |
| `wp-connect-mcp-get-template-status` | Comprueba si hay plantillas publicadas de Elementor Pro que se aplican a la entrada y al archivo del blog, y lista todas las de cada tipo con sus condiciones. |
| `wp-connect-mcp-create-post` | Crea una entrada como borrador, pendiente, programada o publicada. Devuelve un resumen sin el contenido. |
| `wp-connect-mcp-update-post` | Modifica solo los campos indicados de una entrada creada por el usuario; también la publica. Puede cambiar solo unos fragmentos del contenido (`replace`) sin reenviarlo entero. Devuelve un resumen sin el contenido. |
| `wp-connect-mcp-schedule-posts` | Programa a la vez hasta 20 entradas creadas por el usuario, cada una con su fecha. Si alguna no se puede programar, no cambia ninguna. |
| `wp-connect-mcp-upload-media` | Sube una imagen en base64, opcionalmente adjunta a una entrada propia. Solo para imágenes pequeñas (hasta unos 60 KB): el base64 pasa entero por el contexto del agente. |
| `wp-connect-mcp-prepare-upload` | Da un enlace de un solo uso para subir una imagen con `curl` sin pasarla por el contexto del agente; responde como `upload-media`. |
| `wp-connect-mcp-prepare-content` | Da un enlace de un solo uso para enviar el contenido de una entrada desde un archivo con `curl`, sin pasarlo por el contexto del agente; el envío devuelve `content_ref` para `create-post`, `update-post` o `create-translation`. |
| `wp-connect-mcp-update-media` | Cambia el texto alternativo y el título de una imagen subida por el usuario. Con WPML, también los de su versión en otro idioma, que crea si aún no existe. |
| `wp-connect-mcp-find-media` | Busca imágenes de *Medios* por nombre de archivo (id, URL, tamaño, alt y autor), sin cambiar nada: las del usuario y, con *Medios compartidos*, también las de otros. Con `check_usage`, dice si cada imagen propia se usa en el sitio. |
| `wp-connect-mcp-trash-post` | Envía a la papelera una entrada creada por el usuario, también si ya está publicada. |
| `wp-connect-mcp-create-category` | Crea una categoría de entradas; si ya existe con ese slug (o con ese nombre bajo el mismo padre), devuelve la existente. |
| `wp-connect-mcp-list-pages` | Lista las páginas publicadas (id, título, URL y padre), sin el contenido. |
| `wp-connect-mcp-list-published-posts` | Lista las entradas publicadas de cualquier autor (id, título, URL, categorías y extracto), sin el contenido. |
| `wp-connect-mcp-get-published` | Lee una entrada o página publicada: por defecto solo su esquema (encabezados, enlaces y palabras); el contenido, si se pide. |
| `wp-connect-mcp-list-templates` | Lista las plantillas guardadas de Elementor publicadas (sección, contenedor o página) con su shortcode, para insertarlas en una entrada propia (por ejemplo, un CTA). |
| `wp-connect-mcp-get-languages` | Indica el plugin de idiomas (WPML, Polylang o ninguno), los idiomas activos, el editor de traducción de WPML, si traduce automáticamente y si el usuario puede crear traducciones. |
| `wp-connect-mcp-create-translation` | Solo con WPML: crea la traducción de una entrada propia en otro idioma, conectada con el original y marcada como traducción manual, con el texto que envía el agente y sin traducción automática ni créditos. |

Con WPML, las herramientas que listan aceptan `lang` y las que devuelven entradas, páginas, categorías, plantillas o imágenes añaden su `language` y sus `translations` (ver «Idiomas (WPML)» más abajo).

Cada tool es una ability de WordPress con el mismo nombre y `/` tras el prefijo `wp-connect-mcp` (`wp-connect-mcp/list-posts`, etc.), en la categoría `wp-connect-mcp`. Solo se exponen en el servidor `/wp-json/wp-connect-mcp/mcp`, y cada usuario solo ve y usa las de los **paquetes** que le haya dado un administrador (ver «Dar y quitar acceso»).

### Quién puede usar cada herramienta

Para usar una herramienta hacen falta dos cosas: el **paquete** que la contiene, otorgado por un administrador en *WP Connect → Acceso de Claude*, y el **rol** adecuado (tabla de abajo).

| Paquete | Herramientas |
|---|---|
| **Leer** (`posts-lectura`) | `list-posts`, `list-categories`, `get-post`, `get-current-user`, `get-template-status`, `get-languages` |
| **Escribir** (`posts-escritura`) | `create-post`, `update-post`, `schedule-posts`, `upload-media`, `prepare-upload`, `prepare-content`, `update-media`, `find-media` (solo sus imágenes) |
| **Papelera** (`posts-papelera`) | `trash-post` |
| **Categorías y etiquetas** (`categorias-escritura`) | `create-category`. Además, con este paquete `create-post` y `update-post` pueden asignar etiquetas que aún no existen (se crean). |
| **Leer el sitio** (`sitio-lectura`) | `list-pages`, `list-published-posts`, `get-published`: solo lo publicado, de cualquier autor (lo mismo que ve un visitante). Para el enlazado interno. |
| **Traducciones** (`traducciones-escritura`) | `create-translation` (solo con WPML). La traducción creada es una entrada propia más: se edita, programa y envía a la papelera con las herramientas de *Escribir* y *Papelera*. |
| **Medios compartidos** (`medios-compartidos`) | `find-media` con las imágenes de todos los usuarios (`only_mine: false`). Además, con este paquete `create-post`, `update-post` y `create-translation` pueden usar como `featured_image` una imagen subida por otro usuario (por ejemplo, subida a mano a *Medios*). No permite cambiar esas imágenes: `update-media` sigue solo con las propias. |
| **Plantillas de Elementor** (`plantillas-elementor`) | `list-templates`. Además, con este paquete `create-post` y `update-post` pueden añadir al contenido plantillas guardadas con `[elementor-template id="N"]` (solo las publicadas de tipo sección, contenedor o página). |

Sin ningún paquete, el usuario no puede crear la conexión ni abrir sesión MCP (403). Desde la 0.5.8, un administrador al que nadie ha asignado paquetes los tiene todos (ver «Dar y quitar acceso»). Con paquetes, `tools/list` solo muestra las herramientas de esos paquetes, y las demás dan `Permission denied`.

| Tool | Comprobación | Colaborador | Autor | Editor y Administrador |
|---|---|---|---|---|
| `list-posts` | `edit_posts` | Solo las suyas | Solo las suyas | Las de todos |
| `list-categories` | `edit_posts` | Sí | Sí | Sí |
| `get-post` | `edit_posts` y `edit_post` sobre la entrada | Solo las suyas no publicadas | Solo las suyas | Cualquiera |
| `get-current-user` | `edit_posts` | Sí | Sí | Sí |
| `get-template-status` | `edit_posts` | Sí | Sí | Sí |
| `create-post` | `edit_posts`; para programar o publicar, `publish_posts` | Sí, sin programar ni publicar | Sí, también programar y publicar | Sí, también programar y publicar |
| `update-post` | `edit_posts`, que la entrada sea suya y `edit_post`; para programar o publicar, `publish_post` | Solo las suyas no publicadas, sin programar ni publicar | Solo las suyas: también programar, publicar y despublicar | Solo las suyas |
| `schedule-posts` | `edit_posts` y `publish_posts`; cada entrada, suya y con `edit_post` y `publish_post` | No | Solo las suyas | Solo las suyas |
| `upload-media`, `prepare-upload` | `upload_files`; con `post_id`, además entrada propia y `edit_post` (en `prepare-upload`, al pedir el enlace y otra vez al recibir el archivo) | No por defecto | Sí | Sí |
| `prepare-content` | `edit_posts` (al pedir el enlace y otra vez al recibir el archivo) | Sí | Sí | Sí |
| `update-media` | `upload_files`, que la imagen la haya subido el usuario y `edit_post` sobre ella | No por defecto | Solo las suyas | Solo las suyas |
| `find-media` | `edit_posts` y `upload_files`; sin *Medios compartidos*, solo las imágenes del usuario | No por defecto | Las suyas; con el paquete, todas | Las suyas; con el paquete, todas |
| `trash-post` | `delete_posts`, que la entrada sea suya y `delete_post` | Solo las suyas no publicadas | Solo las suyas, también publicadas | Solo las suyas |
| `create-category` | `edit_posts` (y el paquete; no exige `manage_categories`) | Sí | Sí | Sí |
| `list-pages`, `list-published-posts`, `get-published` | `edit_posts`; solo contenido publicado y sin contraseña | Sí | Sí | Sí |
| `list-templates` | `edit_posts`; solo plantillas publicadas | Sí | Sí | Sí |
| `get-languages` | `edit_posts` | Sí | Sí | Sí |
| `create-translation` | Como `update-post` sobre el original (`edit_posts`, que sea suyo y `edit_post`); para programar o publicar la traducción, `publish_posts` | Solo de las suyas no publicadas, sin programar ni publicar | Solo de las suyas | Solo de las suyas |

- Un **Suscriptor** no puede usar ninguna: todas dan `Permission denied`, sin revelar si un ID existe.
- **Modificar y borrar, solo entradas propias**, también para Editores y Administradores. Leer y listar sí incluye las de otros cuando el rol lo permite.
- Lo de «no publicadas» del Colaborador lo impone WordPress, no el plugin: un Colaborador no puede editar ni borrar sus entradas una vez publicadas.
- Asignar categorías y etiquetas exige además la capacidad de asignarlas (la tienen todos estos roles por defecto). Asignar etiquetas que no existen (y que, por tanto, se crean) exige además el paquete *Categorías y etiquetas* o `manage_categories`.
- Si el sitio cambia los roles o sus capacidades (por ejemplo, con un plugin de roles), manda lo que tenga el usuario, no el nombre del rol.

Campos de cada herramienta (Claude los ve con su descripción en `tools/list`):

| Tool | Campos |
|---|---|
| `list-posts` | `search` (texto en título y contenido), `status` (lista de `draft`, `pending`, `future`, `publish`; por defecto todos), `category` (ID), `per_page` (1–50, por defecto 20), `page`, `lang`. Devuelve también `link` y `categories`; ordena por última modificación. |
| `list-categories` | `search`, `per_page` (1–100, por defecto 100), `page`, `lang`. |
| `get-post` | `id` (obligatorio). |
| `get-current-user` | Sin campos. Devuelve `connection` (`expires`, `expires_at` en UTC y `days_left`; `null` si no caduca) y `site` (`timezone`, `gmt_offset`, `wordpress_version`, `yoast_active`, `elementor_active`, `elementor_pro_active`, `languages_plugin`: `wpml`, `polylang` o `none`). `scheduled_date` sin desfase se interpreta en `site.timezone`. |
| `get-template-status` | Sin campos. |
| `create-post` | `title` (obligatorio), `slug`, `content` o `content_ref`, `excerpt`, `status`, `scheduled_date`, `categories`, `tags`, `seo_title`, `seo_description`, `focus_keyword`, `featured_image`, `reviewed_by`, `return_content`. |
| `update-post` | `id` (obligatorio), cualquiera de los campos de `create-post` y `replace` (en lugar de `content` o `content_ref`). Solo cambia los que se envían. |
| `schedule-posts` | `posts` (obligatorio): lista de 1 a 20 `{id, scheduled_date}`, sin IDs repetidos. |
| `upload-media` | `filename` y `data` (base64) obligatorios; `alt`, `title` y `post_id` opcionales. |
| `prepare-upload` | `filename` obligatorio (con extensión `.jpg`, `.jpeg`, `.png`, `.webp` o `.gif`); `alt`, `title` y `post_id` opcionales. |
| `prepare-content` | `file` (opcional: ruta del archivo, solo para escribirla en el comando `curl`; por defecto `post.html`). |
| `update-media` | `id` (obligatorio), `alt` y `title` (al menos uno), `language` (solo WPML: cambia la versión de la imagen en ese idioma y la crea si no existe). |
| `find-media` | `search` (en el nombre del archivo, por ejemplo `seguro-hogar`), `only_mine` (por defecto `true`; `false` solo amplía con *Medios compartidos*), `check_usage` (por defecto `false`), `per_page` (1–50, por defecto 20; con `check_usage`, como mucho 20), `page`, `lang`. Ordena de la más reciente a la más antigua. |
| `trash-post` | `id` (obligatorio). |
| `create-category` | `name` (obligatorio, máximo 200 caracteres), `slug`, `parent` (ID de una categoría existente), `language` y `source_id` (solo WPML, juntos: traducción de la categoría `source_id`). |
| `list-pages` | `search`, `parent` (ID; 0 para las de primer nivel), `per_page` (1–100, por defecto 20), `page`, `lang`. Ordena por orden de menú y título. |
| `list-published-posts` | `search`, `category` (ID), `per_page` (1–100, por defecto 20), `page`, `lang`. Ordena de la más reciente a la más antigua. |
| `get-published` | `id` (obligatorio), `include_content` (por defecto `false`). |
| `list-templates` | `search` (en el título), `type` (`section`, `container` o `page`), `per_page` (1–100, por defecto 50), `page`, `lang`. |
| `get-languages` | Sin campos. |
| `create-translation` | `source_id`, `language` y `title` (obligatorios) y los demás campos de `create-post`. |

- `content`: HTML o marcado de bloques; se filtra con las etiquetas permitidas en entradas.
- `content_ref` (desde la 0.5.0): en lugar de `content`, el que devuelve el envío de `prepare-content` (ver más abajo). Vale 1 hora y solo para el usuario que envió el archivo; se puede usar más de una vez en esa hora. Se filtra igual que `content`. No se admite junto a `content` (`wp_connect_mcp_invalid_content_ref`) ni a `replace`. Si no existe, ha caducado o es de otro usuario, `wp_connect_mcp_content_ref_invalid`.
- `replace` (solo `update-post`): lista de 1 a 100 sustituciones `{search, replace}` sobre el contenido guardado, aplicadas en orden. Cada `search` debe aparecer **exactamente una vez** en el contenido tal como está en ese momento (con el HTML y las entidades guardados, por ejemplo `&amp;`); si una no aparece o aparece más de una vez, no se cambia nada y el error dice cuál falla y cuántas veces aparece (`wp_connect_mcp_replace_not_unique`). No se admite junto a `content` ni a `content_ref`. El resultado se filtra como `content`, y `content_hash` de la respuesta permite comparar con la copia local. Sirve para añadir enlaces internos o cambiar un párrafo enviando unos cientos de bytes en lugar del texto entero.
- **Plantillas guardadas de Elementor en el contenido:** con el paquete *Plantillas de Elementor*, `content` (o `replace`) puede añadir `<!-- wp:shortcode -->[elementor-template id="N"]<!-- /wp:shortcode -->` con el ID de una plantilla de `list-templates`. Solo se acepta esa forma exacta (solo el atributo `id`) y solo plantillas publicadas, sin contraseña, de tipo sección, contenedor o página; si no, error `wp_connect_mcp_invalid_template`. Sin el paquete, añadir ese shortcode da `wp_connect_mcp_templates_not_allowed`. Los que ya estaban en la entrada no se vuelven a comprobar. El shortcode lo pinta Elementor Pro al mostrar la entrada; los demás shortcodes no cambian (los trata WordPress como en el editor).
- `reviewed_by`: quién firma o revisa la entrada (texto plano, máximo 150 caracteres; vacío lo quita), para el E-E-A-T. No cambia el autor: se guarda en el campo personalizado `wp_connect_mcp_reviewed_by`, que la plantilla de Elementor puede mostrar con la etiqueta dinámica «Campo personalizado». Para usar un campo que el sitio ya tenga (por ejemplo, de ACF), filtro `wp_connect_mcp_reviewed_by_meta_key` (no admite campos protegidos, con guion bajo). `get-post`, `create-post` y `update-post` lo devuelven.
- `status`: `draft` (por defecto), `pending`, `future` o `publish`. `publish` publica ahora: si la entrada estaba programada, se publica con la fecha y hora actuales. No se admite junto a `scheduled_date`.
- `scheduled_date`: ISO 8601, en el futuro (por ejemplo, `2026-10-28T09:00:00+01:00`). Sin zona horaria se usa la del sitio. Implica `future`.
- `categories`: IDs de categorías existentes (las nuevas se crean antes con `create-category`). `tags`: nombres. Las que no existen solo se crean si el usuario tiene el paquete *Categorías y etiquetas* o `manage_categories`; si no, la operación se rechaza entera (`wp_connect_mcp_tags_not_found`) y el error dice cuáles faltan. Las dos listas sustituyen a las actuales.
- `slug`: se sanea con las reglas de WordPress; si ya existe, WordPress lo hace único.
- `seo_title` (máximo 70 caracteres), `seo_description` (máximo 160) y `focus_keyword`: se guardan en los campos de Yoast SEO. Si Yoast no está activo, la operación se rechaza con un error claro.
- `featured_image`: ID de una imagen subida por el mismo usuario de la conexión; `0` la quita. Con el paquete *Medios compartidos* (desde la 0.5.5) y `upload_files`, también una imagen subida por otro usuario, como la que se elige en la biblioteca de *Medios* del escritorio; sin él, `wp_connect_mcp_not_own_media`. Para encontrar el ID de una imagen subida a mano, `find-media`.
- Respuesta de `create-post` y `update-post`: los mismos campos que `get-post` salvo `content`, más `content_length` (caracteres), `content_hash` (MD5 del contenido guardado), `headings` (número de encabezados) y `links` (número de enlaces). Si `content_hash` coincide con el MD5 del contenido enviado, ha llegado entero y el filtro no ha quitado nada. Si el agente copió el contenido de un fichero en la llamada, el MD5 se calcula sin el salto de línea final del fichero, que el agente no reenvía (`php -r 'echo md5(rtrim(file_get_contents($argv[1]), "\n")), PHP_EOL;' post.html`): `md5sum` del fichero entero daría «distinto» con el contenido intacto. Si se envía con `prepare-content` (el fichero tal cual), vale `md5sum`. Con `return_content: true` devuelven también `content`. Así, subir un lote no repite cada texto de ida y de vuelta.
- `schedule-posts`: valida todas las entradas antes de tocar ninguna. Si una falla (no es propia, no existe, fecha pasada, repetida, privada), no programa nada y el error dice qué ID falla y por qué. Más de 20 se rechazan antes de buscar ninguna. Si todas son válidas, responde con `posts` (resumen de cada una: `id`, `title`, `status`, `date`…) y `failed` (las que WordPress no pudo guardar después de validarlas; normalmente vacía). Una entrada publicada que se programa deja de verse hasta su nueva fecha, igual que con `update-post`.
- **Varias entradas, una llamada.** Muchas llamadas seguidas o en paralelo pueden hacer saltar el cortafuegos del sitio (CrowdSec, Wordfence, Cloudflare), que bloquea la IP de quien las hace: en el sitio de pruebas pasó tras 10 `update-post` en paralelo (02/11/2026). No pasa siempre (el 03/11/2026 otras 10 en paralelo no lo hicieron saltar), así que una vez sin bloqueo no demuestra que sea seguro. Para programar un lote, `schedule-posts`; para subirlo, llamadas en serie. La descripción del servidor MCP se lo indica al agente.
- `status_changed` (en `get-post`, `list-posts` y las respuestas de `create-post`, `update-post`, `schedule-posts` y `create-translation`, solo en entradas propias): último cambio de estado de la entrada, con `from`, `to`, `date`, `user_id`, `user` (nombre visible) y `via`: `mcp` (este MCP), `wordpress` (el escritorio, el editor o la API con otra credencial), `cron` (la publicación de una programada) u `other`. `null` si no consta: se registra desde la 0.4.9, en cada cambio de estado de una entrada venga de donde venga (campo oculto `_wp_connect_mcp_status_changed`), y solo se guarda el último. Sirve para saber, por ejemplo, quién publicó un borrador que el agente había dejado sin publicar. En las entradas de otros no aparece.
- `get-template-status`: para `single_post` y `archive`, `exists`, `id`, `title` y `conditions` indican la plantilla que se aplica al blog, y `templates` lista todas las publicadas de ese tipo con sus condiciones y `covers_blog`. Cubren el blog, en el archivo, las condiciones de Elementor `include/general`, `include/archive` (todos los archivos), `include/archive/post_archive` y las de categorías y etiquetas (con o sin ID); en la entrada, `include/general`, `include/singular` y `include/singular/post`. Una exclusión amplia del mismo grupo (por ejemplo, `exclude/archive`) lo anula. Las plantillas solo de autor, fecha, búsqueda, una entrada concreta o una categoría de entradas aparecen en `templates` con `covers_blog: false`.
- `create-category`: responde `id`, `name`, `slug`, `parent`, `link` y `created`. Si ya existe una categoría con ese slug (el enviado o el que sale del nombre), o con el mismo nombre bajo el mismo padre, devuelve esa con `created: false` y no crea otra: se puede repetir sin duplicar.
- **Leer el sitio** (`list-pages`, `list-published-posts`, `get-published`): solo entradas y páginas publicadas y sin contraseña, de cualquier autor. Borradores, privadas, con contraseña, otros tipos o IDs inexistentes dan el mismo error («No existe ningún contenido publicado…»), sin revelar si el ID existe. Las listas no llevan el contenido. `get-published` devuelve por defecto el esquema: `headings` (`level`, `text`), `links` (`href`, `text`, `internal`: relativo o del mismo dominio, con o sin `www.`), `word_count`, `excerpt` (el manual o las primeras 40 palabras), y `categories` en las entradas; con `include_content: true`, también `content`. Así el enlazado lee unos cientos de bytes por página en lugar del texto entero, y pide el contenido solo para buscar un ancla. `built_with_elementor: true` avisa de que el contenido es la copia en HTML que guarda Elementor, que puede no reflejar el último cambio. `list-posts` y `get-post` no cambian: son para las entradas que el usuario puede editar.
- `update-media`: solo imágenes subidas por el mismo usuario; las de otros dan el mismo error que un ID inexistente. No cambia el archivo ni el contenido de las entradas que la usan: si el `alt` también está escrito en una etiqueta `<img>` del contenido, hay que cambiarlo ahí con `update-post` (`replace`).
- `find-media`: responde `media` (`id`, `url`, `filename`, `title`, `alt`, `mime_type`, `width`, `height`, `filesize`, `date`, `author_id`, `author`, `own`), `shared` (si incluye imágenes de otros), `total` y `total_pages`. Solo imágenes. Con `check_usage: true`, cada imagen propia lleva `in_use` (si se usa como destacada o en el contenido, también el de Elementor, de cualquier entrada, página u otro tipo, en cualquier estado salvo revisiones) y `used_in` (las entradas que la usan y que el usuario puede editar; puede haber más). En las de otros, `in_use` es `null`. Cuenta también las versiones por idioma de WPML que comparten el archivo. Es aproximado a favor de «en uso»: un archivo cuyo nombre empieza igual (`foto` y `foto-2`) cuenta, y no mira widgets, opciones del tema ni campos personalizados que no sean de Elementor. Sirve para retirar a mano las copias sin uso: el plugin no borra medios (en WordPress, enviar una imagen a la papelera suele borrarla definitivamente).
- `list-templates`: responde `templates` (`id`, `title`, `type`, `modified`, `shortcode`), `total`, `total_pages` y `elementor_active`. Solo las plantillas guardadas (*Plantillas → Plantillas guardadas*) publicadas de tipo sección, contenedor o página: no las de cabecera, pie, entrada o archivo del Theme Builder (esas las comprueba `get-template-status`). No devuelve su contenido.
- **Idiomas (WPML).** `get-languages` responde `plugin` (`wpml`, `polylang` o `none`), `version`, `default_language`, `languages` (`code`, `name`, `english_name`, `locale`, `default`), `translation_editor` (`ate`, `classic`, `wordpress` o `null`), `automatic_translation` (si «Traducir todo automáticamente» está activo; `null` si no se sabe) y `can_create_translations`. Con Polylang solo da los idiomas: las traducciones y `lang` son solo para WPML.
  - `lang` (en `list-posts`, `list-categories`, `list-pages`, `list-published-posts` y `list-templates`): código de un idioma activo o `all`. Sin enviarlo, como siempre: WPML devuelve solo el idioma por defecto. Un idioma no activo da `wp_connect_mcp_invalid_language`, y `lang` sin WPML, `wp_connect_mcp_no_languages`.
  - `language` y `translations`: con WPML, cada entrada, página, categoría, plantilla o imagen devuelta lleva su idioma y las demás versiones por idioma (`{"en": 123}`). Solo las que el usuario puede ver con esa herramienta: en las de entradas editables, las publicadas o las que puede editar; en *Leer el sitio* y `list-templates`, solo las publicadas. Sin WPML no aparecen.
  - `create-translation`: el original debe ser una entrada propia con idioma en WPML, y `language` un idioma activo distinto del suyo. Las `categories` deben ser del idioma de la traducción (si no, `wp_connect_mcp_category_language` dice cuál es la equivalente o que hay que crearla). Si ya hay una versión en ese idioma, `wp_connect_mcp_translation_exists` con su ID (`existing_id`): se cambia con `update-post` (también `replace`). La crea en ese idioma, la une al grupo del original (`wpml_set_element_language_details`, con el idioma del original como origen) y la marca como traducción manual: en el original, «traducir con el editor de WordPress», y si WPML tiene un estado de traducción para ella, «completa» y sin actualización pendiente. No crea trabajos de traducción ni gasta créditos. Si WPML no la conecta, la envía a la papelera y da error. Responde como `create-post`, con `language`, `translations` y `source_id`. La fecha la pone el agente: para que salga a la vez que el original, la misma `scheduled_date`.
  - `create-category` con `language` y `source_id`: crea la categoría en ese idioma y la conecta con la original. Si ya tiene versión en ese idioma, devuelve esa con `created: false`. El `parent`, del mismo idioma. Mismo paquete y límite que crear una categoría.
  - `update-media` con `language`: cambia el `alt` o el título de la versión de la imagen en ese idioma. La imagen del `id` debe ser del usuario; la versión, editable por él. **Si aún no hay versión en ese idioma (desde la 0.5.0), la crea** como WPML Media Translation: otro adjunto del mismo usuario que apunta al mismo archivo (no lo copia, para no ocupar más espacio), conectado al grupo de traducción de la original, y responde `created: true`. Si las imágenes no se traducen en el sitio (la imagen no tiene idioma en WPML), error claro, como antes. Sin probar con un WPML real: comprobar en *WPML → Traducción de medios* que la versión aparece conectada y que WPML Media no crea copias de más.
  - **Si WPML tiene «Traducir todo automáticamente»** (`automatic_translation: true`), WPML puede enviar a traducir el original al publicarlo, con créditos, por su cuenta. El plugin no lo provoca ni lo puede impedir: avisar a quien gestione WPML.
- `upload-media` solo admite JPEG, PNG, WebP y GIF reales, no solo por extensión; máximo 2 MB y 40 megapíxeles por defecto. Rechaza un envío demasiado grande antes de decodificarlo. No admite URLs remotas para evitar SSRF. Los límites se cambian con los filtros `wp_connect_mcp_max_upload_bytes` y `wp_connect_mcp_max_upload_pixels`. Responde `id`, `url`, `filename`, `alt`, `width`, `height` y `file_hash` (MD5 del archivo recibido, para compararlo con `md5sum` del local). **Tamaño recomendado por esta vía: hasta unos 60 KB.** El base64 ocupa un tercio más que el archivo y pasa dos veces por el contexto del agente (al leerlo y al enviarlo): 6 imágenes WebP de 884 KB en total son unos 1,2 MB de base64, unos 180.000 tokens. Para las demás, `prepare-upload`.
- **`prepare-upload` (subir sin pasar por el contexto, desde la 0.4.10).** Con los datos de la imagen (`filename`, `alt`, `title`, `post_id`), responde `upload_url`, `method` (`POST`), `headers` (el token en `X-WP-Connect-Upload` y `Content-Type: application/octet-stream`), `filename` (el saneado, con el que se guarda), `max_bytes`, `expires_at`, `curl`, el comando listo para ejecutar desde la carpeta de la imagen (si está en otra, cambiar la ruta tras `@`), y `curl_powershell` (desde la 0.5.7), el mismo comando con `curl.exe` para PowerShell:

  ```text
  curl -sS -H 'X-WP-Connect-Upload: …' -H 'Content-Type: application/octet-stream' --data-binary '@foto.webp' 'https://example.com/wp-json/wp-connect-mcp/upload'
  ```

  El archivo va tal cual, sin base64, y el agente solo ve la respuesta: el mismo JSON que `upload-media`, con HTTP 201, o un error JSON (`code`, `message`). Se comprueba como siempre: tipo real de la imagen, 2 MB y 40 megapíxeles. Su `id` sirve para `featured_image`, y su `url` para el contenido.
  - **El enlace vale una vez y caduca a los 15 minutos.** Se consume al recibir el archivo, aunque luego falle (imagen no válida, demasiado grande…): para reintentar, otro `prepare-upload`. Un enlace por imagen.
  - **Va ligado al usuario, a su conexión y a los datos pedidos:** el envío no puede cambiar el nombre, el `alt`, el título ni la entrada. Al recibir el archivo se vuelve a comprobar que el usuario conserva el paquete *Escribir* y `upload_files`, que la conexión con la que se pidió el enlace sigue existiendo (revocarla anula sus enlaces) y, con `post_id`, que la entrada sigue siendo suya.
  - **La credencial es el token, no la contraseña:** `curl` no lleva la contraseña de la conexión, que sigue sin valer fuera del MCP (con ella, la ruta de subida da 403). El token se guarda en el sitio solo como huella (SHA-256), en un transitorio.
  - Si el sitio bloquea la API REST a quien no ha iniciado sesión (algunos plugins de seguridad lo hacen), hay que permitir la ruta `/wp-json/wp-connect-mcp/upload`. El límite de tamaño del servidor web (por ejemplo, `client_max_body_size` de nginx) también se aplica.
- **`prepare-content` (enviar el contenido sin pasarlo por el contexto, desde la 0.5.0).** Igual que `prepare-upload`, pero para el HTML de una entrada. Responde `upload_url`, `method`, `headers` (el token en `X-WP-Connect-Upload` y `Content-Type: text/html; charset=utf-8`), `max_bytes`, `expires_at`, `curl` y `curl_powershell` (desde la 0.5.7, con `curl.exe`):

  ```text
  curl -sS -H 'X-WP-Connect-Upload: …' -H 'Content-Type: text/html; charset=utf-8' --data-binary '@post.html' 'https://example.com/wp-json/wp-connect-mcp/content'
  ```

  El envío responde (HTTP 201) `content_ref`, `content_hash` (MD5 del archivo recibido, igual que `md5sum` del fichero entero), `content_length` y `expires_at`. Después, `create-post`, `update-post` o `create-translation` con `content_ref` en lugar de `content`: la respuesta trae el `content_hash` de lo guardado, que coincide si el filtro no ha quitado nada.
  - El enlace vale una vez y caduca a los 15 minutos; va ligado al usuario y a su conexión. Al recibir el archivo se vuelve a comprobar el paquete *Escribir*, `edit_posts` y que la conexión sigue existiendo y sin caducar.
  - Máximo 1 MB (filtro `wp_connect_mcp_max_content_bytes`), en UTF-8 y no vacío. El contenido se guarda en el sitio 1 hora, en un transitorio, y solo lo puede usar ese usuario.
  - Si el sitio bloquea la API REST a quien no ha iniciado sesión, hay que permitir la ruta `/wp-json/wp-connect-mcp/content`.
- Cualquier otro campo (por ejemplo, `post_type` o `author`) se rechaza.

Límites:

- Solo el tipo `post`; páginas y tipos personalizados se rechazan.
- **Publica solo entradas propias.** Estados permitidos: `draft`, `pending`, `future` (programada, con `scheduled_date` futura) y `publish`. Programar y publicar exigen que el usuario pueda publicar (Autor o superior); un Colaborador solo deja borradores y pendientes.
- En entradas propias ya publicadas se puede editar el contenido, que cambia en directo, y también cambiar su estado: volver a borrador o pendiente la despublica. En entradas privadas se puede editar el contenido, pero no su estado ni su fecha.
- **Solo modifica, publica y borra entradas propias** (las creadas por el usuario de la conexión), aunque su rol permita tocar las de otros: las demás dan «Solo se pueden modificar o borrar las entradas creadas por este usuario». Leer y listar sí incluye las de otros si el rol lo permite.
- **Borrar es enviar a la papelera**: una persona puede restaurar la entrada desde el escritorio. Vuelve como borrador y sin programar, aunque estuviera programada o publicada: para que salga hay que volver a programarla o publicarla. Vale para cualquier estado: si la entrada estaba publicada, deja de verse en el sitio al momento. Un Colaborador no puede borrar sus entradas ya publicadas (WordPress no se lo permite). Si el sitio tiene la papelera desactivada (`EMPTY_TRASH_DAYS` a 0), no se borra nada.
- No borra definitivamente ni toca páginas, usuarios, ajustes, plugins o temas. Solo sube imágenes del usuario autenticado y no edita ni borra imágenes de otros. El servidor expone como mucho estas veintiuna tools, no las meta-tools de descubrimiento. Crear categorías, leer páginas y listar plantillas no cambia esto: no se editan páginas, plantillas ni categorías existentes, ni se borra ninguna.
- **El servidor MCP por defecto del adapter queda desactivado** (`/wp-json/mcp/mcp-adapter-default-server`, con `execute-ability` y acceso con solo `read`). Novamira no lo necesita: lleva su propia copia del adapter y sus propios servidores (`/wp-json/mcp/novamira`). Si otro plugin del sitio lo necesita, se mantiene con `add_filter('wp_connect_mcp_keep_default_server', '__return_true');` en un plugin propio o mu-plugin.
- **Límite por hora y usuario** en las herramientas que escriben: `create-post` 200, `create-translation` 200, `update-post` 400, `schedule-posts` 120 entradas (cuenta cada entrada del lote, no cada llamada), `upload-media` 60, `prepare-upload` 400 (cuenta cada enlace pedido; cada enlace sube una imagen), `prepare-content` 400, `update-media` 400, `trash-post` 30 y `create-category` 10. Los contadores se reinician a cada hora en punto (UTC), no una hora después del primer uso. Al superarlo, la herramienta responde que se ha alcanzado el máximo. Se cambian con el filtro `wp_connect_mcp_rate_limits`; con 0, esa herramienta queda sin límite. Ejemplo para un mu-plugin: `add_filter('wp_connect_mcp_rate_limits', fn($l) => array_merge($l, ['wp-connect-mcp/create-post' => 0]));`.
- **Registro de uso:** cada herramienta usada, cada acceso denegado y cada cambio de permisos queda anotado (fecha, usuario, acción, ID y resultado) y se ve en *WP Connect → Acceso de Claude*. Se guardan los últimos 500 movimientos en la base de datos, no en `debug.log`.
- Cada acción respeta las capacidades del usuario de WordPress (`edit_posts`, `edit_post`, `delete_posts`, `delete_post`, `publish_post`, asignar categorías y etiquetas). Sin `edit_posts` (por ejemplo, un Suscriptor) todas las herramientas responden `Permission denied`, sin revelar si un ID existe.
- Las sesiones MCP van ligadas al usuario que las abre: no se pueden usar con las credenciales de otro.
- El contenido se filtra con `wp_kses_post`, también para administradores.

## Requisitos

- WordPress 6.9 o superior (Abilities API en el núcleo).
- PHP 7.4 o superior.
- HTTPS y Application Passwords activos.

El paquete `wordpress/mcp-adapter` va incluido en `vendor/` y se carga con el autoloader de Jetpack. Si otro plugin trae una versión más nueva del adapter, se usa esa. Al cargarse como librería, el adapter deja un aviso de deprecación en el log de WordPress.

## Instalación

1. Copiar la carpeta del plugin a `wp-content/plugins/wp-connect-mcp/`, **con `vendor/` incluido** (no hace falta Composer en el servidor).
2. Activarlo en *Plugins*. Si WordPress es anterior a 6.9, aparece un aviso y el plugin no hace nada.
3. Crear el usuario que va a usar Claude (ver «Conexión») y darle acceso en *WP Connect → Acceso de Claude*.
4. Conectarlo desde *WP Connect → Conectar con Claude*, entrando con ese usuario.

Para actualizar, basta con subir los ficheros cambiados; no hay que reactivar el plugin. Al pasar a la 0.3.0, quien ya tenía una conexión creada desde la página recibe los tres paquetes de entonces una sola vez (queda en el registro de uso como «(sistema)»), así que sus conexiones siguen funcionando. Las contraseñas creadas a mano en el perfil dejan de valer para el MCP. Al pasar a la 0.4.5, nadie recibe los paquetes nuevos automáticamente, y los usuarios con paquetes dejan de poder usar la API de WordPress con contraseñas creadas a mano o por XML-RPC. Al pasar a la 0.4.6, nadie recibe *Plantillas de Elementor*; quien tiene *Escribir* puede usar además `update-media`. Al pasar a la 0.5.0, las conexiones que ya existen siguen funcionando y caducan a los 30 días de su primer uso tras actualizar; quien tiene *Escribir* recibe `prepare-content`; y la página de conexión deja de mostrar la contraseña y los bloques de la terminal. Al pasar a la 0.5.2, los administradores con paquetes recuperan sus contraseñas de aplicación creadas a mano (Novamira) y XML-RPC.

## Conexión

El usuario con el que se conecta Claude determina lo que puede hacer (detalle por herramienta en «Quién puede usar cada herramienta»):

| Rol | Qué puede hacer Claude |
|---|---|
| **Colaborador** | Crear, editar y enviar a la papelera sus propias entradas mientras no estén publicadas, como borrador o pendientes. No puede programar ni publicar. |
| **Autor** | Lo mismo, y además programar, publicar y despublicar sus entradas, y editar y enviar a la papelera las programadas y publicadas. Solo ve y edita sus propias entradas: las de otros usuarios dan `Permission denied`. |
| **Editor** | Ver las entradas de cualquier usuario; editar, programar, publicar y borrar solo las suyas. |
| **Administrador** | Lo mismo que el Editor. No recomendado: si la credencial se filtra, es la de un administrador. |
| **Suscriptor** | Nada: todas las herramientas dan `Permission denied`. |

Ningún rol permite a Claude borrar definitivamente ni tocar entradas de otros usuarios a través de este plugin. Lo recomendable es un usuario propio para Claude, con rol Autor si puede publicar (o Colaborador si una persona debe revisarlo y publicarlo todo), no el de una persona ni el de un administrador.

### Dar y quitar acceso

Lo hace un administrador (capacidad `promote_users`) en **WP Connect → Acceso de Claude**:

- una fila por usuario que puede editar entradas, con una casilla por paquete (*Leer*, *Escribir*, *Papelera*, *Categorías y etiquetas*, *Leer el sitio*, *Plantillas de Elementor*, *Traducciones*, *Medios compartidos*), sus conexiones con el último uso y quién hizo el último cambio y cuándo;
- **los administradores (`manage_options`) tienen todos los paquetes por defecto** desde la 0.5.8, para conectarse sin pasar antes por esta página: mientras nadie guarde los suyos, la columna «Último cambio» dice «Todos, por ser administrador». Al guardar otros paquetes para un administrador (también ninguno), valen los guardados. Se desactiva con `add_filter('wp_connect_mcp_admin_all_packages', '__return_false');`;
- los demás usuarios no tienen acceso por defecto (los paquetes *Categorías y etiquetas* y *Leer el sitio*, de la 0.4.5, y *Plantillas de Elementor*, de la 0.4.6, tampoco se dan a quien ya tenía los otros). Al pasar a la 0.4.6, quien tiene *Escribir* recibe con él `update-media`, y al pasar a la 0.5.5, `find-media` (solo sus imágenes). *Medios compartidos* (0.5.5) tampoco se da a nadie;
- **un usuario con algún paquete solo puede usar la API de WordPress a través del MCP**: sus contraseñas de aplicación creadas a mano y XML-RPC dejan de funcionar (ver «Seguridad y limitaciones conocidas»). Puede seguir entrando en el escritorio. **Los administradores (`manage_options`) quedan fuera** desde la 0.5.2: pueden tener paquetes y usar a la vez Novamira u otra integración con sus contraseñas;
- al quitar todos los paquetes a un usuario, **se revocan también sus conexiones** con Claude (sus contraseñas creadas desde la página);
- debajo, el **registro de uso**: los últimos 100 movimientos.

Para un usuario de marketing que usa el plugin de Claude de posts, lo normal es *Leer* + *Escribir*, *Leer el sitio* para el enlazado interno, *Categorías y etiquetas* solo si debe poder crear categorías o etiquetas nuevas, *Plantillas de Elementor* si los posts llevan un CTA u otro bloque de una plantilla guardada, *Medios compartidos* si alguien sube imágenes a mano a *Medios* para que Claude las ponga como destacadas, y *Papelera* solo si debe poder retirar entradas.

Endpoint: `https://<sitio>/wp-json/wp-connect-mcp/mcp` (es un dato, no un comando).

### Conectar Claude Code desde el escritorio

Para cualquier persona, también si no es informática. No hay que saber ni copiar ninguna contraseña, ni abrir la terminal.

1. Entrar en el WordPress con el usuario que va a usar Claude.
2. Ir a **WP Connect → Conectar con Claude**, comprobar el usuario y el rol que muestra, marcar la casilla «Sí, crear la conexión para…» y pulsar **Crear conexión**.
3. Pulsar **Copiar** en el texto que aparece y pegarlo en Claude Code (app de escritorio, pestaña Code, o la terminal), en la carpeta donde se trabaja. Claude ejecuta el comando del texto (si pide permiso, aceptarlo) y dice si ha ido bien.
4. Abrir una sesión nueva de Claude Code (las que ya estaban abiertas no ven el sitio) y preguntarle «¿Con qué usuario estás conectado a WordPress?»: debe decir el usuario de la conexión. En la terminal, `/mcp` también muestra el sitio conectado, con las herramientas de sus paquetes; en la app de escritorio, `/mcp` solo dice cuántas conexiones hay.

Si el usuario no tiene ningún paquete, la página lo dice y no ofrece el botón: hay que pedir acceso a un administrador. La página explica estos mismos pasos en pantalla.

Qué hace la página por dentro (desde la 0.5.0):

- **Código de un solo uso, no la contraseña.** «Crear conexión» no crea todavía la contraseña de aplicación: guarda un código aleatorio (32 caracteres) ligado al usuario, que caduca a los 10 minutos, y lo pone en el texto. En el sitio solo queda su huella (SHA-256), en un transitorio. La página no muestra nunca la contraseña.
- **El comando del texto**, en dos versiones que hacen lo mismo (desde la 0.5.7): un bloque `bash <<'EOF' … EOF` para la herramienta Bash de Claude Code (Mac, Linux y Windows con Git Bash) y un bloque `& { … }` para PowerShell (Windows sin Git Bash; vale para Windows PowerShell 5.1 y PowerShell 7, con `curl.exe`, que traen Windows 10 y 11). El texto pide ejecutar solo uno. Cada uno:
  1. comprueba que existen `claude` y `curl` (`curl.exe` en PowerShell, porque allí `curl` a secas es `Invoke-WebRequest`);
  2. si ya hay una conexión con ese nombre, se para sin gastar el código (`YA_EXISTE`) y Claude pregunta si se sustituye; con un sí, repite el comando con `REPLACE` en `si`;
  3. envía el código por POST a `/wp-json/wp-connect-mcp/connect` (cabecera `X-WP-Connect-Code`);
  4. comprueba la credencial recibida con un `initialize` contra el MCP, pasándola a `curl` por la entrada estándar;
  5. la guarda con `claude mcp add --transport http --scope user`, sin imprimirla. Solo muestra `OK: …` o `ERROR: …` en lenguaje llano (código usado o caducado, sin acceso, petición bloqueada por el servidor, sin plugin, sin red, Claude Code no puede guardar).

  Sin dependencias aparte de `claude`, `curl` y `sed` (en PowerShell, `claude` y `curl.exe`): ni `php` ni `jq`. En PowerShell el JSON del `initialize` va en un archivo temporal, que se borra al terminar, porque Windows PowerShell 5.1 quita las comillas de los argumentos de los programas. El texto pide a Claude que no muestre la cabecera, no la busque en su configuración y no use otras conexiones para esto.
- **El canje** (`/wp-json/wp-connect-mcp/connect`, solo POST): borra el código antes de seguir (un solo uso, también si dos envíos llegan a la vez), vuelve a comprobar que el usuario existe, tiene algún paquete y `edit_posts` y que las contraseñas de aplicación están disponibles, revoca las conexiones anteriores si se marcó la casilla, crea la contraseña («Claude Code · fecha», con el identificador del plugin, `ConnectPage::APP_ID`) y devuelve la cabecera `Authorization` lista, con `Cache-Control: no-store`. Lo anota en el registro. Código inválido, usado o caducado: 401 `wp_connect_mcp_connect_code_invalid`; sin acceso: 403 `wp_connect_mcp_no_access`.
- **La contraseña solo vale para el MCP:** en el resto de la API REST (`wp/v2`, `batch`, también `/connect`) y en XML-RPC responde 403. Y el MCP solo acepta contraseñas creadas por el plugin.
- **Si el texto se filtra después de usarlo** (historial de la conversación, una transcripción), no sirve: el código ya está gastado o caducado, y la credencial no aparece en él.
- **Revocar las anteriores:** la casilla «Revocar mis conexiones anteriores con Claude al conectar» viene marcada; se desmarca solo para usar Claude en varios equipos.
- **Caducidad:** cada conexión caduca a los 30 días de crearla o renovarla (filtro `wp_connect_mcp_connection_days`; 0, sin caducidad). Caducada, el MCP responde 401 `wp_connect_mcp_connection_expired` y sus enlaces de `prepare-upload` y `prepare-content` dejan de valer. Desde la 0.5.1, `get-current-user` da los días que quedan (`connection.days_left`), para avisar antes. Las creadas antes de la 0.5.0 reciben los 30 días desde su primer uso tras actualizar.
- **Tus conexiones con Claude:** la página lista las del usuario con su creación, último uso y caducidad, y botones **Renovar** (30 días más, solo con algún paquete) y **Revocar** (deja de funcionar al momento). Solo actúan sobre conexiones del propio usuario creadas por el plugin. La página recuerda revocar la conexión al terminar el trabajo o si el usuario es temporal.
- **Nombre de la conexión:** `wp-connect-mcp-` más el dominio con guiones (por ejemplo, `wp-connect-mcp-example-com`).
- **Si no están disponibles las contraseñas de aplicación** (sitio sin HTTPS o desactivadas por un plugin de seguridad), la página lo explica y no ofrece el botón.
- **Usuario de la conexión:** siempre el que ha entrado en WordPress. La página lo muestra destacado (nombre, usuario y rol) antes de pulsar y al crear el texto, porque Claude actuará en su nombre, y pide marcar la casilla «Sí, crear la conexión para *usuario* (*rol*)» (comprobada también en el servidor).
- **Roles amplios:** si el usuario puede gestionar entradas de otros (`edit_others_posts`), la página lo advierte y recomienda un usuario propio para Claude con rol Autor.
- **Caracteres raros:** si el nombre de usuario o las direcciones tienen caracteres que el comando no admite (fuera de letras, números, espacio, `_ . @ -` en el usuario), la página no crea el código y pide ayuda a soporte técnico.
- **Dónde está y quién la ve:** desde la 0.5.7, en el menú propio **WP Connect** del escritorio (primera opción, «Conectar con Claude»), para cualquier usuario con `edit_posts`. Debajo, «Acceso de Claude», solo para administradores (`promote_users`). Antes estaban en *Herramientas* y en *Usuarios*; los enlaces antiguos (`tools.php?page=wp-connect-mcp` y `users.php?page=wp-connect-mcp-access`) llevan a las páginas nuevas.

Contrapartida de seguridad: la credencial queda en `~/.claude.json` del equipo, como con cualquier conexión de Claude Code. Es una contraseña de aplicación revocable, que caduca, solo vale para ese usuario y para el MCP, con sus paquetes, y no da acceso al escritorio.

**Desde la 0.5.0 no hay bloques de terminal para pegar a mano** (*Mac y Linux*, *Windows (PowerShell)*) ni texto con la contraseña (los dos bloques del texto los ejecuta Claude): la página ya no muestra la contraseña, y las creadas a mano en el perfil no entran en el MCP. Una carpeta con un hook que bloquee llamadas a `/wp-json/` debe dejar pasar `/wp-json/wp-connect-mcp/connect`, además del endpoint del MCP.

#### Detalles para técnicos

- **`--scope user`:** el sitio queda disponible en todas las carpetas, guardado solo en ese equipo (`~/.claude.json`, que contiene la credencial en texto plano). No usar `--scope local` (solo vale en la carpeta desde la que se ejecuta) ni `--scope project` (escribe la credencial en un `.mcp.json` del repositorio).
- **Sin ficheros:** el comando va en el texto en lugar de distribuirse como script; no hay que repartir ni actualizar ficheros.
- **Sesión MCP:** Claude Code la gestiona solo.
- **Para quitar una conexión del equipo:** `claude mcp list` muestra el nombre y `claude mcp remove` seguido del nombre la borra.

## Uso con Claude Code

Con el sitio conectado, se le pide a Claude en lenguaje normal. Por ejemplo:

- «Lista mis últimas 5 entradas en example.com.»
- «Crea un borrador titulado "Novedades de octubre" con este texto: …»
- «Programa la entrada 2470 para el lunes a las 9:00.»
- «Cambia el extracto de la entrada 1439.»
- «Publica ahora la entrada 2501.»
- «Borra el borrador que acabas de crear, me he equivocado de título.»

Claude pide permiso antes de usar cada herramienta (salvo que se haya autorizado de forma permanente). Si se le pide tocar una entrada de otro usuario, o publicar con un Colaborador, responde que no puede: el plugin lo rechaza. Lo que envía a la papelera se puede restaurar desde *Entradas → Papelera*.

Las fechas sin zona horaria se interpretan en la zona del sitio (*Ajustes → Generales*). Las entradas programadas se publican solas a su hora con el cron de WordPress, que se ejecuta cuando alguien visita el sitio.

### Aviso por correo al publicarse una entrada programada

Desde la 0.5.5, en *WP Connect → Conectar con Claude*, «Aviso por correo al publicarse una entrada programada». **Desde la 0.5.6 viene desactivado:** se activa con la casilla «Activar el aviso por correo» y hasta 5 direcciones separadas por comas (al menos una para activarlo). Sin la casilla no se envía nada, aunque haya direcciones guardadas, y al desactivarlo se conservan. Cuando una entrada programada del usuario pasa a publicada (por el cron de WordPress o porque alguien la publica), el sitio envía con `wp_mail` un correo a esas direcciones con el título, la dirección, la fecha y si lleva imagen destacada. Al programar no se envía nada, y no se envía si el usuario ya no tiene paquetes. Cada envío queda en el registro de uso (`publish-notice`). Cada usuario configura solo el suyo; Claude no puede activarlo ni cambiar las direcciones. Depende del cron (en sitios con pocas visitas, la entrada y el correo pueden llegar con unos minutos de retraso) y de que el sitio envíe correo (SMTP).

### Quitar una conexión

1. En la terminal: `claude mcp list` muestra el nombre (por ejemplo, `wp-connect-mcp-example-com`) y `claude mcp remove "wp-connect-mcp-example-com"` la borra del equipo.
2. En WordPress: *WP Connect → Conectar con Claude*, botón **Revocar** de la conexión en «Tus conexiones con Claude». Sin este paso, la credencial sigue siendo válida (hasta que caduque) aunque se haya quitado del equipo.
3. Un administrador puede cortar todas las conexiones de un usuario quitándole todos los paquetes en *WP Connect → Acceso de Claude*.

## Seguridad y limitaciones conocidas

- **La contraseña de la conexión solo vale para el MCP** (desde la 0.3.0): en `wp/v2`, `batch` y XML-RPC responde 403 (`wp_connect_mcp_password_scope`), y el MCP rechaza las contraseñas creadas a mano. Hasta la 0.2.2 valía para toda la API REST y permitía saltarse los límites del plugin.
- **Un usuario con acceso de Claude solo usa la API por el MCP** (desde la 0.4.5; desde la 0.5.2, salvo los administradores): si tiene algún paquete, sus contraseñas de aplicación creadas a mano se rechazan en la API REST y en XML-RPC (`wp_connect_mcp_api_blocked`), y XML-RPC con su contraseña normal también. El rechazo queda en el registro (una vez por usuario y hora). No cambia el escritorio: puede entrar en `wp-admin`, ver la vista previa de sus borradores y usar el editor, que trabaja con la sesión del navegador. Dejan de funcionar las aplicaciones que usen contraseñas de aplicación de ese usuario (por ejemplo, la app móvil de WordPress): si otra integración necesita la API, debe usar otro usuario. **Excepción para administradores (0.5.2):** quien puede `manage_options` conserva sus contraseñas creadas a mano y XML-RPC aunque tenga paquetes, para poder usar Novamira u otras integraciones con el mismo usuario; ya controla el sitio desde el escritorio, así que el bloqueo no lo limitaba. Se cambia con el filtro `wp_connect_mcp_api_exempt` (`add_filter('wp_connect_mcp_api_exempt', '__return_false');` vuelve a bloquear también a los administradores). La contraseña de la conexión sigue valiendo solo para el MCP, y el MCP sigue sin aceptar contraseñas creadas a mano. No cubre plugins de autenticación de terceros (JWT, OAuth, Basic Auth con la contraseña normal): si el sitio los tiene, revisar con sistemas. Análisis en [docs/ALTERNATIVAS.md](docs/ALTERNATIVAS.md) e informe para sistemas en [docs/INFORME-SEGURIDAD.md](docs/INFORME-SEGURIDAD.md).
- **Rutas propias fuera del MCP:** `/wp-json/wp-connect-mcp/connect` (0.5.0), `/wp-json/wp-connect-mcp/upload` (0.4.10) y `/wp-json/wp-connect-mcp/content` (0.5.0). Ninguna acepta la contraseña de la conexión (403) ni da acceso a otra cosa: cada una solo acepta su token o código de un solo uso, que se guarda como huella. `/connect` canjea el código de la página (10 minutos, ligado al usuario) por una conexión nueva; quien vea el texto antes de que se use puede crear esa conexión en nombre del usuario, que la ve en «Tus conexiones con Claude» y puede revocarla. `/content` recibe el HTML de `prepare-content` con las mismas reglas que `/upload`.
- **Ruta de subida de imágenes** (`/wp-json/wp-connect-mcp/upload`, desde la 0.4.10): No acepta la contraseña de la conexión (403) ni ningún usuario con sesión: solo un token de un solo uso que da `prepare-upload` a un usuario ya conectado, que caduca a los 15 minutos y está ligado a ese usuario, a su conexión y a una imagen concreta. Al recibir el archivo repite las comprobaciones de paquete, rol, conexión y entrada, y lo anota en el registro. El token pasa por el contexto del agente y por el comando `curl`; quien lo vea en esos 15 minutos puede subir esa imagen, y nada más, en nombre del usuario.
- **Paquetes por usuario:** sin paquetes no hay acceso; con ellos, solo sus herramientas. Desde la 0.5.8, los administradores tienen todos mientras nadie guarde los suyos (filtro `wp_connect_mcp_admin_all_packages`): Claude puede actuar como un administrador sin que nadie le haya dado acceso expresamente, aunque solo sobre sus propias entradas. Se imponen en el servidor, no en las skills de Claude. Ver «Dar y quitar acceso».
- **Credencial en los argumentos de `claude mcp add`:** al guardar la conexión, la cabecera `Authorization` (usuario y contraseña en base64) va como argumento de `claude` durante un instante, así que en equipos con auditoría de procesos (EDR, Sysmon, auditd) puede quedar en sus registros. La comprobación con `curl` del comando ya la pasa por la entrada estándar. Si sistemas lo considera un riesgo, revocar la conexión tras configurar el equipo y crear otra.
- **Elementor:** `get-template-status` solo comprueba si existen plantillas publicadas aplicables al blog, y `list-templates` lista las plantillas guardadas; ninguna lee ni modifica su contenido. Ni el plugin ni la API de WordPress editan el diseño de Elementor (se guarda en `_elementor_data`, que no está en la API). Insertar una plantilla en una entrada (`[elementor-template id="N"]`) exige el paquete *Plantillas de Elementor* y solo admite plantillas publicadas de sección, contenedor o página, así que una entrada no puede mostrar un borrador ni una plantilla privada. Quien tiene el paquete sí puede mostrar en sus entradas cualquiera de esas plantillas publicadas, también las creadas por otros: es lo que pide el CTA, y por eso va en un paquete aparte. Los demás shortcodes del contenido no los comprueba el plugin, igual que no lo hace el editor de WordPress para un Autor.
- **WPML:** el plugin lee los grupos de traducción de la tabla `icl_translations` y escribe con las acciones públicas de WPML. Para marcar la traducción como manual guarda en el original la opción de WPML «traducir con el editor de WordPress» (`_wpml_post_translation_editor_native`) y, si existe, cambia su fila de `icl_translation_status` a completa. Solo toca entradas propias y categorías nuevas: no modifica traducciones ni categorías ajenas, ni crea trabajos de traducción. Sin probar todavía en un sitio con WPML.
- **Yoast SEO:** se escriben sus metadatos de título, descripción y frase clave. No se simula la puntuación del editor de Yoast; el análisis se recalcula al abrir o guardar la entrada en WordPress.

- **Otras conexiones al mismo sitio:** el límite de «no tocar entradas de otros» solo vale para este plugin. Si el mismo Claude Code tiene también otra conexión con más permisos (por ejemplo, Novamira o un conector de claude.ai), podría publicar o borrar por esa vía. Para que el límite sea real, quien use esta conexión no debe tener otras al mismo sitio.
- **Publicar sin revisión:** con un Autor o superior, Claude puede publicar y modificar en directo sus entradas sin que nadie las revise. Si una persona debe revisar antes de publicar, conectar con un Colaborador.
- **Categorías y etiquetas:** con el paquete *Categorías y etiquetas*, un Autor o Colaborador puede crear categorías y etiquetas, más de lo que le permite WordPress por `wp/v2` (exige `manage_categories`). Es a propósito, controlado por el paquete y con un límite de 10 categorías por hora. Sin el paquete, solo se asignan etiquetas existentes.
- **Medios compartidos** (desde la 0.5.5): con el paquete, `find-media` lista las imágenes de todos los usuarios (nombre del archivo, URL, alt y autor) y `featured_image` acepta una de otro usuario. Es lo que ya ve y puede elegir en la biblioteca de *Medios* del escritorio un rol con `upload_files`, y se exige ese permiso. No permite cambiar ni borrar imágenes ajenas. Sin el paquete, `find-media` solo da las propias. `check_usage` solo mira las propias y, de las entradas que las usan, solo devuelve las que el usuario puede editar.
- **Aviso por correo** (desde la 0.5.5; desactivado por defecto desde la 0.5.6): si el propio usuario lo activa en «Conectar con Claude», el sitio envía correos a las direcciones que escribe (hasta 5, validadas), solo cuando se publica una entrada programada suya. No es una herramienta del MCP: el agente no puede cambiar las direcciones ni enviar correos. Un usuario con paquetes podría poner direcciones de otras personas; el correo solo lleva datos de una entrada ya publicada.
- **Leer el sitio:** con *Leer el sitio*, cualquier rol con `edit_posts` lee lo publicado de todos los autores, incluido el contenido de las páginas. Es información pública; no da acceso a borradores, privadas ni contenido con contraseña de otros.
- **Credencial en el equipo:** queda en `~/.claude.json` (no en el historial de la terminal ni en el de la conversación: ni la página ni el comando la muestran). Es revocable, caduca y solo vale para el MCP de ese usuario.
- **Caducidad:** desde la 0.5.0, 30 días desde que se crea o renueva (ver «Conexión»).
- **Datos del sitio en `get-current-user`** (desde la 0.5.1): zona horaria, versión de WordPress y si están activos Yoast, Elementor, Elementor Pro y WPML o Polylang. Es lo que ya enseñan el índice público de la API (`/wp-json/`), el feed o el escritorio a quien tiene `edit_posts`; sin rutas, ajustes ni la lista completa de plugins.
- **Log de WordPress:** si el sitio tiene `WP_DEBUG_LOG` activo, comprobar que `wp-content/debug.log` no se puede descargar desde internet. En `example.com` sí se podía; es un problema del sitio, no del plugin.
- **Cortafuegos del sitio:** si un WAF (CrowdSec, Wordfence, Cloudflare) bloquea la IP, la respuesta no llega a WordPress, así que el plugin no puede cambiarla: Claude recibe la página HTML del cortafuegos en lugar de JSON. Hay que esperar a que se levante el bloqueo o pedir a sistemas que lo levante, y no reintentar en bucle. Para evitarlo, `schedule-posts` y llamadas en serie (ver «Varias entradas, una llamada»).
- **Aviso de deprecación:** el adapter MCP incluido deja un aviso en el log en cada petición. No afecta al funcionamiento.

## Probar con curl

El transporte HTTP del adapter funciona con sesión, en tres pasos: abrir sesión (`initialize`), confirmarla (`notifications/initialized`) y hacer las peticiones. Todas van por POST al mismo endpoint, con Basic Auth y Application Password. A partir del segundo paso se envían las cabeceras `Mcp-Session-Id` y `MCP-Protocol-Version`.

Solo hacen falta `curl` y `php` (para leer el JSON); no hay que instalar `jq` ni nada más.

La credencial tiene que ser la de una conexión creada desde *WP Connect → Conectar con Claude* (las contraseñas creadas a mano en el perfil dan 403 en el MCP) y el usuario necesita algún paquete en *WP Connect → Acceso de Claude*. Como la página ya no muestra la contraseña, se lee la cabecera `Authorization` de la conexión guardada en `~/.claude.json`, dentro de `php -r` y sin mostrarla. Se pasa a `curl` con `-K <(auth)`, por la entrada estándar, para que no aparezca en la lista de procesos (`ps`) ni en los registros de auditoría del equipo.

El paso 0 comprueba que la contraseña **no** sirve fuera del MCP: debe dar 403 con `wp_connect_mcp_password_scope`. Si da 200, el plugin no está limitando la contraseña.

```bash
SITE="https://example.com"
read -r -p "Nombre de la conexión en Claude Code (claude mcp list): " NAME
AUTH=$(php -r '$c = json_decode(file_get_contents(getenv("HOME") . "/.claude.json"), true); echo $c["mcpServers"][$argv[1]]["headers"]["Authorization"] ?? "";' "$NAME")
[ -n "$AUTH" ] && echo "Credencial leída (no se muestra)." || echo "No hay ninguna conexión con ese nombre."
MCP="$SITE/wp-json/wp-connect-mcp/mcp"
PV="2025-11-25"
auth() { printf 'header = "Authorization: %s"\n' "$AUTH"; }

# 0. La contraseña no debe servir fuera del MCP: debe dar 403 y wp_connect_mcp_password_scope
curl -sS -o /dev/null -w '%{http_code}\n' "$SITE/wp-json/wp/v2/users/me" -K <(auth)
curl -sS "$SITE/wp-json/wp/v2/users/me" -K <(auth); echo

# 1. Abrir sesión y guardar el ID
curl -sS -D headers.txt "$MCP" -K <(auth) \
  -H "Content-Type: application/json" -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"'"$PV"'","capabilities":{},"clientInfo":{"name":"curl","version":"1.0"}}}'
SID=$(grep -i '^mcp-session-id:' headers.txt | awk '{print $2}' | tr -d '\r')

# 2. Confirmar la sesión
curl -sS "$MCP" -K <(auth) \
  -H "Content-Type: application/json" -H "Accept: application/json, text/event-stream" \
  -H "Mcp-Session-Id: $SID" -H "MCP-Protocol-Version: $PV" \
  -d '{"jsonrpc":"2.0","method":"notifications/initialized"}'

# 3. Listar herramientas: solo las de los paquetes del usuario (las veintiuna, con los ocho paquetes)
curl -sS "$MCP" -K <(auth) \
  -H "Content-Type: application/json" -H "Accept: application/json, text/event-stream" \
  -H "Mcp-Session-Id: $SID" -H "MCP-Protocol-Version: $PV" \
  -d '{"jsonrpc":"2.0","id":2,"method":"tools/list"}' \
  | php -r '$r = json_decode(stream_get_contents(STDIN), true); foreach ($r["result"]["tools"] ?? [] as $t) echo $t["name"], PHP_EOL; if (isset($r["error"])) print_r($r["error"]);'
```

Para llamar a una herramienta, con la misma sesión:

```bash
curl -sS "$MCP" -K <(auth) \
  -H "Content-Type: application/json" -H "Accept: application/json, text/event-stream" \
  -H "Mcp-Session-Id: $SID" -H "MCP-Protocol-Version: $PV" \
  -d '{"jsonrpc":"2.0","id":3,"method":"tools/call","params":{"name":"wp-connect-mcp-list-posts","arguments":{"per_page":5}}}' \
  | php -r 'echo json_encode(json_decode(stream_get_contents(STDIN)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;'
```

Para no repetir cabeceras en cada llamada, se puede definir esta función en la terminal (con la sesión ya abierta). Muestra `OK`, `RECHAZADO` o `ERROR JSON-RPC`:

```bash
mcp_call() {
  curl -sS "$MCP" -K <(auth) \
    -H "Content-Type: application/json" -H "Accept: application/json, text/event-stream" \
    -H "Mcp-Session-Id: $SID" -H "MCP-Protocol-Version: $PV" \
    -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"'"$1"'","arguments":'"$2"'}}' \
  | php -r '$r = json_decode(stream_get_contents(STDIN), true); $res = $r["result"] ?? null;
    if (!$res) { echo "ERROR JSON-RPC: ", json_encode($r["error"] ?? $r, JSON_UNESCAPED_UNICODE), PHP_EOL; exit; }
    if (!empty($res["isError"])) { echo "RECHAZADO: ", $res["content"][0]["text"] ?? "", PHP_EOL; exit; }
    $p = $res["structuredContent"]; echo "OK: ", $p["id"] ?? "", " ", $p["status"] ?? "", " ", $p["date"] ?? "", PHP_EOL;'
}

mcp_call wp-connect-mcp-create-post '{"title":"Prueba MCP"}'
mcp_call wp-connect-mcp-update-post '{"id":123,"status":"publish"}'          # Autor: OK ... publish. Colaborador: RECHAZADO
WHEN=$(date -d '+10 minutes' +%Y-%m-%dT%H:%M:%S%:z)
mcp_call wp-connect-mcp-update-post '{"id":123,"scheduled_date":"'"$WHEN"'"}' # debe dar OK ... future
mcp_call wp-connect-mcp-trash-post '{"id":123}'                                # debe dar OK 123 trash
```

`schedule-posts` responde con una lista, así que se lee aparte (con dos entradas propias, por ejemplo 123 y 124):

```bash
WHEN=$(date -d '+1 day' +%Y-%m-%dT09:00:00%:z)
curl -sS "$MCP" -K <(auth) \
  -H "Content-Type: application/json" -H "Accept: application/json, text/event-stream" \
  -H "Mcp-Session-Id: $SID" -H "MCP-Protocol-Version: $PV" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"wp-connect-mcp-schedule-posts","arguments":{"posts":[{"id":123,"scheduled_date":"'"$WHEN"'"},{"id":124,"scheduled_date":"'"$WHEN"'"}]}}}' \
  | php -r '$r = json_decode(stream_get_contents(STDIN), true); $res = $r["result"] ?? null;
    if (!$res) { echo "ERROR JSON-RPC: ", json_encode($r["error"] ?? $r, JSON_UNESCAPED_UNICODE), PHP_EOL; exit; }
    if (!empty($res["isError"])) { echo "RECHAZADO: ", $res["content"][0]["text"] ?? "", PHP_EOL; exit; }
    foreach ($res["structuredContent"]["posts"] as $p) { echo "OK: ", $p["id"], " ", $p["status"], " ", $p["date"], PHP_EOL; }
    foreach ($res["structuredContent"]["failed"] as $f) { echo "FALLO: ", $f["id"], " ", $f["error"], PHP_EOL; }'
```

#### Enviar el contenido desde un archivo

Desde la 0.5.0 hay una vía oficial que no saca la credencial de Claude Code: `prepare-content` da un enlace de un solo uso y el comando `curl` para enviar el archivo tal cual; el envío devuelve `content_ref`, que se usa en `create-post`, `update-post` o `create-translation` en lugar de `content` (ver «Campos»). La receta anterior, un script que llamaba al MCP con la contraseña, queda retirada.

Los errores de las herramientas llegan dentro de `result`, con `isError: true` y el mensaje en `content[0].text`. Los rechazos por esquema (estado no permitido, campo desconocido) llegan con el texto de WordPress «tiene una entrada no válida».

### Lista de comprobación

Los resultados de cada ronda de pruebas se anotan en [ESTADO.md](ESTADO.md).

- `tools/list` devuelve solo las herramientas de los paquetes del usuario: las veintiuna con los ocho, seis solo con *Leer*. Sin paquetes, `initialize` da 403.
- La contraseña de la conexión da 403 (`wp_connect_mcp_password_scope`) en `wp/v2/users/me` y en `wp/v2/posts`; una contraseña creada a mano en el perfil da 403 en el MCP.
- Con algún paquete, una contraseña creada a mano en el perfil del mismo usuario da error (`wp_connect_mcp_api_blocked`) en `wp/v2/users/me`; quitándole todos los paquetes, vuelve a funcionar. El usuario sigue pudiendo entrar en el escritorio y ver la vista previa de sus borradores.
- `get-current-user` devuelve `version` (la del plugin) y `password_scope: "mcp"`; desde la 0.5.1, `connection.days_left` coincide con la caducidad de *Tus conexiones con Claude* (y `expires: false` con el filtro `wp_connect_mcp_connection_days` a 0), y `site` con la zona horaria de *Ajustes → Generales* y los plugins activos.
- `create-category`: crea una categoría y, repetida con el mismo nombre o slug, devuelve la misma con `created: false`; sin el paquete, `Permission denied`. `create-post` con una etiqueta que no existe: con el paquete se crea; sin él, error con la lista de las que faltan y no se crea la entrada.
- *Leer el sitio*: `list-published-posts` incluye entradas publicadas de otros autores; `list-pages`, las páginas publicadas; `get-published` devuelve el esquema sin `content` y, con `include_content: true`, el contenido. Un borrador, una privada o una página con contraseña dan el mismo error que un ID inexistente.
- Con *Leer* + *Escribir*, `trash-post` da `Permission denied`. Quitar todos los paquetes a un usuario revoca sus conexiones (`claude mcp get` deja de conectar) y queda en el registro.
- El registro de uso de *WP Connect → Acceso de Claude* muestra las herramientas usadas, los accesos denegados y los cambios de permisos.
- `/wp-json/mcp/mcp-adapter-default-server` da 404 (servidor por defecto desactivado), salvo con `wp_connect_mcp_keep_default_server`.
- `list-categories` devuelve IDs utilizables; `get-current-user` confirma el usuario y rol antes de las pruebas; `get-template-status` no devuelve contenido de Elementor y detecta una plantilla de Archivo con `include/archive` o con condiciones de categoría (`exists: true`), y lista en `templates` las que no cubren el blog.
- `create-post` y `update-post` responden sin `content` y con `content_hash` igual al MD5 del contenido enviado (si el agente lo copió de un fichero, sin su salto de línea final); con `return_content: true`, con el contenido.
- `status_changed`: tras publicar desde el escritorio un borrador creado por el agente, `get-post` devuelve `via: "wordpress"` con el usuario que lo hizo; tras `update-post` con `status`, `via: "mcp"`; tras publicarse sola una programada, `via: "cron"` y `user_id: 0`. En una entrada de otro usuario no aparece.
- Crear un borrador con `slug` y, si Yoast está activo, sus tres campos SEO; `get-post` devuelve los valores guardados.
- `upload-media` acepta una imagen válida menor de 2 MB, permite usar su ID como `featured_image` y rechaza un archivo falso con extensión `.jpg`, un archivo mayor del límite y una imagen de otro usuario. `file_hash` coincide con `md5sum` del archivo.
- `prepare-upload`: el comando `curl` de la respuesta, ejecutado en la carpeta de la imagen, la sube (HTTP 201, el mismo JSON que `upload-media` y `file_hash` igual a `md5sum`); repetido, `wp_connect_mcp_upload_link_invalid`; con un archivo falso o de más de 2 MB, error (y el enlace queda gastado); con la contraseña de la conexión en lugar del token, 403; tras revocar la conexión o quitar el paquete *Escribir*, `wp_connect_mcp_upload_forbidden`; con `post_id` de otro usuario, rechazado al pedir el enlace. El registro anota la subida con el ID de la imagen.
- Crear un borrador, leerlo, editar su título y enviarlo a la papelera funciona; desde el escritorio se puede restaurar.
- Programar con `scheduled_date` a 10 minutos deja la entrada en `future`, y se publica sola a esa hora. El cron de WordPress solo se ejecuta cuando alguien visita el sitio, así que puede tardar algo más.
- `update-post` con `replace`: una sustitución que aparece una vez cambia solo ese fragmento y `content_hash` coincide con el de la copia local con el mismo cambio; con una búsqueda que no aparece o aparece dos veces, error con su número y la entrada no cambia; junto a `content`, error.
- *Plantillas de Elementor*: `list-templates` devuelve las plantillas guardadas publicadas con su shortcode; un borrador de prueba con `<!-- wp:shortcode -->[elementor-template id="N"]<!-- /wp:shortcode -->` la muestra en la vista previa con la plantilla «Entrada individual»; con el ID de una plantilla en borrador, de cabecera o inexistente, `wp_connect_mcp_invalid_template`; sin el paquete, `wp_connect_mcp_templates_not_allowed`.
- `update-media` cambia el `alt` y el título de una imagen subida por el usuario; con una de otro usuario o un ID que no es una imagen, el mismo error que con un ID inexistente.
- `find-media` con `search` encuentra una imagen propia por su nombre de archivo; sin *Medios compartidos*, `only_mine: false` sigue dando solo las propias (`shared: false`). Con el paquete, da también una subida a mano por otro usuario (`own: false`), y `create-post` acepta su ID como `featured_image`; sin el paquete, `wp_connect_mcp_not_own_media`. `update-media` sigue rechazando esa imagen. Con `check_usage: true`, una imagen propia puesta como destacada o en el contenido da `in_use: true`, y una subida y sin usar, `false`.
- Aviso por correo: recién instalado, la casilla está desmarcada y no se envía nada. Con la casilla marcada y una dirección en «Conectar con Claude», una entrada programada a 10 minutos envía un correo al publicarse (título, dirección, fecha e imagen destacada) y el registro anota `publish-notice`. Al programarla y al publicar un borrador no se envía nada. Una dirección no válida, más de 5 o activarlo sin direcciones dan error y no cambian lo guardado. Desmarcada la casilla, con direcciones guardadas, no se envía nada.
- `reviewed_by` en `create-post` se guarda en el campo `wp_connect_mcp_reviewed_by`, `get-post` lo devuelve y, vacío en `update-post`, se borra.
- Con WPML: `get-languages` da los idiomas del sitio y `translation_editor`; `list-posts` con `lang: "en"` y con `all`, y cada entrada con `language` y `translations`; `create-translation` de un borrador propio con el texto traducido y la misma `scheduled_date` crea la versión conectada (en WPML, el idioma aparece con el lápiz, no como pendiente ni «necesita actualización», y no se crea ningún trabajo de traducción ni se gastan créditos); repetida, `wp_connect_mcp_translation_exists`; con una categoría del idioma del original, `wp_connect_mcp_category_language`; editar después el original no deja la traducción como «necesita actualización» (comprobar); `create-category` con `language` y `source_id`, conectada en *WPML → Traducción de taxonomías*; `update-media` con `language`, con WPML Media Translation activo. Sin WPML, `lang` da `wp_connect_mcp_no_languages` y `create-translation`, `wp_connect_mcp_no_wpml`.
- `schedule-posts` con dos entradas propias las deja en `future` con su fecha en una sola llamada, y el registro anota los dos IDs. Con una entrada de otro usuario, una fecha pasada o un ID repetido en la lista, no programa ninguna y el error dice cuál falla. Con un Colaborador, `Permission denied`.
- Con un Autor, `status: publish` publica una entrada propia (también una programada, con la fecha actual) y `status: draft` la despublica.
- Fallan como deben: `status: publish` con un Colaborador, `status: trash`, el ID de una página, una fecha pasada, un campo desconocido (`post_type`), un usuario Suscriptor, `update-post` y `trash-post` con una entrada de otro usuario (también con un Editor). Con un Autor, `trash-post` de una entrada propia publicada funciona y la retira del sitio.
- Página de conexión: sin marcar la casilla no crea nada; con un Editor o Administrador muestra el aviso; el texto no contiene la contraseña. Pegado en Claude Code, guarda la conexión y la sesión nueva dice el usuario correcto; pegado otra vez (código gastado) o pasados 10 minutos, `ERROR` sin guardar nada; con una conexión ya existente, `YA_EXISTE` sin gastar el código. `Renovar` cambia la fecha de «Caduca»; `Revocar` corta la conexión (401 en el MCP). Con `wp_connect_mcp_connection_days` a 1 y la fecha vencida, el MCP da 401 `wp_connect_mcp_connection_expired`.
- `prepare-content`: el `curl` de la respuesta envía el HTML (HTTP 201, `content_hash` igual a `md5sum`); `create-post` con `content_ref` crea la entrada con el mismo `content_hash`; repetido el envío, `wp_connect_mcp_upload_link_invalid`; `content_ref` de otro usuario o pasada 1 hora, `wp_connect_mcp_content_ref_invalid`; junto a `content`, error.
- `update-media` con `language` de un idioma sin versión de la imagen (WPML Media Translation activo): responde `created: true`, la versión aparece conectada en *WPML → Traducción de medios* con el `alt` enviado, apunta al mismo archivo y WPML no crea copias de más.
- Menú **WP Connect** (0.5.7): un Autor ve solo «Conectar con Claude»; un administrador ve también «Acceso de Claude». Los enlaces antiguos `tools.php?page=wp-connect-mcp` y `users.php?page=wp-connect-mcp-access` llevan a las páginas nuevas.
- Texto de conexión en Windows sin Git Bash (0.5.7): Claude Code ejecuta el bloque de PowerShell y responde `OK`, `YA_EXISTE` o `ERROR` como el de Bash, sin mostrar la credencial. Con Git Bash, el de Bash.
- `prepare-upload` y `prepare-content` en PowerShell (0.5.7): el comando de `curl_powershell` sube el archivo igual que el de `curl` (HTTP 201 y la misma huella).
- Funciona junto a otros plugins que usan el adapter MCP (Novamira).

### Problemas habituales

| Síntoma | Causa probable |
|---|---|
| `404` / `rest_no_route` | Plugin inactivo o WordPress anterior a 6.9 (sale un aviso en el escritorio). |
| `403` al abrir sesión (`initialize`) | El usuario no tiene ningún paquete en *WP Connect → Acceso de Claude*, o la contraseña se creó a mano en el perfil en lugar de desde *WP Connect → Conectar con Claude*. |
| El comando de conexión dice que el servidor ha bloqueado la petición (403) | No lo ha rechazado el plugin: nginx, el hosting, un cortafuegos o un plugin de seguridad. Permitir `/wp-json/wp-connect-mcp/`. |
| `403` `wp_connect_mcp_password_scope` | Es lo esperado: la contraseña de la conexión solo vale para el MCP, no para `wp/v2`. |
| «Se ha alcanzado el máximo de N usos por hora» | Límite por hora de esa herramienta. Esperar o cambiarlo con `wp_connect_mcp_rate_limits`. |
| `401` `incorrect_password` | La contraseña de la conexión no vale: se ha revocado o es de otro sitio. Crear otra conexión desde *WP Connect → Conectar con Claude*. |
| `401` `wp_connect_mcp_connection_expired` | La conexión ha caducado. Renovarla o crear otra desde *WP Connect → Conectar con Claude*. |
| `401` `invalid_username` | El usuario no existe en ese sitio. |
| `401` sin código de WordPress | El servidor no pasa la cabecera `Authorization` a PHP (Apache con FastCGI). |
| `curl: (23) Failure writing output` | Falla el comando que va detrás de la tubería (por ejemplo, `jq` no instalado). Usar las líneas con `php -r`. |
| `Missing Mcp-Session-Id header` | `$SID` vacío: revisar `headers.txt`. |
| `-32005 Session not found` | La sesión no es de ese usuario o ha caducado. Al cambiar de conexión hay que repetir los pasos 1 y 2: cada sesión va ligada al usuario que la abrió. |
| Error de `MCP-Protocol-Version` | Falta esa cabecera en los pasos 2 y siguientes. |
| `Permission denied` con un Autor o Colaborador | La entrada es de otro usuario: estos roles solo editan las suyas. |
| «Solo se pueden modificar o borrar las entradas creadas por este usuario» | La entrada es de otro usuario. Pasa también con Editor y Administrador: el plugin solo modifica y borra las propias. |
| La respuesta es una página HTML («CrowdSec Ban», «Access denied», Cloudflare) | El cortafuegos del sitio ha bloqueado la IP, normalmente por muchas llamadas seguidas. No reintentar: esperar a que se levante o pedírselo a sistemas, y usar `schedule-posts` o llamadas en serie. |
| `wp_connect_mcp_api_blocked` con una contraseña creada a mano | Es lo esperado: el usuario tiene acceso de Claude y solo puede usar la API por el MCP. Para otra integración, usar otro usuario. |
| `wp_connect_mcp_tags_not_found` | La etiqueta no existe y el usuario no tiene el paquete *Categorías y etiquetas*. Usar una existente o pedir el paquete. |
| `wp_connect_mcp_replace_not_unique` | Una búsqueda de `replace` no aparece exactamente una vez en el contenido guardado (el error dice cuál y cuántas veces). Leer la entrada con `get-post` y alargar la búsqueda hasta que sea única. No se ha cambiado nada. |
| `wp_connect_mcp_templates_not_allowed` / `wp_connect_mcp_invalid_template` | El contenido añade `[elementor-template]` sin el paquete *Plantillas de Elementor*, o con una plantilla que no está publicada, no es de sección, contenedor o página, o lleva más atributos que `id`. Usar un ID de `list-templates`. |
| Menos de veintiuna herramientas | Es lo normal si el usuario no tiene los ocho paquetes. Si los tiene, revisar el log de PHP; los errores del plugin llevan el prefijo `[wp-connect-mcp]`. |

## Desarrollo

```bash
composer install          # o composer dump-autoload tras añadir clases
```

El estado del proyecto, los pendientes, las decisiones y el historial de pruebas están en [ESTADO.md](ESTADO.md).

Código propio en `includes/` (PSR-4 `WpConnectMcp\`):

- `Plugin.php`: registra la categoría, las abilities, el servidor MCP, los filtros de seguridad y, en el escritorio, las páginas de conexión y de acceso.
- `Admin/ConnectPage.php`: página *WP Connect → Conectar con Claude* (texto para Claude Code con el código de un solo uso; lista de conexiones con «Renovar» y «Revocar»).
- `Admin/ConnectCode.php`: código de conexión y ruta `/connect` que lo canjea por la conexión.
- `Security/Connections.php`: caducidad, renovación y revocación de las conexiones.
- `Support/UploadLink.php`: enlaces de un solo uso de `prepare-upload` y `prepare-content`.
- `Admin/GrantsPage.php`: página *WP Connect → Acceso de Claude* (paquetes por usuario y registro de uso).
- `Security/Grants.php`: paquetes (`PACKAGES`), paquetes de cada usuario, revocación y migración a 0.3.0. **Cada ability nueva debe entrar en un paquete.**
- `Security/Guard.php`: envuelve cada ability (`Guard::protect()`): paquete y límite por hora antes del permiso propio, registro tras ejecutarla; filtra `tools/list` y da acceso al transporte.
- `Security/ApplicationPasswordScope.php`: limita las contraseñas del plugin a la ruta del MCP.
- `Security/AuditLog.php`: registro de uso (opción `wp_connect_mcp_log`).
- `Abilities/`: una clase por ability (`NAME`, `register()`, `execute()`).
- `Support/PostInput.php`: saneado y reglas de estado y programación.
- `Support/PostExtras.php`: validación y escritura de Yoast, imagen destacada y «revisado por» (`reviewed_by`).
- `Support/ContentReplace.php`: sustituciones parciales del contenido (`replace` de `update-post`).
- `Support/SavedTemplates.php`: plantillas guardadas de Elementor que se pueden listar e insertar, y comprobación de `[elementor-template]` en el contenido.
- `Support/PostAccess.php`: carga de la entrada y comprobación de permisos.
- `Support/PostFormatter.php`: formato y esquemas de salida.
