<?php

namespace WpConnectMcp\Abilities;

use WP_Error;
use WP_Post;
use WpConnectMcp\Plugin;
use WpConnectMcp\Security\Guard;
use WpConnectMcp\Support\Languages;
use WpConnectMcp\Support\PostAccess;
use WpConnectMcp\Support\PostExtras;
use WpConnectMcp\Support\PostFormatter;
use WpConnectMcp\Support\PostInput;

defined('ABSPATH') || exit;

/**
 * Crea la traducción de una entrada propia en otro idioma activo de WPML, conectada con su original y
 * marcada como hecha a mano. El texto lo traduce el agente: nunca se crean trabajos de traducción
 * automática ni se gastan créditos. Para cambiarla después, update-post con su ID.
 */
final class CreateTranslation
{
    public const NAME = 'wp-connect-mcp/create-translation';
    private const ELEMENT_TYPE = 'post_post';

    public static function register(): void
    {
        wp_register_ability(self::NAME, Guard::protect(self::NAME, [
            'label' => 'Crear traducción',
            'description' => 'Solo con WPML: crea la traducción de una entrada propia (source_id) en otro idioma activo (language), conectada con el original y marcada como traducción manual completa, sin usar la traducción automática ni gastar créditos. El texto ya traducido lo envía el agente, con los mismos campos y reglas que create-post (categories, del idioma de la traducción). Una traducción por idioma: para cambiarla después, update-post con su ID (también replace). Consultar antes get-languages.',
            'category' => Plugin::CATEGORY,
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'source_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID de la entrada original, creada por este usuario.'],
                    'language' => ['type' => 'string', 'minLength' => 1, 'description' => 'Código de WPML del idioma de la traducción (ver get-languages). Distinto del idioma del original.'],
                ] + PostInput::schemaProperties() + [
                    'return_content' => [
                        'type' => 'boolean',
                        'default' => false,
                        'description' => 'Devolver también el contenido guardado. Por defecto solo se devuelve un resumen (longitud, MD5, encabezados y enlaces).',
                    ],
                ],
                'required' => ['source_id', 'language', 'title'],
                'additionalProperties' => false,
            ],
            'output_schema' => self::outputSchema(),
            'execute_callback' => [self::class, 'execute'],
            'permission_callback' => [self::class, 'permission'],
            'meta' => [
                'annotations' => [
                    'readonly' => false,
                    'destructive' => false,
                    'idempotent' => false,
                ],
            ],
        ]));
    }

    /**
     * El original debe ser una entrada del usuario, como en update-post.
     *
     * @param array<string, mixed>|null $input
     * @return bool|WP_Error
     */
    public static function permission($input = null)
    {
        return PostAccess::canEditOwn(['id' => ((array) $input)['source_id'] ?? 0]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public static function execute(array $input)
    {
        if (!Languages::wpml()) {
            return new WP_Error('wp_connect_mcp_no_wpml', 'Este sitio no tiene WPML activo: no se pueden crear traducciones conectadas.', ['status' => 409]);
        }

        $source = PostAccess::find($input['source_id']);
        if (is_wp_error($source)) {
            return $source;
        }

        $language = (string) $input['language'];
        if (!Languages::isActive($language)) {
            return Languages::inactiveLanguage($language);
        }

        $group = Languages::group($source->ID, self::ELEMENT_TYPE);
        if (!$group) {
            return new WP_Error('wp_connect_mcp_source_without_language', 'La entrada original no tiene idioma asignado en WPML.', ['status' => 409]);
        }

        if ($language === $group['language']) {
            return new WP_Error(
                'wp_connect_mcp_same_language',
                sprintf('La entrada original ya está en "%s": indica otro idioma.', $language),
                ['status' => 400]
            );
        }

        $existing = self::existing($group, $language);
        if ($existing) {
            return $existing;
        }

        $categories = self::checkCategories($input, $language);
        if (is_wp_error($categories)) {
            return $categories;
        }

        $extras = PostExtras::validate($input);
        if (is_wp_error($extras)) {
            return $extras;
        }

        // En el idioma de la traducción: así WPML le asigna ese idioma y las etiquetas nuevas se crean en él.
        $id = Languages::run($language, static function () use ($input) {
            $data = PostInput::toPostData($input);
            if (is_wp_error($data)) {
                return $data;
            }

            $data['post_type'] = 'post';

            return wp_insert_post(wp_slash($data), true);
        });

        if (is_wp_error($id)) {
            return $id;
        }

        $id = (int) $id;
        if (!Languages::connect($id, self::ELEMENT_TYPE, $group['trid'], $language, $group['language'])) {
            wp_trash_post($id);

            return new WP_Error(
                'wp_connect_mcp_translation_not_connected',
                sprintf('WPML no ha conectado la entrada %d con su original: se ha enviado a la papelera. Avisa a un administrador.', $id),
                ['status' => 500]
            );
        }

        Languages::markManual($source->ID, $id);
        PostExtras::apply($id, $extras);

        return PostFormatter::saved(get_post($id), !empty($input['return_content'])) + ['source_id' => $source->ID];
    }

    /**
     * @return array<string, mixed>
     */
    private static function outputSchema(): array
    {
        $schema = PostFormatter::savedSchema();
        $schema['properties']['source_id'] = ['type' => 'integer', 'description' => 'ID de la entrada original.'];
        $schema['required'][] = 'source_id';

        return $schema;
    }

    /**
     * Ya hay una versión en ese idioma: no se crea otra (WPML admite una por idioma).
     *
     * @param array{trid: int, language: string, items: array<string, array{id: int, source: string|null, translation_id: int}>} $group
     */
    private static function existing(array $group, string $language): ?WP_Error
    {
        if (!isset($group['items'][$language])) {
            return null;
        }

        $id = $group['items'][$language]['id'];
        $post = get_post($id);
        $own = $post instanceof WP_Post && (int) $post->post_author === get_current_user_id();

        if ($post instanceof WP_Post && 'trash' === $post->post_status) {
            $message = sprintf('Ya existe la traducción en "%s" (ID %d), en la papelera. Hay que restaurarla o vaciar la papelera desde el escritorio.', $language, $id);
        } elseif ($own) {
            $message = sprintf('Ya existe la traducción en "%s" (ID %d). Para cambiarla, usa update-post con ese ID.', $language, $id);
        } else {
            $message = sprintf('Ya existe la traducción en "%s" (ID %d), de otro usuario: no se puede modificar desde aquí.', $language, $id);
        }

        return new WP_Error('wp_connect_mcp_translation_exists', $message, ['status' => 409, 'existing_id' => $id]);
    }

    /**
     * Las categorías deben ser del idioma de la traducción (o no estar traducidas). Si no, el error dice cuál
     * es la equivalente en ese idioma, si existe.
     *
     * @param array<string, mixed> $input
     * @return true|WP_Error
     */
    private static function checkCategories(array $input, string $language)
    {
        $wrong = [];
        foreach (array_unique(array_map('intval', (array) ($input['categories'] ?? []))) as $categoryId) {
            $categoryLanguage = Languages::categoryLanguage($categoryId);
            if (null === $categoryLanguage || $language === $categoryLanguage) {
                continue;
            }

            $equivalent = Languages::categoryTranslations($categoryId)[$language] ?? null;
            $wrong[] = $equivalent
                ? sprintf('%d (en "%s"; la de "%s" es la %d)', $categoryId, $categoryLanguage, $language, $equivalent)
                : sprintf('%d (en "%s"; sin traducir a "%s": créala con create-category, language y source_id)', $categoryId, $categoryLanguage, $language);
        }

        if ($wrong) {
            return new WP_Error(
                'wp_connect_mcp_category_language',
                'Estas categorías no son del idioma de la traducción: ' . implode('; ', $wrong) . '.',
                ['status' => 400]
            );
        }

        return true;
    }
}
