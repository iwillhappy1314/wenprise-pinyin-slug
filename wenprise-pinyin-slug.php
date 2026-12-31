<?php
/*
Plugin Name:        Wenprise Pinyin Slug
Plugin URI:         https://www.wpzhiku.com/wenprise-pinyin-slug/
Description:        Automatically converts Chinese post slugs, taxonomy term slugs, and uploaded media filenames into Mandarin Pinyin or English translations.
Version:            3.2.0
Author:             WordPress 智库
Author URI:         https://www.wpzhiku.com/
License:            GPLv2 or later
License URI:        https://www.gnu.org/licenses/gpl-2.0.html
Requires at least:  5.1
Requires PHP:       7.4
Text Domain:        wenprise-pinyin-slug
Domain Path:        /languages
*/

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const WPRS_PS_VERSION = '3.2.0';
define( 'WPRS_PS_PATH', plugin_dir_path( __FILE__ ) );

// Load plugin autoloader.
require_once plugin_dir_path( __FILE__ ) . 'vendor/autoload.php';

add_action( 'plugins_loaded', function () {
    if ( PHP_VERSION_ID < 70400 ) {
        if ( is_admin() ) {
            add_action( 'admin_notices', function () {
                printf(
                    '<div class="notice notice-error"><p>%s</p></div>',
                    esc_html(
                        sprintf(
                            /* translators: 1: Required PHP version, 2: Current PHP version. */
                            __( 'Wenprise Pinyin Slug requires PHP %1$s or higher. Your current PHP version is %2$s. Please upgrade PHP to %1$s or newer, otherwise the plugin will remain inactive.', 'wenprise-pinyin-slug' ),
                            '7.4',
                            PHP_VERSION
                        )
                    )
                );
            } );
        }

        return;
    }

    /**
     * Upgrade stored plugin options.
     */
    $installed_version = get_option( 'wprs_pinyin_slug_version', '3.0.0' );

    if ( version_compare( $installed_version, WPRS_PS_VERSION, '<' ) ) {
        $options = get_option( 'wprs_pinyin_slug' );

        if ( is_array( $options ) && isset( $options['translator_api'] ) && (int) $options['translator_api'] === 1 ) {
            unset( $options['translator_api'] );
            $options['type'] = 2;
            update_option( 'wprs_pinyin_slug', $options );
        }

        update_option( 'wprs_pinyin_slug_version', WPRS_PS_VERSION );
    }

    /**
     * Add Settings link on the Plugins list page.
     */
    add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
        $url  = admin_url( 'options-general.php?page=wenprise_pinyin_slug' );
        $link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'wenprise-pinyin-slug' ) . '</a>';
        array_unshift( $links, $link );

        return $links;
    } );

    $classes = [
        \WenprisePinyinSlug\Settings::class,
        \WenprisePinyinSlug\Integrate::class,
        \WenprisePinyinSlug\BulkConvert::class,
    ];

    foreach ( $classes as $class ) {
        new $class();
    }
} );
