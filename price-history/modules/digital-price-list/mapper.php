<?php

namespace EGGL\PriceHistory\Modules\DigitalPriceList;

use EGGL\PriceHistory\Modules\AnchorPrice\Helper as AnchorPrice;
use EGGL\PriceHistory\Modules\AnchorPrice\Resolver as AnchorResolver;

if (!defined('ABSPATH')) {
    exit;
}

/** Turns a purchasable WC_Product into the public row shape; shared by the CSV generator and REST endpoint (spec §29). Read-only. */
class Product_Mapper
{
    const COLUMNS = ['product_name', 'product_code', 'brand', 'unit', 'unit_price', 'retail_price', 'special_sale', 'special_sale_name', 'anchor_price', 'barcode', 'availability'];

    /** Simple products and individual variations only; variable parents are never exported as a row (spec §14). */
    public static function is_exportable(\WC_Product $product)
    {
        if (!$product->is_type(['simple', 'variation'])) {
            return false;
        }
        if (!in_array($product->get_status(), ['publish'], true)) {
            return false;
        }
        return (bool) apply_filters('eggl_ph_dpl_include_product', true, $product);
    }

    public static function name(\WC_Product $product)
    {
        $name = $product->is_type('variation') ? $product->get_name() : $product->get_title();
        $name = wp_strip_all_tags(html_entity_decode((string) $name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return (string) apply_filters('eggl_ph_dpl_product_name', $name, $product);
    }

    public static function product_code(\WC_Product $product)
    {
        return (string) apply_filters('eggl_ph_dpl_product_code', $product->get_sku('edit'), $product);
    }

    public static function brand(\WC_Product $product)
    {
        $brand = '';
        if (taxonomy_exists('product_brand')) {
            $id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
            $terms = get_the_terms($id, 'product_brand');
            if ($terms && !is_wp_error($terms)) {
                $brand = implode(' | ', wp_list_pluck($terms, 'name'));
            }
        }
        return (string) apply_filters('eggl_ph_dpl_brand', $brand, $product);
    }

    /** No reliable WooCommerce unit-of-measure source; empty unless a filter supplies one (spec §8). */
    public static function unit(\WC_Product $product)
    {
        return (string) apply_filters('eggl_ph_dpl_unit', '', $product);
    }

    public static function unit_price(\WC_Product $product)
    {
        return (string) apply_filters('eggl_ph_dpl_unit_price', '', $product);
    }

    public static function retail_price(\WC_Product $product)
    {
        $price = $product->get_price('edit');
        return (string) apply_filters('eggl_ph_dpl_retail_price', $price === '' ? '' : wc_format_decimal($price, wc_get_price_decimals()), $product);
    }

    public static function special_sale(\WC_Product $product)
    {
        return (string) apply_filters('eggl_ph_dpl_special_sale', $product->is_on_sale('edit') ? 'yes' : 'no', $product);
    }

    public static function special_sale_name(\WC_Product $product)
    {
        $name = $product->is_on_sale('edit') ? __('sale', 'garanlabs-eu-guarantee-notice-durability-labels') : '';
        return (string) apply_filters('eggl_ph_dpl_special_sale_name', $name, $product);
    }

    public static function anchor_price(\WC_Product $product)
    {
        $price = AnchorPrice::get_price($product) ?? (AnchorResolver::resolve($product)['price'] ?? null);
        return (string) apply_filters('eggl_ph_dpl_anchor_price', $price ?? '', $product);
    }

    public static function barcode(\WC_Product $product)
    {
        $barcode = method_exists($product, 'get_global_unique_id') ? $product->get_global_unique_id('edit') : '';
        return (string) apply_filters('eggl_ph_dpl_barcode', $barcode, $product);
    }

    public static function availability(\WC_Product $product)
    {
        $available = $product->is_purchasable() && $product->is_in_stock();
        return (string) apply_filters('eggl_ph_dpl_availability', $available ? 'available' : 'unavailable', $product);
    }

    public static function map(\WC_Product $product)
    {
        $row = [
            'product_name'      => self::name($product),
            'product_code'      => self::product_code($product),
            'brand'             => self::brand($product),
            'unit'              => self::unit($product),
            'unit_price'        => self::unit_price($product),
            'retail_price'      => self::retail_price($product),
            'special_sale'      => self::special_sale($product),
            'special_sale_name' => self::special_sale_name($product),
            'anchor_price'      => self::anchor_price($product),
            'barcode'           => self::barcode($product),
            'availability'      => self::availability($product),
        ];

        return apply_filters('eggl_ph_dpl_row', $row, $product);
    }
}
