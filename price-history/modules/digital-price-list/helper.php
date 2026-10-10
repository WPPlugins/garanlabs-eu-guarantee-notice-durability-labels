<?php

namespace EGGL\PriceHistory\Modules\DigitalPriceList;

if (!defined('ABSPATH')) {
    exit;
}

/** Settings, plus the single centralized resolver for store info, paths, URLs and filenames (spec §22). */
class Helper
{
    const SETTINGS = 'eggl_ph_digital_price_list';
    const STATUS = 'eggl_ph_digital_price_list_status';
    const DEFAULT_PATH = 'price-list';
    const DEFAULT_SCHEDULE_TIME = '06:00';
    const QUERY_VAR = 'eggl_ph_price_list';

    /**
     * Single source of default values, shared by normalize_settings() and DPL_Admin::settings_fields().
     * Store name/address resolve from WooCommerce/site settings where a reliable source exists, so a
     * first save already reflects real store data instead of empty placeholders.
     */
    public static function defaults($option_name = '')
    {
        $options = [
            'enable'           => 0,
            'enable_schedule'  => 1,
            'schedule_time'    => self::DEFAULT_SCHEDULE_TIME,
            'path'             => self::DEFAULT_PATH,
            'filename_pattern' => '{outlet_type}_{address}_{outlet_id}_{sequence}_{timestamp}',
            // No dedicated WooCommerce "store name" option exists; the site title is the closest reliable source.
            'store_name'       => get_bloginfo('name'),
            'store_address'    => (string) get_option('woocommerce_store_address', ''),
            // No reliable WooCommerce source for an outlet type; 'webshop' is the sensible default for a WooCommerce store's own price list.
            'outlet_type'      => 'webshop',
            'outlet_id'        => '1',
        ];

        return $options[$option_name] ?? '';
    }

    /** A missing/invalid settings array (e.g. before this module's settings are ever saved) resolves to defaults, matching the other modules' settings behavior, rather than surfacing an error. */
    public static function normalize_settings($settings)
    {
        if (!is_array($settings)) {
            $settings = [];
        }

        $path = sanitize_title($settings['path'] ?? self::defaults('path'));
        if ($path === '') {
            $path = self::defaults('path');
        }

        $schedule_time = $settings['schedule_time'] ?? self::defaults('schedule_time');
        if (!is_string($schedule_time) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $schedule_time)) {
            $schedule_time = self::defaults('schedule_time');
        }

        return [
            'enable'           => !empty($settings['enable']),
            'enable_schedule'  => array_key_exists('enable_schedule', $settings) ? !empty($settings['enable_schedule']) : (bool) self::defaults('enable_schedule'),
            'schedule_time'    => $schedule_time,
            'path'             => $path,
            'filename_pattern' => sanitize_text_field($settings['filename_pattern'] ?? self::defaults('filename_pattern')),
            'store_name'       => sanitize_text_field($settings['store_name'] ?? self::defaults('store_name')),
            'store_address'    => sanitize_text_field($settings['store_address'] ?? self::defaults('store_address')),
            'outlet_type'      => sanitize_text_field($settings['outlet_type'] ?? self::defaults('outlet_type')),
            'outlet_id'        => sanitize_text_field($settings['outlet_id'] ?? self::defaults('outlet_id')),
        ];
    }

    public static function settings()
    {
        $settings = self::normalize_settings(get_option(self::SETTINGS, []));
        return is_wp_error($settings) ? self::normalize_settings([]) : $settings;
    }

    public static function status()
    {
        return wp_parse_args(get_option(self::STATUS, []), [
            'generated_at' => '',
            'rows'         => 0,
            'filename'     => '',
            'error'        => '',
        ]);
    }

    public static function set_status($status)
    {
        update_option(self::STATUS, wp_parse_args($status, self::status()), false);
    }

    /** WooCommerce store address settings, PPH overrides taking precedence (spec §19). */
    public static function get_store_info()
    {
        $settings = self::settings();
        $country_state = (string) get_option('woocommerce_default_country', '');
        $country = strtok($country_state, ':');

        return [
            // No dedicated WooCommerce "store name" option exists; the site title is the closest reliable source.
            'name'      => $settings['store_name'] !== '' ? $settings['store_name'] : get_bloginfo('name'),
            'address'   => $settings['store_address'] !== '' ? $settings['store_address'] : (string) get_option('woocommerce_store_address', ''),
            'address_2' => (string) get_option('woocommerce_store_address_2', ''),
            'city'      => (string) get_option('woocommerce_store_city', ''),
            'postcode'  => (string) get_option('woocommerce_store_postcode', ''),
            'country'   => $country,
            // No reliable WooCommerce source for these; only ever an explicit override or the generic single-outlet default.
            'outlet_type' => $settings['outlet_type'],
            'outlet_id'   => $settings['outlet_id'] !== '' ? $settings['outlet_id'] : '1',
        ];
    }

    public static function get_public_path()
    {
        return self::settings()['path'];
    }

    private static function permalinks_enabled()
    {
        return (string) get_option('permalink_structure', '') !== '';
    }

    public static function get_public_url()
    {
        return self::permalinks_enabled()
            ? home_url('/' . self::get_public_path() . '/')
            : add_query_arg(self::QUERY_VAR, 'index', home_url('/'));
    }

    public static function get_current_url()
    {
        return self::permalinks_enabled()
            ? home_url('/' . self::get_public_path() . '/current.csv')
            : add_query_arg(self::QUERY_VAR, 'current', home_url('/'));
    }

    public static function get_archive_url($filename)
    {
        return self::permalinks_enabled()
            ? home_url('/' . self::get_public_path() . '/archive/' . rawurlencode($filename))
            : add_query_arg([self::QUERY_VAR => 'archive', 'eggl_ph_dpl_file' => $filename], home_url('/'));
    }

    public static function get_filename_pattern()
    {
        $pattern = self::settings()['filename_pattern'];
        return $pattern !== '' ? $pattern : self::defaults('filename_pattern');
    }

    private static function slug($value)
    {
        $value = remove_accents((string) $value);
        $value = strtolower(sanitize_title($value));
        return $value === '' ? '' : $value;
    }

    /** Fills the filename pattern's placeholders; always guarantees a unique, sanitized `name.csv`. */
    public static function build_filename($sequence = 1, $timestamp = null)
    {
        $store = self::get_store_info();
        $timestamp = $timestamp ?: current_time('Ymd-His');
        $replacements = [
            '{store_name}' => self::slug($store['name']),
            '{outlet_type}' => self::slug($store['outlet_type']),
            '{address}' => self::slug($store['address']),
            '{city}' => self::slug($store['city']),
            '{postcode}' => self::slug($store['postcode']),
            '{outlet_id}' => self::slug($store['outlet_id']),
            '{sequence}' => str_pad((string) max(1, (int) $sequence), 3, '0', STR_PAD_LEFT),
            '{timestamp}' => $timestamp,
        ];

        $name = strtr(self::get_filename_pattern(), $replacements);
        // Collapse the empty placeholders' leftover separators (e.g. missing outlet_type between two underscores).
        $name = trim(preg_replace('/[_\-]{2,}/', '_', $name), '_-');
        $name = sanitize_file_name($name);
        if ($name === '' || strpos($name, $timestamp) === false) {
            // A custom pattern that dropped {timestamp} would risk archive collisions; guarantee uniqueness anyway.
            $name = ($name !== '' ? $name . '-' : '') . $timestamp;
        }

        return $name . '.csv';
    }

    public static function upload_dir()
    {
        $upload = wp_upload_dir();
        return trailingslashit($upload['basedir']) . 'eggl-ph-price-list';
    }

    public static function archive_dir()
    {
        return self::upload_dir() . '/archive';
    }
}
