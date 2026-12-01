<?php
/**
 * Themify Compatibility Code
 *
 * @package Themify
 */

/**
 * WPML String Translation
 * @link https://wpml.org/
 */
class Themify_Compat_wpmlstrings {

    static function init() {
        if ( function_exists( 'icl_register_string' ) ) {
            self::register_wpml_strings( 'Themify', 'Themify Option', themify_get_data() );
            add_action( 'update_option_themify_data', [ __CLASS__, 'register_saved_strings' ], 20, 2 );
        }
    }

    /**
     * Settings are saved after the initial registration. Update the source strings in this request.
     */
    public static function register_saved_strings( $old_value, $value ): void {
        if ( ! is_array( $value ) ) {
            $value = maybe_unserialize( $value );
        }
        if ( is_array( $value ) ) {
            self::register_wpml_strings( 'Themify', 'Themify Option', $value );
        }
    }

    /**
     * Make dynamic strings in Themify theme available for translation with WPML String Translation
     * @param $context
     * @param $name
     * @param $value
     * @since 1.5.3
     */
    public static function register_wpml_strings( $context, $name, $value ) {
        $value = maybe_unserialize( $value );
        if ( is_array( $value ) ) {
            foreach ( $value as $k => $v ) {
                self::register_wpml_strings( $context, $k, $v );
            }
        } else {
            if ( ! is_string( $name ) || ! is_string( $value ) || $value === '' ) {
                return;
            }
            $source_lang = self::default_language();
            if ( preg_match( '/^setting-hooks-.+-code$/', $name ) ) {
                icl_register_string( 'admin_texts_themify_data', '[themify_data]' . $name, $value, false, $source_lang );
            }
            $translatable = self::translatable_string_names();
            if ( stripos( $name, 'title_themify-link' ) || in_array( $name, $translatable, true ) ) {
                icl_register_string( $context, $name, $value, false, $source_lang );
            }
        }
    }

    private static function default_language(): string {
        $lang = apply_filters( 'wpml_default_language', null );
        return is_string( $lang ) ? $lang : '';
    }

    /**
     * Option keys registered with WPML String Translation.
     * Themes add keys through themify_wpml_registered_strings.
     */
    private static function translatable_string_names(): array {
        static $names = null;
        if ( $names !== null ) {
            return $names;
        }
        $names = array(
            'setting-footer_text_left',
            'setting-footer_text_right',
            'setting-homepage_welcome',
            'setting-action_text',
            'setting-default_more_text',
        );
        foreach ( array( 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten' ) as $option ) {
            $names[] = 'setting-slider_images_' . $option . '_title';
            $names[] = 'setting-header_slider_images_' . $option . '_title';
            $names[] = 'setting-footer_slider_images_' . $option . '_title';
        }
        $names = apply_filters( 'themify_wpml_registered_strings', $names );
        if ( ! is_array( $names ) ) {
            $names = array();
        }
        return $names;
    }
}