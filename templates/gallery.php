<?php
/**
 * Gallery template — shared by [photo_gallery] shortcode and the BB module.
 * Expects $wp_query (WP_Query) in scope.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$categories     = get_terms( array( 'taxonomy' => 'lxpg_category', 'parent' => 0, 'hide_empty' => true ) );

$current_cat    = absint( $_GET['lxpg_cat'] ?? 0 );
$cat_param_set  = isset( $_GET['lxpg_cat'] ); // distinguish a fresh load from an explicit "All" click
$current_tag    = sanitize_title( $_GET['lxpg_tag'] ?? '' );
$current_search = sanitize_text_field( $_GET['lxpg_s'] ?? '' );
$paged          = max( 1, absint( get_query_var( 'paged', 1 ) ) );
$base_url       = strtok( $_SERVER['REQUEST_URI'] ?? '', '?' );
// Strip an existing /page/N/ segment so pagination links don't nest a second one
// (e.g. /photo-gallery/page/6/ must resolve back to /photo-gallery/ before /page/20/ is appended).
$base_url       = preg_replace( '#/page/\d+/?$#', '/', $base_url );

// Preserved base: carries search through category/tag link changes.
$preserved = array_filter( array(
    'lxpg_s' => $current_search,
) );
$filtered_base = $preserved ? add_query_arg( $preserved, $base_url ) : $base_url;

$gallery_tags = array();
if ( $current_cat ) {
    $gallery_tags = get_terms( array(
        'taxonomy'   => 'lxpg_category',
        'parent'     => $current_cat,
        'hide_empty' => true,
        'orderby'    => 'name',
        'order'      => 'ASC',
    ) );
    if ( is_wp_error( $gallery_tags ) ) $gallery_tags = array();
}
?>

<div id="lxpg-gallery" class="lxpg-gallery" data-per-page="<?php echo absint( $wp_query->query_vars['posts_per_page'] ); ?>">

    <?php /* Search bar — centered above filters */ ?>
    <div class="lxpg-search-wrap">
        <form class="lxpg-search-form" method="get" action="<?php echo esc_url( $base_url ); ?>">
            <?php if ( $current_cat ) : ?>
                <input type="hidden" name="lxpg_cat" value="<?php echo absint( $current_cat ); ?>">
            <?php endif; ?>
            <?php if ( $current_tag ) : ?>
                <input type="hidden" name="lxpg_tag" value="<?php echo esc_attr( $current_tag ); ?>">
            <?php endif; ?>
            <input type="search"
                   name="lxpg_s"
                   class="lxpg-search-input"
                   placeholder="Type to search"
                   value="<?php echo esc_attr( $current_search ); ?>">
            <button type="submit" class="lxpg-search-submit" aria-label="Search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
            </button>
            <?php if ( $current_search ) : ?>
                <?php
                $clear_url = $base_url;
                if ( $current_cat ) $clear_url = add_query_arg( 'lxpg_cat', $current_cat, $clear_url );
                if ( $current_tag ) $clear_url = add_query_arg( 'lxpg_tag', $current_tag, $clear_url );
                ?>
                <a class="lxpg-search-clear" href="<?php echo esc_url( $clear_url ); ?>"
                   aria-label="Clear search">&times;</a>
            <?php endif; ?>
        </form>
    </div>

    <?php /* Category filter tabs */ ?>
    <div class="lxpg-filter-tabs" role="tablist">
        <a class="lxpg-tab<?php echo ( $cat_param_set && ! $current_cat ) ? ' is-active' : ''; ?>"
           href="<?php echo esc_url( add_query_arg( 'lxpg_cat', 0, $filtered_base ) ); ?>#lxpg-gallery"
           data-cat="0">All</a>
        <?php if ( ! is_wp_error( $categories ) ) : foreach ( $categories as $cat ) : ?>
            <a class="lxpg-tab<?php echo $current_cat === $cat->term_id ? ' is-active' : ''; ?>"
               href="<?php echo esc_url( add_query_arg( 'lxpg_cat', $cat->term_id, $filtered_base ) ); ?>"
               data-cat="<?php echo absint( $cat->term_id ); ?>">
                <?php echo esc_html( $cat->name ); ?>
            </a>
        <?php endforeach; endif; ?>
    </div>

    <?php /* Tag / subcategory chips */ ?>
    <?php if ( ! is_wp_error( $gallery_tags ) && ! empty( $gallery_tags ) ) : ?>
    <div class="lxpg-tag-filters">
        <?php foreach ( $gallery_tags as $tag ) :
            $tag_url     = add_query_arg( 'lxpg_tag', $tag->slug, $current_cat ? add_query_arg( 'lxpg_cat', $current_cat, $filtered_base ) : $filtered_base );
            $clear_url   = $current_cat ? add_query_arg( 'lxpg_cat', $current_cat, $filtered_base ) : $filtered_base;
            $is_active   = $current_tag === $tag->slug;
            ?>
            <a class="lxpg-tag-chip<?php echo $is_active ? ' is-active' : ''; ?>"
               href="<?php echo esc_url( $is_active ? $clear_url : $tag_url ); ?>">
                <?php echo esc_html( $tag->name ); ?>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ( $current_search ) : ?>
    <p class="lxpg-search-summary">
        Showing results for <strong><?php echo esc_html( $current_search ); ?></strong>
        &mdash; <?php echo absint( $wp_query->found_posts ); ?> photo<?php echo $wp_query->found_posts !== 1 ? 's' : ''; ?> found.
    </p>
    <?php endif; ?>

    <div class="lxpg-grid" id="lxpg-grid">
        <?php if ( $wp_query->have_posts() ) :
            while ( $wp_query->have_posts() ) :
                $wp_query->the_post();
                include LXPG_DIR . 'templates/gallery-item.php';
            endwhile;
            wp_reset_postdata();
        else : ?>
            <p class="lxpg-no-results">No photos found<?php echo $current_search ? ' for &ldquo;' . esc_html( $current_search ) . '&rdquo;' : ''; ?>. Try a different search or filter.</p>
        <?php endif; ?>
    </div><!-- .lxpg-grid -->

    <?php /* Load More / infinite scroll sentinel */ ?>
    <?php if ( $wp_query->max_num_pages > 1 ) : ?>
    <div class="lxpg-pagination">
        <button class="lxpg-load-more"
                data-paged="2"
                data-max-pages="<?php echo absint( $wp_query->max_num_pages ); ?>"
                data-cat="<?php echo absint( $current_cat ); ?>"
                data-tag="<?php echo esc_attr( $current_tag ); ?>"
                data-search="<?php echo esc_attr( $current_search ); ?>">
            Load More
        </button>
        <noscript>
            <?php
            echo paginate_links( array(
                'total'   => $wp_query->max_num_pages,
                'current' => $paged,
                'base'    => trailingslashit( $base_url ) . '%_%',
                'format'  => 'page/%#%/',
            ) );
            ?>
        </noscript>
    </div>
    <?php endif; ?>

</div><!-- .lxpg-gallery -->
