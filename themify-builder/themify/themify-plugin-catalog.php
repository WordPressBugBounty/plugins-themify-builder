<?php
/**
 * Shared native catalog for plugin dependency discovery.
 *
 * @package Themify
 */
defined('ABSPATH') || exit;

function themify_get_known_plugin_info( $name = '' ) {
    $plugins = array(
        'builder-ab-image'          => array(
            'name' => __( 'Builder A/B Image', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/ab-image.jpg',
            'desc' => 'Compare 2 images side by side',
            'page' => 'https://themify.me/addons/ab-image',
            'path' => 'builder-ab-image/init.php',
        ),
        'builder-audio'             => array(
            'name' => __( 'Builder Audio', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/audio.jpg',
            'desc' => 'Elegant audio playlist',
            'page' => 'https://themify.me/addons/audio',
            'path' => 'builder-audio/init.php'
        ),
        'builder-button'            => array(
            'name' => __( 'Builder Button Pro', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/button.jpg',
            'desc' => 'Custom designed action buttons',
            'page' => 'https://themify.me/addons/button',
            'path' => 'builder-button/init.php'
        ),
        'builder-contact'           => array(
            'name' => __( 'Builder Contact', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/contact.jpg',
            'desc' => 'Simple contact form',
            'page' => 'https://themify.me/addons/contact',
            'path' => 'builder-contact/init.php'
        ),
        'builder-countdown'         => array(
            'name' => __( 'Builder Countdown', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/countdown.jpg',
            'desc' => 'Count down events and promotions',
            'page' => 'https://themify.me/addons/countdown',
            'path' => 'builder-countdown/init.php'
        ),
        'builder-counter'           => array(
            'name' => __( 'Builder Counter', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/counter.jpg',
            'desc' => 'Animated circles and number counters',
            'page' => 'https://themify.me/addons/counter',
            'path' => 'builder-counter/init.php'
        ),
        'builder-fittext'           => array(
            'name' => __( 'Builder FitText', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/fittext.jpg',
            'desc' => 'Auto fit text in the container',
            'page' => 'https://themify.me/addons/fittext',
            'path' => 'builder-fittext/init.php'
        ),
        'builder-image-pro'         => array(
            'name' => __( 'Builder Image Pro', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/image-pro.jpg',
            'desc' => 'Beautify images with image filters, color/image overlay, and animation effects',
            'page' => 'https://themify.me/addons/image-pro',
            'path' => 'builder-image-pro/init.php'
        ),
        'builder-infinite-posts'    => array(
            'name' => __( 'Builder Infinite Posts', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/infinite-posts.jpg',
            'desc' => 'Display posts in infinite scrolling on parallax, grid, overlay, or list view',
            'page' => 'https://themify.me/addons/infinite-posts',
            'path' => 'builder-infinite-posts/init.php'
        ),
        'builder-bar-chart'        => array(
            'name' => __( 'Builder Bat Chart', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/bar-chart.jpg',
            'desc' => 'Display bar graphs',
            'page' => 'https://themify.me/addons/bar-chart',
            'path' => 'builder-bar-chart/init.php'
        ),
        'builder-maps-pro'          => array(
            'name' => __( 'Builder Maps Pro', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/maps-pro.jpg',
            'desc' => 'Multiple markers, custom icons, tooltips, and 40+ map styles',
            'page' => 'https://themify.me/addons/maps-pro',
            'path' => 'builder-maps-pro/init.php'
        ),
        'builder-pie-chart'         => array(
            'name' => __( 'Builder Pie Chart', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/pie-chart.jpg',
            'desc' => '',
            'page' => 'https://themify.me/addons/pie-chart',
            'path' => 'builder-pie-chart/init.php'
        ),
        'builder-pointers'          => array(
            'name' => __( 'Builder Pointers', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/pointers.jpg',
            'desc' => 'Highlight certain areas of your image',
            'page' => 'https://themify.me/addons/pointers',
            'path' => 'builder-pointers/init.php'
        ),
        'builder-pricing-table'     => array(
            'name' => __( 'Builder Pricing Table', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/pricing-table.jpg',
            'desc' => 'Beautiful and responsive pricing table addon',
            'page' => 'https://themify.me/addons/pricing-table',
            'path' => 'builder-pricing-table/init.php'
        ),
        'builder-progress-bar'      => array(
            'name' => __( 'Builder Progress Bar', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/progress-bar.jpg',
            'desc' => 'Animated bars based on input percentage',
            'page' => 'https://themify.me/addons/progress-bar',
            'path' => 'builder-progress-bar/init.php'
        ),
        'builder-slider-pro'        => array(
            'name' => __( 'Builder Slider Pro', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/slider-pro.jpg',
            'desc' => 'Make stunning sliders with transition and animation effects',
            'page' => 'https://themify.me/addons/slider-pro',
            'path' => 'builder-slider-pro/init.php'
        ),
        'builder-tiles'             => array(
            'name' => __( 'Builder Tiles', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/tiles.jpg',
            'desc' => 'Drag & drop tiles to create Windows 8 Metro layouts',
            'page' => 'https://themify.me/addons/tiles',
            'path' => 'builder-tiles/init.php'
        ),
        'builder-timeline'          => array(
            'name' => __( 'Builder Timeline', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/timeline.jpg',
            'desc' => 'Display content in a timeline-styled layouts',
            'page' => 'https://themify.me/addons/timeline',
            'path' => 'builder-timeline/init.php'
        ),
        'builder-typewriter'        => array(
            'name' => __( 'Builder Typewriter', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/typewriter.jpg',
            'desc' => 'Display your text with eye-catching typing animation',
            'page' => 'https://themify.me/addons/typewriter',
            'path' => 'builder-typewriter/init.php'
        ),
        'builder-woocommerce'       => array(
            'name' => __( 'Builder WooCommerce', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/woocommerce.jpg',
            'desc' => 'Show WooCommerce products anywhere in the Builder',
            'page' => 'https://themify.me/addons/woocommerce',
            'path' => 'builder-woocommerce/init.php'
        ),
        'contact-form-7'            => array(
            'name' => __( 'Contact Form 7', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/ab-image.jpg',
            'desc' => '',
            'page' => 'https://wordpress.org/plugins/contact-form-7/',
            'path' => 'contact-form-7/wp-contact-form-7.php',
            'wp_hosted'=>true
        ),
        'themify-portfolio-post'    => array(
            'name' => __( 'Portfolio Posts', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/ab-image.jpg',
            'desc' => '',
            'page' => 'https://wordpress.org/plugins/themify-portfolio-post/',
            'path' => 'themify-portfolio-post/themify-portfolio-post.php',
            'wp_hosted'=>true
        ),
        'mailchimp-for-wp'          => array(
            'name' => __( 'MailChimp for WordPress', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/ab-image.jpg',
            'desc' => '',
            'page' => 'https://wordpress.org/plugins/mailchimp-for-wp/',
            'path' => 'mailchimp-for-wp/mailchimp-for-wp.php',
            'wp_hosted'=>true
        ),
        'woocommerce'               => array(
            'name' => __( 'WooCommerce', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/ab-image.jpg',
            'desc' => '',
            'page' => 'https://wordpress.org/plugins/woocommerce/',
            'path' => 'woocommerce/woocommerce.php',
            'wp_hosted'=>true
        ),
        'themify-wc-product-filter' => array(
            'name' => __( 'Themify Product Filter', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/ab-image.jpg',
            'desc' => '',
            'page' => 'https://themify.me/themify-product-filter',
            'path' => 'themify-wc-product-filter/themify-wc-product-filter.php'
        ),
        'themify-shortcodes' => array(
            'name' => __( 'Themify Shortcodes', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/themify-shortcodes.jpg',
            'desc' => '',
            'page' => 'https://wordpress.org/plugins/themify-shortcodes/',
            'path' => 'themify-shortcodes/init.php',
            'wp_hosted'=>true
        ),
        'themify-event-post' => array(
            'name' => __( 'Themify Event Post', 'themify' ),
            'image' => 'https://themify.me/wp-content/product-img/addons/themify-shortcodes.jpg',
            'desc' => '',
            'page' => 'https://wordpress.org/plugins/themify-event-post/',
            'path' => 'themify-event-post/themify-event-post.php',
            'wp_hosted'=>true
        ),
        'learnpress' => array(
            'name' => __( 'LearnPress', 'themify' ),
            'image' => 'https://ps.w.org/learnpress/assets/icon-256x256.png',
            'desc' => '',
            'page' => 'https://wordpress.org/plugins/learnpress/',
            'path' => 'learnpress/learnpress.php',
            'wp_hosted'=>true
        ),
        'themify-store-locator'=>array(
            'name' => __( 'Themify Store Locator', 'themify' ),
            'image' => 'https://themify.me/wp-content/uploads/2016/12/store-locator-blog-image.jpg',
            'desc' => '',
            'page' => 'https://wordpress.org/plugins/themify-store-locator/',
            'path' => 'themify-store-locator/store_locator.php',
            'wp_hosted'=>true
        ),
        'themify-updater' => array(
            'name' => __( 'Themify Updater', 'themify' ),
            'image' => '',
            'desc' => '',
            'page' => 'https://themify.me/docs/themify-updater-documentation',
            'path' => 'themify-updater/themify-updater.php'
        ),
        'give' => array(
            'name' => __( 'Give', 'themify' ),
            'image' => 'https://ps.w.org/give/assets/icon-256x256.jpg',
            'desc' => '',
            'page' => 'https://wordpress.org/plugins/give/',
            'path' => 'give/give.php',
            'wp_hosted'=>true
        ),
    );
    return $name===''?$plugins:(isset( $plugins[$name] )?$plugins[$name]:false);
}
