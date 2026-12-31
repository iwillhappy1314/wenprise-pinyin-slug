<?php

namespace WenprisePinyinSlug;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BulkConvert {

    public function __construct() {
        add_action( 'admin_init', [ $this, 'register_bulk_actions' ] );
        add_action( 'admin_notices', [ $this, 'admin_notice' ] );
    }

    /**
     * Register bulk slug conversion action for all public post types.
     */
    public function register_bulk_actions() {
        $post_types = get_post_types( [ 'public' => true ], 'names' );
        unset( $post_types['attachment'] );

        foreach ( $post_types as $post_type ) {
            add_filter( "bulk_actions-edit-{$post_type}", [ $this, 'add_bulk_action' ] );
            add_filter( "handle_bulk_actions-edit-{$post_type}", [ $this, 'handle_bulk_action' ], 10, 3 );
        }
    }

    /**
     * Add bulk action option.
     *
     * @param array $bulk_actions Existing bulk actions.
     *
     * @return array
     */
    public function add_bulk_action( $bulk_actions ) {
        $convert_type = (int) Helpers::get_option( 'wprs_pinyin_slug', 'type', 0 );
        $is_english   = in_array( $convert_type, [ 2, 3 ], true );

        $bulk_actions['convert-slug'] = $is_english
            ? __( 'Convert slugs to English', 'wenprise-pinyin-slug' )
            : __( 'Convert slugs to Pinyin', 'wenprise-pinyin-slug' );

        return $bulk_actions;
    }

    /**
     * Handle bulk slug conversion.
     *
     * @param string $redirect_url Redirect URL.
     * @param string $action       Bulk action name.
     * @param array  $post_ids     Selected post IDs.
     *
     * @return string
     */
    public function handle_bulk_action( $redirect_url, $action, $post_ids ) {
        if ( $action !== 'convert-slug' ) {
            return $redirect_url;
        }

        $convert_type = (int) Helpers::get_option( 'wprs_pinyin_slug', 'type', 0 );
        $uses_api     = Helpers::is_external_api_configured();
        $target_posts = [];

        foreach ( $post_ids as $post_id ) {
            $post_id = absint( $post_id );

            if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
                continue;
            }

            $post = get_post( $post_id );
            if ( ! $post || $post->post_title === '' ) {
                continue;
            }

            // Only convert posts whose post_name still contains Chinese characters.
            if ( $post->post_name === '' || ! Helpers::has_chinese( urldecode( (string) $post->post_name ) ) ) {
                continue;
            }

            $target_posts[] = $post;
        }

        $updated     = 0;
        $remaining   = 0;
        $total       = count( $target_posts );
        $start_time  = microtime( true );
        $max_exec    = (int) ini_get( 'max_execution_time' );
        $time_budget = $max_exec > 0 ? min( 25, max( 0, $max_exec - 5 ) ) : 25;
        $api_timeout = 10;

        foreach ( $target_posts as $index => $post ) {
            // Guard against PHP/FastCGI timeouts when using external APIs.
            if ( $uses_api && ( $time_budget - ( microtime( true ) - $start_time ) ) < $api_timeout ) {
                $remaining = $total - $index;
                break;
            }

            $old_slug = (string) $post->post_name;
            $new_slug = Helpers::slug_convert( $post->post_title, 'post' );

            if ( $new_slug !== '' && urldecode( $new_slug ) !== urldecode( $old_slug ) ) {
                $result = wp_update_post(
                    [
                        'ID'        => $post->ID,
                        'post_name' => $new_slug,
                    ],
                    true
                );

                if ( ! is_wp_error( $result ) && (int) $result > 0 ) {
                    $saved_slug = (string) get_post_field( 'post_name', $post->ID, 'raw' );
                    if ( $saved_slug !== '' && $saved_slug !== $old_slug ) {
                        ++$updated;
                    }
                }
            }

            // Throttle only when an actual external API request was sent and more posts remain.
            if ( $uses_api && Helpers::last_convert_used_remote_api() && ( $index + 1 ) < $total ) {
                if ( ( microtime( true ) - $start_time ) >= $time_budget ) {
                    $remaining = $total - ( $index + 1 );
                    break;
                }

                if ( $convert_type === 2 ) {
                    sleep( 1 );
                } else {
                    usleep( 200000 );
                }
            }
        }

        $query_args = [
            'convert-slug-done' => $updated,
        ];

        if ( $remaining > 0 ) {
            $query_args['convert-slug-remaining'] = $remaining;
        }

        return add_query_arg( $query_args, $redirect_url );
    }

    /**
     * Display admin notice after bulk conversion finishes.
     */
    public function admin_notice() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Redirect query flag set after core bulk action nonce check.
        if ( ! isset( $_GET['convert-slug-done'] ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $count = absint( wp_unslash( $_GET['convert-slug-done'] ) );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $remaining = isset( $_GET['convert-slug-remaining'] ) ? absint( wp_unslash( $_GET['convert-slug-remaining'] ) ) : 0;

        if ( $remaining > 0 ) {
            $message = sprintf(
                /* translators: 1: Number of posts converted, 2: Number of posts remaining. */
                __( 'Converted slugs for %1$d posts. Stopped early to avoid a timeout with %2$d posts remaining; please run bulk conversion again.', 'wenprise-pinyin-slug' ),
                $count,
                $remaining
            );
            $notice_class = 'notice notice-warning is-dismissible';
        } else {
            $message = sprintf(
                /* translators: %d: Number of posts converted. */
                _n(
                    'Converted slug for %d post. Thank you for using Wenprise Pinyin Slug!',
                    'Converted slugs for %d posts. Thank you for using Wenprise Pinyin Slug!',
                    $count,
                    'wenprise-pinyin-slug'
                ),
                $count
            );
            $notice_class = 'notice notice-success is-dismissible';
        }

        printf(
            '<div class="%1$s"><p>%2$s</p></div>',
            esc_attr( $notice_class ),
            esc_html( $message )
        );
    }
}
