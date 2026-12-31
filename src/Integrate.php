<?php

namespace WenprisePinyinSlug;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Integrate {

    /**
     * 防止 wp_unique_post_slug 递归重入
     *
     * @var bool
     */
    private static $is_converting_post_slug = false;

    /**
     * 记录本次保存中用户主动清空了 post_name 的文章 ID
     *
     * @var array<int, bool>
     */
    private static $cleared_slug_post_ids = [];

    public function __construct() {
        // 记录用户在更新文章时是否主动清空了别名（如古腾堡清空 Slug、文章列表快速编辑清空 Slug）
        add_filter( 'wp_insert_post_parent', [ $this, 'track_cleared_post_slug' ], 10, 4 );

        // 在核心查重之前转换文章别名，确保同名文章由核心正确生成 -2、-3 等唯一后缀
        add_filter( 'pre_wp_unique_post_slug', [ $this, 'pre_wp_unique_post_slug' ], 10, 6 );

        add_filter( 'wp_insert_term_data', [ $this, 'wp_insert_term_data' ], 10, 3 );

        add_filter( 'wp_update_term_data', [ $this, 'wp_update_term_data' ], 10, 4 );

        add_filter( 'sanitize_file_name', [ $this, 'sanitize_file_name' ], 10, 2 );
    }

    /**
     * 检测本次 wp_insert_post/wp_update_post 是否由用户主动清空了 post_name
     *
     * @param int   $post_parent 父文章 ID
     * @param int   $post_id     文章 ID
     * @param array $new_postarr 处理后的文章参数
     * @param array $postarr     原始传入的文章参数
     *
     * @return int
     */
    public function track_cleared_post_slug( $post_parent, $post_id, $new_postarr, $postarr ) {
        $post_id = (int) $post_id;

        if ( $post_id > 0 && is_array( $postarr ) && array_key_exists( 'post_name', $postarr ) && trim( (string) $postarr['post_name'] ) === '' ) {
            self::$cleared_slug_post_ids[ $post_id ] = true;
        } else {
            unset( self::$cleared_slug_post_ids[ $post_id ] );
        }

        return $post_parent;
    }

    /**
     * 在 WordPress 查重前转换文章别名为拼音/英文，再交由核心完成唯一性校验
     *
     * @param string|null $override_slug 短路返回值
     * @param string      $slug          原始别名
     * @param int         $post_ID       文章 ID
     * @param string      $post_status   新文章状态
     * @param string      $post_type     文章类型
     * @param int         $post_parent   父文章 ID
     *
     * @return string|null
     */
    public function pre_wp_unique_post_slug( $override_slug, $slug, $post_ID, $post_status, $post_type, $post_parent ) {
        if ( null !== $override_slug || self::$is_converting_post_slug ) {
            return $override_slug;
        }

        $post_ID          = (int) $post_ID;
        $was_slug_cleared = ! empty( self::$cleared_slug_post_ids[ $post_ID ] );
        unset( self::$cleared_slug_post_ids[ $post_ID ] );

        // 不处理空别名、附件、修订版或移入回收站的文章
        if ( empty( $slug ) || in_array( $post_type, [ 'attachment', 'revision' ], true ) || $post_status === 'trash' ) {
            return null;
        }

        $decoded_slug = urldecode( (string) $slug );

        // 不包含中文时直接跳过（已转为拼音/英文的文章重复保存时不会再次触发）
        if ( ! Helpers::has_chinese( $decoded_slug ) ) {
            return null;
        }

        // 保护已有中文 URL 的老文章/老页面（含自定义公开/私密状态）：若仅更新正文/属性而未修改且未清空原中文别名，保持原 URL 不变，防止 404 和 SEO 流量损失
        if ( $post_ID > 0 && ! $was_slug_cleared ) {
            $existing_post = get_post( $post_ID );

            if (
                $existing_post
                && ! in_array( $existing_post->post_status, [ 'draft', 'pending', 'auto-draft', 'trash' ], true )
                && $existing_post->post_name !== ''
                && urldecode( (string) $existing_post->post_name ) === $decoded_slug
            ) {
                return null;
            }
        }

        $converted_slug = Helpers::slug_convert( $slug, 'post' );

        if ( $converted_slug === '' || $converted_slug === $slug || urldecode( $converted_slug ) === $decoded_slug ) {
            return null;
        }

        // 确保传入核心查重的一定是合法编码后的别名，避免未编码中文直接写入数据库
        $converted_slug = sanitize_title( $converted_slug );
        if ( $converted_slug === '' || $converted_slug === $slug ) {
            return null;
        }

        // 重新走核心 wp_unique_post_slug() 完成数据库查重与 -2 后缀生成
        self::$is_converting_post_slug = true;
        try {
            return wp_unique_post_slug( $converted_slug, $post_ID, $post_status, $post_type, $post_parent );
        } finally {
            self::$is_converting_post_slug = false;
        }
    }

    /**
     * 新建分类/标签时转换别名为拼音/英文
     *
     * @param array  $data     将写入数据库的分类数据
     * @param string $taxonomy 分类法名称
     * @param array  $args     传入 wp_insert_term 的参数
     *
     * @return array
     */
    public function wp_insert_term_data( $data, $taxonomy, $args ) {
        // 手动指定别名或名称不含中文时，保持 WordPress 默认处理
        if ( isset( $args['slug'] ) && $args['slug'] === '' && ! empty( $data['name'] ) && Helpers::has_chinese( $data['name'] ) ) {
            $term_obj = (object) array_merge(
                [
                    'taxonomy' => $taxonomy,
                    'parent'   => 0,
                ],
                $args
            );

            $data['slug'] = wp_unique_term_slug( Helpers::slug_convert( $data['name'], 'term' ), $term_obj );
        }

        return $data;
    }

    /**
     * 更新分类/标签时，若清空别名则转换为拼音/英文
     *
     * @param array  $data     需要保存到数据库中的数据
     * @param int    $term_id  分类项目 ID
     * @param string $taxonomy 分类法名称
     * @param array  $args     用户提交的数据
     *
     * @return array
     */
    public function wp_update_term_data( $data, $term_id, $taxonomy, $args ) {
        // 手动编辑了别名或名称不含中文时，保持 WordPress 默认处理
        if ( isset( $args['slug'] ) && $args['slug'] === '' && ! empty( $data['name'] ) && Helpers::has_chinese( $data['name'] ) ) {
            $term_obj = (object) array_merge(
                [
                    'term_id'  => $term_id,
                    'taxonomy' => $taxonomy,
                    'parent'   => 0,
                ],
                $args
            );

            $data['slug'] = wp_unique_term_slug( Helpers::slug_convert( $data['name'], 'term' ), $term_obj );
        }

        return $data;
    }

    /**
     * 替换上传的中文文件名为拼音/英文
     *
     * @param string $filename     清理后的文件名
     * @param string $filename_raw 原始文件名
     *
     * @return string
     */
    public function sanitize_file_name( $filename, $filename_raw = '' ) {
        $disable_file_convert = Helpers::get_option( 'wprs_pinyin_slug', 'disable_file_convert', 'off' );

        if ( $disable_file_convert === 'on' ) {
            return $filename;
        }

        $parts = explode( '.', (string) $filename );

        // 没有后缀时，直接转换并返回文件名，不追加点号
        if ( count( $parts ) <= 1 ) {
            if ( Helpers::has_chinese( $filename ) ) {
                return Helpers::slug_convert( $filename, 'file' );
            }

            return $filename;
        }

        $base_name = array_shift( $parts );
        $extension = array_pop( $parts );

        foreach ( $parts as $part ) {
            $base_name .= '.' . $part;
        }

        if ( Helpers::has_chinese( $base_name ) ) {
            $base_name = Helpers::slug_convert( $base_name, 'file' );
        }

        return $base_name . '.' . $extension;
    }
}
