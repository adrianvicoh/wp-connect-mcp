<?php

namespace WpConnectMcp\Abilities;

use WP_Error;
use WP_Term;
use WpConnectMcp\Plugin;
use WpConnectMcp\Security\Guard;
use WpConnectMcp\Support\Languages;

defined('ABSPATH') || exit;

/**
 * Crea una categoría de entradas. Si ya existe una con ese slug (o con ese nombre bajo el mismo padre),
 * devuelve la existente sin crear otra. Se controla con el paquete «Categorías y etiquetas», no con
 * manage_categories, para que un Autor pueda usarla si un administrador se lo da.
 */
final class CreateCategory
{
    public const NAME = 'wp-connect-mcp/create-category';
    private const MAX_NAME = 200;

    public static function register(): void
    {
        wp_register_ability(self::NAME, Guard::protect(self::NAME, [
            'label' => 'Crear categoría',
            'description' => 'Crea una categoría de entradas. Si ya existe una con ese slug (o con ese nombre bajo el mismo padre), devuelve la existente con created: false. Con WPML, language y source_id crean la traducción de una categoría existente, conectada con ella (si ya existe en ese idioma, devuelve esa con created: false). Confirmar con el usuario antes de crearla.',
            'category' => Plugin::CATEGORY,
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => self::MAX_NAME, 'description' => 'Nombre de la categoría.'],
                    'slug' => ['type' => 'string', 'description' => 'Slug; por defecto, el que WordPress saca del nombre.'],
                    'parent' => ['type' => 'integer', 'minimum' => 0, 'description' => 'ID de la categoría padre (0 o sin enviar: sin padre). Con language, del mismo idioma.'],
                    'language' => ['type' => 'string', 'minLength' => 1, 'description' => 'Solo con WPML y junto a source_id: idioma de la traducción (ver get-languages).'],
                    'source_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Solo con WPML y junto a language: ID de la categoría original que se traduce.'],
                ],
                'required' => ['name'],
                'additionalProperties' => false,
            ],
            'output_schema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                    'slug' => ['type' => 'string'],
                    'parent' => ['type' => 'integer'],
                    'link' => ['type' => 'string'],
                    'created' => ['type' => 'boolean', 'description' => 'false si ya existía y se devuelve la existente.'],
                ] + Languages::outputSchema(),
                'required' => ['id', 'name', 'slug', 'parent', 'link', 'created'],
            ],
            'execute_callback' => [self::class, 'execute'],
            'permission_callback' => [self::class, 'permission'],
            'meta' => ['annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true]],
        ]));
    }

    public static function permission(): bool
    {
        return current_user_can('edit_posts');
    }

    /**
     * @param array<string, mixed>|null $input
     * @return array<string, mixed>|WP_Error
     */
    public static function execute($input = null)
    {
        $input = (array) $input;
        $name = sanitize_text_field((string) ($input['name'] ?? ''));
        if ('' === $name) {
            return new WP_Error('wp_connect_mcp_invalid_name', 'El nombre de la categoría no puede estar vacío.', ['status' => 400]);
        }

        $slug = sanitize_title('' !== trim((string) ($input['slug'] ?? '')) ? (string) $input['slug'] : $name);
        $parent = (int) ($input['parent'] ?? 0);

        if ($parent > 0 && !term_exists($parent, 'category')) {
            return new WP_Error('wp_connect_mcp_invalid_category', sprintf('No existe ninguna categoría con ID %d.', $parent), ['status' => 400]);
        }

        if (array_key_exists('language', $input) || array_key_exists('source_id', $input)) {
            return self::translate($input, $name, $slug, $parent);
        }

        if ('' !== $slug) {
            $existing = get_term_by('slug', $slug, 'category');
            if ($existing instanceof WP_Term) {
                return self::format($existing, false);
            }
        }

        $result = wp_insert_term($name, 'category', array_filter(['slug' => $slug, 'parent' => $parent]));

        if (is_wp_error($result)) {
            // Mismo nombre bajo el mismo padre: WordPress da term_exists con el ID de la existente.
            $existingId = (int) $result->get_error_data('term_exists');
            if ($existingId > 0) {
                $existing = get_term($existingId, 'category');
                if ($existing instanceof WP_Term) {
                    return self::format($existing, false);
                }
            }

            return $result;
        }

        $term = get_term((int) $result['term_id'], 'category');
        if (!$term instanceof WP_Term) {
            return new WP_Error('wp_connect_mcp_category_failed', 'No se ha podido leer la categoría creada.', ['status' => 500]);
        }

        return self::format($term, true);
    }

    /**
     * Crea la traducción de una categoría existente en otro idioma activo de WPML, conectada con ella.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    private static function translate(array $input, string $name, string $slug, int $parent)
    {
        if (!isset($input['language'], $input['source_id'])) {
            return new WP_Error('wp_connect_mcp_invalid_translation', 'Para traducir una categoría hacen falta language y source_id juntos.', ['status' => 400]);
        }

        if (!Languages::wpml()) {
            return new WP_Error('wp_connect_mcp_no_wpml', 'Este sitio no tiene WPML activo: no se pueden crear traducciones conectadas.', ['status' => 409]);
        }

        $language = (string) $input['language'];
        if (!Languages::isActive($language)) {
            return Languages::inactiveLanguage($language);
        }

        $source = get_term((int) $input['source_id'], 'category');
        if (!$source instanceof WP_Term) {
            return new WP_Error('wp_connect_mcp_invalid_category', sprintf('No existe ninguna categoría con ID %d.', (int) $input['source_id']), ['status' => 400]);
        }

        $group = Languages::group((int) $source->term_taxonomy_id, 'tax_category');
        if (!$group) {
            return new WP_Error('wp_connect_mcp_source_without_language', 'La categoría original no tiene idioma asignado en WPML (puede que las categorías no se traduzcan en este sitio).', ['status' => 409]);
        }

        if ($language === $group['language']) {
            return new WP_Error('wp_connect_mcp_same_language', sprintf('La categoría original ya está en "%s": indica otro idioma.', $language), ['status' => 400]);
        }

        $existing = Languages::categoryTranslations($source->term_id)[$language] ?? 0;
        if ($existing > 0) {
            $term = get_term($existing, 'category');
            if ($term instanceof WP_Term) {
                return self::format($term, false);
            }
        }

        if ($parent > 0) {
            $parentLanguage = Languages::categoryLanguage($parent);
            if (null !== $parentLanguage && $language !== $parentLanguage) {
                return new WP_Error(
                    'wp_connect_mcp_category_language',
                    sprintf('La categoría padre %d está en "%s", no en "%s".', $parent, $parentLanguage, $language),
                    ['status' => 400]
                );
            }
        }

        // En el idioma de la traducción, para que WPML le asigne ese idioma y resuelva el slug en él.
        $result = Languages::run($language, static function () use ($name, $slug, $parent) {
            return wp_insert_term($name, 'category', array_filter(['slug' => $slug, 'parent' => $parent]));
        });

        if (is_wp_error($result)) {
            if ($result->get_error_data('term_exists')) {
                return new WP_Error(
                    'wp_connect_mcp_category_exists',
                    sprintf('Ya hay una categoría con ese nombre o slug (ID %d) que no es la traducción de la %d: usa otro slug o conéctalas desde WPML.', (int) $result->get_error_data('term_exists'), $source->term_id),
                    ['status' => 409]
                );
            }

            return $result;
        }

        $term = get_term((int) $result['term_id'], 'category');
        if (!$term instanceof WP_Term) {
            return new WP_Error('wp_connect_mcp_category_failed', 'No se ha podido leer la categoría creada.', ['status' => 500]);
        }

        if (!Languages::connect((int) $term->term_taxonomy_id, 'tax_category', $group['trid'], $language, $group['language'])) {
            return new WP_Error(
                'wp_connect_mcp_translation_not_connected',
                sprintf('Se ha creado la categoría %d, pero WPML no la ha conectado con la %d. Conéctalas desde WPML o avisa a un administrador.', $term->term_id, $source->term_id),
                ['status' => 500]
            );
        }

        return self::format($term, true);
    }

    /**
     * @return array<string, mixed>
     */
    private static function format(WP_Term $term, bool $created): array
    {
        $link = get_category_link($term->term_id);

        return Languages::decorateCategory([
            'id' => (int) $term->term_id,
            'name' => $term->name,
            'slug' => $term->slug,
            'parent' => (int) $term->parent,
            'link' => is_wp_error($link) ? '' : (string) $link,
            'created' => $created,
        ], (int) $term->term_id);
    }
}
