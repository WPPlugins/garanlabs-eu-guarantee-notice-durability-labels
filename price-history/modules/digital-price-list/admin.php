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
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets'], 20);
    }

    /**
     * WooCommerce registers its selectWoo-based enhanced select (and the AJAX product search behind
     * .wc-product-search) on every admin screen but only enqueues it on its own; load it here for the
     * physical store pickers.
     */
    public static function enqueue_assets($hook)
    {
        if (strpos((string) $hook, 'eggl-price-history') === false) {
            return;
        }
        if (wp_script_is('wc-enhanced-select', 'registered')) {
            wp_enqueue_script('wc-enhanced-select');
        }
        if (wp_style_is('woocommerce_admin_styles', 'registered')) {
            wp_enqueue_style('woocommerce_admin_styles');
        }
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
        foreach ($settings['stores'] as $store) {
            if (!Helper::store_is_complete($store)) {
                add_settings_error(Helper::SETTINGS, 'eggl_ph_dpl_store_incomplete', sprintf(
                    /* translators: %s: the physical store's address or premises label. */
                    __('Physical store "%s" is missing its address, premises label or store number, so no price list will be generated for it until these are filled in.', 'garanlabs-eu-guarantee-notice-durability-labels'),
                    $store['address'] !== '' ? $store['address'] : $store['premises_label']
                ), 'warning');
            }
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
        // Generator::reschedule() uses Action Scheduler, not WP-Cron, so read the next run from there.
        $next   = function_exists('as_next_scheduled_action') ? as_next_scheduled_action(Generator::CRON_HOOK) : false;
        $next   = is_int($next) ? $next : false; // true = running now / async; false = not scheduled.

        $location = trim(preg_replace('/\s+/', ' ', $store['address'] . ' ' . $store['city']));
        $resolved = implode(' — ', array_filter([$store['name'], $location], fn($part) => trim((string) $part) !== ''));
?>
        <div class="eggl-ph-plugin-panel-description eggl-ph-dpl-status">
            <?php if (empty(Helper::settings()['enable'])): ?>
                <p><strong style="color:#b32d2e;"><?php esc_html_e('Digital Price List is disabled. Tick "Enable" at the top and save changes before generating — nothing is generated or published while it is off.', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></strong></p>
            <?php endif; ?>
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
                <?php foreach (Helper::stores() as $store_id => $physical_store):
                    $store_status = $status['stores'][$store_id] ?? null; ?>
                    <strong><?php echo esc_html(sprintf(
                        /* translators: 1: store premises label, e.g. P-01; 2: store address. */
                        __('Store %1$s (%2$s):', 'garanlabs-eu-guarantee-notice-durability-labels'),
                        $physical_store['premises_label'],
                        $physical_store['address']
                    )); ?></strong>
                    <?php if (!Helper::store_is_complete($physical_store)): ?>
                        <?php esc_html_e('incomplete — fill in address, premises label and store number', 'garanlabs-eu-guarantee-notice-durability-labels'); ?><br>
                    <?php elseif ($store_status): ?>
                        <a href="<?php echo esc_url(Helper::get_store_current_url($store_id)); ?>" target="_blank"><?php echo esc_html($store_status['filename']); ?></a>
                        <?php /* translators: %s: number of rows. */ echo esc_html(sprintf(__('(%s rows)', 'garanlabs-eu-guarantee-notice-durability-labels'), number_format_i18n($store_status['rows']))); ?><br>
                    <?php else: ?>
                        <?php esc_html_e('not generated yet', 'garanlabs-eu-guarantee-notice-durability-labels'); ?><br>
                    <?php endif; ?>
                <?php endforeach; ?>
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

    /** A product taxonomy's terms in hierarchy order with their depth, for the store pickers. */
    private static function term_options($taxonomy)
    {
        $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'orderby' => 'name']);
        if (is_wp_error($terms)) {
            return [];
        }
        $children = [];
        foreach ($terms as $term) {
            $children[(int) $term->parent][] = $term;
        }
        $ordered = [];
        // "Parent › Child" paths, so a selected tag in the multiselect still shows where the category sits.
        $walk = static function ($parent, $depth, $prefix) use (&$walk, &$children, &$ordered) {
            foreach ($children[$parent] ?? [] as $term) {
                $path = $prefix . $term->name;
                $ordered[] = ['id' => (int) $term->term_id, 'name' => $path, 'depth' => $depth];
                $walk((int) $term->term_id, $depth + 1, $path . ' › ');
            }
        };
        $walk(0, 0, '');
        return $ordered;
    }

    /** One store's editor; $index is a number for saved stores or the "__i__" placeholder in the add-store template. */
    private static function render_store($index, $store, $options)
    {
        $name = Helper::SETTINGS . '[stores][' . $index . ']';
        $text_fields = [
            'outlet_type'    => [__('Store Type', 'garanlabs-eu-guarantee-notice-durability-labels'), Helper::DEFAULT_STORE_TYPE],
            'address'        => [__('Store Address', 'garanlabs-eu-guarantee-notice-durability-labels'), 'Ilica 150 Zagreb'],
            'premises_label' => [__('Business Premises Label', 'garanlabs-eu-guarantee-notice-durability-labels'), 'P-01'],
            'store_number'   => [__('Store Number', 'garanlabs-eu-guarantee-notice-durability-labels'), '104'],
        ];
        $scopes = [
            'all'     => __('All price list products', 'garanlabs-eu-guarantee-notice-durability-labels'),
            'include' => __('Only the selected categories, tags and products', 'garanlabs-eu-guarantee-notice-durability-labels'),
            'exclude' => __('All products except the selected categories, tags and products', 'garanlabs-eu-guarantee-notice-durability-labels'),
        ];
?>
        <fieldset class="eggl-ph-dpl-store">
            <input type="hidden" name="<?php echo esc_attr($name . '[id]'); ?>" value="<?php echo esc_attr($store['id']); ?>">
            <div class="eggl-ph-dpl-store__grid">
                <?php foreach ($text_fields as $key => [$label, $placeholder]): ?>
                    <label>
                        <span><?php echo esc_html($label); ?></span>
                        <input type="text" class="regular-text" name="<?php echo esc_attr($name . '[' . $key . ']'); ?>" value="<?php echo esc_attr($store[$key]); ?>" placeholder="<?php echo esc_attr($placeholder); ?>">
                    </label>
                <?php endforeach; ?>
                <div class="eggl-ph-dpl-store__scope-field" role="radiogroup" aria-label="<?php esc_attr_e('Product Selection', 'garanlabs-eu-guarantee-notice-durability-labels'); ?>">
                    <span><?php esc_html_e('Product Selection', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></span>
                    <div class="eggl-ph-dpl-store__scope-options">
                        <?php foreach ($scopes as $value => $label): ?>
                            <label class="eggl-ph-dpl-store__scope-option">
                                <input type="radio" class="eggl-ph-dpl-store__scope" name="<?php echo esc_attr($name . '[scope]'); ?>" value="<?php echo esc_attr($value); ?>" <?php checked($store['scope'], $value); ?>>
                                <?php echo esc_html($label); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php // Divs, not labels: a <label> around a selectWoo box retargets clicks (e.g. on a tag's ×) to the hidden select. ?>
            <div class="eggl-ph-dpl-store__filters">
                <div class="eggl-ph-dpl-store__field">
                    <span><?php esc_html_e('Categories', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></span>
                    <select class="wc-enhanced-select" multiple name="<?php echo esc_attr($name . '[categories][]'); ?>" data-placeholder="<?php esc_attr_e('Search categories…', 'garanlabs-eu-guarantee-notice-durability-labels'); ?>">
                        <?php foreach ($options['categories'] as $term): ?>
                            <option value="<?php echo esc_attr($term['id']); ?>" <?php selected(in_array($term['id'], $store['categories'], true)); ?>><?php echo esc_html($term['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small><?php esc_html_e('Subcategories are included automatically.', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></small>
                </div>
                <div class="eggl-ph-dpl-store__field">
                    <span><?php esc_html_e('Tags', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></span>
                    <select class="wc-enhanced-select" multiple name="<?php echo esc_attr($name . '[tags][]'); ?>" data-placeholder="<?php esc_attr_e('Search tags…', 'garanlabs-eu-guarantee-notice-durability-labels'); ?>">
                        <?php foreach ($options['tags'] as $term): ?>
                            <option value="<?php echo esc_attr($term['id']); ?>" <?php selected(in_array($term['id'], $store['tags'], true)); ?>><?php echo esc_html($term['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="eggl-ph-dpl-store__field">
                    <span><?php esc_html_e('Products', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></span>
                    <select class="wc-product-search" multiple name="<?php echo esc_attr($name . '[products][]'); ?>" data-action="woocommerce_json_search_products_and_variations" data-placeholder="<?php esc_attr_e('Search for a product…', 'garanlabs-eu-guarantee-notice-durability-labels'); ?>">
                        <?php foreach ($store['products'] as $product_id):
                            $product = wc_get_product($product_id);
                            if (!$product) continue; ?>
                            <option value="<?php echo esc_attr($product_id); ?>" selected><?php echo esc_html(wp_strip_all_tags($product->get_formatted_name())); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small><?php esc_html_e('A variable product covers all of its variations; pick single variations to narrow it down.', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></small>
                </div>
            </div>
            <p class="eggl-ph-dpl-store__footer">
                <?php if ($store['id'] !== ''): ?>
                    <span class="description"><?php esc_html_e('Current CSV:', 'garanlabs-eu-guarantee-notice-durability-labels'); ?> <code><?php echo esc_html(Helper::get_store_current_url($store['id'])); ?></code></span>
                <?php endif; ?>
                <button type="button" class="button-link button-link-delete eggl-ph-dpl-store__remove"><?php esc_html_e('Remove store', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></button>
            </p>
        </fieldset>
<?php
    }

    /**
     * Repeatable physical-store editor (the settings API has no repeater field). Rows post as
     * eggl_ph_digital_price_list[stores][n][...] and are normalized by Helper::normalize_stores().
     */
    public static function render_stores()
    {
        $options = ['categories' => self::term_options('product_cat'), 'tags' => self::term_options('product_tag')];
        $blank = ['id' => '', 'outlet_type' => Helper::DEFAULT_STORE_TYPE, 'address' => '', 'premises_label' => '', 'store_number' => '', 'scope' => 'all', 'categories' => [], 'tags' => [], 'products' => []];
        $stores = array_values(Helper::stores());
?>
        <style>
            .eggl-ph-dpl-stores-row .eggl-row__control{width:100%}
            .eggl-ph-dpl-store{border:1px solid #dcdcde;border-radius:4px;padding:12px 16px;margin:0 0 12px;background:#fff;min-width:0;box-sizing:border-box}
            .eggl-ph-dpl-store__grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr));gap:12px 16px}
            .eggl-ph-dpl-store__grid label{display:flex;flex-direction:column;gap:4px}
            .eggl-ph-dpl-store__grid label > span{font-weight:600}
            .eggl-ph-dpl-store__grid input[type="text"]{width:100%;max-width:none}
            .eggl-ph-dpl-store__filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr));gap:12px 16px;margin-top:12px}
            .eggl-ph-dpl-store__field{display:flex;flex-direction:column;gap:4px;min-width:0}
            .eggl-ph-dpl-store__field > span{font-weight:600}
            .eggl-ph-dpl-store__field select{width:100%}
            .eggl-ph-dpl-store__field .select2-container{width:100% !important}
            /* The page styles every text input/textarea with a border and padding; inside a multiselect
               that turns selectWoo's inline search box into a second bordered box. Reset it. */
            .eggl-ph-dpl-store .select2-container .select2-search--inline .select2-search__field{
                border:0 !important;box-shadow:none !important;outline:0;background:transparent;
                padding:0 !important;margin:6px 0 0 6px;min-height:0;height:22px;line-height:22px;
                border-radius:0;font-size:13px;width:auto;max-width:100%}
            .eggl-ph-dpl-store .select2-container--default .select2-selection--multiple{
                border:1px solid var(--eggl-field-border,#d7dce2);border-radius:8px;min-height:40px;padding:0 4px 4px}
            .eggl-ph-dpl-store .select2-container--default.select2-container--focus .select2-selection--multiple{
                border-color:var(--eggl-accent,#0f766e);box-shadow:0 0 0 3px rgba(15,118,110,.15)}
            .eggl-ph-dpl-store .select2-selection__choice{margin-top:5px !important}
            .eggl-ph-dpl-store__scope-field{grid-column:1 / -1;display:flex;flex-direction:column;gap:6px}
            .eggl-ph-dpl-store__scope-field > span{font-weight:600}
            .eggl-ph-dpl-store__scope-options{display:flex;flex-wrap:wrap;gap:8px 24px}
            .eggl-ph-dpl-store__grid label.eggl-ph-dpl-store__scope-option{display:inline-flex;flex-direction:row;align-items:center;gap:6px;cursor:pointer}
            .eggl-ph-dpl-store__grid .eggl-ph-dpl-store__scope-option input[type="radio"]{width:16px;height:16px;min-width:16px;margin:0;padding:0;flex:none}
            .eggl-ph-dpl-store__footer .description{flex:1 1 auto;min-width:0;max-width:none}
            .eggl-ph-dpl-store__footer code{overflow-wrap:anywhere;font-size:12px}
            .eggl-ph-dpl-store__footer .button-link-delete{flex:none}
            @media (max-width:600px){
                .eggl-ph-dpl-store{padding:12px}
                .eggl-ph-dpl-store__footer{flex-wrap:wrap}
            }
            .eggl-ph-dpl-store__filters.is-disabled{opacity:.5}
            .eggl-ph-dpl-store__footer{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:12px 0 0}
            .eggl-ph-dpl-store__footer .button-link-delete{margin-left:auto}
        </style>
        <div class="eggl-ph-dpl-stores" data-next-index="<?php echo esc_attr(count($stores)); ?>">
            <div class="eggl-ph-dpl-stores__list">
                <?php foreach ($stores as $index => $store) self::render_store($index, $store, $options); ?>
            </div>
            <?php if (!$stores): ?>
                <p class="description eggl-ph-dpl-stores__empty"><?php esc_html_e('No physical stores yet. Only the webshop price list is generated.', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></p>
            <?php endif; ?>
            <template class="eggl-ph-dpl-stores__template"><?php self::render_store('__i__', $blank, $options); ?></template>
            <button type="button" class="button eggl-ph-dpl-stores__add"><?php esc_html_e('Add Physical Store', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></button>
            <p class="description"><?php esc_html_e('Save changes, then use Generate Now (or wait for the next scheduled run) to create the store price lists.', 'garanlabs-eu-guarantee-notice-durability-labels'); ?></p>
        </div>
        <script>
        (function() {
            var root = document.currentScript.previousElementSibling;
            var list = root.querySelector('.eggl-ph-dpl-stores__list');
            var syncScope = function(store) {
                var scope = store.querySelector('.eggl-ph-dpl-store__scope:checked') || {value: 'all'};
                // Greyed out only: a disabled select wouldn't submit, losing the saved selection when switching back.
                store.querySelector('.eggl-ph-dpl-store__filters').classList.toggle('is-disabled', scope.value === 'all');
            };
            root.addEventListener('change', function(e) {
                if (e.target.classList.contains('eggl-ph-dpl-store__scope')) syncScope(e.target.closest('.eggl-ph-dpl-store'));
            });
            root.addEventListener('click', function(e) {
                if (e.target.classList.contains('eggl-ph-dpl-store__remove')) {
                    e.target.closest('.eggl-ph-dpl-store').remove();
                } else if (e.target.classList.contains('eggl-ph-dpl-stores__add')) {
                    var index = parseInt(root.dataset.nextIndex, 10) || 0;
                    root.dataset.nextIndex = index + 1;
                    var html = root.querySelector('.eggl-ph-dpl-stores__template').innerHTML.split('__i__').join(String(index));
                    list.insertAdjacentHTML('beforeend', html);
                    var empty = root.querySelector('.eggl-ph-dpl-stores__empty');
                    if (empty) empty.remove();
                    var added = list.lastElementChild;
                    syncScope(added);
                    // WooCommerce's enhanced select only initialises selects present at load; re-run it for the new store.
                    if (window.jQuery) window.jQuery(document.body).trigger('wc-enhanced-select-init');
                    added.querySelector('input[type="text"]').focus();
                }
            });
            list.querySelectorAll('.eggl-ph-dpl-store').forEach(syncScope);
        })();
        </script>
<?php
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
                'name'  => 'info-stores',
                'type'  => 'info',
                'class' => 'info',
                'label' => __('Physical Stores', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'desc'  => __('Each physical store gets its own copy of the price list on every generation, named in the required format, e.g. prodavaonica_Ilica 150 Zagreb_P-01_104_01.10.2026_07:45.csv.', 'garanlabs-eu-guarantee-notice-durability-labels'),
            ],
            [
                'name'     => 'stores',
                'type'     => 'html',
                'class'    => 'eggl-ph-dpl-stores-row',
                'label'    => '',
                'callback' => [self::class, 'render_stores']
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
                'name'    => 'store_filename_pattern',
                'type'    => 'text',
                'label'   => __('Physical Store File Name Pattern', 'garanlabs-eu-guarantee-notice-durability-labels'),
                'default' => Helper::defaults('store_filename_pattern'),
                'desc'    => __('Placeholders: {outlet_type} {address} {premises_label} {store_number} {date} (dd.mm.yyyy) {time} (HH:MM) {sequence} {timestamp} {store_name}. Values are used exactly as entered. Leave empty for the automatic default.', 'garanlabs-eu-guarantee-notice-durability-labels')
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
