<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class LXPG_Schema {

    public static function init() {
        add_action( 'wp_head', array( __CLASS__, 'emit_archive_schema' ) );
        add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'add_attachment_sitemap' ) );
    }

    /**
     * Emit ImageObject JSON-LD for taxonomy archive pages.
     */
    public static function emit_archive_schema() {
        if ( ! is_tax( array( 'lxpg_category', 'lxpg_location' ) ) ) return;

        $query    = new LXPG_Query( array( 'per_page' => 50, 'paged' => 1 ) );
        $wp_query = $query->get_query();

        if ( ! $wp_query->have_posts() ) return;

        $items = array();
        while ( $wp_query->have_posts() ) {
            $wp_query->the_post();
            $id       = get_the_ID();
            $src      = wp_get_attachment_image_src( $id, 'full' );
            $location = wp_get_object_terms( $id, 'lxpg_location', array( 'fields' => 'names' ) );

            $item = array(
                '@type'      => 'ImageObject',
                'contentUrl' => $src ? esc_url( $src[0] ) : '',
                'name'       => esc_html( get_the_title() ),
                'caption'    => esc_html( get_the_excerpt() ),
            );
            if ( ! is_wp_error( $location ) && ! empty( $location ) ) {
                $item['locationCreated'] = array(
                    '@type' => 'Place',
                    'name'  => esc_html( $location[0] ),
                );
            }
            $items[] = $item;
        }
        wp_reset_postdata();

        if ( empty( $items ) ) return;

        $schema = array(
            '@context' => 'https://schema.org',
            '@type'    => 'ImageGallery',
            'image'    => $items,
        );
        echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
    }

    /**
     * Include attachments in the WordPress core sitemap so gallery images are discoverable.
     */
    public static function add_attachment_sitemap( array $post_types ): array {
        if ( isset( $post_types['attachment'] ) ) return $post_types;
        $post_types['attachment'] = get_post_type_object( 'attachment' );
        return $post_types;
    }
}

LXPG_Schema::init();
