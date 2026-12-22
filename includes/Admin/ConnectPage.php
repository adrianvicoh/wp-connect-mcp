<?php

namespace WpConnectMcp\Admin;

use WP_Error;
use WP_User;
use WpConnectMcp\Plugin;
use WpConnectMcp\Security\Connections;
use WpConnectMcp\Security\Grants;
use WpConnectMcp\Support\PublishNotice;

defined('ABSPATH') || exit;

/**
 * WP Connect → Conectar con Claude: da un texto para pegar en Claude Code con un código de un solo uso
 * (ConnectCode). Claude ejecuta el comando del texto, que cambia el código por la credencial y la guarda con
 * `claude mcp add` sin mostrarla. La página no muestra nunca la contraseña de aplicación.
 * También lista las conexiones del usuario, con su caducidad, y permite renovarlas o revocarlas, y guarda
 * a qué direcciones avisar cuando se publica una entrada programada suya (PublishNotice).
 */
final class ConnectPage
{
    public const SLUG = 'wp-connect-mcp';

    /**
     * Identifica las Application Passwords creadas por el plugin.
     */
    public const APP_ID = '6f1c2b9e-4d7a-4e3b-9a58-0c2d7e1f4b36';

    private const ACTION = 'wp_connect_mcp_create';
    private const MANAGE = 'wp_connect_mcp_manage';
    private const CAPABILITY = 'edit_posts';

    /**
     * Texto para pegar en Claude Code. Lleva el código de un solo uso, nunca la contraseña.
     * __SITE__, __MCP__, __NAME__, __USER__, __CONNECT__, __HEADER__, __CODE__ y __UNTIL__ se sustituyen al
     * crear la conexión, con valores que no interpreta bash entre comillas dobles ni PowerShell entre comillas
     * simples (createConnection()). Desde la 0.5.7 trae dos versiones del mismo comando: Bash y PowerShell
     * (Windows sin Git Bash; vale para Windows PowerShell 5.1, por eso el JSON va en un archivo temporal y no
     * como argumento). Las dos responden con una sola línea OK, YA_EXISTE o ERROR y nunca muestran la credencial.
     */
    private const CLAUDE_PROMPT = <<<'PROMPT'
Conecta este Claude Code con mi WordPress (__SITE__) mediante WP Connect MCP, con el usuario __USER__. Este texto me lo ha dado la página «WP Connect → Conectar con Claude» del sitio. Lleva un código de un solo uso (vale hasta las __UNTIL__), no la contraseña.

Ejecuta tal cual uno de estos dos comandos, sin cambiar nada más que REPLACE, y explícame el resultado en lenguaje llano:
- si tienes la herramienta Bash (Mac, Linux o Windows con Git Bash), el de «Con Bash»;
- si solo tienes PowerShell (Windows sin Git Bash), el de «Con PowerShell».
Solo uno de los dos: el código vale una sola vez.

Con Bash:

bash <<'EOF'
REPLACE="no"
CODE="__CODE__"
CONNECT="__CONNECT__"
MCP="__MCP__"
NAME="__NAME__"
WP_USER="__USER__"
fallo() { printf 'ERROR: %s\n' "$1"; exit 1; }
command -v claude >/dev/null 2>&1 || fallo "No se encuentra Claude Code (claude) en la terminal."
command -v curl >/dev/null 2>&1 || fallo "No se encuentra curl en la terminal."
if claude mcp get "$NAME" >/dev/null 2>&1 && [ "$REPLACE" != "si" ]; then
  echo "YA_EXISTE: ya hay una conexión llamada $NAME. No se ha cambiado nada y el código sigue sin usar."; exit 0
fi
RESP=$(curl -sS --max-time 20 -X POST -w '\n%{http_code}' "$CONNECT" -H "__HEADER__: $CODE" 2>/dev/null)
STATUS=${RESP##*$'\n'}
case "$STATUS" in
  200) ;;
  000) fallo "No se puede conectar con el sitio. Revisa la conexión a internet." ;;
  401) fallo "El código ya se ha usado o ha caducado (dura 10 minutos). Crea otra conexión en la página." ;;
  403)
    case "$RESP" in
      *'"wp_connect_mcp_no_access"'*) fallo "Tu usuario no tiene acceso a Claude en este sitio. Pide a un administrador que te lo dé en WP Connect → Acceso de Claude." ;;
      *'"wp_connect_mcp_passwords_unavailable"'*) fallo "Las contraseñas de aplicación no están disponibles para tu usuario en este sitio. Pide ayuda a soporte técnico." ;;
      *) fallo "El servidor del sitio ha bloqueado la petición (403), no WP Connect MCP: no es un problema de tus permisos. Puede ser un cortafuegos, el hosting o un plugin de seguridad. Pide a soporte técnico que permita la API REST de WP Connect MCP." ;;
    esac ;;
  404) fallo "El sitio no tiene activa esta versión de WP Connect MCP. Pide a soporte técnico que la actualice." ;;
  *) fallo "El sitio ha respondido con un error ($STATUS). Pide ayuda a soporte técnico y diles este número." ;;
esac
AUTH=$(printf '%s' "${RESP%$'\n'*}" | sed -n 's/.*"authorization":"\(Basic [^"]*\)".*/\1/p' | sed 's#\\/#/#g')
[ -n "$AUTH" ] || fallo "La respuesta del sitio no es la esperada. Pide ayuda a soporte técnico."
INIT=$(printf 'header = "Authorization: %s"\n' "$AUTH" | curl -sS --max-time 20 -K - -w '\n%{http_code}' "$MCP" -H "Content-Type: application/json" -H "Accept: application/json, text/event-stream" -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"conectar-claude","version":"1.0"}}}' 2>/dev/null)
case "$INIT" in
  *'"WP Connect MCP"'*) ;;
  *) fallo "La conexión se ha creado, pero el MCP no responde (${INIT##*$'\n'}). Revócala en la página y pide ayuda a soporte técnico." ;;
esac
if [ "$REPLACE" = "si" ]; then claude mcp remove "$NAME" >/dev/null 2>&1; fi
claude mcp add --transport http --scope user "$NAME" "$MCP" --header "Authorization: $AUTH" >/dev/null 2>&1 \
  || fallo "Claude Code no ha podido guardar la conexión. Revócala en la página y pide ayuda a soporte técnico."
echo "OK: conexión $NAME guardada en Claude Code con el usuario $WP_USER."
EOF

Con PowerShell:

& {
$REPLACE = 'no'
$CODE = '__CODE__'
$CONNECT = '__CONNECT__'
$MCP = '__MCP__'
$NAME = '__NAME__'
$WP_USER = '__USER__'
$ErrorActionPreference = 'Continue'
function fallo([string]$t) { throw ('WPCM|' + $t) }
try {
  try { [Console]::OutputEncoding = New-Object System.Text.UTF8Encoding($false) } catch { }
  $claude = Get-Command claude -CommandType Application, ExternalScript -ErrorAction SilentlyContinue | Select-Object -First 1
  if (-not $claude) { fallo 'No se encuentra Claude Code (claude) en la terminal.' }
  $curl = Get-Command curl.exe -CommandType Application -ErrorAction SilentlyContinue | Select-Object -First 1
  if (-not $curl) { fallo 'No se encuentra curl.exe en la terminal.' }
  & $claude.Source mcp get $NAME *> $null
  if ($LASTEXITCODE -eq 0 -and $REPLACE -ne 'si') { Write-Output ('YA_EXISTE: ya hay una conexión llamada ' + $NAME + '. No se ha cambiado nada y el código sigue sin usar.'); return }
  $resp = (& $curl.Source -sS --max-time 20 -X POST -w '\n%{http_code}' $CONNECT -H ('__HEADER__: ' + $CODE) 2>$null | Out-String).Trim()
  $cut = $resp.LastIndexOf([char]10)
  if ($cut -ge 0) { $status = $resp.Substring($cut + 1).Trim(); $body = $resp.Substring(0, $cut) } else { $status = $resp; $body = '' }
  switch ($status) {
    '200' { }
    '000' { fallo 'No se puede conectar con el sitio. Revisa la conexión a internet.' }
    '' { fallo 'No se puede conectar con el sitio. Revisa la conexión a internet.' }
    '401' { fallo 'El código ya se ha usado o ha caducado (dura 10 minutos). Crea otra conexión en la página.' }
    '403' {
      if ($body.Contains('"wp_connect_mcp_no_access"')) { fallo 'Tu usuario no tiene acceso a Claude en este sitio. Pide a un administrador que te lo dé en WP Connect → Acceso de Claude.' }
      if ($body.Contains('"wp_connect_mcp_passwords_unavailable"')) { fallo 'Las contraseñas de aplicación no están disponibles para tu usuario en este sitio. Pide ayuda a soporte técnico.' }
      fallo 'El servidor del sitio ha bloqueado la petición (403), no WP Connect MCP: no es un problema de tus permisos. Puede ser un cortafuegos, el hosting o un plugin de seguridad. Pide a soporte técnico que permita la API REST de WP Connect MCP.'
    }
    '404' { fallo 'El sitio no tiene activa esta versión de WP Connect MCP. Pide a soporte técnico que la actualice.' }
    default { fallo ('El sitio ha respondido con un error (' + $status + '). Pide ayuda a soporte técnico y diles este número.') }
  }
  $auth = ''
  try { $auth = [string](($body | ConvertFrom-Json).authorization) } catch { }
  if ($auth -notmatch '^Basic [A-Za-z0-9+/=]+$') { fallo 'La respuesta del sitio no es la esperada. Pide ayuda a soporte técnico.' }
  $tmp = [System.IO.Path]::GetTempFileName()
  try {
    [System.IO.File]::WriteAllText($tmp, '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"conectar-claude","version":"1.0"}}}', (New-Object System.Text.UTF8Encoding($false)))
    $init = (('header = "Authorization: ' + $auth + '"') | & $curl.Source -sS --max-time 20 -K - -w '\n%{http_code}' $MCP -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' --data-binary ('@' + $tmp) 2>$null | Out-String).Trim()
  } finally { Remove-Item -LiteralPath $tmp -ErrorAction SilentlyContinue }
  if (-not $init.Contains('"WP Connect MCP"')) { fallo ('La conexión se ha creado, pero el MCP no responde (' + $init.Substring($init.LastIndexOf([char]10) + 1).Trim() + '). Revócala en la página y pide ayuda a soporte técnico.') }
  if ($REPLACE -eq 'si') { & $claude.Source mcp remove $NAME *> $null }
  & $claude.Source mcp add --transport http --scope user $NAME $MCP --header ('Authorization: ' + $auth) *> $null
  if ($LASTEXITCODE -ne 0) { fallo 'Claude Code no ha podido guardar la conexión. Revócala en la página y pide ayuda a soporte técnico.' }
  Write-Output ('OK: conexión ' + $NAME + ' guardada en Claude Code con el usuario ' + $WP_USER + '.')
} catch {
  $m = [string]$_.Exception.Message
  if ($m.StartsWith('WPCM|')) { Write-Output ('ERROR: ' + $m.Substring(5)) } else { Write-Output 'ERROR: El comando ha fallado en PowerShell. Pide ayuda a soporte técnico.' }
}
}

- Si responde YA_EXISTE, pregúntame si sustituyo la conexión que ya hay. Si digo que sí, ejecuta el mismo comando con REPLACE en "si"; si digo que no, no hagas nada más.
- Si responde ERROR, dime el mensaje y para: no lo intentes de otra forma.
- Si responde OK, dime que abra una sesión nueva de Claude Code (esta no verá la conexión) y que le pregunte con qué usuario está conectado a WordPress: debe decir __USER__.

No muestres la cabecera Authorization, no leas la configuración de Claude Code para buscarla, no la guardes en ningún archivo y no uses otras conexiones ni herramientas de WordPress para esto.
PROMPT;

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'addMenu']);
        add_action('admin_init', [self::class, 'redirectOldUrls']);
    }

    /**
     * Menú propio «WP Connect» en el escritorio (desde la 0.5.7): esta página es la primera y GrantsPage
     * se añade debajo. Antes estaban en Herramientas y en Usuarios.
     */
    public static function addMenu(): void
    {
        $hook = add_menu_page(
            'Conectar con Claude',
            'WP Connect',
            self::CAPABILITY,
            self::SLUG,
            [self::class, 'render'],
            'dashicons-admin-links',
            26
        );
        add_submenu_page(
            self::SLUG,
            'Conectar con Claude',
            'Conectar con Claude',
            self::CAPABILITY,
            self::SLUG,
            [self::class, 'render']
        );

        if ($hook) {
            add_action('admin_print_footer_scripts-' . $hook, [self::class, 'printCopyScript']);
        }
    }

    public static function url(): string
    {
        return admin_url('admin.php?page=' . self::SLUG);
    }

    /**
     * Enlaces guardados de antes de la 0.5.7 (Herramientas y Usuarios): llevan a la página nueva.
     */
    public static function redirectOldUrls(): void
    {
        global $pagenow;

        $page = isset($_GET['page']) ? sanitize_key(wp_unslash((string) $_GET['page'])) : '';
        $old = ['tools.php' => self::SLUG, 'users.php' => GrantsPage::SLUG];

        if ('GET' === ($_SERVER['REQUEST_METHOD'] ?? '') && isset($old[$pagenow]) && $old[$pagenow] === $page) {
            wp_safe_redirect(admin_url('admin.php?page=' . $page));
            exit;
        }
    }

    public static function render(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('No tienes permiso para ver esta página.', 'wp-connect-mcp'));
        }

        $user = wp_get_current_user();
        $result = null;
        $notice = null;

        if ('POST' === ($_SERVER['REQUEST_METHOD'] ?? '') && isset($_POST['wp_connect_mcp_op'])) {
            check_admin_referer(self::MANAGE);
            $notice = self::manage($user);
        } elseif ('POST' === ($_SERVER['REQUEST_METHOD'] ?? '') && isset($_POST['_wpnonce']) && wp_is_application_passwords_available_for_user($user)) {
            check_admin_referer(self::ACTION);
            $result = self::createConnection($user);
        }

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Conectar con Claude', 'wp-connect-mcp') . '</h1>';
        echo '<p>' . esc_html__('Conecta Claude Code con este sitio para que pueda consultar categorías y plantillas, crear y editar entradas, completar Yoast, subir imágenes, programar, publicar y enviar a la papelera. Solo modifica, publica y borra contenido creado con tu usuario, solo publica o sube archivos si tu rol lo permite y solo usa las herramientas que un administrador te haya dado.', 'wp-connect-mcp') . '</p>';

        if (is_wp_error($notice)) {
            printf('<div class="notice notice-error"><p>%s</p></div>', esc_html($notice->get_error_message()));
        } elseif (is_string($notice)) {
            printf('<div class="notice notice-success"><p>%s</p></div>', esc_html($notice));
        }

        if (!wp_is_application_passwords_available_for_user($user)) {
            self::renderUnavailable();
            echo '</div>';
            return;
        }

        if (!Grants::hasAny((int) $user->ID)) {
            self::renderNoAccess();
            self::renderConnections($user);
            echo '</div>';
            return;
        }

        if (is_wp_error($result)) {
            printf('<div class="notice notice-error"><p>%s</p></div>', esc_html($result->get_error_message()));
        }

        if (is_array($result)) {
            self::renderCommand($result, $user);
        } else {
            self::renderStart($user);
        }

        self::renderConnections($user);
        self::renderPublishNotice($user);
        echo '</div>';
    }

    /**
     * @return array{server: string, until: string, claude: string}|WP_Error
     */
    private static function createConnection(WP_User $user)
    {
        if (empty($_POST['wp_connect_mcp_confirm'])) {
            return new WP_Error('wp_connect_mcp_not_confirmed', __('Marca la casilla para confirmar con qué usuario se crea la conexión.', 'wp-connect-mcp'));
        }

        if (!Grants::hasAny((int) $user->ID)) {
            return new WP_Error('wp_connect_mcp_no_access', __('Tu usuario no tiene acceso a Claude en este sitio. Pide a un administrador que te lo dé.', 'wp-connect-mcp'));
        }

        // Estos valores van dentro de los comandos, entre comillas dobles en bash y simples en PowerShell: solo
        // caracteres que no interpreten ni uno ni otro (nada de comillas, $, ` ni espacios en las direcciones).
        $site = home_url();
        $endpoint = self::endpoint();
        $connect = ConnectCode::url();
        $url = '#^https?://[A-Za-z0-9._~:/?=+-]+$#';
        if (!preg_match('/^[A-Za-z0-9 _.@-]+$/', $user->user_login) || !preg_match($url, $endpoint) || !preg_match($url, $site) || !preg_match($url, $connect)) {
            return new WP_Error('wp_connect_mcp_unsafe_value', __('El nombre de usuario o la dirección del sitio tienen caracteres que el comando no admite. Pide ayuda a soporte técnico.', 'wp-connect-mcp'));
        }

        $code = ConnectCode::create($user, !empty($_POST['wp_connect_mcp_revoke_previous']));
        $until = wp_date('H:i', $code['expires']);

        return [
            'server' => self::serverName(),
            'until' => $until,
            'claude' => strtr(self::CLAUDE_PROMPT, [
                '__SITE__' => $site,
                '__MCP__' => $endpoint,
                '__NAME__' => self::serverName(),
                '__USER__' => $user->user_login,
                '__CONNECT__' => $connect,
                '__HEADER__' => ConnectCode::HEADER,
                '__CODE__' => $code['code'],
                '__UNTIL__' => $until,
            ]),
        ];
    }

    /**
     * Renovar o revocar una conexión propia desde la tabla.
     *
     * @return string|WP_Error
     */
    private static function manage(WP_User $user)
    {
        $op = sanitize_key((string) ($_POST['wp_connect_mcp_op'] ?? ''));
        $uuid = sanitize_text_field(wp_unslash((string) ($_POST['wp_connect_mcp_uuid'] ?? '')));
        $userId = (int) $user->ID;

        if ('revoke' === $op) {
            return Connections::revoke($userId, $uuid)
                ? __('Conexión revocada: deja de funcionar ahora. Quítala también de Claude Code si la tenías guardada.', 'wp-connect-mcp')
                : new WP_Error('wp_connect_mcp_connection_not_found', __('No se ha encontrado esa conexión.', 'wp-connect-mcp'));
        }

        if ('notify' === $op) {
            $raw = sanitize_textarea_field(wp_unslash((string) ($_POST['wp_connect_mcp_notify'] ?? '')));
            $enabled = !empty($_POST['wp_connect_mcp_notify_enabled']);
            if ($enabled && !Grants::hasAny($userId)) {
                return new WP_Error('wp_connect_mcp_no_access', __('Tu usuario no tiene acceso a Claude en este sitio: no se puede activar el aviso.', 'wp-connect-mcp'));
            }

            $saved = PublishNotice::save($userId, $raw, $enabled);
            if (is_wp_error($saved)) {
                return $saved;
            }

            return $enabled
                /* translators: %s: direcciones */
                ? sprintf(__('Aviso activado. Cuando se publique a su hora una entrada programada tuya, se avisará a: %s.', 'wp-connect-mcp'), implode(', ', $saved))
                : __('Aviso desactivado: no se enviará ningún correo.', 'wp-connect-mcp');
        }

        if ('renew' === $op) {
            if (!Grants::hasAny($userId)) {
                return new WP_Error('wp_connect_mcp_no_access', __('Tu usuario no tiene acceso a Claude en este sitio: no se puede renovar la conexión.', 'wp-connect-mcp'));
            }

            return Connections::renew($userId, $uuid)
                /* translators: %d: días */
                ? sprintf(__('Conexión renovada durante %d días.', 'wp-connect-mcp'), Connections::days())
                : new WP_Error('wp_connect_mcp_connection_not_found', __('No se ha encontrado esa conexión.', 'wp-connect-mcp'));
        }

        return new WP_Error('wp_connect_mcp_invalid_operation', __('Operación no válida.', 'wp-connect-mcp'));
    }

    private static function renderStart(WP_User $user): void
    {
        echo '<div class="card">';
        echo '<h2>' . esc_html__('Cómo conectarse', 'wp-connect-mcp') . '</h2>';
        echo '<ol>';
        echo '<li>' . esc_html__('Comprueba el usuario de abajo, marca la casilla y pulsa «Crear conexión».', 'wp-connect-mcp') . '</li>';
        echo '<li>' . esc_html__('Copia el texto que aparece con su botón «Copiar» y pégalo en Claude Code (app de escritorio, pestaña Code, o la terminal), en la carpeta donde trabajas. Claude hace el resto: no tienes que copiar ninguna contraseña.', 'wp-connect-mcp') . '</li>';
        echo '<li>' . esc_html__('El texto lleva un código que vale una sola vez y durante 10 minutos. Si caduca, crea otra conexión.', 'wp-connect-mcp') . '</li>';
        echo '<li>' . esc_html__('Al terminar, abre una sesión nueva de Claude Code (las que ya estaban abiertas no verán el sitio) y pregúntale con qué usuario está conectado a WordPress: debe decir el tuyo.', 'wp-connect-mcp') . '</li>';
        echo '</ol>';
        echo '<p>' . esc_html(self::lifetimeText()) . '</p>';

        self::renderUserBox($user);

        echo '<form method="post">';
        wp_nonce_field(self::ACTION);
        printf(
            '<p><label><input type="checkbox" name="wp_connect_mcp_confirm" value="1" required> %s</label></p>',
            esc_html(sprintf(
                /* translators: 1: usuario, 2: rol */
                __('Sí, crear la conexión para %1$s (%2$s).', 'wp-connect-mcp'),
                $user->user_login,
                self::roleLabel($user)
            ))
        );
        printf(
            '<p><label><input type="checkbox" name="wp_connect_mcp_revoke_previous" value="1" checked> %s</label></p>',
            esc_html__('Revocar mis conexiones anteriores con Claude al conectar (recomendado: las antiguas o perdidas dejan de valer). Desmárcalo solo si usas Claude en otro equipo.', 'wp-connect-mcp')
        );
        submit_button(esc_html__('Crear conexión', 'wp-connect-mcp'), 'primary', 'submit', false);
        echo '</form>';
        echo '</div>';
    }

    /**
     * Usuario y rol con los que se crea la conexión: Claude actuará en su nombre.
     */
    private static function renderUserBox(WP_User $user): void
    {
        echo '<div class="wp-connect-mcp-user">';
        echo '<p>' . esc_html__('La conexión se creará para este usuario. Claude actuará en su nombre:', 'wp-connect-mcp') . '</p>';
        printf(
            '<p class="wp-connect-mcp-user-name"><strong>%s</strong> (%s) · %s</p>',
            esc_html($user->display_name),
            esc_html($user->user_login),
            esc_html(self::roleLabel($user))
        );
        printf(
            '<p>%s %s</p>',
            esc_html__('Herramientas que te ha dado un administrador:', 'wp-connect-mcp'),
            esc_html(self::packagesLabel($user))
        );
        echo '<p>' . esc_html__('Si no es el usuario que quieres usar, cierra la sesión y entra con el correcto.', 'wp-connect-mcp') . '</p>';

        if (user_can($user, 'edit_others_posts')) {
            echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__('Este usuario puede ver y gestionar contenido de otros usuarios.', 'wp-connect-mcp') . '</strong> ';
            echo esc_html__('Si la conexión se filtra, sirve para todo lo que permite su rol dentro de las herramientas de Claude. Recomendado: un usuario propio para Claude con rol Autor.', 'wp-connect-mcp') . '</p></div>';
        }
        echo '</div>';
    }

    /**
     * @param array{server: string, until: string, claude: string} $result
     */
    private static function renderCommand(array $result, WP_User $user): void
    {
        printf(
            '<div class="notice notice-success"><p>%s <strong>%s</strong> (%s) · %s. %s</p></div>',
            esc_html__('Texto de conexión creado para el usuario', 'wp-connect-mcp'),
            esc_html($user->display_name),
            esc_html($user->user_login),
            esc_html(self::roleLabel($user)),
            /* translators: %s: hora */
            esc_html(sprintf(__('Úsalo ahora: el código vale una sola vez y hasta las %s.', 'wp-connect-mcp'), $result['until']))
        );

        echo '<div class="card wp-connect-mcp-card">';
        echo '<h2>' . esc_html__('1. Copia este texto', 'wp-connect-mcp') . '</h2>';
        echo '<div class="notice notice-info inline"><p>' . esc_html__('No lleva tu contraseña: lleva un código que deja de valer al usarlo o a los 10 minutos. Aun así, pégalo solo en Claude Code de tu equipo, no en otros chats, correos ni documentos.', 'wp-connect-mcp') . '</p></div>';
        printf(
            '<textarea id="wp-connect-mcp-claude" class="large-text code" rows="22" readonly onclick="this.select()">%s</textarea>',
            esc_textarea($result['claude'])
        );
        printf(
            '<p><button type="button" class="button button-primary" data-wp-connect-mcp-copy="wp-connect-mcp-claude">%s</button></p>',
            esc_html__('Copiar', 'wp-connect-mcp')
        );

        echo '<h2>' . esc_html__('2. Pégalo en Claude Code', 'wp-connect-mcp') . '</h2>';
        echo '<p>' . esc_html__('En la app de escritorio (pestaña Code) o en la terminal, en la carpeta donde trabajas. Pulsa Intro y deja que Claude ejecute el comando: si te pide permiso para ejecutarlo, acéptalo.', 'wp-connect-mcp') . '</p>';

        echo '<h2>' . esc_html__('3. Comprueba la conexión', 'wp-connect-mcp') . '</h2>';
        echo '<p>' . esc_html__('Abre una sesión nueva de Claude Code (las que ya estaban abiertas no verán el sitio) y pregúntale: «¿Con qué usuario estás conectado a WordPress?». Debe decir el tuyo. En la terminal, /mcp también muestra la conexión:', 'wp-connect-mcp') . ' <code>' . esc_html($result['server']) . '</code>. ' . esc_html__('En la app de escritorio, /mcp solo dice cuántas conexiones hay.', 'wp-connect-mcp') . '</p>';
        echo '<p>' . esc_html(self::lifetimeText()) . '</p>';
        echo '</div>';
    }

    private static function renderConnections(WP_User $user): void
    {
        $connections = Grants::connectionsOf((int) $user->ID);

        echo '<h2>' . esc_html__('Tus conexiones con Claude', 'wp-connect-mcp') . '</h2>';

        if (!$connections) {
            echo '<p>' . esc_html__('Todavía no tienes ninguna.', 'wp-connect-mcp') . '</p>';
            return;
        }

        echo '<table class="widefat striped" style="max-width:60rem"><thead><tr>';
        foreach ([__('Nombre', 'wp-connect-mcp'), __('Creada', 'wp-connect-mcp'), __('Último uso', 'wp-connect-mcp'), __('Caduca', 'wp-connect-mcp'), __('Acciones', 'wp-connect-mcp')] as $heading) {
            echo '<th>' . esc_html($heading) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($connections as $item) {
            $uuid = (string) $item['uuid'];
            echo '<tr>';
            printf('<td>%s</td>', esc_html($item['name']));
            printf('<td>%s</td>', !empty($item['created']) ? esc_html(wp_date('d/m/Y', (int) $item['created'])) : '—');
            printf('<td>%s</td>', !empty($item['last_used']) ? esc_html(wp_date('d/m/Y', (int) $item['last_used'])) : esc_html__('Nunca', 'wp-connect-mcp'));
            printf('<td>%s</td>', esc_html(self::expiryLabel((int) $user->ID, $uuid)));
            echo '<td>';
            if (Connections::days() > 0 && Grants::hasAny((int) $user->ID)) {
                self::renderAction('renew', $uuid, __('Renovar', 'wp-connect-mcp'));
            }
            self::renderAction('revoke', $uuid, __('Revocar', 'wp-connect-mcp'));
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        echo '<p>' . esc_html__('Si el usuario es temporal o has terminado el trabajo, revoca la conexión. Si crees que alguien ha visto el texto antes de usarlo, revoca también la conexión que haya creado.', 'wp-connect-mcp') . '</p>';
    }

    /**
     * Direcciones a las que avisar cuando se publica a su hora una entrada programada del usuario.
     */
    private static function renderPublishNotice(WP_User $user): void
    {
        echo '<h2>' . esc_html__('Aviso por correo al publicarse una entrada programada', 'wp-connect-mcp') . '</h2>';
        echo '<p>' . esc_html__('Si lo activas, cuando una entrada programada de este usuario se publique a su hora, el sitio enviará un correo con el título, la dirección, la fecha y si lleva imagen destacada. Al programarla no se envía nada. Está desactivado por defecto. Claude no puede activarlo ni cambiar estas direcciones.', 'wp-connect-mcp') . '</p>';
        echo '<form method="post" style="max-width:60rem">';
        wp_nonce_field(self::MANAGE);
        echo '<input type="hidden" name="wp_connect_mcp_op" value="notify">';
        printf(
            '<p><label><input type="checkbox" name="wp_connect_mcp_notify_enabled" value="1"%s> %s</label></p>',
            PublishNotice::enabled((int) $user->ID) ? ' checked' : '',
            esc_html__('Activar el aviso por correo', 'wp-connect-mcp')
        );
        printf(
            '<p><label for="wp-connect-mcp-notify">%s</label><br><input type="text" id="wp-connect-mcp-notify" name="wp_connect_mcp_notify" class="large-text" value="%s" placeholder="%s"></p>',
            /* translators: %d: máximo */
            esc_html(sprintf(__('Direcciones separadas por comas (como mucho %d). Si desactivas el aviso, se guardan pero no se envía nada.', 'wp-connect-mcp'), PublishNotice::MAX_RECIPIENTS)),
            esc_attr(implode(', ', PublishNotice::recipients((int) $user->ID))),
            esc_attr__('marketing@example.com', 'wp-connect-mcp')
        );
        echo '<p>' . esc_html__('El correo sale cuando WordPress publica la entrada, que depende de su tarea programada (cron): en sitios con pocas visitas puede llegar con unos minutos de retraso. Si no llega, comprueba con soporte técnico que el sitio envía correo.', 'wp-connect-mcp') . '</p>';
        submit_button(esc_html__('Guardar aviso', 'wp-connect-mcp'), 'secondary', 'submit', false);
        echo '</form>';
    }

    private static function renderAction(string $op, string $uuid, string $label): void
    {
        echo '<form method="post" style="display:inline-block;margin-right:0.5em">';
        wp_nonce_field(self::MANAGE);
        printf('<input type="hidden" name="wp_connect_mcp_op" value="%s">', esc_attr($op));
        printf('<input type="hidden" name="wp_connect_mcp_uuid" value="%s">', esc_attr($uuid));
        printf(
            '<button type="submit" class="button%s">%s</button>',
            'revoke' === $op ? ' button-link-delete' : '',
            esc_html($label)
        );
        echo '</form>';
    }

    private static function expiryLabel(int $userId, string $uuid): string
    {
        $expires = Connections::expiresAt($userId, $uuid);

        if (0 === $expires) {
            return __('No caduca', 'wp-connect-mcp');
        }

        if (null === $expires) {
            /* translators: %d: días */
            return sprintf(__('%d días desde su próximo uso', 'wp-connect-mcp'), Connections::days());
        }

        return $expires < time()
            ? __('Caducada', 'wp-connect-mcp')
            : wp_date('d/m/Y H:i', $expires);
    }

    private static function lifetimeText(): string
    {
        $days = Connections::days();

        if (0 === $days) {
            return __('La conexión no caduca: revócala abajo cuando termines el trabajo.', 'wp-connect-mcp');
        }

        /* translators: %d: días */
        return sprintf(__('La conexión caduca a los %d días: renuévala abajo antes de que caduque, o crea otra. Si el usuario es temporal o terminas el trabajo, revócala.', 'wp-connect-mcp'), $days);
    }

    private static function renderNoAccess(): void
    {
        echo '<div class="notice notice-warning"><p>';
        echo esc_html__('Tu usuario no tiene acceso a Claude en este sitio, así que no puedes crear la conexión ni usar las que ya tengas. Pide a un administrador que te dé acceso en WP Connect → Acceso de Claude.', 'wp-connect-mcp');
        echo '</p></div>';

        if (current_user_can('promote_users')) {
            printf('<p><a class="button" href="%s">%s</a></p>', esc_url(GrantsPage::url()), esc_html__('Ir a Acceso de Claude', 'wp-connect-mcp'));
        }
    }

    private static function packagesLabel(WP_User $user): string
    {
        return implode(', ', array_map(static function (string $package): string {
            return Grants::PACKAGES[$package]['label'];
        }, Grants::packagesOf((int) $user->ID)));
    }

    private static function renderUnavailable(): void
    {
        echo '<div class="notice notice-warning"><p>';
        echo esc_html__('Las contraseñas de aplicación no están disponibles para tu usuario en este sitio, así que no se puede crear la conexión. Suele deberse a que el sitio no usa HTTPS o a que un plugin de seguridad las ha desactivado. Avisa a soporte técnico.', 'wp-connect-mcp');
        echo '</p></div>';
    }

    private static function roleLabel(WP_User $user): string
    {
        $names = wp_roles()->role_names;
        $roles = array_map(static function (string $role) use ($names): string {
            return isset($names[$role]) ? translate_user_role($names[$role]) : $role;
        }, array_values((array) $user->roles));

        return $roles ? implode(', ', $roles) : __('sin rol', 'wp-connect-mcp');
    }

    public static function endpoint(): string
    {
        return rest_url(Plugin::ROUTE_NAMESPACE . '/' . Plugin::ROUTE);
    }

    /**
     * Nombre de la conexión en Claude Code: wp-connect-mcp-<dominio con guiones>.
     */
    public static function serverName(): string
    {
        $host = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));

        return 'wp-connect-mcp-' . preg_replace('/[^a-z0-9-]/', '', str_replace('.', '-', $host));
    }

    public static function printCopyScript(): void
    {
        ?>
        <style>
        .wp-connect-mcp-user { margin: 1em 0; padding: 0.5em 1em; background: #f6f7f7; border-left: 4px solid #2271b1; }
        .wp-connect-mcp-user-name { font-size: 1.3em; }
        .wp-connect-mcp-card { max-width: 60rem; }
        </style>
        <script>
        document.querySelectorAll('[data-wp-connect-mcp-copy]').forEach(function (button) {
            button.addEventListener('click', function () {
                var field = document.getElementById(button.getAttribute('data-wp-connect-mcp-copy'));
                var done = function () { button.textContent = 'Copiado'; };
                field.select();
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(field.value).then(done, function () { document.execCommand('copy'); done(); });
                } else {
                    document.execCommand('copy');
                    done();
                }
            });
        });
        </script>
        <?php
    }
}
