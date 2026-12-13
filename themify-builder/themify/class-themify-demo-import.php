<?php
/**
 * Programmatic skin demo import. The manual AJAX importer remains unchanged.
 * Callers authorize the complete import and persist the plan and checkpoints.
 *
 * @package Themify
 */
defined('ABSPATH') || exit;
require_once __DIR__ . '/themify-import-functions.php';
require_once __DIR__ . '/themify-plugin-catalog.php';

class Themify_Demo_Import extends Themify_Import_Helper {

    const NATIVE_IMPORT_API = 2;
    const DEMO_REWRITE_FINALIZATION_API = 1;
    const MAX_DATA = 8388608;
    const MAX_MEDIA = 67108864;
    const MAX_STEPS = 1000;

    /** Preflight the exact native marker and mapping sets before any erase pass. */
    public static function erase_preflight() {
        if (!current_user_can('delete_pages') || !current_user_can('manage_options') || !current_user_can('edit_theme_options')) {
            return new WP_Error('permission_denied', 'Native demo erase capabilities are required.');
        }
        $terms = get_terms(array('number' => 2001, 'meta_key' => '_' . static::DEMO_KEY, 'meta_value' => 1, 'hide_empty' => false));
        $posts = get_posts(array('post_type' => get_post_types(), 'post_status' => 'any', 'meta_key' => '_' . static::DEMO_KEY, 'meta_value' => 1, 'posts_per_page' => 2001, 'fields' => 'ids'));
        if (is_wp_error($terms) || !is_array($terms) || !is_array($posts)) {
            return new WP_Error('demo_erase_failed', 'Unable to inspect native demo records.');
        }
        $term_ids = array_map(static fn($term) => (int)$term->term_id, $terms);
        $post_ids = array_map('intval', $posts);
        $raw = Themify_Storage::get(static::DEMO_KEY);
        $mapped = empty($raw) ? array() : json_decode($raw, true);
        if (!is_array($mapped)) {
            return new WP_Error('demo_erase_failed', 'Invalid native demo tracking data.');
        }
        foreach ($mapped as $records) {
            if (!is_array($records)) {
                return new WP_Error('demo_erase_failed', 'Invalid native demo tracking data.');
            }
            foreach (array('post', 'attachment', 'taxonomy') as $type) {
                foreach ($records[$type] ?? array() as $id) {
                    if (!is_numeric($id) || (int)$id < 1) {
                        return new WP_Error('demo_erase_failed', 'Invalid native demo record.');
                    }
                    if ($type === 'taxonomy') {
                        $term_ids[] = (int)$id;
                    } else {
                        $post_ids[] = (int)$id;
                    }
                }
            }
        }
        $post_ids = array_values(array_unique($post_ids));
        $term_ids = array_values(array_unique($term_ids));
        if (count($post_ids) + count($term_ids) > 2000) {
            return new WP_Error('demo_size_exceeded', 'Use the manual eraser for more than 2,000 tracked demo records.');
        }
        foreach ($term_ids as $id) {
            $term = get_term($id);
            if (is_wp_error($term) || ($term && !current_user_can('delete_term', $id))) {
                return new WP_Error('permission_denied', 'A tracked demo term cannot be deleted.');
            }
        }
        foreach ($post_ids as $id) {
            $post = get_post($id);
            if (!$post) {
                continue;
            }
            $type = $post->post_type;
            $obj = get_post_type_object($type);
            if (!current_user_can('delete_post', $id) || !($obj && ($type === 'attachment' || self::post_supported($type, $obj)))) {
                return new WP_Error('permission_denied', 'A tracked demo post cannot be safely deleted.');
            }
            if ($type === 'product' && function_exists('wc_get_product') && ($product = wc_get_product($id))) {
                foreach (array_merge($product->get_children(), $product->get_gallery_image_ids()) as $related) {
                    if (!in_array((int)$related, $post_ids, true) || !current_user_can('delete_post', $related)) {
                        return new WP_Error('demo_erase_conflict', 'A demo product references untracked or inaccessible content. Review using the manual eraser.');
                    }
                }
            }
        }
        return true;
    }

    public static function erase(bool $keep_modified = true) {
        $valid = self::erase_preflight();
        if (is_wp_error($valid)) {
            return $valid;
        }
        $result = parent::erase_demo_content($keep_modified);
        return array('status' => $result === 'repeat' ? 'repeat' : ($result === 'hasdemo' ? 'remaining_demo' : 'erased'));
    }

    public static function source(string $theme, string $skin): string {
        if (!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', $theme) || !preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', $skin)) {
            return '';
        }
        return 'https://themify.org/public-api/samples/' . $theme . '/' . $skin . '/data.json';
    }

    /** Read the same Required Plugins header and native catalog as the manual skin selector. */
    public static function requirements(string $skin) {
        if (!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', $skin)) {
            return new WP_Error('invalid_input', 'Invalid demo skin.');
        }
        $root = realpath(get_template_directory());
        $file = $root ? realpath($root . ($skin === 'default' ? '/style.css' : '/skins/' . $skin . '/style.css')) : false;
        if (!$file || !is_file($file) || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
            return new WP_Error('invalid_input', 'Installed skin stylesheet is unavailable.');
        }
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $headers = get_file_data($file, array('plugins' => 'Required Plugins'));
        $installed = get_plugins();
        $out = array();
        foreach (array_unique(array_filter(array_map('trim', explode(',', $headers['plugins'] ?? '')))) as $slug) {
            if (!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', $slug)) {
                return new WP_Error('invalid_demo', 'Invalid skin dependency.');
            }
            $plugin = themify_get_known_plugin_info($slug);
            $path = is_array($plugin) ? $plugin['path'] : '';
            $out[] = array('slug' => $slug, 'identifier' => $path, 'installed' => $path !== '' && isset($installed[$path]), 'active' => $path !== '' && isset($installed[$path]) && is_plugin_active($path));
        }
        return $out;
    }

    public static function load(string $theme, string $skin, bool $builder_images = true, array &$warnings = array()) {
        $url = self::source($theme, $skin);
        if ($url === '' || $theme !== get_template() || !current_user_can('import')) {
            return new WP_Error('permission_denied', 'Demo import is unavailable.');
        }
        $response = wp_safe_remote_get($url, array('timeout' => 25, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => self::MAX_DATA + 1));
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return new WP_Error('demo_download_failed', 'Unable to retrieve the official Themify demo.');
        }
        $body = wp_remote_retrieve_body($response);
        if (strlen($body) > self::MAX_DATA) {
            return new WP_Error('demo_size_exceeded', 'Demo data exceeds the import limit.');
        }
        $data = json_decode($body, true, 128);
        if (!is_array($data)) {
            return new WP_Error('demo_manifest_failed', 'The official demo manifest could not be decoded.');
        }
        $requirements = self::requirements($skin);
        if (is_wp_error($requirements)) {
            return $requirements;
        }
        $missing_plugins = array_column(array_filter($requirements, static fn($plugin) => !$plugin['active']), 'slug');
        foreach ($missing_plugins as $plugin) {
            self::dependency_issue($warnings, 'demo_plugins_required', 'plugin-' . $plugin, 'Demo plugin is unavailable; continue with supported content: ' . $plugin);
        }
        $result = self::prepare_manifest($data, $builder_images, !empty($missing_plugins), $warnings, true);
        $warnings = array_values($warnings);
        // This manifest comes from the official demo endpoint, not user-supplied input.
        if (is_wp_error($result) && $result->get_error_code() === 'invalid_demo') {
            return new WP_Error('demo_manifest_failed', 'The official demo manifest contains an unsupported or invalid structure.');
        }
        return $result;
    }

    private static function code_present($value, string $key = '', bool $official = false): bool {
        if ($key === 'mod_name' && $value === 'code') {
            return true;
        }
        if (!empty($value) && preg_match('/^(?:onclick|onclick_trusted|_onclick_keep|_event_attrs_keep|_tbp_custom_js_trusted)$/i', $key)) {
            return true;
        }
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                if (self::code_present($v, (string)$k, $official)) {
                    return true;
                }
            }
            return false;
        }
        if (!is_string($value) || trim($value) === '') {
            return false;
        }
        if ($official && preg_match('/(?:^|[-_])custom[-_]css(?:$|[-_])/i', $key)) {
            // Official CSS is permitted, but not markup breakouts or executable content.
            return preg_match('~<|javascript\s*:|vbscript\s*:|expression\s*\(|-moz-binding\s*:|behavior\s*:~i', html_entity_decode($value, ENT_QUOTES, 'UTF-8')) === 1;
        }
        if (preg_match('/(?:custom[-_](?:js|javascript|php|css)|(?:header|footer|hook)[-_]code|button[-_]script|script_code|_tbp_custom_js_trusted)/i', $key)) {
            return true;
        }
        // Builder data can itself be JSON stored as a string.
        if (in_array($key, array('_themify_builder_settings_json', 'custom_attrs'), true)) {
            $decoded = json_decode($value, true);
            return !is_array($decoded) || self::code_present($decoded, '', $official);
        }
        if (in_array($key, array('custom_attr_name', 'name'), true) && preg_match('/^on[a-z]+$/i', $value)) {
            return true;
        }
        return preg_match('~<\?(?:php|=)|<\s*(?:script|object|embed)\b|<[^>]*\bon[a-z]+\s*=|javascript\s*:|vbscript\s*:~i', html_entity_decode($value, ENT_QUOTES, 'UTF-8')) === 1;
    }

    private static function media_url($value): bool {
        if (!is_string($value) || strlen($value) > 2048 || !preg_match('~^https?://[^\s<>"\x27]+$~D', $value) || !wp_http_validate_url($value)) {
            return false;
        }
        $path = (string)wp_parse_url($value, PHP_URL_PATH);
        if (!preg_match('~\.(?:jpe?g|png|gif|webp|avif|bmp|tiff?|apng|mp4|mpeg|mp3|webm|wav)$~i', $path)) {
            return false;
        }
        $type = wp_check_filetype(basename($path))['type'] ?? false;
        return is_string($type) && $type !== 'image/svg+xml' && preg_match('~^(?:image|audio|video)/~', $type);
    }

    private static function collect_media($value, array &$urls): void {
        if (is_array($value)) {
            foreach ($value as $item) {
                self::collect_media($item, $urls);
            }
        } elseif (is_string($value)) {
            if (self::media_url(trim($value))) {
                $urls[trim($value)] = true;
            } elseif (preg_match_all('~https?://[^\s<>"\x27,]+~i', $value, $matches)) {
                foreach ($matches[0] as $url) {
                    if (self::media_url($url)) {
                        $urls[$url] = true;
                    }
                }
            }
        }
    }

    private static function setup_modules(): void {
        if (is_callable(array('Themify_Builder', 'setup_modules'))) {
            Themify_Builder::setup_modules();
        }
    }

    /** The native importer stores module data independently of the current request's module registry. */
    private static function missing_modules($value, array $modules, array &$missing): void {
        if (is_array($value)) {
            if (array_key_exists('mod_name', $value)) {
                $name = $value['mod_name'];
                if (!is_string($name) || !preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', $name)) {
                    throw new InvalidArgumentException('Invalid native demo module name.');
                }
                if (!isset($modules[$name])) {
                    $missing[$name] = true;
                }
            }
            foreach ($value as $item) {
                self::missing_modules($item, $modules, $missing);
            }
        }
    }

    private static function ordered(array $items, string $id, callable $parent): array {
        $indexed = array();
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item[$id]) || !is_numeric($item[$id]) || (int)$item[$id] <= 0 || isset($indexed[(int)$item[$id]])) {
                throw new InvalidArgumentException('Invalid or duplicate demo record ID.');
            }
            $indexed[(int)$item[$id]] = $item;
        }
        $result = array();
        $visiting = array();
        $visit = static function($key) use (&$visit, &$result, &$visiting, $indexed, $parent) {
            if (isset($result[$key])) {
                return;
            }
            if (isset($visiting[$key])) {
                throw new InvalidArgumentException('Circular demo parent reference.');
            }
            $visiting[$key] = true;
            $item = $indexed[$key];
            $p = (int)$parent($item);
            if (isset($indexed[$p])) {
                $visit($p);
            }
            unset($visiting[$key]);
            $result[$key] = $item;
        };
        foreach (array_keys($indexed) as $key) {
            $visit($key);
        }
        return array_values($result);
    }

    /** Native demo content includes non-public core and WooCommerce records. Never expose these through general AI CRUD. */
    private static function post_supported(string $name, $type): bool {
        if (!$type || in_array($name, array('attachment', 'user_request', 'revision', 'wp_global_styles', 'wp_navigation'), true) || str_starts_with($name, 'shop_')) {
            return false;
        }
        if (in_array($name, array('product', 'product_variation'), true)) {
            return function_exists('wc_create_attribute');
        }
        return $type->public || $name === 'nav_menu_item' || (!empty($type->_builtin) && in_array($name, array('wp_template', 'wp_template_part', 'wp_block'), true));
    }

    private static function taxonomy_supported(string $name, $taxonomy): bool {
        if (!$taxonomy) {
            return false;
        }
        if (in_array($name, array('wp_theme', 'wp_template_part_area', 'nav_menu', 'post_format'), true)) {
            return !empty($taxonomy->_builtin);
        }
        if (in_array($name, array('product_type', 'product_visibility', 'product_shipping_class', 'product_cat', 'product_tag'), true) || str_starts_with($name, 'pa_')) {
            return function_exists('wc_create_attribute') && in_array('product', $taxonomy->object_type ?? array(), true);
        }
        // Public third-party taxonomies must relate to supported content, not protected records.
        if (!$taxonomy->public) {
            return false;
        }
        foreach ($taxonomy->object_type ?? array() as $type) {
            if (!self::post_supported($type, get_post_type_object($type))) {
                return false;
            }
        }
        return true;
    }

    private static function planned_attribute(string $name, array $attrs): bool {
        return function_exists('wc_create_attribute') && str_starts_with($name, 'pa_') && array_key_exists(substr($name, 3), $attrs);
    }

    private static function dependency_issue(array &$issues, string $code, string $feature, string $message): void {
        $issues[$code . ':' . $feature] = array('code' => $code, 'feature' => $feature, 'message' => $message);
    }

    private static function check_taxonomy(array &$issues, string $name, array $attrs, string $cap, string $post_type = ''): void {
        $tax = get_taxonomy($name);
        $feature = 'taxonomy-' . sanitize_key($name);
        if (!$tax) {
            if (self::planned_attribute($name, $attrs) && ($post_type === '' || $post_type === 'product' || $post_type === 'product_variation')) {
                if (!current_user_can('manage_product_terms') || !current_user_can('manage_woocommerce')) {
                    self::dependency_issue($issues, 'permission_denied', $feature, 'The current user cannot create the required product attribute.');
                }
                return;
            }
            self::dependency_issue($issues, 'demo_dependency_missing', $feature, 'A demo taxonomy is not registered: ' . sanitize_key($name));
        } elseif (!self::taxonomy_supported($name, $tax) || ($post_type !== '' && !in_array($post_type, $tax->object_type ?? array(), true))) {
            self::dependency_issue($issues, 'demo_dependency_unsupported', $feature, 'A registered demo taxonomy is not supported for this content: ' . sanitize_key($name));
        } elseif (empty($tax->cap->$cap) || !current_user_can($tax->cap->$cap)) {
            self::dependency_issue($issues, 'permission_denied', $feature, 'The current user cannot manage or assign a demo taxonomy: ' . sanitize_key($name));
        }
    }

    /** Report all distinct preflight dependency problems in one response, before any content writes. */
    private static function dependency_error(array $issues) {
        $issues = array_values($issues);
        $first = $issues[0];
        return new WP_Error($first['code'], $first['message'], array('feature' => $first['feature'], 'issues' => $issues));
    }

    /** Build the same stage order as the native skin importer, without writing anything. */
    public static function prepare(array $data, bool $builder_images = true, bool $allow_missing_plugins = false, array &$warnings = array()) {
        return self::prepare_manifest($data, $builder_images, $allow_missing_plugins, $warnings, false);
    }

    private static function prepare_manifest(array $data, bool $builder_images, bool $allow_missing_plugins, array &$warnings, bool $official) {
        try {
            self::setup_modules();
            $steps = array();
            $urls = array();
            $issues = array();
            $attrs = $data['product_attribute'] ?? array();
            if (!is_array($attrs)) {
                throw new InvalidArgumentException('Invalid product attributes.');
            }
            if (!empty($attrs) && !function_exists('wc_create_attribute')) {
                if ($allow_missing_plugins) {
                    self::dependency_issue($warnings, 'demo_plugins_required', 'woocommerce', 'WooCommerce product attributes will be skipped.');
                    $attrs = array();
                    unset($data['product_attribute']);
                } else {
                    self::dependency_issue($issues, 'demo_plugins_required', 'woocommerce', 'Activate WooCommerce before importing this demo.');
                }
            }
            if (!empty($data['style_variables']) && !class_exists('TF_SV_Framework')) {
                self::dependency_issue($issues, 'demo_dependency_missing', 'style-variables', 'Native Builder Style Variables are unavailable.');
            }
            if (!empty($data['product_filter']) && (!class_exists('WPF') || !class_exists('WPF_Options'))) {
                if ($allow_missing_plugins) {
                    self::dependency_issue($warnings, 'demo_plugins_required', 'product-filter', 'Product filter settings will be skipped.');
                    unset($data['product_filter']);
                } else {
                    self::dependency_issue($issues, 'demo_plugins_required', 'product-filter', 'Activate the required product filter plugin before importing this demo.');
                }
            }
            // Only CSS from the fixed official endpoint is exempt; executable code and trust flags remain blocked.
            if (self::code_present($data, '', $official)) {
                return new WP_Error('demo_custom_code_unsupported', 'This demo contains custom code. Use the manual importer after review.');
            }
            foreach (array('terms', 'posts', 'menu_items') as $key) {
                if (isset($data[$key]) && !is_array($data[$key])) {
                    throw new InvalidArgumentException('Invalid demo record collection.');
                }
            }
            $terms = self::ordered($data['terms'] ?? array(), 'term_id', static fn($item) => $item['parent'] ?? 0);
            $posts = self::ordered($data['posts'] ?? array(), 'ID', static fn($item) => $item['post_parent'] ?? 0);
            $menu_items = self::ordered($data['menu_items'] ?? array(), 'ID', static fn($item) => $item['meta_input']['_menu_item_menu_item_parent'] ?? 0);
            if ($allow_missing_plugins) {
                // The manual native importer skips unregistered plugin content and missing assignments.
                // Do not skip registered records: all normal capability and protected-content checks still apply.
                $terms = array_values(array_filter($terms, static function($term) use ($attrs, &$warnings) {
                    $tax = $term['taxonomy'] ?? null;
                    if (is_string($tax) && $tax !== '' && !get_taxonomy($tax) && !self::planned_attribute($tax, $attrs)) {
                        self::dependency_issue($warnings, 'demo_plugins_required', 'taxonomy-' . sanitize_key($tax), 'Unregistered demo taxonomy skipped: ' . sanitize_key($tax));
                        return false;
                    }
                    return true;
                }));
                $posts = array_values(array_filter($posts, static function($post) use (&$warnings) {
                    $type = $post['post_type'] ?? null;
                    if (is_string($type) && $type !== '' && !get_post_type_object($type)) {
                        self::dependency_issue($warnings, 'demo_plugins_required', 'post-type-' . sanitize_key($type), 'Unregistered demo post type skipped: ' . sanitize_key($type));
                        return false;
                    }
                    return true;
                }));
                $menu_items = array_values(array_filter($menu_items, static function($item) use ($attrs, &$warnings) {
                    $meta = $item['meta_input'] ?? array();
                    $target = $meta['_menu_item_object'] ?? '';
                    $type = $meta['_menu_item_type'] ?? '';
                    if (is_string($target) && $target !== '' && ((in_array($type, array('post_type', 'post_type_archive'), true) && !get_post_type_object($target)) || ($type === 'taxonomy' && !get_taxonomy($target) && !self::planned_attribute($target, $attrs)))) {
                        self::dependency_issue($warnings, 'demo_plugins_required', 'menu-target-' . sanitize_key($target), 'Menu item for unavailable plugin content skipped: ' . sanitize_key($target));
                        return false;
                    }
                    return true;
                }));
                foreach (array(&$posts, &$menu_items) as &$collection) {
                    foreach ($collection as &$post) {
                        foreach ($post['tax_input'] ?? array() as $tax => $value) {
                            if (!get_taxonomy($tax) && !self::planned_attribute($tax, $attrs)) {
                                self::dependency_issue($warnings, 'demo_plugins_required', 'taxonomy-' . sanitize_key($tax), 'Unregistered demo taxonomy assignment skipped: ' . sanitize_key($tax));
                                unset($post['tax_input'][$tax]);
                            }
                        }
                    }
                    unset($post);
                }
                unset($collection);
            }
            foreach ($attrs as $slug => $label) {
                if (!is_string($slug) || !preg_match('/^[a-z0-9_-]{1,28}$/D', $slug) || !is_string($label) || trim($label) === '') {
                    throw new InvalidArgumentException('Invalid demo product attribute.');
                }
                if (!current_user_can('manage_woocommerce') || !current_user_can('manage_product_terms')) {
                    self::dependency_issue($issues, 'permission_denied', 'attribute-' . $slug, 'The current user cannot create demo product attributes.');
                }
            }
            foreach ($terms as $term) {
                if (!is_string($term['taxonomy'] ?? null) || !isset($term['slug'], $term['name'])) {
                    throw new InvalidArgumentException('Invalid demo term.');
                }
                self::check_taxonomy($issues, $term['taxonomy'], $attrs, 'manage_terms');
            }
            foreach (array_merge($posts, $menu_items) as $post) {
                $type = $post['post_type'] ?? '';
                if (!is_string($type) || $type === '') {
                    throw new InvalidArgumentException('Invalid demo post type.');
                }
                $object = get_post_type_object($type);
                $feature = 'post-type-' . sanitize_key($type);
                if (!$object) {
                    self::dependency_issue($issues, 'demo_dependency_missing', $feature, 'A demo post type is not registered: ' . sanitize_key($type));
                } elseif (!self::post_supported($type, $object)) {
                    self::dependency_issue($issues, 'demo_dependency_unsupported', $feature, 'A registered demo post type is not supported: ' . sanitize_key($type));
                } elseif (!current_user_can($object->cap->create_posts) || !current_user_can($object->cap->publish_posts)) {
                    self::dependency_issue($issues, 'permission_denied', $feature, 'The current user cannot create or publish a demo post type: ' . sanitize_key($type));
                }
                foreach ($post['tax_input'] ?? array() as $tax => $value) {
                    self::check_taxonomy($issues, $tax, $attrs, 'assign_terms', $type);
                }
                if ($type === 'nav_menu_item') {
                    $meta = $post['meta_input'] ?? array();
                    $menu_type = $meta['_menu_item_type'] ?? '';
                    $target = $meta['_menu_item_object'] ?? '';
                    if (in_array($menu_type, array('post_type', 'post_type_archive'), true)) {
                        $target_type = get_post_type_object($target);
                        if (!self::post_supported($target, $target_type)) {
                            self::dependency_issue($issues, $target_type ? 'demo_dependency_unsupported' : 'demo_dependency_missing', 'post-type-' . sanitize_key($target), 'A demo menu target post type is unavailable or unsupported: ' . sanitize_key($target));
                        }
                    } elseif ($menu_type === 'taxonomy') {
                        self::check_taxonomy($issues, $target, $attrs, 'assign_terms');
                    } elseif ($menu_type !== 'custom') {
                        self::dependency_issue($issues, 'demo_dependency_unsupported', 'menu-item-type', 'A native menu item has an unsupported target type.');
                    }
                }
            }
            foreach (array('theme_mods', 'menu', 'menu_locations', 'product_filter', 'product_attribute') as $key) {
                if (!empty($data[$key])) {
                    if (!is_array($data[$key])) {
                        throw new InvalidArgumentException('Invalid demo settings.');
                    }
                    $steps[] = array('kind' => 'settings', 'data' => array($key => $data[$key]));
                }
            }
            foreach (array_merge($terms, $posts) as $item) {
                foreach (array('thumb', 'term_thumb') as $key) {
                    if (!empty($item[$key])) {
                        if (!is_string($item[$key]) || !self::media_url(trim($item[$key]))) {
                            self::dependency_issue($issues, 'demo_media_unsupported', 'media-' . $key, 'A required demo thumbnail has an invalid or unsupported media URL.');
                            continue;
                        }
                        $urls[trim($item[$key])] = true;
                    }
                }
                if (!empty($item['_product_image_gallery'])) {
                    $gallery = is_array($item['_product_image_gallery']) ? $item['_product_image_gallery'] : explode(',', $item['_product_image_gallery']);
                    foreach ($gallery as $url) {
                        $url = trim($url);
                        if (!self::media_url($url)) {
                            self::dependency_issue($issues, 'demo_media_unsupported', 'media-product-gallery', 'A required demo gallery image has an invalid or unsupported media URL.');
                            continue;
                        }
                        $urls[$url] = true;
                    }
                }
                $builder = $item['meta_input']['_themify_builder_settings_json'] ?? $item['_themify_builder_settings_json'] ?? array();
                if (is_string($builder)) {
                    $builder = json_decode($builder, true);
                }
                if (is_array($builder) && $builder) {
                    $missing = array();
                    self::missing_modules($builder, Themify_Builder_Model::get_modules('all'), $missing);
                    foreach (array_keys($missing) as $module) {
                        // An absent registry entry does not prove that an addon is missing.
                        // Like the manual importer, keep the native layout even when a module
                        // is disabled, unavailable or not registered in this request.
                        self::dependency_issue($warnings, 'demo_module_unregistered', 'module-' . $module, 'Builder module is not registered in this request; native layout data retained: ' . $module);
                    }
                }
                if ($builder_images) {
                    self::collect_media($builder, $urls);
                }
            }
            foreach (array_keys($urls) as $url) {
                $steps[] = array('kind' => 'media', 'data' => $url);
            }
            $menu_sources = array();
            foreach (array_merge($data['menu'] ?? array(), $data['menu_locations'] ?? array(), array_filter($terms, static fn($term) => $term['taxonomy'] === 'nav_menu')) as $menu) {
                if (is_array($menu) && !empty($menu['term_id']) && is_numeric($menu['term_id'])) {
                    foreach (array('slug', 'name') as $key) {
                        if (!empty($menu[$key]) && is_string($menu[$key])) {
                            $menu_sources[$menu[$key]][(int) $menu['term_id']] = true;
                        }
                    }
                }
            }
            foreach ($menu_items as &$item) {
                $reference = $item['tax_input']['nav_menu'] ?? '';
                if (is_string($reference) && isset($menu_sources[$reference]) && count($menu_sources[$reference]) === 1) {
                    $item['demo_menu_source_id'] = array_key_first($menu_sources[$reference]);
                }
            }
            unset($item);
            foreach (array('term' => $terms, 'post' => $posts, 'menu_item' => $menu_items) as $kind => $items) {
                foreach ($items as $item) {
                    $steps[] = array('kind' => $kind, 'data' => $item);
                }
            }
            foreach (array('themify_settings', 'widgets', 'homepage', 'style_variables') as $key) {
                if (!empty($data[$key])) {
                    if ($key === 'homepage' ? !is_string($data[$key]) : !is_array($data[$key])) {
                        throw new InvalidArgumentException('Invalid final demo settings.');
                    }
                    if ($key === 'themify_settings') {
                        unset($data[$key]['skin']); // The selected skin is authoritative.
                    }
                    $settings = array($key => $data[$key]);
                    if ($key === 'homepage') {
                        foreach ($posts as $post) {
                            if ($post['post_type'] === 'page' && ($post['post_name'] ?? '') === $data[$key]) {
                                $settings['homepage_demo_id'] = $post['ID'];
                                break;
                            }
                        }
                    }
                    $steps[] = array('kind' => 'settings', 'data' => $settings);
                }
            }
            if ($issues) {
                return self::dependency_error($issues);
            }
            if ($steps && themify_is_woocommerce_active()) {
                array_unshift($steps, array('kind' => 'settings', 'data' => array('woocommerce_ajax_add_to_cart' => true)));
                $steps[] = array('kind' => 'settings', 'data' => array('finalize_demo' => true));
            }
            if (!$steps || count($steps) > self::MAX_STEPS) {
                return new WP_Error('demo_size_exceeded', 'Demo is empty or exceeds the import step limit.');
            }
            return $steps;
        } catch (Throwable $e) {
            return new WP_Error('invalid_demo', 'Invalid native demo structure.');
        }
    }

    /** A failed asset is recoverable only when no attachment receipt needs verification. */
    private static function media_error(string $url, string $reason, string $message, int $downloaded = 0, ?int $expected = null, ?int $http_code = null, string $transport_code = '', bool $skippable = true) {
        $parts = wp_parse_url($url);
        // Omit credentials, query strings and fragments from provider-visible diagnostics.
        $asset = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . ($parts['path'] ?? '');
        if (strlen($asset) > 512) {
            $asset = substr($asset, 0, 240) . '...' . substr($asset, -240);
        }
        $details = array('asset' => $asset, 'reason' => $reason, 'downloaded_bytes' => $downloaded, 'expected_bytes' => $expected, 'max_bytes' => self::MAX_MEDIA, 'http_status' => $http_code);
        if ($transport_code !== '') {
            $details['transport_code'] = sanitize_key($transport_code);
        }
        return new WP_Error('demo_media_failed', $message, array('feature' => 'media-' . $reason, 'media_skippable' => $skippable, 'media_details' => $details));
    }

    private static function download_media(string $url, string $skin_id) {
        if (!self::media_url($url)) {
            return new WP_Error('invalid_demo', 'Invalid demo media URL.');
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $file = wp_tempnam('themify-demo');
        if (!$file) {
            return self::media_error($url, 'temporary-file', 'Unable to allocate a media file.', 0, null, null, '', false);
        }
        try {
            $response = wp_safe_remote_get($url, array('timeout' => 25, 'redirection' => 3, 'stream' => true, 'filename' => $file, 'limit_response_size' => self::MAX_MEDIA + 1, 'headers' => array('Accept-Encoding' => 'identity'), 'decompress' => false));
            clearstatcache(true, $file);
            $downloaded = is_file($file) ? (int) filesize($file) : 0;
            $http_code = is_wp_error($response) ? null : (int) wp_remote_retrieve_response_code($response);
            $length = is_wp_error($response) ? '' : wp_remote_retrieve_header($response, 'content-length');
            $encoding = is_wp_error($response) ? '' : wp_remote_retrieve_header($response, 'content-encoding');
            $expected = (is_string($length) || is_int($length)) && ctype_digit((string) $length) && strlen((string) $length) <= 18 ? (int) $length : null;
            $identity = $encoding === '' || (is_string($encoding) && strtolower(trim($encoding)) === 'identity');
            if ($http_code !== null && $http_code !== 200) {
                return self::media_error($url, 'http-status', 'Demo media server returned HTTP ' . $http_code . '.', $downloaded, $expected, $http_code);
            }
            if ($downloaded > self::MAX_MEDIA || ($identity && $expected !== null && $expected > self::MAX_MEDIA)) {
                return self::media_error($url, 'size-limit', 'Demo media exceeds the 64 MB download limit.', $downloaded, $expected, $http_code);
            }
            if (is_wp_error($response)) {
                return self::media_error($url, 'transport', 'Demo media download failed at the HTTP transport.', $downloaded, null, null, (string) $response->get_error_code());
            }
            if ($downloaded === 0) {
                return self::media_error($url, 'empty', 'Demo media download was empty.', $downloaded, $expected, $http_code);
            }
            if ($identity && $expected !== null && $expected !== $downloaded) {
                return self::media_error($url, 'incomplete', 'Demo media download size differs from the advertised content length.', $downloaded, $expected, $http_code);
            }
            if (!$identity) {
                return self::media_error($url, 'encoding', 'Demo media server returned an unsupported content encoding.', $downloaded, $expected, $http_code);
            }
            $path = (string)wp_parse_url($url, PHP_URL_PATH);
            $type = wp_check_filetype(wp_basename($path))['type'];
            if (!$type || !preg_match('~^(?:image|audio|video)/~', $type) || $type === 'image/svg+xml') {
                return new WP_Error('invalid_demo', 'Unsupported demo media type.');
            }
            $result = self::import_media(array('thumb' => $path), array('error' => 0, 'type' => $type, 'tmp_name' => $file, 'size' => $downloaded), false);
            if (!is_array($result) || empty($result['id'])) {
                return self::media_error($url, 'sideload', 'WordPress rejected the demo media file or could not import it.', $downloaded, $expected, $http_code);
            }
            if (self::set_import_id(null, $result['id'], 'attachment', $skin_id) === false) {
                return self::media_error($url, 'attachment-mapping', 'Imported media tracking could not be saved.', $downloaded, $expected, $http_code, '', false);
            }
            $src = wp_get_attachment_url($result['id']);
            if (!is_string($src) || $src === '') {
                return self::media_error($url, 'attachment-url', 'Imported media has no attachment URL.', $downloaded, $expected, $http_code, '', false);
            }
            return array('id' => (int)$result['id'], 'src' => $src);
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private static function replace_media($value, array $media) {
        if (is_array($value)) {
            foreach ($value as &$item) {
                $item = self::replace_media($item, $media);
            }
            unset($item);
        } elseif (is_string($value)) {
            foreach ($media as $url => $item) {
                if (!empty($item['src'])) {
                    $value = str_replace($url, $item['src'], $value);
                }
            }
        }
        return $value;
    }

    /** Execute one checkpoint. The caller must persist the result before advancing. */
    /** Verify publication and native menu relationships without relying on write receipts alone. */
    private static function verify_post(array $step, int $id, string $skin_id) {
        $data = $step['data'];
        $type = $data['post_type'];
        $error = static fn($message) => new WP_Error('demo_content_verification_failed', $message, array('feature' => 'post-type-' . sanitize_key($type)));
        if (!self::demo_published_post($id, $type)) {
            return $error('Imported demo record is missing, inaccessible or not published.');
        }
        if ($type !== 'nav_menu_item') {
            if (!empty($data['post_parent'])) {
                $parent = self::get_import_id($data['post_parent'], $skin_id);
                if (!self::demo_published_post($parent, $type === 'product_variation' ? 'product' : $type) || (int) get_post($id)->post_parent !== (int) $parent) {
                    return $error('Imported demo post has an invalid parent mapping.');
                }
            }
            return true;
        }
        $menu = self::demo_menu_object($data, $skin_id);
        $meta = $data['meta_input'] ?? array();
        $target_type = $meta['_menu_item_type'] ?? '';
        $target_object = $target_type === 'custom' ? 'custom' : ($meta['_menu_item_object'] ?? '');
        if (is_wp_error($menu)) {
            return $menu;
        }
        if (!$menu || is_wp_error($menu) || is_object_in_term($id, 'nav_menu', (int) $menu->term_id) !== true || get_post_meta($id, '_menu_item_type', true) !== $target_type || get_post_meta($id, '_menu_item_object', true) !== $target_object) {
            return $error('Imported menu item is missing from its intended menu or has an invalid type.');
        }
        $target = (int) get_post_meta($id, '_menu_item_object_id', true);
        if (($target_type === 'post_type' && !self::demo_published_post($target, $target_object)) || ($target_type === 'taxonomy' && !self::demo_term_usable($target, $target_object))) {
            return $error('Imported menu item references unavailable content.');
        }
        if (in_array($target_type, array('post_type', 'taxonomy'), true)) {
            $expected = self::demo_menu_target($meta, $skin_id);
            if (is_wp_error($expected)) {
                return $expected;
            }
            if ($expected !== $target) {
                return $error('Imported menu item references the wrong mapped content.');
            }
        }
        $parent = empty($meta['_menu_item_menu_item_parent']) ? 0 : self::get_import_id((int) $meta['_menu_item_menu_item_parent'], $skin_id);
        if ((!empty($meta['_menu_item_menu_item_parent']) && (!$parent || !self::demo_published_post($parent, 'nav_menu_item') || is_object_in_term($parent, 'nav_menu', (int) $menu->term_id) !== true)) || (int) get_post_meta($id, '_menu_item_menu_item_parent', true) !== (int) $parent) {
            return $error('Imported menu item has an invalid parent mapping.');
        }
        return true;
    }

    /** Recheck saved records on a fresh worker request before reporting completion. */
    public static function verify_content(array $steps, array $receipts, string $skin_id) {
        $issues = array();
        $homepage = 0;
        $count = 0;
        $skipped_media = 0;
        $seen = array();
        foreach ($steps as $index => $step) {
            $receipt = $receipts[$index] ?? array();
            if (in_array($step['kind'], array('post', 'menu_item'), true)) {
                $id = (int) ($receipt['object_id'] ?? 0);
                $source = (int) $step['data']['ID'];
                if (isset($seen[$id]) && $seen[$id] !== $source) {
                    self::dependency_issue($issues, 'demo_content_verification_failed', 'post-id-mapping', 'Different demo records resolved to the same local post.');
                }
                $seen[$id] = $source;
                $result = self::verify_post($step, $id, $skin_id);
                if (is_wp_error($result)) {
                    self::dependency_issue($issues, $result->get_error_code(), $result->get_error_data()['feature'], $result->get_error_message());
                } elseif ((int) self::get_import_id($source, $skin_id) !== $id) {
                    self::dependency_issue($issues, 'demo_content_verification_failed', 'post-id-mapping', 'Imported post mapping does not match the saved record.');
                } else {
                    ++$count;
                }
            } elseif ($step['kind'] === 'term') {
                if (!self::demo_term_usable($receipt['object_id'] ?? 0, $step['data']['taxonomy'])) {
                    self::dependency_issue($issues, 'demo_content_verification_failed', 'taxonomy-' . sanitize_key($step['data']['taxonomy']), 'Imported demo term is missing.');
                }
            } elseif ($step['kind'] === 'media') {
                if (($receipt['status'] ?? '') === 'skipped' && ($receipt['code'] ?? '') === 'demo_media_failed' && !empty($receipt['media_warning'])) {
                    ++$skipped_media;
                    continue;
                }
                $id = (int) ($receipt['object_id'] ?? 0);
                $attachment = $id ? get_post($id) : null;
                if (!$attachment || $attachment->post_type !== 'attachment' || !in_array($attachment->post_status, array('inherit', 'publish'), true) || !wp_get_attachment_url($id)) {
                    self::dependency_issue($issues, 'demo_content_verification_failed', 'media', 'Imported demo media attachment is missing or unavailable.');
                }
            }
            if (!empty($receipt['homepage_id'])) {
                $homepage = (int) $receipt['homepage_id'];
            } elseif (($step['kind'] === 'settings' && isset($step['data']['homepage'])) || ($step['kind'] === 'post' && !empty($step['data']['is_home']) && $step['data']['post_type'] === 'page')) {
                self::dependency_issue($issues, 'demo_content_verification_failed', 'homepage', 'No homepage assignment receipt was recorded.');
            }
            if ($step['kind'] === 'settings' && !empty($step['data']['woocommerce_ajax_add_to_cart']) && get_option('woocommerce_enable_ajax_add_to_cart') !== 'yes') {
                self::dependency_issue($issues, 'demo_woocommerce_settings_failed', 'woocommerce-ajax-add-to-cart', 'WooCommerce AJAX add to cart is not enabled.');
            }
            if ($step['kind'] === 'settings' && !empty($step['data']['menu_locations'])) {
                foreach ($step['data']['menu_locations'] as $location => $menu) {
                    $mapped = isset($menu['term_id']) ? self::get_import_id($menu['term_id'], $skin_id, 'taxonomy') : 0;
                    $expected = wp_get_nav_menu_object($mapped ?: $menu['slug']);
                    $locations = get_theme_mod('nav_menu_locations', array());
                    if (!$expected || is_wp_error($expected) || (int) ($locations[$location] ?? 0) !== (int) $expected->term_id) {
                        self::dependency_issue($issues, 'demo_content_verification_failed', 'menu-location', 'Imported menu location is not assigned to the expected menu.');
                    }
                }
            }
        }
        if ($homepage && (!self::demo_published_post($homepage, 'page') || get_option('show_on_front') !== 'page' || (int) get_option('page_on_front') !== $homepage)) {
            self::dependency_issue($issues, 'demo_content_verification_failed', 'homepage', 'The expected published homepage is not assigned.');
        }
        if ($issues) {
            return self::dependency_error($issues);
        }
        return array('verified_content' => $count, 'homepage_id' => $homepage, 'skipped_media' => $skipped_media);
    }

    public static function step(array $step, string $skin_id, array $media) {
        if (!current_user_can('import') || !current_user_can('manage_options') || !current_user_can('edit_theme_options') || !current_user_can('upload_files')) {
            return new WP_Error('permission_denied', 'Demo import capabilities changed.');
        }
        self::setup_modules();
        require_once ABSPATH . 'wp-admin/includes/post.php';
        require_once ABSPATH . 'wp-admin/includes/taxonomy.php';
        $kind = $step['kind'];
        $data = $step['data'];
        if ($kind === 'media') {
            return self::download_media($data, $skin_id);
        }
        if ($kind === 'settings') {
            if (!empty($data['woocommerce_ajax_add_to_cart'])) {
                if (!Themify_WooCommerce_Settings::enable_for_demo()) {
                    return new WP_Error('demo_woocommerce_settings_failed', 'WooCommerce AJAX add to cart could not be enabled.', array('feature' => 'woocommerce-ajax-add-to-cart'));
                }
                return array('changed' => 1);
            }
            if (!empty($data['finalize_demo'])) {
                if (self::import_settings($data, $skin_id) !== true) {
                    return new WP_Error('demo_woocommerce_settings_failed', 'WooCommerce rewrite refresh could not be queued.', array('feature' => 'woocommerce-rewrite-refresh'));
                }
                return array('changed' => 1);
            }
            if (isset($data['product_attribute']) && (!current_user_can('manage_woocommerce') || !current_user_can('manage_product_terms'))) {
                return new WP_Error('permission_denied', 'Demo product attribute capabilities changed.');
            }
            $homepage_id = 0;
            if (isset($data['homepage'])) {
                $page = isset($data['homepage_demo_id']) ? self::get_import_id($data['homepage_demo_id'], $skin_id) : get_page_by_path($data['homepage'], OBJECT, 'page');
                $homepage_id = is_object($page) ? $page->ID : (int) $page;
                if (!self::demo_published_post($homepage_id, 'page')) {
                    return new WP_Error('demo_content_verification_failed', 'The imported homepage is not a published page.', array('feature' => 'homepage'));
                }
                unset($data['homepage'], $data['homepage_demo_id']);
            }
            if ($data && self::import_settings($data, $skin_id) !== true) {
                return new WP_Error('demo_import_failed', 'Native demo settings import failed.');
            }
            if (isset($data['product_attribute'])) {
                foreach ($data['product_attribute'] as $slug => $label) {
                    if (!function_exists('wc_attribute_taxonomy_id_by_name') || !wc_attribute_taxonomy_id_by_name($slug)) {
                        return new WP_Error('demo_attribute_failed', 'Native product attribute creation could not be verified.', array('feature' => 'attribute-' . sanitize_key($slug)));
                    }
                }
            }
            if ($homepage_id) {
                update_option('show_on_front', 'page');
                update_option('page_on_front', $homepage_id);
                if ((int) get_option('page_on_front') !== (int) $homepage_id || get_option('show_on_front') !== 'page') {
                    return new WP_Error('demo_content_verification_failed', 'Demo homepage could not be assigned.', array('feature' => 'homepage'));
                }
                return array('changed' => 1, 'homepage_id' => (int) $homepage_id);
            }
            return array('changed' => 1);
        }
        if ($kind === 'term') {
            $issues = array();
            self::check_taxonomy($issues, $data['taxonomy'], array(), 'manage_terms');
            if ($issues) {
                return self::dependency_error($issues);
            }
            // Shared core and WooCommerce internal terms must not be claimed for demo erasure.
            if (in_array($data['taxonomy'], array('wp_theme', 'wp_template_part_area', 'post_format', 'product_type', 'product_visibility', 'product_shipping_class'), true) && ($existing = get_term_by('slug', $data['slug'], $data['taxonomy'])) && !is_wp_error($existing)) {
                return array('id' => (int)$existing->term_id, 'changed' => 0);
            }
            $id = self::import_term($data, $skin_id);
            if ($id === true) {
                $term = get_term_by('slug', $data['slug'], $data['taxonomy']);
                $id = $term ? $term->term_id : 0;
            }
            if (!is_numeric($id) || $id <= 0 || self::set_import_id($data['term_id'], $id, 'taxonomy', $skin_id) === false) {
                return new WP_Error('demo_import_failed', 'Native demo term import failed.');
            }
            if (!empty($data['term_thumb'])) {
                $asset = $media[trim($data['term_thumb'])] ?? array();
                $thumb_id = $asset['id'] ?? 0;
                if (!empty($asset['skipped'])) {
                    return array('id' => (int)$id, 'changed' => 1);
                }
                if (!$thumb_id) {
                    return new WP_Error('demo_import_failed', 'Missing imported term thumbnail.');
                }
                update_term_meta($id, 'thumbnail_id', $thumb_id);
                if ((int)get_term_meta($id, 'thumbnail_id', true) !== (int)$thumb_id) {
                    return new WP_Error('demo_import_failed', 'Demo term thumbnail could not be assigned.');
                }
            }
            return array('id' => (int)$id, 'changed' => 1);
        }
        if (!in_array($kind, array('post', 'menu_item'), true)) {
            return new WP_Error('invalid_demo', 'Unknown demo step.');
        }
        $type = get_post_type_object($data['post_type']);
        if (!self::post_supported($data['post_type'], $type)) {
            return new WP_Error($type ? 'demo_dependency_unsupported' : 'demo_dependency_missing', 'Demo post type is no longer supported or registered.', array('feature' => 'post-type-' . sanitize_key($data['post_type'])));
        }
        if (!current_user_can($type->cap->create_posts) || !current_user_can($type->cap->publish_posts)) {
            return new WP_Error('permission_denied', 'Demo post type capability is no longer available.');
        }
        $issues = array();
        foreach ($data['tax_input'] ?? array() as $tax => $value) {
            self::check_taxonomy($issues, $tax, array(), 'assign_terms', $data['post_type']);
        }
        if ($issues) {
            return self::dependency_error($issues);
        }
        $old_id = $data['ID'];
        $thumb = trim($data['thumb'] ?? '');
        if (!empty($data['_product_image_gallery'])) {
            $gallery = is_array($data['_product_image_gallery']) ? $data['_product_image_gallery'] : explode(',', $data['_product_image_gallery']);
            $gallery_ids = array();
            foreach ($gallery as $url) {
                $asset = $media[trim($url)] ?? array();
                if (!empty($asset['skipped'])) {
                    continue;
                }
                if (empty($asset['id'])) {
                    return new WP_Error('demo_import_failed', 'Missing imported gallery image.');
                }
                $gallery_ids[] = $asset['id'];
            }
            $data['_product_image_gallery'] = implode(',', $gallery_ids);
        }
        $key = '_themify_builder_settings_json';
        if (isset($data[$key]) && !isset($data['meta_input'][$key])) {
            $data['meta_input'][$key] = $data[$key];
            unset($data[$key]);
        }
        if (isset($data['meta_input'][$key])) {
            $builder = $data['meta_input'][$key];
            if (is_string($builder)) {
                $builder = json_decode($builder, true);
            }
            $data['meta_input'][$key] = self::replace_media($builder, $media);
        }
        if (isset($data['post_content'])) {
            $data['post_content'] = self::replace_media($data['post_content'], $media);
        }
        $id = self::import_post($data, $skin_id, false, true);
        if (is_wp_error($id)) {
            return $id;
        }
        if (!is_numeric($id) || $id <= 0) {
            return new WP_Error('demo_import_failed', 'Native demo post import failed.');
        }
        $verified = self::verify_post($step, (int) $id, $skin_id);
        if (is_wp_error($verified)) {
            return $verified;
        }
        self::set_import_id($old_id, $id, 'post', $skin_id);
        if ((int) self::get_import_id($old_id, $skin_id) !== (int) $id) {
            return new WP_Error('demo_content_verification_failed', 'Imported demo post mapping could not be saved.', array('feature' => 'post-id-mapping'));
        }
        if ($thumb !== '' && empty($media[$thumb]['skipped'])) {
            if (!current_user_can('edit_post', (int) $id)) {
                return new WP_Error('permission_denied', 'The imported post cannot be edited.');
            }
            if (empty($media[$thumb]['id'])) {
                return new WP_Error('demo_import_failed', 'Missing imported post thumbnail.');
            }
            set_post_thumbnail($id, $media[$thumb]['id']);
            if ((int)get_post_thumbnail_id($id) !== (int)$media[$thumb]['id']) {
                return new WP_Error('demo_import_failed', 'Demo thumbnail could not be assigned.');
            }
        }
        $result = array('id' => (int) $id, 'changed' => 1);
        if ($data['post_type'] === 'page' && !empty($data['is_wc_page']) && function_exists('wc_get_page_id')) {
            $wc_page = str_replace('-', '', $data['post_name'] ?? '');
            if (in_array($wc_page, array('shop', 'cart', 'checkout', 'myaccount', 'terms'), true) && !self::demo_published_post(wc_get_page_id($wc_page), 'page')) {
                update_option('woocommerce_' . $wc_page . '_page_id', (int) $id, true);
                if ((int) wc_get_page_id($wc_page) !== (int) $id) {
                    return new WP_Error('demo_content_verification_failed', 'The WooCommerce demo page assignment could not be repaired.', array('feature' => 'woocommerce-page-' . $wc_page));
                }
            }
        }
        if (!empty($data['is_home']) && $data['post_type'] === 'page') {
            update_option('show_on_front', 'page');
            update_option('page_on_front', (int) $id);
            if ((int) get_option('page_on_front') !== (int) $id || get_option('show_on_front') !== 'page') {
                return new WP_Error('demo_content_verification_failed', 'Demo homepage could not be assigned.', array('feature' => 'homepage'));
            }
            $result['homepage_id'] = (int) $id;
        }
        return $result;
    }
}

