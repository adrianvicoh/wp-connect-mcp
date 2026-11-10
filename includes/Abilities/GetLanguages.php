<?php

namespace WpConnectMcp\Abilities;

use WpConnectMcp\Plugin;
use WpConnectMcp\Security\Grants;
use WpConnectMcp\Security\Guard;
use WpConnectMcp\Support\Languages;

defined('ABSPATH') || exit;

/**
 * Idiomas del sitio (solo lectura): plugin de idiomas, idiomas activos, editor de traducción de WPML
 * y si traduce automáticamente. Para saber antes de traducir si se puede crear la traducción conectada.
 */
final class GetLanguages
{
    public const NAME = 'wp-connect-mcp/get-languages';

    public static function register(): void
    {
        wp_register_ability(self::NAME, Guard::protect(self::NAME, [
            'label' => 'Consultar idiomas',
            'description' => 'Indica si el sitio usa WPML o Polylang, sus idiomas activos (código, nombre, locale, el de por defecto), el editor de traducción de WPML y si traduce automáticamente, y si este usuario puede crear traducciones con create-translation. No cambia nada.',
            'category' => Plugin::CATEGORY,
            'input_schema' => ['type' => 'object', 'default' => [], 'properties' => [], 'additionalProperties' => false],
            'output_schema' => [
                'type' => 'object',
                'properties' => [
                    'plugin' => ['type' => 'string', 'enum' => ['wpml', 'polylang', 'none'], 'description' => 'Plugin de idiomas activo (none: ninguno).'],
                    'version' => ['type' => ['string', 'null']],
                    'default_language' => ['type' => ['string', 'null']],
                    'languages' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'code' => ['type' => 'string'],
                                'name' => ['type' => 'string', 'description' => 'Nombre en su propio idioma.'],
                                'english_name' => ['type' => 'string', 'description' => 'Nombre en el idioma del escritorio de WordPress.'],
                                'locale' => ['type' => 'string'],
                                'default' => ['type' => 'boolean'],
                            ],
                            'required' => ['code', 'name', 'english_name', 'locale', 'default'],
                        ],
                    ],
                    'translation_editor' => [
                        'type' => ['string', 'null'],
                        'enum' => ['ate', 'classic', 'wordpress', null],
                        'description' => 'Solo WPML: ate (Editor de Traducción Avanzado), classic (editor de traducción clásico), wordpress (editor de WordPress) o null si no se sabe.',
                    ],
                    'automatic_translation' => [
                        'type' => ['boolean', 'null'],
                        'description' => 'Solo WPML: si «Traducir todo automáticamente» está activo (gasta créditos con el contenido nuevo). null si no se sabe.',
                    ],
                    'can_create_translations' => [
                        'type' => 'boolean',
                        'description' => 'Si este usuario puede usar create-translation (WPML activo y paquete «Traducciones»).',
                    ],
                ],
                'required' => ['plugin', 'version', 'default_language', 'languages', 'translation_editor', 'automatic_translation', 'can_create_translations'],
            ],
            'execute_callback' => [self::class, 'execute'],
            'permission_callback' => [self::class, 'permission'],
            'meta' => ['annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true]],
        ]));
    }

    public static function permission(): bool
    {
        return current_user_can('edit_posts');
    }

    /**
     * @return array<string, mixed>
     */
    public static function execute(): array
    {
        return [
            'plugin' => Languages::plugin(),
            'version' => Languages::version(),
            'default_language' => Languages::defaultLanguage(),
            'languages' => Languages::active(),
            'translation_editor' => Languages::translationEditor(),
            'automatic_translation' => Languages::automaticTranslation(),
            'can_create_translations' => Languages::wpml() && Grants::allows(CreateTranslation::NAME, get_current_user_id()),
        ];
    }
}
