<?php
defined('ABSPATH') || exit;

/** Module Name: Gutenberg Blocks */
class TB_Gutenberg_Module extends Themify_Builder_Component_Module {
    public static function get_module_name(): string {
        return __('Gutenberg Blocks', 'themify');
    }

    public static function get_module_icon(): string {
        return 'layers';
    }

    public static function get_styling_image_fields(): array {
        return array('background_image' => '');
    }

    public static function get_static_content(array $module): string {
        // No dynamic rendering, scripts or block comments in the SEO fallback.
        $content = $module['mod_settings']['block_content'] ?? '';
        return is_string($content) ? esc_html(wp_strip_all_tags(strip_shortcodes($content), true)) : '';
    }
}
