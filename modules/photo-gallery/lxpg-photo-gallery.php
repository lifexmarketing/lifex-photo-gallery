<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class LXPG_Module extends FLBuilderModule {

    public function __construct() {
        parent::__construct( array(
            'name'            => __( 'Photo Gallery', 'lxpg' ),
            'description'     => __( 'LifeX Photo Gallery with filtering and lightbox.', 'lxpg' ),
            'group'           => __( 'LifeX', 'lxpg' ),
            'category'        => __( 'Content', 'lxpg' ),
            'dir'             => LXPG_DIR . 'modules/photo-gallery/',
            'url'             => LXPG_URL . 'modules/photo-gallery/',
            'icon'            => 'format-gallery.svg',
            'editor_export'   => true,
            'enabled'         => true,
            'partial_refresh' => false,
        ) );
    }
}

FLBuilder::register_module( 'LXPG_Module', array(
    'general' => array(
        'title'    => __( 'General', 'lxpg' ),
        'sections' => array(
            'query' => array(
                'title'  => __( 'Query', 'lxpg' ),
                'fields' => array(
                    'per_page' => array(
                        'type'        => 'unit',
                        'label'       => __( 'Photos per page', 'lxpg' ),
                        'default'     => 12,
                        'description' => 'photos',
                    ),
                    'default_category' => array(
                        'type'        => 'suggest',
                        'label'       => __( 'Default Category', 'lxpg' ),
                        'action'      => 'fl_as_terms',
                        'data'        => 'lxpg_category',
                        'limit'       => 1,
                        'description' => __( 'Leave blank to show all categories.', 'lxpg' ),
                    ),
                ),
            ),
            'layout' => array(
                'title'  => __( 'Layout', 'lxpg' ),
                'fields' => array(
                    'columns' => array(
                        'type'    => 'select',
                        'label'   => __( 'Columns', 'lxpg' ),
                        'default' => '3',
                        'options' => array(
                            '2' => '2',
                            '3' => '3',
                            '4' => '4',
                        ),
                    ),
                    'show_captions' => array(
                        'type'    => 'button-group',
                        'label'   => __( 'Show Captions', 'lxpg' ),
                        'default' => '1',
                        'options' => array(
                            '1' => 'Yes',
                            '0' => 'No',
                        ),
                    ),
                ),
            ),
        ),
    ),
    'style' => array(
        'title'    => __( 'Style', 'lxpg' ),
        'sections' => array(
            'colors' => array(
                'title'  => __( 'Colors', 'lxpg' ),
                'fields' => array(
                    'tab_active_bg' => array(
                        'type'       => 'color',
                        'label'      => __( 'Active Tab Background', 'lxpg' ),
                        'default'    => '2e3234',
                        'show_reset' => true,
                        'show_alpha' => true,
                        'preview'    => array(
                            'type'     => 'css',
                            'selector' => '.lxpg-tab.is-active',
                            'property' => 'background-color',
                        ),
                    ),
                    'tab_active_color' => array(
                        'type'       => 'color',
                        'label'      => __( 'Active Tab Text Color', 'lxpg' ),
                        'default'    => 'ffffff',
                        'show_reset' => true,
                        'preview'    => array(
                            'type'     => 'css',
                            'selector' => '.lxpg-tab.is-active',
                            'property' => 'color',
                        ),
                    ),
                    'caption_bg' => array(
                        'type'       => 'color',
                        'label'      => __( 'Caption Background', 'lxpg' ),
                        'default'    => '2e3234cc',
                        'show_reset' => true,
                        'show_alpha' => true,
                    ),
                    'caption_color' => array(
                        'type'       => 'color',
                        'label'      => __( 'Caption Text Color', 'lxpg' ),
                        'default'    => 'ffffff',
                        'show_reset' => true,
                    ),
                ),
            ),
        ),
    ),
) );
