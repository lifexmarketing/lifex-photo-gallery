<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class LXPG_Taxonomies {

    public static function register() {
        // Service Category
        register_taxonomy( 'lxpg_category', 'attachment', array(
            'labels'                => array(
                'name'              => 'Photo Categories',
                'singular_name'     => 'Photo Category',
                'add_new_item'      => 'Add New Photo Category',
                'new_item_name'     => 'New Photo Category',
                'menu_name'         => 'Photo Categories',
            ),
            'public'                => true,
            'show_ui'               => true,
            'show_admin_column'     => true,
            'hierarchical'          => true,
            'show_in_rest'          => true,
            'query_var'             => true,
            'update_count_callback' => array( __CLASS__, 'update_attachment_term_count' ),
            'rewrite'               => array(
                'slug'       => 'photo-gallery',
                'with_front' => false,
            ),
        ) );

        // Service Area / Location (hierarchical: state > town)
        register_taxonomy( 'lxpg_location', 'attachment', array(
            'labels'                => array(
                'name'              => 'Photo Locations',
                'singular_name'     => 'Photo Location',
                'add_new_item'      => 'Add New Location',
                'new_item_name'     => 'New Location',
                'menu_name'         => 'Photo Locations',
            ),
            'public'                => true,
            'show_ui'               => true,
            'show_admin_column'     => true,
            'hierarchical'          => true,
            'show_in_rest'          => true,
            'query_var'             => true,
            'update_count_callback' => array( __CLASS__, 'update_attachment_term_count' ),
            'rewrite'               => array(
                'slug'       => 'photo-gallery/area',
                'with_front' => false,
            ),
        ) );

        // Subcategory tags — retired, kept registered for data-compat but hidden from UI
        register_taxonomy( 'lxpg_tag', 'attachment', array(
            'labels'                => array(
                'name'          => 'Photo Subcategories',
                'singular_name' => 'Photo Subcategory',
                'menu_name'     => 'Photo Subcategories',
            ),
            'public'                => false,
            'show_ui'               => false,
            'show_admin_column'     => false,
            'hierarchical'          => false,
            'show_in_rest'          => true,
            'query_var'             => true,
            'update_count_callback' => array( __CLASS__, 'update_attachment_term_count' ),
            'rewrite'               => false,
        ) );

        // Keyword tags — searchable only, never shown as filter chips
        register_taxonomy( 'lxpg_keyword', 'attachment', array(
            'labels'                => array(
                'name'          => 'Photo Keywords',
                'singular_name' => 'Photo Keyword',
                'menu_name'     => 'Photo Keywords',
            ),
            'public'                => false,
            'show_ui'               => true,
            'show_admin_column'     => false,
            'hierarchical'          => false,
            'show_in_rest'          => true,
            'query_var'             => false,
            'update_count_callback' => array( __CLASS__, 'update_attachment_term_count' ),
            'rewrite'               => false,
        ) );

        self::seed_terms();
    }

    /**
     * Seed the authoritative category/subcategory hierarchy.
     * Subcategories are children of their parent inside lxpg_category.
     * Safe to call multiple times — skips terms that already exist.
     *
     * Note: Construction's children (Hardscape, Water Features, Landscape) share names
     * with top-level categories. WordPress auto-suffixes those child slugs (e.g. hardscape-2).
     */
    private static function seed_terms() {
        if ( get_option( 'lxpg_terms_seeded_v3' ) ) return;

        $hierarchy = array(
            'lighting'           => array( 'name' => 'Lighting',            'children' => array( 'Underwater', 'Path Lights', 'Up Lights', 'Moon Lights', 'Wall Lights', 'Amp' ) ),
            'pavilions-pergolas' => array( 'name' => 'Pavilions & Pergolas', 'children' => array( 'Wood', 'Vinyl', 'Shade Curtain', 'Shade Top' ) ),
            'pools'              => array( 'name' => 'Pools',               'children' => array( 'Outdoor', 'Indoor', 'Pool House' ) ),
            'water-features'     => array( 'name' => 'Water Features',      'children' => array( 'Ponds', 'Stream', 'Waterfall', 'Fountain', 'Slate Urn', 'Copper Bowl', 'Bubbling Rock', 'Bog Filtration', 'Fish', 'Premiere Collection', 'Simplicity Series', 'Pondless' ) ),
            'hardscape'          => array( 'name' => 'Hardscape',           'children' => array( 'Patio', 'Walkway', 'Sidewalk', 'Steps', 'Seating Wall', 'Retaining Wall', 'Paver Art', 'Stepping Stones', 'Driveway', 'Fireplace', 'Outdoor Kitchen', 'Pillar' ) ),
            'construction'       => array( 'name' => 'Construction',        'children' => array() ),
            'landscape'          => array( 'name' => 'Landscape',           'children' => array( 'Trees', 'Perrenials', 'Shrubs', 'Mulch Beds', 'Gravel Beds', 'Mountain Boulders' ) ),
        );

        foreach ( $hierarchy as $slug => $data ) {
            $parent = get_term_by( 'slug', $slug, 'lxpg_category' );
            if ( ! $parent ) {
                $result    = wp_insert_term( $data['name'], 'lxpg_category', array( 'slug' => $slug ) );
                $parent_id = is_wp_error( $result ) ? 0 : $result['term_id'];
            } else {
                $parent_id = $parent->term_id;
            }
            if ( ! $parent_id ) continue;

            foreach ( $data['children'] as $child_name ) {
                $child_slug = sanitize_title( $child_name );
                $existing   = get_term_by( 'slug', $child_slug, 'lxpg_category' );
                if ( ! $existing ) {
                    wp_insert_term( $child_name, 'lxpg_category', array( 'parent' => $parent_id ) );
                }
            }
        }

        // Location hierarchy: Pennsylvania (parent) > towns
        $pa = get_term_by( 'slug', 'pennsylvania', 'lxpg_location' );
        if ( ! $pa ) {
            $result = wp_insert_term( 'Pennsylvania', 'lxpg_location', array( 'slug' => 'pennsylvania' ) );
            $pa_id  = is_wp_error( $result ) ? 0 : $result['term_id'];
        } else {
            $pa_id = $pa->term_id;
        }

        if ( $pa_id ) {
            $towns = array(
                'State College'  => 'state-college',
                'Hollidaysburg'  => 'hollidaysburg',
                'Altoona'        => 'altoona',
                'Bedford'        => 'bedford',
                'Duncansville'   => 'duncansville',
                'Ebensburg'      => 'ebensburg',
                'Huntingdon'     => 'huntingdon',
                'Martinsburg'    => 'martinsburg',
                'Port Matilda'   => 'port-matilda',
                'Roaring Spring' => 'roaring-spring',
                'Warriors Mark'  => 'warriors-mark',
            );
            foreach ( $towns as $name => $slug ) {
                if ( ! term_exists( $slug, 'lxpg_location' ) ) {
                    wp_insert_term( $name, 'lxpg_location', array(
                        'slug'   => $slug,
                        'parent' => $pa_id,
                    ) );
                }
            }
        }

        update_option( 'lxpg_terms_seeded_v3', true );
    }

    /**
     * Custom term count callback that includes attachments (post_status = 'inherit').
     * WordPress's built-in counter only counts publish/future/private, so all attachment
     * term counts show 0 without this override.
     *
     * @param int[]   $terms    Term taxonomy IDs to update.
     * @param WP_Taxonomy $taxonomy Taxonomy object.
     */
    public static function update_attachment_term_count( array $terms, $taxonomy ) {
        global $wpdb;
        foreach ( $terms as $term ) {
            $count = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->term_relationships}
                 INNER JOIN {$wpdb->posts} ON {$wpdb->posts}.ID = {$wpdb->term_relationships}.object_id
                 WHERE {$wpdb->term_relationships}.term_taxonomy_id = %d
                   AND {$wpdb->posts}.post_status IN ('inherit','publish')",
                $term
            ) );
            $wpdb->update( $wpdb->term_taxonomy, array( 'count' => $count ), array( 'term_taxonomy_id' => $term ) );
        }
    }

    public static function init() {
        add_action( 'init', array( __CLASS__, 'register' ) );
        // Make media library filterable by lxpg_category
        add_action( 'restrict_manage_posts', array( __CLASS__, 'media_filter_dropdowns' ) );
    }

    public static function media_filter_dropdowns() {
        $screen = get_current_screen();
        if ( ! $screen || $screen->base !== 'upload' ) return;

        $taxonomies = array( 'lxpg_category', 'lxpg_location' );
        foreach ( $taxonomies as $tax ) {
            $obj = get_taxonomy( $tax );
            if ( ! $obj ) continue;
            $selected = isset( $_GET[ $tax ] ) ? sanitize_text_field( wp_unslash( $_GET[ $tax ] ) ) : '';
            wp_dropdown_categories( array(
                'show_option_all' => 'All ' . $obj->labels->name,
                'taxonomy'        => $tax,
                'name'            => $tax,
                'selected'        => $selected,
                'hide_empty'      => false,
                'value_field'     => 'slug',
            ) );
        }
    }
}

LXPG_Taxonomies::init();
