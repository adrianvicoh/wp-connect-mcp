<?php

namespace WpConnectMcp\Security;

use WP_Application_Passwords;
use WP_Error;
use WpConnectMcp\Admin\ConnectPage;

defined('ABSPATH') || exit;

/**
 * Caducidad de las conexiones (contraseñas de aplicación creadas por el plugin).
 *
 * Cada conexión caduca a los N días de crearse o renovarse (filtro wp_connect_mcp_connection_days; 0, sin
 * caducidad). La fecha se guarda por uuid en el campo de usuario META. Las conexiones anteriores a la 0.5.0
 * no tienen fecha: la reciben en su primer uso, para no cortarlas de golpe al actualizar.
 */
final class Connections
{
    public const META = 'wp_connect_mcp_expires';
    private const DEFAULT_DAYS = 30;

    public static function register(): void
    {
        add_action('wp_authenticate_application_password_errors', [self::class, 'blockExpired'], 10, 3);
    }

    public static function days(): int
    {
        return max(0, (int) apply_filters('wp_connect_mcp_connection_days', self::DEFAULT_DAYS));
    }

    /**
     * Fecha de caducidad (timestamp), null si no tiene (conexión anterior a la 0.5.0 aún sin usar) o 0 si no caduca.
     */
    public static function expiresAt(int $userId, string $uuid): ?int
    {
        if (0 === self::days()) {
            return 0;
        }

        $map = self::map($userId);

        return isset($map[$uuid]) ? (int) $map[$uuid] : null;
    }

    /**
     * Caducidad de la conexión con la que se ha autenticado esta petición (solo la propia).
     *
     * @return array{expires: bool, expires_at: ?string, days_left: ?int}
     */
    public static function current(): array
    {
        $none = ['expires' => false, 'expires_at' => null, 'days_left' => null];
        $uuid = function_exists('rest_get_authenticated_app_password') ? rest_get_authenticated_app_password() : null;
        $userId = get_current_user_id();
        if (!is_string($uuid) || '' === $uuid || $userId <= 0) {
            return $none;
        }

        $expires = self::expiresAt($userId, $uuid);
        if (null === $expires || 0 === $expires) {
            return $none;
        }

        return [
            'expires' => true,
            'expires_at' => gmdate('c', $expires),
            'days_left' => max(0, (int) floor(($expires - time()) / DAY_IN_SECONDS)),
        ];
    }

    public static function isExpired(int $userId, string $uuid): bool
    {
        $expires = self::expiresAt($userId, $uuid);

        return null !== $expires && 0 !== $expires && $expires < time();
    }

    /**
     * Fija la caducidad a N días desde ahora (al crear o renovar la conexión).
     */
    public static function start(int $userId, string $uuid): void
    {
        $map = self::map($userId);
        $map[$uuid] = time() + self::days() * DAY_IN_SECONDS;
        self::save($userId, $map);
    }

    /**
     * Renueva una conexión propia del plugin. False si no existe.
     */
    public static function renew(int $userId, string $uuid): bool
    {
        if (!self::find($userId, $uuid)) {
            return false;
        }

        self::start($userId, $uuid);
        AuditLog::add($userId, 'renew', $userId, sprintf('conexión renovada %d días', self::days()));

        return true;
    }

    /**
     * Revoca una conexión propia del plugin. False si no existe o no se ha podido borrar.
     */
    public static function revoke(int $userId, string $uuid): bool
    {
        if (!self::find($userId, $uuid) || true !== WP_Application_Passwords::delete_application_password($userId, $uuid)) {
            return false;
        }

        $map = self::map($userId);
        unset($map[$uuid]);
        self::save($userId, $map);
        AuditLog::add($userId, 'revoke', $userId, '1 conexión, desde la página');

        return true;
    }

    /**
     * Al autenticar con una contraseña del plugin: caducada, rechazada; sin fecha (anterior a la 0.5.0), la recibe ahora.
     *
     * @param \WP_User $user
     * @param array<string, mixed> $item
     */
    public static function blockExpired(WP_Error $error, $user, $item): void
    {
        if (!is_array($item) || ConnectPage::APP_ID !== ($item['app_id'] ?? '') || !isset($item['uuid'])) {
            return;
        }

        $userId = (int) $user->ID;
        $uuid = (string) $item['uuid'];

        if (null === self::expiresAt($userId, $uuid)) {
            self::start($userId, $uuid);
            return;
        }

        if (self::isExpired($userId, $uuid)) {
            $error->add(
                'wp_connect_mcp_connection_expired',
                'Esta conexión con Claude ha caducado. Renuévala o crea otra en Herramientas → Conectar con Claude.'
            );
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function find(int $userId, string $uuid): ?array
    {
        foreach (Grants::connectionsOf($userId) as $item) {
            if ($uuid === ($item['uuid'] ?? '')) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @return array<string, int>
     */
    private static function map(int $userId): array
    {
        $map = get_user_meta($userId, self::META, true);

        return is_array($map) ? $map : [];
    }

    /**
     * @param array<string, int> $map
     */
    private static function save(int $userId, array $map): void
    {
        // Quita las fechas de conexiones que ya no existen (revocadas desde el perfil o por falta de paquetes).
        $alive = array_column(Grants::connectionsOf($userId), 'uuid');
        $map = array_intersect_key($map, array_flip($alive));

        if ($map) {
            update_user_meta($userId, self::META, $map);
        } else {
            delete_user_meta($userId, self::META);
        }
    }
}
