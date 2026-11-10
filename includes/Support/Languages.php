<?php

namespace WpConnectMcp\Support;

use WP_Error;
use WP_Post;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Idiomas del sitio. Las traducciones solo funcionan con WPML; Polylang solo se detecta.
 *
 * Lee los grupos de traducción de la tabla icl_translations (trid, idioma y origen de cada elemento) y
 * escribe solo con las acciones públicas de WPML. Nunca crea trabajos de traducción automática.
 * Los tipos de elemento son los de WPML: post_<tipo> para entradas, páginas y medios, tax_<taxonomía>
 * para términos (con el term_taxonomy_id).
 */
final class Languages
{
    public const ALL = 'all';

    /** Estado «completa» de icl_translation_status (ICL_TM_COMPLETE). */
    private const STATUS_COMPLETE = 10;

    /** Meta de WPML en el original: sus traducciones se editan con el editor de WordPress, no con el de WPML. */
    private const NATIVE_EDITOR_META = '_wpml_post_translation_editor_native';

    /** @var array<string, array{trid: int, language: string, items: array<string, array{id: int, source: string|null, translation_id: int}>}|null> */
    private static $groups = [];

    public static function plugin(): string
    {
        if (self::wpml()) {
            return 'wpml';
        }

        return function_exists('pll_languages_list') ? 'polylang' : 'none';
    }

    public static function wpml(): bool
    {
        return defined('ICL_SITEPRESS_VERSION') && false !== has_filter('wpml_active_languages');
    }

    public static function version(): ?string
    {
        if (self::wpml()) {
            return (string) ICL_SITEPRESS_VERSION;
        }

        return defined('POLYLANG_VERSION') ? (string) POLYLANG_VERSION : null;
    }

    public static function defaultLanguage(): ?string
    {
        if (self::wpml()) {
            $code = apply_filters('wpml_default_language', null);
            return is_string($code) && '' !== $code ? $code : null;
        }

        if (function_exists('pll_default_language')) {
            $code = pll_default_language();
            return is_string($code) && '' !== $code ? $code : null;
        }

        return null;
    }

    /**
     * Idiomas activos, con el de por defecto marcado.
     *
     * @return list<array{code: string, name: string, english_name: string, locale: string, default: bool}>
     */
    public static function active(): array
    {
        $default = self::defaultLanguage();
        $languages = [];

        if (self::wpml()) {
            foreach ((array) apply_filters('wpml_active_languages', null, ['skip_missing' => 0]) as $key => $language) {
                $language = (array) $language;
                $code = (string) ($language['code'] ?? $language['language_code'] ?? $key);
                $languages[] = [
                    'code' => $code,
                    'name' => (string) ($language['native_name'] ?? $code),
                    'english_name' => (string) ($language['translated_name'] ?? $language['native_name'] ?? $code),
                    'locale' => (string) ($language['default_locale'] ?? ''),
                    'default' => $code === $default,
                ];
            }
        } elseif (function_exists('pll_languages_list')) {
            foreach ((array) pll_languages_list(['fields' => '']) as $language) {
                $language = (array) $language;
                $code = (string) ($language['slug'] ?? '');
                $languages[] = [
                    'code' => $code,
                    'name' => (string) ($language['name'] ?? $code),
                    'english_name' => (string) ($language['name'] ?? $code),
                    'locale' => (string) ($language['locale'] ?? ''),
                    'default' => $code === $default,
                ];
            }
        }

        return $languages;
    }

    public static function isActive(string $code): bool
    {
        return in_array($code, array_column(self::active(), 'code'), true);
    }

    /**
     * Editor con el que WPML traduce las entradas: ate (Editor de Traducción Avanzado), classic (editor de
     * traducción clásico), wordpress (editor de WordPress) o null si no se sabe.
     */
    public static function translationEditor(): ?string
    {
        if (!self::wpml()) {
            return null;
        }

        $settings = apply_filters('wpml_setting', null, 'translation-management');
        if (!is_array($settings) || !array_key_exists('doc_translation_method', $settings)) {
            return null;
        }

        $method = (string) $settings['doc_translation_method'];
        if ((defined('ICL_TM_TMETHOD_ATE') && (string) ICL_TM_TMETHOD_ATE === $method) || 'ATE' === $method) {
            return 'ate';
        }

        if ((defined('ICL_TM_TMETHOD_EDITOR') && (string) ICL_TM_TMETHOD_EDITOR === $method) || '1' === $method) {
            return 'classic';
        }

        if ((defined('ICL_TM_TMETHOD_MANUAL') && (string) ICL_TM_TMETHOD_MANUAL === $method) || '0' === $method) {
            return 'wordpress';
        }

        return null;
    }

    /**
     * Si WPML traduce automáticamente todo el contenido nuevo («Traducir todo automáticamente»), o null si no se sabe.
     */
    public static function automaticTranslation(): ?bool
    {
        $callback = ['\\WPML\\Setup\\Option', 'shouldTranslateEverything'];

        return self::wpml() && is_callable($callback) ? (bool) call_user_func($callback) : null;
    }

    /**
     * Esquema del filtro lang de las herramientas de lectura.
     *
     * @return array<string, mixed>
     */
    public static function langSchema(): array
    {
        return [
            'type' => 'string',
            'description' => 'Solo con WPML: código de un idioma activo (ver get-languages) o "all" para todos. Sin enviar, el idioma por defecto del sitio.',
        ];
    }

    /**
     * Valida el filtro lang. null: sin filtro (comportamiento de siempre).
     *
     * @param array<string, mixed> $input
     * @return string|null|WP_Error
     */
    public static function langFilter(array $input)
    {
        if (!array_key_exists('lang', $input) || '' === (string) $input['lang']) {
            return null;
        }

        $lang = (string) $input['lang'];
        if (!self::wpml()) {
            return new WP_Error('wp_connect_mcp_no_languages', 'Este sitio no tiene WPML activo: no se puede filtrar por idioma (quita lang).', ['status' => 400]);
        }

        if (self::ALL !== $lang && !self::isActive($lang)) {
            return self::inactiveLanguage($lang);
        }

        return $lang;
    }

    public static function inactiveLanguage(string $lang): WP_Error
    {
        return new WP_Error(
            'wp_connect_mcp_invalid_language',
            sprintf('"%s" no es un idioma activo del sitio. Idiomas activos: %s.', $lang, implode(', ', array_column(self::active(), 'code')) ?: '—'),
            ['status' => 400]
        );
    }

    /**
     * Ejecuta $callback con WPML en el idioma indicado (o en todos) y deja el idioma como estaba.
     *
     * @return mixed
     */
    public static function run(?string $lang, callable $callback)
    {
        if (null === $lang || !self::wpml()) {
            return $callback();
        }

        $previous = apply_filters('wpml_current_language', null);
        do_action('wpml_switch_language', $lang);

        try {
            return $callback();
        } finally {
            do_action('wpml_switch_language', $previous);
        }
    }

    /**
     * Tipo de elemento de WPML de una entrada de este tipo.
     */
    public static function postType(string $postType): string
    {
        return 'post_' . $postType;
    }

    /**
     * Grupo de traducción de un elemento: trid, su idioma y todas las versiones por idioma.
     *
     * @return array{trid: int, language: string, items: array<string, array{id: int, source: string|null, translation_id: int}>}|null
     */
    public static function group(int $elementId, string $type): ?array
    {
        if (!self::wpml() || $elementId <= 0) {
            return null;
        }

        $key = $type . ':' . $elementId;
        if (array_key_exists($key, self::$groups)) {
            return self::$groups[$key];
        }

        global $wpdb;
        $table = $wpdb->prefix . 'icl_translations';
        $trid = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT trid FROM {$table} WHERE element_id = %d AND element_type = %s",
            $elementId,
            $type
        ));

        $group = null;
        if ($trid > 0) {
            $rows = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT translation_id, element_id, language_code, source_language_code FROM {$table} WHERE trid = %d AND element_type = %s AND element_id IS NOT NULL",
                $trid,
                $type
            ), ARRAY_A);

            $items = [];
            $language = '';
            foreach ($rows as $row) {
                $items[(string) $row['language_code']] = [
                    'id' => (int) $row['element_id'],
                    'source' => '' !== (string) $row['source_language_code'] ? (string) $row['source_language_code'] : null,
                    'translation_id' => (int) $row['translation_id'],
                ];
                if ((int) $row['element_id'] === $elementId) {
                    $language = (string) $row['language_code'];
                }
            }

            if ('' !== $language) {
                $group = ['trid' => $trid, 'language' => $language, 'items' => $items];
            }
        }

        self::$groups[$key] = $group;

        return $group;
    }

    public static function forget(int $elementId, string $type): void
    {
        unset(self::$groups[$type . ':' . $elementId]);
    }

    /**
     * Idioma de una entrada, página, medio o plantilla (null sin WPML o si no tiene idioma).
     */
    public static function postLanguage(int $postId): ?string
    {
        $type = get_post_type($postId);
        $group = $type ? self::group($postId, self::postType($type)) : null;

        return $group['language'] ?? null;
    }

    /**
     * Idioma de una categoría (por su term_id).
     */
    public static function categoryLanguage(int $termId): ?string
    {
        $term = get_term($termId, 'category');
        $group = $term instanceof WP_Term ? self::group((int) $term->term_taxonomy_id, 'tax_category') : null;

        return $group['language'] ?? null;
    }

    /**
     * Las demás versiones de una categoría, por idioma, con su term_id.
     *
     * @return array<string, int>
     */
    public static function categoryTranslations(int $termId): array
    {
        $term = get_term($termId, 'category');
        $group = $term instanceof WP_Term ? self::group((int) $term->term_taxonomy_id, 'tax_category') : null;
        if (!$group) {
            return [];
        }

        $translations = [];
        foreach ($group['items'] as $code => $item) {
            if ($code === $group['language']) {
                continue;
            }
            $translated = get_term_by('term_taxonomy_id', $item['id'], 'category');
            if ($translated instanceof WP_Term) {
                $translations[$code] = (int) $translated->term_id;
            }
        }

        return $translations;
    }

    /**
     * Añade language y translations (las demás versiones visibles, {"en": id}) a una entrada, página o plantilla.
     * Sin WPML no añade nada.
     *
     * @param array<string, mixed> $data
     * @param callable(WP_Post): bool $visible Qué versiones puede ver quien pregunta.
     * @return array<string, mixed>
     */
    public static function decoratePost(array $data, WP_Post $post, callable $visible): array
    {
        if (!self::wpml()) {
            return $data;
        }

        $group = self::group($post->ID, self::postType($post->post_type));
        $translations = [];

        foreach ($group['items'] ?? [] as $code => $item) {
            if ($code === $group['language']) {
                continue;
            }
            $translated = get_post($item['id']);
            if ($translated instanceof WP_Post && 'trash' !== $translated->post_status && $visible($translated)) {
                $translations[$code] = $translated->ID;
            }
        }

        return $data + [
            'language' => $group['language'] ?? null,
            'translations' => $translations ?: new \stdClass(),
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function decorateCategory(array $data, int $termId): array
    {
        if (!self::wpml()) {
            return $data;
        }

        $translations = self::categoryTranslations($termId);

        return $data + [
            'language' => self::categoryLanguage($termId),
            'translations' => $translations ?: new \stdClass(),
        ];
    }

    /**
     * Propiedades language y translations del esquema de salida (solo aparecen con WPML).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function outputSchema(): array
    {
        return [
            'language' => [
                'type' => ['string', 'null'],
                'description' => 'Solo con WPML: código del idioma (null si no tiene).',
            ],
            'translations' => [
                'type' => 'object',
                'additionalProperties' => ['type' => 'integer'],
                'description' => 'Solo con WPML: IDs de las demás versiones por idioma, por ejemplo {"en": 123}.',
            ],
        ];
    }

    /**
     * Visibilidad de una versión en las herramientas de entradas editables: publicada o editable por el usuario.
     */
    public static function editableOrPublished(WP_Post $post): bool
    {
        return ('publish' === $post->post_status && '' === (string) $post->post_password)
            || current_user_can('edit_post', $post->ID);
    }

    /**
     * Visibilidad en las herramientas de lectura del sitio: solo lo publicado y sin contraseña.
     */
    public static function published(WP_Post $post): bool
    {
        return 'publish' === $post->post_status && '' === (string) $post->post_password;
    }

    /**
     * Une una entrada recién creada al grupo de traducción del original, en ese idioma.
     */
    public static function connect(int $elementId, string $type, int $trid, string $language, string $sourceLanguage): bool
    {
        do_action('wpml_set_element_language_details', [
            'element_id' => $elementId,
            'element_type' => $type,
            'trid' => $trid,
            'language_code' => $language,
            'source_language_code' => $sourceLanguage,
        ]);

        self::forget($elementId, $type);
        $group = self::group($elementId, $type);

        return $group && $trid === $group['trid'] && $language === $group['language'];
    }

    /**
     * Marca la traducción de una entrada como hecha a mano y completa, para que WPML no la envíe a traducir
     * (ni consuma créditos) ni la marque como pendiente de actualizar:
     * - en el original, «traducir con el editor de WordPress» (meta de WPML), y
     * - si WPML ya tiene un estado de traducción para ella, «completa» y sin actualización pendiente.
     */
    public static function markManual(int $sourceId, int $translationPostId): void
    {
        update_post_meta($sourceId, self::NATIVE_EDITOR_META, 'yes');

        $group = self::group($translationPostId, self::postType((string) get_post_type($translationPostId)));
        $translationId = $group['items'][$group['language']]['translation_id'] ?? 0;
        if ($translationId <= 0) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'icl_translation_status';
        if ($table !== $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)))) {
            return;
        }

        $wpdb->update(
            $table,
            ['status' => self::STATUS_COMPLETE, 'needs_update' => 0],
            ['translation_id' => $translationId],
            ['%d', '%d'],
            ['%d']
        );
    }
}
