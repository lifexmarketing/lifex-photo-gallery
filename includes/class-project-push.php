<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class LXPG_Project_Push {

    public static function init() {
        add_action( 'admin_enqueue_scripts',                  array( __CLASS__, 'enqueue' ) );
        add_action( 'wp_ajax_lxpg_push_to_gallery',           array( __CLASS__, 'handle_push' ) );
        add_action( 'wp_ajax_lxpg_get_attachment_lxpg_terms', array( __CLASS__, 'handle_get_terms' ) );
    }

    public static function enqueue( string $hook ) {
        if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) return;
        $post = get_post();
        if ( ! $post || $post->post_type !== 'project' ) return;

        // Reuse the metabox stylesheet — chip-field styles live there.
        wp_enqueue_style( 'lxpg-admin-metabox', LXPG_URL . 'admin/css/metabox.css', array(), LXPG_VERSION );

        wp_enqueue_style(
            'lxpg-project-push',
            LXPG_URL . 'admin/css/project-push.css',
            array( 'lxpg-admin-metabox' ),
            filemtime( LXPG_DIR . 'admin/css/project-push.css' )
        );

        wp_enqueue_script(
            'lxpg-project-push',
            LXPG_URL . 'admin/js/project-push.js',
            array(),
            filemtime( LXPG_DIR . 'admin/js/project-push.js' ),
            true
        );

        // Same allTerms structure as the metabox — chip field classes read from it.
        wp_localize_script( 'lxpg-project-push', 'lxpgMetabox', array(
            'allTerms' => array(
                'lxpg_category_parents'  => self::category_terms_for_js( true ),
                'lxpg_category_children' => self::category_terms_for_js( false ),
                'lxpg_keyword'           => self::terms_for_js( 'lxpg_keyword' ),
            ),
        ) );

        wp_localize_script( 'lxpg-project-push', 'lxpgPush', array(
            'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
            'nonce'        => wp_create_nonce( 'lxpg_push_nonce' ),
            'projectId'    => $post->ID,
            'projectCity'  => get_post_meta( $post->ID, 'project_city',  true ),
            'projectState' => get_post_meta( $post->ID, 'project_state', true ),
        ) );
    }

    public static function handle_push() {
        check_ajax_referer( 'lxpg_push_nonce', 'nonce' );
        if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( 'Unauthorized' );

        $attachment_id = absint( $_POST['attachment_id'] ?? 0 );
        $project_id    = absint( $_POST['project_id']    ?? 0 );

        if ( ! $attachment_id || get_post_type( $attachment_id ) !== 'attachment' ) {
            wp_send_json_error( 'Invalid attachment' );
        }

        // Parent + child category IDs from chip fields.
        $cat_ids = isset( $_POST['cat_ids'] )
            ? array_filter( array_map( 'absint', (array) $_POST['cat_ids'] ) )
            : array();

        if ( empty( $cat_ids ) ) {
            wp_send_json_error( 'Select at least one category.' );
        }

        // Auto-include the parent for any child-category term.
        foreach ( $cat_ids as $id ) {
            $term = get_term( $id, 'lxpg_category' );
            if ( $term && ! is_wp_error( $term ) && $term->parent ) {
                $cat_ids[] = $term->parent;
            }
        }
        $cat_ids = array_unique( array_filter( $cat_ids ) );

        // Existing keyword IDs.
        $kw_ids = isset( $_POST['kw_ids'] )
            ? array_filter( array_map( 'absint', (array) $_POST['kw_ids'] ) )
            : array();

        // Free-text keyword names — create if new, reuse if existing.
        foreach ( (array) ( $_POST['new_kw_names'] ?? array() ) as $raw ) {
            $name = sanitize_text_field( wp_unslash( $raw ) );
            if ( ! $name ) continue;
            $term = term_exists( $name, 'lxpg_keyword' );
            if ( ! $term ) $term = wp_insert_term( $name, 'lxpg_keyword' );
            if ( ! is_wp_error( $term ) && ! empty( $term['term_id'] ) ) {
                $kw_ids[] = (int) $term['term_id'];
            }
        }

        // Snapshot gallery status BEFORE modifying terms.
        $existing_cats  = wp_get_object_terms( $attachment_id, 'lxpg_category', array( 'fields' => 'ids' ) );
        $was_in_gallery = ! is_wp_error( $existing_cats ) && ! empty( $existing_cats );

        // Assign taxonomies.
        wp_set_object_terms( $attachment_id, array_unique( $cat_ids ), 'lxpg_category', false );
        wp_set_object_terms( $attachment_id, array_unique( $kw_ids ),  'lxpg_keyword',  false );

        // Resolve location from project meta; create city term if not yet in taxonomy.
        $city  = sanitize_text_field( get_post_meta( $project_id, 'project_city',  true ) );
        $state = sanitize_text_field( get_post_meta( $project_id, 'project_state', true ) );
        if ( $city ) {
            $loc_slug = sanitize_title( $city );
            $loc_term = get_term_by( 'slug', $loc_slug, 'lxpg_location' );

            if ( ! $loc_term ) {
                // Find the state parent. Default to Pennsylvania; fall back to a
                // matching state slug, then top-level if nothing matches.
                $state_upper = strtoupper( trim( $state ) );
                if ( ! $state || in_array( $state_upper, array( 'PA', 'PENNSYLVANIA' ), true ) ) {
                    $state_term = get_term_by( 'slug', 'pennsylvania', 'lxpg_location' );
                } else {
                    $state_term = get_term_by( 'slug', sanitize_title( $state ), 'lxpg_location' )
                               ?: get_term_by( 'name', $state, 'lxpg_location' );
                }
                $parent_id = ( $state_term && ! is_wp_error( $state_term ) ) ? $state_term->term_id : 0;

                $inserted = wp_insert_term( $city, 'lxpg_location', array(
                    'slug'   => $loc_slug,
                    'parent' => $parent_id,
                ) );
                if ( ! is_wp_error( $inserted ) ) {
                    $loc_term = get_term( $inserted['term_id'], 'lxpg_location' );
                }
            }

            if ( $loc_term && ! is_wp_error( $loc_term ) ) {
                wp_set_object_terms( $attachment_id, array( $loc_term->term_id ), 'lxpg_location', false );
            }
        }

        // Auto-assign the next available photo number on first push.
        if ( ! get_post_meta( $attachment_id, '_lxpg_photo_num', true ) ) {
            global $wpdb;
            $max = (int) $wpdb->get_var(
                "SELECT MAX(CAST(meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} WHERE meta_key = '_lxpg_photo_num'"
            );
            update_post_meta( $attachment_id, '_lxpg_photo_num', $max + 1 );
        }

        wp_send_json_success( array(
            'status'  => $was_in_gallery ? 'updated' : 'pushed',
            'message' => $was_in_gallery ? 'Photo gallery updated.' : 'Added to photo gallery.',
        ) );
    }

    public static function handle_get_terms() {
        check_ajax_referer( 'lxpg_push_nonce', 'nonce' );
        if ( ! current_user_can( 'edit_posts' ) ) wp_send_json_error( 'Unauthorized' );

        $attachment_id = absint( $_GET['attachment_id'] ?? 0 );
        if ( ! $attachment_id ) wp_send_json_error( 'Invalid' );

        $all_cats = wp_get_object_terms( $attachment_id, 'lxpg_category' );
        $keywords = wp_get_object_terms( $attachment_id, 'lxpg_keyword' );

        $parent_cats = array();
        $child_cats  = array();
        if ( ! is_wp_error( $all_cats ) ) {
            foreach ( $all_cats as $t ) {
                $item = array( 'id' => $t->term_id, 'name' => $t->name );
                if ( $t->parent === 0 ) $parent_cats[] = $item;
                else                    $child_cats[]  = $item;
            }
        }

        $kw_terms = array();
        if ( ! is_wp_error( $keywords ) ) {
            foreach ( $keywords as $t ) {
                $kw_terms[] = array( 'id' => $t->term_id, 'name' => $t->name );
            }
        }

        wp_send_json_success( array(
            'isGallery'  => ! empty( $parent_cats ) || ! empty( $child_cats ),
            'parentCats' => $parent_cats,
            'childCats'  => $child_cats,
            'keywords'   => $kw_terms,
        ) );
    }

    private static function terms_for_js( string $taxonomy ): array {
        $terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );
        if ( is_wp_error( $terms ) ) return array();
        return array_map( function ( $t ) {
            return array( 'id' => $t->term_id, 'name' => $t->name );
        }, $terms );
    }

    private static function category_terms_for_js( bool $parents_only ): array {
        $args = array( 'taxonomy' => 'lxpg_category', 'hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC' );
        if ( $parents_only ) $args['parent'] = 0;
        $terms = get_terms( $args );
        if ( is_wp_error( $terms ) ) return array();
        if ( ! $parents_only ) {
            $terms = array_filter( $terms, function ( $t ) { return $t->parent > 0; } );
        }
        return array_values( array_map( function ( $t ) {
            return array( 'id' => $t->term_id, 'name' => $t->name, 'parent' => $t->parent );
        }, $terms ) );
    }
}

LXPG_Project_Push::init();
