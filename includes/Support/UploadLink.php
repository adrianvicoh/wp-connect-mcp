<?php

namespace WpConnectMcp\Support;

use WP_Application_Passwords;
use WP_REST_Request;
use WpConnectMcp\Security\Connections;

defined('ABSPATH') || exit;

/**
 * Enlaces de un solo uso para enviar un archivo sin pasarlo por el contexto del agente (prepare-upload y
 * prepare-content). El token va en la cabecera HEADER; se guarda solo su huella, ligado al usuario y a la
 * conexión (contraseña de aplicación) con la que se pidió, y caduca a los TTL segundos.
 */
final class UploadLink
{
    public const HEADER = 'X-WP-Connect-Upload';
    public const TTL = 900;
    private const LENGTH = 48;

    /**
     * @param array<string, mixed> $data
     * @return array{token: string, expires: int}
     */
    public static function create(string $prefix, array $data): array
    {
        $app = function_exists('rest_get_authenticated_app_password') ? rest_get_authenticated_app_password() : null;
        $token = wp_generate_password(self::LENGTH, false, false);
        $expires = time() + self::TTL;

        set_transient(self::key($prefix, $token), [
            'user' => get_current_user_id(),
            'app' => is_string($app) ? $app : '',
            'expires' => $expires,
        ] + $data, self::TTL);

        return ['token' => $token, 'expires' => $expires];
    }

    public static function token(WP_REST_Request $request): string
    {
        return (string) $request->get_header(str_replace('-', '_', strtolower(self::HEADER)));
    }

    /**
     * Lee y borra el enlace. Solo vale una vez: si dos envíos llegan a la vez, solo sigue el que consigue borrarlo.
     *
     * @return array<string, mixed>|null
     */
    public static function consume(string $prefix, string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9]{' . self::LENGTH . '}$/', $token)) {
            return null;
        }

        $key = self::key($prefix, $token);
        $link = get_transient($key);
        if (!is_array($link) || !delete_transient($key) || (int) ($link['expires'] ?? 0) < time()) {
            return null;
        }

        return $link;
    }

    /**
     * La conexión con la que se pidió el enlace debe seguir existiendo y sin caducar: revocarla anula sus enlaces.
     *
     * @param array<string, mixed> $link
     */
    public static function connectionAlive(array $link): bool
    {
        $userId = (int) ($link['user'] ?? 0);
        $app = (string) ($link['app'] ?? '');

        return '' !== $app
            && null !== WP_Application_Passwords::get_user_application_password($userId, $app)
            && !Connections::isExpired($userId, $app);
    }

    /**
     * Comando curl para enviar el archivo. Valores sin comillas simples: el token es alfanumérico, el nombre lo
     * sanea sanitize_file_name() (o se quitan las comillas) y la URL sale de rest_url(). Entre comillas simples
     * vale igual en bash que en PowerShell; en PowerShell el programa es curl.exe (curl a secas es
     * Invoke-WebRequest en Windows PowerShell 5.1), ver curlPowerShell().
     */
    public static function curl(string $token, string $file, string $url, string $contentType, string $program = 'curl'): string
    {
        return sprintf(
            "%s -sS -H '%s: %s' -H 'Content-Type: %s' --data-binary '@%s' '%s'",
            $program,
            self::HEADER,
            $token,
            $contentType,
            str_replace("'", '', $file),
            str_replace("'", '%27', $url)
        );
    }

    /**
     * El mismo comando para PowerShell (Windows sin Git Bash), desde la 0.5.7.
     */
    public static function curlPowerShell(string $token, string $file, string $url, string $contentType): string
    {
        return self::curl($token, $file, $url, $contentType, 'curl.exe');
    }

    private static function key(string $prefix, string $token): string
    {
        return $prefix . hash('sha256', $token);
    }
}
