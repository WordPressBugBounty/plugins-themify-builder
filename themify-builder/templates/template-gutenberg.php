<?php
defined('ABSPATH') || exit;

$mod_name = $args['mod_name'];
$element_id = $args['module_ID'];
$fields_args = $args['mod_settings'] + array('block_content' => '', 'custom_css_gutenberg' => '', 'background_repeat' => '');
$container_class = apply_filters('themify_builder_module_classes', array('module', 'module-' . $mod_name, $element_id, $fields_args['custom_css_gutenberg'], $fields_args['background_repeat']), $mod_name, $element_id, $fields_args);
if (!empty($fields_args['global_styles']) && Themify_Builder::$frontedit_active === false) {
    $container_class[] = $fields_args['global_styles'];
}
$container_props = apply_filters('themify_builder_module_container_props', self::parse_animation_effect($fields_args, array('class' => implode(' ', $container_class))), $fields_args, $mod_name, $element_id);
self::sticky_element_props($container_props, $fields_args);
?>
<div <?php echo themify_get_element_attributes($container_props); ?>>
    <?php
    do_action('themify_builder_before_template_content_render');
    if (is_string($fields_args['block_content'])) {
        echo Themify_Builder_Blocks::render($fields_args['block_content'], $args['builder_id']); // Native WordPress block output.
    }
    if (Themify_Builder::$frontedit_active && $fields_args['block_content'] === '') {
        echo '<p>' . esc_html__('Edit Gutenberg Block', 'themify') . '</p>';
    }
    do_action('themify_builder_after_template_content_render');
    ?>
</div>
