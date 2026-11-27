<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class LXPG_Shortcode {

    public static function init() {
        add_shortcode( 'photo_gallery', array( __CLASS__, 'render' ) );
        add_action( 'wp_ajax_lxpg_load_more',        array( __CLASS__, 'ajax_load_more' ) );
        add_action( 'wp_ajax_nopriv_lxpg_load_more', array( __CLASS__, 'ajax_load_more' ) );
    }

    public static function render( array $atts ): string {
        $atts = shortcode_atts( array(
            'per_page' => 12,
            'category' => 0,
            'location' => 0,
        ), $atts, 'photo_gallery' );

        $per_page = absint( $atts['per_page'] );
        $query    = LXPG_Query::from_request( $per_page );
        $wp_query = $query->get_query();

        LXPG_Assets::enqueue();

        ob_start();
        include LXPG_DIR . 'templates/gallery.php';
        return ob_get_clean();
    }

    public static function ajax_load_more() {
        check_ajax_referer( 'lxpg_load_more', 'nonce' );

        $per_page = absint( $_POST['per_page'] ?? 12 );
        $paged    = absint( $_POST['paged']    ?? 2 );
        $cat      = absint( $_POST['lxpg_cat'] ?? 0 );
        $loc      = absint( $_POST['lxpg_loc'] ?? 0 );
        $tag      = sanitize_title( $_POST['lxpg_tag'] ?? '' );
        $search   = sanitize_text_field( $_POST['lxpg_s'] ?? '' );

        $query    = new LXPG_Query( array(
            'per_page' => $per_page,
            'paged'    => $paged,
            'category' => $cat,
            'location' => $loc,
            'tag'      => $tag,
            'search'   => $search,
        ) );
        $wp_query = $query->get_query();

        if ( ! $wp_query->have_posts() ) {
            wp_send_json_success( array( 'html' => '', 'hasMore' => false ) );
        }

        ob_start();
        while ( $wp_query->have_posts() ) {
            $wp_query->the_post();
            include LXPG_DIR . 'templates/gallery-item.php';
        }
        wp_reset_postdata();
        $html = ob_get_clean();

        wp_send_json_success( array(
            'html'    => $html,
            'hasMore' => $paged < $wp_query->max_num_pages,
        ) );
    }
}

LXPG_Shortcode::init();
