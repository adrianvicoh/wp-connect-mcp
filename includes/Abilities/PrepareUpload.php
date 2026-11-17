<?php

namespace WpConnectMcp\Abilities;

use WP_Application_Passwords;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;
use WpConnectMcp\Plugin;
use WpConnectMcp\Security\AuditLog;
use WpConnectMcp\Security\Grants;
use WpConnectMcp\Security\Guard;
use WpConnectMcp\Support\PostAccess;

defined('ABSPATH') || exit;

/**
 * Subida de imágenes sin pasar el archivo por el contexto del agente (petición 30 de post-create-wwwarcelona).
 *
 * La ability da un enlace de un solo uso, ligado al usuario, a su conexión y a los datos de la imagen
 * (nombre, alt, título y entrada). El agente envía el archivo tal cual con curl a la ruta REST UPLOAD_ROUTE
 * con el token en la cabecera TOKEN_HEADER. La ruta no usa la contraseña de la conexión (que solo vale para
 * el MCP): la credencial es el token, y al recibir el archivo se vuelven a comprobar paquete, conexión,
 * upload_files y entrada propia antes de guardarlo con UploadMedia::store().
 */
final class PrepareUpload
{
    public const NAME = 'wp-connect-mcp/prepare-upload';
    public const UPLOAD_ROUTE = 'upload';
    public const TOKEN_HEADER = 'X-WP-Connect-Upload';
    private const TOKEN_PREFIX = 'wp_connect_mcp_upload_';
    private const TTL = 900;

    public static function register(): void
    {
        wp_register_ability(self::NAME, Guard::protect(self::NAME, [
            'label' => 'Preparar subida de imagen',
            'description' => 'Prepara la subida de una imagen sin pasar el archivo por el contexto del agente: devuelve un enlace de un solo uso (caduca a los 15 minutos) para enviar el archivo con curl. Ejecutar el comando de «curl» desde la carpeta de la imagen (o cambiar la ruta tras @); responde con el mismo JSON que upload-media (id, url, file_hash = MD5 del archivo recibido). Mismas reglas que upload-media: JPEG, PNG, WebP o GIF, máximo 2 MB por defecto. Un enlace por imagen; si la subida falla, pedir otro.',
            'category' => Plugin::CATEGORY,
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'filename' => ['type' => 'string', 'description' => 'Nombre con el que se guarda la imagen, con extensión.'],
                    'alt' => ['type' => 'string', 'description' => 'Texto alternativo.'],
                    'title' => ['type' => 'string', 'description' => 'Título del medio.'],
                    'post_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Entrada propia a la que adjuntar la imagen (opcional).'],
                ],
                'required' => ['filename'],
                'additionalProperties' => false,
            ],
            'output_schema' => [
                'type' => 'object',
                'properties' => [
                    'upload_url' => ['type' => 'string'],
                    'method' => ['type' => 'string'],
                    'headers' => ['type' => 'object'],
                    'filename' => ['type' => 'string'],
                    'max_bytes' => ['type' => 'integer'],
                    'expires_at' => ['type' => 'string'],
                    'curl' => ['type' => 'string'],
                ],
                'required' => ['upload_url', 'method', 'headers', 'filename', 'max_bytes', 'expires_at', 'curl'],
            ],
            'execute_callback' => [self::class, 'execute'],
            'permission_callback' => [UploadMedia::class, 'permission'],
            'meta' => ['annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => false]],
        ]));
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public static function execute(array $input)
    {
        $filename = sanitize_file_name((string) $input['filename']);
        $type = wp_check_filetype($filename, UploadMedia::ALLOWED_MIMES);
        if ('' === $filename || empty($type['type'])) {
            return new WP_Error(
                'wp_connect_mcp_invalid_filename',
                'filename debe acabar en .jpg, .jpeg, .png, .webp o .gif.',
                ['status' => 400]
            );
        }

        $userId = get_current_user_id();
        $app = function_exists('rest_get_authenticated_app_password') ? rest_get_authenticated_app_password() : null;
        $token = wp_generate_password(48, false, false);
        $expires = time() + self::TTL;

        set_transient(self::key($token), [
            'user' => $userId,
            'app' => is_string($app) ? $app : '',
            'filename' => $filename,
            'alt' => array_key_exists('alt', $input) ? (string) $input['alt'] : '',
            'title' => array_key_exists('title', $input) ? (string) $input['title'] : '',
            'post_id' => (int) ($input['post_id'] ?? 0),
            'expires' => $expires,
        ], self::TTL);

        $url = rest_url(Plugin::ROUTE_NAMESPACE . '/' . self::UPLOAD_ROUTE);

        return [
            'upload_url' => $url,
            'method' => 'POST',
            'headers' => [self::TOKEN_HEADER => $token, 'Content-Type' => 'application/octet-stream'],
            'filename' => $filename,
            'max_bytes' => UploadMedia::maxBytes(),
            'expires_at' => gmdate('c', $expires),
            // Valores sin comillas simples: el token es alfanumérico, sanitize_file_name() las quita y la URL es de rest_url().
            'curl' => sprintf(
                "curl -sS -H '%s: %s' -H 'Content-Type: application/octet-stream' --data-binary '@%s' '%s'",
                self::TOKEN_HEADER,
                $token,
                $filename,
                str_replace("'", '%27', $url)
            ),
        ];
    }

    public static function registerRoute(): void
    {
        register_rest_route(Plugin::ROUTE_NAMESPACE, '/' . self::UPLOAD_ROUTE, [
            'methods' => 'POST, PUT',
            'callback' => [self::class, 'receive'],
            // La credencial es el token de la cabecera, que se comprueba en receive().
            'permission_callback' => '__return_true',
        ]);
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public static function receive(WP_REST_Request $request)
    {
        $token = (string) $request->get_header(str_replace('-', '_', strtolower(self::TOKEN_HEADER)));
        $link = self::consume($token);
        if (null === $link) {
            return new WP_Error(
                'wp_connect_mcp_upload_link_invalid',
                'El enlace de subida no es válido, ya se ha usado o ha caducado. Pide otro con prepare-upload.',
                ['status' => 401]
            );
        }

        $userId = (int) $link['user'];
        $denied = self::recheck($link);
        if ($denied) {
            AuditLog::add($userId, self::NAME, $link['post_id'] ?: '', 'denied: subida (' . $denied->get_error_code() . ')');
            return $denied;
        }

        $result = UploadMedia::store($request->get_body(), $link);
        if (is_wp_error($result)) {
            AuditLog::add($userId, self::NAME, $link['post_id'] ?: '', 'error en la subida: ' . $result->get_error_code());
            return $result;
        }

        AuditLog::add($userId, self::NAME, $result['id'], 'ok, imagen subida');

        return new WP_REST_Response($result, 201);
    }

    /**
     * Lee y borra el enlace. Solo vale una vez: si dos envíos llegan a la vez, solo sigue el que consigue borrarlo.
     *
     * @return array<string, mixed>|null
     */
    private static function consume(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9]{48}$/', $token)) {
            return null;
        }

        $key = self::key($token);
        $link = get_transient($key);
        if (!is_array($link) || !delete_transient($key) || (int) ($link['expires'] ?? 0) < time()) {
            return null;
        }

        return $link;
    }

    /**
     * Lo que se comprobó al crear el enlace puede haber cambiado: paquete, conexión, rol o entrada.
     *
     * @param array<string, mixed> $link
     */
    private static function recheck(array $link): ?WP_Error
    {
        $userId = (int) $link['user'];
        $user = get_userdata($userId);
        $forbidden = new WP_Error('wp_connect_mcp_upload_forbidden', 'Este usuario ya no puede subir imágenes por la conexión con Claude.', ['status' => 403]);

        if (!$user instanceof WP_User || !Grants::allows(self::NAME, $userId)) {
            return $forbidden;
        }

        // La conexión con la que se pidió el enlace debe seguir existiendo: revocarla anula sus enlaces.
        if ('' === $link['app'] || null === WP_Application_Passwords::get_user_application_password($userId, (string) $link['app'])) {
            return $forbidden;
        }

        wp_set_current_user($userId);
        $allowed = UploadMedia::permission(['post_id' => (int) $link['post_id']]);
        if (is_wp_error($allowed)) {
            return $allowed;
        }

        return true === $allowed ? null : $forbidden;
    }

    private static function key(string $token): string
    {
        return self::TOKEN_PREFIX . hash('sha256', $token);
    }
}
