<?php
/**
 * Single gallery item. Expects the loop to have called the_post().
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$id        = get_the_ID();
$raw_title = get_the_title();

// Many titles are stored as "Description | Town, PA" from the source gallery.
// Split at the pipe to get a clean display title and an inline location string.
$display_title = $raw_title;
$inline_loc    = '';
if ( preg_match( '/^(.+?)\s*\|\s*(.+?)(?:,\s*[A-Z]{2})?\s*$/u', $raw_title, $m ) ) {
    $display_title = trim( $m[1] );
    $inline_loc    = trim( $m[2] );
}

$alt      = get_post_meta( $id, '_wp_attachment_image_alt', true ) ?: $display_title;
$photo_num = get_post_meta( $id, '_lxpg_photo_num', true );

// Caption shows the full title so nothing is dropped — only strip a trailing
// state abbreviation ("…, PA"). The pipe-split above is kept only for the
// location/description metadata used by the lightbox.
$caption_base  = trim( preg_replace( '/\s*,\s*[A-Z]{2}\s*$/u', '', $raw_title ) );
$caption_title = $photo_num ? absint( $photo_num ) . ': ' . $caption_base : $caption_base;
// Lightbox href: a resized JPEG rather than the original. Crawlers (Ahrefs)
// follow this link, and browsers only use it as the fallback when srcset is
// unsupported. Falls back to full size if 1536x1536 wasn't generated
// (originals narrower than 1536px).
$web_url = wp_get_attachment_image_url( $id, '1536x1536' ) ?: wp_get_attachment_url( $id );

// Lightbox srcset: the same Imagify WebP set the thumbnail <source> uses.
// Imagify names WebP variants "<file>.webp" next to each size. GLightbox's
// JS-built <img> never gets Imagify's next-gen swap, so we build it here.
// Only sizes that really exist and have a WebP on disk are included, so a
// missing conversion can never produce a broken lightbox image.
$lightbox_srcset = array();
$upload_dir      = dirname( (string) get_attached_file( $id ) );
foreach ( array( 'large', '1536x1536', 'full' ) as $size ) {
    $src = wp_get_attachment_image_src( $id, $size );
    if ( ! $src || empty( $src[1] ) ) {
        continue;
    }
    // Intermediate sizes fall back to full when not generated; skip those
    // so 'full' isn't listed twice under a smaller width.
    if ( 'full' !== $size && empty( $src[3] ) ) {
        continue;
    }
    $width = (int) $src[1];
    if ( isset( $lightbox_srcset[ $width ] ) ) {
        continue;
    }
    if ( ! file_exists( $upload_dir . '/' . wp_basename( $src[0] ) . '.webp' ) ) {
        continue;
    }
    $lightbox_srcset[ $width ] = esc_url( $src[0] . '.webp' ) . ' ' . $width . 'w';
}
ksort( $lightbox_srcset );
$lightbox_srcset = implode( ', ', $lightbox_srcset );

// Prefer the taxonomy term; fall back to location extracted from the title string.
$tax_locs = wp_get_object_terms( $id, 'lxpg_location', array( 'fields' => 'names' ) );
$location = ( ! is_wp_error( $tax_locs ) && ! empty( $tax_locs ) )
    ? $tax_locs[0]
    : $inline_loc;

$categories = wp_get_object_terms( $id, 'lxpg_category', array( 'fields' => 'names' ) );
$category   = ( ! is_wp_error( $categories ) && ! empty( $categories ) ) ? $categories[0] : '';
?>
<div class="lxpg-item">
    <a href="<?php echo esc_url( $web_url ); ?>"
       class="glightbox"
       data-gallery="lxpg-main"
       data-title="<?php echo esc_attr( $caption_title ); ?>"
       data-description="<?php echo esc_attr( implode( ' · ', array_filter( array( $location, $category ) ) ) ); ?>"
       <?php if ( $lightbox_srcset ) : ?>data-srcset="<?php echo esc_attr( $lightbox_srcset ); ?>" data-sizes="100vw"<?php endif; ?>>
        <?php
        // Grid cells are 1/2/3 columns wide (see .lxpg-grid breakpoints in
        // frontend.css), not the fixed 300px 'medium' size — override the
        // auto-generated `sizes` so the browser fetches a matching srcset width.
        echo wp_get_attachment_image( $id, 'large', false, array(
            'alt'     => esc_attr( $alt ),
            'loading' => 'lazy',
            'class'   => 'lxpg-thumb',
            'sizes'   => '(max-width: 600px) 100vw, (max-width: 1024px) 50vw, 33vw',
        ) ); ?>
        <?php if ( $caption_title ) : ?>
        <div class="lxpg-item-overlay">
            <span class="lxpg-item-overlay-text">
                <span class="lxpg-caption-title"><?php echo esc_html( $caption_title ); ?></span>
            </span>
        </div>
        <?php endif; ?>
    </a>
</div>
