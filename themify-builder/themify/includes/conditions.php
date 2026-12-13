<?php

$post_types = apply_filters( 'themify_hooks_visibility_post_types', get_post_types( array( 'public' => true ) ) );
unset( $post_types['page'], $post_types['attachment'] );
$post_types = array_filter( array_map( 'get_post_type_object', $post_types ) );

$taxonomies = apply_filters( 'themify_hooks_visibility_taxonomies', get_taxonomies( array( 'public' => true ) ) );
$taxonomies = array_filter( array_map( 'get_taxonomy', $taxonomies ) );
?>

<div id="themify_lightbox_visibility" class="themify_lightbox_visibility themify-admin-lightbox tf_clearfix" style="display: none;">
    <h3 class="themify_lightbox_title"><?php _e( 'Condition', 'themify' ) ?></h3>
    <div class="close_lightbox tf_close"></div>
    <div class="lightbox_container">
        <form id="visibility-tabs" class="ui-tabs">
            <ul class="tf_clearfix">
                <li><a href="#visibility-tab-general" data-type="static:general"><?php _e( 'General', 'themify' ) ?></a></li>
                <li><a href="#visibility-tab-pages"><?php _e( 'Pages', 'themify' ) ?></a></li>
                <li><a href="#visibility-tab-categories-singles"><?php _e( 'Has Term', 'themify' ) ?></a></li>
                <li><a href="#visibility-tab-categories" data-type="tax:category"><?php _e( 'Categories', 'themify' ) ?></a></li>
                <li><a href="#visibility-tab-post-types"><?php _e( 'Post Types', 'themify' ) ?></a></li>
                <li><a href="#visibility-tab-taxonomies"><?php _e( 'Taxonomies', 'themify' ) ?></a></li>
                <?php if ( themify_is_woocommerce_active() ) : ?><li><a href="#visibility-tab-wc" data-type="static:wc"><?php _e( 'WooCommerce', 'themify' ) ?></a></li><?php endif; ?>
                <li><a href="#visibility-tab-userroles" data-type="static:roles"><?php _e( 'User Roles', 'themify' ) ?></a></li>
            </ul>

            <div id="visibility-tab-general" class="themify-visibility-options tf_clearfix">
                <div class="themify-visibility-tabs-heading">
                    <div class="themify-visibility-items-search">
                        <input type="search" placeholder="<?php esc_attr_e( 'Search', 'themify' ); ?>" aria-label="<?php esc_attr_e( 'Search conditions', 'themify' ); ?>" autocomplete="off" />
                    </div>
                </div>
                <div class="themify-visibility-items-inner"></div>
            </div>

            <div id="visibility-tab-pages" class="themify-visibility-options tf_clearfix">
                <div class="themify-visibility-inner-tabs">
                    <div class="themify-visibility-tabs-heading">
                        <ul class="inline-tabs tf_clearfix">
                            <li><a href="#visibility-tab-pages-list" data-type="post_type:page"><?php _e( 'Pages', 'themify' ); ?></a></li>
                            <li><a href="#visibility-tab-pages-child" data-type="child_of:page"><?php _e( 'Child of', 'themify' ); ?></a></li>
                        </ul>
                    </div>
                    <div class="themify-visibility-type-options tf_clearfix">
                        <div id="visibility-tab-pages-list" class="themify-visibility-inner-tab">
                            <div class="themify-visibility-items-inner"></div>
                        </div>
                        <div id="visibility-tab-pages-child" class="themify-visibility-inner-tab">
                            <div class="themify-visibility-items-inner"></div>
                        </div>
                    </div>
                </div>
            </div><!-- #visibility-tab-pages -->

            <div id="visibility-tab-categories-singles" class="themify-visibility-options tf_clearfix">
                <div id="themify-visibility-category-single-inner-tabs" class="themify-visibility-inner-tabs">
                    <div class="themify-visibility-tabs-heading">
                        <ul class="inline-tabs tf_clearfix">
                            <?php foreach( $taxonomies as $key => $tax ) : ?>
                                <li><a href="#visibility-tab-in_tax-<?php echo esc_attr( $key ); ?>" data-type="in_tax:<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $tax->label ); ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="themify-visibility-type-options tf_clearfix">
                        <?php foreach( $taxonomies as $key => $tax ) : ?>
                            <div id="visibility-tab-in_tax-<?php echo esc_attr( $key ); ?>" class="themify-visibility-inner-tab">
                                <div class="themify-visibility-items-inner"></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div><!-- #visibility-tab-categories-singles -->

            <div id="visibility-tab-categories" class="themify-visibility-options themify-visibility-type-options tf_clearfix">
                <div class="themify-visibility-tabs-heading"></div>
                <div class="themify-visibility-items-inner">
                </div>
            </div><!-- #visibility-tab-categories -->

            <div id="visibility-tab-post-types" class="themify-visibility-options tf_clearfix">
                <div id="themify-visibility-post-types-inner-tabs" class="themify-visibility-inner-tabs">
                    <div class="themify-visibility-tabs-heading">
                        <ul class="inline-tabs tf_clearfix">
                            <?php foreach( $post_types as $key => $post_type ) : ?>
                                <li><a href="#visibility-tab-post_type-<?php echo esc_attr( $key ); ?>" data-type="post_type:<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $post_type->label ); ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="themify-visibility-type-options tf_clearfix">
                        <?php foreach( $post_types as $key => $post_type ) : ?>
                            <div id="visibility-tab-post_type-<?php echo esc_attr( $key ); ?>" class="themify-visibility-inner-tab">
                                <div class="themify-visibility-items-inner"></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div><!-- #visibility-tab-post-types -->

            <?php
            unset( $taxonomies['category'] );
            ?>
            <div id="visibility-tab-taxonomies" class="themify-visibility-options tf_clearfix">
                <div id="themify-visibility-taxonomies-inner-tabs" class="themify-visibility-inner-tabs">
                    <div class="themify-visibility-tabs-heading">
                        <ul class="inline-tabs tf_clearfix">
                            <?php foreach( $taxonomies as $key => $tax ) : ?>
                                <li><a href="#visibility-tab-tax-<?php echo esc_attr( $key ); ?>" data-type="tax:<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $tax->label ); ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="themify-visibility-type-options tf_clearfix">
                        <?php foreach( $taxonomies as $key => $tax ) : ?>
                            <div id="visibility-tab-tax-<?php echo esc_attr( $key ); ?>" class="themify-visibility-inner-tab">
                                <div class="themify-visibility-items-inner"></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div><!-- #visibility-tab-taxonomies -->

            <?php if ( themify_is_woocommerce_active() ) : ?>
                <div id="visibility-tab-wc" class="themify-visibility-options tf_clearfix">
                    <div class="themify-visibility-tabs-heading"></div>
                    <div class="themify-visibility-items-inner"></div>
                </div>
            <?php endif; ?>

            <div id="visibility-tab-userroles" class="themify-visibility-options tf_clearfix">
                <div class="themify-visibility-tabs-heading"></div>
                <div class="themify-visibility-items-inner"></div>
            </div>

        </form>
    </div>
    <a href="#" class="uncheck-all"><?php _e( 'Uncheck All', 'themify' ) ?></a>
    <a href="#" class="button button-primary visibility-save alignright"><?php _e( 'Save', 'themify' ) ?></a>
</div>
<div id="themify_lightbox_overlay"></div>