<?php

/**
 * Plugin Name: Ultra Duplicator
 * Description: A simple duplicator plugin for WordPress.
 * Version: 1.1
 * Author: Tusher Ikbal
 * Text Domain: ultra-duplicator     
 * License: GPL2+
 */

// 1. Correct security check (Fixes the immediate issue)
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Add 'Duplicate' row action for posts and pages.
 */
function ultra_duplicator_row_action( $actions, $post ) {
    if ( ! current_user_can( 'edit_post', $post->ID ) ) {
        return $actions;
    }

    $url = wp_nonce_url(
        admin_url( 'admin.php?action=ultra_duplicator_draft&post=' . $post->ID ),
        'ultra_duplicator_draft_' . $post->ID
    );

    $actions['duplicate'] = '<a href="' . esc_url( $url ) . '">Duplicate</a>';
    return $actions;
}

// Add to post and page row actions
add_filter( 'post_row_actions', 'ultra_duplicator_row_action', 10, 2 );
add_filter( 'page_row_actions', 'ultra_duplicator_row_action', 10, 2 );

/**
 * Handle duplication action.
 */
function ultra_duplicator_draft() {
    // Expect a post ID via GET or POST
    if ( ! isset( $_REQUEST['post'] ) ) {
        return;
    }

    $post_id = absint( $_REQUEST['post'] );
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }

    // Verify nonce to prevent CSRF
    if ( ! isset( $_REQUEST['_wpnonce'] ) || ! wp_verify_nonce( wp_unslash( $_REQUEST['_wpnonce'] ), 'ultra_duplicator_draft_' . $post_id ) ) {
        wp_die( 'Security check failed.' );
    }

    $post = get_post( $post_id );
    if ( ! $post ) {
        wp_die( 'Original post not found.' );
    }

    // Duplicate post data
    $args = array(
        'post_title'   => $post->post_title . ' - ultra Copy',
        'post_content' => $post->post_content,
        'post_status'  => 'draft',
        'post_type'    => $post->post_type,
        'post_author'  => get_current_user_id(),
    );

    $new_post_id = wp_insert_post( $args );
    if ( is_wp_error( $new_post_id ) || ! $new_post_id ) {
        wp_die( 'Failed to create duplicate post.' );
    }

    // Copy taxonomies
    $taxonomies = get_object_taxonomies( $post->post_type );
    foreach ( $taxonomies as $taxonomy ) {
        $terms = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
        if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
            wp_set_object_terms( $new_post_id, $terms, $taxonomy, false );
        }
    }

    // Copy post meta
    $meta = get_post_meta( $post_id );
    if ( ! empty( $meta ) ) {
        foreach ( $meta as $meta_key => $meta_values ) {
            foreach ( $meta_values as $meta_value ) {
                add_post_meta( $new_post_id, $meta_key, maybe_unserialize( $meta_value ) );
            }
        }
    }

    // Copy featured image
    $thumb_id = get_post_thumbnail_id( $post_id );
    if ( $thumb_id ) {
        set_post_thumbnail( $new_post_id, $thumb_id );
    }

    // Redirect to edit screen
    wp_redirect( admin_url( 'post.php?action=edit&post=' . $new_post_id ) );
    exit;
}

add_action( 'admin_action_ultra_duplicator_draft', 'ultra_duplicator_draft' );