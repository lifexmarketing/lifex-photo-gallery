<?php
/**
 * Beaver Builder module frontend — renders the [photo_gallery] shortcode
 * with settings passed from the module fields.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$per_page = absint( $settings->per_page ?? 12 );
$cat_id   = absint( $settings->default_category ?? 0 );

$query    = new LXPG_Query( array(
    'per_page' => $per_page,
    'paged'    => max( 1, absint( get_query_var( 'paged', 1 ) ) ),
    'category' => $cat_id,
    'location' => absint( $_GET['lxpg_loc'] ?? 0 ),
    'tag'      => sanitize_title( $_GET['lxpg_tag'] ?? '' ),
) );
$wp_query = $query->get_query();

LXPG_Assets::enqueue();

include LXPG_DIR . 'templates/gallery.php';
