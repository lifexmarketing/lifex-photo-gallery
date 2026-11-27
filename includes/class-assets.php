<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class LXPG_Assets {

    public static function init() {
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ) );
    }

    public static function register() {
        // Register only — enqueue happens conditionally via enqueue()
        wp_register_style(
            'glightbox',
            LXPG_URL . 'assets/glightbox/glightbox.min.css',
            array(),
            '3.3.0'
        );
        wp_register_script(
            'glightbox',
            LXPG_URL . 'assets/glightbox/glightbox.min.js',
            array(),
            '3.3.0',
            true
        );
        wp_register_style(
            'lxpg-gallery',
            LXPG_URL . 'modules/photo-gallery/css/frontend.css',
            array( 'glightbox' ),
            LXPG_VERSION
        );
        wp_register_script(
            'lxpg-gallery',
            LXPG_URL . 'modules/photo-gallery/js/frontend.js',
            array( 'glightbox' ),
            LXPG_VERSION,
            true
        );
    }

    /**
     * Enqueue gallery assets. Called by shortcode/module render — not globally.
     */
    public static function enqueue() {
        wp_enqueue_style( 'glightbox' );
        wp_enqueue_script( 'glightbox' );
        wp_enqueue_style( 'lxpg-gallery' );
        wp_enqueue_script( 'lxpg-gallery' );
        wp_localize_script( 'lxpg-gallery', 'lxpgData', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'lxpg_load_more' ),
        ) );
    }
}

LXPG_Assets::init();
