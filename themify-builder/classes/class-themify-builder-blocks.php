<?php
/** Gutenberg bridge. Editor dependencies are only loaded in the authenticated editor frame. */
defined('ABSPATH') || exit;

final class Themify_Builder_Blocks {
    public static function enabled(): bool {
        return function_exists('get_block_editor_settings') && class_exists('WP_Block_Editor_Context') && class_exists('WP_Block_Type_Registry')
            && !themify_builder_check('setting-page_builder_disable_gutenberg_blocks', 'builder_disable_gutenberg_blocks');
    }

    private static function denied(string $name): bool {
        // Editor/site entities, recursive Builder content and unrestricted shortcode execution.
        return strpos($name, 'themify-builder/') === 0 || in_array($name, array(
            'core/block', 'core/pattern', 'core/post-content', 'core/template-part', 'core/navigation',
            'core/shortcode', 'core/legacy-widget', 'core/widget-group', 'core/freeform',
        ), true);
    }

    public static function allowed(int $post_id): array {
        if (!self::enabled() || !$post_id || !current_user_can('edit_post', $post_id)) {
            return array();
        }
        $context = new WP_Block_Editor_Context(array('post' => get_post($post_id)));
        $allowed = get_allowed_block_types($context);
        $result = array();
        foreach (WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type) {
            if (!self::denied($name) && !apply_filters('themify_builder_block_excluded', false, $name, $post_id) && ($allowed === true || (is_array($allowed) && in_array($name, $allowed, true)))) {
                $result[$name] = $type;
            }
        }
        return $result;
    }

    public static function panel(int $post_id): array {
        $result = array();
        foreach (self::allowed($post_id) as $name => $type) {
            if ((isset($type->supports['inserter']) && !$type->supports['inserter']) || !empty($type->parent) || !empty($type->ancestor)) {
                continue;
            }
            $result['gb-' . md5($name)] = array(
                'name' => esc_html($type->title ?: $name),
                'blockName' => $name,
                'blockCategory' => $type->category ?: '',
            );
        }
        return $result;
    }

    // Apply to all Builder saves and to unsaved AJAX previews. Preserve native serialized markup.
    public static function sanitize($content, bool $kses): string {
        if (!is_string($content) || $content === '') {
            return '';
        }
        $stack = parse_blocks($content);
        while ($stack) {
            $block = array_pop($stack);
            if (!empty($block['blockName']) && self::denied($block['blockName'])) {
                return '';
            }
            foreach ($block['innerBlocks'] ?? array() as $inner) {
                $stack[] = $inner;
            }
        }
        if ($kses) {
            // WordPress's block-aware KSES handles comment attributes as well as HTML.
            $content = wp_kses_post($content);
        }
        return $content;
    }

    public static function render(string $content, $builder_id = 0): string {
        static $depth = 0;
        if ($depth >= 5 || $content === '') {
            return '';
        }
        $content = self::sanitize($content, Themify_Builder::$frontedit_active && !current_user_can('unfiltered_html'));
        if ($content === '') {
            return '';
        }
        ++$depth;
        global $post;
        $previous_post = $post;
        $restore_post = false;
        // AJAX Builder previews have no main-loop post context.
        if (Themify_Builder::$frontedit_active && is_numeric($builder_id) && get_post((int) $builder_id)) {
            $post = get_post((int) $builder_id);
            $restore_post = true;
        }
        try {
            // Unlike do_blocks(), this does not modify the outer the_content/wpautop filter.
            $html = '';
            foreach (parse_blocks($content) as $block) {
                $html .= render_block($block);
            }
            return $html;
        } finally {
            if ($restore_post) { $post = $previous_post; }
            --$depth;
        }
    }

    public static function editor(): void {
        $id = isset($_GET['post']) && is_scalar($_GET['post']) ? absint($_GET['post']) : 0;
        $mode = isset($_GET['mode']) && $_GET['mode'] === 'frontend' ? 'frontend' : 'backend';
        if (!self::enabled() || !$id || !current_user_can('edit_post', $id) || !get_post($id)
            || Themify_Builder_Model::is_builder_disabled_for_post_type(get_post_type($id))
            || ($mode === 'frontend' ? !Themify_Access_Role::check_access_frontend($id) : !Themify_Access_Role::check_access_backend($id))) {
            wp_die(esc_html__('You cannot edit Gutenberg blocks for this post.', 'themify'), '', array('response' => 403));
        }
        check_admin_referer('tb_block_editor_' . $id . '_' . $mode);
        // This is a standalone editor document, not a regular Themify page.
        // The defer filter rewrites the complete script tag (including inline JSON).
        remove_filter('script_loader_tag', 'themify_defer_js', 11);
        $GLOBALS['concatenate_scripts'] = false;
        $GLOBALS['compress_scripts'] = false;
        $GLOBALS['compress_css'] = false;
        global $post, $post_type, $typenow;
        $post = get_post($id);
        $post_type = $typenow = $post->post_type;
        // admin-post.php does not initialize the regular post editor screen.
        set_current_screen($post_type);
        get_current_screen()->is_block_editor(true);
        // Do not initialize the outer Builder inside its own native block editor.
        remove_action('enqueue_block_editor_assets', array('Themify_Builder_Gutenberg', 'enqueue_editor_scripts'));
        // Make post-editor helpers available even on custom admin endpoints.
        require_once ABSPATH . 'wp-admin/includes/post.php';
        setup_postdata($post);
        $context = new WP_Block_Editor_Context(array('name' => 'core/edit-post', 'post' => $post));
        $allowed = array_keys(self::allowed($id));
        $settings = get_block_editor_settings(array('allowedBlockTypes' => $allowed), $context);
        $settings['allowedBlockTypes'] = $allowed;
        $settings['hasFixedToolbar'] = true;
        $settings['supportsLayout'] = true;
        $settings['canUserUseUnfilteredHTML'] = current_user_can('unfiltered_html');
        $catalog = isset($_GET['catalog']) && $_GET['catalog'] === '1';
        if (current_user_can('upload_files')) {
            wp_enqueue_media(array('post' => $id));
        }
        wp_enqueue_style('wp-components');
        wp_enqueue_style('wp-block-editor');
        wp_enqueue_style('wp-edit-blocks');
        wp_enqueue_style('wp-block-library');
        wp_enqueue_style('wp-format-library');
        wp_enqueue_style('tb-block-editor-frame', THEMIFY_BUILDER_URI . '/css/editor/components/block-editor.css', array(), Themify_Enqueue_Assets::get_version(THEMIFY_BUILDER_URI . '/css/editor/components/block-editor.css', THEMIFY_VERSION, true));
        wp_enqueue_script('wp-editor');
        wp_enqueue_script('wp-core-data');
        wp_enqueue_script('wp-api-fetch');
        wp_enqueue_script('wp-block-library');
        wp_enqueue_script('wp-format-library');
        if (function_exists('get_block_editor_server_block_settings')) {
            wp_add_inline_script('wp-blocks', 'wp.blocks.unstable__bootstrapServerSideBlockDefinitions && wp.blocks.unstable__bootstrapServerSideBlockDefinitions(' . wp_json_encode(get_block_editor_server_block_settings(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');', 'after');
        }
        wp_add_inline_script('wp-block-library', 'if (!wp.blocks.getBlockType("core/paragraph") && typeof wp.blockLibrary.registerCoreBlocks === "function") { wp.blockLibrary.registerCoreBlocks(); }', 'after');
        // Give plugins their usual editor registration hooks in this isolated document.
        do_action('enqueue_block_assets');
        do_action('enqueue_block_editor_assets');
        // admin_init already enqueued these for the normal WordPress admin UI.
        wp_dequeue_script('themify-builder-gutenberg-block');
        wp_dequeue_script('themify-builder-page-loader');
        wp_dequeue_script('themify-main-script');
        wp_enqueue_script('tb-block-editor-frame', THEMIFY_BUILDER_URI . '/js/editor/block-editor-frame.js', array('wp-block-library', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-element', 'wp-dom-ready', 'wp-format-library', 'wp-media-utils', 'wp-hooks', 'wp-i18n', 'wp-editor', 'wp-core-data', 'wp-api-fetch'), Themify_Enqueue_Assets::get_version(THEMIFY_BUILDER_URI . '/js/editor/block-editor-frame.js', THEMIFY_VERSION, true), true);
        wp_add_inline_script('tb-block-editor-frame', 'window.tbBlockEditorConfig = ' . wp_json_encode(array(
            'settings' => $settings,
            'allowed' => $allowed,
            'categories' => get_block_categories($context),
            'postId' => $id,
            'postType' => $post_type,
            'catalog' => $catalog,
            'canEditSite' => current_user_can('manage_options'),
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
        nocache_headers();
        send_frame_options_header();
        header('Content-Type: text/html; charset=' . get_option('blog_charset'));
        ?>
        <!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php esc_html_e('Gutenberg Block Editor', 'themify'); ?></title>
        <?php wp_print_inline_script_tag('Object.assign(window, ' . wp_json_encode(array(
            'ajaxurl' => admin_url('admin-ajax.php', 'relative'),
            'pagenow' => get_current_screen()->id,
            'typenow' => $post_type,
        ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');');
        wp_print_styles(); ?></head>
        <body class="wp-core-ui block-editor-page"><div id="tb-block-editor" class="tb-block-editor"></div>
        <?php if (current_user_can('upload_files')) { wp_print_media_templates(); }
        // Run the admin footer lifecycle BEFORE printing any queued scripts.
        // WooCommerce attaches wcSettings here (priority 1), before core prints
        // scripts (priority 10). Printing the queue earlier loses this data.
        $has_footer_printer = has_action('admin_print_footer_scripts', '_wp_footer_scripts') !== false;
        do_action('admin_print_footer_scripts');
        if (!$has_footer_printer) {
            print_footer_scripts();
        } ?></body></html>
        <?php
        exit;
    }
}
