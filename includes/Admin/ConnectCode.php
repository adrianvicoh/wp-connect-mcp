<?php

namespace WpConnectMcp\Admin;

use WP_Application_Passwords;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;
use WpConnectMcp\Plugin;
use WpConnectMcp\Security\AuditLog;
use WpConnectMcp\Security\Connections;
use WpConnectMcp\Security\Grants;

defined('ABSPATH') || exit;

/**
 * Código de un solo uso para conectar Claude Code sin mostrar la contraseña (punto 33 de post-create-wwwarcelona).
 *
 * La página «Conectar con Claude» crea el código (10 minutos, ligado al usuario) y da un texto para pegar en
 * Claude Code. El comando de ese texto envía el código a ROUTE y recibe la cabecera Authorization, que guarda
 * con `claude mcp add` sin imprimirla. La contraseña de aplicación se crea en ese momento: nunca se guarda en
 * claro ni se muestra en la página. Si el código se filtra después de usarlo (historial, acta), ya no vale.
 */
final class ConnectCode
{
    public const ROUTE = 'connect';
    public const HEADER = 'X-WP-Connect-Code';
    private const PREFIX = 'wp_connect_mcp_connect_';
    private const TTL = 600;
    private const LENGTH = 32;

    /**
     * @return array{code: string, expires: int}
     */
    public static function create(WP_User $user, bool $revokePrevious): array
    {
        $code = wp_generate_password(self::LENGTH, false, false);
        $expires = time() + self::TTL;

        set_transient(self::key($code), [
            'user' => (int) $user->ID,
            'revoke' => $revokePrevious,
            'expires' => $expires,
        ], self::TTL);

        AuditLog::add((int) $user->ID, 'connect', '', 'código de conexión creado');

        return ['code' => $code, 'expires' => $expires];
    }

    public static function url(): string
    {
        return rest_url(Plugin::ROUTE_NAMESPACE . '/' . self::ROUTE);
    }

    public static function registerRoute(): void
    {
        register_rest_route(Plugin::ROUTE_NAMESPACE, '/' . self::ROUTE, [
            'methods' => 'POST',
            'callback' => [self::class, 'exchange'],
            // La credencial es el código de la cabecera, que se comprueba en exchange().
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public static function exchange(WP_REST_Request $request)
    {
        $code = (string) $request->get_header(str_replace('-', '_', strtolower(self::HEADER)));
        $data = self::consume($code);
        if (null === $data) {
            return new WP_Error(
                'wp_connect_mcp_connect_code_invalid',
                'El código de conexión no es válido, ya se ha usado o ha caducado (dura 10 minutos). Crea otra conexión en Herramientas → Conectar con Claude.',
                ['status' => 401]
            );
        }

        $userId = (int) $data['user'];
        $user = get_userdata($userId);
        if (!$user instanceof WP_User || !Grants::hasAny($userId) || !user_can($user, 'edit_posts')) {
            AuditLog::add($userId, 'connect', '', 'denied: sin acceso al canjear el código');
            return new WP_Error('wp_connect_mcp_no_access', 'Este usuario ya no tiene acceso a Claude en este sitio. Pide a un administrador que te lo dé en Usuarios → Acceso de Claude.', ['status' => 403]);
        }

        if (!wp_is_application_passwords_available_for_user($user)) {
            return new WP_Error('wp_connect_mcp_passwords_unavailable', 'Las contraseñas de aplicación no están disponibles para este usuario. Avisa a soporte técnico.', ['status' => 403]);
        }

        if (!empty($data['revoke'])) {
            Grants::revokeConnections($userId, $userId);
        }

        $created = WP_Application_Passwords::create_new_application_password($userId, [
            'name' => sprintf('Claude Code · %s', wp_date('d/m/Y H:i:s')),
            'app_id' => ConnectPage::APP_ID,
        ]);
        if (is_wp_error($created)) {
            return $created;
        }

        Connections::start($userId, (string) $created[1]['uuid']);
        AuditLog::add($userId, 'connect', '', 'ok, conexión creada con el código');

        $response = new WP_REST_Response([
            'authorization' => 'Basic ' . base64_encode($user->user_login . ':' . $created[0]),
            'user' => $user->user_login,
            'name' => ConnectPage::serverName(),
            'mcp' => ConnectPage::endpoint(),
        ], 200);
        $response->header('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * Lee y borra el código. Solo vale una vez: si dos envíos llegan a la vez, solo sigue el que consigue borrarlo.
     *
     * @return array<string, mixed>|null
     */
    private static function consume(string $code): ?array
    {
        if (!preg_match('/^[A-Za-z0-9]{' . self::LENGTH . '}$/', $code)) {
            return null;
        }

        $key = self::key($code);
        $data = get_transient($key);
        if (!is_array($data) || !delete_transient($key) || (int) ($data['expires'] ?? 0) < time()) {
            return null;
        }

        return $data;
    }

    private static function key(string $code): string
    {
        return self::PREFIX . hash('sha256', $code);
    }
}
