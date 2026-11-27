<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * WP-CLI migration command: wp lxpg migrate <manifest.json>
 *
 * Reads the JSON manifest harvested from the live craftsmen.tech gallery
 * and imports each photo into the WordPress media library, assigning
 * taxonomy terms and meta from the manifest data.
 *
 * Usage:
 *   wp lxpg migrate /path/to/tussey-gallery-manifest.json
 *   wp lxpg migrate manifest.json --dry-run
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) return;

class LXPG_Migrator {

    /**
     * Synonym map: normalise free-form tags from the external gallery
     * into controlled lxpg_category slugs.
     */
    private static array $category_map = array(
        // Water Features
        'pond'            => 'water-features',
        'ponds'           => 'water-features',
        'koi pond'        => 'water-features',
        'water feature'   => 'water-features',
        'waterfall'       => 'water-features',
        'waterfalls'      => 'water-features',
        'cascading water' => 'water-features',
        'fountain'        => 'water-features',
        'fountains'       => 'water-features',
        'stream'          => 'water-features',
        'pondless'        => 'water-features',
        // Swimming Pools
        'pool'            => 'swimming-pools',
        'pools'           => 'swimming-pools',
        'swimming pool'   => 'swimming-pools',
        'inground pool'   => 'swimming-pools',
        // Hardscaping
        'patio'           => 'hardscaping',
        'patios'          => 'hardscaping',
        'retaining wall'  => 'hardscaping',
        'retaining walls' => 'hardscaping',
        'walkway'         => 'hardscaping',
        'walkways'        => 'hardscaping',
        'steps'           => 'hardscaping',
        'firepit'         => 'hardscaping',
        'fire pit'        => 'hardscaping',
        'hardscape'       => 'hardscaping',
        'hardscaping'     => 'hardscaping',
        // Landscapes
        'landscaping'     => 'landscapes',
        'landscape'       => 'landscapes',
        'planting'        => 'landscapes',
        'plantings'       => 'landscapes',
        'mulch'           => 'landscapes',
        'mulch beds'      => 'landscapes',
        'gravel'          => 'landscapes',
        'gravel beds'     => 'landscapes',
        'garden'          => 'landscapes',
        'gardens'         => 'landscapes',
        // Lighting
        'lighting'        => 'lighting',
        'outdoor lighting'=> 'lighting',
        'landscape lighting' => 'lighting',
        // Pavilions & Pergolas
        'pavilion'        => 'pavilions-pergolas',
        'pavilions'       => 'pavilions-pergolas',
        'pergola'         => 'pavilions-pergolas',
        'pergolas'        => 'pavilions-pergolas',
        'gazebo'          => 'pavilions-pergolas',
        // Outdoor Kitchens
        'outdoor kitchen' => 'outdoor-kitchens',
        'kitchen'         => 'outdoor-kitchens',
        'grill'           => 'outdoor-kitchens',
        'bbq'             => 'outdoor-kitchens',
    );

    /**
     * Location synonym map: normalise town strings from the manifest.
     * Key = lowercased string from manifest, value = lxpg_location slug.
     */
    private static array $location_map = array(
        'state college'  => 'state-college',
        'hollidaysburg'  => 'hollidaysburg',
        'altoona'        => 'altoona',
        'bedford'        => 'bedford',
        'duncansville'   => 'duncansville',
        'ebensburg'      => 'ebensburg',
        'huntingdon'     => 'huntingdon',
        'martinsburg'    => 'martinsburg',
        'port matilda'   => 'port-matilda',
        'roaring spring' => 'roaring-spring',
        'warriors mark'  => 'warriors-mark',
    );

    /**
     * Import command.
     *
     * ## OPTIONS
     *
     * <manifest>
     * : Path to the JSON manifest file (tussey-gallery-manifest.json).
     *
     * [--dry-run]
     * : Print what would be imported without making changes.
     *
     * [--skip-existing]
     * : Skip photos whose source filename already exists in the media library.
     *
     * ## EXAMPLES
     *
     *   wp lxpg migrate tussey-gallery-manifest.json
     *   wp lxpg migrate tussey-gallery-manifest.json --dry-run
     */
    public function migrate( array $args, array $assoc_args ) {
        $manifest_path = $args[0] ?? '';
        if ( ! file_exists( $manifest_path ) ) {
            WP_CLI::error( "Manifest file not found: $manifest_path" );
        }

        $raw  = file_get_contents( $manifest_path );
        $data = json_decode( $raw, true );
        if ( ! is_array( $data ) ) {
            WP_CLI::error( 'Invalid JSON in manifest.' );
        }

        $dry_run       = (bool) ( $assoc_args['dry-run']       ?? false );
        $skip_existing = (bool) ( $assoc_args['skip-existing'] ?? false );
        $flagged       = array();

        WP_CLI::line( sprintf( 'Processing %d photos%s...', count( $data ), $dry_run ? ' (dry run)' : '' ) );

        $progress = \WP_CLI\Utils\make_progress_bar( 'Importing', count( $data ) );

        foreach ( $data as $photo ) {
            $web_url  = $photo['webUrl']  ?? '';
            $title    = $photo['title']   ?? '';
            $location = $photo['location'] ?? '';
            $alt      = $photo['alt']     ?? '';
            $tags     = $photo['tags']    ?? array();

            // Flag raw camera filenames for the enrichment pass
            $is_raw = preg_match( '/^[A-Z]{3,5}\d{4,}$/', $title );
            if ( $is_raw || empty( $location ) ) {
                $flagged[] = $photo;
            }

            if ( $dry_run ) {
                $progress->tick();
                continue;
            }

            // Dedupe by source filename
            $filename  = basename( parse_url( $web_url, PHP_URL_PATH ) );
            if ( $skip_existing ) {
                $existing = get_posts( array(
                    'post_type'   => 'attachment',
                    'post_status' => 'inherit',
                    'meta_key'    => '_lxpg_source_url',
                    'meta_value'  => $web_url,
                    'numberposts' => 1,
                    'fields'      => 'ids',
                ) );
                if ( ! empty( $existing ) ) {
                    $progress->tick();
                    continue;
                }
            }

            // Sideload the image
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';

            $attachment_id = media_sideload_image( $web_url, 0, $title, 'id' );
            if ( is_wp_error( $attachment_id ) ) {
                WP_CLI::warning( "Failed to sideload $web_url: " . $attachment_id->get_error_message() );
                $progress->tick();
                continue;
            }

            // Set title, alt, caption
            wp_update_post( array(
                'ID'           => $attachment_id,
                'post_title'   => sanitize_text_field( $title ),
                'post_excerpt' => sanitize_text_field( $alt ), // caption
            ) );
            update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
            update_post_meta( $attachment_id, '_lxpg_source_url', esc_url_raw( $web_url ) );

            // Assign location
            $location_slug = self::resolve_location( $location );
            if ( $location_slug ) {
                $loc_term = get_term_by( 'slug', $location_slug, 'lxpg_location' );
                if ( $loc_term ) {
                    wp_set_object_terms( $attachment_id, array( $loc_term->term_id ), 'lxpg_location', false );
                }
            }

            // Assign all matching categories from tags
            $category_slugs = self::resolve_categories( $tags );
            if ( ! empty( $category_slugs ) ) {
                $term_ids = array();
                foreach ( $category_slugs as $slug ) {
                    $term = get_term_by( 'slug', $slug, 'lxpg_category' );
                    if ( $term ) $term_ids[] = $term->term_id;
                }
                if ( $term_ids ) {
                    wp_set_object_terms( $attachment_id, $term_ids, 'lxpg_category', false );
                }
            }

            // Store all original tags as lxpg_tag (including category-map terms)
            // so they remain available as subcategory filter chips and search targets.
            if ( ! empty( $tags ) ) {
                wp_set_object_terms( $attachment_id, array_values( $tags ), 'lxpg_tag', false );
            }

            $progress->tick();
        }

        $progress->finish();

        // Write the flagged-photos report
        if ( ! empty( $flagged ) ) {
            $report_path = dirname( $manifest_path ) . '/tussey-gallery-flagged.json';
            file_put_contents( $report_path, wp_json_encode( $flagged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
            WP_CLI::warning( sprintf(
                '%d photos flagged for enrichment (raw filenames or missing location). Report: %s',
                count( $flagged ),
                $report_path
            ) );
        }

        WP_CLI::success( $dry_run ? 'Dry run complete.' : 'Import complete.' );
    }

    /**
     * Assign taxonomy terms to already-imported photos without re-downloading.
     *
     * ## OPTIONS
     *
     * <manifest>
     * : Path to the JSON manifest file.
     *
     * [--dry-run]
     * : Print what would be assigned without making changes.
     *
     * ## EXAMPLES
     *
     *   wp lxpg assign-terms wp-content/uploads/tussey-gallery-manifest-complete.json
     */
    public function assign_terms( array $args, array $assoc_args ) {
        $manifest_path = $args[0] ?? '';
        if ( ! file_exists( $manifest_path ) ) {
            WP_CLI::error( "Manifest file not found: $manifest_path" );
        }

        $data = json_decode( file_get_contents( $manifest_path ), true );
        if ( ! is_array( $data ) ) {
            WP_CLI::error( 'Invalid JSON in manifest.' );
        }

        $dry_run = (bool) ( $assoc_args['dry-run'] ?? false );
        $assigned = 0;
        $skipped  = 0;

        $progress = \WP_CLI\Utils\make_progress_bar( 'Assigning terms', count( $data ) );

        foreach ( $data as $photo ) {
            $web_url  = $photo['webUrl']  ?? '';
            $location = $photo['location'] ?? '';
            $tags     = $photo['tags']    ?? array();

            // Find the already-imported attachment by source URL
            $posts = get_posts( array(
                'post_type'   => 'attachment',
                'post_status' => 'inherit',
                'meta_key'    => '_lxpg_source_url',
                'meta_value'  => $web_url,
                'numberposts' => 1,
                'fields'      => 'ids',
            ) );

            if ( empty( $posts ) ) {
                $skipped++;
                $progress->tick();
                continue;
            }

            $attachment_id = $posts[0];

            if ( ! $dry_run ) {
                // Location
                $location_slug = self::resolve_location( $location );
                if ( $location_slug ) {
                    $loc_term = get_term_by( 'slug', $location_slug, 'lxpg_location' );
                    if ( $loc_term ) {
                        wp_set_object_terms( $attachment_id, array( $loc_term->term_id ), 'lxpg_location', false );
                    }
                }

                // Assign all matching categories from tags
                $category_slugs = self::resolve_categories( $tags );
                if ( ! empty( $category_slugs ) ) {
                    $term_ids = array();
                    foreach ( $category_slugs as $slug ) {
                        $term = get_term_by( 'slug', $slug, 'lxpg_category' );
                        if ( $term ) $term_ids[] = $term->term_id;
                    }
                    if ( $term_ids ) {
                        wp_set_object_terms( $attachment_id, $term_ids, 'lxpg_category', false );
                    }
                }

                // Store all original tags including category-map terms
                if ( ! empty( $tags ) ) {
                    wp_set_object_terms( $attachment_id, array_values( $tags ), 'lxpg_tag', false );
                }
            }

            $assigned++;
            $progress->tick();
        }

        $progress->finish();
        WP_CLI::success( sprintf(
            '%s%d photos assigned terms, %d skipped (not found in media library).',
            $dry_run ? '[dry-run] ' : '',
            $assigned,
            $skipped
        ) );
    }

    /**
     * Scan all categorized gallery attachments and assign lxpg_location terms
     * by extracting "Town" from "Description | Town, PA" title strings.
     * Only touches photos that have no location term yet.
     *
     * ## OPTIONS
     *
     * [--dry-run]
     * : Print what would be assigned without making changes.
     *
     * ## EXAMPLES
     *
     *   wp lxpg backfill-locations
     *   wp lxpg backfill-locations --dry-run
     */
    public function backfill_locations( array $args, array $assoc_args ) {
        $dry_run = (bool) ( $assoc_args['dry-run'] ?? false );

        $ids = get_posts( array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'post_mime_type' => 'image',
            'numberposts'    => -1,
            'fields'         => 'ids',
            'tax_query'      => array(
                array( 'taxonomy' => 'lxpg_category', 'operator' => 'EXISTS' ),
                array( 'taxonomy' => 'lxpg_location', 'operator' => 'NOT EXISTS' ),
            ),
        ) );

        WP_CLI::line( sprintf( '%d photos without a location term. Scanning titles...', count( $ids ) ) );

        $progress = \WP_CLI\Utils\make_progress_bar( 'Backfilling', count( $ids ) );
        $assigned = 0;
        $no_match = 0;

        foreach ( $ids as $id ) {
            $title = get_the_title( $id );

            // Match "Description | Town, PA" or "Description | Town PA"
            if ( preg_match( '/\|\s*(.+?)(?:,?\s*[A-Z]{2}\.?)?\s*$/u', $title, $m ) ) {
                $slug = self::resolve_location( trim( $m[1] ) );
                if ( $slug ) {
                    $term = get_term_by( 'slug', $slug, 'lxpg_location' );
                    if ( $term ) {
                        if ( ! $dry_run ) {
                            wp_set_object_terms( $id, array( $term->term_id ), 'lxpg_location', false );
                        }
                        $assigned++;
                        $progress->tick();
                        continue;
                    }
                }
            }
            $no_match++;
            $progress->tick();
        }

        $progress->finish();
        WP_CLI::success( sprintf(
            '%s%d assigned, %d had no recognisable town in title.',
            $dry_run ? '[dry-run] ' : '',
            $assigned,
            $no_match
        ) );
    }

    /**
     * Import photos directly from a SmartImage-format manifest.
     * Downloads each photo from its photoWeb URL and assigns authoritative
     * categories, subcategories, and keywords in one pass — no separate
     * sync-smartimage step needed.
     *
     * ## OPTIONS
     *
     * <manifest>
     * : Path to smartimage-manifest.json (produced by fetch-smartimage.py).
     *
     * [--dry-run]
     * : Print what would be imported without making changes.
     *
     * [--skip-existing]
     * : Skip photos whose photoWeb URL is already in the media library.
     *
     * ## EXAMPLES
     *
     *   wp lxpg migrate-smartimage wp-content/uploads/smartimage-manifest.json
     *   wp lxpg migrate-smartimage wp-content/uploads/smartimage-manifest.json --skip-existing
     */
    public static function migrate_smartimage( array $args, array $assoc_args ) {
        $manifest_path = $args[0] ?? '';
        if ( ! file_exists( $manifest_path ) ) {
            WP_CLI::error( "Manifest not found: $manifest_path" );
        }

        $data = json_decode( file_get_contents( $manifest_path ), true );
        if ( ! is_array( $data ) ) {
            WP_CLI::error( 'Invalid JSON.' );
        }

        $dry_run       = (bool) ( $assoc_args['dry-run']       ?? false );
        $skip_existing = (bool) ( $assoc_args['skip-existing'] ?? false );

        $cat_name_map = array(
            'pools'                  => 'pools',
            'pool'                   => 'pools',
            'hardscape'              => 'hardscape',
            'hardscaping'            => 'hardscape',
            'water features'         => 'water-features',
            'water feature'          => 'water-features',
            'landscape'              => 'landscape',
            'landscapes'             => 'landscape',
            'lighting'               => 'lighting',
            'pavilions & pergolas'   => 'pavilions-pergolas',
            'construction'           => 'construction',
        );

        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $imported = 0;
        $skipped  = 0;
        $failed   = 0;

        WP_CLI::line( sprintf( 'Processing %d photos%s...', count( $data ), $dry_run ? ' (dry run)' : '' ) );
        $progress = \WP_CLI\Utils\make_progress_bar( 'Importing', count( $data ) );

        foreach ( $data as $photo ) {
            $web_url       = $photo['photoWeb']      ?? '';
            $name          = $photo['photoName']     ?? '';
            $alt           = $photo['photoAlt']      ?? '';
            $photo_num     = $photo['photoNum']      ?? null;
            $categories    = $photo['categories']    ?? array();
            $subcategories = $photo['subcategories'] ?? array();
            $tags          = $photo['tags']          ?? array();

            if ( ! $web_url ) {
                $skipped++;
                $progress->tick();
                continue;
            }

            if ( $skip_existing ) {
                $existing = get_posts( array(
                    'post_type'   => 'attachment',
                    'post_status' => 'inherit',
                    'meta_key'    => '_lxpg_source_url',
                    'meta_value'  => $web_url,
                    'numberposts' => 1,
                    'fields'      => 'ids',
                ) );
                if ( ! empty( $existing ) ) {
                    $skipped++;
                    $progress->tick();
                    continue;
                }
            }

            if ( $dry_run ) {
                $imported++;
                $progress->tick();
                continue;
            }

            $attachment_id = media_sideload_image( $web_url, 0, $name, 'id' );
            if ( is_wp_error( $attachment_id ) ) {
                WP_CLI::warning( "Failed: $name — " . $attachment_id->get_error_message() );
                $failed++;
                $progress->tick();
                continue;
            }

            wp_update_post( array(
                'ID'         => $attachment_id,
                'post_title' => sanitize_text_field( $name ),
            ) );

            if ( $alt ) {
                update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
            }
            update_post_meta( $attachment_id, '_lxpg_source_url', esc_url_raw( $web_url ) );
            if ( $photo_num ) {
                update_post_meta( $attachment_id, '_lxpg_photo_num', absint( $photo_num ) );
            }
            // Location: extract "Town, PA" from "Description | Town, PA" in title
            if ( preg_match( '/\|\s*(.+?)(?:,?\s*[A-Z]{2}\.?)?\s*$/u', $name, $m ) ) {
                $loc_slug = self::resolve_location( trim( $m[1] ) );
                if ( $loc_slug ) {
                    $loc_term = get_term_by( 'slug', $loc_slug, 'lxpg_location' );
                    if ( $loc_term ) {
                        wp_set_object_terms( $attachment_id, array( $loc_term->term_id ), 'lxpg_location', false );
                    }
                }
            }

            // Categories (authoritative from SmartImage)
            $cat_ids = array();
            foreach ( $categories as $cat_name ) {
                $slug = $cat_name_map[ strtolower( trim( $cat_name ) ) ] ?? null;
                if ( $slug ) {
                    $term = get_term_by( 'slug', $slug, 'lxpg_category' );
                    if ( $term ) $cat_ids[] = $term->term_id;
                }
            }
            if ( $cat_ids ) {
                wp_set_object_terms( $attachment_id, $cat_ids, 'lxpg_category', false );
            }

            // Subcategories → matched ones become lxpg_category children; unmatched fall to keywords
            $clean_subcats = array_values( array_filter( array_map( 'trim', $subcategories ) ) );
            if ( $clean_subcats ) {
                $subcat_result = self::resolve_subcat_term_ids( $clean_subcats, $cat_ids );
                if ( $subcat_result['ids'] ) {
                    wp_set_object_terms( $attachment_id, $subcat_result['ids'], 'lxpg_category', true );
                }
                if ( $subcat_result['keywords'] ) {
                    wp_set_object_terms( $attachment_id, $subcat_result['keywords'], 'lxpg_keyword', true );
                }
            }

            // Tags → lxpg_keyword (searchable only)
            wp_set_object_terms( $attachment_id, array_values( $tags ), 'lxpg_keyword', true );

            $imported++;
            $progress->tick();
        }

        $progress->finish();

        WP_CLI::success( sprintf(
            '%s%d imported, %d skipped, %d failed.',
            $dry_run ? '[dry-run] ' : '',
            $imported,
            $skipped,
            $failed
        ) );
    }

    private static function resolve_location( string $raw ): ?string {
        if ( ! $raw ) return null;
        // Handle "Town, PA", "Town PA", "town pa" — strip state suffix, then look up
        $normalized = strtolower( trim( $raw ) );
        $normalized = preg_replace( '/[,\s]+[a-z]{2}\.?\s*$/', '', $normalized );
        return self::$location_map[ trim( $normalized ) ] ?? null;
    }

    /**
     * Sync taxonomy terms from a SmartImage-format manifest.
     *
     * The manifest is produced by fetch-smartimage.py and contains the
     * authoritative categories / subcategories / tags from SmartImage,
     * keyed by photoWeb URL which matches the _lxpg_source_url meta.
     *
     * ## OPTIONS
     *
     * <manifest>
     * : Path to the smartimage-manifest.json file.
     *
     * [--dry-run]
     * : Print what would be assigned without making changes.
     *
     * ## EXAMPLES
     *
     *   wp lxpg sync-smartimage smartimage-manifest.json
     */
    public function sync_smartimage( array $args, array $assoc_args ) {
        $manifest_path = $args[0] ?? '';
        if ( ! file_exists( $manifest_path ) ) {
            WP_CLI::error( "Manifest not found: $manifest_path" );
        }

        $data = json_decode( file_get_contents( $manifest_path ), true );
        if ( ! is_array( $data ) ) {
            WP_CLI::error( 'Invalid JSON.' );
        }

        $dry_run  = (bool) ( $assoc_args['dry-run'] ?? false );
        $updated  = 0;
        $skipped  = 0;
        $no_match = 0;

        // SmartImage category name → our lxpg_category slug
        $cat_name_map = array(
            'pools'                  => 'pools',
            'pool'                   => 'pools',
            'hardscape'              => 'hardscape',
            'hardscaping'            => 'hardscape',
            'water features'         => 'water-features',
            'water feature'          => 'water-features',
            'landscape'              => 'landscape',
            'landscapes'             => 'landscape',
            'lighting'               => 'lighting',
            'pavilions & pergolas'   => 'pavilions-pergolas',
            'pavilions and pergolas' => 'pavilions-pergolas',
            'construction'           => 'construction',
        );

        $progress = \WP_CLI\Utils\make_progress_bar( 'Syncing', count( $data ) );

        foreach ( $data as $photo ) {
            $web_url       = $photo['photoWeb']      ?? '';
            $categories    = $photo['categories']    ?? array();
            $subcategories = $photo['subcategories'] ?? array();
            $tags          = $photo['tags']          ?? array();
            $alt           = $photo['photoAlt']      ?? '';
            $photo_num     = $photo['photoNum']      ?? null;

            if ( ! $web_url ) {
                $skipped++;
                $progress->tick();
                continue;
            }

            // Find the attachment by source URL
            $posts = get_posts( array(
                'post_type'   => 'attachment',
                'post_status' => 'inherit',
                'meta_key'    => '_lxpg_source_url',
                'meta_value'  => $web_url,
                'numberposts' => 1,
                'fields'      => 'ids',
            ) );

            if ( empty( $posts ) ) {
                $no_match++;
                $progress->tick();
                continue;
            }

            $attachment_id = $posts[0];

            if ( ! $dry_run ) {
                // Map category names to term IDs
                $cat_term_ids = array();
                foreach ( $categories as $name ) {
                    $slug = $cat_name_map[ strtolower( trim( $name ) ) ] ?? null;
                    if ( $slug ) {
                        $term = get_term_by( 'slug', $slug, 'lxpg_category' );
                        if ( $term ) $cat_term_ids[] = $term->term_id;
                    }
                }
                if ( ! empty( $cat_term_ids ) ) {
                    wp_set_object_terms( $attachment_id, $cat_term_ids, 'lxpg_category', false );
                }

                // Subcategories → matched become lxpg_category children; unmatched fall to keywords
                $clean_subs = array_values( array_filter( array_map( 'trim', $subcategories ) ) );
                if ( $clean_subs ) {
                    $subcat_result = self::resolve_subcat_term_ids( $clean_subs, $cat_term_ids );
                    if ( $subcat_result['ids'] ) {
                        wp_set_object_terms( $attachment_id, $subcat_result['ids'], 'lxpg_category', true );
                    }
                    if ( $subcat_result['keywords'] ) {
                        wp_set_object_terms( $attachment_id, $subcat_result['keywords'], 'lxpg_keyword', true );
                    }
                }

                // Tags → lxpg_keyword (searchable only, never shown as chips)
                wp_set_object_terms( $attachment_id, array_values( $tags ), 'lxpg_keyword', true );

                // Alt text — fill in if missing
                if ( $alt && ! get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) {
                    update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
                }

                // Photo number from SmartImage
                if ( $photo_num ) {
                    update_post_meta( $attachment_id, '_lxpg_photo_num', absint( $photo_num ) );
                }
            }

            $updated++;
            $progress->tick();
        }

        $progress->finish();

        WP_CLI::success( sprintf(
            '%s%d synced, %d no URL match, %d skipped.',
            $dry_run ? '[dry-run] ' : '',
            $updated,
            $no_match,
            $skipped
        ) );
    }

    /**
     * Scan a full SmartImage manifest and set lxpg_parent_cat term meta on
     * every lxpg_tag term, recording which category owns that subcategory.
     * Uses corpus-level co-occurrence: the category that most commonly appears
     * alongside a subcategory across all photos is its owner.
     */
    private static function set_subcat_parent_meta( array $data, array $cat_name_map ): void {
        $counts = array(); // [subcat_name][cat_slug] => int

        foreach ( $data as $photo ) {
            $cats    = $photo['categories']    ?? array();
            $subcats = $photo['subcategories'] ?? array();

            $cat_slugs = array();
            foreach ( $cats as $name ) {
                $slug = $cat_name_map[ strtolower( trim( $name ) ) ] ?? null;
                if ( $slug ) $cat_slugs[] = $slug;
            }

            foreach ( $subcats as $subcat ) {
                foreach ( $cat_slugs as $slug ) {
                    $counts[ $subcat ][ $slug ] = ( $counts[ $subcat ][ $slug ] ?? 0 ) + 1;
                }
            }
        }

        foreach ( $counts as $subcat_name => $cat_votes ) {
            arsort( $cat_votes );
            $primary = array_key_first( $cat_votes );
            $term    = get_term_by( 'name', $subcat_name, 'lxpg_tag' );
            if ( $term ) {
                update_term_meta( $term->term_id, 'lxpg_parent_cat', $primary );
            }
        }
    }

    /**
     * Set lxpg_parent_cat term meta on all lxpg_tag terms from a manifest.
     * Run this once after any sync or import to fix subcategory chip filtering.
     *
     * ## OPTIONS
     *
     * <manifest>
     * : Path to smartimage-manifest.json
     *
     * ## EXAMPLES
     *
     *   wp lxpg build-subcat-parents wp-content/uploads/smartimage-manifest.json
     */
    public static function build_subcat_parents( array $args, array $assoc_args ) {
        $manifest_path = $args[0] ?? '';
        if ( ! file_exists( $manifest_path ) ) {
            WP_CLI::error( "Manifest not found: $manifest_path" );
        }

        $data = json_decode( file_get_contents( $manifest_path ), true );
        if ( ! is_array( $data ) ) {
            WP_CLI::error( 'Invalid JSON.' );
        }

        $cat_name_map = array(
            'pools'                  => 'swimming-pools',
            'pool'                   => 'swimming-pools',
            'hardscape'              => 'hardscaping',
            'hardscaping'            => 'hardscaping',
            'water features'         => 'water-features',
            'water feature'          => 'water-features',
            'landscape'              => 'landscapes',
            'landscapes'             => 'landscapes',
            'lighting'               => 'lighting',
            'pavilions & pergolas'   => 'pavilions-pergolas',
            'pavilions and pergolas' => 'pavilions-pergolas',
            'outdoor kitchens'       => 'outdoor-kitchens',
            'outdoor kitchen'        => 'outdoor-kitchens',
        );

        self::set_subcat_parent_meta( $data, $cat_name_map );
        WP_CLI::success( 'Subcategory parent meta updated.' );
    }

    /**
     * Given subcategory names and already-assigned parent term IDs, split them into
     * matched lxpg_category child term IDs and unmatched names that should become keywords.
     *
     * @param string[] $names       Subcategory names (already trimmed).
     * @param int[]    $parent_ids  Already-assigned parent term IDs for this photo.
     * @return array{ids: int[], keywords: string[]}
     */
    private static function resolve_subcat_term_ids( array $names, array $parent_ids ): array {
        $ids      = array();
        $keywords = array();
        foreach ( $names as $name ) {
            $slug = sanitize_title( $name );
            $term = get_term_by( 'slug', $slug, 'lxpg_category' );
            if ( ! $term ) {
                // Try name lookup (handles slugs WordPress auto-suffixed on collision)
                $matches = get_terms( array(
                    'taxonomy'   => 'lxpg_category',
                    'name'       => $name,
                    'hide_empty' => false,
                    'number'     => 5,
                ) );
                if ( ! is_wp_error( $matches ) && ! empty( $matches ) ) {
                    $term = null;
                    foreach ( $matches as $m ) {
                        if ( in_array( $m->parent, $parent_ids, true ) ) { $term = $m; break; }
                    }
                    if ( ! $term ) $term = $matches[0];
                }
            }
            if ( $term && $term->parent > 0 ) {
                $ids[] = $term->term_id;
            } else {
                $keywords[] = $name;
            }
        }
        return array( 'ids' => array_unique( $ids ), 'keywords' => $keywords );
    }

    /**
     * Restructure: fold lxpg_tag subcategories into lxpg_category as child terms.
     * Run once on staging after the taxonomy hierarchy is in place.
     *
     * ## OPTIONS
     *
     * [--dry-run]
     * : Show what would change without making modifications.
     *
     * [--purge-tags]
     * : Delete all lxpg_tag terms after migrating (safe once restructure is verified).
     *
     * ## EXAMPLES
     *
     *   wp lxpg restructure-taxonomy --dry-run
     *   wp lxpg restructure-taxonomy
     *   wp lxpg restructure-taxonomy --purge-tags
     */
    public static function restructure_taxonomy( array $args, array $assoc_args ) {
        $dry_run    = (bool) ( $assoc_args['dry-run']    ?? false );
        $purge_tags = (bool) ( $assoc_args['purge-tags'] ?? false );

        $auth_map = array(
            'lighting'           => array( 'Underwater', 'Path Lights', 'Up Lights', 'Moon Lights', 'Wall Lights', 'Amp' ),
            'pavilions-pergolas' => array( 'Wood', 'Vinyl', 'Shade Curtain', 'Shade Top' ),
            'pools'              => array( 'Outdoor', 'Indoor', 'Pool House' ),
            'water-features'     => array( 'Ponds', 'Stream', 'Waterfall', 'Fountain', 'Slate Urn', 'Copper Bowl', 'Bubbling Rock', 'Bog Filtration', 'Fish', 'Premiere Collection', 'Simplicity Series', 'Pondless' ),
            'hardscape'          => array( 'Patio', 'Walkway', 'Sidewalk', 'Steps', 'Seating Wall', 'Retaining Wall', 'Paver Art', 'Stepping Stones', 'Driveway', 'Fireplace', 'Outdoor Kitchen', 'Pillar' ),
            'construction'       => array(),
            'landscape'          => array( 'Trees', 'Perrenials', 'Shrubs', 'Mulch Beds', 'Gravel Beds', 'Mountain Boulders' ),
        );

        // Remove any child terms accidentally created under construction (construction has no subcategories).
        $construction = get_term_by( 'slug', 'construction', 'lxpg_category' );
        if ( $construction ) {
            $stale_children = get_terms( array( 'taxonomy' => 'lxpg_category', 'parent' => $construction->term_id, 'hide_empty' => false ) );
            if ( ! is_wp_error( $stale_children ) && ! empty( $stale_children ) ) {
                foreach ( $stale_children as $child ) {
                    WP_CLI::log( "Deleting stale construction child: {$child->name}" );
                    if ( ! $dry_run ) wp_delete_term( $child->term_id, 'lxpg_category' );
                }
            }
        }

        // Rename old parent slugs to authoritative slugs.
        $renames = array(
            'swimming-pools' => array( 'slug' => 'pools',     'name' => 'Pools' ),
            'hardscaping'    => array( 'slug' => 'hardscape', 'name' => 'Hardscape' ),
            'landscapes'     => array( 'slug' => 'landscape', 'name' => 'Landscape' ),
        );
        foreach ( $renames as $old_slug => $new ) {
            $term = get_term_by( 'slug', $old_slug, 'lxpg_category' );
            if ( $term ) {
                WP_CLI::log( "Renaming $old_slug -> {$new['slug']}" );
                if ( ! $dry_run ) {
                    wp_update_term( $term->term_id, 'lxpg_category', array( 'name' => $new['name'], 'slug' => $new['slug'] ) );
                }
            }
        }

        // outdoor-kitchens is no longer a top-level category; reassign its photos to hardscape.
        $outdoor = get_term_by( 'slug', 'outdoor-kitchens', 'lxpg_category' );
        if ( $outdoor ) {
            $hardscape = get_term_by( 'slug', 'hardscape', 'lxpg_category' );
            $photos    = get_posts( array(
                'post_type' => 'attachment', 'post_status' => 'inherit',
                'numberposts' => -1, 'fields' => 'ids',
                'tax_query' => array( array( 'taxonomy' => 'lxpg_category', 'terms' => $outdoor->term_id ) ),
            ) );
            WP_CLI::log( sprintf( 'Reassigning %d outdoor-kitchens photos -> hardscape', count( $photos ) ) );
            if ( ! $dry_run ) {
                foreach ( $photos as $id ) {
                    wp_remove_object_terms( $id, $outdoor->term_id, 'lxpg_category' );
                    if ( $hardscape ) wp_set_object_terms( $id, $hardscape->term_id, 'lxpg_category', true );
                }
                wp_delete_term( $outdoor->term_id, 'lxpg_category' );
            }
        }

        // Ensure construction category exists.
        if ( ! get_term_by( 'slug', 'construction', 'lxpg_category' ) ) {
            WP_CLI::log( 'Creating construction category' );
            if ( ! $dry_run ) wp_insert_term( 'Construction', 'lxpg_category', array( 'slug' => 'construction' ) );
        }

        // Ensure all child terms exist under their correct parents.
        foreach ( $auth_map as $parent_slug => $children ) {
            $parent = get_term_by( 'slug', $parent_slug, 'lxpg_category' );
            if ( ! $parent ) {
                WP_CLI::warning( "Parent not found after renames: $parent_slug — skipping its children." );
                continue;
            }
            foreach ( $children as $child_name ) {
                $existing = get_terms( array( 'taxonomy' => 'lxpg_category', 'name' => $child_name, 'hide_empty' => false, 'number' => 5 ) );
                $child    = null;
                if ( ! is_wp_error( $existing ) ) {
                    foreach ( $existing as $t ) {
                        if ( $t->parent === $parent->term_id ) { $child = $t; break; }
                    }
                }
                if ( ! $child ) {
                    WP_CLI::log( "Creating child \"$child_name\" under $parent_slug" );
                    if ( ! $dry_run ) {
                        wp_insert_term( $child_name, 'lxpg_category', array( 'parent' => $parent->term_id ) );
                    }
                }
            }
        }

        // Build a lookup: lowercase subcategory name -> lxpg_category child term ID.
        $subcat_lookup = array();
        foreach ( $auth_map as $parent_slug => $children ) {
            $parent = get_term_by( 'slug', $parent_slug, 'lxpg_category' );
            if ( ! $parent ) continue;
            foreach ( $children as $child_name ) {
                $matches = get_terms( array( 'taxonomy' => 'lxpg_category', 'name' => $child_name, 'hide_empty' => false, 'number' => 5 ) );
                if ( is_wp_error( $matches ) ) continue;
                foreach ( $matches as $t ) {
                    if ( $t->parent === $parent->term_id ) {
                        $subcat_lookup[ strtolower( $child_name ) ] = $t->term_id;
                        break;
                    }
                }
            }
        }

        // Migrate all attachments that have lxpg_tag terms.
        $attachment_ids = get_posts( array(
            'post_type' => 'attachment', 'post_status' => 'inherit',
            'numberposts' => -1, 'fields' => 'ids',
            'tax_query' => array( array( 'taxonomy' => 'lxpg_tag', 'operator' => 'EXISTS' ) ),
        ) );

        WP_CLI::log( sprintf( '%d attachments with lxpg_tag terms to migrate.', count( $attachment_ids ) ) );
        $progress = \WP_CLI\Utils\make_progress_bar( 'Migrating', count( $attachment_ids ) );
        $migrated = 0;
        $unmapped = array();

        foreach ( $attachment_ids as $id ) {
            $tags = wp_get_object_terms( $id, 'lxpg_tag' );
            if ( is_wp_error( $tags ) || empty( $tags ) ) { $progress->tick(); continue; }

            $new_ids      = array();
            $new_keywords = array();
            foreach ( $tags as $tag ) {
                $key = strtolower( trim( $tag->name ) );
                if ( isset( $subcat_lookup[ $key ] ) ) {
                    $new_ids[] = $subcat_lookup[ $key ];
                } else {
                    $new_keywords[] = $tag->name;
                    $unmapped[]     = $tag->name;
                }
            }

            if ( ! $dry_run ) {
                if ( $new_ids ) {
                    wp_set_object_terms( $id, array_unique( $new_ids ), 'lxpg_category', true );
                }
                if ( $new_keywords ) {
                    wp_set_object_terms( $id, $new_keywords, 'lxpg_keyword', true );
                }
                wp_set_object_terms( $id, array(), 'lxpg_tag', false );
            }

            $migrated++;
            $progress->tick();
        }

        $progress->finish();

        if ( ! empty( $unmapped ) ) {
            WP_CLI::log( 'Moved to keywords (not in authoritative subcategory list): ' . implode( ', ', array_unique( $unmapped ) ) );
        }

        if ( $purge_tags && ! $dry_run ) {
            $all_tags = get_terms( array( 'taxonomy' => 'lxpg_tag', 'hide_empty' => false ) );
            if ( ! is_wp_error( $all_tags ) ) {
                foreach ( $all_tags as $tag ) wp_delete_term( $tag->term_id, 'lxpg_tag' );
                WP_CLI::log( 'lxpg_tag terms purged.' );
            }
        }

        WP_CLI::success( sprintf(
            '%s%d photos migrated.%s',
            $dry_run ? '[dry-run] ' : '',
            $migrated,
            $purge_tags ? ' Tags purged.' : ' Run with --purge-tags when ready to clean up lxpg_tag terms.'
        ) );
    }

    /**
     * Repair broken taxonomy state left by failed restructure runs.
     *
     * 1. Merges duplicate Hardscape/Hardscaping top-level terms — whichever has more
     *    photos becomes canonical (slug "hardscape"), the other is deleted.
     * 2. Creates missing Landscape child terms.
     *
     * ## OPTIONS
     *
     * [--dry-run]
     * : Preview changes without writing to the database.
     *
     * ## EXAMPLES
     *
     *   wp lxpg repair-taxonomy --dry-run
     *   wp lxpg repair-taxonomy
     */
    public static function repair_taxonomy( array $args, array $assoc_args ) {
        $dry_run = (bool) ( $assoc_args['dry-run'] ?? false );
        if ( $dry_run ) WP_CLI::line( '--- DRY RUN ---' );

        // ------------------------------------------------------------------ //
        // Step 1 — Deduplicate Hardscape / Hardscaping
        // ------------------------------------------------------------------ //
        $candidates = get_terms( array(
            'taxonomy'   => 'lxpg_category',
            'parent'     => 0,
            'hide_empty' => false,
        ) );
        $hardscap_terms = array_values( array_filter( $candidates, function ( $t ) {
            return strcasecmp( substr( $t->name, 0, 8 ), 'Hardscap' ) === 0;
        } ) );

        if ( count( $hardscap_terms ) < 2 ) {
            WP_CLI::line( count( $hardscap_terms ) === 1
                ? 'Hardscape: only one term found — no dedup needed.'
                : 'Hardscape: no matching terms found.' );
        } else {
            // Sort descending by photo count so index 0 is the winner.
            usort( $hardscap_terms, function ( $a, $b ) {
                return $b->count - $a->count;
            } );
            $winner = $hardscap_terms[0];
            WP_CLI::line( sprintf( 'Hardscape canonical: "%s" (ID %d, %d photos)',
                $winner->name, $winner->term_id, $winner->count ) );

            // Delete losers FIRST so the winner's slug rename doesn't hit a collision.
            for ( $i = 1; $i < count( $hardscap_terms ); $i++ ) {
                $loser   = $hardscap_terms[ $i ];
                $objects = get_objects_in_term( $loser->term_id, 'lxpg_category' );
                WP_CLI::line( sprintf( 'Merging "%s" (ID %d, %d photos) into canonical',
                    $loser->name, $loser->term_id, count( $objects ) ) );
                if ( ! $dry_run ) {
                    foreach ( $objects as $obj_id ) {
                        wp_remove_object_terms( (int) $obj_id, $loser->term_id, 'lxpg_category' );
                        wp_set_object_terms( (int) $obj_id, $winner->term_id, 'lxpg_category', true );
                    }
                    wp_delete_term( $loser->term_id, 'lxpg_category' );
                    WP_CLI::line( sprintf( '  Deleted "%s" (ID %d)', $loser->name, $loser->term_id ) );
                }
            }

            // Now rename the winner — slug is free.
            if ( ! $dry_run ) {
                wp_update_term( $winner->term_id, 'lxpg_category', array(
                    'name' => 'Hardscape',
                    'slug' => 'hardscape',
                ) );
                WP_CLI::line( sprintf( 'Renamed canonical to slug "hardscape".' ) );
            }
        }

        // ------------------------------------------------------------------ //
        // Step 2 — Recreate missing Landscape child terms
        // ------------------------------------------------------------------ //
        $landscape = get_term_by( 'slug', 'landscape', 'lxpg_category' );
        if ( ! $landscape ) {
            WP_CLI::warning( 'No term with slug "landscape" found — skipping child creation.' );
        } else {
            $children = array( 'Trees', 'Perrenials', 'Shrubs', 'Mulch Beds', 'Gravel Beds', 'Mountain Boulders' );
            foreach ( $children as $child_name ) {
                $existing = get_terms( array(
                    'taxonomy'   => 'lxpg_category',
                    'parent'     => $landscape->term_id,
                    'name'       => $child_name,
                    'hide_empty' => false,
                    'number'     => 1,
                ) );
                if ( ! empty( $existing ) && ! is_wp_error( $existing ) ) {
                    WP_CLI::line( "Landscape child already exists: $child_name" );
                    continue;
                }
                WP_CLI::line( "Creating Landscape child: $child_name" );
                if ( ! $dry_run ) {
                    $result = wp_insert_term( $child_name, 'lxpg_category', array( 'parent' => $landscape->term_id ) );
                    if ( is_wp_error( $result ) ) {
                        WP_CLI::warning( "  Failed to create $child_name: " . $result->get_error_message() );
                    }
                }
            }
        }

        WP_CLI::success( $dry_run ? 'Dry run complete.' : 'Repair complete.' );
    }

    /**
     * Wipe all lxpg_category terms and reseed the authoritative 7-category hierarchy.
     * Run wp lxpg sync-smartimage afterward to repopulate photo assignments.
     *
     * [--dry-run]
     * : Preview what would be deleted/created without writing.
     *
     * ## EXAMPLES
     *
     *   wp lxpg reset-taxonomy --dry-run
     *   wp lxpg reset-taxonomy
     *   wp lxpg sync-smartimage wp-content/uploads/smartimage-manifest.json
     */
    public static function reset_taxonomy( array $args, array $assoc_args ) {
        $dry_run = (bool) ( $assoc_args['dry-run'] ?? false );
        if ( $dry_run ) WP_CLI::line( '--- DRY RUN ---' );

        // Get all terms, children first so wp_delete_term doesn't re-parent them.
        $all_terms = get_terms( array(
            'taxonomy'   => 'lxpg_category',
            'hide_empty' => false,
            'number'     => 0,
            'parent'     => '',
        ) );
        if ( is_wp_error( $all_terms ) ) $all_terms = array();

        usort( $all_terms, function ( $a, $b ) {
            return $b->parent - $a->parent; // children (parent>0) before roots (parent=0)
        } );

        WP_CLI::line( sprintf( 'Deleting %d existing lxpg_category terms...', count( $all_terms ) ) );
        if ( ! $dry_run ) {
            foreach ( $all_terms as $term ) {
                wp_delete_term( $term->term_id, 'lxpg_category' );
            }
            delete_option( 'lxpg_terms_seeded_v3' );
        }

        $hierarchy = array(
            'lighting'           => array( 'name' => 'Lighting',            'children' => array( 'Underwater', 'Path Lights', 'Up Lights', 'Moon Lights', 'Wall Lights', 'Amp' ) ),
            'pavilions-pergolas' => array( 'name' => 'Pavilions & Pergolas', 'children' => array( 'Wood', 'Vinyl', 'Shade Curtain', 'Shade Top' ) ),
            'pools'              => array( 'name' => 'Pools',               'children' => array( 'Outdoor', 'Indoor', 'Pool House' ) ),
            'water-features'     => array( 'name' => 'Water Features',      'children' => array( 'Ponds', 'Stream', 'Waterfall', 'Fountain', 'Slate Urn', 'Copper Bowl', 'Bubbling Rock', 'Bog Filtration', 'Fish', 'Premiere Collection', 'Simplicity Series', 'Pondless' ) ),
            'hardscape'          => array( 'name' => 'Hardscape',           'children' => array( 'Patio', 'Walkway', 'Sidewalk', 'Steps', 'Seating Wall', 'Retaining Wall', 'Paver Art', 'Stepping Stones', 'Driveway', 'Fireplace', 'Outdoor Kitchen', 'Pillar' ) ),
            'construction'       => array( 'name' => 'Construction',        'children' => array() ),
            'landscape'          => array( 'name' => 'Landscape',           'children' => array( 'Trees', 'Perrenials', 'Shrubs', 'Mulch Beds', 'Gravel Beds', 'Mountain Boulders' ) ),
        );

        WP_CLI::line( 'Seeding fresh hierarchy...' );
        if ( ! $dry_run ) {
            foreach ( $hierarchy as $slug => $data ) {
                $result = wp_insert_term( $data['name'], 'lxpg_category', array( 'slug' => $slug ) );
                if ( is_wp_error( $result ) ) {
                    WP_CLI::warning( "Failed to create {$data['name']}: " . $result->get_error_message() );
                    continue;
                }
                $parent_id = $result['term_id'];
                WP_CLI::line( "  {$data['name']} (ID $parent_id)" );
                foreach ( $data['children'] as $child_name ) {
                    $cr = wp_insert_term( $child_name, 'lxpg_category', array( 'parent' => $parent_id ) );
                    if ( is_wp_error( $cr ) ) {
                        WP_CLI::warning( "    child $child_name: " . $cr->get_error_message() );
                    }
                }
            }
            update_option( 'lxpg_terms_seeded_v3', true );
        }

        WP_CLI::success( $dry_run
            ? 'Dry run complete. Run without --dry-run then sync-smartimage.'
            : 'Taxonomy reset. Now run: wp lxpg sync-smartimage wp-content/uploads/smartimage-manifest.json'
        );
    }

    private static function resolve_categories( array $tags ): array {
        $slugs = array();
        foreach ( $tags as $tag ) {
            $slug = self::$category_map[ strtolower( trim( $tag ) ) ] ?? null;
            if ( $slug && ! in_array( $slug, $slugs, true ) ) {
                $slugs[] = $slug;
            }
        }
        return $slugs;
    }
}

WP_CLI::add_command( 'lxpg migrate',              array( 'LXPG_Migrator', 'migrate' ) );
WP_CLI::add_command( 'lxpg assign-terms',        array( 'LXPG_Migrator', 'assign_terms' ) );
WP_CLI::add_command( 'lxpg backfill-locations',  array( 'LXPG_Migrator', 'backfill_locations' ) );
WP_CLI::add_command( 'lxpg sync-smartimage',     array( 'LXPG_Migrator', 'sync_smartimage' ) );
WP_CLI::add_command( 'lxpg migrate-smartimage',  array( 'LXPG_Migrator', 'migrate_smartimage' ) );
WP_CLI::add_command( 'lxpg build-subcat-parents', array( 'LXPG_Migrator', 'build_subcat_parents' ) );
WP_CLI::add_command( 'lxpg restructure-taxonomy', array( 'LXPG_Migrator', 'restructure_taxonomy' ) );
WP_CLI::add_command( 'lxpg repair-taxonomy',     array( 'LXPG_Migrator', 'repair_taxonomy' ) );
WP_CLI::add_command( 'lxpg reset-taxonomy',      array( 'LXPG_Migrator', 'reset_taxonomy' ) );
