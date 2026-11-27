<?php

namespace WpConnectMcp\Abilities;

use WpConnectMcp\Plugin;
use WpConnectMcp\Security\Connections;
use WpConnectMcp\Security\Grants;
use WpConnectMcp\Security\Guard;
use WpConnectMcp\Support\Languages;

defined('ABSPATH') || exit;

final class GetCurrentUser
{
    public const NAME = 'wp-connect-mcp/get-current-user';

    public static function register(): void
    {
        wp_register_ability(self::NAME, Guard::protect(self::NAME, [
            'label' => 'Consultar usuario conectado',
            'description' => 'Devuelve el usuario, las capacidades relevantes, los paquetes de herramientas otorgados a la conexión, la versión del plugin, el alcance de la contraseña, cuándo caduca esta conexión y datos básicos del sitio (zona horaria, versión de WordPress y si están activos Yoast, Elementor y el plugin de idiomas), sin correo ni otros datos personales.',
            'category' => Plugin::CATEGORY,
            'input_schema' => ['type' => 'object', 'default' => [], 'properties' => [], 'additionalProperties' => false],
            'output_schema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'login' => ['type' => 'string'],
                    'display_name' => ['type' => 'string'],
                    'roles' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'can' => [
                        'type' => 'object',
                        'properties' => [
                            'publish_posts' => ['type' => 'boolean'],
                            'edit_others_posts' => ['type' => 'boolean'],
                            'upload_files' => ['type' => 'boolean'],
                        ],
                        'required' => ['publish_posts', 'edit_others_posts', 'upload_files'],
                    ],
                    'packages' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Paquetes de herramientas otorgados por un administrador.'],
                    'version' => ['type' => 'string', 'description' => 'Versión de WP Connect MCP instalada en el sitio.'],
                    'password_scope' => ['type' => 'string', 'enum' => ['mcp'], 'description' => 'La contraseña de la conexión solo vale para este MCP, y el usuario no puede usar la API de WordPress con otras credenciales.'],
                    'connection' => [
                        'type' => 'object',
                        'description' => 'Caducidad de la conexión usada en esta llamada. Al caducar, el MCP responde 401 wp_connect_mcp_connection_expired; se renueva en Herramientas → Conectar con Claude.',
                        'properties' => [
                            'expires' => ['type' => 'boolean'],
                            'expires_at' => ['type' => ['string', 'null'], 'description' => 'Fecha de caducidad (ISO 8601, UTC) o null si no caduca.'],
                            'days_left' => ['type' => ['integer', 'null'], 'description' => 'Días completos que quedan o null si no caduca.'],
                        ],
                        'required' => ['expires', 'expires_at', 'days_left'],
                    ],
                    'site' => [
                        'type' => 'object',
                        'description' => 'Datos básicos del sitio, sin necesidad de leer la API pública.',
                        'properties' => [
                            'timezone' => ['type' => 'string', 'description' => 'Zona horaria del sitio (p. ej. Europe/Madrid, o un desfase fijo como +01:00). scheduled_date sin desfase se interpreta en ella.'],
                            'gmt_offset' => ['type' => 'number', 'description' => 'Desfase actual respecto a UTC, en horas.'],
                            'wordpress_version' => ['type' => 'string'],
                            'yoast_active' => ['type' => 'boolean'],
                            'elementor_active' => ['type' => 'boolean'],
                            'elementor_pro_active' => ['type' => 'boolean'],
                            'languages_plugin' => ['type' => 'string', 'enum' => ['wpml', 'polylang', 'none']],
                        ],
                        'required' => ['timezone', 'gmt_offset', 'wordpress_version', 'yoast_active', 'elementor_active', 'elementor_pro_active', 'languages_plugin'],
                    ],
                ],
                'required' => ['id', 'login', 'display_name', 'roles', 'can', 'packages', 'version', 'password_scope', 'connection', 'site'],
            ],
            'execute_callback' => [self::class, 'execute'],
            'permission_callback' => [self::class, 'permission'],
            'meta' => ['annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true]],
        ]));
    }

    public static function permission(): bool
    {
        return current_user_can('edit_posts');
    }

    /**
     * @return array<string, mixed>
     */
    public static function execute(): array
    {
        $user = wp_get_current_user();

        return [
            'id' => (int) $user->ID,
            'login' => $user->user_login,
            'display_name' => $user->display_name,
            'roles' => array_values((array) $user->roles),
            'can' => [
                'publish_posts' => current_user_can('publish_posts'),
                'edit_others_posts' => current_user_can('edit_others_posts'),
                'upload_files' => current_user_can('upload_files'),
            ],
            'packages' => Grants::packagesOf((int) $user->ID),
            'version' => WP_CONNECT_MCP_VERSION,
            // Siempre «mcp»: el servidor solo acepta contraseñas de la página, limitadas a esta ruta (Guard::canConnect()).
            'password_scope' => 'mcp',
            'connection' => Connections::current(),
            'site' => self::site(),
        ];
    }

    /**
     * Solo datos que la API pública o el escritorio ya muestran a quien tiene edit_posts.
     *
     * @return array<string, mixed>
     */
    private static function site(): array
    {
        return [
            'timezone' => wp_timezone_string(),
            'gmt_offset' => (float) get_option('gmt_offset'),
            'wordpress_version' => (string) get_bloginfo('version'),
            'yoast_active' => defined('WPSEO_VERSION') || defined('WPSEO_FILE') || class_exists('WPSEO_Options'),
            'elementor_active' => defined('ELEMENTOR_VERSION') || did_action('elementor/loaded') > 0,
            'elementor_pro_active' => defined('ELEMENTOR_PRO_VERSION'),
            'languages_plugin' => Languages::plugin(),
        ];
    }
}
