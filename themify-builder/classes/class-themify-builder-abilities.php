<?php
/** Product-owned, private WordPress abilities. No Themify AI dependency. */
defined('ABSPATH') || exit;

final class Themify_Builder_Abilities {
    public static function boot(): void {
        add_action('wp_abilities_api_categories_init', array(__CLASS__, 'register_category'));
        add_action('wp_abilities_api_init', array(__CLASS__, 'register'));
    }

    public static function register_category(): void {
        wp_register_ability_category('themify-builder', array(
            'label' => __('Themify Builder', 'themify'),
            'description' => __('Native Builder discovery', 'themify'),
        ));
    }

    public static function available(): bool {
        return did_action('init') && class_exists('Themify_Builder_Model', false)
            && class_exists('Themify_Builder', false) && Themify_Builder_Model::builder_check()
            && class_exists('ThemifyBuilder_Data_Manager', false);
    }

    /** Shared native inventory; no filesystem paths or settings are returned. */
    public static function modules(): array {
        if (!self::available()) {
            return array();
        }
        Themify_Builder::setup_modules();
        return array_keys(Themify_Builder_Model::get_modules());
    }

    /** Use the actual site breakpoints, not a second schema or default table. */
    public static function breakpoints(): array {
        return function_exists('themify_get_breakpoints') ? themify_get_breakpoints() : array();
    }

    public static function permission() {
        if (!current_user_can('manage_options')) {
            return new WP_Error('permission_denied', __('Builder discovery requires manage_options.', 'themify'));
        }
        if (!self::available()) {
            return new WP_Error('builder_not_available', __('Themify Builder is not available.', 'themify'));
        }
        return true;
    }

    public static function register(): void {
        $definitions = array(
            'list-modules' => array(__('List Builder modules', 'themify'), __('Read the installed native module identifiers, including registered addons.', 'themify'), 'modules'),
            'get-breakpoints' => array(__('Get Builder breakpoints', 'themify'), __('Read the current native responsive breakpoints.', 'themify'), 'breakpoints'),
        );
        foreach ($definitions as $name => $definition) {
            list($label, $description, $method) = $definition;
            wp_register_ability('themify-builder/' . $name, array(
                'label' => $label,
                'description' => $description,
                'category' => 'themify-builder',
                'input_schema' => array('type' => 'object', 'additionalProperties' => false, 'default' => array()),
                'output_schema' => array('type' => 'object', 'properties' => array(
                    $method => $method === 'modules' ? array('type' => 'array', 'items' => array('type' => 'string')) : array('type' => 'object'),
                ), 'required' => array($method), 'additionalProperties' => false),
                'meta' => array('public' => false, 'mcp' => array('public' => false), 'annotations' => array('readonly' => true, 'destructive' => false, 'idempotent' => true)),
                'permission_callback' => array(__CLASS__, 'permission'),
                'execute_callback' => static function ($input = null) use ($method) {
                    $allowed = self::permission();
                    if (is_wp_error($allowed)) {
                        return $allowed;
                    }
                    return array($method => $method === 'modules' ? self::modules() : (object) self::breakpoints());
                },
            ));
        }
    }
}

Themify_Builder_Abilities::boot();
