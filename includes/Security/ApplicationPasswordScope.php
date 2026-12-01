<?php

namespace WpConnectMcp\Security;

use WP_Error;
use WP_REST_Request;
use WP_REST_Server;
use WP_User;
use WpConnectMcp\Admin\ConnectPage;
use WpConnectMcp\Plugin;

defined('ABSPATH') || exit;

/**
 * Las contraseñas de aplicación creadas desde «Conectar con Claude» solo valen para el endpoint MCP:
 * se rechazan en el resto de la API REST (wp/v2, batch…) y en XML-RPC. Y el endpoint MCP solo acepta
 * estas (Guard::canConnect()), para que toda conexión quede limitada.
 *
 * Además, un usuario con algún paquete de Claude no puede usar la API de WordPress con otras credenciales:
 * ni contraseñas de aplicación creadas a mano (REST y XML-RPC) ni XML-RPC con su contraseña normal. El
 * escritorio (wp-admin, y la API que usa con la sesión del navegador) no cambia. Desde la 0.5.2 quedan
 * fuera los administradores (`manage_options`), para que puedan usar a la vez otras integraciones como
 * Novamira: ya controlan el sitio desde el escritorio y el bloqueo no los limitaba. Filtro:
 * wp_connect_mcp_api_exempt. La contraseña de la conexión sigue valiendo solo para el MCP.
 */
final class ApplicationPasswordScope
{
    private const BLOCKED_MESSAGE = 'Este usuario tiene acceso de Claude: solo puede usar la API de WordPress a través de la conexión con Claude (MCP).';

    /**
     * @var bool
     */
    private static $pluginPassword = false;

    /**
     * Si blockOtherPasswords() está comprobando un usuario (para detectar la reentrada).
     *
     * @var bool
     */
    private static $checking = false;

    public static function register(): void
    {
        add_action('application_password_did_authenticate', [self::class, 'remember'], 10, 2);
        add_action('wp_authenticate_application_password_errors', [self::class, 'blockXmlRpc'], 10, 3);
        add_action('wp_authenticate_application_password_errors', [self::class, 'blockOtherPasswords'], 10, 3);
        add_filter('authenticate', [self::class, 'blockXmlRpcLogin'], 100);
        add_filter('rest_pre_dispatch', [self::class, 'restrictRoute'], 10, 3);
    }

    /**
     * @param \WP_User $user
     * @param array<string, mixed> $item
     */
    public static function remember($user, $item): void
    {
        self::$pluginPassword = self::isPluginPassword($item);
    }

    /**
     * @param \WP_User $user
     * @param array<string, mixed> $item
     */
    public static function blockXmlRpc(WP_Error $error, $user, $item): void
    {
        if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST && self::isPluginPassword($item)) {
            $error->add('wp_connect_mcp_password_scope', 'Esta contraseña de aplicación solo vale para la conexión con Claude (MCP).');
        }
    }

    /**
     * Contraseñas de aplicación que no son del plugin: rechazadas para cualquier usuario con paquetes,
     * salvo los exentos (administradores).
     *
     * @param \WP_User $user
     * @param array<string, mixed> $item
     */
    public static function blockOtherPasswords(WP_Error $error, $user, $item): void
    {
        if (self::isPluginPassword($item)) {
            return;
        }

        // Reentrada: algo dentro de la comprobación (un filtro de otro plugin) ha pedido el usuario actual y
        // WordPress vuelve a autenticar la misma contraseña. Se rechaza esta vuelta interior, sin registro, para
        // cortar el bucle; la decisión la toma la vuelta exterior, que es la que fija el usuario.
        if (self::$checking) {
            $error->add('wp_connect_mcp_api_reentry', self::BLOCKED_MESSAGE);
            return;
        }

        self::$checking = true;
        try {
            $restricted = self::isRestricted($user);
        } finally {
            self::$checking = false;
        }

        if (!$restricted) {
            return;
        }

        $error->add('wp_connect_mcp_api_blocked', self::BLOCKED_MESSAGE);
        self::logBlocked((int) $user->ID, 'contraseña de aplicación ajena al plugin');
    }

    /**
     * XML-RPC con usuario y contraseña (normal o de aplicación): rechazado para cualquier usuario con paquetes,
     * salvo los exentos (administradores).
     *
     * @param mixed $user
     * @return mixed
     */
    public static function blockXmlRpcLogin($user)
    {
        if (!defined('XMLRPC_REQUEST') || !XMLRPC_REQUEST || !self::isRestricted($user)) {
            return $user;
        }

        self::logBlocked((int) $user->ID, 'XML-RPC');

        return new WP_Error('wp_connect_mcp_api_blocked', self::BLOCKED_MESSAGE);
    }

    public static function usedPluginPassword(): bool
    {
        wp_get_current_user();

        return self::$pluginPassword;
    }

    /**
     * @param mixed $result
     * @return mixed
     */
    public static function restrictRoute($result, WP_REST_Server $server, WP_REST_Request $request)
    {
        // Asegura que la autenticación ya se ha hecho y que remember() ha podido ejecutarse.
        wp_get_current_user();

        if (!self::$pluginPassword) {
            return $result;
        }

        $mcp = '/' . Plugin::ROUTE_NAMESPACE . '/' . Plugin::ROUTE;
        $route = untrailingslashit($request->get_route());

        if ($route === $mcp || 0 === strpos($route, $mcp . '/')) {
            return $result;
        }

        return new WP_Error(
            'wp_connect_mcp_password_scope',
            'Esta contraseña de aplicación solo vale para la conexión con Claude (MCP), no para el resto de la API.',
            ['status' => 403]
        );
    }

    /**
     * Usuarios que no pueden usar la API fuera del MCP: los que tienen algún paquete y no están exentos.
     * Por defecto quedan exentos los que pueden `manage_options` (administradores del sitio).
     *
     * @param mixed $user
     */
    public static function isRestricted($user): bool
    {
        if (!$user instanceof WP_User || !Grants::hasAny((int) $user->ID)) {
            return false;
        }

        return !self::isExempt($user);
    }

    /**
     * Se llama mientras WordPress autentica la contraseña de aplicación, cuando aún no hay usuario actual.
     * Por eso no usa user_can(): los filtros de capacidades de otros plugins (user_has_cap, map_meta_cap)
     * pueden pedir el usuario actual, eso vuelve a autenticar la contraseña y entra en bucle hasta agotar la
     * memoria (choque con Novamira, 01/12/2026). Se leen las capacidades del rol guardadas en el propio usuario.
     */
    public static function isExempt(WP_User $user): bool
    {
        $admin = !empty($user->allcaps['manage_options']) || (is_multisite() && is_super_admin((int) $user->ID));

        return (bool) apply_filters('wp_connect_mcp_api_exempt', $admin, $user);
    }

    /**
     * Anota el rechazo en el registro como mucho una vez por usuario y hora, para que una integración
     * que reintenta no llene el registro y desplace el resto.
     */
    private static function logBlocked(int $userId, string $via): void
    {
        $key = 'wp_connect_mcp_api_blocked_' . $userId;
        if (get_transient($key)) {
            return;
        }

        set_transient($key, 1, HOUR_IN_SECONDS);
        AuditLog::add($userId, 'api', '', 'denied: API fuera del MCP (' . $via . ')');
    }

    /**
     * @param mixed $item
     */
    private static function isPluginPassword($item): bool
    {
        return is_array($item) && ConnectPage::APP_ID === ($item['app_id'] ?? '');
    }
}
