<?php
if (!defined('ABSPATH')) exit;

/**
 * Per-product manufacturer-guarantee fields, exposed as their own "EU Guarantee"
 * tab in the WooCommerce Product data panel (rather than crowding the General
 * tab). Used to qualify a product for the harmonised GARAN durability label
 * (Annex II), with a live preview of the label reflecting the field values.
 */
class EGGL_Product_Fields {

    const PANEL_ID = 'eggl_guarantee_data';

    public function add_tab($tabs) {
        $tabs['eggl_guarantee'] = [
            'label'    => __('EU Guarantee', 'garanlabs-eu-guarantee-notice-durability-labels'),
            'target'   => self::PANEL_ID,
            'class'    => ['eggl_options_tab'],
            'priority' => 80,
        ];
        return $tabs;
    }

    /** Registers the tab's dashicon and the panel's preview assets, product screen only. */
    public function enqueue_assets() {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || $screen->id !== 'product') return;

        wp_register_style('eggl-product-tab-icon', false, [], EGGL_VERSION);
        wp_enqueue_style('eggl-product-tab-icon');
        wp_add_inline_style('eggl-product-tab-icon', '.eggl_options_tab a::before{font-family:dashicons;content:"\f332" !important;}');

        wp_enqueue_style('eggl-admin-product', EGGL_URL . 'assets/css/eggl-admin-product.css', [], EGGL_VERSION);
        wp_enqueue_script('eggl-admin-product', EGGL_URL . 'assets/js/eggl-admin-product.js', [], EGGL_VERSION, true);
    }

    public function render_panel() {
        global $post;
        $pid = $post ? $post->ID : 0;

        $applies    = $pid ? get_post_meta($pid, '_eggl_applies', true) : '';
        $show_garan = $pid ? get_post_meta($pid, '_eggl_show_garan', true) : '';
        $months     = $pid ? intval(get_post_meta($pid, '_eggl_manufacturer_months', true)) : 0;
        $years      = $months > 0 ? (int) round($months / 12) : '';
        $brand      = $pid ? (string) get_post_meta($pid, '_eggl_brand', true) : '';
        $model      = $pid ? (string) get_post_meta($pid, '_eggl_model', true) : '';

        $confirmed = $pid ? get_post_meta($pid, '_eggl_confirmed', true) : '';
        if ($confirmed === '' && $pid) {
            // Back-compat: pre-1.1 installs recorded this as two separate checkboxes.
            $confirmed = (get_post_meta($pid, '_eggl_manufacturer_free', true) === 'yes'
                && get_post_meta($pid, '_eggl_covers_whole', true) === 'yes') ? 'yes' : '';
        }

        ?>
        <div id="<?php echo esc_attr(self::PANEL_ID); ?>" class="panel woocommerce_options_panel">
            <div class="options_group">
                <?php
                woocommerce_wp_checkbox([
                    'id'          => '_eggl_applies',
                    'label'       => __('EU guarantee applies', 'garanlabs-eu-guarantee-notice-durability-labels'),
                    'description' => __('On for physical goods (B2C). Turn off for out-of-scope items (e.g. food).', 'garanlabs-eu-guarantee-notice-durability-labels'),
                    'value'       => ($applies === '' ? 'yes' : $applies),
                ]);
                ?>
            </div>

            <div class="eggl-garan-editor" data-eggl-editor>
                <div class="eggl-garan-editor__form">
                    <label class="eggl-field eggl-field--checkbox">
                        <input type="checkbox" name="_eggl_show_garan" value="yes" data-eggl-input="show_garan"
                               <?php checked($show_garan === '' ? 'yes' : $show_garan, 'yes'); ?>>
                        <?php esc_html_e('Show GARAN label for this product', 'garanlabs-eu-guarantee-notice-durability-labels'); ?>
                    </label>

                    <div class="eggl-field">
                        <label for="_eggl_manufacturer_years"><?php esc_html_e('Guarantee duration (whole years)', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></label>
                        <input type="number" min="3" step="1" id="_eggl_manufacturer_years" name="_eggl_manufacturer_years"
                               value="<?php echo esc_attr($years); ?>" data-eggl-input="years">
                        <p class="description"><?php esc_html_e('Only durations of more than 2 years qualify — enter 3 or more.', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></p>
                    </div>

                    <div class="eggl-field">
                        <label for="_eggl_brand"><?php esc_html_e('Brand/Trademark (producer)', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></label>
                        <div class="eggl-field__input-wrap">
                            <input type="text" id="_eggl_brand" name="_eggl_brand" maxlength="40"
                                   value="<?php echo esc_attr($brand); ?>" data-eggl-input="brand">
                            <span class="eggl-field__count" data-eggl-count="brand"><?php echo esc_html(mb_strlen($brand)); ?>/40</span>
                        </div>
                    </div>

                    <div class="eggl-field">
                        <label for="_eggl_model"><?php esc_html_e('Model identifier', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></label>
                        <div class="eggl-field__input-wrap">
                            <input type="text" id="_eggl_model" name="_eggl_model" maxlength="40"
                                   value="<?php echo esc_attr($model); ?>" data-eggl-input="model">
                            <span class="eggl-field__count" data-eggl-count="model"><?php echo esc_html(mb_strlen($model)); ?>/40</span>
                        </div>
                    </div>

                    <label class="eggl-field eggl-field--checkbox eggl-field--confirm">
                        <input type="checkbox" name="_eggl_confirmed" value="yes" data-eggl-input="confirmed" <?php checked($confirmed, 'yes'); ?>>
                        <?php esc_html_e('I confirm that the producer offers this durability guarantee free of charge, that it covers the entire good, and that this information is available to me.', 'garanlabs-eu-guarantee-notice-durability-labels'); ?>
                    </label>

                    <p class="eggl-garan-editor__hint"><?php esc_html_e('Saved with this product’s Update/Publish button.', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></p>
                </div>

                <div class="eggl-garan-editor__preview">
                    <p class="eggl-garan-editor__preview-title"><?php esc_html_e('Preview', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></p>

                    <div class="eggl-garan-preview" data-eggl-preview>
                        <?php
                        /* Always render the design's own placeholders here — JS applies the
                         * current field values (including any already-saved ones) on load, so
                         * it always has the true placeholder markup to restore when a field is
                         * cleared. See eggl-admin-product.js. */
                        echo EGGL_Frontend::garan_svg_markup('', '', '', true, __('GARAN durability label preview', 'garanlabs-eu-guarantee-notice-durability-labels'));
                        ?>
                    </div>

                    <p class="eggl-garan-editor__preview-caption"><?php esc_html_e('This is exactly how the label will render in your storefront.', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></p>
                    <p class="eggl-garan-editor__preview-note" data-eggl-hidden-note hidden><?php esc_html_e('This label will not show on the frontend while "Show GARAN label" is off.', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></p>
                </div>
            </div>
        </div>
        <?php
    }

    public function save($post_id) {
        if (!isset($_POST['woocommerce_meta_nonce'])
            || !wp_verify_nonce(sanitize_key(wp_unslash($_POST['woocommerce_meta_nonce'])), 'woocommerce_save_data')) {
            return;
        }
        update_post_meta($post_id, '_eggl_applies', isset($_POST['_eggl_applies']) ? 'yes' : 'no');
        update_post_meta($post_id, '_eggl_show_garan', isset($_POST['_eggl_show_garan']) ? 'yes' : 'no');

        $years = isset($_POST['_eggl_manufacturer_years']) ? max(0, intval(wp_unslash($_POST['_eggl_manufacturer_years']))) : 0;
        update_post_meta($post_id, '_eggl_manufacturer_months', $years * 12);

        $brand = isset($_POST['_eggl_brand']) ? sanitize_text_field(wp_unslash($_POST['_eggl_brand'])) : '';
        update_post_meta($post_id, '_eggl_brand', mb_substr($brand, 0, 40));

        $model = isset($_POST['_eggl_model']) ? sanitize_text_field(wp_unslash($_POST['_eggl_model'])) : '';
        update_post_meta($post_id, '_eggl_model', mb_substr($model, 0, 40));

        update_post_meta($post_id, '_eggl_confirmed', isset($_POST['_eggl_confirmed']) ? 'yes' : 'no');
    }

    /** EU guarantee applies everywhere unless excluded per-product. */
    public static function applies($product) {
        $pid = is_object($product) ? $product->get_id() : intval($product);
        return get_post_meta($pid, '_eggl_applies', true) !== 'no';
    }

    /** Qualified for GARAN = shown, confirmed, > 24 months (> 2 years). Returns months or 0. */
    public static function qualified_months($product) {
        $pid = is_object($product) ? $product->get_id() : intval($product);

        if (get_post_meta($pid, '_eggl_show_garan', true) === 'no') return 0;

        $confirmed_meta = get_post_meta($pid, '_eggl_confirmed', true);
        if ($confirmed_meta === '') {
            // Back-compat: pre-1.1 installs recorded this as two separate checkboxes.
            $confirmed = get_post_meta($pid, '_eggl_manufacturer_free', true) === 'yes'
                && get_post_meta($pid, '_eggl_covers_whole', true) === 'yes';
        } else {
            $confirmed = $confirmed_meta === 'yes';
        }
        if (!$confirmed) return 0;

        $months = intval(get_post_meta($pid, '_eggl_manufacturer_months', true));
        return ($months > 24) ? $months : 0;
    }

    /** Vendor-supplied GARAN label image attachment id for $product (from the "Vendor GARAN Labels" admin page), or 0 if none has been uploaded. */
    public static function vendor_image_id($product) {
        $pid = is_object($product) ? $product->get_id() : intval($product);
        return (int) get_post_meta($pid, '_eggl_vendor_garan_image_id', true);
    }

    /** Vendor-supplied GARAN label image URL for $product, or '' if none is set/the attachment no longer exists. When set, this replaces the plugin's own generated label graphic for that product everywhere it would otherwise render. */
    public static function vendor_image_src($product) {
        $id = self::vendor_image_id($product);
        if (!$id) return '';
        $src = wp_get_attachment_image_url($id, 'full');
        return $src ? $src : '';
    }

    /** Filesystem path of the vendor-supplied GARAN label image for $product, or '' if none — used to attach/embed the real file in order-confirmation emails without re-encoding it. */
    public static function vendor_image_path($product) {
        $id = self::vendor_image_id($product);
        if (!$id) return '';
        $path = get_attached_file($id);
        return ($path && file_exists($path)) ? $path : '';
    }

    /**
     * Whole-years duration set directly on the "Vendor GARAN Labels" admin page, for the
     * compact trigger badge only — independent of this product's own Duration/confirmation
     * fields (qualified_months()), so a vendor image can be used without also completing that
     * separate workflow. Returns 0 if unset.
     */
    public static function vendor_years($product) {
        $pid = is_object($product) ? $product->get_id() : intval($product);
        return (int) get_post_meta($pid, '_eggl_vendor_garan_years', true);
    }
}
