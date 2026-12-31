<?php

use WenprisePinyinSlug\BulkConvert;

/**
 * 验证批量别名转换在时间不足时可以安全停止。
 */
class BulkConvertTest extends WP_UnitTestCase {

    /**
     * 剩余时间无法容纳完整的 API 请求时，跳过请求并报告待处理文章。
     */
    public function test_reports_remaining_posts_when_a_request_cannot_fit(): void {
        $current_user_id    = get_current_user_id();
        $max_execution_time = ini_get( 'max_execution_time' );
        $post_name          = sanitize_title( '批量请求时间不足' );
        $post_id            = self::factory()->post->create( [
            'post_title'  => '批量请求时间不足',
            'post_name'   => $post_name,
            'post_status' => 'draft',
        ] );

        wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
        update_option( 'wprs_pinyin_slug', [ 'type' => 3, 'deepseek_api_key' => 'test-key' ] );

        $request_count = 0;
        $mock_request  = static function () use ( &$request_count ) {
            ++$request_count;

            return new WP_Error( 'unexpected_request' );
        };
        add_filter( 'pre_http_request', $mock_request );

        try {
            ini_set( 'max_execution_time', '12' );
            $redirect_url = ( new BulkConvert() )->handle_bulk_action( '/wp-admin/edit.php', 'convert-slug', [ $post_id ] );
        } finally {
            ini_set( 'max_execution_time', $max_execution_time );
            remove_filter( 'pre_http_request', $mock_request );
            wp_set_current_user( $current_user_id );
        }

        parse_str( (string) wp_parse_url( $redirect_url, PHP_URL_QUERY ), $query );

        $this->assertSame(
            [ 0, '0', '1', $post_name ],
            [
                $request_count,
                $query['convert-slug-done'] ?? null,
                $query['convert-slug-remaining'] ?? null,
                get_post_field( 'post_name', $post_id, 'raw' ),
            ]
        );
    }
}
