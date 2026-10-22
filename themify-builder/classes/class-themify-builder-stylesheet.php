<?php

final class Themify_Builder_Stylesheet {

    public static $generateStyles = array();
    private static $isLoaded = array();

    /**
     * Constructor
     * 
     * @access public
     * @param object Themify_Builder $builder 
     */
    public static function init() {
        add_action('wp_ajax_tb_slider_live_styling', array(__CLASS__, 'slider_live_styling'), 10);
        add_action('wp_ajax_nopriv_tb_generate_on_fly', array(__CLASS__, 'save_builder_css'), 10);
        add_action('wp_ajax_tb_generate_on_fly', array(__CLASS__, 'save_builder_css'), 10);
        add_action('wp_ajax_themify_regenerate_css_files_ajax', array(__CLASS__, 'regenerate_css_files_ajax'));
        if (defined('THEMIFY_BUILDER_REGENERATE_CSS') && THEMIFY_BUILDER_REGENERATE_CSS !== false && current_user_can('manage_options')) {
            add_action('admin_head', array(__CLASS__, 'auto_regenerate_css'));
        }
        if (!is_admin()) {
            add_action('tf_load_styles', array(__CLASS__, 'load_styles'), 9); //10 is customizer
        }
    }

    /**
     * Checks if the builder stylesheet exists and enqueues it.
     * 
     * @since 2.2.5
     * 
     * @return bool True if enqueue was successful, false otherwise.
     */
    public static function enqueue_stylesheet(bool $return = false, ?int $post_id = null) {
        $isActive = Themify_Builder::$frontedit_active === true || Themify_Builder_Model::is_front_builder_activate();
        if (($isActive === false && isset(self::$isLoaded[$post_id])) || themify_is_rest()) {
            return false;
        }
        $stylesheet_path = self::get_stylesheet('basedir', $post_id);
        if (!self::is_readable_and_not_empty($stylesheet_path['url'])) {
            if (!is_admin() && !isset(self::$generateStyles[$post_id]) && !Themify_Filesystem::is_file(self::getTmpPath($stylesheet_path['url']))) {

                self::$generateStyles[$post_id] = true;
                $post_data = ThemifyBuilder_Data_Manager::get_data($post_id);
                if (!empty($post_data)) {
                    static $strucutre = null;
                    if ($strucutre === null) {
                        $strucutre = true;
                        Themify_Builder_Component_Module::load_modules();
                        themify_enque_script('tb_builder_js_style', THEMIFY_URI . '/js/generate-style.js', THEMIFY_VERSION, array('themify-main-script'));

                        add_filter('themify_google_fonts_full_list', '__return_true');
                        //backward
                        $styles = [];
                        $modules=Themify_Builder_Component_Module::load_modules();
                        foreach ($modules as $id => $c) {
                            if (is_object($c)) {
                                $styles[$id] = $c->get_form_settings();
                            }
                        }
                        unset($modules);
                        $jsonFiles = Themify_Builder_Component_Module::get_styles_json();
                        wp_localize_script('tb_builder_js_style', 'ThemifyBuilderStyle', array(
                            'builder_url' => THEMIFY_BUILDER_URI,
                            'style_json' => $jsonFiles,
                            'styles' => $styles,
                            'gutters' => Themify_Builder_Model::get_gutters(),
                            'points' => themify_get_breakpoints(),
                            'nonce' => wp_create_nonce('tf_nonce'),
                            'ajaxurl' => admin_url('admin-ajax.php'),
                            'google' => themify_get_google_web_fonts_list(),
                            'var_fonts' => array_keys( themify_get_variable_fonts_list() ),
                            'cf' => Themify_Custom_Fonts::get_list(),
                            'cf_api_url' => Themify_Custom_Fonts::$api_url
                        ));
                        remove_filter('themify_google_fonts_full_list', '__return_true');
                        foreach ($jsonFiles as $f) {
                            Themify_Enqueue_Assets::addPreLoadMedia($f, 'prefetch', 'json');
                        }
                        $styles = $jsonFiles = null;
                    }
                    $js_data = array('data' => $post_data);
                    $gs = Themify_Global_Styles::used_global_styles($post_id);
                    if (!empty($gs)) {
                        $js_data['gs'] = $gs;
                    }
                    $custom_css = get_post_meta($post_id, 'tbp_custom_css', true);
                    if (!empty($custom_css)) {
                        $js_data['custom_css'] = $custom_css;
                    }
                    wp_localize_script('tb_builder_js_style', 'themify_builder_data_' . $post_id, $js_data);
                    $gs = $post_data = $custom_css = null;
                    TFCache::$stopCache = true;
                    Themify_Builder::get_builder_stylesheet('', true);
                }
            }
        } 
        elseif (!is_admin() || themify_is_ajax()) {
            $handler = pathinfo($stylesheet_path['url']);
            $handlerId = $handler['filename'];
            $version = filemtime($stylesheet_path['url']);
            $url = self::get_stylesheet('baseurl', $post_id);
            $url = themify_https_esc($url['url']);
            self::$isLoaded[$post_id] = array(
                'handler' => $handlerId,
                'url' => $url,
                'v' => $version
            );
            if ($return === true) {
                return self::$isLoaded[$post_id];
            } else {
                $fonts = self::getFonts($post_id);
                if (!empty($fonts)) {
                    Themify_Enqueue_Assets::addGoogleFont($fonts);
                }
                // custom fonts
                $custom_fonts = Themify_Custom_Fonts::load_fonts($post_id);
                if (!empty($custom_fonts)) {
                    echo '<style id="', $handlerId, '-cffonts">', $custom_fonts, '</style>', PHP_EOL;
                }
                unset($custom_fonts, $fonts);
                if ( ( $isActive === true && Themify_Builder::$is_loop === true && $post_id != Themify_Builder::$builder_active_id ) || self::is_infinite_scroll($post_id) ) {
                    echo '<link class="themify-builder-generated-css" id="', $handlerId, '" rel="stylesheet" href="', $url, '?ver=', $version, '" type="text/css">';
                }
            }
            return true;
        }
        return false;
    }

    /* single post infinite scroll */
    private static function is_infinite_scroll( int $post_id ) : bool {
        return isset( $_GET['tf-scroll'] ) && $post_id === get_queried_object_id();
    }

    public static function load_styles() {
        foreach (self::$isLoaded as $post_id => $v) {
            if (Themify_Builder::$builder_active_id === $post_id && Themify_Builder_Model::is_front_builder_activate()) {
                continue;
            }
            \themify_enque_style($v['handler'], $v['url'], null, $v['v']);
        }
        self::$isLoaded = array();
    }

    /**
     * This function check the CSS generated files version and if
     * it requires to update or not
     */
    public static function auto_regenerate_css() {
        if (get_option('tb_css_version', false) !== THEMIFY_VERSION && Themify_Filesystem::is_dir(self::get_stylesheet_dir()) && 'finished' === self::regenerate_css_files()) {
            update_option('tb_css_version', THEMIFY_VERSION, false);
        }
    }

    /**
     * Generate css file on the fly, if builder doesn't have style created an empty file,
     * which will help to detect there is no need to create css file.
     * @return void
     */
    public static function save_builder_css(bool $echo = false) {
        check_ajax_referer('tf_nonce', 'nonce');
        if (empty($_POST['bid'])) {
            wp_send_json_error();
        }
        $id = (int) $_POST['bid'];
        $can_edit = current_user_can('edit_post', $id);
        $stylesheet_path = self::get_stylesheet('basedir', $id)['url'];

        if (!$can_edit) {
            if (!self::can_generate_on_the_fly($id)) {
                wp_send_json_error();
            }
            // Missing-file generation (regenerate / deleted / not found) is allowed.
            // Existing stylesheets cannot be overwritten without edit_post.
            if (self::is_readable_and_not_empty($stylesheet_path)) {
                wp_send_json(array('success' => 1));
            }
        }
        if (!empty($_FILES['css'])) {
            $data = file_get_contents($_FILES['css']['tmp_name']);
        } 
        elseif (isset($_POST['css'])) {//don`t use empty
            if (isset($_POST['mode']) && $_POST['mode'] === 'gzip') {
                if (!function_exists('gzdecode')) {
                    wp_send_json_error(__('gzdecode is disabled', 'themify'));
                }
                $data = function_exists( 'themify_safe_gzbase64_decode' ) ? themify_safe_gzbase64_decode( $_POST['css'] ) : @gzdecode( base64_decode( $_POST['css'] ) );
                if ( $data === false ) {
                    wp_send_json_error( __( 'Invalid CSS data.', 'themify' ) );
                }
            } 
            else {
                $data = !empty($_POST['css']) ? stripslashes_deep($_POST['css']) : array();
            }
        }
        if (isset($data)) {
            if (is_string($data)) {
                $data = json_decode($data, true);
            } elseif (!is_array($data)) {
                $data = array();
            }
            if ($can_edit) {
                $custom_css = !empty($_POST['custom_css']) ? themify_sanitize_builder_custom_css( stripcslashes( $_POST['custom_css'] ) ) : '';
            } else {
                $data = self::sanitize_on_the_fly_css($data);
                $custom_css = get_post_meta($id, 'tbp_custom_css', true);
                $custom_css = $custom_css !== '' && $custom_css !== false ? themify_sanitize_inline_css( themify_sanitize_builder_custom_css( $custom_css ) ) : '';
            }
            $res = self::write_stylesheet($id, $data, $custom_css, $can_edit);
            $tmpFile=self::getTmpPath($stylesheet_path);
            if (!empty($res['css_file'])) {
                Themify_Filesystem::delete($tmpFile, 'f');
            }
            elseif (!Themify_Filesystem::is_file($stylesheet_path)) {
                Themify_Filesystem::put_contents($tmpFile, 'done');
            }
            if (!empty($_POST['images']) && is_user_logged_in()) {
                $images = json_decode(stripslashes_deep($_POST['images']), true);
                if (!empty($images) && is_array($images)) {
                    foreach ($images as $img) {
                        $ext=strtolower(strtok(pathinfo($img,PATHINFO_EXTENSION ),'?'));
                        if($ext==='png' || $ext==='jpg' || $ext==='jpeg' || $ext==='webp' || $ext==='gif' ||$ext==='bmp' ){
                            try {
                                themify_get_image_size($img);
                                // Use generateWebp so Performance > WebP toggle is respected
                                themify_generateWebp($img);
                            } catch (Throwable $e) {
                                // Skip bad/oversized images — do not block CSS save
                            }
                        }
                    }
                }
                unset($images);
            }
            wp_send_json($echo === true ? $res : array('success' => 1));
        }
        wp_send_json_error();
    }

    /* Return tmp path of original file */

    private static function getTmpPath(string $path): string {
        return str_replace('.css', '-tmp.css', $path);
    }

    private static function can_generate_on_the_fly(int $id): bool {
        $post = get_post($id);
        if (!$post) {
            return false;
        }
        $post_type_obj = get_post_type_object($post->post_type);
        return $post->post_status === 'publish'
            && !post_password_required($post)
            && $post_type_obj
            && !empty($post_type_obj->public);
    }

    private static function is_builder_css_selector(string $selector): bool {
        $selector = trim($selector);
        // > is the child combinator (e.g. .tb_x>.row_inner). < stays blocked so a selector cannot open an HTML tag.
        if ($selector === '' || preg_match('/[{};\\\\<]|url\s*\(|expression\s*\(|javascript\s*:|@import|@charset|@namespace/i', $selector)) {
            return false;
        }
        if ($selector[0] === '@') {
            return (bool) preg_match('/^@(-webkit-|-moz-)?(media|supports|container|layer|keyframes)\b/i', $selector);
        }
        // Row overlay also targets the lax wrapper: :is(.tf_lax, .tf_lax_done). Other :is/:where/:has stay blocked.
        $functional = preg_replace('/:is\(\s*\.tf_lax\s*,\s*\.tf_lax_done\s*\)/i', '', $selector);
        if (!is_string($functional) || preg_match('/:(?:is|where|has|matches|-webkit-any)\s*\(/i', $functional)) {
            return false;
        }
        foreach (self::split_selector_list($selector) as $part) {
            if (!preg_match('/(?:^|[^a-zA-Z0-9_-])(?:\.themify_builder(?:[_-][a-zA-Z0-9_-]+)?|\.tb_[a-zA-Z0-9_-]+|#themify_builder(?:[_-][a-zA-Z0-9_-]+)?)/', $part)) {
                return false;
            }
        }
        return true;
    }

    private static function split_selector_list(string $selector): array {
        $parts = array();
        $buf = '';
        $depth = 0;
        $quote = '';
        $len = strlen($selector);
        for ($i = 0; $i < $len; $i++) {
            $ch = $selector[$i];
            if ($quote !== '') {
                $buf .= $ch;
                if ($ch === '\\' && $i + 1 < $len) {
                    $buf .= $selector[++$i];
                    continue;
                }
                if ($ch === $quote) {
                    $quote = '';
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $buf .= $ch;
                continue;
            }
            if ($ch === '(' || $ch === '[') {
                $depth++;
                $buf .= $ch;
                continue;
            }
            if ($ch === ')' || $ch === ']') {
                if ($depth > 0) {
                    $depth--;
                }
                $buf .= $ch;
                continue;
            }
            if ($ch === ',' && $depth === 0) {
                $part = trim($buf);
                if ($part === '') {
                    return array();
                }
                $parts[] = $part;
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        $part = trim($buf);
        if ($part === '') {
            return array();
        }
        $parts[] = $part;
        return $parts;
    }

    private static function sanitize_on_the_fly_rules(array $rules): array {
        $out = array();
        foreach ($rules as $selector => $arr) {
            if (!self::is_builder_css_selector((string) $selector)) {
                continue;
            }
            if (!is_array($arr)) {
                $arr = array((string) $arr);
            }
            $decls = array();
            foreach ($arr as $decl) {
                $decl = themify_sanitize_inline_css((string) $decl);
                if ($decl !== '') {
                    $decls[] = $decl;
                }
            }
            if ($decls) {
                $out[$selector] = $decls;
            }
        }
        return $out;
    }

    private static function sanitize_on_the_fly_css($data): array {
        if (!is_array($data)) {
            return array();
        }
        $bps = array_merge(array('desktop'), array_keys(themify_get_breakpoints()));
        $out = array();
        if (!empty($data['gs']) && is_array($data['gs'])) {
            $gs = array();
            if (isset($data['gs']['used'])) {
                $gs['used'] = sanitize_text_field((string) $data['gs']['used']);
            }
            foreach ($bps as $bp) {
                if (!empty($data['gs'][$bp]) && is_array($data['gs'][$bp])) {
                    $gs[$bp] = self::sanitize_on_the_fly_rules($data['gs'][$bp]);
                }
            }
            $out['gs'] = $gs;
        }
        foreach ($bps as $bp) {
            if (!empty($data[$bp]) && is_array($data[$bp])) {
                $out[$bp] = self::sanitize_on_the_fly_rules($data[$bp]);
            }
        }
        foreach (array('fonts', 'cf_fonts') as $k) {
            if (!empty($data[$k]) && is_array($data[$k])) {
                $fonts = themify_sanitize_builder_font_map($data[$k]);
                if ($fonts) {
                    $out[$k] = $fonts;
                }
            }
        }
        return $out;
    }

    /**
     * Regenerate CSS files Ajax
     *
     */
    public static function regenerate_css_files_ajax() {
        check_ajax_referer('tf_nonce', 'nonce');
        $type = !empty($_POST['all']) && is_multisite() ? 'all' : '';
        $result = self::regenerate_css_files($type);
        if ($result === 'finished') {
            Themify_Enqueue_Assets::clearConcateCss($type);
            wp_send_json_success();
        } else {
            wp_send_json_error($result);
        }
    }

    /**
     * Find for old URLs in generated CSS files and regenerates them base on new URLs
     *
     */
    public static function regenerate_css_files(string $type = ''): string {
        if (current_user_can('manage_options')) {
            $path = self::get_stylesheet_dir();
            $error = true;
            if ($type === 'all' && is_multisite()) {
                $generatedDir = '/themify-css/';
                $path = dirname($path, 2);
                if (strpos($path, '/blogs.dir/') !== false) {
                    $path = dirname($path);
                    $generatedDir = '/files' . $generatedDir;
                }
                $path = rtrim($path, '/') . '/';
                if (Themify_Filesystem::is_dir($path) && ($handle = opendir($path))) {
                    $error = false;
                    set_time_limit(0);
                    while (false !== ($f = readdir($handle))) {
                        if ($f !== '.' && $f !== '..') {
                            $f = $path . $f . $generatedDir;
                            if (Themify_Filesystem::is_dir($f) && !Themify_Filesystem::delete($f)) {
                                $error = true;
                                break;
                            }
                        }
                    }
                    closedir($handle);
                }
            } else {
                $error = Themify_Filesystem::is_dir($path) && !Themify_Filesystem::delete($path);
            }

            return $error ? __('Something goes wrong. Please check the if the upload folder is writtable.') : 'finished';
        }
        return '';
    }

    /**
     * Find for old URLs in generated CSS files and delete them
     *
     */
    public static function remove_css_files(?int $post_id) {
        $css_file = self::get_stylesheet('basedir', $post_id)['url'];
        Themify_Filesystem::delete($css_file, 'f');
        Themify_Filesystem::delete(self::getTmpPath($css_file), 'f');
    }

    /**
     * Write stylesheet file.
     * 
     * @since 2.2.5
     * 
     * @return array
     */
    public static function write_stylesheet($style_id, $data, string $custom_css = '', bool $overwrite = true):array {
        // Information about how writing went.

        $results = array();
        $css = '';
        if (!empty($data)) {
            $breakpoints = themify_get_breakpoints();
            $fonts = array('fonts' => array(), 'cf_fonts' => array());
            $breakpoints = array('desktop' => '') + $breakpoints;
            if (!empty($data['gs'])) {
                $css .= '/*Builder GLOBAL CSS START*/' . PHP_EOL;
                if (!empty($data['gs']['used'])) {
                    $css .= '/*GS: ' . $data['gs']['used'] . '*/' . PHP_EOL;
                    unset($data['gs']['used']);
                }
                foreach ($breakpoints as $b => $bpoint) {
                    if (!empty($data['gs'][$b])) {
                        $styles = '';
                        foreach ($data['gs'][$b] as $selector => $arr) {
                            $styles .= $selector . '{' . implode('', $arr) . '}';
                            if ($selector[0] === '@') {
                                $styles .= '}';
                            }
                            $styles .= PHP_EOL;
                        }
                        if ($b !== 'desktop') {
                            $max = is_array($bpoint) ? $bpoint[1] : $bpoint;
                            $styles = PHP_EOL . sprintf('@media(max-width:%spx){', $max) . PHP_EOL . $styles . '}';
                        }
                        $css .= $styles;
                    }
                }
                unset($data['gs']);
                $css .= '/*Builder GLOBAL CSS END*/' . PHP_EOL;
            }
            foreach ($breakpoints as $b => $bpoint) {
                if (!empty($data[$b])) {
                    $styles = '';
                    foreach ($data[$b] as $selector => $arr) {
                        $styles .= $selector . '{' . implode('', $arr) . '}';
                        if ($selector[0] === '@') {
                            $styles .= '}';
                        }
                        $styles .= PHP_EOL;
                    }
                    if ($b !== 'desktop') {
                        $max = is_array($bpoint) ? $bpoint[1] : $bpoint;
                        $styles = PHP_EOL . sprintf('@media(max-width:%spx){', $max) . PHP_EOL . $styles . '}';
                    }
                    $css .= $styles;
                    unset($data[$b]);
                }
            }
            foreach (array_keys($fonts) as $ftype) {
                if (!empty($data[$ftype]) && is_array($data[$ftype])) {
                    foreach (themify_sanitize_builder_font_map($data[$ftype]) as $f => $w) {
                        $v = 'fonts' === $ftype ? str_replace(' ', '+', $f) : $f;
                        if (!empty($w)) {
                            $v .= ':' . implode(',', $w);
                        }
                        $fonts[$ftype][] = $v;
                    }
                }
            }
            if (!empty($data['bg']) && is_user_logged_in()) {
                $created = array();
                foreach ($data['bg'] as $bg) {
                    if (!isset($created[$bg])) {
                        $created[$bg] = true;
                        themify_generateWebp($bg);
                    }
                }
                $created = null;
            }
        }
        $data = null;
        $css_file = self::get_stylesheet('basedir', $style_id)['url'];
        if ($overwrite === true) {
            self::remove_css_files($style_id);
        } elseif (self::is_readable_and_not_empty($css_file)) {
            $tmp = self::get_stylesheet('baseurl', $style_id);
            return array(
                'css_file' => $tmp['url'],
                'write' => true
            );
        }
        if (!empty($custom_css)) {
            $css .= '/*Builder Custom CSS START*/' . PHP_EOL . $custom_css . PHP_EOL . '/*Builder Custom CSS END*/';
        }
        unset($custom_css);
        if (!empty($css)) {
            $css = apply_filters('themify_builder_stylesheet_css', $css, $style_id, $css_file);
            $css = '/* Generated from ' . get_post_type($style_id) . ': ' . get_post_field('post_name', $style_id) . " */\r\n" . $css;
            $write = Themify_Filesystem::put_contents($css_file, $css);
            unset($css_file, $css);
            if ($write) {
                // Add information about writing.
                $tmp = self::get_stylesheet('baseurl', $style_id);
                $results['css_file'] = $tmp['url'];
                $results['write'] = $write;
                unset($tmp);
                // Save Fonts
                if (!empty($fonts)) {
                    foreach (array_keys($fonts) as $ftype) {
                        $option_key = 'fonts' === $ftype ? 'themify_builder_google_fonts' : 'themify_builder_cf_fonts';
                        $builder_fonts = get_option($option_key);
                        if (!empty($fonts[$ftype])) {
                            $fonts[$ftype] = implode('|', $fonts[$ftype]);
                            if (!is_array($builder_fonts)) {
                                $builder_fonts = array();
                            }
                            if (isset($builder_fonts[$style_id])) {
                                $builder_fonts[$style_id] = $fonts[$ftype];
                                $entry_fonts = $builder_fonts;
                            } else {
                                $entry_fonts = array($style_id => $fonts[$ftype]) + $builder_fonts;
                            }
                            update_option($option_key, $entry_fonts, false);
                        } 
                        elseif (isset($builder_fonts[$style_id])) {
                            unset($builder_fonts[$style_id]);
                            update_option($option_key, $builder_fonts, false);
                        }
                    }
                }
            } else {
                $results['write'] = esc_html__('Styles can`t be written.Please check permission of uploading folder', 'themify');
            }
        } else {
            // Add information about writing.
            $results['write'] = esc_html__('Nothing written. Empty CSS.', 'themify');
        }
        return $results;
    }

    public static function get_stylesheet_dir(string $mode = 'basedir'):string {
        return \themify_upload_dir($mode) . '/themify-css';
    }

    /**
     * Return the URL or the directory path for a template, template part or content builder styling stylesheet.
     * 
     * @since 2.2.5
     *
     * @param string $mode Whether to return the directory or the URL. Can be 'basedir' or 'baseurl' correspondingly. 
     * @param int $single ID of layout, layour part or entry that we're working with.
     *
     * @return string
     */
    private static function get_stylesheet(string $mode = 'basedir', ?int $id = null):array {
        if ($id === null) {
            $id = Themify_Builder_Model::get_ID();
        }
        $path = self::get_stylesheet_dir($mode);
        if ('basedir' === $mode && !Themify_Filesystem::is_dir($path)) {
            wp_mkdir_p($path);
        }

        /**
         * Filters the return URL or directory path including the file name.
         *
         * @param string $stylesheet Path or URL for the global styling stylesheet.
         * @param string $mode What was being retrieved, 'basedir' or 'baseurl'.
         * @param int $id ID of the template, template part or content builder that we're fetching.
         *
         */
        return array('id' => $id, 'url' => apply_filters('themify_builder_get_stylesheet', "$path/themify-builder-$id-generated.css", $mode, $id));
    }

    /**
     * Enqueues Google Fonts
     * 
     * @since 2.2.6
     */
    public static function getFonts(?int $post_id = null):array {
        if (!defined('THEMIFY_GOOGLE_FONTS') || THEMIFY_GOOGLE_FONTS !== false) {
            $entry_google_fonts = get_option('themify_builder_google_fonts');
            if (!empty($entry_google_fonts) && is_array($entry_google_fonts)) {
                $gsFonts = Themify_Global_Styles::used_global_styles($post_id);
                $gsFonts[] = array('id' => $post_id ? $post_id : Themify_Builder_Model::get_ID());
                $str = '';
                foreach ($gsFonts as $gs) {
                    if (isset($entry_google_fonts[$gs['id']])) {
                        $str .= '|' . $entry_google_fonts[$gs['id']];
                    }
                }
                return explode('|', $str);
            }
        }
        return array();
    }

    /**
     * Checks whether a file exists, can be loaded and is not empty.
     * 
     * @since 2.2.5
     * 
     * @param string $file_path Path in server to the file to check.
     * 
     * @return bool
     */
    private static function is_readable_and_not_empty(string $file_path = ''):bool {
        return empty($file_path) ? false : is_readable($file_path) && 0 !== filesize($file_path);
    }

    public static function slider_live_styling():void {
        check_ajax_referer('tf_nonce', 'nonce');
        $bg_slider_data = json_decode(stripslashes($_POST['tb_background_slider_data']), true);
        $row_or_col = array(
            'styling' => array(
                'background_slider' => urldecode($bg_slider_data['shortcode']),
                'background_type' => 'slider',
                'background_slider_mode' => $bg_slider_data['mode'],
                'background_slider_speed' => $bg_slider_data['speed'],
                'background_slider_size' => $bg_slider_data['size'],
            )
        );
        Themify_Builder_Component_Row::do_slider_background($row_or_col, $bg_slider_data['type']);
        wp_die();
    }

    /**
     * Converts color in hexadecimal format to RGB format.
     *
     * @since 1.9.6
     *
     * @param string $hex Color in hexadecimal format.
     * @return string Color in RGB components separated by comma.
     */
    private static function hex2rgb(string $hex):string {
        $hex = str_replace('#', '', $hex);

        if (strlen($hex) === 3) {
            $r = substr($hex, 0, 1);
            $g = substr($hex, 1, 1);
            $b = substr($hex, 2, 1);
            $r = hexdec($r . $r);
            $g = hexdec($g . $g);
            $b = hexdec($b . $b);
        } else {
            $r = hexdec(substr($hex, 0, 2));
            $g = hexdec(substr($hex, 2, 2));
            $b = hexdec(substr($hex, 4, 2));
        }
        return implode(',', array($r, $g, $b));
    }

    /**
     * Get RGBA color format from hex color
     *
     * @return string
     */
    public static function get_rgba_color(string $color):string {
        if (strpos($color, 'rgba') !== false || strpos($color, 'var(--') === 0) {
            return $color;
        }
        if (strpos($color, '--') === 0) {
            return 'var(' . $color . ')';
        }
        $color = explode('_', $color);
        $opacity = isset($color[1]) && $color[1] !== '' ? $color[1] : '1';
        if ($opacity >= 0 && $opacity !== '1' && $opacity !== '1.00' && $opacity !== '0.99') {
            return 'rgba(' . self::hex2rgb($color[0]) . ', ' . $opacity . ')';
        }
        return $color[0] !== '' ? ('#' . str_replace('#', '', $color[0])) : '';
    }
}
