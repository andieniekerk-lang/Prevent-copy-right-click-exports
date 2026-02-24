<?php
/**
 * Plugin Name: Prevent Copy & Right Click Exports
 * Description: Prevents non-admin users from copying frontend text/images. Includes role-based exceptions and on/off control.
 * Version: 1.0.0
 * Author: Andie
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

final class PCRCE_Plugin {
    private const OPTION_KEY = 'pcrce_options';

    public static function init(): void {
        register_activation_hook(__FILE__, [self::class, 'activate']);

        add_action('admin_init', [self::class, 'register_settings']);
        add_action('admin_menu', [self::class, 'add_admin_menu']);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_frontend_assets'], 100);
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [self::class, 'add_plugin_action_links']);
    }

    public static function activate(): void {
        $defaults = [
            'enabled' => 1,
            'allowed_roles' => [],
        ];

        $existing = get_option(self::OPTION_KEY, []);
        if (!is_array($existing)) {
            $existing = [];
        }

        update_option(self::OPTION_KEY, wp_parse_args($existing, $defaults));
    }

    public static function register_settings(): void {
        register_setting(
            'pcrce_settings_group',
            self::OPTION_KEY,
            [
                'type' => 'array',
                'sanitize_callback' => [self::class, 'sanitize_options'],
                'default' => [
                    'enabled' => 1,
                    'allowed_roles' => [],
                ],
            ]
        );
    }

    public static function sanitize_options($input): array {
        $input = is_array($input) ? $input : [];

        $enabled = !empty($input['enabled']) ? 1 : 0;
        $allowed_roles = [];

        if (!empty($input['allowed_roles']) && is_array($input['allowed_roles'])) {
            $roles = array_keys(wp_roles()->roles);
            foreach ($input['allowed_roles'] as $role) {
                $role = sanitize_text_field((string) $role);
                if (in_array($role, $roles, true) && $role !== 'administrator') {
                    $allowed_roles[] = $role;
                }
            }
        }

        return [
            'enabled' => $enabled,
            'allowed_roles' => array_values(array_unique($allowed_roles)),
        ];
    }

    private static function get_options(): array {
        $defaults = [
            'enabled' => 1,
            'allowed_roles' => [],
        ];

        $options = get_option(self::OPTION_KEY, []);
        if (!is_array($options)) {
            $options = [];
        }

        $options = wp_parse_args($options, $defaults);
        $options['enabled'] = !empty($options['enabled']) ? 1 : 0;
        $options['allowed_roles'] = is_array($options['allowed_roles']) ? $options['allowed_roles'] : [];

        return $options;
    }

    private static function current_user_is_exempt(): bool {
        if (current_user_can('manage_options')) {
            return true;
        }

        if (!is_user_logged_in()) {
            return false;
        }

        $options = self::get_options();
        if (empty($options['allowed_roles'])) {
            return false;
        }

        $user = wp_get_current_user();
        if (!$user || empty($user->roles)) {
            return false;
        }

        foreach ($user->roles as $role) {
            if (in_array($role, $options['allowed_roles'], true)) {
                return true;
            }
        }

        return false;
    }

    private static function should_protect_frontend(): bool {
        if (is_admin() || wp_doing_ajax()) {
            return false;
        }

        if (defined('REST_REQUEST') && REST_REQUEST) {
            return false;
        }

        $options = self::get_options();
        if (empty($options['enabled'])) {
            return false;
        }

        return !self::current_user_is_exempt();
    }

    public static function enqueue_frontend_assets(): void {
        if (!self::should_protect_frontend()) {
            return;
        }

        wp_register_script(
            'pcrce-protect-script',
            plugin_dir_url(__FILE__) . 'assets/js/pcrce-protect.js',
            [],
            '1.0.0',
            true
        );

        wp_localize_script('pcrce-protect-script', 'PCRCE_DATA', [
            'enabled' => true,
        ]);

        wp_enqueue_script('pcrce-protect-script');

        $inline_css = '
            html, body {
                -webkit-touch-callout: none;
            }
            body *:not(input):not(textarea):not([contenteditable="true"]) {
                -webkit-user-select: none;
                -moz-user-select: none;
                -ms-user-select: none;
                user-select: none;
            }
            img {
                -webkit-user-drag: none;
                user-drag: none;
            }
        ';

        wp_register_style('pcrce-inline-style', false, [], '1.0.0');
        wp_enqueue_style('pcrce-inline-style');
        wp_add_inline_style('pcrce-inline-style', $inline_css);
    }

    public static function add_admin_menu(): void {
        add_options_page(
            __('Prevent Copy Protection', 'pcrce'),
            __('Copy Protection', 'pcrce'),
            'manage_options',
            'pcrce-settings',
            [self::class, 'render_settings_page']
        );
    }

    public static function render_settings_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }

        $options = self::get_options();
        $all_roles = wp_roles()->roles;
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Prevent Copy & Right Click Exports', 'pcrce'); ?></h1>
            <p><?php esc_html_e('Block frontend copying of written content and images for everyone except administrators and any roles selected below.', 'pcrce'); ?></p>

            <form action="options.php" method="post">
                <?php settings_fields('pcrce_settings_group'); ?>

                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row"><?php esc_html_e('Protection Status', 'pcrce'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="<?php echo esc_attr(self::OPTION_KEY); ?>[enabled]" value="1" <?php checked(!empty($options['enabled'])); ?> />
                                    <?php esc_html_e('Activate protection on frontend', 'pcrce'); ?>
                                </label>
                                <p class="description"><?php esc_html_e('If unchecked, the plugin remains installed but protection is disabled.', 'pcrce'); ?></p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><?php esc_html_e('Allowed Extra Roles', 'pcrce'); ?></th>
                            <td>
                                <fieldset>
                                    <legend class="screen-reader-text"><?php esc_html_e('Allowed roles', 'pcrce'); ?></legend>
                                    <?php foreach ($all_roles as $role_key => $role_data) : ?>
                                        <?php if ($role_key === 'administrator') { continue; } ?>
                                        <label style="display:block; margin-bottom:6px;">
                                            <input
                                                type="checkbox"
                                                name="<?php echo esc_attr(self::OPTION_KEY); ?>[allowed_roles][]"
                                                value="<?php echo esc_attr($role_key); ?>"
                                                <?php checked(in_array($role_key, $options['allowed_roles'], true)); ?>
                                            />
                                            <?php echo esc_html(translate_user_role($role_data['name'])); ?>
                                        </label>
                                    <?php endforeach; ?>
                                </fieldset>
                                <p class="description"><?php esc_html_e('Selected roles are exempt from copy protection, similar to administrators.', 'pcrce'); ?></p>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <?php submit_button(__('Save Settings', 'pcrce')); ?>
            </form>
        </div>
        <?php
    }

    public static function add_plugin_action_links(array $links): array {
        $settings_url = admin_url('options-general.php?page=pcrce-settings');
        $settings_link = '<a href="' . esc_url($settings_url) . '">' . esc_html__('Settings', 'pcrce') . '</a>';
        array_unshift($links, $settings_link);

        return $links;
    }
}

PCRCE_Plugin::init();
