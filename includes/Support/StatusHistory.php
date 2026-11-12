<?php

namespace WpConnectMcp\Support;

use WP_Post;
use WpConnectMcp\Security\ApplicationPasswordScope;

defined('ABSPATH') || exit;

/**
 * Último cambio de estado de cada entrada (post): de qué estado a cuál, cuándo, quién y por qué vía
 * (este MCP, WordPress o la publicación programada). Se guarda en un campo oculto con cada
 * transition_post_status, venga de donde venga, y solo se devuelve al autor de la entrada.
 * Los cambios anteriores a la instalación de la 0.4.9 no constan.
 */
final class StatusHistory
{
    private const META = '_wp_connect_mcp_status_changed';
    public const VIAS = ['mcp', 'wordpress', 'cron', 'other'];

    public static function register(): void
    {
        add_action('transition_post_status', [self::class, 'record'], 10, 3);
    }

    /**
     * @param string $new
     * @param string $old
     * @param mixed $post
     */
    public static function record($new, $old, $post): void
    {
        if (
            !$post instanceof WP_Post
            || 'post' !== $post->post_type
            || $new === $old
            || in_array($new, ['auto-draft', 'inherit'], true)
        ) {
            return;
        }

        update_post_meta($post->ID, self::META, [
            'from' => (string) $old,
            'to' => (string) $new,
            'at' => time(),
            'user' => get_current_user_id(),
            'via' => self::via(),
        ]);
    }

    /**
     * Para el resumen de una entrada: null si no consta ningún cambio desde que está el plugin.
     *
     * @return array{from: string, to: string, date: string, user_id: int, user: string, via: string}|null
     */
    public static function of(WP_Post $post): ?array
    {
        $saved = get_post_meta($post->ID, self::META, true);
        if (!is_array($saved) || !isset($saved['to'], $saved['at'])) {
            return null;
        }

        $userId = (int) ($saved['user'] ?? 0);
        $user = $userId > 0 ? get_userdata($userId) : false;
        $via = in_array($saved['via'] ?? '', self::VIAS, true) ? (string) $saved['via'] : 'other';

        return [
            'from' => (string) ($saved['from'] ?? ''),
            'to' => (string) $saved['to'],
            'date' => (string) wp_date(DATE_ATOM, (int) $saved['at']),
            'user_id' => $userId,
            'user' => $user ? (string) $user->display_name : '',
            'via' => $via,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => ['object', 'null'],
            'description' => 'Solo en entradas propias: último cambio de estado (from, to, date, user_id, user y via: mcp, este MCP; wordpress, el escritorio, el editor o la API; cron, la publicación programada; other). null si no consta (cambios anteriores a la 0.4.9).',
            'properties' => [
                'from' => ['type' => 'string'],
                'to' => ['type' => 'string'],
                'date' => ['type' => 'string'],
                'user_id' => ['type' => 'integer', 'description' => '0 si no había usuario (por ejemplo, la publicación programada).'],
                'user' => ['type' => 'string', 'description' => 'Nombre visible del usuario.'],
                'via' => ['type' => 'string', 'enum' => self::VIAS],
            ],
        ];
    }

    private static function via(): string
    {
        if (ApplicationPasswordScope::usedPluginPassword()) {
            return 'mcp';
        }

        if (wp_doing_cron()) {
            return 'cron';
        }

        return get_current_user_id() > 0 ? 'wordpress' : 'other';
    }
}
