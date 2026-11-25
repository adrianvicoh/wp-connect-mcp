# AGENTS.md

- **Antes de empezar, leer [ESTADO.md](ESTADO.md)**: situación actual, pendientes, decisiones y pruebas. **Al terminar cada paso, actualizarlo**:
  - situación actual;
  - casillas de pendientes;
  - fila en la tabla de pruebas o de decisiones, con la fecha;
  - entrada en el historial.

  Lo más reciente va arriba en cada sección.

- Documentación: [README.md](README.md) para quien instala, conecta y usa el plugin; [ESTADO.md](ESTADO.md) para el día a día (pruebas, decisiones, pendientes, historial); [CHANGELOG.md](CHANGELOG.md) solo con cambios por versión; [docs/ALTERNATIVAS.md](docs/ALTERNATIVAS.md) para la comparación de alternativas, la seguridad y el control de funciones por paquetes (actualizarlo si cambia la estrategia); [docs/INFORME-SEGURIDAD.md](docs/INFORME-SEGURIDAD.md), versión local del informe para sistemas publicado como artifact (si se cambia uno, cambiar el otro). Si cambia una herramienta, un campo, un límite o un rol, actualizar las tablas del README («Qué puede hacer el agente», «Conexión») y «Seguridad y limitaciones conocidas».
- Plugin de WordPress (PHP 7.4+, WP 6.9+). Código propio en `includes/`, PSR-4 `WpConnectMcp\`; estilo PSR-12 con `defined('ABSPATH') || exit;` en cada fichero.
- `vendor/` se versiona. Tras añadir o mover clases: `composer dump-autoload`. No editar nada dentro de `vendor/`.
- No usar clases de `vendor/` antes de `plugins_loaded` (autoloader de Jetpack).
- Alcance deliberadamente limitado: solo entradas (`post`), sin borrar definitivamente. Modificar, publicar y enviar a la papelera, solo entradas propias (`PostAccess::canEditOwn()` y `canDeleteOwn()`), también si están publicadas; publicar y programar, solo si el usuario puede publicar. Cualquier ability nueva debe añadirse a `Plugin::ABILITIES` y a un paquete de `Security\Grants::PACKAGES` (si no, nadie podrá usarla), registrarse con `wp_register_ability(self::NAME, Guard::protect(self::NAME, [ … ]))`, comprobar capacidades en `permission_callback` (las generales, como `edit_posts`, antes de cargar nada, para no revelar qué existe) y declarar `input_schema` con `additionalProperties: false` y `output_schema`.
- Las reglas de estado y programación viven en `Support/PostInput.php`; no duplicarlas en las abilities.
- Seguridad en `includes/Security/`: las contraseñas creadas desde la página (`ConnectPage::APP_ID`) solo valen para el MCP y el MCP solo acepta esas (`ApplicationPasswordScope`, `Guard::canConnect()`). Sin paquetes no hay acceso, y un usuario con paquetes no puede usar la API de WordPress fuera del MCP (contraseñas creadas a mano ni XML-RPC; `ApplicationPasswordScope::blockOtherPasswords()` y `blockXmlRpcLogin()`). No quitar estas comprobaciones ni añadir rutas REST propias sin revisar `ApplicationPasswordScope::restrictRoute()`. Un paquete nuevo o ampliado se anota en el CHANGELOG y en el README (tabla de paquetes).
- Las abilities que escriben (`create-post`, `update-post`) responden con `PostFormatter::saved()`: sin el contenido salvo `return_content: true`, para no gastar contexto del agente. `schedule-posts` responde con `PostFormatter::summary()` de cada entrada. Solo `get-post` devuelve el contenido completo. Lo que dependa de la forma de una respuesta en `Security\Guard` (registro, límite por hora) debe limitarse a la ability concreta: `list-posts` también devuelve una lista `posts`.
- Despliegue en el sitio de pruebas: subir solo los ficheros cambiados a `wp-content/plugins/wp-connect-mcp/` (con `vendor/` si cambia). No hay paso de compilación.
- Zip de cada versión, para instalar desde *Plugins → Añadir nuevo → Subir plugin*: tras el commit de la versión, desde la raíz del repositorio y con el árbol limpio, generar `wp-connect-mcp-<versión>.zip` siempre en la raíz del repositorio, que lo excluye con `.gitignore`, borrando antes el zip anterior: solo queda el de la última versión (la versión sale de la cabecera `Version:` de `wp-connect-mcp.php`). Lleva solo `wp-connect-mcp.php`, `includes/` y `vendor/`, dentro de la carpeta `wp-connect-mcp/` (sin versión, para que WordPress lo instale siempre en la misma carpeta):

  ```bash
  V=$(sed -n 's/^ \* Version: *//p' wp-connect-mcp.php)
  rm -f wp-connect-mcp-*.zip
  git archive --format=zip --prefix=wp-connect-mcp/ -o wp-connect-mcp-$V.zip HEAD wp-connect-mcp.php includes vendor
  ```
- Verificación: `php -l` de los ficheros tocados y, en un WordPress de pruebas, `tools/list` y `tools/call` contra `/wp-json/wp-connect-mcp/mcp`. Los pasos con `curl` (sesión, cabeceras) y la lista de comprobación están en la sección «Probar con curl» del README.
- En comandos de prueba y documentación no depender de herramientas que haya que instalar (`jq` y similares): usar solo `curl` y `php -r` para leer el JSON.
- La forma de conectar Claude Code es la página **Herramientas → Conectar con Claude** (`includes/Admin/ConnectPage.php`), con el código de un solo uso de `includes/Admin/ConnectCode.php` (desde la 0.5.0, a petición de Adrián: punto 33 de `post-create-wwwarcelona`). Al tocarla:
  - las instrucciones de la página y las del README («Conectar Claude Code desde el escritorio») deben decir lo mismo;
  - **la página no muestra nunca la contraseña ni la crea:** «Crear conexión» guarda un código aleatorio (solo su huella, 10 minutos, ligado al usuario) y da un único texto para pegar en Claude Code (`CLAUDE_PROMPT`). La contraseña la crea la ruta `/connect` al canjear el código, que se borra antes de seguir (un solo uso) y vuelve a comprobar paquetes, `edit_posts` y que las contraseñas de aplicación están disponibles. Nada de bloques de terminal ni de textos con la contraseña;
  - el comando del texto (`bash <<'EOF' … EOF`) no imprime nunca la credencial: la pasa a `curl` por la entrada estándar (`-K -`), la comprueba con `initialize`, para sin gastar el código si ya existe la conexión (`YA_EXISTE`, y Claude pregunta antes de sustituir con `REPLACE="si"`) y la guarda con `claude mcp add --transport http --scope user`. Mensajes en español llano. Sin dependencias aparte de `claude`, `curl` y `sed` (nada de `php` ni `jq`: macOS no trae PHP);
  - los valores que se insertan en el texto solo pueden llevar caracteres que no interprete bash entre comillas dobles (`createConnection()` lo comprueba antes de crear el código);
  - la página muestra siempre con qué usuario y rol se crea la conexión (antes de pulsar y al crear el texto): Claude actúa en su nombre. Exige marcar la casilla de confirmación (comprobada también en el servidor) y avisa si el usuario tiene `edit_others_posts`;
  - solo crea el código si el usuario tiene algún paquete (comprobado también en `createConnection()` y al canjearlo) y si las contraseñas de aplicación están disponibles;
  - «Renovar» y «Revocar» (`Security/Connections.php`) solo actúan sobre conexiones del propio usuario con `APP_ID`, con nonce; renovar exige algún paquete. La caducidad (30 días, filtro `wp_connect_mcp_connection_days`) se comprueba al autenticar, y las conexiones anteriores a la 0.5.0 la reciben en su primer uso;
  - todo texto que se imprima se escapa (`esc_html`, `esc_attr`, `esc_textarea`, `esc_url`);
  - los formularios llevan nonce;
  - si se cambia el formato del nombre de la conexión (`wp-connect-mcp-<dominio>`), cambiarlo también en el README;
  - tras tocar el texto, probar sus caminos con un servidor local (`php -S`) que imite `/connect` y el MCP y un `claude` simulado: correcto, código gastado, sin acceso, sin plugin, sin red, conexión existente (con y sin `REPLACE="si"`), `claude mcp add` que falla y MCP que rechaza la credencial. Comprobar que la credencial no sale nunca en la salida.
- **No crear ficheros ejecutables para usuarios finales.** Desde la 0.5.0 no hay bloques de terminal: la página ya no muestra la contraseña y las creadas a mano no entran en el MCP.
- Las rutas REST propias (`/connect`, `/upload`, `/content`) solo aceptan su token o código de un solo uso, guardado como huella; la contraseña de la conexión da 403 en ellas (`ApplicationPasswordScope::restrictRoute()`). Una ruta nueva exige revisar eso y anotarla en «Seguridad y limitaciones conocidas» del README y en el informe de seguridad.
- Los comandos de la documentación deben poder pegarse tal cual. Nada de huecos tipo `<sitio>`: en bash, `<` es una redirección y el comando falla. Los datos variables se piden con `read`.
- **El repositorio remoto es público.** No escribir en él el dominio del sitio de pruebas ni de clientes, credenciales o datos personales: decir «el sitio de pruebas» y usar `example.com` en los ejemplos.
- Nunca escribir Application Passwords en ficheros del repositorio ni en comandos que queden en el historial. Para comprobar una conexión de Claude Code, leer la cabecera de `~/.claude.json` dentro de `php -r` y mostrar solo el usuario, nunca la contraseña.
- Antes de anotar una prueba en ESTADO.md, confirmar con qué usuario y rol se hizo (`wp/v2/users/me?context=edit`, o el autor de la entrada creada). El nombre visible puede no coincidir con el usuario, y los roles de los usuarios de prueba cambian.
- Al trabajar con un sitio conectado, no usar otras conexiones al mismo sitio (Novamira, conectores de claude.ai) para hacer lo que este plugin no permite (tocar entradas de otros, borrar definitivamente o trabajar con páginas). Si el usuario lo pide, explicar el límite.
