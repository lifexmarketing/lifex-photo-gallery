<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class LXPG_Archive {

    public static function init() {
        add_filter( 'template_include',   array( __CLASS__, 'taxonomy_template' ) );
        add_action( 'wp',                 array( __CLASS__, 'noindex_bare_attachment' ) );
        add_action( 'wp_head',            array( __CLASS__, 'canonical' ) );
    }

    /**
     * Point lxpg taxonomy archives at our template.
     */
    public static function taxonomy_template( string $template ): string {
        if ( is_tax( array( 'lxpg_category', 'lxpg_location' ) ) ) {
            $custom = LXPG_DIR . 'templates/archive-photo.php';
            if ( file_exists( $custom ) ) return $custom;
        }
        return $template;
    }

    /**
     * Noindex bare single-attachment pages so thin one-image pages don't dilute.
     */
    public static function noindex_bare_attachment() {
        if ( ! is_attachment() ) return;
        // Let Yoast/RankMath handle it if present; otherwise emit our own tag
        if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) ) return;
        add_action( 'wp_head', function () {
            echo '<meta name="robots" content="noindex, follow">' . "\n";
        }, 1 );
    }

    /**
     * Emit a canonical for paginated archive pages.
     */
    public static function canonical() {
        if ( ! is_tax( array( 'lxpg_category', 'lxpg_location' ) ) ) return;
        if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) ) return;

        $paged = max( 1, absint( get_query_var( 'paged', 1 ) ) );
        $term  = get_queried_object();
        if ( ! $term ) return;

        $base = get_term_link( $term );
        $url  = $paged > 1 ? trailingslashit( $base ) . 'page/' . $paged . '/' : $base;
        echo '<link rel="canonical" href="' . esc_url( $url ) . '">' . "\n";
    }
}

LXPG_Archive::init();
