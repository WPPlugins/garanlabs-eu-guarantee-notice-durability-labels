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
];

foreach ($eggl_options as $eggl_opt) {
    delete_option($eggl_opt);
}
