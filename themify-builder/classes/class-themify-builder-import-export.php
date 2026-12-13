<?php

/**
 * This file provide a class for Builder Import Export.
 *
 * a class to perform builder import/export operation
 * 
 *
 * @package    Themify_Builder
 * @subpackage Themify_Builder/classes
 */

/**
 * The Builder Import Export class.
 *
 * This is used to provide a hook and ajax action to perform Import Export for Builder.
 *
 *
 * @package    Themify_Builder
 * @subpackage Themify_Builder/classes
 * @author     Themify
 */
final class Themify_Builder_Import_Export {

    /**
     * Class constructor.
     * 
     * @access public
     */
    public static function init() {
        if (defined('DOING_AJAX')) {
            add_action('wp_ajax_builder_import_submit', array(__CLASS__, 'builder_import_submit_ajaxify'), 10);
            add_action('wp_ajax_builder_import', array(__CLASS__, 'builder_import_ajaxify'), 10);
            add_action('wp_ajax_builder_prepare_export', array(__CLASS__, 'builder_export_ajaxify'), 10);
        }
    }

    /**
     * Prepare Builder data for export
     *
     * @access public
     */
    public static function prepare_builder_data($builder_data) {
        if (!empty($builder_data) && is_array($builder_data)) {
            foreach ($builder_data as &$row) {
                if (isset($row['styling']) && !empty($row['styling']['background_slider'])) {
                    $row['styling']['background_slider'] = self::replace_with_image_path($row['styling']['background_slider']);
                }
                if (!empty($row['cols'])) {
                    foreach ($row['cols'] as &$col) {
                        if (isset($col['styling']) && !empty($col['styling']['background_slider'])) {
                            $col['styling']['background_slider'] = self::replace_with_image_path($col['styling']['background_slider']);
                        }
                        if (!empty($col['modules'])) {
                            foreach ($col['modules'] as &$mod) {
                                if (isset($mod['mod_name']) && $mod['mod_name'] === 'gallery' && !empty($mod['mod_settings']['shortcode_gallery'])) {
                                    $mod['mod_settings']['shortcode_gallery'] = self::replace_with_image_path($mod['mod_settings']['shortcode_gallery']);
                                }
                                // Check for Sub-rows
                                if (!empty($mod['cols'])) {
                                    foreach ($mod['cols'] as &$sub_col) {
                                        if (isset($sub_col['styling']) && !empty($sub_col['styling']['background_slider'])) {
                                            $sub_col['styling']['background_slider'] = self::replace_with_image_path($sub_col['styling']['background_slider']);
                                        }
                                        if (!empty($sub_col['modules'])) {
                                            foreach ($sub_col['modules'] as &$sub_module) {
                                                if (isset($sub_module['mod_name']) && $sub_module['mod_name'] === 'gallery' && !empty($sub_module['mod_settings']['shortcode_gallery'])) {
                                                    $sub_module['mod_settings']['shortcode_gallery'] = self::replace_with_image_path($sub_module['mod_settings']['shortcode_gallery']);
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
        return $builder_data;
    }

    /**
     * Perform export file.
     * 
     * @access public
     */
    public static function builder_export_ajaxify() {
        check_ajax_referer('tf_nonce', 'nonce');
        if (!empty($_POST['data']) &&  current_user_can( 'edit_posts' ) ) {
            $shortcodes = json_decode(stripslashes_deep($_POST['data']), true);
            $res = array();
            foreach ($shortcodes as $k => $sh) {
                $res[$k] = self::replace_with_image_path($sh);
            }
            wp_send_json($res);
        }
        wp_die();
    }

    /**
     * Native layout export data, matching the editor exporter file format:
     * builder_data_export.txt => {builder_data, custom_css, custom_js, used_sv}
     * builder_gs_data_export.txt => {slug: {title, type, data}}
     *
     * Options: include_code (bool, default true). Custom JS is only exported
     * when the current user may manage it for this post.
     * full_gs (bool, default true): editor format (stored Builder data); false
     * gives styling-only Global Styles (Builder Pro format).
     * strict_gs (bool, default false): return WP_Error when a referenced Global
     * Style is missing or inaccessible; otherwise it is skipped and listed in gs_missing.
     *
     * @return array|WP_Error {data: array, gs: array, code_excluded: string[], gs_missing?: string[]}
     */
    public static function export_data(int $post_id, array $options = array()) {
        $post = get_post($post_id);
        if (!$post || !current_user_can('edit_post', $post_id)) {
            return new WP_Error('permission_denied', __('You are not allowed to export this layout.', 'themify'));
        }
        $builder = ThemifyBuilder_Data_Manager::get_data($post_id, false, true);
        if (!is_array($builder) || (empty($builder) && empty($options['allow_empty']))) {
            return new WP_Error('no_builder_layout', __('This post has no Builder layout.', 'themify'));
        }
        $data = array('builder_data' => self::prepare_builder_data($builder));
        $include_code = !isset($options['include_code']) || $options['include_code'] !== false;
        $excluded = array();
        $css = get_post_meta($post_id, 'tbp_custom_css', true);
        if (is_string($css) && trim($css) !== '') {
            if ($include_code) {
                $data['custom_css'] = $css;
            } else {
                $excluded[] = 'custom_css';
            }
        }
        $js = get_post_meta($post_id, 'tbp_custom_js', true);
        if (is_string($js) && trim($js) !== '') {
            if ($include_code && themify_builder_can_edit_custom_js($post_id)) {
                $data['custom_js'] = $js;
            } else {
                $excluded[] = 'custom_js';
            }
        }
        if (class_exists('TF_SV_Framework', false)) {
            $used_sv = TF_SV_Framework::collect_used_vars($data);
            if (!empty($used_sv)) {
                $data['used_sv'] = $used_sv;
            }
        }
        $gs = $missing = array();
        if (class_exists('Themify_Global_Styles', false)) {
            $slugs = Themify_Global_Styles::referenced_slugs($builder);
            if (!empty($slugs)) {
                $gs = Themify_Global_Styles::export_data($slugs, !isset($options['full_gs']) || $options['full_gs'] !== false);
                $missing = array_values(array_diff($slugs, array_keys($gs)));
                if ($missing && !empty($options['strict_gs'])) {
                    return new WP_Error('missing_global_style', __('A referenced Global Style is missing or inaccessible.', 'themify'), array('slugs' => $missing));
                }
            }
        }
        if ($gs && class_exists('TF_SV_Framework', false)) {
            $used_sv = TF_SV_Framework::collect_used_vars(array($data, $gs));
            if ($used_sv) $data['used_sv'] = $used_sv;
        }
        $result = array('data' => $data, 'gs' => $gs, 'code_excluded' => $excluded);
        if ($missing) {
            $result['gs_missing'] = $missing;
        }
        return $result;
    }

    public static function replace_export(array $builder_data, $post_id) {//deprecated will be removed
        foreach ($builder_data as &$row) {
            if (!empty($row['styling']['background_slider'])) {
                $row['styling']['background_slider'] = self::replace_ids_image_path($row['styling']['background_slider'], $post_id);
            }
            if (!empty($row['cols'])) {
                foreach ($row['cols'] as &$col) {
                    if (!empty($col['styling']['background_slider'])) {
                        $col['styling']['background_slider'] = self::replace_ids_image_path($col['styling']['background_slider'], $post_id);
                    }
                    if (!empty($col['modules'])) {
                        foreach ($col['modules'] as &$mod) {
                            if (isset($mod['mod_name']) && $mod['mod_name'] === 'gallery' && !empty($mod['mod_settings']['shortcode_gallery'])) {
                                $mod['mod_settings']['shortcode_gallery'] = self::replace_ids_image_path($mod['mod_settings']['shortcode_gallery'], $post_id);
                            }
                            // Check for Sub-rows
                            if (!empty($mod['cols'])) {
                                foreach ($mod['cols'] as &$sub_col) {
                                    if (!empty($sub_col['styling']['background_slider'])) {
                                        $sub_col['styling']['background_slider'] = self::replace_ids_image_path($sub_col['styling']['background_slider'], $post_id);
                                    }
                                    if (!empty($sub_col['modules'])) {
                                        foreach ($sub_col['modules'] as &$sub_module) {
                                            if (isset($sub_module['mod_name']) && $sub_module['mod_name'] === 'gallery' && !empty($sub_module['mod_settings']['shortcode_gallery'])) {
                                                $sub_module['mod_settings']['shortcode_gallery'] = self::replace_ids_image_path($sub_module['mod_settings']['shortcode_gallery'], $post_id);
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
        return $builder_data;
    }

    /**
     * Replace shortcode gallery with image path
     * 
     * @access public
     * @param string $shortcode
     * @return string
     */
    private static function replace_with_image_path(string $shortcode):string {
        $resolved = themify_resolve_gallery_shortcode_string($shortcode);
        $images = themify_get_gallery_shortcode($shortcode);
        if (!empty($images)) {
            preg_match('/\[gallery.*ids=.(.*).\]/im', $resolved, $ids);
            $ids = trim($ids[1], '\\');
            $ids = trim($ids, '"');
            $path = array();
            foreach ($images as $img) {
                $path[] = wp_get_attachment_image_url($img->ID, 'full');
            }
            if (!empty($path)) {
                $path = implode(',', $path);
                $shortcode = str_replace('[gallery', '[gallery path="' . $path . '" ', $resolved);
            }
        }
        return $shortcode;
    }

    /**
     * Get attachment ID by URL.
     * 
     * @access public
     * @param string $url 
     * @return string
     */
    private static function get_attachment_id_by_url(string $url) {
        // Split the $url into two parts with the wp-content directory as the separator
        $parsed_url = explode(parse_url(WP_CONTENT_URL, PHP_URL_PATH), $url);
        // Get the host of the current site and the host of the $url, ignoring www
        $this_host = str_ireplace('www.', '', parse_url(home_url(), PHP_URL_HOST));
        $file_host = str_ireplace('www.', '', parse_url($url, PHP_URL_HOST));
        // Return nothing if there aren't any $url parts or if the current host and $url host do not match

        if (empty($parsed_url[1]) || ( $this_host !== $file_host )) {
            return false;
        }
        // Now we're going to quickly search the DB for any attachment GUID with a partial path match
        // Example: /uploads/2013/05/test-image.jpg
        global $wpdb;
        $attachment = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->prefix}posts WHERE post_type='attachment' AND guid RLIKE '%s' LIMIT 1", $parsed_url[1]));
        return $attachment ? $attachment[0] : false;
    }

    /**
     * Replace image path if it doesn't exist and replace with the new ids
     * 
     * @access public
     * @param string $shortcode 
     * @param int $post_id 
     * @return string
     */
    private static function replace_ids_image_path(string $shortcode, $post_id = false) {//deprecated will be removed
        preg_match('/\[gallery.*path.*?=.*?[\'"](.+?)[\'"].*?\]/im', $shortcode, $path);
        if (!empty($path[1])) {
            $path = trim($path[1], '\\');
            $path = trim($path, '"');
            $image_path = explode(',', $path);
            if (!empty($image_path)) {
                $attachment_id = array();
                $wp_upload_dir = themify_upload_dir();
                require_once( ABSPATH . 'wp-admin/includes/image.php' );
                foreach ($image_path as $img) {

                    $img_id = self::get_attachment_id_by_url($img);
                    if (!$img_id) {
                        // extract the file name and extension from the url
                        $file_name = basename($img);

                        // get placeholder file in the upload dir with a unique, sanitized filename
                        $upload = wp_upload_bits($file_name, NULL, '');
                        if ($upload['error']) {
                            continue;
                        }
                        // fetch the remote url and write it to the placeholder file
                        $response = function_exists( 'themify_safe_remote_get_with_ssl_fallback' )
                            ? themify_safe_remote_get_with_ssl_fallback( $img, array( 'timeout' => 10, 'redirection' => 3 ) )
                            : ( new WP_Http )->request( $img, array( 'sslverify' => false ) );

                        // request failed and make sure the fetch was successful
                        if (!$response || is_wp_error($response) || wp_remote_retrieve_response_code($response) != '200') {
                            continue;
                        }

                        $access_type = get_filesystem_method();

                        if ($access_type === 'direct') {
                            $creds = request_filesystem_credentials(site_url() . '/wp-admin/', '', false, false, array());

                            if (!WP_Filesystem($creds)) {
                                continue;
                            }

                            global $wp_filesystem;
                            $wp_filesystem->put_contents($upload['file'], wp_remote_retrieve_body($response));
                        } else {
                            continue;
                        }

                        clearstatcache();
                        $filetype = wp_check_filetype($file_name, null);
                        $attachment = array(
                            'guid' => $wp_upload_dir['url'] . '/' . $file_name,
                            'post_mime_type' => $filetype['type'],
                            'post_title' => preg_replace('/\.[^.]+$/', '', $file_name),
                            'post_content' => '',
                            'post_status' => 'inherit'
                        );

                        $img_id = wp_insert_attachment($attachment, $upload['file'], 369);
                        if ($img_id) {
                            $attach_data = wp_generate_attachment_metadata($img_id, $upload['file']);
                            wp_update_attachment_metadata($img_id, $attach_data);
                        }
                    }
                    if ($img_id) {
                        $attachment_id[] = $img_id;
                    }
                }
            }
            $shortcode = str_replace('path="' . $path . '"', '', $shortcode);
            if (!empty($attachment_id)) {
                $attachment_id = implode(',', $attachment_id);
                preg_match('/\[gallery.*ids.*?=.*?[\'"](.+?)[\'"].*?\]/i', $shortcode, $ids);
                $ids = trim($ids[1], '\\');
                $ids = trim($ids, '"');
                $shortcode = str_replace('ids="' . $ids . '"', 'ids="' . $attachment_id . '"', $shortcode);
            }
        }
        return $shortcode;
    }

    /**
     * Builder Import Lightbox
     */
    public static function builder_import_ajaxify():void {
        check_ajax_referer('tf_nonce', 'nonce');
        if ( ! empty( $_POST['bid'] ) && current_user_can( 'edit_post', $_POST['bid'] ) ) {
            $data = '<div class="tb_import_result">';
            $page = ! empty( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
            $limit = 20;
            $args = array(
                'fields' => 'ids',
                'post_type' => array_keys( Themify_Builder_Model::get_public_post_types() + [ 'page' => 0 ] ),
                'post_status' => 'publish',
                'posts_per_page' => $limit,
                'paged' => $page,
                'ignore_sticky_posts' => true,
                'cache_results' => false,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'lazy_load_term_meta' => false,
                'orderby' => 'none',
                'order' => 'ASC',
                // Scopes exclude_uneditable_password_posts() to this query.
                'tb_import_list' => true,
                'meta_query' => array(
                    array(
                        'key' => ThemifyBuilder_Data_Manager::META_KEY,
                        'value' => '',
                        'compare' => '!='
                    )
                )
            );
            add_filter( 'posts_where', [ __CLASS__, 'posts_where' ], 10, 2 );
            // Apply before LIMIT so found_posts and each page stay in sync.
            add_filter( 'posts_where', [ __CLASS__, 'exclude_uneditable_password_posts' ], 10, 2 );
            $query = new WP_Query( $args );
            // Do not leak import-specific SQL restrictions into subsequent queries.
            remove_filter( 'posts_where', [ __CLASS__, 'posts_where' ], 10 );
            remove_filter( 'posts_where', [ __CLASS__, 'exclude_uneditable_password_posts' ], 10 );
            if ( $query->have_posts() ) {
                $data .= '<ul>';
                while ( $query->have_posts() ) {
                    $query->the_post();
                    // Backstop for per-post capability filters SQL cannot see.
                    $source = get_post();
                    if ( ! $source || ( '' !== $source->post_password && ! current_user_can( 'edit_post', $source->ID ) ) ) {
                        continue;
                    }
                    $post_type_object = get_post_type_object( get_post_type() );
                    $data .= '<li><a href="#" data-id="' . esc_attr( get_the_ID() ) . '">' . esc_html( get_the_title() ) . '<span>' . esc_html( $post_type_object->labels->singular_name ) . '</span></a></li>';
                }
                $data .= '</ul>';
                $data .= '<div class="tb_pagination tf_textc">' . paginate_links( array(
                    'base' => '',
                    'format' => '?',
                    'total' => ceil( $query->found_posts / $limit ),
                    'current' => $page,
                    'prev_next' => false
                ) ) . '</div>';
            }
            $data .= '</div>';

            die($data);
        }
        wp_die();
    }

    /**
     * Search by post title only
     * Used by builder_import_ajaxify()
     */
    public static function posts_where( string $where, WP_Query $query ): string {
        if ( ! $query->get( 'tb_import_list' ) ) {
            return $where;
        }
        $s = isset( $_POST['s'] ) && is_string( $_POST['s'] )
            ? sanitize_text_field( wp_unslash( $_POST['s'] ) ) : '';
        if ( $s !== '' ) {
            global $wpdb;
            $where .= $wpdb->prepare(
                " AND {$wpdb->posts}.post_title LIKE %s",
                '%' . $wpdb->esc_like( $s ) . '%'
            );
        }
        return $where;
    }

    /**
     * Hide password-protected posts the current user cannot edit.
     * Runs inside the import query so pagination counts the visible rows.
     */
    public static function exclude_uneditable_password_posts( string $where, WP_Query $query ): string {
        if ( ! $query->get( 'tb_import_list' ) ) {
            return $where;
        }
        global $wpdb;
        $edit_any = array();
        $edit_own = array();
        foreach ( (array) $query->get( 'post_type' ) as $type ) {
            if ( ! is_string( $type ) || $type === '' ) {
                continue;
            }
            $obj = get_post_type_object( $type );
            if ( ! $obj || empty( $obj->cap ) ) {
                continue;
            }
            // Types without meta mapping grant edit_post as one primitive cap.
            if ( empty( $obj->map_meta_cap ) ) {
                if ( current_user_can( $obj->cap->edit_post ) ) {
                    $edit_any[] = $type;
                }
                continue;
            }
            if ( ! current_user_can( $obj->cap->edit_published_posts ) ) {
                continue;
            }
            if ( current_user_can( $obj->cap->edit_others_posts ) ) {
                $edit_any[] = $type;
            } else {
                $edit_own[] = $type;
            }
        }
        $allowed = "{$wpdb->posts}.post_password = ''";
        if ( $edit_any ) {
            $placeholders = implode( ', ', array_fill( 0, count( $edit_any ), '%s' ) );
            $allowed .= $wpdb->prepare(
                " OR {$wpdb->posts}.post_type IN ({$placeholders})",
                $edit_any
            );
        }
        if ( $edit_own ) {
            $placeholders = implode( ', ', array_fill( 0, count( $edit_own ), '%s' ) );
            $allowed .= $wpdb->prepare(
                " OR ({$wpdb->posts}.post_type IN ({$placeholders}) AND {$wpdb->posts}.post_author = %d)",
                array_merge( $edit_own, array( get_current_user_id() ) )
            );
        }
        return $where . " AND ({$allowed})";
    }

    /**
     * Process import builder
     */
    public static function builder_import_submit_ajaxify() {
        check_ajax_referer('tf_nonce', 'nonce');
        $response = array();
        if ( ! empty( $_POST['data'] ) && ! empty( $_POST['bid'] ) && current_user_can( 'edit_post', $_POST['bid'] ) ) {
            $imports = json_decode(stripslashes($_POST['data']), true);
            if (!empty($imports) && is_array($imports)) {
                $response = self::collect_post_layouts( $imports, (int) $_POST['bid'] );
            }
        }
        wp_send_json($response);
    }

    /**
     * Native "Import From > Page/Post" source data, shared by the editor and authorized integrations.
     * Returns {builder_data, used_gs, custom_css, custom_js, used_sv} for readable published sources.
     */
    public static function collect_post_layouts( array $imports, int $dest_id ): array {
        $response = array();
        if ( ! current_user_can( 'edit_post', $dest_id ) ) {
            return $response;
        }
        $custom_css = '';
        $custom_js = '';
        $can_import_custom_js = themify_builder_can_edit_custom_js( $dest_id );
        $builderData = $used_gs = $code_excluded = array();

        // Only published, publicly selectable posts may be imported. The
        // destination post permission does not authorize reading source posts.
        $allowed_types = array_keys( Themify_Builder_Model::get_public_post_types() + [ 'page' => 0 ] );
        foreach ($imports as $post_id) {
            $post_id = is_scalar( $post_id ) ? absint( $post_id ) : 0;
            $source = $post_id ? get_post( $post_id ) : null;
            if ( $source && 'publish' === $source->post_status
                && in_array( $source->post_type, $allowed_types, true )
                && current_user_can( 'read_post', $post_id )
                && ( '' === $source->post_password || current_user_can( 'edit_post', $post_id ) ) ) {
                // Import must never migrate or rewrite the source post's metadata.
                $data = ThemifyBuilder_Data_Manager::get_data( $post_id, false, true );
                if (!empty($data)) {
                    $builderData[] = $data;
                    // Used GS
                    $used_gs = array_merge($used_gs, Themify_Global_Styles::referenced_slugs($data));
                    $css = get_post_meta($post_id, 'tbp_custom_css', true);
                    if (is_string($css) && trim($css) !== '') $custom_css .= ($custom_css !== '' ? "\n" : '') . $css;
                    // Trusted scripts on published posts are already public.
                    // Untrusted scripts require permission to manage JS on the source too.
                    if ( $can_import_custom_js && ( themify_builder_custom_js_is_trusted( $post_id )
                        || themify_builder_can_edit_custom_js( $post_id ) ) ) {
                        $js = get_post_meta($post_id, 'tbp_custom_js', true);
                        if (is_string($js) && trim($js) !== '') $custom_js .= ($custom_js !== '' ? "\n;\n" : '') . $js;
                    } elseif (trim((string) get_post_meta($post_id, 'tbp_custom_js', true)) !== '') {
                        $code_excluded['custom_js'] = true;
                    }
                }
            }
        }
        if (!empty($builderData)) {
            $result = array();
            foreach ($builderData as $meta) {
                $result = array_merge($result, (array) $meta);
            }
            $response['builder_data'] = $result;
            if ($code_excluded) $response['code_excluded'] = array_keys($code_excluded);
            if (!empty($used_gs)) {
                $response['used_gs'] = array_values(array_unique($used_gs));
            }
            if (!empty($custom_css)) {
                $response['custom_css'] = $custom_css;
            }
            if ( ! empty( $custom_js ) && $can_import_custom_js ) {
                $response['custom_js'] = $custom_js;
            }
            if ( ! empty( $result ) && class_exists( 'TF_SV_Framework', false ) ) {
                $used_sv = TF_SV_Framework::collect_used_vars( $result );
                if ( ! empty( $used_sv ) ) {
                    $response['used_sv'] = $used_sv;
                }
            }
        }
        return $response;
    }

}
