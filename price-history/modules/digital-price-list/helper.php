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
            // Physical stores: each gets its own copy of the price list (Croatian rules require one per business premises).
            'stores'                 => [],
            'store_filename_pattern' => '{outlet_type}_{address}_{premises_label}_{store_number}_{date}_{time}',
        ];

        return $options[$option_name] ?? '';
    }

    const STORE_SCOPES = ['all', 'include', 'exclude'];
    const DEFAULT_STORE_TYPE = 'prodavaonica';

    /**
     * Normalizes the physical store list. Deterministic (safe on every settings() read): a store
     * without an id gets one derived from its premises label/address, deduplicated, and kept stable
     * afterwards via the form's hidden id field so its public URLs don't change when details are edited.
     */
    public static function normalize_stores($stores)
    {
        if (!is_array($stores)) {
            return [];
        }

        $entries = [];
        foreach ($stores as $store) {
            if (!is_array($store)) {
                continue;
            }
            $scope = $store['scope'] ?? 'all';
            $entry = [
                'id'             => self::store_id_slug($store['id'] ?? ''),
                'outlet_type'    => sanitize_text_field($store['outlet_type'] ?? self::DEFAULT_STORE_TYPE),
                'address'        => sanitize_text_field($store['address'] ?? ''),
                'premises_label' => sanitize_text_field($store['premises_label'] ?? ''),
                'store_number'   => sanitize_text_field($store['store_number'] ?? ''),
                'scope'          => in_array($scope, self::STORE_SCOPES, true) ? $scope : 'all',
                'categories'     => self::id_list($store['categories'] ?? []),
                'tags'           => self::id_list($store['tags'] ?? []),
                'products'       => self::id_list($store['products'] ?? []),
            ];
            // A blank row (added in the form and left empty) is dropped; anything partially filled is kept so no input is lost.
            if ($entry['address'] === '' && $entry['premises_label'] === '' && $entry['store_number'] === '') {
                continue;
            }
            if ($entry['outlet_type'] === '') {
                $entry['outlet_type'] = self::DEFAULT_STORE_TYPE;
            }
            $entries[] = $entry;
        }

        // Pass 1: stores that already have an id claim it (first occurrence wins), so a newly added
        // store can never take over, and change the public URL of, an existing one.
        $ids = [];
        foreach ($entries as $k => $entry) {
            if ($entry['id'] !== '' && !in_array($entry['id'], $ids, true)) {
                $ids[$k] = $entry['id'];
            }
        }
        // Pass 2: new stores (and duplicated ids) get an id derived from their label/address, suffixed if taken.
        foreach ($entries as $k => $entry) {
            if (isset($ids[$k])) {
                continue;
            }
            $base = $entry['id'] !== '' ? $entry['id'] : self::store_id_slug($entry['premises_label'] !== '' ? $entry['premises_label'] : $entry['address']);
            $base = $base !== '' ? $base : 'store';
            $id = $base;
            for ($i = 2; in_array($id, $ids, true); $i++) {
                $id = $base . '-' . $i;
            }
            $ids[$k] = $id;
        }

        $normalized = [];
        foreach ($entries as $k => $entry) {
            $entry['id'] = $ids[$k];
            $normalized[$ids[$k]] = $entry;
        }

        return $normalized;
    }

    /** Unique positive integer ids (term or product ids) from a posted list. */
    private static function id_list($ids)
    {
        return array_values(array_unique(array_filter(array_map('absint', (array) $ids))));
    }

    /** True when a store's include/exclude scope has at least one category, tag or product to match. */
    public static function store_has_filters($store)
    {
        return $store['categories'] || $store['tags'] || $store['products'];
    }

    /** URL/directory-safe store id: lowercase ASCII letters, digits and dashes only. */
    private static function store_id_slug($value)
    {
        $value = strtolower(sanitize_title(remove_accents((string) $value)));
        return trim(preg_replace('/[^a-z0-9-]+/', '', $value), '-');
    }

    /** A store is only generated once it has every value its file name needs. */
    public static function store_is_complete($store)
    {
        return $store['address'] !== '' && $store['premises_label'] !== '' && $store['store_number'] !== '';
    }

    /** Configured physical stores keyed by id. */
    public static function stores()
    {
        return self::settings()['stores'];
    }

    public static function get_store($id)
    {
        $stores = self::stores();
        return $stores[(string) $id] ?? null;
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
            'stores'           => self::normalize_stores($settings['stores'] ?? self::defaults('stores')),
            'store_filename_pattern' => sanitize_text_field($settings['store_filename_pattern'] ?? self::defaults('store_filename_pattern')),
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
            // Per physical store: id => ['rows' => int, 'filename' => string].
            'stores'       => [],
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

    /**
     * Keeps a value exactly as typed (spaces, diacritics, punctuation such as the "P-01" label), only
     * removing what can't appear in a file name or would break path handling/URL decoding.
     */
    private static function filename_part($value)
    {
        $value = wp_check_invalid_utf8((string) $value, true);
        $value = preg_replace('/[\x00-\x1f\x7f\/\\\\?%*|"<>]+/u', ' ', $value);
        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    public static function get_store_filename_pattern()
    {
        $pattern = self::settings()['store_filename_pattern'];
        return $pattern !== '' ? $pattern : self::defaults('store_filename_pattern');
    }

    /**
     * Croatian physical-store file name, e.g. "prodavaonica_Ilica 150 Zagreb_P-01_104_01.10.2026_07:45.csv".
     * Unlike build_filename() (webshop), values are not slugged: the required format uses the address
     * as written plus a dd.mm.yyyy date and HH:MM time.
     */
    public static function build_store_filename($store, $sequence = 1, ?\DateTimeInterface $time = null)
    {
        $time = $time ?: current_datetime();
        $timestamp = $time->format('Ymd-His');
        $replacements = [
            '{store_name}'     => self::filename_part(self::get_store_info()['name']),
            '{outlet_type}'    => self::filename_part($store['outlet_type']),
            '{address}'        => self::filename_part($store['address']),
            '{premises_label}' => self::filename_part($store['premises_label']),
            '{store_number}'   => self::filename_part($store['store_number']),
            '{date}'           => $time->format('d.m.Y'),
            '{time}'           => $time->format('H:i'),
            '{sequence}'       => str_pad((string) max(1, (int) $sequence), 3, '0', STR_PAD_LEFT),
            '{timestamp}'      => $timestamp,
        ];

        $pattern = self::get_store_filename_pattern();
        $name = self::filename_part(strtr($pattern, $replacements));
        $name = trim(preg_replace('/_{2,}/', '_', $name), " _-.");
        if ($name === '' || (strpos($pattern, '{time}') === false && strpos($pattern, '{timestamp}') === false)) {
            // Without a time component every run would overwrite the previous archive entry.
            $name = ($name !== '' ? $name . '_' : '') . $timestamp;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $name = str_replace(':', '-', $name); // ':' is not allowed in Windows file names.
        }
        // Stay well inside the common 255-byte file name limit without splitting a multibyte character.
        if (strlen($name) > 200) {
            $name = rtrim(function_exists('mb_strcut') ? mb_strcut($name, 0, 200, 'UTF-8') : wp_check_invalid_utf8(substr($name, 0, 200), true));
        }

        return $name . '.csv';
    }

    public static function store_dir($store_id)
    {
        return self::upload_dir() . '/stores/' . $store_id;
    }

    public static function store_archive_dir($store_id)
    {
        return self::store_dir($store_id) . '/archive';
    }

    public static function get_store_current_url($store_id)
    {
        return self::permalinks_enabled()
            ? home_url('/' . self::get_public_path() . '/stores/' . rawurlencode($store_id) . '/current.csv')
            : add_query_arg([self::QUERY_VAR => 'store_current', 'eggl_ph_dpl_store' => rawurlencode($store_id)], home_url('/'));
    }

    public static function get_store_archive_url($store_id, $filename)
    {
        return self::permalinks_enabled()
            ? home_url('/' . self::get_public_path() . '/stores/' . rawurlencode($store_id) . '/archive/' . rawurlencode($filename))
            : add_query_arg([self::QUERY_VAR => 'store_archive', 'eggl_ph_dpl_store' => rawurlencode($store_id), 'eggl_ph_dpl_file' => rawurlencode($filename)], home_url('/'));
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
