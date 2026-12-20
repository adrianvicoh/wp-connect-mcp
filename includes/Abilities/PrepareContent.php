<?php

namespace WpConnectMcp\Abilities;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;
use WpConnectMcp\Plugin;
use WpConnectMcp\Security\AuditLog;
use WpConnectMcp\Security\Grants;
use WpConnectMcp\Security\Guard;
use WpConnectMcp\Support\UploadLink;

defined('ABSPATH') || exit;

/**
 * Envío del contenido de una entrada sin pasarlo por el contexto del agente (punto 12 de post-create-wwwarcelona).
 *
 * La ability da un enlace de un solo uso (como prepare-upload). El agente envía el archivo HTML tal cual con curl
 * a CONTENT_ROUTE y recibe content_ref, que create-post, update-post y create-translation aceptan en lugar de
 * content. El contenido se guarda REF_TTL segundos, ligado al usuario; solo ese usuario puede usarlo, y se filtra
 * igual que content al guardarlo en la entrada.
 */
final class PrepareContent
{
    public const NAME = 'wp-connect-mcp/prepare-content';
    public const CONTENT_ROUTE = 'content';
    private const TOKEN_PREFIX = 'wp_connect_mcp_content_link_';
    private const REF_PREFIX = 'wp_connect_mcp_content_ref_';
    private const REF_TTL = 3600;
    private const REF_LENGTH = 32;
    private const DEFAULT_MAX_BYTES = 1048576;

    public static function register(): void
    {
        wp_register_ability(self::NAME, Guard::protect(self::NAME, [
            'label' => 'Preparar envío de contenido',
            'description' => 'Prepara el envío del contenido de una entrada (HTML o marcado de bloques) desde un archivo, sin pasarlo por el contexto del agente: devuelve un enlace de un solo uso (caduca a los 15 minutos) y el comando curl para enviar el archivo tal cual (en PowerShell, el de «curl_powershell», con curl.exe). La respuesta del envío trae content_ref (vale 1 hora, solo para este usuario), content_hash (MD5 del archivo recibido, igual que md5sum) y content_length. Después, create-post, update-post o create-translation con content_ref en lugar de content. Un enlace por archivo.',
            'category' => Plugin::CATEGORY,
            'input_schema' => [
                'type' => 'object',
                'default' => [],
                'properties' => [
                    'file' => ['type' => 'string', 'description' => 'Ruta del archivo que se enviará, solo para escribirla en el comando curl (por defecto, post.html).'],
                ],
                'additionalProperties' => false,
            ],
            'output_schema' => [
                'type' => 'object',
                'properties' => [
                    'upload_url' => ['type' => 'string'],
                    'method' => ['type' => 'string'],
                    'headers' => ['type' => 'object'],
                    'max_bytes' => ['type' => 'integer'],
                    'expires_at' => ['type' => 'string'],
                    'curl' => ['type' => 'string'],
                    'curl_powershell' => ['type' => 'string'],
                ],
                'required' => ['upload_url', 'method', 'headers', 'max_bytes', 'expires_at', 'curl', 'curl_powershell'],
            ],
            'execute_callback' => [self::class, 'execute'],
            'permission_callback' => [self::class, 'permission'],
            'meta' => ['annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => false]],
        ]));
    }

    /**
     * @param array<string, mixed>|null $input
     */
    public static function permission($input = null): bool
    {
        return current_user_can('edit_posts');
    }

    /**
     * @param array<string, mixed>|null $input
     * @return array<string, mixed>
     */
    public static function execute($input = null): array
    {
        $input = (array) $input;
        $link = UploadLink::create(self::TOKEN_PREFIX, []);
        $url = rest_url(Plugin::ROUTE_NAMESPACE . '/' . self::CONTENT_ROUTE);
        $file = trim((string) ($input['file'] ?? ''));

        return [
            'upload_url' => $url,
            'method' => 'POST',
            'headers' => [UploadLink::HEADER => $link['token'], 'Content-Type' => 'text/html; charset=utf-8'],
            'max_bytes' => self::maxBytes(),
            'expires_at' => gmdate('c', $link['expires']),
            'curl' => UploadLink::curl($link['token'], '' !== $file ? $file : 'post.html', $url, 'text/html; charset=utf-8'),
            'curl_powershell' => UploadLink::curlPowerShell($link['token'], '' !== $file ? $file : 'post.html', $url, 'text/html; charset=utf-8'),
        ];
    }

    public static function maxBytes(): int
    {
        return (int) apply_filters('wp_connect_mcp_max_content_bytes', self::DEFAULT_MAX_BYTES);
    }

    public static function registerRoute(): void
    {
        register_rest_route(Plugin::ROUTE_NAMESPACE, '/' . self::CONTENT_ROUTE, [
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
        $link = UploadLink::consume(self::TOKEN_PREFIX, UploadLink::token($request));
        if (null === $link) {
            return new WP_Error(
                'wp_connect_mcp_upload_link_invalid',
                'El enlace de envío no es válido, ya se ha usado o ha caducado. Pide otro con prepare-content.',
                ['status' => 401]
            );
        }

        $userId = (int) $link['user'];
        $user = get_userdata($userId);
        if (!$user instanceof WP_User || !Grants::allows(self::NAME, $userId) || !UploadLink::connectionAlive($link) || !user_can($user, 'edit_posts')) {
            AuditLog::add($userId, self::NAME, '', 'denied: envío de contenido');
            return new WP_Error('wp_connect_mcp_upload_forbidden', 'Este usuario ya no puede enviar contenido por la conexión con Claude.', ['status' => 403]);
        }

        $content = $request->get_body();
        if ('' === trim($content)) {
            return new WP_Error('wp_connect_mcp_content_empty', 'El archivo enviado está vacío.', ['status' => 400]);
        }

        if (strlen($content) > self::maxBytes()) {
            return new WP_Error(
                'wp_connect_mcp_content_too_large',
                sprintf('El contenido supera el máximo de %d KB.', (int) floor(self::maxBytes() / 1024)),
                ['status' => 413]
            );
        }

        if (wp_check_invalid_utf8($content) !== $content) {
            return new WP_Error('wp_connect_mcp_content_encoding', 'El archivo no está en UTF-8.', ['status' => 400]);
        }

        $ref = wp_generate_password(self::REF_LENGTH, false, false);
        $expires = time() + self::REF_TTL;
        set_transient(self::refKey($ref), ['user' => $userId, 'content' => $content, 'expires' => $expires], self::REF_TTL);
        AuditLog::add($userId, self::NAME, '', sprintf('ok, contenido recibido (%d bytes)', strlen($content)));

        return new WP_REST_Response([
            'content_ref' => $ref,
            'content_hash' => md5($content),
            'content_length' => function_exists('mb_strlen') ? mb_strlen($content) : strlen($content),
            'expires_at' => gmdate('c', $expires),
        ], 201);
    }

    /**
     * Contenido enviado por este usuario con ese content_ref, o null si no existe, ha caducado o es de otro.
     */
    public static function resolve(string $ref, int $userId): ?string
    {
        if (!preg_match('/^[A-Za-z0-9]{' . self::REF_LENGTH . '}$/', $ref)) {
            return null;
        }

        $data = get_transient(self::refKey($ref));
        if (!is_array($data) || (int) ($data['user'] ?? 0) !== $userId || (int) ($data['expires'] ?? 0) < time()) {
            return null;
        }

        return (string) $data['content'];
    }

    private static function refKey(string $ref): string
    {
        return self::REF_PREFIX . hash('sha256', $ref);
    }
}
