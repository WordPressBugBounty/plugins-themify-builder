<?php

defined( 'ABSPATH' ) || exit;

/**
 * Scope post-meta upload nonces to the post and field rendered by the uploader.
 * Unattached uploads continue to use the existing nonce actions.
 */
function themify_media_upload_nonce_action( $action, $postid, $field ) {
    return $postid && $field !== '' ? $action . ':' . $postid . ':' . $field : $action;
}

/** Validate and authorize the destination before any upload or metadata write. */
function themify_media_upload_post_id( $value ) {
    if ( ! is_scalar( $value ) || ! preg_match( '/^[0-9]*$/D', (string) $value ) ) {
        wp_send_json_error( __( 'Invalid post ID.', 'themify' ), 400 );
    }
    $postid = absint( $value );
    if ( $postid && ! current_user_can( 'edit_post', $postid ) ) {
        wp_send_json_error( __( 'Permission denied.', 'themify' ), 403 );
    }
    return $postid;
}

/** Require the exact server-rendered field for post-meta writes. */
function themify_media_upload_field( $value ) {
    if ( ! is_string( $value ) ) {
        wp_send_json_error( __( 'Invalid upload field.', 'themify' ), 400 );
    }
    return sanitize_text_field( wp_unslash( $value ) );
}

function themify_media_upload_verify_nonce( $nonce, $imgid, $postid, $field ) {
    $action = themify_media_upload_nonce_action( 'themify-plupload', $postid, $field );
    if ( $nonce === '' || ( ! wp_verify_nonce( $nonce, $action ) &&
        ( $action !== 'themify-plupload' || ! wp_verify_nonce( $nonce, $imgid . 'themify-plupload' ) ) ) ) {
        wp_send_json_error( __( 'Upload verification failed.', 'themify' ), 403 );
    }
}
