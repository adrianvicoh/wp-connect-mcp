<?php

namespace WpConnectMcp\Support;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use WP_Error;
use WP_Post;
use WpConnectMcp\Abilities\CreateCategory;
use WpConnectMcp\Abilities\PrepareContent;
use WpConnectMcp\Security\Grants;

defined('ABSPATH') || exit;

final class PostInput
{
    /**
     * Estados que el agente puede asignar. Publicar solo afecta a entradas propias: update-post
     * comprueba la autoría en su permission_callback, y create-post siempre crea entradas del usuario.
     */
    public const STATUSES = ['draft', 'pending', 'future', 'publish'];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function schemaProperties(): array
    {
        return [
            'title' => [
                'type' => 'string',
                'description' => 'Título de la entrada (texto plano).',
            ],
            'slug' => [
                'type' => 'string',
                'description' => 'Slug de la entrada. Se sanea y WordPress resuelve los duplicados.',
            ],
            'content' => [
                'type' => 'string',
                'description' => 'Contenido en HTML o marcado de bloques. Se filtra con las etiquetas permitidas en entradas. Admite plantillas guardadas de Elementor de list-templates con <!-- wp:shortcode -->[elementor-template id="N"]<!-- /wp:shortcode --> (requiere el paquete «Plantillas de Elementor»).',
            ],
            'content_ref' => [
                'type' => 'string',
                'description' => 'En lugar de content: el content_ref que devuelve el envío de prepare-content (el archivo enviado con curl, sin pasarlo por el contexto). Vale 1 hora y solo para este usuario; se filtra igual que content. No se admite junto a content ni a replace.',
            ],
            'excerpt' => [
                'type' => 'string',
                'description' => 'Extracto (texto plano).',
            ],
            'status' => [
                'type' => 'string',
                'enum' => self::STATUSES,
                'description' => 'draft (borrador), pending (pendiente de revisión), future (programada; requiere scheduled_date) o publish (publicar ahora; solo entradas propias y si el usuario puede publicar).',
            ],
            'scheduled_date' => [
                'type' => 'string',
                'format' => 'date-time',
                'description' => 'Fecha de publicación programada (ISO 8601, futura). Sin zona horaria se usa la del sitio. Implica status future.',
            ],
            'categories' => [
                'type' => 'array',
                'items' => ['type' => 'integer'],
                'description' => 'IDs de categorías existentes. Sustituye las actuales.',
            ],
            'tags' => [
                'type' => 'array',
                'items' => ['type' => 'string'],
                'description' => 'Nombres de etiquetas. Sustituye las actuales. Las que no existan solo se crean si el usuario tiene el paquete «Categorías y etiquetas» (o puede gestionar categorías); si no, se rechaza la operación y el error dice cuáles faltan.',
            ],
            'seo_title' => [
                'type' => 'string',
                'maxLength' => 70,
                'description' => 'Título SEO de Yoast (máximo 70 caracteres). Requiere Yoast SEO activo.',
            ],
            'seo_description' => [
                'type' => 'string',
                'maxLength' => 160,
                'description' => 'Metadescripción de Yoast (máximo 160 caracteres). Requiere Yoast SEO activo.',
            ],
            'focus_keyword' => [
                'type' => 'string',
                'description' => 'Frase clave objetivo de Yoast. Requiere Yoast SEO activo.',
            ],
            'featured_image' => [
                'type' => 'integer',
                'minimum' => 0,
                'description' => 'ID de una imagen subida por el usuario de la conexión (con el paquete Medios compartidos, también de otro usuario; ver find-media); 0 quita la imagen destacada.',
            ],
            'reviewed_by' => [
                'type' => 'string',
                'maxLength' => PostExtras::REVIEWED_BY_MAX,
                'description' => 'Quién firma o revisa la entrada (texto plano, por ejemplo «Revisado por la Dra. Pérez, médica de familia»). Se guarda en un campo personalizado que la plantilla puede mostrar; no cambia el autor. Vacío lo quita.',
            ],
        ];
    }

    /**
     * Convierte la entrada del agente en datos para wp_insert_post()/wp_update_post().
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public static function toPostData(array $input, ?WP_Post $current = null)
    {
        $data = [];

        if (array_key_exists('title', $input)) {
            $data['post_title'] = sanitize_text_field($input['title']);
        }

        if (array_key_exists('slug', $input)) {
            $data['post_name'] = sanitize_title($input['slug']);
        }

        if (array_key_exists('content_ref', $input)) {
            if (array_key_exists('content', $input)) {
                return new WP_Error('wp_connect_mcp_invalid_content_ref', 'content_ref no se admite junto a content: usa uno u otro.', ['status' => 400]);
            }

            $resolved = PrepareContent::resolve((string) $input['content_ref'], get_current_user_id());
            if (null === $resolved) {
                return new WP_Error('wp_connect_mcp_content_ref_invalid', 'content_ref no existe, ha caducado (vale 1 hora) o no es de este usuario. Vuelve a enviar el archivo con prepare-content.', ['status' => 404]);
            }

            $input['content'] = $resolved;
        }

        if (array_key_exists('content', $input)) {
            $content = wp_kses_post((string) $input['content']);
            $templates = SavedTemplates::validateContent($content, $current ? $current->post_content : '');
            if (is_wp_error($templates)) {
                return $templates;
            }
            $data['post_content'] = $content;
        }

        if (array_key_exists('excerpt', $input)) {
            $data['post_excerpt'] = sanitize_textarea_field($input['excerpt']);
        }

        $schedule = self::schedule($input, $current);
        if (is_wp_error($schedule)) {
            return $schedule;
        }
        $data += $schedule;

        if (array_key_exists('categories', $input)) {
            $categories = self::categories((array) $input['categories']);
            if (is_wp_error($categories)) {
                return $categories;
            }
            $data['post_category'] = $categories;
        }

        if (array_key_exists('tags', $input)) {
            $tags = self::tags((array) $input['tags']);
            if (is_wp_error($tags)) {
                return $tags;
            }
            $data['tags_input'] = $tags;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    private static function schedule(array $input, ?WP_Post $current)
    {
        $status = $input['status'] ?? null;
        $date = $input['scheduled_date'] ?? null;

        if (null === $status && null === $date) {
            return $current ? [] : ['post_status' => 'draft'];
        }

        if ($current && !in_array($current->post_status, self::STATUSES, true)) {
            return new WP_Error(
                'wp_connect_mcp_status_locked',
                sprintf('La entrada está en estado "%s": se puede editar su contenido, pero no su estado ni su fecha.', $current->post_status),
                ['status' => 403]
            );
        }

        if (null === $status) {
            $status = 'future';
        }

        if (!in_array($status, self::STATUSES, true)) {
            return new WP_Error(
                'wp_connect_mcp_invalid_status',
                'Estado no permitido. Usa draft, pending, future o publish.',
                ['status' => 400]
            );
        }

        if ('publish' === $status) {
            return self::publish($date, $current);
        }

        if ('future' !== $status) {
            if (null !== $date) {
                return new WP_Error('wp_connect_mcp_invalid_schedule', 'scheduled_date solo se admite con status future.', ['status' => 400]);
            }

            return ['post_status' => $status];
        }

        $can_schedule = $current ? current_user_can('publish_post', $current->ID) : current_user_can('publish_posts');
        if (!$can_schedule) {
            return new WP_Error('wp_connect_mcp_cannot_schedule', 'Este usuario no puede programar entradas.', ['status' => 403]);
        }

        if (null === $date) {
            if ($current && 'future' === $current->post_status) {
                return ['post_status' => 'future'];
            }

            return new WP_Error('wp_connect_mcp_missing_schedule', 'Para programar hace falta scheduled_date.', ['status' => 400]);
        }

        try {
            $when = new DateTimeImmutable((string) $date, wp_timezone());
        } catch (Exception $e) {
            return new WP_Error('wp_connect_mcp_invalid_schedule', 'scheduled_date no es una fecha válida.', ['status' => 400]);
        }

        if ($when->getTimestamp() <= time()) {
            return new WP_Error('wp_connect_mcp_schedule_in_past', 'scheduled_date debe ser una fecha futura.', ['status' => 400]);
        }

        return [
            'post_status' => 'future',
            'post_date' => $when->setTimezone(wp_timezone())->format('Y-m-d H:i:s'),
            'post_date_gmt' => $when->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'edit_date' => true,
        ];
    }

    /**
     * @param mixed $date
     * @return array<string, mixed>|WP_Error
     */
    private static function publish($date, ?WP_Post $current)
    {
        if (null !== $date) {
            return new WP_Error('wp_connect_mcp_invalid_schedule', 'scheduled_date solo se admite con status future.', ['status' => 400]);
        }

        $can_publish = $current ? current_user_can('publish_post', $current->ID) : current_user_can('publish_posts');
        if (!$can_publish) {
            return new WP_Error('wp_connect_mcp_cannot_publish', 'Este usuario no puede publicar entradas.', ['status' => 403]);
        }

        if ($current && 'publish' === $current->post_status) {
            return [];
        }

        // Fecha de ahora: con la fecha futura de una programada, WordPress la dejaría en future.
        return [
            'post_status' => 'publish',
            'post_date' => current_time('mysql'),
            'post_date_gmt' => current_time('mysql', true),
            'edit_date' => true,
        ];
    }

    /**
     * @param array<mixed> $ids
     * @return array<int>|WP_Error
     */
    private static function categories(array $ids)
    {
        if (!self::canAssign('category')) {
            return new WP_Error('wp_connect_mcp_cannot_assign_terms', 'Este usuario no puede asignar categorías.', ['status' => 403]);
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));

        foreach ($ids as $id) {
            if (!term_exists($id, 'category')) {
                return new WP_Error(
                    'wp_connect_mcp_invalid_category',
                    sprintf('No existe ninguna categoría con ID %d.', $id),
                    ['status' => 400]
                );
            }
        }

        return $ids;
    }

    /**
     * @param array<mixed> $names
     * @return array<string>|WP_Error
     */
    private static function tags(array $names)
    {
        if (!self::canAssign('post_tag')) {
            return new WP_Error('wp_connect_mcp_cannot_assign_terms', 'Este usuario no puede asignar etiquetas.', ['status' => 403]);
        }

        $names = array_values(array_unique(array_filter(array_map(static function ($name): string {
            return sanitize_text_field((string) $name);
        }, $names), 'strlen')));

        if (self::canCreateTags()) {
            return $names;
        }

        $missing = array_values(array_filter($names, static function (string $name): bool {
            return !term_exists($name, 'post_tag');
        }));

        if ($missing) {
            return new WP_Error(
                'wp_connect_mcp_tags_not_found',
                sprintf(
                    'Estas etiquetas no existen y este usuario no puede crearlas: %s. Usa etiquetas existentes o pide a un administrador el paquete «Categorías y etiquetas».',
                    implode(', ', $missing)
                ),
                ['status' => 400, 'missing' => $missing]
            );
        }

        return $names;
    }

    /**
     * Crear etiquetas nuevas va con el paquete de categorías (o con manage_categories), no con asignarlas.
     */
    private static function canCreateTags(): bool
    {
        return current_user_can('manage_categories')
            || Grants::allows(CreateCategory::NAME, get_current_user_id());
    }

    private static function canAssign(string $taxonomy): bool
    {
        $object = get_taxonomy($taxonomy);

        return $object && current_user_can($object->cap->assign_terms);
    }
}
