<?php

namespace WpConnectMcp\Abilities;

use WP_Error;
use WP_Post;
use WpConnectMcp\Plugin;
use WpConnectMcp\Security\Guard;
use WpConnectMcp\Support\Languages;

defined('ABSPATH') || exit;

final class UpdateMedia
{
    public const NAME = 'wp-connect-mcp/update-media';

    public static function register(): void
    {
        wp_register_ability(self::NAME, Guard::protect(self::NAME, [
            'label' => 'Editar imagen',
            'description' => 'Cambia el texto alternativo y el título de una imagen subida por este usuario. No cambia el archivo. Con WPML y language, cambia los de la versión de la imagen en ese idioma (WPML Media Translation); si aún no existe, la crea con el mismo archivo, sin duplicarlo (created: true).',
            'category' => Plugin::CATEGORY,
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID de la imagen (el que devuelve upload-media).'],
                    'alt' => ['type' => 'string', 'description' => 'Texto alternativo nuevo (vacío lo quita).'],
                    'title' => ['type' => 'string', 'description' => 'Título nuevo del medio.'],
                    'language' => ['type' => 'string', 'minLength' => 1, 'description' => 'Solo con WPML: idioma de la versión de la imagen que se cambia (ver get-languages). Sin enviar, la propia imagen del ID.'],
                ],
                'required' => ['id'],
                'additionalProperties' => false,
            ],
            'output_schema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'url' => ['type' => 'string'],
                    'filename' => ['type' => 'string'],
                    'alt' => ['type' => 'string'],
                    'title' => ['type' => 'string'],
                    'created' => ['type' => 'boolean', 'description' => 'Solo con language: true si se ha creado ahora la versión de la imagen en ese idioma.'],
                ] + Languages::outputSchema(),
                'required' => ['id', 'url', 'filename', 'alt', 'title'],
            ],
            'execute_callback' => [self::class, 'execute'],
            'permission_callback' => [self::class, 'permission'],
            'meta' => ['annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true]],
        ]));
    }

    /**
     * @param array<string, mixed>|null $input
     * @return bool|WP_Error
     */
    public static function permission($input = null)
    {
        // Antes de buscar el medio, para no revelar qué IDs existen a quien no puede subir archivos.
        if (!current_user_can('upload_files')) {
            return false;
        }

        $attachment = self::find(((array) $input)['id'] ?? 0);
        if (is_wp_error($attachment)) {
            return $attachment;
        }

        return current_user_can('edit_post', $attachment->ID);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public static function execute(array $input)
    {
        $attachment = self::find($input['id']);
        if (is_wp_error($attachment)) {
            return $attachment;
        }

        if (!array_key_exists('alt', $input) && !array_key_exists('title', $input)) {
            return new WP_Error('wp_connect_mcp_nothing_to_update', 'No se ha indicado ningún campo que cambiar (alt o title).', ['status' => 400]);
        }

        $created = null;
        if (array_key_exists('language', $input)) {
            $translated = self::inLanguage($attachment, (string) $input['language']);
            if (is_wp_error($translated)) {
                return $translated;
            }
            [$attachment, $created] = $translated;
        }

        if (array_key_exists('title', $input)) {
            $result = wp_update_post(wp_slash([
                'ID' => $attachment->ID,
                'post_title' => sanitize_text_field((string) $input['title']),
            ]), true);
            if (is_wp_error($result)) {
                return $result;
            }
        }

        if (array_key_exists('alt', $input)) {
            update_post_meta($attachment->ID, '_wp_attachment_image_alt', sanitize_text_field((string) $input['alt']));
        }

        $data = [
            'id' => $attachment->ID,
            'url' => (string) wp_get_attachment_url($attachment->ID),
            'filename' => wp_basename((string) get_attached_file($attachment->ID)),
            'alt' => (string) get_post_meta($attachment->ID, '_wp_attachment_image_alt', true),
            'title' => (string) get_the_title($attachment->ID),
        ];
        if (null !== $created) {
            $data['created'] = $created;
        }

        return Languages::decoratePost($data, $attachment, static function (WP_Post $post): bool {
            return current_user_can('edit_post', $post->ID);
        });
    }

    /**
     * Versión en ese idioma de una imagen propia (WPML Media Translation crea una por idioma, conectadas).
     * Si aún no existe, la crea (punto 31 de post-create-wwwarcelona).
     *
     * @return array{0: WP_Post, 1: bool}|WP_Error La versión y si se ha creado ahora.
     */
    private static function inLanguage(WP_Post $attachment, string $language)
    {
        if (!Languages::wpml()) {
            return new WP_Error('wp_connect_mcp_no_wpml', 'Este sitio no tiene WPML activo: quita language.', ['status' => 409]);
        }

        if (!Languages::isActive($language)) {
            return Languages::inactiveLanguage($language);
        }

        $group = Languages::group($attachment->ID, Languages::postType('attachment'));
        if (!$group) {
            return new WP_Error(
                'wp_connect_mcp_media_not_translated',
                'Esta imagen no tiene idioma en WPML: en este sitio las imágenes no se traducen (WPML Media Translation) o aún no se ha procesado.',
                ['status' => 409]
            );
        }

        if ($language === $group['language']) {
            return [$attachment, false];
        }

        if (!isset($group['items'][$language])) {
            $translated = self::createTranslation($attachment, $group, $language);

            return is_wp_error($translated) ? $translated : [$translated, true];
        }

        $translated = get_post($group['items'][$language]['id']);
        if (!$translated instanceof WP_Post || 'attachment' !== $translated->post_type) {
            return new WP_Error(
                'wp_connect_mcp_media_translation_missing',
                sprintf('La versión en "%s" de la imagen %d no es un medio válido. Revísala en WPML → Traducción de medios.', $language, $attachment->ID),
                ['status' => 409]
            );
        }

        if (!current_user_can('edit_post', $translated->ID)) {
            return new WP_Error(
                'wp_connect_mcp_cannot_edit_media',
                sprintf('Este usuario no puede editar la versión en "%s" de la imagen (ID %d). Cámbiala desde WPML → Traducción de medios.', $language, $translated->ID),
                ['status' => 403]
            );
        }

        return [$translated, false];
    }

    /**
     * Crea la versión en otro idioma de una imagen propia como hace WPML Media Translation: otro adjunto del
     * mismo usuario que apunta al mismo archivo (no lo copia), conectado al grupo de traducción del original.
     *
     * @param array{trid: int, language: string, items: array<string, array{id: int, source: string|null, translation_id: int}>} $group
     * @return WP_Post|WP_Error
     */
    private static function createTranslation(WP_Post $attachment, array $group, string $language)
    {
        $type = Languages::postType('attachment');
        $file = (string) get_post_meta($attachment->ID, '_wp_attached_file', true);
        if ('' === $file) {
            return new WP_Error('wp_connect_mcp_media_translation_failed', sprintf('La imagen %d no tiene archivo asociado.', $attachment->ID), ['status' => 409]);
        }

        // Idioma de origen del grupo: el del elemento que no es traducción de otro.
        $source = $group['language'];
        foreach ($group['items'] as $code => $item) {
            if (null === $item['source']) {
                $source = (string) $code;
                break;
            }
        }

        $id = Languages::run($language, static function () use ($attachment) {
            return wp_insert_attachment(wp_slash([
                'post_title' => $attachment->post_title,
                'post_content' => $attachment->post_content,
                'post_excerpt' => $attachment->post_excerpt,
                'post_mime_type' => $attachment->post_mime_type,
                'post_author' => get_current_user_id(),
                'post_status' => 'inherit',
                'guid' => $attachment->guid,
            ]), false, 0, true);
        });
        if (is_wp_error($id) || !$id) {
            return is_wp_error($id) ? $id : new WP_Error('wp_connect_mcp_media_translation_failed', 'No se ha podido crear la versión de la imagen.', ['status' => 500]);
        }

        update_post_meta((int) $id, '_wp_attached_file', $file);
        $metadata = wp_get_attachment_metadata($attachment->ID);
        if ($metadata) {
            update_post_meta((int) $id, '_wp_attachment_metadata', $metadata);
        }

        $connected = Languages::connect((int) $id, $type, $group['trid'], $language, $source);
        Languages::forget($attachment->ID, $type);
        if (!$connected) {
            return new WP_Error(
                'wp_connect_mcp_media_translation_failed',
                sprintf('Se ha creado la imagen %d, pero WPML no la ha conectado como versión en "%s" de la imagen %d. Revísala en WPML → Traducción de medios.', (int) $id, $language, $attachment->ID),
                ['status' => 500]
            );
        }

        $translated = get_post((int) $id);

        return $translated instanceof WP_Post ? $translated : new WP_Error('wp_connect_mcp_media_translation_failed', 'No se ha podido crear la versión de la imagen.', ['status' => 500]);
    }

    /**
     * Solo imágenes subidas por el usuario actual; las demás dan el mismo error que un ID inexistente.
     *
     * @param mixed $id
     * @return WP_Post|WP_Error
     */
    private static function find($id)
    {
        $attachment = get_post((int) $id);

        if (
            !$attachment instanceof WP_Post
            || 'attachment' !== $attachment->post_type
            || !wp_attachment_is_image($attachment->ID)
            || (int) $attachment->post_author !== get_current_user_id()
        ) {
            return new WP_Error(
                'wp_connect_mcp_media_not_found',
                'No existe ninguna imagen subida por este usuario con ese ID.',
                ['status' => 404]
            );
        }

        return $attachment;
    }
}
