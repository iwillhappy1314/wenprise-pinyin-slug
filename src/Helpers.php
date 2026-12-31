<?php

namespace WenprisePinyinSlug;

use Overtrue\Pinyin\Pinyin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * 读取插件设置并将中文名称转换为拼音或英语别名。
 */
class Helpers {

    /**
     * 允许的拼音分隔符
     */
    const ALLOWED_DIVIDERS = [ '-', '_', '.', '' ];

    /**
     * 外部 API 单次 HTTP 请求的超时秒数，供批量转换预估剩余时间。
     */
    const EXTERNAL_API_TIMEOUT = 10;

    /**
     * 单次请求内的转换缓存，避免同一次保存流程中重复请求外部翻译/AI 接口
     *
     * @var array<string, string>
     */
    private static $slug_cache = [];

    /**
     * 标记最近一次 slug_convert() 是否实际发起了外部 API 请求
     *
     * @var bool
     */
    private static $last_convert_used_remote_api = false;

    /**
     * 获取设置的值
     *
     * @param string $section 选项所属的设置区域
     * @param string $option  选项名称
     * @param mixed  $default 找不到选项值时的默认值
     *
     * @return mixed
     */
    public static function get_option( $section, $option, $default = '' ) {
        $options = get_option( $section );

        if ( is_array( $options ) && array_key_exists( $option, $options ) ) {
            return $options[ $option ];
        }

        return $default;
    }

    /**
     * 检查字符串是否包含中文字符
     *
     * @param string $text 待检测字符串
     *
     * @return bool
     */
    public static function has_chinese( $text ): bool {
        return (bool) preg_match( '/[\x{4e00}-\x{9fa5}]+/u', (string) $text );
    }

    /**
     * 获取经过校验的分隔符
     *
     * @return string
     */
    public static function get_divider(): string {
        $divider = (string) self::get_option( 'wprs_pinyin_slug', 'divider', '-' );

        if ( ! in_array( $divider, self::ALLOWED_DIVIDERS, true ) ) {
            return '-';
        }

        return $divider;
    }

    /**
     * 判断当前是否已启用并配置了外部翻译或 AI 接口
     *
     * @return bool
     */
    public static function is_external_api_configured(): bool {
        $convert_type = (int) self::get_option( 'wprs_pinyin_slug', 'type', 0 );

        if ( $convert_type === 2 ) {
            $app_id  = trim( (string) self::get_option( 'wprs_pinyin_slug', 'baidu_app_id', '' ) );
            $app_key = trim( (string) self::get_option( 'wprs_pinyin_slug', 'baidu_api_key', '' ) );

            return $app_id !== '' && $app_key !== '';
        }

        if ( $convert_type === 3 ) {
            $api_key = trim( (string) self::get_option( 'wprs_pinyin_slug', 'deepseek_api_key', '' ) );

            return $api_key !== '';
        }

        return false;
    }

    /**
     * 返回最近一次 slug_convert() 是否实际发起了外部 HTTP 请求
     *
     * @return bool
     */
    public static function last_convert_used_remote_api(): bool {
        return self::$last_convert_used_remote_api;
    }

    /**
     * 转换拼音/英文的通用功能
     *
     * @param string $name             原始名称
     * @param string $type             转换类型（post|term|file）
     * @param bool   $follow_redirects 是否允许外部 API 跟随 HTTP 重定向
     *
     * @return string 转换后的别名
     */
    public static function slug_convert( $name, string $type = 'post', bool $follow_redirects = true ): string {
        self::$last_convert_used_remote_api = false;

        $convert_type  = (int) self::get_option( 'wprs_pinyin_slug', 'type', 0 );
        $original_name = (string) $name;
        $decoded_name  = urldecode( $original_name );

        if ( $decoded_name === '' ) {
            return $original_name;
        }

        $slug = '';

        if ( self::has_chinese( $decoded_name ) ) {
            $cache_key = implode(
                '|',
                [
                    $convert_type,
                    self::get_divider(),
                    (int) self::get_option( 'wprs_pinyin_slug', 'length', 60 ),
                    $decoded_name,
                ]
            );

            if ( isset( self::$slug_cache[ $cache_key ] ) ) {
                $slug = self::$slug_cache[ $cache_key ];
            } else {
                if ( $convert_type === 2 ) {
                    $slug = self::slug_translator( $decoded_name, $follow_redirects );
                } elseif ( $convert_type === 3 ) {
                    $slug = self::generate_by_deepseek( $decoded_name, $follow_redirects );
                } elseif ( $convert_type === 1 ) {
                    $slug = self::slug_pinyin_convert( $decoded_name, 1 );
                } else {
                    $slug = self::slug_pinyin_convert( $decoded_name, 0 );
                }

                if ( $slug !== '' ) {
                    self::$slug_cache[ $cache_key ] = $slug;
                }
            }
        }

        if ( empty( $slug ) ) {
            return $original_name;
        }

        return (string) apply_filters( 'wenprise_converted_slug', sanitize_title( $slug ), $decoded_name, $type );
    }

    /**
     * 拼音转换方式（全拼或首字母）
     *
     * @param string   $name 原始名称
     * @param int|null $mode 0 为全拼，1 为首字母；为 null 时从设置读取（非 0/1 则回退为全拼）
     *
     * @return string
     */
    public static function slug_pinyin_convert( $name, ?int $mode = null ): string {
        $divider = self::get_divider();
        $type    = $mode !== null ? $mode : (int) self::get_option( 'wprs_pinyin_slug', 'type', 0 );
        $length  = (int) self::get_option( 'wprs_pinyin_slug', 'length', 60 );

        $pinyin = new Pinyin();

        if ( $type === 1 ) {
            $slug = $pinyin->abbr( (string) $name, $divider, PINYIN_KEEP_ENGLISH );
        } else {
            $slug = $pinyin->permalink( (string) $name, $divider, PINYIN_KEEP_ENGLISH );
        }

        $slug = self::trim_slug( $slug, $length, $divider );

        return strtolower( $slug );
    }

    /**
     * 百度翻译转换方式
     *
     * @param string $name             原始名称
     * @param bool   $follow_redirects 是否允许跟随 HTTP 重定向
     *
     * @return string
     */
    public static function slug_translator( $name, bool $follow_redirects = true ): string {
        $length  = (int) self::get_option( 'wprs_pinyin_slug', 'length', 60 );
        $divider = self::get_divider();

        $api_url  = 'https://fanyi-api.baidu.com/api/trans/vip/translate';
        $app_id   = trim( (string) self::get_option( 'wprs_pinyin_slug', 'baidu_app_id', '' ) );
        $app_key  = trim( (string) self::get_option( 'wprs_pinyin_slug', 'baidu_api_key', '' ) );
        $app_salt = wp_rand( 10000, 99999 );

        $result = '';

        if ( $app_id !== '' && $app_key !== '' ) {
            $sign = md5( $app_id . $name . $app_salt . $app_key );

            $args = [
                'q'     => $name,
                'from'  => 'auto',
                'to'    => 'en',
                'appid' => $app_id,
                'salt'  => $app_salt,
                'sign'  => $sign,
            ];

            self::$last_convert_used_remote_api = true;

            $response = wp_remote_post(
                $api_url,
                [
                    'method'      => 'POST',
                    'timeout'     => self::EXTERNAL_API_TIMEOUT,
                    'redirection' => $follow_redirects ? 5 : 0,
                    'httpversion' => '1.1',
                    'blocking'    => true,
                    'headers'     => [],
                    'body'        => $args,
                    'cookies'     => [],
                ]
            );

            if ( ! is_wp_error( $response ) && (int) wp_remote_retrieve_response_code( $response ) === 200 ) {
                $data = json_decode( wp_remote_retrieve_body( $response ) );

                if ( is_object( $data ) && ! isset( $data->error_code ) && ! empty( $data->trans_result[0]->dst ) ) {
                    $translated = (string) $data->trans_result[0]->dst;
                    $translated = preg_replace( '/[^a-zA-Z0-9\s\-_.]+/', '', $translated );
                    $translated = preg_replace( '/\s+/', $divider, trim( (string) $translated ) );
                    $result     = strtolower( self::trim_slug( (string) $translated, $length, $divider ) );
                }
            }
        }

        // 翻译未配置或失败时，安全降级为全拼（避免递归）
        if ( $result === '' ) {
            return self::slug_pinyin_convert( $name, 0 );
        }

        return $result;
    }

    /**
     * 使用 DeepSeek AI 生成英文 SEO 别名
     *
     * @param string $name             原始名称
     * @param bool   $follow_redirects 是否允许跟随 HTTP 重定向
     *
     * @return string
     */
    public static function generate_by_deepseek( $name, bool $follow_redirects = true ): string {
        $length  = (int) self::get_option( 'wprs_pinyin_slug', 'length', 60 );
        $divider = self::get_divider();
        $content = wp_strip_all_tags( (string) $name );

        $prompt = "Generate a concise, SEO-friendly English URL slug for the following Chinese title. "
            . "Return ONLY the slug using lowercase letters, numbers, and hyphens. "
            . "Do not include quotes, brackets, explanations, or extra text.\n\n"
            . 'Title: ' . $content;

        $response = self::call_deepseek_api( $prompt, $follow_redirects );

        if ( ! is_wp_error( $response ) && is_array( $response ) && ! empty( $response['choices'][0]['message']['content'] ) ) {
            $raw = trim( (string) $response['choices'][0]['message']['content'] );
            // 清理可能出现的 Markdown 代码块、括号、引号或换行
            $raw = preg_replace( '/^```[a-z]*\s*|\s*```$/i', '', $raw );
            $raw = trim( (string) $raw, " \t\n\r\0\x0B\"'`[]" );
            // 取第一行作为 slug
            $lines = preg_split( '/\r\n|\r|\n/', $raw );
            $slug  = isset( $lines[0] ) ? trim( $lines[0] ) : '';
            $slug  = preg_replace( '/[^a-zA-Z0-9\-_.]+/', $divider, $slug );
            $slug  = trim( (string) $slug, '-_.' );

            if ( $slug !== '' ) {
                if ( $divider !== '-' ) {
                    $slug = str_replace( '-', $divider, $slug );
                }

                return strtolower( self::trim_slug( $slug, $length, $divider ) );
            }
        }

        // API 未配置或调用失败时，安全降级为全拼
        return self::slug_pinyin_convert( $name, 0 );
    }

    /**
     * 调用 DeepSeek API
     *
     * @param string $user_message     用户消息
     * @param bool   $follow_redirects 是否允许跟随 HTTP 重定向
     *
     * @return array|\WP_Error 响应数组或 WP_Error
     */
    public static function call_deepseek_api( $user_message, bool $follow_redirects = true ) {
        $api_key = trim( (string) self::get_option( 'wprs_pinyin_slug', 'deepseek_api_key', '' ) );

        if ( $api_key === '' ) {
            return new \WP_Error( 'missing_api_key', __( 'Please configure your DeepSeek API key first.', 'wenprise-pinyin-slug' ) );
        }

        $headers = [
            'Content-Type'  => 'application/json',
            'Authorization' => 'Bearer ' . $api_key,
        ];

        $body = [
            'model'    => 'deepseek-chat',
            'messages' => [
                [
                    'role'    => 'system',
                    'content' => 'You are an SEO assistant that outputs only URL slugs.',
                ],
                [
                    'role'    => 'user',
                    'content' => $user_message,
                ],
            ],
            'stream'   => false,
        ];

        self::$last_convert_used_remote_api = true;

        $response = wp_remote_post(
            'https://api.deepseek.com/chat/completions',
            [
                'method'      => 'POST',
                'timeout'     => self::EXTERNAL_API_TIMEOUT,
                'redirection' => $follow_redirects ? 5 : 0,
                'httpversion' => '1.1',
                'blocking'    => true,
                'headers'     => $headers,
                'body'        => wp_json_encode( $body ),
                'sslverify'   => true,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $response_code = (int) wp_remote_retrieve_response_code( $response );

        if ( $response_code !== 200 ) {
            return new \WP_Error(
                'deepseek_api_error',
                sprintf(
                    /* translators: %d: HTTP status code. */
                    __( 'DeepSeek API request failed with status code: %d', 'wenprise-pinyin-slug' ),
                    $response_code
                )
            );
        }

        $decoded = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( ! is_array( $decoded ) ) {
            return new \WP_Error( 'deepseek_invalid_json', __( 'DeepSeek API returned an invalid JSON response.', 'wenprise-pinyin-slug' ) );
        }

        return $decoded;
    }

    /**
     * 裁剪文本
     *
     * @param string $input      待裁剪文本
     * @param int    $length     最大长度
     * @param string $divider    分隔符
     * @param bool   $strip_html 是否移除 HTML 标签
     *
     * @return string
     */
    public static function trim_slug( $input, $length, $divider = '-', $strip_html = true ): string {
        $input = (string) $input;

        if ( $strip_html ) {
            $input = wp_strip_all_tags( $input );
        }

        $length = (int) $length;

        // 如果字符串已经比裁剪长度短了，无需再裁剪，直接返回。
        if ( ! $length || strlen( $input ) <= $length ) {
            return $input;
        }

        $trimmed_text = substr( $input, 0, $length );

        // 查找最后截取字符串的最后一个分隔符位置
        if ( $divider !== '' ) {
            $last_space = strrpos( $trimmed_text, $divider );

            if ( $last_space !== false && $last_space > 0 ) {
                $trimmed_text = substr( $input, 0, $last_space );
            }
        }

        return $trimmed_text;
    }
}
