<?php

namespace WpConnectMcp\Support;

use WP_Error;
use WP_Post;
use WpConnectMcp\Security\AuditLog;
use WpConnectMcp\Security\Grants;

defined('ABSPATH') || exit;

/**
 * Aviso por correo cuando se publica a su hora una entrada programada de un usuario con acceso de Claude
 * (punto 36 de post-create-wwwarcelona). Cada usuario elige las direcciones en «Conectar con Claude».
 * No es una herramienta del MCP: el agente no puede cambiar las direcciones ni enviar correos.
 * Sale al pasar la entrada de programada a publicada, lo haga el cron de WordPress o una persona.
 */
final class PublishNotice
{
    public const META = 'wp_connect_mcp_publish_notify';
    public const MAX_RECIPIENTS = 5;

    public static function register(): void
    {
        add_action('transition_post_status', [self::class, 'maybeSend'], 20, 3);
    }

    /**
     * @param string $new
     * @param string $old
     * @param mixed $post
     */
    public static function maybeSend($new, $old, $post): void
    {
        if (!$post instanceof WP_Post || 'post' !== $post->post_type || 'future' !== $old || 'publish' !== $new) {
            return;
        }

        $authorId = (int) $post->post_author;
        if (!Grants::hasAny($authorId)) {
            return;
        }

        $recipients = self::recipients($authorId);
        if (!$recipients) {
            return;
        }

        $sent = wp_mail($recipients, self::subject($post), self::body($post, $authorId));
        AuditLog::add($authorId, 'publish-notice', $post->ID, $sent
            ? sprintf('ok, %d destinatario(s)', count($recipients))
            : 'error: wp_mail');
    }

    /**
     * @return list<string>
     */
    public static function recipients(int $userId): array
    {
        $saved = get_user_meta($userId, self::META, true);

        return array_values(array_filter(is_array($saved) ? $saved : [], 'is_email'));
    }

    /**
     * Guarda las direcciones escritas en la página (separadas por comas, espacios o saltos de línea).
     * Vacío quita el aviso.
     *
     * @return list<string>|WP_Error
     */
    public static function save(int $userId, string $raw)
    {
        $parts = preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $emails = [];

        foreach ($parts as $part) {
            $email = sanitize_email($part);
            if ('' === $email || !is_email($email) || $email !== $part) {
                return new WP_Error(
                    'wp_connect_mcp_invalid_email',
                    /* translators: %s: dirección */
                    sprintf(__('«%s» no es una dirección de correo válida.', 'wp-connect-mcp'), $part)
                );
            }
            $emails[] = strtolower($email);
        }

        $emails = array_values(array_unique($emails));
        if (count($emails) > self::MAX_RECIPIENTS) {
            return new WP_Error(
                'wp_connect_mcp_too_many_emails',
                /* translators: %d: máximo */
                sprintf(__('Como mucho %d direcciones.', 'wp-connect-mcp'), self::MAX_RECIPIENTS)
            );
        }

        if ($emails) {
            update_user_meta($userId, self::META, $emails);
        } else {
            delete_user_meta($userId, self::META);
        }

        AuditLog::add($userId, 'publish-notice-settings', $userId, $emails ? sprintf('%d dirección(es)', count($emails)) : 'desactivado');

        return $emails;
    }

    private static function subject(WP_Post $post): string
    {
        $site = wp_specialchars_decode((string) get_option('blogname'), ENT_QUOTES);
        $title = wp_specialchars_decode((string) get_the_title($post), ENT_QUOTES);

        return (string) preg_replace('/[\r\n]+/', ' ', sprintf('[%s] Publicada: %s', $site, $title));
    }

    private static function body(WP_Post $post, int $authorId): string
    {
        $author = get_userdata($authorId);
        $date = get_post_datetime($post);

        return implode("\n", [
            sprintf('Se ha publicado la entrada programada «%s».', wp_specialchars_decode((string) get_the_title($post), ENT_QUOTES)),
            '',
            'Dirección: ' . get_permalink($post),
            'Fecha de publicación: ' . ($date ? wp_date('d/m/Y H:i', $date->getTimestamp()) : '—'),
            'Imagen destacada: ' . (has_post_thumbnail($post) ? 'sí' : 'no'),
            'Usuario: ' . ($author ? $author->user_login : (string) $authorId),
            '',
            sprintf(
                'Aviso de WP Connect MCP en %s. Para cambiar o quitar las direcciones, entra con ese usuario en Herramientas → Conectar con Claude.',
                home_url()
            ),
        ]);
    }
}
