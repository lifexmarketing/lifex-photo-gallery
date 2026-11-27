<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class LXPG_Admin_Metabox {

    public static function init() {
        add_action( 'add_meta_boxes_attachment', array( __CLASS__, 'register' ) );
        add_action( 'edit_attachment',           array( __CLASS__, 'save' ) );
        add_action( 'admin_enqueue_scripts',     array( __CLASS__, 'enqueue' ) );
        add_action( 'admin_notices',             array( __CLASS__, 'number_conflict_notice' ) );
    }

    public static function number_conflict_notice() {
        $screen = get_current_screen();
        if ( ! $screen || $screen->base !== 'post' ) return;
        $post_id = absint( $_GET['post'] ?? 0 );
        if ( ! $post_id ) return;
        $conflict_num = get_transient( 'lxpg_num_conflict_' . $post_id );
        if ( ! $conflict_num ) return;
        delete_transient( 'lxpg_num_conflict_' . $post_id );
        echo '<div class="notice notice-error"><p><strong>Photo Gallery:</strong> Number <strong>' . absint( $conflict_num ) . '</strong> is already in use by another photo. The number was not saved &mdash; please choose a unique value.</p></div>';
    }

    public static function register( WP_Post $post ) {
        add_meta_box(
            'lxpg-photo-details',
            'Photo Details',
            array( __CLASS__, 'render' ),
            'attachment',
            'normal',
            'high'
        );

        // Remove WP's built-in taxonomy boxes for our custom taxonomies —
        // the chip fields in our metabox replace them entirely.
        remove_meta_box( 'lxpg_categorydiv',      'attachment', 'side' );
        remove_meta_box( 'lxpg_locationdiv',       'attachment', 'side' );
        remove_meta_box( 'tagsdiv-lxpg_keyword',   'attachment', 'side' );
        remove_meta_box( 'tagsdiv-lxpg_tag',       'attachment', 'side' );
    }

    public static function enqueue( string $hook ) {
        if ( $hook !== 'post.php' ) return;
        $post = get_post();
        if ( ! $post || $post->post_type !== 'attachment' ) return;

        wp_enqueue_style(
            'lxpg-admin-metabox',
            LXPG_URL . 'admin/css/metabox.css',
            array(),
            LXPG_VERSION
        );
        wp_enqueue_script(
            'lxpg-admin-metabox',
            LXPG_URL . 'admin/js/metabox.js',
            array(),
            LXPG_VERSION,
            true
        );

        // Hide WP's built-in title field for gallery photos — our Name field replaces it.
        // Non-gallery media keeps the normal title input.
        $is_gallery = get_post_meta( $post->ID, '_lxpg_photo_num', true )
            || ! empty( wp_get_object_terms( $post->ID, 'lxpg_category', array( 'fields' => 'ids' ) ) );
        if ( $is_gallery ) {
            wp_add_inline_style( 'lxpg-admin-metabox', '#titlediv { display: none !important; }' );
        }

        wp_localize_script( 'lxpg-admin-metabox', 'lxpgMetabox', array(
            'allTerms' => array(
                'lxpg_category_parents'  => self::category_terms_for_js( true ),
                'lxpg_category_children' => self::category_terms_for_js( false ),
                'lxpg_keyword'           => self::terms_for_js( 'lxpg_keyword' ),
                'lxpg_location'          => self::location_terms_for_js(),
            ),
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
        if ( $parents_only ) {
            $args['parent'] = 0; // top-level only; omitting the key entirely returns all depths
        }
        $terms = get_terms( $args );
        if ( is_wp_error( $terms ) ) return array();
        if ( ! $parents_only ) {
            $terms = array_filter( $terms, function ( $t ) { return $t->parent > 0; } );
        }
        return array_values( array_map( function ( $t ) {
            return array( 'id' => $t->term_id, 'name' => $t->name, 'parent' => $t->parent );
        }, $terms ) );
    }

    private static function location_terms_for_js(): array {
        $states = get_terms( array( 'taxonomy' => 'lxpg_location', 'parent' => 0, 'hide_empty' => false ) );
        if ( is_wp_error( $states ) ) return array();
        $result = array();
        foreach ( $states as $state ) {
            $towns = get_terms( array( 'taxonomy' => 'lxpg_location', 'parent' => $state->term_id, 'hide_empty' => false ) );
            if ( is_wp_error( $towns ) ) continue;
            foreach ( $towns as $town ) {
                $result[] = array( 'id' => $town->term_id, 'name' => $town->name );
            }
        }
        return $result;
    }

    public static function render( WP_Post $post ) {
        wp_nonce_field( 'lxpg_save_meta', 'lxpg_metabox_nonce' );

        $loc_terms   = wp_get_object_terms( $post->ID, 'lxpg_location' );
        $location_id = 0;
        foreach ( $loc_terms as $lt ) {
            if ( $lt->parent ) { $location_id = $lt->term_id; break; }
        }

        $photo_num = get_post_meta( $post->ID, '_lxpg_photo_num', true );
        $alt_text  = get_post_meta( $post->ID, '_wp_attachment_image_alt', true );

        // Suggest next available number for photos that don't have one yet.
        $suggested_num = '';
        if ( ! $photo_num ) {
            global $wpdb;
            $max = (int) $wpdb->get_var(
                "SELECT MAX(CAST(meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} WHERE meta_key = '_lxpg_photo_num'"
            );
            $suggested_num = $max + 1;
        }
        ?>
        <div class="lxpg-metabox">

            <div class="lxpg-field">
                <label class="lxpg-field-label" for="lxpg-post-title">Name</label>
                <input type="text"
                       id="lxpg-post-title"
                       name="lxpg_post_title"
                       value="<?php echo esc_attr( $post->post_title ); ?>"
                       class="lxpg-text-input">
            </div>

            <div class="lxpg-field">
                <label class="lxpg-field-label" for="lxpg-photo-num">Number</label>
                <input type="number"
                       id="lxpg-photo-num"
                       name="lxpg_photo_num"
                       value="<?php echo esc_attr( $photo_num ?: $suggested_num ); ?>"
                       class="lxpg-text-input lxpg-text-input--sm"
                       min="1"
                       max="9999"
                       placeholder="e.g. <?php echo esc_attr( $suggested_num ); ?>">
            </div>

            <div class="lxpg-field">
                <label class="lxpg-field-label" for="lxpg-alt-text">Alt Text</label>
                <input type="text"
                       id="lxpg-alt-text"
                       name="lxpg_alt_text"
                       value="<?php echo esc_attr( $alt_text ); ?>"
                       class="lxpg-text-input">
            </div>

            <?php
            $all_cat_terms = wp_get_object_terms( $post->ID, 'lxpg_category' );
            $all_cat_terms = is_wp_error( $all_cat_terms ) ? array() : $all_cat_terms;
            $to_js         = function ( $t ) { return array( 'id' => $t->term_id, 'name' => $t->name ); };
            $parent_terms  = array_values( array_filter( $all_cat_terms, function ( $t ) { return $t->parent === 0; } ) );
            $child_terms   = array_values( array_filter( $all_cat_terms, function ( $t ) { return $t->parent > 0; } ) );

            $kw_terms = wp_get_object_terms( $post->ID, 'lxpg_keyword' );
            $kw_terms = is_wp_error( $kw_terms ) ? array() : $kw_terms;

            self::render_chip_field( 'lxpg_category_parents',  'Categories',    'lxpg_category', array_map( $to_js, $parent_terms ) );
            self::render_chip_field( 'lxpg_category_children', 'Subcategories', 'lxpg_category', array_map( $to_js, $child_terms ) );
            self::render_chip_field( 'lxpg_keyword',           'Keywords',      'lxpg_keyword',  array_map( $to_js, $kw_terms ) );
            ?>

            <div class="lxpg-field">
                <label class="lxpg-field-label" for="lxpg-location">Location</label>
                <select id="lxpg-location" name="lxpg_tax[lxpg_location]" class="lxpg-select">
                    <option value="0">— None —</option>
                    <?php
                    $states = get_terms( array( 'taxonomy' => 'lxpg_location', 'parent' => 0, 'hide_empty' => false ) );
                    foreach ( $states as $state ) :
                        $towns = get_terms( array( 'taxonomy' => 'lxpg_location', 'parent' => $state->term_id, 'hide_empty' => false ) );
                        if ( empty( $towns ) || is_wp_error( $towns ) ) continue;
                        ?>
                        <optgroup label="<?php echo esc_attr( $state->name ); ?>">
                            <?php foreach ( $towns as $town ) : ?>
                                <option value="<?php echo absint( $town->term_id ); ?>"
                                    <?php selected( $location_id, $town->term_id ); ?>>
                                    <?php echo esc_html( $town->name ); ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>

        </div>
        <?php
    }

    /**
     * @param string  $taxonomy_key  Key into lxpgMetabox.allTerms for the dropdown list.
     * @param string  $save_taxonomy The actual WP taxonomy for the hidden input names.
     * @param array   $assigned      Pre-filtered [['id'=>int,'name'=>string], ...] for this field.
     */
    private static function render_chip_field( string $taxonomy_key, string $label, string $save_taxonomy, array $assigned ) {
        ?>
        <div class="lxpg-field">
            <label class="lxpg-field-label"><?php echo esc_html( $label ); ?></label>
            <div class="lxpg-chip-field"
                 data-taxonomy="<?php echo esc_attr( $taxonomy_key ); ?>"
                 data-name="<?php echo esc_attr( $save_taxonomy ); ?>"
                 data-assigned="<?php echo esc_attr( wp_json_encode( $assigned ) ); ?>">
                <?php foreach ( $assigned as $term ) : ?>
                    <input type="hidden"
                           name="lxpg_tax[<?php echo esc_attr( $save_taxonomy ); ?>][]"
                           value="<?php echo absint( $term['id'] ); ?>">
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    public static function save( int $attachment_id ) {
        static $saving = false;
        if ( $saving ) return;

        if ( ! isset( $_POST['lxpg_metabox_nonce'] ) ) return;
        if ( ! wp_verify_nonce( sanitize_key( $_POST['lxpg_metabox_nonce'] ), 'lxpg_save_meta' ) ) return;
        if ( ! current_user_can( 'edit_post', $attachment_id ) ) return;

        $saving = true;

        // Name
        if ( isset( $_POST['lxpg_post_title'] ) ) {
            $title = sanitize_text_field( wp_unslash( $_POST['lxpg_post_title'] ) );
            if ( $title ) {
                wp_update_post( array( 'ID' => $attachment_id, 'post_title' => $title ) );
            }
        }

        // Number (unique across all gallery attachments)
        if ( isset( $_POST['lxpg_photo_num'] ) && $_POST['lxpg_photo_num'] !== '' ) {
            $num = absint( $_POST['lxpg_photo_num'] );
            if ( $num ) {
                global $wpdb;
                $conflict = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta}
                     WHERE meta_key = '_lxpg_photo_num' AND meta_value = %s AND post_id != %d
                     LIMIT 1",
                    (string) $num,
                    $attachment_id
                ) );
                if ( $conflict ) {
                    set_transient( 'lxpg_num_conflict_' . $attachment_id, $num, 30 );
                } else {
                    update_post_meta( $attachment_id, '_lxpg_photo_num', $num );
                }
            }
        }

        // Alt text
        if ( isset( $_POST['lxpg_alt_text'] ) ) {
            update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( wp_unslash( $_POST['lxpg_alt_text'] ) ) );
        }

        // lxpg_category: both parent and child chip fields post here; auto-include parent for any child.
        $cat_ids = isset( $_POST['lxpg_tax']['lxpg_category'] )
            ? array_map( 'absint', (array) $_POST['lxpg_tax']['lxpg_category'] )
            : array();
        foreach ( $cat_ids as $id ) {
            $term = get_term( $id, 'lxpg_category' );
            if ( $term && ! is_wp_error( $term ) && $term->parent ) {
                $cat_ids[] = $term->parent;
            }
        }
        wp_set_object_terms( $attachment_id, array_unique( $cat_ids ), 'lxpg_category', false );

        $kw_ids = isset( $_POST['lxpg_tax']['lxpg_keyword'] )
            ? array_map( 'absint', (array) $_POST['lxpg_tax']['lxpg_keyword'] )
            : array();

        // New keywords typed by the admin (comma-separated entry in the UI).
        if ( ! empty( $_POST['lxpg_new_keywords'] ) ) {
            foreach ( (array) $_POST['lxpg_new_keywords'] as $raw ) {
                $name = sanitize_text_field( wp_unslash( $raw ) );
                if ( ! $name ) continue;
                $term = term_exists( $name, 'lxpg_keyword' );
                if ( ! $term ) {
                    $term = wp_insert_term( $name, 'lxpg_keyword' );
                }
                if ( ! is_wp_error( $term ) && ! empty( $term['term_id'] ) ) {
                    $kw_ids[] = (int) $term['term_id'];
                }
            }
        }

        wp_set_object_terms( $attachment_id, array_unique( $kw_ids ), 'lxpg_keyword', false );

        $loc_id = absint( $_POST['lxpg_tax']['lxpg_location'] ?? 0 );
        wp_set_object_terms( $attachment_id, $loc_id ? array( $loc_id ) : array(), 'lxpg_location', false );

        $saving = false;
    }
}

LXPG_Admin_Metabox::init();
