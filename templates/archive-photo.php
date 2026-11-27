<?php
/**
 * Template for lxpg_category and lxpg_location taxonomy archives.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

get_header();

$term     = get_queried_object();
$per_page = 12;
$query    = LXPG_Query::from_request( $per_page );
$wp_query = $query->get_query();

LXPG_Assets::enqueue();
?>

<main id="lxpg-archive" class="lxpg-archive-page">

    <header class="lxpg-archive-header">
        <h1><?php echo esc_html( $term->name ); ?></h1>
        <?php if ( ! empty( $term->description ) ) : ?>
            <p><?php echo esc_html( $term->description ); ?></p>
        <?php endif; ?>
    </header>

    <?php include LXPG_DIR . 'templates/gallery.php'; ?>

</main>

<?php get_footer(); ?>
