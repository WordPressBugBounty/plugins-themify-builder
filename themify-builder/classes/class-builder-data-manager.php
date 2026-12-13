<?php
/**
 * Builder Data Manager API
 *
 * ThemifyBuilder_Data_Manager class provide API
 * to get Builder Data, Save Builder Data to Database.
 * 
 *
 * @package    Themify_Builder
 * @subpackage Themify_Builder/classes
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Builder Data Manager class.
 *
 * This class provide API to get and update builder data.
 *
 *
 * @package    Themify_Builder
 * @subpackage Themify_Builder/classes
 * @author     Themify
 */
class ThemifyBuilder_Data_Manager {

    /** Current Builder data meta key (JSON). */
    const META_KEY = '_themify_builder_settings_json';

    /** Legacy Builder meta (serialized PHP); migrated to JSON on read when possible. */
    const LEGACY_META_KEY = '_themify_builder_settings';

    /** Posts whose legacy layout is being repaired in this request. */
    private static $repairing = array();

    /** Keep stored button scripts instead of treating this write as a new edit. */
    private static $preserve_button_scripts = false;



    /**
     * Constructor
     * 
     * @access public
     */
    public static function init() {
        add_action( 'import_post_meta', array( __CLASS__, 'import_post_meta' ), 10, 3 );
    }


    /**
     * Get Builder Data
     * 
     * @access public
     * @param int $post_id 
     * @return array
     */
    public static function get_data( $post_id,bool $plain_return=false, bool $read_only=false ){
        $raw = \get_post_meta( $post_id, self::META_KEY, true );
        if(!empty($raw)){
            $data = self::normalize_builder_data( $post_id, $raw, $plain_return, $read_only );
        }
        else{
            $data = \get_post_meta( $post_id, self::LEGACY_META_KEY, true);
            if(!empty($data)){
                $decoded = \stripslashes_deep( \maybe_unserialize( $data ) );
                if ( \is_array( $decoded ) ) {
                    $seen = array();
                    self::repair_duplicate_element_ids( $decoded, $seen );
                }
                if ( $read_only ) {
                    $data = $plain_return ? \wp_json_encode( $decoded ) : $decoded;
                } else {
                    $res=self::update_builder_meta($post_id, $decoded, false, true, false, false);
                    if ( ! empty( $res['mid'] ) && \class_exists( 'Themify_Builder_Stylesheet', false ) ) {
                        Themify_Builder_Stylesheet::remove_css_files( (int) $post_id );
                    }
                    $data=$plain_return!==true?\json_decode($res['builder_data'],true):$res['builder_data'];
                }
            }
        }
        $data = !empty($data)?$data:($plain_return===true?'':array());

        return \apply_filters( 'themify_builder_data', $data, $post_id );
    }

    /**
     * Older layouts copied element_id when rows and modules were duplicated. v8 keys CSS and the
     * builder registry by that id, so those copies collapse into one module.
     *
     * @param mixed $raw
     * @return array|string
     */
    private static function normalize_builder_data( $post_id, $raw, bool $plain_return, bool $read_only = false ) {
        $is_array = \is_array( $raw );
        $decoded = $is_array ? $raw : \json_decode( (string) $raw, true );
        if ( ! \is_array( $decoded ) ) {
            return $plain_return ? ( \is_string( $raw ) ? $raw : '' ) : array();
        }

        $changed = false;
        // Escaped quotes in JSON values may be intentional; never unslash the entire layout.
        $seen = array();
        if ( self::repair_duplicate_element_ids( $decoded, $seen ) ) {
            $changed = true;
        }
        $is_old = $is_array || ( isset( $decoded[0] ) && ! isset( $decoded[0]['element_id'] ) );
        $saved_json = null;
        if ( ! $read_only && ( $changed || $is_old ) && empty( self::$repairing[ $post_id ] ) ) {
            self::$repairing[ $post_id ] = true;
            // Repair metadata only; never rewrite post_content during a read.
            $res = self::update_builder_meta( (int) $post_id, $decoded, false, true, false, false );
            unset( self::$repairing[ $post_id ] );
            if ( ! empty( $res['mid'] ) && \is_string( $res['builder_data'] ) ) {
                if ( \class_exists( 'Themify_Builder_Stylesheet', false ) ) {
                    Themify_Builder_Stylesheet::remove_css_files( (int) $post_id );
                }
                $saved = \json_decode( $res['builder_data'], true );
                if ( \is_array( $saved ) ) {
                    $decoded = $saved;
                    $saved_json = $res['builder_data'];
                }
            }
        }

        if ( $plain_return ) {
            if ( $saved_json !== null ) {
                return $saved_json;
            }
            if ( $changed ) {
                return self::json_remove_unicode( $decoded );
            }
            return $is_array ? $decoded : $raw;
        }
        return $decoded;
    }

    /**
     * Keep the first element_id and assign a new one to each later copy.
     */
    private static function repair_duplicate_element_ids( array &$nodes, array &$seen ): bool {
        $changed = false;
        foreach ( $nodes as &$node ) {
            if ( ! \is_array( $node ) ) {
                continue;
            }
            if ( isset( $node['element_id'] ) && \is_string( $node['element_id'] ) && $node['element_id'] !== '' ) {
                $id = $node['element_id'];
                if ( isset( $seen[ $id ] ) ) {
                    do {
                        $id = Themify_Builder_Model::generateID();
                    } while ( $id === '' || isset( $seen[ $id ] ) );
                    $node['element_id'] = $id;
                    $changed = true;
                }
                $seen[ $id ] = true;
            }
            foreach ( array( 'cols', 'modules' ) as $child_key ) {
                if ( ! empty( $node[ $child_key ] ) && \is_array( $node[ $child_key ] ) && self::repair_duplicate_element_ids( $node[ $child_key ], $seen ) ) {
                    $changed = true;
                }
            }
            if ( ! empty( $node['builder_content'] ) && \is_array( $node['builder_content'] ) && self::repair_duplicate_element_ids( $node['builder_content'], $seen ) ) {
                $changed = true;
            }
            if ( empty( $node['mod_settings'] ) || ! \is_array( $node['mod_settings'] ) ) {
                continue;
            }
            foreach ( $node['mod_settings'] as &$setting ) {
                if ( ! \is_array( $setting ) ) {
                    continue;
                }
                if ( self::is_element_list( $setting ) ) {
                    if ( self::repair_duplicate_element_ids( $setting, $seen ) ) {
                        $changed = true;
                    }
                    continue;
                }
                foreach ( $setting as &$item ) {
                    if ( \is_array( $item ) && ! empty( $item['builder_content'] ) && \is_array( $item['builder_content'] ) && self::repair_duplicate_element_ids( $item['builder_content'], $seen ) ) {
                        $changed = true;
                    }
                }
                unset( $item );
            }
            unset( $setting );
        }
        unset( $node );
        return $changed;
    }

    private static function is_element_list( array $list ): bool {
        if ( ! isset( $list[0] ) || ! \is_array( $list[0] ) ) {
            return false;
        }
        return isset( $list[0]['element_id'] ) || isset( $list[0]['cols'] ) || isset( $list[0]['mod_name'] );
    }
    
    /**
     * Save Builder Data.
     * 
     * @access public
     * @param string|array $builder_data 
     * @param int $post_id 
     * @param string $action 
     * @param string $custom_css 
     * @param string|array $custom_js Optional custom JS, or save_options array for backward compatibility.
     * @param array $save_options Optional. `silent` skips meta hooks, post_modified, and themify_builder_save_data.
     */
    /**
     * Store page-level Custom CSS/JS for an imported post, with the same rules as save_data():
     * JS requires themify_builder_can_edit_custom_js() and is sanitized; null leaves a value unchanged.
     *
     * @return array Keys that were stored and keys that were skipped.
     */
    public static function save_custom_code( int $post_id, ?string $custom_css = null, ?string $custom_js = null ): array {
        $result = array( 'saved' => array(), 'skipped' => array() );
        if ( $post_id <= 0 || ! \current_user_can( 'edit_post', $post_id ) ) {
            if ( $custom_css !== null ) {
                $result['skipped'][] = 'custom_css';
            }
            if ( $custom_js !== null ) {
                $result['skipped'][] = 'custom_js';
            }
            return $result;
        }
        if ( $custom_css !== null ) {
            if ( $custom_css !== '' ) {
                \update_metadata( 'post', $post_id, 'tbp_custom_css', \wp_slash( $custom_css ) );
            } else {
                \delete_metadata( 'post', $post_id, 'tbp_custom_css' );
            }
            $result['saved'][] = 'custom_css';
            \do_action( 'themify_builder_custom_css_updated', $post_id, 'import' );
        }
        if ( $custom_js !== null ) {
            if ( ! \themify_builder_can_edit_custom_js( $post_id ) ) {
                $result['skipped'][] = 'custom_js';
            } else {
                $custom_js = \themify_sanitize_builder_custom_js( $custom_js );
                if ( $custom_js !== '' ) {
                    \update_metadata( 'post', $post_id, 'tbp_custom_js', \wp_slash( $custom_js ) );
                    \update_metadata( 'post', $post_id, '_tbp_custom_js_trusted', '1' );
                } else {
                    \delete_metadata( 'post', $post_id, 'tbp_custom_js' );
                    \delete_metadata( 'post', $post_id, '_tbp_custom_js_trusted' );
                }
                $result['saved'][] = 'custom_js';
                \do_action( 'themify_builder_custom_js_updated', $post_id, 'import' );
            }
        }
        return $result;
    }

    public static function save_data($builder_data, $post_id, string $action = 'frontend',$custom_css=null, $custom_js=null, array $save_options = []):array {
        /* save the data in json format */
        global $wpdb;
        if ( is_array( $custom_js ) ) {
            $save_options = $custom_js;
            $custom_js = null;
        }
        $silent = ! empty( $save_options['silent'] );
        $preserve_button_scripts = ! empty( $save_options['preserve_button_scripts'] );
        if ( $preserve_button_scripts ) {
            self::$preserve_button_scripts = true;
        }
        // A user who cannot store unfiltered HTML must not change, clear, or replace Custom JS.
        if ( $custom_js !== null && ! themify_builder_can_edit_custom_js( $post_id ) ) {
            $custom_js = null;
        }
        $update_custom_js = $custom_js !== null;
        if ( $update_custom_js ) {
            if ( ! is_string( $custom_js ) ) {
                $custom_js = '';
            } else {
                $custom_js = themify_sanitize_builder_custom_js( $custom_js );
            }
        }
        try{
            $wpdb->query('START TRANSACTION');
            $result=self::update_builder_meta( $post_id, $builder_data, $action !== 'backend', false, ! $silent );
            if ( $preserve_button_scripts ) {
                self::$preserve_button_scripts = false;
            }
            unset($builder_data);
            if(!empty($result['mid'])){
                $isRevision=wp_is_post_revision($post_id);
                if($isRevision===false){
                    if ( $action === 'backend' && get_post_type( $post_id ) !== 'tbp_template') {/* disable Static Content for Builder Pro's Templates */
                        $plain_text = self::_get_all_builder_text_content(json_decode($result['builder_data'], true));
                        if (!empty($plain_text)) {
                            $result['static_content'] = self::add_static_content_wrapper($plain_text);
                        }
                        unset($plain_text);
                    }
                    if(class_exists('Themify_Builder_Revisions',false)){
                        Themify_Builder_Revisions::create_revision($post_id,$result['builder_data'],$action, $custom_css, $custom_js);
                    }
                    // Save used GS
                    Themify_Global_Styles::save_used_global_styles($result['builder_data'], $post_id);
                }
                if ( $custom_css!==null ) {
                    if(!empty($custom_css)){
                        update_metadata( 'post', $post_id, 'tbp_custom_css', $custom_css);
                        $result['custom_css'] = $custom_css;
                    }
                    else{
                        delete_metadata( 'post', $post_id, 'tbp_custom_css');
                    }
                    do_action( 'themify_builder_custom_css_updated', $post_id,$action );
                }
                if ( $update_custom_js ) {
                    if ( $custom_js !== '' ) {
                        update_metadata( 'post', $post_id, 'tbp_custom_js', $custom_js );
                        update_metadata( 'post', $post_id, '_tbp_custom_js_trusted', '1' );
                        $result['custom_js'] = $custom_js;
                    } else {
                        delete_metadata( 'post', $post_id, 'tbp_custom_js' );
                        delete_metadata( 'post', $post_id, '_tbp_custom_js_trusted' );
                        $result['custom_js'] = '';
                    }
                    do_action( 'themify_builder_custom_js_updated', $post_id, $action );
                }
                $wpdb->query('COMMIT');
                if ( $isRevision === false && ! $silent ) {
                    // update the post modified date time, to indicate the post has been modified
                    self::update_post(array('ID'=>$post_id,'post_modified'=>current_time('mysql'),'post_modified_gmt'=>current_time('mysql', 1)));
                    /**
                     * Fires After Builder Saved.
                     * @param int $post_id
                     */
                    do_action( 'themify_builder_save_data', $post_id );
                }
            }
            else{
                throw new ErrorException(__('Error on buuilder saving','themify'));
            }
        }
        catch(Throwable  $e){   
            $result['mid']=false;
            self::$preserve_button_scripts = false;
            $wpdb->query('ROLLBACK');
        }
        return $result;
    }
    
    /**
     * Keys whose values are builder element ids (or references to them).
     */
    private static function is_element_identifier_key( $key ): bool {
        return \is_string( $key ) && (
            $key === 'element_id'
            || \strpos( $key, 'unstick_when_el_row_id' ) === 0
            || \strpos( $key, 'unstick_when_el_mod_id' ) === 0
        );
    }

    /**
     * Sanitize Builder data before saving
     *
     * @param $kses_filter bool Whether the data should be filtered through wp_kses for sanitization
     */
    private static function json_escape(array &$arr, bool $kses_filter = false ):array{
        foreach($arr as $k=>&$v){
            if(is_string($v)){
                if ( self::is_element_identifier_key( $k ) ) {
                    $clean = Themify_Builder_Model::sanitize_element_id( $v );
                    if ( $k === 'element_id' ) {
                        $arr[$k] = $clean !== '' ? $clean : Themify_Builder_Model::generateID();
                    }
                    elseif ( $clean === '' ) {
                        unset( $arr[$k] );
                    }
                    else {
                        $arr[$k] = $clean;
                    }
                    continue;
                }
                if(trim($v)==='' && !is_numeric($k)){
                    unset($arr[$k]);
                }
                elseif(isset($v[0]) && ($v[0]==='{' || $v[0]==='[')){//is json?
                    $data=$v;
                    $json=\json_decode($data,true);
                    if(json_last_error()!==JSON_ERROR_NONE){
                        $data=stripslashes_deep($data);
                        $json=\json_decode($data,true);
                        if(json_last_error()!==JSON_ERROR_NONE){
                            $data=stripslashes_deep($data);
                            $json=\json_decode($data,true);
                            if(json_last_error()!==JSON_ERROR_NONE){
                                $data=stripslashes_deep($data);
                                $json=\json_decode($data,true);
                            }
                        }
                    }
                    if($k==='background_image-css'){
                        unset($arr[$k]);
                    }
                    else{
                        $arr[$k]=\is_array($json)?self::json_escape($json, $kses_filter ): ( $kses_filter===true ? \wp_kses_post( $v ) : $v );
                    }
                } 
                elseif ( $kses_filter===true && $k !== 'onclick' && $k !== 'onclick_trusted' ) {
                    $arr[$k] = \wp_kses_post( $v );
                }
            }
            elseif(is_array($v)){
                if ( $k === 'mod_settings' && isset( $arr['mod_name'] ) && is_string( $arr['mod_name'] ) ) {
                    $v = self::sanitize_mod_settings( $arr['mod_name'], $v );
                    $arr[ $k ] = $v;
                    if ($arr['mod_name'] === 'gutenberg' && array_key_exists('block_content', $v)) {
                        $content = Themify_Builder_Blocks::sanitize($v['block_content'], $kses_filter);
                        unset($v['block_content']);
                        $arr[$k] = self::json_escape($v, $kses_filter);
                        $arr[$k]['block_content'] = $content;
                        continue;
                    }
                }
                if ($k === 'table_content' && isset($v['head'], $v['body'])) {
                    $arr[$k] = self::json_escape_table_content($v, $kses_filter);
                } else {
                    $arr[$k]=self::json_escape( $v, $kses_filter );
                }
            }
            elseif($v===null){
                unset($arr[$k]);
            }
        }
        return $arr;
    }

    /**
     * Sanitize module settings that are rendered in HTML attributes or inline CSS.
     */
    private static function sanitize_mod_settings( string $mod_name, array $settings ):array {
        if ( in_array( $mod_name, array( 'slider', 'gallery', 'testimonial-slider' ), true ) && isset( $settings['height_slider'] ) ) {
            $settings['height_slider'] = themify_sanitize_slider_height( $settings['height_slider'] );
        }
        if ( $mod_name === 'buttons' && isset( $settings['content_button'] ) ) {
            if ( is_string( $settings['content_button'] ) ) {
                $decoded = json_decode( $settings['content_button'], true );
                $settings['content_button'] = is_array( $decoded ) ? $decoded : array();
            }
            if ( is_array( $settings['content_button'] ) ) {
                $settings['content_button'] = self::sanitize_button_items( $settings['content_button'], themify_builder_can_edit_custom_js() );
            }
        }
        if ( $mod_name === 'map' ) {
            if ( isset( $settings['b_width_map'] ) ) {
                $settings['b_width_map'] = preg_replace( '/[^0-9.]/', '', (string) $settings['b_width_map'] );
            }
            if ( isset( $settings['b_style_map'] ) ) {
                $settings['b_style_map'] = themify_sanitize_border_style( $settings['b_style_map'] );
            }
            if ( isset( $settings['w_map'] ) ) {
                $settings['w_map'] = preg_replace( '/[^0-9.]/', '', (string) $settings['w_map'] );
            }
            if ( isset( $settings['h_map'] ) ) {
                $settings['h_map'] = preg_replace( '/[^0-9.]/', '', (string) $settings['h_map'] );
            }
            if ( isset( $settings['w_map_unit'] ) ) {
                $settings['w_map_unit'] = themify_sanitize_css_unit( $settings['w_map_unit'], '%' );
            }
            if ( isset( $settings['h_map_unit'] ) ) {
                $settings['h_map_unit'] = themify_sanitize_css_unit( $settings['h_map_unit'] );
            }
        }
        return $settings;
    }

    /**
     * Stable id for one button. Client input is reduced to a token.
     */
    private static function button_item_uid( $value ): string {
        return Themify_Builder_Model::sanitize_element_id( is_string( $value ) ? $value : '' );
    }

    private static function new_button_uid(): string {
        return 'b' . Themify_Builder_Model::generateID();
    }

    /**
     * Fingerprint of a button's saved settings, excluding its script and id.
     */
    private static function button_item_fingerprint( array $item, bool $include_label ): string {
        $copy = $item;
        unset( $copy['onclick'], $copy['onclick_trusted'], $copy['_onclick_keep'], $copy['_event_attrs_keep'], $copy['btn_uid'] );
        if ( isset( $copy['custom_attr_name'] ) && themify_is_event_handler_attr( $copy['custom_attr_name'] ) ) {
            unset( $copy['custom_attr_name'], $copy['custom_attr_value'] );
        }
        if ( isset( $copy['custom_attrs'] ) ) {
            $attrs = is_string( $copy['custom_attrs'] ) ? json_decode( $copy['custom_attrs'], true ) : $copy['custom_attrs'];
            if ( is_array( $attrs ) ) {
                $attrs = array_values( array_filter( $attrs, function( $attr ) {
                    return is_array( $attr ) && ! themify_is_event_handler_attr( isset( $attr['name'] ) ? $attr['name'] : '' );
                } ) );
                if ( $attrs === array() ) {
                    unset( $copy['custom_attrs'] );
                } else {
                    $copy['custom_attrs'] = $attrs;
                }
            }
        }
        if ( ! $include_label ) {
            unset( $copy['label'] );
        }
        return md5( self::button_signature_piece( $copy ) );
    }

    private static function button_signature_piece( $value ): string {
        if ( is_array( $value ) ) {
            if ( $value === array() ) {
                return '';
            }
            $is_list = true;
            $expected = 0;
            foreach ( $value as $key => $unused ) {
                if ( $key !== $expected ) {
                    $is_list = false;
                    break;
                }
                $expected++;
            }
            if ( $is_list ) {
                $parts = array();
                foreach ( $value as $child ) {
                    $parts[] = self::button_signature_piece( $child );
                }
                return '[' . implode( ',', $parts ) . ']';
            }
            ksort( $value );
            $parts = array();
            foreach ( $value as $key => $child ) {
                $piece = self::button_signature_piece( $child );
                if ( $piece === '' ) {
                    continue;
                }
                $parts[] = $key . ':' . $piece;
            }
            return $parts === array() ? '' : '{' . implode( ',', $parts ) . '}';
        }
        if ( $value === null || $value === false || $value === '' ) {
            return '';
        }
        if ( $value === true ) {
            return '1';
        }
        return (string) $value;
    }

    /** Legacy event handlers already stored on this button. */
    private static function saved_button_event_attrs( array $item ): array {
        $attrs = isset( $item['custom_attrs'] ) ? $item['custom_attrs'] : array();
        if ( is_string( $attrs ) ) {
            $attrs = json_decode( $attrs, true );
        }
        if ( ! is_array( $attrs ) ) {
            $attrs = array();
        }
        if ( isset( $item['custom_attr_name'] ) ) {
            $attrs[] = array( 'name' => $item['custom_attr_name'], 'value' => isset( $item['custom_attr_value'] ) ? $item['custom_attr_value'] : '' );
        }
        $events = array();
        foreach ( $attrs as $attr ) {
            if ( ! is_array( $attr ) || ! isset( $attr['name'] ) || ! is_string( $attr['name'] ) || ! themify_is_event_handler_attr( $attr['name'] ) ) {
                continue;
            }
            $name = trim( $attr['name'] );
            if ( preg_match( '/^[a-zA-Z_:][-a-zA-Z0-9_:.]*$/', $name ) && isset( $attr['value'] ) && is_string( $attr['value'] ) ) {
                $events[ strtolower( $name ) ] = array( 'name' => $name, 'value' => $attr['value'] );
            }
        }
        return array_values( $events );
    }

    private static function button_script_from_item( array $item ): array {
        return array(
            'onclick' => isset( $item['onclick'] ) && is_string( $item['onclick'] ) ? $item['onclick'] : '',
            'onclick_trusted' => isset( $item['onclick_trusted'] ) && (string) $item['onclick_trusted'] === '1' ? '1' : '',
            'uid' => self::button_item_uid( isset( $item['btn_uid'] ) ? $item['btn_uid'] : '' ),
            'event_attrs' => self::saved_button_event_attrs( $item ),
        );
    }

    /**
     * Remember each saved button and the settings that identify it.
     */
    private static function collect_button_scripts( $data, array &$found ): void {
        if ( ! is_array( $data ) ) {
            return;
        }
        if ( isset( $data['mod_name'], $data['element_id'], $data['mod_settings']['content_button'] ) && $data['mod_name'] === 'buttons' ) {
            $button_items = $data['mod_settings']['content_button'];
            if ( is_string( $button_items ) ) {
                $button_items = json_decode( $button_items, true );
            }
            if ( ! is_array( $button_items ) ) {
                $button_items = array();
            }
            $items = array();
            foreach ( $button_items as $item ) {
                if ( ! is_array( $item ) ) {
                    continue;
                }
                $record = self::button_script_from_item( $item );
                $record['fingerprint'] = self::button_item_fingerprint( $item, true );
                $record['body'] = self::button_item_fingerprint( $item, false );
                $items[] = $record;
            }
            $found[ (string) $data['element_id'] ] = array(
                'items' => $items,
            );
        }
        foreach ( $data as $child ) {
            if ( is_array( $child ) ) {
                self::collect_button_scripts( $child, $found );
            }
        }
    }

    private static function claim_unique_button( array $previous, array $submitted_values, string $field, array &$claimed_submitted, array &$claimed_stored, array $submitted_uids ): void {
        $count = array();
        $stored_index = array();
        foreach ( $previous as $index => $record ) {
            $key = $record[ $field ];
            if ( ! isset( $count[ $key ] ) ) {
                $count[ $key ] = 0;
            }
            $count[ $key ]++;
            $stored_index[ $key ] = $index;
        }
        foreach ( $submitted_values as $index => $key ) {
            if ( isset( $claimed_submitted[ $index ] ) || ! isset( $count[ $key ] ) || $count[ $key ] !== 1 ) {
                continue;
            }
            $match = $stored_index[ $key ];
            if ( isset( $claimed_stored[ $match ] ) ) {
                continue;
            }
            $stored_uid = $previous[ $match ]['uid'];
            $uid = isset( $submitted_uids[ $index ] ) ? $submitted_uids[ $index ] : '';
            if ( $stored_uid !== '' && $uid !== '' && $uid !== $stored_uid ) {
                continue;
            }
            $claimed_submitted[ $index ] = $match;
            $claimed_stored[ $match ] = true;
        }
    }

    /**
     * A saved id keeps its script when that button's settings change.
     * The id is not followed when the original settings still exist on another button.
     */
    private static function claim_button_uids( array $previous, array $submitted_uids, array $exact, array &$claimed_submitted, array &$claimed_stored ): void {
        $indexes_by_uid = array();
        foreach ( $submitted_uids as $index => $uid ) {
            if ( $uid === '' ) {
                continue;
            }
            if ( ! isset( $indexes_by_uid[ $uid ] ) ) {
                $indexes_by_uid[ $uid ] = array();
            }
            $indexes_by_uid[ $uid ][] = $index;
        }
        foreach ( $previous as $stored_index => $record ) {
            if ( $record['uid'] === '' || isset( $claimed_stored[ $stored_index ] ) || ! isset( $indexes_by_uid[ $record['uid'] ] ) ) {
                continue;
            }
            $available = array();
            foreach ( $indexes_by_uid[ $record['uid'] ] as $index ) {
                if ( ! isset( $claimed_submitted[ $index ] ) ) {
                    $available[] = $index;
                }
            }
            if ( $available === array() ) {
                continue;
            }
            foreach ( $exact as $index => $fingerprint ) {
                if ( $fingerprint !== $record['fingerprint'] ) {
                    continue;
                }
                $other_uid = isset( $submitted_uids[ $index ] ) ? $submitted_uids[ $index ] : '';
                if ( $other_uid !== $record['uid'] ) {
                    continue 2;
                }
            }
            $chosen = null;
            if ( count( $available ) === 1 ) {
                $chosen = $available[0];
            } else {
                $same_settings = array();
                foreach ( $available as $index ) {
                    if ( isset( $exact[ $index ] ) && $exact[ $index ] === $record['fingerprint'] ) {
                        $same_settings[] = $index;
                    }
                }
                if ( $same_settings !== array() ) {
                    $chosen = $same_settings[0];
                }
            }
            if ( $chosen === null ) {
                continue;
            }
            $claimed_submitted[ $chosen ] = $stored_index;
            $claimed_stored[ $stored_index ] = true;
        }
    }

    /**
     * Put a stored script back on the same button.
     * A button that already has an id keeps its script when its settings change.
     */
    private static function restore_button_scripts( array &$data, array $stored ): void {
        if ( isset( $data['mod_name'], $data['element_id'], $data['mod_settings']['content_button'] ) && $data['mod_name'] === 'buttons' ) {
            if ( is_string( $data['mod_settings']['content_button'] ) ) {
                $decoded_buttons = json_decode( $data['mod_settings']['content_button'], true );
                $data['mod_settings']['content_button'] = is_array( $decoded_buttons ) ? $decoded_buttons : array();
            }
            if ( ! is_array( $data['mod_settings']['content_button'] ) ) {
                $data['mod_settings']['content_button'] = array();
            }
            $previous = isset( $stored[ (string) $data['element_id'] ]['items'] ) ? $stored[ (string) $data['element_id'] ]['items'] : array();
            $by_uid = array();
            foreach ( $previous as $index => $record ) {
                if ( $record['uid'] !== '' && ! isset( $by_uid[ $record['uid'] ] ) ) {
                    $by_uid[ $record['uid'] ] = $index;
                }
            }
            $exact = array();
            $body = array();
            $submitted_uids = array();
            foreach ( $data['mod_settings']['content_button'] as $index => $item ) {
                if ( ! is_array( $item ) ) {
                    continue;
                }
                $submitted_uids[ $index ] = self::button_item_uid( isset( $item['btn_uid'] ) ? $item['btn_uid'] : '' );
                $exact[ $index ] = self::button_item_fingerprint( $item, true );
                $body[ $index ] = self::button_item_fingerprint( $item, false );
            }
            $claimed_stored = array();
            $claimed_submitted = array();
            self::claim_button_uids( $previous, $submitted_uids, $exact, $claimed_submitted, $claimed_stored );
            self::claim_unique_button( $previous, $exact, 'fingerprint', $claimed_submitted, $claimed_stored, $submitted_uids );
            $unmatched_body = array();
            foreach ( $body as $index => $key ) {
                if ( ! isset( $claimed_submitted[ $index ] ) ) {
                    $unmatched_body[ $index ] = $key;
                }
            }
            $body_matches = array();
            $body_claimed_stored = array();
            self::claim_unique_button( $previous, $unmatched_body, 'body', $body_matches, $body_claimed_stored, $submitted_uids );
            foreach ( $body_matches as $index => $stored_index ) {
                if ( isset( $claimed_stored[ $stored_index ] ) ) {
                    continue;
                }
                $claimed_submitted[ $index ] = $stored_index;
                $claimed_stored[ $stored_index ] = true;
            }
            $used_new = array();
            foreach ( $data['mod_settings']['content_button'] as $index => &$item ) {
                if ( ! is_array( $item ) ) {
                    continue;
                }
                unset( $item['onclick'], $item['onclick_trusted'], $item['_onclick_keep'], $item['_event_attrs_keep'] );
                if ( isset( $item['custom_attr_name'] ) && themify_is_event_handler_attr( $item['custom_attr_name'] ) ) {
                    unset( $item['custom_attr_name'], $item['custom_attr_value'] );
                }
                if ( isset( $item['custom_attrs'] ) ) {
                    $incoming = is_string( $item['custom_attrs'] ) ? json_decode( $item['custom_attrs'], true ) : $item['custom_attrs'];
                    if ( is_array( $incoming ) ) {
                        $item['custom_attrs'] = array_values( array_filter( $incoming, function( $attr ) {
                            return is_array( $attr ) && ! themify_is_event_handler_attr( isset( $attr['name'] ) ? $attr['name'] : '' );
                        } ) );
                    }
                }
                if ( ! isset( $claimed_submitted[ $index ] ) ) {
                    $uid = isset( $submitted_uids[ $index ] ) ? $submitted_uids[ $index ] : '';
                    if ( $uid === '' || isset( $by_uid[ $uid ] ) || isset( $used_new[ $uid ] ) ) {
                        do {
                            $uid = self::new_button_uid();
                        } while ( isset( $by_uid[ $uid ] ) || isset( $used_new[ $uid ] ) );
                    }
                    $used_new[ $uid ] = true;
                    $item['btn_uid'] = $uid;
                    continue;
                }
                $match = $previous[ $claimed_submitted[ $index ] ];
                $item['_onclick_keep'] = '1';
                if ( ! empty( $match['event_attrs'] ) ) {
                    $current_attrs = isset( $item['custom_attrs'] ) && is_array( $item['custom_attrs'] ) ? $item['custom_attrs'] : array();
                    $item['custom_attrs'] = array_merge( $current_attrs, $match['event_attrs'] );
                    $item['_event_attrs_keep'] = '1';
                }
                $item['btn_uid'] = $match['uid'] !== '' ? $match['uid'] : self::new_button_uid();
                if ( $match['onclick'] !== '' ) {
                    $item['onclick'] = $match['onclick'];
                    if ( $match['onclick_trusted'] === '1' ) {
                        $item['onclick_trusted'] = '1';
                    }
                }
            }
            unset( $item );
        }
        foreach ( $data as &$child ) {
            if ( is_array( $child ) ) {
                self::restore_button_scripts( $child, $stored );
            }
        }
        unset( $child );
    }

    /**
     * Give every button one id. A repeated id belongs to the first button only.
     */
    private static function assign_button_uids( array &$items ): void {
        $used = array();
        foreach ( $items as $i => $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            $uid = self::button_item_uid( isset( $items[ $i ]['btn_uid'] ) ? $items[ $i ]['btn_uid'] : '' );
            if ( $uid === '' || isset( $used[ $uid ] ) ) {
                do {
                    $uid = self::new_button_uid();
                } while ( isset( $used[ $uid ] ) );
            }
            $used[ $uid ] = true;
            $items[ $i ]['btn_uid'] = $uid;
        }
    }

    /**
     * Drop event-handler custom attributes. A submitted trust flag is never accepted on its own.
     */
    private static function sanitize_button_items( array $items, bool $allow_script ): array {
        self::assign_button_uids( $items );
        foreach ( $items as $i => $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            $keep_script = ! empty( $item['_onclick_keep'] );
            $keep_events = ! empty( $item['_event_attrs_keep'] );
            unset( $items[ $i ]['_onclick_keep'], $items[ $i ]['_event_attrs_keep'] );
            if ( self::$preserve_button_scripts ) {
                if ( ! isset( $item['onclick'] ) || ! is_string( $item['onclick'] ) || $item['onclick'] === '' ) {
                    unset( $items[ $i ]['onclick'], $items[ $i ]['onclick_trusted'] );
                } elseif ( ! isset( $item['onclick_trusted'] ) || (string) $item['onclick_trusted'] !== '1' ) {
                    unset( $items[ $i ]['onclick_trusted'] );
                } else {
                    $items[ $i ]['onclick_trusted'] = '1';
                }
            } elseif ( $allow_script ) {
                if ( isset( $item['onclick'] ) && is_string( $item['onclick'] ) && $item['onclick'] !== '' ) {
                    $items[ $i ]['onclick_trusted'] = '1';
                } else {
                    unset( $items[ $i ]['onclick'], $items[ $i ]['onclick_trusted'] );
                }
            } elseif ( ! $keep_script ) {
                unset( $items[ $i ]['onclick'], $items[ $i ]['onclick_trusted'] );
            }
            if ( isset( $item['custom_attr_name'] ) && self::is_disallowed_button_attr( $item['custom_attr_name'] ) && ! ( $allow_script || $keep_events || self::$preserve_button_scripts ) ) {
                unset( $items[ $i ]['custom_attr_name'], $items[ $i ]['custom_attr_value'] );
            }
            if ( ! isset( $item['custom_attrs'] ) ) {
                continue;
            }
            $attrs = $item['custom_attrs'];
            $encoded = false;
            if ( is_string( $attrs ) ) {
                $decoded = json_decode( $attrs, true );
                if ( ! is_array( $decoded ) ) {
                    continue;
                }
                $attrs = $decoded;
                $encoded = true;
            }
            if ( ! is_array( $attrs ) ) {
                unset( $items[ $i ]['custom_attrs'] );
                continue;
            }
            $clean = array();
            foreach ( $attrs as $attr ) {
                if ( ! is_array( $attr ) || ( self::is_disallowed_button_attr( isset( $attr['name'] ) ? $attr['name'] : '' ) && ! ( $allow_script || $keep_events || self::$preserve_button_scripts ) ) ) {
                    continue;
                }
                $clean[] = $attr;
            }
            if ( $clean === array() ) {
                unset( $items[ $i ]['custom_attrs'] );
            } else {
                $items[ $i ]['custom_attrs'] = $encoded ? wp_json_encode( $clean ) : $clean;
            }
        }
        return $items;
    }

    /**
     * Event-handler names are reserved for the dedicated onclick field.
     */
    private static function is_disallowed_button_attr( $name ): bool {
        $name = preg_replace( '/[^a-zA-Z0-9_:\-.]/', '', preg_replace( '/\s+/', '-', trim( (string) $name ) ) );
        return $name === '' || themify_is_event_handler_attr( $name );
    }

    /**
     * Sanitize table_content without json_escape() removing empty strings at numeric indices.
     */
    private static function json_escape_table_content(array $data, bool $kses_filter ):array {
        if (isset($data['head']) && is_array($data['head'])) {
            foreach ($data['head'] as $i => $cell) {
                if (is_string($cell)) {
                    $data['head'][$i] = $kses_filter ? wp_kses_post($cell) : $cell;
                }
            }
        }
        if (isset($data['body']) && is_array($data['body'])) {
            foreach ($data['body'] as $r => $row) {
                if (!is_array($row)) {
                    continue;
                }
                foreach ($row as $c => $cell) {
                    if (is_string($cell)) {
                        $data['body'][$r][$c] = $kses_filter ? wp_kses_post($cell) : $cell;
                    }
                }
            }
        }
        if (isset($data['cols']) && is_array($data['cols'])) {
            $data['cols'] = self::json_escape($data['cols'], $kses_filter);
        }
        if (isset($data['col_count'])) {
            $data['col_count'] = (int) $data['col_count'];
        }
        return $data;
    }
    
    /**
     * Encode Builder data for storage (readable Unicode; slashes unescaped for simpler DB/search-replace matching).
     */
    public static function json_remove_unicode( array $data ): string {
        return \json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    }

    /**
     * fix importing Builder contents using WP_Import
     * 
     * @access public
     */
    public static function import_post_meta( $post_id, string $key, $value ) {
        if( $key === self::META_KEY) {
            self::update_builder_meta($post_id, $value);
        }
    }
    
    

    /**
     * Check if content has static content
     * @param string $content 
     */
    public static function has_static_content(string $content ):bool {
        $start=strpos($content,'<!--themify_builder_static-->');
        if($start===false){
            return false;
        }
        $end=strpos($content,'<!--/themify_builder_static-->');
        return ($end!==false && ($start<$end));
    }


    /**
     * Update static content string in the string.
     */
    public static function update_static_content_string( string $replace_string, string $content):string {
        if ( self::has_static_content( $content ) ) {
                        
            $arr = explode('<!--themify_builder_static-->',$content);
            unset($content);
            $html='';
            $max=count($arr);
            foreach($arr as $v){
                if($v!=='' && $max>0 && strpos($v,'<!--/themify_builder_static-->')!==false){
                    --$max;
                    $tmp = explode('<!--/themify_builder_static-->',$v);
                    $html.=$replace_string.$tmp[1];
                    if(isset($tmp[2])){
                        $html.=$tmp[2];
                    }
                    /* make 2nd+ instances of Static Content replaced by '' */
                    $replace_string = '';
                }
                else{
                    $html.=$v;
                }
            }
            unset($arr,$replace_string);
            return self::remove_empty_p($html);
        }
        return $content;
    }


    /**
     * Add static content wrapper
     */
    public static function add_static_content_wrapper( string $string ):string {
        return '<!--themify_builder_static-->' . $string . '<!--/themify_builder_static-->';
    }

    /**
     * Save the builder plain content into post_content
     * 
     * @param int $post_id
     * @param mixed $data 
     */
    public static function sync_static_content_to_post_content( int $post_id ): bool {
        $data = self::get_data( $post_id );
        if ( empty( $data ) || ! is_array( $data ) ) {
            return false;
        }
        return self::save_builder_text_only( $post_id, $data );
    }

    private static function save_builder_text_only(int $post_id, $data ):bool {
        if(wp_is_post_revision( $post_id )){
            return false;
        }
        $post = get_post($post_id); 
        if(!empty($post)){
            /* disable Static Content for Builder Pro's Templates */
            if ( $post->post_type === 'tbp_template' ) {
                return true;
            }
            if(!is_array($data)){
                $data=json_decode($data,true);
            }
            $text_only =!empty($data)?self::_get_all_builder_text_content($data ):'';
            $post_content = $post->post_content;
            if ( str_contains( $post_content, '<!-- wp:themify-builder/canvas /-->' ) ) { // using Builder's old Gutenberg tag
                $post_content = str_replace( '<!-- wp:themify-builder/canvas /-->', '<!-- wp:themify-builder/canvas -->' . self::add_static_content_wrapper( $text_only ) . '<!-- /wp:themify-builder/canvas -->', $post_content );
            } elseif ( self::has_static_content( $post_content ) ) {
                $post_content = self::update_static_content_string( self::add_static_content_wrapper( $text_only ), $post_content );
            } else {
                /* add new lines before the static wrapper, in case there are Embeds in the post content */
                $post_content.= "\n\n" . self::add_static_content_wrapper( $text_only );
            }
            if ( $post_content === $post->post_content ) {
                return true;
            }
            return self::update_post(array('ID'=>$post_id,'post_content'=>$post_content));
        }
        return false;
    }
    
    
    private static function removeTags(string $text):string{
        // Remove unnecessary tags.
        $text = preg_replace( '/<\/?div[^>]*\>/i', '', $text );
        $text = preg_replace( '/<\/?span[^>]*\>/i', '', $text );
        $text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $text );
        $text = preg_replace( '/<i [^>]*><\\/i[^>]*>/', '', $text );
        $text = preg_replace( '/ class=".*?"/', '', $text );
        $text = preg_replace( '/<!--(.|\s)*?-->/' , '' , $text );

        // Remove line breaks
        $text = preg_replace( '/(^|[^\n\r])[\r\n](?![\n\r])/', '$1 ', $text );
        return normalize_whitespace( $text );
    }
    /**
     * Get all module output plain content.
     * 
     * @param array $data 
     * @return string
     */
    public static function _get_all_builder_text_content(array $data ):string {
        $data = Themify_Builder::get_builder_modules_list( null, $data );
        $text = array();
        if( is_array( $data ) ) {
            foreach( $data as $module ) {
                if(isset($module['mod_name']) ) {
                    $m=Themify_Builder_Component_Module::load_modules($module['mod_name']);
                    if($m!==''){
						if ( ! isset( $module['mod_settings'] ) || ! is_array( $module['mod_settings'] ) ) {
							$module['mod_settings'] = [];
						}
                        $t = is_string($m) ? $m::get_static_content( $module ) : $m->get_plain_content( $module );
                        if($t!==''){
                            $text[] = self::removeTags($t);
                        }
                    }
                }
            }
        }
        $data=null;
        return implode( "\n", $text );
    }



    /**
     * Remove empty paragraph
     */
    public static function remove_empty_p(string $content ):string {
        return str_replace(array(PHP_EOL .'<!--themify_builder_content-->','<!--/themify_builder_content-->'.PHP_EOL,'<p><!--themify_builder_content-->','<!--/themify_builder_content--></p>'),array('<!--themify_builder_content-->','<!--/themify_builder_content-->','<!--themify_builder_content-->','<!--/themify_builder_content-->'),trim($content));
    }

    /**
     * Save the builder in post meta
     */
    public static function update_builder_meta(int $post_id,$data,bool $static_text=true,bool $transaction=true,bool $fire_meta_hooks=true, ?bool $kses_filter=null):array{
        $explicit_keep = ( $kses_filter === false );
        if ( $kses_filter === null ) {
            $kses_filter = ! current_user_can( 'unfiltered_html' );
        }
        $previous_preserve = self::$preserve_button_scripts;
        if ( $explicit_keep ) {
            self::$preserve_button_scripts = true;
        }
        if ( is_array( $data ) && ! self::$preserve_button_scripts && ! themify_builder_can_edit_custom_js( $post_id ) ) {
            $stored_scripts = array();
            $raw = get_post_meta( $post_id, self::META_KEY, true );
            $old = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
            if ( is_array( $old ) ) {
                self::collect_button_scripts( $old, $stored_scripts );
            }
            self::restore_button_scripts( $data, $stored_scripts );
        }
        if(is_array($data)){
            $builder=self::json_escape( $data, $kses_filter );
        }
        elseif(is_string($data)){
            $tmp=array($data);
            $builder=self::json_escape( $tmp, $kses_filter );
            unset($tmp);
            if(!empty($builder)){
                $builder=$builder[0];
            }
        }
        else{
            $builder=array();
        }
        self::$preserve_button_scripts = $previous_preserve;
        unset($data);

        if(!empty($builder) ){
            $json=json_encode($builder);
            if(strpos($json,'modules')===false && strpos($json,'styling')===false){
                $builder=array();
            }
            $json=null;
            if(isset($builder[0]) && !isset($builder[0]['element_id'])){
                Themify_Builder_Model::generateElementsIds($builder);
                return self::update_builder_meta($post_id,$builder,$static_text,$transaction,$fire_meta_hooks,$kses_filter);
            }
        }

        $isNotEmpty=!empty($builder);
        $builder = apply_filters( 'tb_data_before_save', $builder, $post_id );
        $builder=self::json_remove_unicode($builder);
        $isRevision=wp_is_post_revision( $post_id );
        $mid=false;
        global $wpdb;
        $meta_id = $wpdb->get_row( sprintf("SELECT `meta_id` FROM $wpdb->postmeta WHERE `post_id` = %d AND `meta_key` = '%s' LIMIT 1", $post_id,self::META_KEY ));
        try {
            if($transaction===true){
                $wpdb->query('START TRANSACTION');
            }
            if($isRevision || $static_text===false || self::save_builder_text_only($post_id, $builder)){
                $isUpdate=!empty($meta_id) && !empty($meta_id->meta_id);
                if($isNotEmpty===true){
                    if($isUpdate===true){
                        $meta_id= (int)$meta_id->meta_id;
                        if ( $fire_meta_hooks ) {
                            //fires wp hooks
                            do_action( 'update_post_meta', $meta_id, $post_id, self::META_KEY, $builder );
                            do_action( 'update_postmeta', $meta_id, $post_id, self::META_KEY, $builder );
                        }
                        $result = $wpdb->update(
                            $wpdb->postmeta,
                            array(
                            'meta_value' =>$builder
                            ),
                            array(
                            'meta_id' => $meta_id
                            ),
                            array('%s'),
                            array('%d')
                        );
                        $mid = $result===false?false:$meta_id;
                    }
                    else{
                        if(!empty($meta_id) && isset($meta_id->meta_id)){//wp bug, if db has gone can be 0
                            $wpdb->query( sprintf( "DELETE FROM $wpdb->postmeta WHERE `post_id` = %d AND `meta_key` = '%s'", $post_id,self::META_KEY ));
                        }
                        if ( $fire_meta_hooks ) {
                            //fires wp hooks
                            do_action( 'add_post_meta', $post_id, self::META_KEY, $builder );
                        }
                        $result = $wpdb->insert(
                            $wpdb->postmeta,
                            array(
                                'post_id'      => $post_id,
                                'meta_key'   =>  self::META_KEY,
                                'meta_value' =>$builder
                            ),
                            array('%d','%s','%s')
                        );
                        $mid = $result!==false?$wpdb->insert_id:false;
                    }
                }
                else{
                    //Don't use delete_post_meta will remove revision parent builder data
                    $deleted=delete_metadata( 'post', $post_id,self::META_KEY,'',false);//if post meta doesn't exist return false it's a bug,but should return 0 to detect if a query is successes or fail
                    $mid=$deleted===false && $isUpdate===true?false:-1;
                }
                if($mid!==false){
                    if($isRevision===false){
                        //Remove the old data format,Don't use delete_post_meta will remove revision parent builder data
                        delete_metadata( 'post', $post_id,self::LEGACY_META_KEY,'',false);
                        update_meta_cache('post',$post_id);
                        wp_cache_delete( $post_id, 'posts' );
                        wp_cache_delete( $post_id, 'post_meta' );
                        clean_post_cache( $post_id );
                        TFCache::remove_cache($post_id);
                        themify_clear_menu_cache();
                        TFCache::clear_3rd_plugins_cache($post_id);
                    }
                    if($transaction===true){
                        $wpdb->query('COMMIT');
                    }
                    if ( $mid !== -1 && $fire_meta_hooks ) {//fires wp hooks
                        if ( $isUpdate === true ) {
                            do_action( 'updated_post_meta', $meta_id, $post_id, self::META_KEY, $builder );
                            do_action( 'update_postmeta', $meta_id, $post_id, self::META_KEY, $builder );
                        } else {
                            do_action( 'added_post_meta', $mid, $post_id, self::META_KEY, $builder );
                        }
                    }
                    if ( $isRevision === false && $transaction === true && $fire_meta_hooks ) {
                        // update the post modified date time, to indicate the post has been modified
                        self::update_post(array('ID'=>$post_id,'post_modified'=>current_time('mysql'),'post_modified_gmt'=>current_time('mysql', 1)));
                    }
                }
                else{
                    throw new ErrorException(__('Error on buuilder saving','themify'));
                }
            }
        }
        catch(Throwable $e){
            $mid=false;
            if($transaction===true){
                $wpdb->query('ROLLBACK');
            }
        }
        return array('mid'=>$mid,'builder_data'=>$builder);
    }
    
    private static function update_post(array $data):bool{
        ob_start();//some plugins output or calls the_content, which break the html
        try {
            // WordPress expects slashed array input and unslashes it before storage.
            $res=wp_update_post(wp_slash($data),true);
            return !is_wp_error($res);
        } finally {
            ob_end_clean();
        }
    }

}
ThemifyBuilder_Data_Manager::init();