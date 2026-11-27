<?php
/**
 * Plugin Name: LifeX Photo Gallery
 * Plugin URI:  https://lifexmarketing.com
 * Description: WordPress-native photo gallery for Tussey Landscaping. Replaces the craftsmen.tech external widget.
 * Version:     1.0.5
 * Author:      LifeX Marketing
 * Text Domain: lxpg
 * Update URI:  https://github.com/lifexmarketing/lifex-photo-gallery
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'LXPG_VERSION',  '1.0.5' );
define( 'LXPG_DIR',      plugin_dir_path( __FILE__ ) );
define( 'LXPG_URL',      plugins_url( '/', __FILE__ ) );
define( 'LXPG_BASENAME', plugin_basename( __FILE__ ) );

// Updates from GitHub releases (Plugin Update Checker v5.7, MIT).
// Only releases with an attached lifex-photo-gallery-X.Y.Z.zip are offered:
// that zip unpacks to "lifex-photo-gallery/", whereas GitHub's auto-generated
// source zip would unpack to a versioned folder and install as a new plugin.
require_once LXPG_DIR . 'vendor/plugin-update-checker/plugin-update-checker.php';
$lxpg_update_checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
    'https://github.com/lifexmarketing/lifex-photo-gallery/',
    __FILE__,
    'lifex-photo-gallery'
);
$lxpg_update_checker->getVcsApi()->enableReleaseAssets(
    '/^lifex-photo-gallery-[0-9.]+\.zip$/i',
    \YahnisElsts\PluginUpdateChecker\v5p7\Vcs\Api::REQUIRE_RELEASE_ASSETS
);

// Dependency guard: Beaver Builder
add_action( 'plugins_loaded', function () {
    if ( ! class_exists( 'FLBuilder' ) ) {
        add_action( 'admin_notices', function () {
            echo '<div class="notice notice-warning"><p><strong>LifeX Photo Gallery</strong> requires Beaver Builder to be active for the gallery module. The shortcode still works without it.</p></div>';
        } );
    }
} );

require_once LXPG_DIR . 'includes/class-taxonomies.php';
require_once LXPG_DIR . 'includes/class-query.php';
require_once LXPG_DIR . 'includes/class-assets.php';
require_once LXPG_DIR . 'includes/class-shortcode.php';
require_once LXPG_DIR . 'includes/class-schema.php';
require_once LXPG_DIR . 'includes/class-archive.php';
require_once LXPG_DIR . 'includes/class-migrator.php';

if ( is_admin() ) {
    require_once LXPG_DIR . 'includes/class-admin-metabox.php';
    require_once LXPG_DIR . 'includes/class-admin-gallery.php';
    require_once LXPG_DIR . 'includes/class-project-push.php';
}

// Register Beaver Builder module after BB is ready
add_action( 'init', function () {
    if ( class_exists( 'FLBuilder' ) ) {
        require_once LXPG_DIR . 'modules/photo-gallery/lxpg-photo-gallery.php';
    }
} );

register_activation_hook( __FILE__, function () {
    LXPG_Taxonomies::register();
    flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, function () {
    flush_rewrite_rules();
} );
