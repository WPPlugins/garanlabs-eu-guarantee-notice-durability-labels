<?php

namespace EGGL\PriceHistory\Modules\DigitalPriceList;

if (!defined('ABSPATH')) {
    exit;
}

class DPL_Admin
{
    const GENERATE_ACTION = 'eggl_ph_dpl_generate_now';

    public function __construct()
    {
        add_filter('eggl_ph_settings_sections', [$this, 'settings_section']);
        add_filter('eggl_ph_settings_fields', [self::class, 'settings_fields']);
        add_filter('sanitize_option_' . Helper::SETTINGS, [self::class, 'sanitize_settings'], 20);
        add_action('admin_post_' . self::GENERATE_ACTION, [$this, 'generate_now']);
        add_action('eggl_ph_form_top', [$this, 'panel_description']);
    }

    public function settings_section($sections)
    {
        $sections[] = [
            'id'     => Helper::SETTINGS,
            'title'  => __('Digital Price List', 'garanlabs-eu-guarantee-notice-durability-labels'),
            'parent' => 'eggl_ph_price_compliance'
        ];
        return $sections;
    }

    /**
     * Output description text under panel title.
     */
    public function panel_description($form)
    {
        $id = $form['id'] ?? '';

        if (Helper::SETTINGS === $id) {

            echo '<div class="eggl-ph-plugin-panel-description">';

            echo '<p>';

            echo wp_kses_post(__("Under the regulations currently in force in Croatia, traders and service providers with a website are required to publish current price lists online in a machine-readable CSV or XML format and keep previous versions publicly available for at least 30 days. The Digital Price List module automatically generates and publishes the required product price list for your WooCommerce store.<br><br><em>This information is provided for general guidance only and does not constitute legal advice.</em>", 'garanlabs-eu-guarantee-notice-durability-labels'));

            echo '</p>';

            echo '</div>';
        }
    }

    public static function sanitize_settings($value)
    {
        $settings = Helper::normalize_settings($value);
        if (is_wp_error($settings)) {
            add_settings_error(Helper::SETTINGS, $settings->get_error_code(), $settings->get_error_message());
            return Helper::settings();
        }
        Generator::reschedule($settings);
        return $settings;
    }

    public static function nonce_action()
    {
        return 'eggl_ph_dpl_generate_now';
    }

    /**
     * Bypasses the settings API's kses'd `desc` output (strips markup) since this block is
     * plugin-authored. The Generate Now button uses `formaction`/`formmethod` to submit to
     * admin-post.php without needing its own nested `<form>` (illegal inside the settings
     * API's `<form action="options.php">`).
     */
    public static function render_status()
    {
        $status = Helper::status();
        $store  = Helper::get_store_info();
        $next   = wp_next_scheduled(Generator::CRON_HOOK);

        $location = trim(preg_replace('/\s+/', ' ', $store['address'] . ' ' . $store['city']));
        $resolved = implode(' — ', array_filter([$store['name'], $location], fn($part) => trim((string) $part) !== ''));
?>
        <div class="eggl-ph-plugin-panel-description eggl-ph-dpl-status">
            <p>
                <strong><?php esc_html_e('Public Price List:', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></strong>
                <a href="<?php echo esc_url(Helper::get_public_url()); ?>" target="_blank"><?php echo esc_html(Helper::get_public_url()); ?></a><br>
                <strong><?php esc_html_e('Current CSV:', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></strong>
                <a href="<?php echo esc_url(Helper::get_current_url()); ?>" target="_blank"><?php echo esc_html(Helper::get_current_url()); ?></a><br>
                <strong><?php esc_html_e('Resolved Store / Outlet:', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></strong>
                <?php echo esc_html($resolved !== '' ? $resolved : __('not set', 'garanlabs-eu-guarantee-notice-durability-labels')); ?><br>
                <strong><?php esc_html_e('Last Generated:', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></strong>
                <?php echo esc_html($status['generated_at'] !== '' ? $status['generated_at'] : __('never', 'garanlabs-eu-guarantee-notice-durability-labels')); ?><br>
                <?php if ($status['rows']): ?>
                    <strong><?php esc_html_e('Rows:', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></strong>
                    <?php echo esc_html(number_format_i18n($status['rows'])); ?><br>
                <?php endif; ?>
                <strong><?php esc_html_e('Next Scheduled Generation:', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></strong>
                <?php echo esc_html($next ? get_date_from_gmt(gmdate('Y-m-d H:i:s', $next), 'Y-m-d H:i') : __('not scheduled', 'garanlabs-eu-guarantee-notice-durability-labels')); ?><br>
                <?php if (Generator::is_running()): ?>
                    <strong><?php esc_html_e('Generation Status:', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></strong>
                    <?php esc_html_e('In progress…', 'garanlabs-eu-guarantee-notice-durability-labels'); ?><br>
                <?php endif; ?>
                <?php if ($status['error'] !== ''): ?>
                    <strong style="color:#b32d2e;"><?php esc_html_e('Last Error:', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></strong>
                    <?php echo esc_html($status['error']); ?><br>
                <?php endif; ?>
            </p>
            <p>
                <?php wp_nonce_field(self::nonce_action(), 'nonce'); ?>
                <button class="button" type="submit" name="action" value="<?php echo esc_attr(self::GENERATE_ACTION); ?>"
                    formaction="<?php echo esc_url(admin_url('admin-post.php')); ?>" formmethod="post">
                    <?php esc_html_e('Generate Now', 'garanlabs-eu-guarantee-notice-durability-labels'); ?>
                </button>
            </p>
        </div>
<?php
    }

    public function generate_now()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You cannot manage the Digital Price List.', 'garanlabs-eu-guarantee-notice-durability-labels'), '', ['response' => 403]);
        }
        check_admin_referer(self::nonce_action(), 'nonce');

        $result   = Generator::generate();
        $redirect = wp_get_referer() ?: admin_url();
        wp_safe_redirect(add_query_arg('eggl_ph_dpl_generated', is_wp_error($result) ? '0' : '1', $redirect));
        exit;
    }

    public static function settings_fields($fields)
    {
        $fields[Helper::SETTINGS] = [
            [
                'name'    => 'enable',
                'type'    => 'checkbox',
                'label'   => __('Enable', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'default' => Helper::defaults('enable'),
                'desc'    => __('Publishes a public, machine-readable CSV price list.', 'garanlabs-eu-guarantee-notice-durability-labels')
            ],
            [
                'name'    => 'enable_schedule',
                'type'    => 'checkbox',
                'label'   => __('Automatic Generation', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'default' => Helper::defaults('enable_schedule'),
                'desc'    => __('Regenerate the price list automatically every day.', 'garanlabs-eu-guarantee-notice-durability-labels')
            ],
            [
                'name'        => 'schedule_time',
                'type'        => 'text',
                'label'       => __('Scheduled Generation Time', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'default'     => Helper::defaults('schedule_time'),
                'placeholder' => 'HH:MM',
                'desc'        => __('Store-timezone time (24h HH:MM) for the daily automatic generation.', 'garanlabs-eu-guarantee-notice-durability-labels')
            ],
            [
                'name'  => 'info-store',
                'type'  => 'info',
                'class' => 'info',
                'label' => __('Store / Outlet', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'desc'  => '',
            ],
            [
                'name'    => 'store_name',
                'type'    => 'text',
                'label'   => __('Store / Outlet Name', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'default' => Helper::defaults('store_name'),
                /* translators: %s: the site title used automatically when this is left empty. */
                'desc'    => sprintf(__('Leave empty to use the site title (%s).', 'garanlabs-eu-guarantee-notice-durability-labels'), get_bloginfo('name'))
            ],
            [
                'name'    => 'store_address',
                'type'    => 'text',
                'label'   => __('Store / Outlet Address', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'default' => Helper::defaults('store_address'),
                'desc'    => __('Leave empty to use the WooCommerce store address setting.', 'garanlabs-eu-guarantee-notice-durability-labels')
            ],
            [
                'name'    => 'outlet_type',
                'type'    => 'text',
                'label'   => __('Outlet Type', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'default' => Helper::defaults('outlet_type'),
                'desc'    => __('Label for this outlet, e.g. webshop, prodavaonica, servis. Defaults to webshop.', 'garanlabs-eu-guarantee-notice-durability-labels')
            ],
            [
                'name'    => 'outlet_id',
                'type'    => 'text',
                'label'   => __('Outlet Identifier', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'default' => Helper::defaults('outlet_id'),
                'desc'    => __('Short code or number identifying this outlet, used when you run more than one price list. Leave empty to default to 1.', 'garanlabs-eu-guarantee-notice-durability-labels')
            ],
            [
                'name'  => 'info-advanced',
                'type'  => 'info',
                'class' => 'info',
                'label' => __('Advanced', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'desc'  => __('Technical settings — the defaults work for most stores.', 'garanlabs-eu-guarantee-notice-durability-labels')
            ],
            [
                'name'    => 'path',
                'type'    => 'text',
                'label'   => __('Price List Path', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'default' => Helper::defaults('path'),
                'desc'    => __('Public URL path, e.g. price-list gives /price-list/current.csv.', 'garanlabs-eu-guarantee-notice-durability-labels')
            ],
            [
                'name'    => 'filename_pattern',
                'type'    => 'text',
                'label'   => __('File Name Pattern', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'default' => Helper::defaults('filename_pattern'),
                'desc'    => __('Placeholders: {store_name} {outlet_type} {address} {city} {postcode} {outlet_id} {sequence} {timestamp}. Leave empty for the automatic default.', 'garanlabs-eu-guarantee-notice-durability-labels')
            ],
            [
                'name'  => 'info-status',
                'type'  => 'info',
                'class' => 'info',
                'label' => __('Status', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'desc'  => '',
            ],
            [
                'name'     => 'status',
                'type'     => 'html',
                'class'    => 'eggl-ph-dpl-status',
                'label'    => '',
                'callback' => [self::class, 'render_status']
            ]
        ];
        return $fields;
    }
}
