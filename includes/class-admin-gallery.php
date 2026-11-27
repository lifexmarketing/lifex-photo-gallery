<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class LXPG_Admin_Gallery {

    public static function init() {
        add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
    }

    public static function register_menu() {
        add_menu_page(
            'Photo Gallery',
            'Photo Gallery',
            'upload_files',
            'lxpg-gallery',
            array( __CLASS__, 'render_page' ),
            'dashicons-format-gallery',
            8
        );

        add_submenu_page(
            'lxpg-gallery',
            'Add Photo',
            'Add Photo',
            'upload_files',
            'lxpg-add-photo',
            array( __CLASS__, 'redirect_to_upload' )
        );
    }

    public static function redirect_to_upload() {
        wp_safe_redirect( admin_url( 'media-new.php' ) );
        exit;
    }

    public static function render_page() {
        $paged    = max( 1, absint( $_GET['paged'] ?? 1 ) );
        $per_page = 50;
        $search   = sanitize_text_field( wp_unslash( $_GET['lxpg_s'] ?? '' ) );

        if ( $search !== '' ) {
            $lxpg_query = new LXPG_Query( array(
                'search'   => $search,
                'per_page' => $per_page,
                'paged'    => $paged,
            ) );
            $query = $lxpg_query->get_query();
        } else {
            $query = new WP_Query( array(
                'post_type'      => 'attachment',
                'post_status'    => 'inherit',
                'post_mime_type' => 'image',
                'posts_per_page' => $per_page,
                'paged'          => $paged,
                'orderby'        => 'meta_value_num',
                'meta_key'       => '_lxpg_photo_num',
                'order'          => 'ASC',
                'tax_query'      => array(
                    array( 'taxonomy' => 'lxpg_category', 'operator' => 'EXISTS' ),
                ),
            ) );
        }

        $photos      = $query->posts;
        $total_found = $query->found_posts;
        $total_pages = $query->max_num_pages;

        include LXPG_DIR . 'admin/page-gallery.php';
    }
}

LXPG_Admin_Gallery::init();
