<?php if ( ! defined( 'ABSPATH' ) ) exit;
$search = sanitize_text_field( wp_unslash( $_GET['lxpg_s'] ?? '' ) );
?>
<div class="wrap">
    <h1 class="wp-heading-inline">Photo Gallery</h1>
    <a href="<?php echo esc_url( admin_url( 'media-new.php' ) ); ?>" class="page-title-action">Add Photo</a>
    <span class="title-count theme-count"><?php echo absint( $total_found ); ?></span>
    <hr class="wp-header-end">

    <div class="tablenav top">
        <form method="get" class="search-box">
            <input type="hidden" name="page" value="lxpg-gallery">
            <label class="screen-reader-text" for="lxpg-search-input">Search photos:</label>
            <input type="search"
                   id="lxpg-search-input"
                   name="lxpg_s"
                   value="<?php echo esc_attr( $search ); ?>"
                   placeholder="Search by name, number, category&hellip;">
            <button type="submit" class="button">Search</button>
            <?php if ( $search ) : ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=lxpg-gallery' ) ); ?>" class="button">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th scope="col" style="width:60px;">#</th>
                <th scope="col" style="width:72px;">Thumb</th>
                <th scope="col">Name</th>
                <th scope="col">Categories</th>
                <th scope="col" style="width:80px;">Edit</th>
            </tr>
        </thead>
        <tbody>
            <?php if ( empty( $photos ) ) : ?>
            <tr>
                <td colspan="5">No gallery photos found.</td>
            </tr>
            <?php else : ?>
            <?php foreach ( $photos as $photo ) :
                $num       = get_post_meta( $photo->ID, '_lxpg_photo_num', true );
                $thumb_url = wp_get_attachment_image_url( $photo->ID, array( 50, 50 ) );
                $cat_terms = wp_get_object_terms( $photo->ID, 'lxpg_category' );
                $parents   = is_array( $cat_terms )
                    ? array_filter( $cat_terms, fn( $t ) => $t->parent === 0 )
                    : array();
                $cats      = implode( ', ', array_map( fn( $t ) => $t->name, $parents ) );
                $edit_url  = get_edit_post_link( $photo->ID );
            ?>
            <tr>
                <td><?php echo $num ? absint( $num ) : '&mdash;'; ?></td>
                <td>
                    <?php if ( $thumb_url ) : ?>
                        <img src="<?php echo esc_url( $thumb_url ); ?>"
                             alt=""
                             width="50"
                             height="50"
                             style="object-fit:cover;border-radius:2px;">
                    <?php endif; ?>
                </td>
                <td><?php echo esc_html( $photo->post_title ); ?></td>
                <td><?php echo esc_html( $cats ); ?></td>
                <td>
                    <a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small">Edit</a>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <?php if ( $total_pages > 1 ) : ?>
    <div class="tablenav bottom">
        <div class="tablenav-pages">
            <?php
            echo paginate_links( array(
                'base'      => add_query_arg( 'paged', '%#%' ),
                'format'    => '',
                'prev_text' => '&laquo;',
                'next_text' => '&raquo;',
                'total'     => $total_pages,
                'current'   => $paged,
            ) );
            ?>
        </div>
    </div>
    <?php endif; ?>
</div>
