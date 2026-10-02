<?php
/**
 * Uninstall cleanup for EU Legal-Guarantee Notice & GARAN Durability Label for WooCommerce.
 *
 * Runs ONLY when WordPress deletes the plugin (not on deactivate). By default we
 * KEEP settings so a delete + reinstall preserves the merchant's choices. Data is
 * removed only if the admin ticked "Also delete all settings when the plugin is
 * deleted" (option eggl_delete_on_uninstall = 'yes').
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

if (get_option('eggl_delete_on_uninstall') !== 'yes') {
    return;
}

$eggl_options = [
    'eggl_locale',
    'eggl_show_credit',
    'eggl_delete_on_uninstall',
    'eggl_notice_width',
    'eggl_installed_at',
    'eggl_show_welcome',
    'eggl_review_state',
    'eggl_review_snoozed_until',
];

foreach ($eggl_options as $eggl_opt) {
    delete_option($eggl_opt);
}

// Withdrawal module settings (eggl_wd_*). Withdrawal requests themselves are kept — they are
// records of customers exercising a legal right and may need to be retained.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup.
$wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like('eggl_wd_') . '%'));
wp_cache_flush();

// Browser-drawn GARAN email images (EGGL_Garan_Raster), if any were ever created.
$eggl_uploads = wp_upload_dir(null, false);
$eggl_cache   = trailingslashit($eggl_uploads['basedir']) . 'eggl-garan/';
if (is_dir($eggl_cache)) {
    foreach ((array) glob($eggl_cache . '*.png') as $eggl_file) {
        wp_delete_file($eggl_file);
    }
    @rmdir($eggl_cache); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}
