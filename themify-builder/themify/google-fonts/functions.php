<?php

if( ! function_exists( 'themify_get_google_font_lists' ) ) :

/**
 * Get google font lists
 * @return array
 */
function themify_get_google_font_lists() {
    return (defined( 'THEMIFY_GOOGLE_FONTS' ) && THEMIFY_GOOGLE_FONTS != true)?array():include( themify_get_google_fonts_file() );
}

/**
 * Return file to use depending if user selected Recommended or Full list in theme settings.
 *
 * @since 2.1.7
 *
 * @return string
 */
function themify_get_google_fonts_file() {
    static $url=null;
    if($url===null){
        $url = 'google-fonts';
        if(!apply_filters( 'themify_google_fonts_full_list', ('full' === themify_get( 'setting-webfonts_list',false,true )) ) ){
            $url.='-recommended';
        }

        /**
         * Filters the file loaded.
         * Useful for recovery in case user loaded Full List and their server can't manage it.
         * @param string $fonts
         */
        $url= apply_filters( 'themify_google_fonts_file',dirname( __FILE__ ).'/'. $url.'.php' );
    }
    return $url;
}

function themify_get_variable_fonts_list() {
    $fonts = array(
        'Advent Pro'          => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Anek Latin'          => [ 100, 200, 300, 'r', 500, 600, 700, 800 ],
        'Anybody'             => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Archivo'             => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Asap'                => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'BioRhyme'            => [ 200, 300, 'r', 500, 600, 700, 800 ],
        'Bricolage Grotesque' => [ 200, 300, 'r', 500, 600, 700, 800 ],
        'Cabin'               => [ 'r', 500, 600, 700, 'i', '500i', '600i', '700i' ],
        'DynaPuff'            => [ 'r', 500, 600, 700 ],
        'Encode Sans'         => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900 ],
        'Fredoka'             => [ 300, 'r', 500, 600, 700 ],
        'Georama'             => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Google Sans Flex'    => [ 1, 100, 200, 300, 'r', 500, 600, 700, 800, 900, 1000 ],
        'Hubot Sans'          => [ 200, 300, 'r', 500, 600, 700, 800, 900, '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'IBM Plex Sans'       => [ 100, 200, 300, 'r', 500, 600, 700, '100i', '200i', '300i', 'i', '500i', '600i', '700i' ],
        'Inconsolata'         => [ 200, 300, 'r', 500, 600, 700, 800, 900 ],
        'Inter'               => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Montserrat'          => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Roboto Flex'         => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, 1000 ],
        'Instrument Sans'     => [ 'r', 500, 600, 700, 'i', '500i', '600i', '700i' ],
        'Kalnia'              => [ 100, 200, 300, 'r', 500, 600, 700 ],
        'League Gothic'       => [ 'r' ],
        'M PLUS Code Latin'   => [ 100, 200, 300, 'r', 500, 600, 700 ],
        'Martian Mono'        => [ 100, 200, 300, 'r', 500, 600, 700, 800 ],
        'Merriweather'        => [ 300, 'r', 500, 600, 700, 800, 900, '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Mona Sans'           => [ 200, 300, 'r', 500, 600, 700, 800, 900, '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Mozilla Headline'    => [ 200, 300, 'r', 500, 600, 700 ],
        'Noto Sans'           => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Noto Serif'          => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Noto Serif Display'  => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Noto Sans Mono'      => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900 ],
        'Nunito Sans'         => [ 200, 300, 'r', 500, 600, 700, 800, 900, 1000, '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i', '1000i' ],
        'Open Sans'           => [ 300, 'r', 500, 600, 700, 800, '300i', 'i', '500i', '600i', '700i', '800i' ],
        'Pathway Extreme'     => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Playfair'            => [ 300, 'r', 500, 600, 700, 800, 900, '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Pliant'              => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Roboto'              => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Roboto Serif'        => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Saira'               => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Saira Stencil'       => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Science Gothic'      => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900 ],
        'Sour Gummy'          => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Special Gothic'      => [ 'r', 500, 600, 700 ],
        'Strichpunkt Sans'    => [ 'r', 500, 600, 700, 800, 900 ],
        'Tektur'              => [ 'r', 500, 600, 700, 800, 900 ],
        'TikTok Sans'         => [ 300, 'r', 500, 600, 700, 800, 900 ],
        'Tourney'             => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
        'Trispace'            => [ 100, 200, 300, 'r', 500, 600, 700, 800 ],
        'Truculenta'          => [ 100, 200, 300, 'r', 500, 600, 700, 800, 900 ],
        'Ubuntu Sans'         => [ 100, 200, 300, 'r', 500, 600, 700, 800, '100i', '200i', '300i', 'i', '500i', '600i', '700i', '800i' ],
        'Zalando Sans'        => [ 200, 300, 'r', 500, 600, 700, 800, 900, '200i', '300i', 'i', '500i', '600i', '700i', '800i', '900i' ],
    );
    // Extend the bundled list using cached Google axis metadata only. No HTTP request here.
    $axes = get_transient('themify_var_fonts_axes_v2');
    if (is_array($axes) && $axes) {
        static $catalog = null;
        if ($catalog === null) { $catalog = include __DIR__ . '/google-fonts.php'; }
        foreach ($axes as $name => $axis) {
            if (!isset($catalog[$name])) { continue; }
            $variants = is_array($catalog[$name]) ? $catalog[$name][1] : array('r');
            if (!empty($variants)) { $fonts[$name] = $variants; }
        }
    }
    return apply_filters('themify_variable_fonts_list', $fonts);
}

/** Refresh only on font loading/editor requests, with a short failure cooldown. */
function themify_get_variable_fonts_axis_metadata(): array {
    $cached = get_transient('themify_var_fonts_axes_v2');
    if (is_array($cached)) { return $cached; }
    $ranges = array();
    $response = wp_safe_remote_get('https://fonts.google.com/metadata/fonts', array(
        'timeout' => 3,
        'redirection' => 0,
        'sslverify' => true,
        'limit_response_size' => 20 * 1024 * 1024,
        'user-agent' => 'Mozilla/5.0 (compatible; Themify/1.0)',
    ));
    if (!is_wp_error($response) && 200 === (int) wp_remote_retrieve_response_code($response)) {
        $body = wp_remote_retrieve_body($response);
        if (strpos($body, ")]}'") === 0) { $body = substr($body, strpos($body, "\n") + 1); }
        $data = json_decode($body, true);
        foreach ($data['familyMetadataList'] ?? array() as $family) {
            if (empty($family['family']) || empty($family['axes'])) { continue; }
            foreach ($family['axes'] as $axis) {
                if (!in_array($axis['tag'] ?? '', array('wdth', 'wght'), true) || !is_numeric($axis['min'] ?? null) || !is_numeric($axis['max'] ?? null) || $axis['min'] >= $axis['max']) { continue; }
                $ranges[$family['family']][$axis['tag']] = array((float) $axis['min'], (float) $axis['max']);
            }
        }
    }
    set_transient('themify_var_fonts_axes_v2', $ranges, $ranges ? WEEK_IN_SECONDS : 300);
    return $ranges;
}

function themify_get_variable_fonts_wdth_ranges() {
    $ranges = array();
    foreach (themify_get_variable_fonts_axis_metadata() as $name => $axes) {
        if (isset($axes['wdth'])) { $ranges[$name] = $axes['wdth']; }
    }
    return array_intersect_key($ranges, themify_get_variable_fonts_list());
}

function themify_get_variable_font_css2_param( string $name ): string {
    $metadata = themify_get_variable_fonts_axis_metadata();
    $fonts = themify_get_variable_fonts_list();
    $weights = array(0 => array(), 1 => array());
    foreach ($fonts[$name] ?? array('r') as $variant) {
        $variant = (string) $variant;
        $italic = substr($variant, -1) === 'i' ? 1 : 0;
        $value = $italic ? substr($variant, 0, -1) : $variant;
        $weights[$italic][] = is_numeric($value) ? (int) $value : 400;
    }
    $wdth = themify_get_variable_fonts_wdth_ranges();
    $width = isset($wdth[$name]) ? $wdth[$name] : null;
    $italic_axis = !empty($weights[1]);
    $weight_axis = count(array_unique(array_merge($weights[0], $weights[1]))) > 1 || !in_array(400, array_merge($weights[0], $weights[1]), true);
    if (isset($metadata[$name]['wght'])) { $weight_axis = true; }
    $axes = array();
    if ($italic_axis) { $axes[] = 'ital'; }
    if ($width) { $axes[] = 'wdth'; }
    if ($weight_axis) { $axes[] = 'wght'; }
    $family = 'family=' . urlencode($name);
    if (!$axes) { return $family; }
    $rows = array();
    foreach ($weights as $italic => $values) {
        if (!$values) { continue; }
        $row = array();
        if ($italic_axis) { $row[] = $italic; }
        if ($width) { $row[] = $width[0] == $width[1] ? $width[0] : $width[0].'..'.$width[1]; }
        if ($weight_axis) {
            $min = min($values); $max = max($values);
            if (isset($metadata[$name]['wght'])) {
                list($axis_min, $axis_max) = $metadata[$name]['wght'];
                // Use the axis boundaries for a known variable range; retain separate style ranges when they differ.
                if ($min !== $max && (!$weights[0] || !$weights[1] || (min($weights[0]) === min($weights[1]) && max($weights[0]) === max($weights[1])))) {
                    $min = $axis_min; $max = $axis_max;
                } else {
                    $min = max($axis_min, min($axis_max, $min));
                    $max = max($axis_min, min($axis_max, $max));
                }
            }
            $row[] = $min == $max ? $min : $min.'..'.$max;
        }
        $rows[] = implode(',', $row);
    }
    return $family . ':' . implode(',', $axes) . '@' . implode(';', $rows);
}

function themify_get_variable_font_css2_params(): array {
    themify_get_variable_fonts_axis_metadata();
    $params = array();
    foreach (array_keys(themify_get_variable_fonts_list()) as $name) {
        $params[$name] = themify_get_variable_font_css2_param($name);
    }
    return $params;
}

/**
 * Returns a list of Google Web Fonts
 * @return array
 * @since 1.5.6
 */
function themify_get_google_web_fonts_list() {
    $google_fonts_list = array(
        array( 'value' => '', 'name' => '' )
    );
    $variable_fonts = themify_get_variable_fonts_list();
    foreach ( $variable_fonts as $k => $variants ) {
        $google_fonts_list[] = array(
            'value' => $k,
            'name' => $k,
            'variant' => $variants,
            'variable' => true
        );
    }
    $google_fonts_list[] = array(
        'value' => '',
        'name' => '--- ' . __( 'Google Fonts', 'themify' ) . ' ---'
    );
    $fonts = themify_get_google_font_lists();
    foreach ( $fonts as $k=>$f ) {
        if (isset($variable_fonts[$k])) { continue; }
        $google_fonts_list[] = array(
            'value' => $k,
            'name' => $k,
            'variant' => is_array( $f ) ? $f[1] : array()
        );
    }

    return apply_filters( 'themify_get_google_web_fonts_list', $google_fonts_list );
}

/**
 * Returns a list of web safe fonts
 * @param bool $only_names Whether to return only the array keys or the values as well
 * @return mixed|void
 * @since 1.0.0
 */
function themify_get_web_safe_font_list( $only_names = false ) {
    $web_safe_font_names = array(
        "Arial, Helvetica, sans-serif",
        "Verdana, Geneva, sans-serif",
        "Georgia, 'Times New Roman', Times, serif",
        "'Times New Roman', Times, serif",
        "Tahoma, Geneva, sans-serif",
        "'Trebuchet MS', Arial, Helvetica, sans-serif",
        "Palatino, 'Palatino Linotype', 'Book Antiqua', serif",
        "'Lucida Sans Unicode', 'Lucida Grande', sans-serif"
    );

    if( ! $only_names ) {
        $web_safe_fonts = array(
            array( 'value' => 'default', 'name' => '', 'selected' => true ),
            array( 'value' => '', 'name' => '--- '.__( 'Web Safe Fonts', 'themify' ) . ' ---' )
        );

        foreach( $web_safe_font_names as $font ) {
            $web_safe_fonts[] = array(
                'value' => $font,
                'name' => $font
            );
        }
    } else {
        $web_safe_fonts = $web_safe_font_names;
    }

    return apply_filters( 'themify_get_web_safe_font_list', $web_safe_fonts );
}

endif;