<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

// Remove all taxonomy terms created by this plugin.
// Does NOT delete media attachments — those belong to the site.
$taxonomies = array( 'lxpg_category', 'lxpg_location', 'lxpg_tag' );
foreach ( $taxonomies as $tax ) {
    $terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false ) );
    if ( ! is_wp_error( $terms ) ) {
        foreach ( $terms as $term ) {
            wp_delete_term( $term->term_id, $tax );
        }
    }
}
