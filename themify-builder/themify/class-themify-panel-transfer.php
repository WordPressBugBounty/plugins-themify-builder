<?php
/** Native Panel Transfer export for saved settings. */
defined( 'ABSPATH' ) || exit;

final class Themify_Panel_Transfer {

    /** Panel settings that store raw CSS, HTML or JavaScript printed on the site. */
    const CODE_FIELDS = array( 'setting-custom_css', 'setting-header_html', 'setting-footer_html' );

    /**
     * Keys of a Panel transfer that contain custom code: Custom CSS, Header/Footer code
     * and Hook Content items. Integrations use this to apply their code permission.
     */
    public static function code_fields( array $data ): array {
        $keys = array();
        foreach ( $data as $key => $value ) {
            if ( is_string( $key ) && ( in_array( $key, self::CODE_FIELDS, true ) || preg_match( '/^setting-hooks-.+-code$/D', $key ) ) ) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    /**
     * Apply a native Panel transfer, exactly as the manual Transfer importer does.
     * Mode "merge" preserves saved settings that are not in the transfer.
     */
    public static function import_data( array $data, string $mode = 'replace' ): bool {
        if ( ! current_user_can( 'manage_options' ) ) {
            throw new RuntimeException( 'Panel import not authorized.' );
        }
        if ( $mode === 'merge' ) {
            $data = array_replace( themify_get_data( true, 'db' ), $data );
        }
        return themify_set_data( $data );
    }

    public static function available(): bool {
        return class_exists( 'DOMDocument' ) && class_exists( 'DOMXPath' );
    }

    /**
     * Collect the saved panel controls without rendering the whole admin page.
     * The browser exporter also includes any unsaved edits in its live form.
     */
    public static function export_data(): array {
        if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_theme_options' ) ) {
            throw new RuntimeException( 'Panel export not authorized.' );
        }
        if ( ! self::available() ) {
            throw new RuntimeException( 'PHP DOM extension is required for saved Panel export.' );
        }
        $saved = themify_get_data( true, 'db' );
        $config = themify_panel_config();
        $level = ob_get_level();
        ob_start();
        try {
            foreach ( $config['panel']['settings']['tab'] as $tab ) {
                themify_panel_tab_fields( $tab );
            }
            if ( ! empty( themify_get_skins() ) ) {
                echo '<input type="hidden" name="skin" value="' . esc_attr( themify_get( 'skin', '', true ) ) . '">';
            }
            $markup = ob_get_contents();
        } finally {
            while ( ob_get_level() > $level ) {
                ob_end_clean();
            }
        }
        $data = self::collect_fields( $markup );
        // Preserve native version metadata when present in the saved data.
        if ( ! isset( $data['version'] ) && isset( $saved['version'] ) && is_scalar( $saved['version'] ) && (string) $saved['version'] !== '' ) {
            $data['version'] = (string) $saved['version'];
        }
        return $data;
    }

    /** Match the native serializeArray() export rules for successful controls. */
    public static function collect_fields( string $markup ): array {
        if ( strlen( $markup ) > 16777216 ) {
            throw new RuntimeException( 'Panel markup exceeds the export limit.' );
        }
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors( true );
        try {
            if ( ! $document->loadHTML( '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $markup . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) {
                throw new RuntimeException( 'Unable to parse native panel controls.' );
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors( $previous );
        }
        $data = array();
        $xpath = new DOMXPath( $document );
        foreach ( $xpath->query( '//input[@name] | //select[@name] | //textarea[@name]' ) as $field ) {
            $name = $field->getAttribute( 'name' );
            if ( $name === '' || self::disabled( $field ) || $xpath->query( 'ancestor::template', $field )->length ) {
                continue;
            }
            $values = array();
            if ( $field->tagName === 'select' ) {
                $options = $field->getElementsByTagName( 'option' );
                $selected = array();
                foreach ( $options as $option ) {
                    if ( $option->hasAttribute( 'selected' ) ) {
                        $selected[] = $option;
                    }
                }
                if ( ! $field->hasAttribute( 'multiple' ) ) {
                    if ( $selected ) {
                        $selected = array( end( $selected ) );
                    } else {
                        foreach ( $options as $option ) {
                            if ( ! self::disabled_option( $option ) ) {
                                $selected[] = $option;
                                break;
                            }
                        }
                    }
                }
                foreach ( $selected as $option ) {
                    if ( self::disabled_option( $option ) ) {
                        continue;
                    }
                    $values[] = $option->hasAttribute( 'value' ) ? $option->getAttribute( 'value' ) : trim( preg_replace( '/[\t\n\r\f ]+/', ' ', $option->textContent ) );
                }
            } elseif ( $field->tagName === 'textarea' ) {
                $values[] = $field->textContent;
            } else {
                $type = strtolower( $field->getAttribute( 'type' ) );
                if ( in_array( $type, array( 'submit', 'button', 'image', 'reset', 'file' ), true ) || ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $field->hasAttribute( 'checked' ) ) ) {
                    continue;
                }
                $values[] = $field->hasAttribute( 'value' ) ? $field->getAttribute( 'value' ) : ( in_array( $type, array( 'checkbox', 'radio' ), true ) ? 'on' : '' );
            }
            foreach ( $values as $value ) {
                if ( $value !== '' && $value !== 'default' ) {
                    // jQuery serializeArray normalizes line endings and the native
                    // exporter retains the last non-empty value of duplicate names.
                    $data[$name] = preg_replace( '/\r?\n/', "\r\n", $value );
                }
            }
        }
        return $data;
    }

    private static function disabled_option( DOMElement $option ): bool {
        return $option->hasAttribute( 'disabled' ) || ( $option->parentNode->nodeName === 'optgroup' && $option->parentNode->hasAttribute( 'disabled' ) );
    }

    private static function disabled( DOMElement $field ): bool {
        if ( $field->hasAttribute( 'disabled' ) ) {
            return true;
        }
        for ( $parent = $field->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode ) {
            if ( $parent->tagName !== 'fieldset' || ! $parent->hasAttribute( 'disabled' ) ) {
                continue;
            }
            // A disabled fieldset does not disable controls in its first legend.
            $legend = null;
            foreach ( $parent->childNodes as $child ) {
                if ( $child instanceof DOMElement && $child->tagName === 'legend' ) {
                    $legend = $child;
                    break;
                }
            }
            for ( $node = $field; $node !== $parent; $node = $node->parentNode ) {
                if ( $node === $legend ) {
                    continue 2;
                }
            }
            return true;
        }
        return false;
    }
}
