<?php

namespace WpConnectMcp\Abilities;

use WP_Post;
use WP_Query;
use WpConnectMcp\Plugin;
use WpConnectMcp\Security\Grants;
use WpConnectMcp\Security\Guard;
use WpConnectMcp\Support\Languages;
use WpConnectMcp\Support\MediaUsage;

defined('ABSPATH') || exit;

/**
 * Busca imágenes de Medios por nombre de archivo (punto 37 de post-create-wwwarcelona), sin cambiar nada.
 * Solo las propias; con el paquete Medios compartidos, también las de otros usuarios. Con check_usage,
 * dice si cada imagen propia se usa en el sitio (punto 38): el plugin no borra medios.
 */
final class FindMedia
{
    public const NAME = 'wp-connect-mcp/find-media';
    private const MAX_PER_PAGE = 50;
    private const MAX_PER_PAGE_USAGE = 20;

    public static function register(): void
    {
        wp_register_ability(self::NAME, Guard::protect(self::NAME, [
            'label' => 'Buscar imágenes',
            'description' => 'Busca imágenes de Medios por nombre de archivo (id, URL, tamaño, alt y autor), sin cambiar nada. Da las subidas por este usuario y, con el paquete Medios compartidos, también las de otros (own: false), que se pueden usar como featured_image pero no editar. Con check_usage: true, dice de cada imagen propia si se usa en el sitio (in_use, used_in) para retirar a mano las que no; el cálculo es aproximado a favor de «en uso».',
            'category' => Plugin::CATEGORY,
            'input_schema' => [
                'type' => 'object',
                'default' => [],
                'properties' => [
                    'search' => ['type' => 'string', 'description' => 'Texto a buscar en el nombre del archivo (por ejemplo, "seguro-hogar").'],
                    'only_mine' => ['type' => 'boolean', 'description' => 'Solo las subidas por este usuario (por defecto true; false solo con el paquete Medios compartidos).'],
                    'check_usage' => ['type' => 'boolean', 'description' => sprintf('Comprobar si cada imagen propia se usa (destacada o en el contenido de cualquier entrada o página). Más lento: como mucho %d por página.', self::MAX_PER_PAGE_USAGE)],
                    'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_PER_PAGE, 'description' => 'Resultados por página (por defecto 20).'],
                    'page' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Página (por defecto 1).'],
                    'lang' => Languages::langSchema(),
                ],
                'additionalProperties' => false,
            ],
            'output_schema' => [
                'type' => 'object',
                'properties' => [
                    'media' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'id' => ['type' => 'integer'],
                                'url' => ['type' => 'string'],
                                'filename' => ['type' => 'string'],
                                'title' => ['type' => 'string'],
                                'alt' => ['type' => 'string'],
                                'mime_type' => ['type' => 'string'],
                                'width' => ['type' => ['integer', 'null']],
                                'height' => ['type' => ['integer', 'null']],
                                'filesize' => ['type' => ['integer', 'null'], 'description' => 'Bytes del archivo original, si constan.'],
                                'date' => ['type' => ['string', 'null']],
                                'author_id' => ['type' => 'integer'],
                                'author' => ['type' => 'string', 'description' => 'Nombre visible de quien la subió.'],
                                'own' => ['type' => 'boolean', 'description' => 'true si la subió este usuario.'],
                                'in_use' => ['type' => ['boolean', 'null'], 'description' => 'Solo con check_usage y en las propias: si se usa en el sitio. null si no se ha comprobado.'],
                                'used_in' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Solo con check_usage: IDs de las entradas que la usan y que este usuario puede editar (puede haber más que no se listan).'],
                            ] + Languages::outputSchema(),
                            'required' => ['id', 'url', 'filename', 'own', 'author_id'],
                        ],
                    ],
                    'shared' => ['type' => 'boolean', 'description' => 'true si la búsqueda incluye imágenes de otros usuarios.'],
                    'total' => ['type' => 'integer'],
                    'total_pages' => ['type' => 'integer'],
                ],
                'required' => ['media', 'shared', 'total', 'total_pages'],
            ],
            'execute_callback' => [self::class, 'execute'],
            'permission_callback' => [self::class, 'permission'],
            'meta' => ['annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true]],
        ]));
    }

    public static function permission(): bool
    {
        return current_user_can('edit_posts') && current_user_can('upload_files');
    }

    /**
     * @param array<string, mixed>|null $input
     * @return array<string, mixed>|\WP_Error
     */
    public static function execute($input = null)
    {
        $input = (array) $input;
        $lang = Languages::langFilter($input);
        if (is_wp_error($lang)) {
            return $lang;
        }

        $userId = get_current_user_id();
        $shared = Grants::has(Grants::SHARED_MEDIA, $userId) && false === ($input['only_mine'] ?? true);
        $checkUsage = !empty($input['check_usage']);
        $max = $checkUsage ? self::MAX_PER_PAGE_USAGE : self::MAX_PER_PAGE;
        $perPage = max(1, min($max, (int) ($input['per_page'] ?? 20)));
        $search = isset($input['search']) ? sanitize_text_field((string) $input['search']) : '';

        $args = [
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'post_mime_type' => 'image',
            'orderby' => 'date',
            'order' => 'DESC',
            'posts_per_page' => $perPage,
            'paged' => max(1, (int) ($input['page'] ?? 1)),
            'no_found_rows' => false,
            'suppress_filters' => false,
        ];
        if (!$shared) {
            $args['author'] = $userId;
        }
        if ('' !== $search) {
            $args['meta_query'] = [['key' => '_wp_attached_file', 'value' => $search, 'compare' => 'LIKE']];
        }

        $query = Languages::run($lang, static function () use ($args): WP_Query {
            return new WP_Query($args);
        });

        $media = [];
        foreach ($query->posts as $post) {
            if ($post instanceof WP_Post && wp_attachment_is_image($post->ID)) {
                $media[] = self::item($post, $userId, $checkUsage);
            }
        }

        return [
            'media' => $media,
            'shared' => $shared,
            'total' => (int) $query->found_posts,
            'total_pages' => (int) $query->max_num_pages,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(WP_Post $post, int $userId, bool $checkUsage): array
    {
        $meta = wp_get_attachment_metadata($post->ID);
        $meta = is_array($meta) ? $meta : [];
        $file = (string) get_attached_file($post->ID);
        $authorId = (int) $post->post_author;
        $author = $authorId > 0 ? get_userdata($authorId) : false;
        $own = $authorId === $userId;
        $date = get_post_datetime($post);

        $data = [
            'id' => $post->ID,
            'url' => (string) wp_get_attachment_url($post->ID),
            'filename' => wp_basename($file),
            'title' => (string) get_the_title($post->ID),
            'alt' => (string) get_post_meta($post->ID, '_wp_attachment_image_alt', true),
            'mime_type' => (string) $post->post_mime_type,
            'width' => isset($meta['width']) ? (int) $meta['width'] : null,
            'height' => isset($meta['height']) ? (int) $meta['height'] : null,
            'filesize' => isset($meta['filesize']) ? (int) $meta['filesize'] : null,
            'date' => $date ? $date->format(DATE_ATOM) : null,
            'author_id' => $authorId,
            'author' => $author ? (string) $author->display_name : '',
            'own' => $own,
        ];

        if ($checkUsage) {
            $usedIn = $own ? MediaUsage::usedIn($post->ID) : [];
            $data['in_use'] = $own ? [] !== $usedIn : null;
            // Solo las que el usuario puede editar: no revelar IDs de borradores ajenos.
            $data['used_in'] = array_values(array_filter($usedIn, static function (int $id): bool {
                return current_user_can('edit_post', $id);
            }));
        }

        return Languages::decoratePost($data, $post, static function (WP_Post $translated) use ($userId): bool {
            return (int) $translated->post_author === $userId || Grants::has(Grants::SHARED_MEDIA, $userId);
        });
    }
}
