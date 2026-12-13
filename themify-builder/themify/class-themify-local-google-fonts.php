<?php
/** Local Google Fonts: shared by regular and variable font requests. */
defined('ABSPATH') || exit;

final class Themify_Local_Google_Fonts {
    const STATUS = 'themify_google_fonts_failed';
    const CACHE = 'tfg2_';
    const FILE_CACHE = 'tfgf_';
    private static $started = null;
    private static $requests = 0;
    private static $files = array();
    private static $relative_files = array();
    private static $catalog = null;

    public static function enabled(): bool {
        return (!defined('THEMIFY_GOOGLE_FONTS') || THEMIFY_GOOGLE_FONTS == true)
            && (function_exists('themify_builder_check') ? themify_builder_check('setting-gf', 'setting-gf') : themify_check('setting-gf', true));
    }

    public static function init() {
        add_action('delete_attachment', array(__CLASS__, 'attachment_deleted'));
        add_action('admin_post_themify_retry_google_fonts', array(__CLASS__, 'retry_action'));
        add_action('wp_ajax_themify_local_google_fonts', array(__CLASS__, 'preview_action'));
    }

    public static function purge_pages(bool $third_party = false) {
        if (class_exists('TFCache', false)) {
            TFCache::remove_cache('blog');
            if ($third_party) { TFCache::clear_3rd_plugins_cache(); }
        }
    }

    public static function attachment_deleted($id) {
        if (get_post_meta($id, '_themify_google_font_source', true) || strpos((string) get_post_field('post_content', $id), 'Google Font: ') === 0) {
            self::purge_pages(true);
        }
    }

    public static function clear_status() {
        delete_option(self::STATUS);
        Themify_Storage::deleteByPrefix(self::CACHE);
        // Change the cache generation even if the storage table is unavailable (transient fallback).
        update_option('themify_google_fonts_cache_generation', wp_generate_uuid4(), false);
    }

    private static function status(): array {
        $status = get_option(self::STATUS, array());
        return is_array($status) ? $status : array();
    }

    private static function mark_incomplete() {
        if (!is_admin()) {
            if (!defined('DONOTCACHEPAGE')) {
                define('DONOTCACHEPAGE', true);
            }
            if (class_exists('TFCache', false)) {
                TFCache::$stopCache = true;
            }
        }
    }

    private static function budget(): bool {
        if (self::$started === null) {
            self::$started = microtime(true);
        }
        return self::$requests < 10 && microtime(true) - self::$started < 8;
    }

    private static function request(string $url, array $args = array()) {
        ++self::$requests;
        return wp_safe_remote_get($url, $args + array(
            'timeout' => max(1, min(4, 8 - (microtime(true) - self::$started))),
            'redirection' => 0,
            'sslverify' => true,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        ));
    }

    private static function response_error($response): string {
        if (is_wp_error($response)) {
            return $response->get_error_message();
        }
        $code = wp_remote_retrieve_response_code($response);
        return 200 === (int) $code ? '' : sprintf(__('Google returned HTTP %s.', 'themify'), $code);
    }

    private static function trusted_url(string $url, string $host): bool {
        $parts = wp_parse_url($url);
        return is_array($parts) && ($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') === $host
            && !isset($parts['user']) && !isset($parts['pass'])
            && !isset($parts['port']) && !isset($parts['fragment']);
    }

    /** Resolve the actual local file, not an attachment GUID or stale cached URL. */
    private static function file_url($id): string {
        $file = get_attached_file((int) $id, true);
        $uploads = wp_get_upload_dir();
        $base = trailingslashit(wp_normalize_path($uploads['basedir']));
        $file = $file ? wp_normalize_path($file) : '';
        if ($file === '' || strpos($file, $base) !== 0 || !is_file($file)) {
            return '';
        }
        return self::relative_url(substr($file, strlen($base)));
    }

    private static function relative_url(string $relative): string {
        $uploads = wp_get_upload_dir();
        if ($relative === '' || preg_match('~(^|/)\.\.(/|$)~', $relative) || !is_file(trailingslashit($uploads['basedir']) . $relative)) {
            return '';
        }
        $url = trailingslashit($uploads['baseurl']) . implode('/', array_map('rawurlencode', explode('/', $relative)));
        return preg_match('~https?://(?:fonts\.googleapis\.com|fonts\.gstatic\.com)(?:/|$)~i', $url) ? '' : $url;
    }

    private static function remember_file(string $url, $id) {
        $file = get_attached_file((int) $id, true);
        $base = trailingslashit(wp_normalize_path(wp_get_upload_dir()['basedir']));
        $file = $file ? wp_normalize_path($file) : '';
        if ($file !== '' && strpos($file, $base) === 0) {
            self::$relative_files[$url] = substr($file, strlen($base));
        }
    }

    /** @return array{0:string,1:string} Local URL and diagnostic (empty if pending). */
    private static function download(string $url, bool $allow): array {
        if (isset(self::$files[$url]) && self::$files[$url][0] !== '') {
            return self::$files[$url];
        }
        $extension = strtolower(pathinfo(wp_parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
        $formats = array('woff2' => 'wOF2', 'woff' => 'wOFF', 'ttf' => "\x00\x01\x00\x00", 'otf' => 'OTTO');
        if (!self::trusted_url($url, 'fonts.gstatic.com') || !isset($formats[$extension])) {
            return array('', __('Unsupported Google font URL or format.', 'themify'));
        }
        $slug = 'tf-gf-' . substr(hash('sha256', $url), 0, 32);
        if (isset(self::$relative_files[$url])) {
            $local = self::relative_url(self::$relative_files[$url]);
            if ($local !== '') { return self::$files[$url] = array($local, ''); }
            unset(self::$relative_files[$url]);
        }
        $id = (int) Themify_Storage::get($url, self::FILE_CACHE);
        if ($id && get_post_meta($id, '_themify_google_font_source', true) !== $url) { $id = 0; }
        if (!$id || !($local = self::file_url($id))) {
            global $wpdb;
            $id = (int) $wpdb->get_var($wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON p.ID=m.post_id WHERE p.post_type='attachment' AND m.meta_key='_themify_google_font_source' AND m.meta_value=%s ORDER BY p.ID DESC LIMIT 1", $url));
            $local = $id ? self::file_url($id) : '';
            if ($local === '') {
                $legacy = (int) $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment' AND post_content LIKE 'Google Font:%%' AND guid LIKE %s ORDER BY ID DESC LIMIT 1", '%/'.$wpdb->esc_like(basename(wp_parse_url($url, PHP_URL_PATH)))));
                $legacy_path = $legacy ? get_attached_file($legacy, true) : '';
                if ($legacy_path && basename($legacy_path) === basename(wp_parse_url($url, PHP_URL_PATH)) && self::valid_font_file($legacy_path, $extension, $formats[$extension])) {
                    $local = self::file_url($legacy);
                    if ($local !== '') {
                        $id = $legacy;
                        update_post_meta($id, '_themify_google_font_source', $url);
                    }
                }
            }
            if ($local !== '') {
                Themify_Storage::set($url, $id, MONTH_IN_SECONDS * 6, self::FILE_CACHE);
            }
        }
        if ($local !== '') {
            self::remember_file($url, $id);
            return self::$files[$url] = array($local, '');
        }
        if (isset(self::$files[$url])) {
            return self::$files[$url];
        }
        if (!$allow || !self::budget()) {
            return array('', '');
        }
        // Atomic option insert prevents simultaneous requests downloading the same file.
        $lock = 'tf_gf_lock_' . substr(hash('sha256', $url), 0, 32);
        if (!add_option($lock, time() + 60, '', false)) {
            if ((int) get_option($lock) >= time()) {
                return array('', '');
            }
            delete_option($lock);
            if (!add_option($lock, time() + 60, '', false)) {
                return array('', '');
            }
        }
        $tmp = '';
        try {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $tmp = wp_tempnam($slug . '.' . $extension);
            if (!$tmp) {
                return self::$files[$url] = array('', __('Unable to create a temporary font file.', 'themify'));
            }
            $response = self::request($url, array('stream' => true, 'filename' => $tmp, 'limit_response_size' => 20 * 1024 * 1024));
            $error = self::response_error($response);
            if ($error !== '') {
                return self::$files[$url] = array('', $error);
            }
            if (!self::valid_font_file($tmp, $extension, $formats[$extension])) {
                return self::$files[$url] = array('', __('Invalid font file returned by Google.', 'themify'));
            }
            // WordPress can reject font uploads on some versions; only bypass MIME sniffing after checking magic bytes.
            add_filter('wp_handle_sideload_overrides', array(__CLASS__, 'sideload_overrides'), 9999);
            try {
                $id = media_handle_sideload(array('name' => $slug . '.' . $extension, 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize($tmp), 'type' => 'font/'.$extension), 0, 'Google Font', array('post_name' => $slug, 'post_content' => 'Google Font: ' . $url));
            } finally {
                remove_filter('wp_handle_sideload_overrides', array(__CLASS__, 'sideload_overrides'), 9999);
            }
            if (is_wp_error($id)) {
                return self::$files[$url] = array('', $id->get_error_message());
            }
            update_post_meta($id, '_themify_google_font_source', $url);
            $local = self::file_url($id);
            if ($local === '') {
                return self::$files[$url] = array('', __('The downloaded font is not available in the local uploads directory.', 'themify'));
            }
            Themify_Storage::set($url, $id, MONTH_IN_SECONDS * 6, self::FILE_CACHE);
            self::remember_file($url, $id);
            return self::$files[$url] = array($local, '');
        } finally {
            if ($tmp && is_file($tmp)) {
                @unlink($tmp);
            }
            delete_option($lock);
        }
    }

    private static function valid_font_file(string $file, string $extension, string $magic): bool {
        if (!is_file($file) || !is_readable($file)) { return false; }
        clearstatcache(true, $file);
        $size = filesize($file);
        $minimum = $extension === 'woff2' ? 48 : ($extension === 'woff' ? 44 : 12);
        if ($size < $minimum || $size >= 20 * 1024 * 1024) { return false; }
        $header = file_get_contents($file, false, null, 0, 12);
        if ($header === false || substr($header, 0, 4) !== $magic) { return false; }
        if ($extension === 'woff' || $extension === 'woff2') {
            return unpack('N', substr($header, 8, 4))[1] === $size;
        }
        return true;
    }

    public static function sideload_overrides(array $overrides): array {
        $overrides['test_type'] = false;
        $overrides['mimes'] = array('woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf', 'otf' => 'font/otf');
        return $overrides;
    }

    /** Keep original descriptors; omit an entire face until its sources are local. */
    private static function rewrite(string $css, bool $allow, array &$errors, array &$pending): string {
        $result = '';
        preg_match_all('/@font-face\s*\{([^{}]*)\}/i', $css, $faces);
        foreach ($faces[1] as $face) {
            $valid = true;
            $url_count = preg_match_all('~url\s*\(~i', $face);
            $count = 0;
            $face = preg_replace_callback('~url\(\s*(?:"([^"\r\n]*)"|\'([^\'\r\n]*)\'|([^\s)]+))\s*\)~i', static function ($m) use ($allow, &$valid, &$errors, &$pending) {
                $url = $m[1] !== '' ? $m[1] : (($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? ''));
                if (strpos($url, '//') === 0) {
                    $url = 'https:' . $url;
                }
                list($local, $error) = self::download($url, $allow);
                if ($local === '') {
                    $valid = false;
                    if ($error !== '') {
                        $errors[$url] = $error;
                    } else {
                        $pending[$url] = true;
                    }
                    return '';
                }
                return 'url("' . str_replace(array('"', "\n", "\r", '<', '>'), array('%22', '', '', '%3C', '%3E'), $local) . '")';
            }, $face, -1, $count);
            if ($valid && $count > 0 && $count === $url_count && !preg_match('~[<>]|fonts\.gstatic\.com|fonts\.googleapis\.com|@import~i', $face)) {
                $result .= '@font-face{' . $face . '}';
            } elseif ($valid) {
                $errors['css'] = __('Invalid Google font CSS.', 'themify');
            }
        }
        if (empty($faces[1])) {
            $errors['css'] = __('Google did not return any font faces.', 'themify');
        }
        return $result;
    }

    public static function render_query(string $url, string $family, bool $force = false): string {
        if (!self::trusted_url($url, 'fonts.googleapis.com')) {
            return '';
        }
        $key = hash('sha256', $url);
        $status = self::status();
        $old = $status[$key] ?? array();
        $allow = $force || empty($old['retry_after']) || $old['retry_after'] <= time();
        // v2 raw CSS cache is distinct from the old cache that contained rewritten URLs.
        $cache_key = 'local-v2:' . get_option('themify_google_fonts_cache_generation', 'initial') . ':' . $url;
        $stored = Themify_Storage::get($cache_key, self::CACHE);
        $bundle = $stored ? json_decode($stored, true) : null;
        if (!is_array($bundle) || ($bundle['url'] ?? '') !== $url) { $bundle = null; }
        $css = $bundle['css'] ?? '';
        $known = is_array($bundle) ? ($bundle['files'] ?? array()) : array();
        self::$relative_files += $known;
        $errors = $pending = array();
        if (!$css && $allow && self::budget()) {
            $response = self::request($url, array('limit_response_size' => 2 * 1024 * 1024));
            $error = self::response_error($response);
            if ($error === '' && stripos((string) wp_remote_retrieve_header($response, 'content-type'), 'text/css') !== false) {
                $css = wp_remote_retrieve_body($response);
                if (stripos($css, '@font-face') === false || strlen($css) >= 2 * 1024 * 1024) {
                    $css = '';
                }
            }
            if (!$css) {
                $errors[$url] = $error ?: __('Invalid Google Fonts CSS response.', 'themify');
            }
        }
        if (!$css && !$errors) {
            $pending[$url] = true;
        }
        $output = $css ? self::rewrite($css, $allow, $errors, $pending) : '';
        if ($css) {
            $files = array_filter(self::$relative_files, static function ($url) use ($css) { return strpos($css, $url) !== false || strpos($css, substr($url, 6)) !== false; }, ARRAY_FILTER_USE_KEY);
            $new_bundle = array('url' => $url, 'css' => $css, 'files' => $files);
            if ($new_bundle !== $bundle) { Themify_Storage::set($cache_key, wp_json_encode($new_bundle), MONTH_IN_SECONDS * 6, self::CACHE); }
        }
        if ($errors || $pending) {
            self::mark_incomplete();
            $entry = $old + array('family' => $family, 'url' => $url, 'attempts' => 0, 'retry_after' => 0, 'errors' => array());
            if ($errors && $allow) {
                $entry['attempts']++;
                $delays = array(300, 1800, 3600, 86400);
                $entry['last_attempt'] = time();
                $entry['retry_after'] = time() + $delays[min(3, $entry['attempts'] - 1)];
                $entry['errors'] = array_slice(array_map(static function ($error) { return substr(wp_strip_all_tags($error), 0, 300); }, $errors), 0, 10, true);
            }
            // A budget/lock deferral is not a download failure.
            $entry['pending'] = count($pending);
            if ($entry !== $old) {
                $status = self::status();
                $status[$key] = $entry;
                if (count($status) > 200) {
                    $status = array_slice($status, -200, null, true);
                }
                update_option(self::STATUS, $status, false);
            }
        } elseif ($old) {
            $status = self::status();
            unset($status[$key]);
            update_option(self::STATUS, $status, false);
            self::purge_pages();
        }
        return $output;
    }

    public static function render_requests(array $requests): string {
        $families = array();
        foreach ($requests as $font) {
            if (!is_scalar($font) || !themify_is_safe_google_font_request($font)) { continue; }
            $parts = explode(':', str_replace('+', ' ', (string) $font), 2);
            $name = trim($parts[0]);
            $weights = self::normalize_weights(isset($parts[1]) ? preg_split('/[:,]/', $parts[1]) : array('400'));
            foreach ($weights as $weight) {
                if (preg_match('/^\d{1,4}i?$/', $weight)) {
                    $families[$name][] = $weight;
                    $families[$name][] = substr($weight, -1) === 'i' ? substr($weight, 0, -1) : $weight.'i';
                }
            }
        }
        return self::render($families);
    }

    public static function render(array $families): string {
        $output = '';
        if (!$families) { return $output; }
        themify_get_variable_fonts_axis_metadata();
        $variable = themify_get_variable_fonts_list();
        // Full catalog is bundled; use it to avoid requesting nonexistent italic/weight variants.
        $catalog = self::catalog();
        foreach ($families as $raw => $weights) {
            $name = str_replace('+', ' ', $raw);
            if (isset($variable[$name])) {
                $url = 'https://fonts.googleapis.com/css2?' . themify_get_variable_font_css2_param($name) . '&display=swap';
            } else {
                if (isset($catalog[$name])) {
                    $variants = is_array($catalog[$name]) ? $catalog[$name][1] : array('r');
                    $supported = array_map(static function ($v) { return 'r' === $v ? '400' : ('i' === $v ? '400i' : (string) $v); }, $variants);
                    $weights = array_values(array_intersect(self::normalize_weights($weights), $supported));
                    if (!$weights) {
                        $weights = in_array('400', $supported, true) ? array('400') : array_slice($supported, 0, 1);
                    }
                }
                $weights = array_values(array_unique(array_filter(self::normalize_weights($weights), static function ($v) { return preg_match('/^\d{1,4}i?$/', $v); })));
                sort($weights, SORT_STRING);
                $url = 'https://fonts.googleapis.com/css?family=' . urlencode($name) . ($weights ? ':' . implode(',', $weights) : '') . '&display=swap';
            }
            $output .= self::render_query($url, $name);
        }
        return $output;
    }

    private static function catalog(): array {
        if (self::$catalog === null) {
            self::$catalog = include THEMIFY_DIR . '/google-fonts/google-fonts.php';
        }
        return self::$catalog;
    }

    private static function normalize_weights(array $weights): array {
        $map = array('r' => '400', 'regular' => '400', 'normal' => '400', 'i' => '400i', 'italic' => '400i', 'bold' => '700', 'bolditalic' => '700i');
        return array_map(static function ($v) use ($map) { return $map[$v] ?? (string) $v; }, $weights);
    }

    /** Fallback for Builder pages whose generated stylesheet/font manifest is missing. */
    public static function collect_builder_fonts($data): array {
        if (!is_array($data)) { return array(); }
        $catalog = self::catalog() + themify_get_variable_fonts_list();
        $result = array();
        $walk = static function ($node) use (&$walk, &$result, $catalog) {
            if (!is_array($node)) { return; }
            foreach ($node as $key => $value) {
                if (is_array($value)) { $walk($value); continue; }
                if (!is_string($value)) { continue; }
                // Match actual family values in style settings (including abbreviated module IDs).
                $name = trim($value, " \t\r\n\"'");
                if (isset($catalog[$name]) && (isset($node[$key . '_w']) || preg_match('/font.family|(?:^|_)f_f(?:_|$)/i', (string) $key))) {
                    $weight = $node[$key . '_w'] ?? '400';
                    $result[] = $name . ':' . implode(',', self::normalize_weights(is_scalar($weight) ? explode(',', (string) $weight) : array('400')));
                }
                // Text modules may also contain explicit inline font-family declarations.
                if (stripos($value, 'font-family:') !== false && preg_match_all('/font-family\s*:\s*([^;,<>]+)/i', html_entity_decode($value), $matches)) {
                    foreach ($matches[1] as $family) {
                        $family = trim($family, " \t\r\n\"'");
                        if (isset($catalog[$family])) { $result[] = $family . ':400,700'; }
                    }
                }
            }
        };
        $walk($data);
        return array_values(array_unique($result));
    }

    public static function settings_markup(): string {
        $status = self::status();
        if (!self::enabled() || !$status) {
            return '';
        }
        $failed = array_filter($status, static function ($entry) { return !empty($entry['errors']); });
        $html = '<div class="pushlabel" role="status"><p><strong>' . esc_html($failed ? __('Some Google Fonts could not be downloaded.', 'themify') : __('Google Fonts downloads are pending.', 'themify')) . '</strong><br>' . esc_html__('Themify retries on subsequent uncached requests. Until then, fallback fonts are used for missing font files.', 'themify') . '</p><details><summary>' . esc_html__('View Details', 'themify') . '</summary><ul>';
        foreach ($status as $entry) {
            $html .= '<li><strong>' . esc_html($entry['family']) . '</strong>: ' . esc_html($entry['errors'] ? implode('; ', array_unique($entry['errors'])) : __('Waiting for the next download batch.', 'themify')) . '</li>';
        }
        $html .= '</ul></details><p><a class="button button-outline" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=themify_retry_google_fonts'), 'themify_retry_google_fonts')) . '">' . esc_html__('Retry Downloads', 'themify') . '</a></p></div>';
        return $html;
    }

    public static function retry_action() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'themify'), '', array('response' => 403));
        }
        check_admin_referer('themify_retry_google_fonts');
        if (self::enabled()) {
            foreach (self::status() as $entry) {
                if (!self::budget()) {
                    break;
                }
                self::render_query($entry['url'], $entry['family'], true);
            }
            self::purge_pages(true);
        }
        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit;
    }

    public static function preview_url(): string {
        return self::enabled() && (current_user_can('edit_posts') || current_user_can('edit_theme_options'))
            ? add_query_arg(array('action' => 'themify_local_google_fonts', 'nonce' => wp_create_nonce('themify_local_google_fonts')), admin_url('admin-ajax.php')) : '';
    }

    public static function preview_action() {
        check_ajax_referer('themify_local_google_fonts', 'nonce');
        if (!self::enabled() || (!current_user_can('edit_posts') && !current_user_can('edit_theme_options'))) {
            wp_die('', '', array('response' => 403));
        }
        $fonts = isset($_GET['fonts']) && is_string($_GET['fonts']) ? explode('|', wp_unslash($_GET['fonts'])) : array();
        $families = array();
        foreach (array_slice($fonts, 0, 10) as $font) {
            if (themify_is_safe_google_font_request($font)) {
                $parts = explode(':', $font, 2);
                $name = str_replace('+', ' ', $parts[0]);
                if (isset(self::catalog()[$name]) || isset(themify_get_variable_fonts_list()[$name])) {
                    $families[$name] = array_merge($families[$name] ?? array(), isset($parts[1]) ? explode(',', $parts[1]) : array('400', '700'));
                }
            }
        }
        header('Content-Type: text/css; charset=UTF-8');
        echo self::render($families);
        exit;
    }
}
