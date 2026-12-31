<?php

namespace WenprisePinyinSlug;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Settings {

    const OPTION_GROUP = 'wprs_pinyin_slug';
    const OPTION_NAME  = 'wprs_pinyin_slug';
    const PAGE_SLUG    = 'wenprise_pinyin_slug';

    public function __construct() {
        add_action( 'admin_init', [ $this, 'admin_init' ] );
        add_action( 'admin_menu', [ $this, 'admin_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
    }

    /**
     * Enqueue admin script only on the plugin settings page.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_scripts( $hook ) {
        if ( $hook !== 'settings_page_' . self::PAGE_SLUG ) {
            return;
        }

        wp_enqueue_script(
            'wenprise-pinyin-slug-admin',
            plugin_dir_url( __FILE__ ) . 'scripts.js',
            [ 'jquery' ],
            WPRS_PS_VERSION,
            true
        );
    }

    /**
     * Register plugin settings using the native WordPress Settings API.
     */
    public function admin_init() {
        register_setting(
            self::OPTION_GROUP,
            self::OPTION_NAME,
            [
                'type'              => 'array',
                'sanitize_callback' => [ $this, 'sanitize_options' ],
                'default'           => [],
            ]
        );

        add_settings_section(
            self::OPTION_NAME,
            __( 'Pinyin Slug & Filename Conversion Settings', 'wenprise-pinyin-slug' ),
            '__return_null',
            self::PAGE_SLUG
        );

        foreach ( $this->get_settings_fields() as $field ) {
            $id = self::OPTION_NAME . '_' . $field['name'];

            add_settings_field(
                $id,
                $field['label'],
                [ $this, 'render_field' ],
                self::PAGE_SLUG,
                self::OPTION_NAME,
                array_merge( $field, [ 'label_for' => $id ] )
            );
        }
    }

    /**
     * Add settings page under Settings menu.
     */
    public function admin_menu() {
        add_options_page(
            __( 'Pinyin Slug', 'wenprise-pinyin-slug' ),
            __( 'Pinyin Slug', 'wenprise-pinyin-slug' ),
            'manage_options',
            self::PAGE_SLUG,
            [ $this, 'plugin_page' ]
        );
    }

    /**
     * Define settings fields.
     *
     * @return array
     */
    public function get_settings_fields(): array {
        return [
            [
                'name'    => 'type',
                'label'   => __( 'Conversion Mode', 'wenprise-pinyin-slug' ),
                'desc'    => __( 'Choose full Pinyin, Pinyin initials, Baidu Translate, or DeepSeek AI. In initials mode, English words are also shortened to their first letter.', 'wenprise-pinyin-slug' ),
                'type'    => 'select',
                'default' => 0,
                'options' => [
                    0 => __( 'Full Pinyin', 'wenprise-pinyin-slug' ),
                    1 => __( 'Pinyin Initials', 'wenprise-pinyin-slug' ),
                    2 => __( 'Baidu Translate', 'wenprise-pinyin-slug' ),
                    3 => __( 'DeepSeek AI', 'wenprise-pinyin-slug' ),
                ],
            ],
            [
                'name'        => 'divider',
                'label'       => __( 'Separator', 'wenprise-pinyin-slug' ),
                'desc'        => __( 'Allowed characters: "-", "_", or ".". Defaults to "-". Leave empty for no separator.', 'wenprise-pinyin-slug' ),
                'placeholder' => '-',
                'default'     => '-',
                'type'        => 'text',
            ],
            [
                'name'    => 'length',
                'label'   => __( 'Max Slug Length', 'wenprise-pinyin-slug' ),
                'desc'    => __( 'Slugs longer than this limit will be truncated at the last separator when a separator is set. Leave empty for no limit.', 'wenprise-pinyin-slug' ),
                'type'    => 'text',
                'default' => '60',
            ],
            [
                'name'     => 'baidu_app_id',
                'label'    => __( 'Baidu Translate APP ID', 'wenprise-pinyin-slug' ),
                'desc'     => __( 'Get your credentials from the Baidu Translate Open Platform:', 'wenprise-pinyin-slug' ),
                'desc_url' => 'https://api.fanyi.baidu.com/api/trans/product/index',
                'type'     => 'text',
                'default'  => '',
            ],
            [
                'name'     => 'baidu_api_key',
                'label'    => __( 'Baidu Translate Secret Key', 'wenprise-pinyin-slug' ),
                'desc'     => __( 'Get your credentials from the Baidu Translate Open Platform:', 'wenprise-pinyin-slug' ),
                'desc_url' => 'https://api.fanyi.baidu.com/api/trans/product/index',
                'type'     => 'text',
                'default'  => '',
            ],
            [
                'name'     => 'deepseek_api_key',
                'label'    => __( 'DeepSeek API Key', 'wenprise-pinyin-slug' ),
                'desc'     => __( 'Get your API key from the DeepSeek Open Platform:', 'wenprise-pinyin-slug' ),
                'desc_url' => 'https://platform.deepseek.com/api_keys',
                'type'     => 'text',
                'default'  => '',
            ],
            [
                'name'    => 'disable_file_convert',
                'label'   => __( 'Disable Filename Conversion', 'wenprise-pinyin-slug' ),
                'desc'    => __( 'Do not automatically convert uploaded Chinese filenames', 'wenprise-pinyin-slug' ),
                'type'    => 'checkbox',
                'default' => 'off',
            ],
        ];
    }

    /**
     * Validate and sanitize submitted options.
     *
     * @param mixed $options Submitted options array.
     *
     * @return array
     */
    public function sanitize_options( $options ): array {
        if ( ! is_array( $options ) ) {
            return [];
        }

        $sanitized = [];

        $type              = isset( $options['type'] ) ? (int) $options['type'] : 0;
        $sanitized['type'] = in_array( $type, [ 0, 1, 2, 3 ], true ) ? $type : 0;

        $divider              = isset( $options['divider'] ) ? sanitize_text_field( (string) $options['divider'] ) : '-';
        $sanitized['divider'] = in_array( $divider, Helpers::ALLOWED_DIVIDERS, true ) ? $divider : '-';

        $length_raw = isset( $options['length'] ) ? trim( sanitize_text_field( (string) $options['length'] ) ) : '60';
        if ( $length_raw === '' || $length_raw === '0' ) {
            $sanitized['length'] = '';
        } else {
            $sanitized['length'] = (string) absint( $length_raw );
        }

        $sanitized['baidu_app_id']         = isset( $options['baidu_app_id'] ) ? trim( sanitize_text_field( (string) $options['baidu_app_id'] ) ) : '';
        $sanitized['baidu_api_key']        = isset( $options['baidu_api_key'] ) ? trim( sanitize_text_field( (string) $options['baidu_api_key'] ) ) : '';
        $sanitized['deepseek_api_key']     = isset( $options['deepseek_api_key'] ) ? trim( sanitize_text_field( (string) $options['deepseek_api_key'] ) ) : '';
        $sanitized['disable_file_convert'] = ( isset( $options['disable_file_convert'] ) && $options['disable_file_convert'] === 'on' ) ? 'on' : 'off';

        return $sanitized;
    }

    /**
     * Render a single settings field.
     *
     * @param array $args Field arguments.
     */
    public function render_field( array $args ) {
        $name        = $args['name'];
        $id          = $args['label_for'];
        $field_name  = self::OPTION_NAME . '[' . $name . ']';
        $default     = $args['default'] ?? '';
        $value       = Helpers::get_option( self::OPTION_NAME, $name, $default );
        $type        = $args['type'] ?? 'text';
        $placeholder = $args['placeholder'] ?? '';

        if ( $type === 'select' ) {
            printf(
                '<select class="regular-text" id="%1$s" name="%2$s">',
                esc_attr( $id ),
                esc_attr( $field_name )
            );

            foreach ( (array) $args['options'] as $option_key => $option_label ) {
                printf(
                    '<option value="%1$s"%2$s>%3$s</option>',
                    esc_attr( (string) $option_key ),
                    selected( (string) $value, (string) $option_key, false ),
                    esc_html( $option_label )
                );
            }

            echo '</select>';
        } elseif ( $type === 'checkbox' ) {
            echo '<fieldset>';
            printf(
                '<input type="hidden" name="%1$s" value="off" />',
                esc_attr( $field_name )
            );
            printf(
                '<label for="%1$s"><input type="checkbox" class="checkbox" id="%1$s" name="%2$s" value="on" %3$s /> %4$s</label>',
                esc_attr( $id ),
                esc_attr( $field_name ),
                checked( $value, 'on', false ),
                esc_html( $args['desc'] ?? '' )
            );
            echo '</fieldset>';
            return;
        } else {
            printf(
                '<input type="text" class="regular-text" id="%1$s" name="%2$s" value="%3$s" placeholder="%4$s" autocomplete="off" />',
                esc_attr( $id ),
                esc_attr( $field_name ),
                esc_attr( (string) $value ),
                esc_attr( (string) $placeholder )
            );
        }

        if ( ! empty( $args['desc'] ) || ! empty( $args['desc_url'] ) ) {
            echo '<p class="description">';
            if ( ! empty( $args['desc'] ) ) {
                echo esc_html( $args['desc'] );
            }
            if ( ! empty( $args['desc_url'] ) ) {
                echo ' ';
                printf(
                    '<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
                    esc_url( $args['desc_url'] ),
                    esc_html( $args['desc_url'] )
                );
            }
            echo '</p>';
        }
    }

    /**
     * Render the plugin settings page.
     */
    public function plugin_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( self::OPTION_GROUP );
                do_settings_sections( self::PAGE_SLUG );
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }
}
