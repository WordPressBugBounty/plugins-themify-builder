<?php
/**
 * Template Map
 * 
 * This template can be overridden by copying it to your child_theme_folder/themify-builder/template-map.php.
 *
 * Access original fields: $args['mod_settings']
 * @author Themify
*/

defined( 'ABSPATH' ) || exit;

$mod_name=$args['mod_name'];
$element_id = $args['module_ID'];
$fields_args = $args['mod_settings']+ array(
    'mod_title_map' => '',
    'address_map' => '',
    'latlong_map' => '',
    'zoom_map' => 8,
    'w_map' => '100',
    'w_map_static' => 500,
    'w_map_unit' => '%',
    'h_map' => '300',
    'h_map_unit' => 'px',
    'b_style_map' => 'solid',
    'b_width_map' => '',
    'b_color_map' => '',
    'type_map' => 'ROADMAP',
    'bing_type_map'=>'aerial',
    'azure_type_map' => 'road',
    'scrollwheel_map' => 'disable',
    'draggable_map' => 'enable',
    'map_control' => 'no',
    'draggable_disable_mobile_map' => 'yes',
    'info_window_map' => '',
    'map_provider' => 'google',
    'map_display_type' => 'dynamic',
    'css_map' => '',
    'gmap_id' => '',
    'animation_effect' => ''
);
if ($fields_args['address_map']!=='') {
    $fields_args['address_map'] = preg_replace('/\s+/', ' ', trim($fields_args['address_map']));
}
if ( ! is_string( $fields_args['map_provider'] ) || ! in_array( $fields_args['map_provider'], array( 'google', 'bing', 'azure', 'openstreetmap' ), true ) ) {
    $fields_args['map_provider'] = 'google';
}
if($fields_args['w_map']>100 || (isset($fields_args['unit_w']) && !isset($args['mod_settings']['w_map_unit']) && $fields_args['unit_w']==-1)){
    $fields_args['w_map_unit'] ='px';
}
if(isset($fields_args['unit_h']) && !isset($args['mod_settings']['w_map_unit']) && $fields_args['unit_h']==-1){
    $fields_args['h_map_unit'] ='px';
}

$info_window_map = $fields_args['info_window_map'] === '' ? sprintf('<b>%s</b><br/><p>%s</p>', __('Address', 'themify'), $fields_args['address_map']) : $fields_args['info_window_map'];

$container_class = apply_filters('themify_builder_module_classes', array(
    'module',
    'module-' . $mod_name,
    $element_id, 
    $fields_args['css_map']
), $mod_name, $element_id, $fields_args);

if(!empty($fields_args['global_styles']) && Themify_Builder::$frontedit_active===false){
    $container_class[] = $fields_args['global_styles'];
}
$container_props = apply_filters('themify_builder_module_container_props', self::parse_animation_effect($fields_args,array(
    'class' => implode(' ', $container_class),
    )), $fields_args, $mod_name, $element_id);

$style = '';

// specify border
$b_width_map = preg_replace( '/[^0-9.]/', '', (string) $fields_args['b_width_map'] );
if ( $b_width_map !== '' ) {
    $b_style_map = themify_sanitize_border_style( $fields_args['b_style_map'] );
    if ( $b_style_map !== 'none' ) {
        $style = 'border:' . $b_style_map . ' ' . $b_width_map . 'px';
        if ( $fields_args['b_color_map'] !== '' ) {
            $style .= ' ' . Themify_Builder_Stylesheet::get_rgba_color( $fields_args['b_color_map'] );
        }
    } else {
        $style = 'border:none';
    }
    $style .= ';';
}
$notice='';
$osm_tile_url = '';
$osm_tile_attribution = '';
if ( $fields_args['map_provider'] === 'openstreetmap' ) {
    $osm_tile_url = Themify_Builder_Model::getOsmTileUrl();
    $osm_tile_attribution = apply_filters( 'themify_builder_osm_tile_attribution', '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors &copy; <a href="https://carto.com/attributions">CARTO</a>' );
}
if ( current_user_can( 'manage_options' ) ) {
    $map_key = themify_builder_get( 'setting-' . $fields_args['map_provider'] . '_map_key', 'builder_settings_' . $fields_args['map_provider'] . '_map_key' );
    if ( empty( $map_key ) ) {
        $notice = sprintf( __( 'Missing <a href="%s">API Key</a>', 'themify' ),
            themify_is_themify_theme() ? admin_url( 'admin.php?page=themify#setting-integration-api' ) : admin_url( 'admin.php?page=themify-builder&tab=builder_settings' )
        );
    }
}
self::sticky_element_props($container_props, $fields_args);
?>
<!-- module map -->
<div <?php echo themify_get_element_attributes($container_props); ?>>
    <?php $container_props=$container_class=$args=null; 
    echo Themify_Builder_Component_Module::get_module_title($fields_args,'mod_title_map'),$notice;
    
    if ( $fields_args['map_provider'] === 'google' && $fields_args['map_display_type'] === 'static'): ?>
        <?php
        $map_query = array(
            'key' => (string) Themify_Builder_Model::getMapKey(),
        );
        if ($fields_args['address_map'] !== '' || $fields_args['latlong_map'] !== '') {
            $map_query['center'] = rawurlencode( $fields_args['address_map'] !== '' ? $fields_args['address_map'] : $fields_args['latlong_map'] );
        }
        $map_query['zoom'] = $fields_args['zoom_map'];
        $map_query['maptype'] = strtolower( (string) $fields_args['type_map'] );
        $map_query['size'] = preg_replace('/[^0-9]/', '', (string) $fields_args['w_map_static']) . 'x' . preg_replace('/[^0-9]/', '', (string) $fields_args['h_map']);
        $map_src = add_query_arg( $map_query, 'https://maps.googleapis.com/maps/api/staticmap' );
        echo '<img style="'.esc_attr($style).'" src="' . esc_url( $map_src ) . '">';

    elseif ($fields_args['address_map'] !== '' || $fields_args['latlong_map'] !== ''):

        $style .= 'width:' . themify_sanitize_css_size( $fields_args['w_map'], themify_sanitize_css_unit( $fields_args['w_map_unit'], '%' ) ) . ';';
        $style .= 'height:' . themify_sanitize_css_size( $fields_args['h_map'], themify_sanitize_css_unit( $fields_args['h_map_unit'] ) ) . ';';
        static $mapConnect=false;
        $map_class = 'themify_map';
        if ( Themify_Builder::$frontedit_active === false ) {
            $map_class = 'tf_lazy ' . $map_class;
        }
        if ( $fields_args['map_provider'] !== 'google' ) {
            $map_class .= ' themify_' . $fields_args['map_provider'] . '_map';
        }
        ?>
        <?php if($mapConnect===false && $fields_args['map_provider'] === 'google'):?>
            <?php $mapConnect=true;?>
            <link rel="preconnect" href="https://maps.googleapis.com" crossorigin/>
        <?php endif;?>
        <div<?php if(Themify_Builder::$frontedit_active===false):?> data-lazy="1" <?php endif;?>
            data-map-provider="<?php echo esc_attr( $fields_args['map_provider'] ); ?>"
            <?php if ( $fields_args['map_provider'] === 'google' ) : ?>
                data-mapid="<?php echo esc_attr( $fields_args['gmap_id'] ); ?>"
            <?php endif; ?> 
            data-address="<?php echo esc_attr( $fields_args['address_map'] !== '' ? $fields_args['address_map'] : $fields_args['latlong_map'] ); ?>"
            data-zoom="<?php echo esc_attr( $fields_args['zoom_map'] ); ?>"
            data-type="<?php echo esc_attr( $fields_args['map_provider'] === 'google' ? $fields_args['type_map'] : ( $fields_args['map_provider'] === 'bing' ? $fields_args['bing_type_map'] : ( $fields_args['map_provider'] === 'azure' ? $fields_args['azure_type_map'] : '' ) ) ); ?>"
            data-scroll="<?php echo $fields_args['scrollwheel_map'] === 'enable'; ?>"
            data-drag="<?php echo $fields_args['draggable_map'] === 'enable'; ?>"
            data-mdrag="<?php echo $fields_args['draggable_disable_mobile_map'] === 'yes'; ?>"
            data-control="<?php echo $fields_args['map_control'] === 'no'; ?>"
            <?php if ( $fields_args['map_provider'] === 'openstreetmap' ) : ?>
            data-tile-url="<?php echo esc_attr( $osm_tile_url ); ?>"
            data-tile-attribution="<?php echo esc_attr( $osm_tile_attribution ); ?>"
            <?php endif; ?>
            class="<?php echo esc_attr( $map_class ); ?>"
            style="<?php echo esc_attr( themify_sanitize_inline_css( $style ) ); ?>"
            data-info-window="<?php  esc_attr_e($info_window_map); ?>"
            data-reverse-geocoding="<?php echo empty($fields_args['address_map']) && !empty($fields_args['latlong_map']) ?>">
        </div>
    <?php endif; ?>
</div>
<!-- /module map -->
