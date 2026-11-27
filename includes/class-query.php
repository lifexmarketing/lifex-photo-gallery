<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class LXPG_Query {

    private int    $per_page;
    private int    $paged;
    private ?int   $category_id;
    private ?int   $location_id;
    private string $tag_slug;
    private string $search;

    public function __construct( array $args = array() ) {
        $defaults = array(
            'per_page' => 12,
            'paged'    => 1,
            'category' => 0,
            'location' => 0,
            'tag'      => '',
            'search'   => '',
        );
        $args = wp_parse_args( $args, $defaults );

        $this->per_page    = absint( $args['per_page'] ) ?: 12;
        $this->paged       = max( 1, absint( $args['paged'] ) );
        $this->category_id = absint( $args['category'] ) ?: null;
        $this->location_id = absint( $args['location'] ) ?: null;
        $this->tag_slug    = sanitize_title( $args['tag'] );
        $this->search      = sanitize_text_field( $args['search'] );
    }

    public function get_query(): WP_Query {
        $tax_query = array( 'relation' => 'AND' );

        if ( $this->category_id ) {
            $tax_query[] = array(
                'taxonomy'         => 'lxpg_category',
                'field'            => 'term_id',
                'terms'            => $this->category_id,
                'include_children' => true,
            );
        } elseif ( ! $this->search ) {
            // Restrict to gallery photos only — skipped when search handles it via search_ids()
            $tax_query[] = array(
                'taxonomy' => 'lxpg_category',
                'operator' => 'EXISTS',
            );
        }

        if ( $this->location_id ) {
            $tax_query[] = array(
                'taxonomy'         => 'lxpg_location',
                'field'            => 'term_id',
                'terms'            => $this->location_id,
                'include_children' => true,
            );
        }

        if ( $this->tag_slug ) {
            $tax_query[] = array(
                'taxonomy' => 'lxpg_category',
                'field'    => 'slug',
                'terms'    => $this->tag_slug,
            );
        }

        $query_args = array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'post_mime_type' => 'image',
            'posts_per_page' => $this->per_page,
            'paged'          => $this->paged,
            'orderby'        => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
            'tax_query'      => count( $tax_query ) > 1 ? $tax_query : array(),
        );

        if ( $this->search ) {
            $ids = $this->search_ids( $this->search );
            $query_args['post__in'] = empty( $ids ) ? array( 0 ) : $ids;
        }

        return new WP_Query( $query_args );
    }

    /**
     * Custom SQL search across title, alt text, and taxonomy term names.
     * Only returns IDs of attachments that have at least one lxpg_category assigned.
     */
    private function search_ids( string $term ): array {
        global $wpdb;

        // Split into individual words; require every word to match somewhere per photo.
        $words = array_filter( array_map( 'trim', preg_split( '/\s+/', $term ) ) );
        if ( empty( $words ) ) return array();

        $where_parts  = array();
        $placeholders = array();

        foreach ( $words as $word ) {
            $like = '%' . $wpdb->esc_like( $word ) . '%';

            // Each word must appear in title, alt, number, OR any relevant taxonomy term name.
            $where_parts[] = "
                ( p.post_title LIKE %s
                  OR EXISTS (
                      SELECT 1 FROM {$wpdb->postmeta}
                      WHERE post_id = p.ID AND meta_key = '_wp_attachment_image_alt' AND meta_value LIKE %s
                  )
                  OR EXISTS (
                      SELECT 1 FROM {$wpdb->postmeta}
                      WHERE post_id = p.ID AND meta_key = '_lxpg_photo_num' AND meta_value LIKE %s
                  )
                  OR EXISTS (
                      SELECT 1 FROM {$wpdb->term_relationships} trw
                      JOIN {$wpdb->term_taxonomy} ttw ON trw.term_taxonomy_id = ttw.term_taxonomy_id
                      JOIN {$wpdb->terms} tw           ON ttw.term_id = tw.term_id
                      WHERE trw.object_id = p.ID
                        AND ttw.taxonomy IN ('lxpg_category','lxpg_keyword','lxpg_location')
                        AND tw.name LIKE %s
                  )
                )";
            $placeholders[] = $like;
            $placeholders[] = $like;
            $placeholders[] = $like;
            $placeholders[] = $like;
        }

        $sql = "SELECT DISTINCT p.ID
                FROM {$wpdb->posts} p
                WHERE p.post_type    = 'attachment'
                  AND p.post_status  = 'inherit'
                  AND p.post_mime_type LIKE 'image/%%'
                  AND EXISTS (
                      SELECT 1 FROM {$wpdb->term_relationships} tr2
                      JOIN {$wpdb->term_taxonomy} tt2 ON tr2.term_taxonomy_id = tt2.term_taxonomy_id
                      WHERE tr2.object_id = p.ID AND tt2.taxonomy = 'lxpg_category'
                  )
                  AND " . implode( ' AND ', $where_parts );

        $ids = $wpdb->get_col( $wpdb->prepare( $sql, $placeholders ) );
        return array_map( 'intval', $ids ?: array() );
    }

    public static function from_request( int $per_page = 12 ): self {
        return new self( array(
            'per_page' => $per_page,
            'paged'    => max( 1, absint( get_query_var( 'paged', 1 ) ) ),
            'category' => absint( $_GET['lxpg_cat'] ?? 0 ),
            'location' => absint( $_GET['lxpg_loc'] ?? 0 ),
            'tag'      => sanitize_title( $_GET['lxpg_tag'] ?? '' ),
            'search'   => sanitize_text_field( $_GET['lxpg_s'] ?? '' ),
        ) );
    }
}
