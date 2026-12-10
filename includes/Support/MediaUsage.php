<?php

namespace WpConnectMcp\Support;

defined('ABSPATH') || exit;

/**
 * Si una imagen se usa en el sitio: como imagen destacada o en el contenido (también en el de Elementor)
 * de cualquier entrada, página u otro tipo, en cualquier estado salvo revisiones y borradores automáticos.
 * Cuenta también las copias del medio que apuntan al mismo archivo (las versiones por idioma de WPML).
 * Es aproximado a favor de «en uso»: un nombre de archivo que empieza igual (foto y foto-2) cuenta como uso,
 * y no mira widgets, opciones del tema ni campos personalizados distintos de los de Elementor.
 * Para que el usuario decida qué retirar a mano (punto 38 de post-create-wwwarcelona): el plugin no borra medios.
 */
final class MediaUsage
{
    private const LIMIT = 20;

    /**
     * @return list<int> Entradas (de cualquier tipo) que usan la imagen, como mucho LIMIT.
     */
    public static function usedIn(int $attachmentId): array
    {
        global $wpdb;

        $file = (string) get_post_meta($attachmentId, '_wp_attached_file', true);
        $ids = [$attachmentId];
        if ('' !== $file) {
            $ids = array_merge($ids, array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s",
                $file
            ))));
        }
        $ids = array_values(array_unique(array_filter($ids)));

        $used = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            "SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE pm.meta_key = '_thumbnail_id' AND pm.meta_value IN (" . implode(',', array_fill(0, count($ids), '%s')) . ")
            AND p.post_type <> 'revision' AND p.post_status <> 'auto-draft' LIMIT %d",
            array_merge(array_map('strval', $ids), [self::LIMIT])
        )));

        $base = self::fileBase($file);
        if ('' !== $base) {
            // Contenido: la URL del archivo o de cualquiera de sus tamaños (foto.webp, foto-300x200.webp).
            $plain = [$wpdb->esc_like($base . '.'), $wpdb->esc_like($base . '-')];
            $used = array_merge($used, array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts}
                WHERE post_type NOT IN ('revision', 'attachment') AND post_status <> 'auto-draft'
                AND (post_content LIKE %s OR post_content LIKE %s) LIMIT %d",
                '%' . $plain[0] . '%',
                '%' . $plain[1] . '%',
                self::LIMIT
            ))));

            // Elementor guarda las URL en JSON, con las barras escapadas (2026\/11\/foto.webp).
            $escaped = str_replace('/', '\\/', $base);
            $used = array_merge($used, array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                "SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE pm.meta_key = '_elementor_data' AND p.post_type <> 'revision' AND p.post_status <> 'auto-draft'
                AND (pm.meta_value LIKE %s OR pm.meta_value LIKE %s) LIMIT %d",
                '%' . $wpdb->esc_like($escaped . '.') . '%',
                '%' . $wpdb->esc_like($escaped . '-') . '%',
                self::LIMIT
            ))));
        }

        return array_slice(array_values(array_unique(array_diff($used, $ids))), 0, self::LIMIT);
    }

    /**
     * Ruta del archivo dentro de uploads sin extensión ni el sufijo -scaled de las imágenes grandes
     * (2026/11/foto-scaled.webp → 2026/11/foto).
     */
    public static function fileBase(string $file): string
    {
        if ('' === $file || false === strpos($file, '.')) {
            return '';
        }

        $base = substr($file, 0, (int) strrpos($file, '.'));

        return (string) preg_replace('/-scaled$/', '', $base);
    }
}
