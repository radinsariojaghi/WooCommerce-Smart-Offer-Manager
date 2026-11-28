<?php

if (!defined('ABSPATH')) {
    exit;
}

class WCSOM_Discounts {

    /**
     * Register discount filters.
     */
    public function init() {

        add_filter(
            'woocommerce_product_get_sale_price',
            [$this, 'apply_discount'],
            20,
            2
        );

        add_filter(
            'woocommerce_product_variation_get_sale_price',
            [$this, 'apply_discount'],
            20,
            2
        );

        add_filter(
            'woocommerce_product_is_on_sale',
            [$this, 'is_on_sale'],
            20,
            2
        );

    }

    /**
     * Find the first matching campaign.
     */
    private function get_campaign($product) {

        if (!$product instanceof WC_Product) {
            return false;
        }

        $campaigns = WCSOM_Campaign::get_all();

        foreach ($campaigns as $campaign) {

            if (!WCSOM_Campaign::is_active($campaign)) {
                continue;
            }

            if ($this->matches_product($campaign, $product)) {
                return $campaign;
            }

        }

        return false;
    }

    /**
     * Check whether campaign applies to product.
     */
    private function matches_product($campaign, $product) {

        $target_type = $campaign['target_type'] ?? 'all';

        $product_id = $product->get_id();
        $parent_id = $product->get_parent_id();

        if ($target_type === 'all') {
            return true;
        }

        if ($target_type === 'products') {

            $product_ids = array_map(
                'absint',
                $campaign['product_ids'] ?? []
            );

            return in_array($product_id, $product_ids, true)
                || in_array($parent_id, $product_ids, true);
        }

        if ($target_type === 'categories') {

            $category_ids = array_map(
                'absint',
                $campaign['category_ids'] ?? []
            );

            $check_id = $parent_id ?: $product_id;

            return has_term(
                $category_ids,
                'product_cat',
                $check_id
            );
        }

        return false;
    }

    /**
     * Calculate the discounted price.
     */
    private function calculate_price($regular_price, $campaign) {

        $regular_price = (float) $regular_price;
        $amount = (float) $campaign['amount'];

        if ($campaign['discount_type'] === 'percentage') {

            $discount = $regular_price * ($amount / 100);

        } else {

            $discount = $amount;

        }

        $discounted_price = max(
            0,
            $regular_price - $discount
        );

        return wc_format_decimal(
            $discounted_price,
            wc_get_price_decimals()
        );
    }

    /**
     * Apply discount to sale price.
     */
    public function apply_discount($sale_price, $product) {

        if (!$product instanceof WC_Product) {
            return $sale_price;
        }

        $campaign = $this->get_campaign($product);

        if (!$campaign) {
            return $sale_price;
        }

        $regular_price = $product->get_regular_price('edit');

        if ($regular_price === '') {
            return $sale_price;
        }

        return $this->calculate_price(
            $regular_price,
            $campaign
        );
    }

    /**
     * Check whether product is on sale.
     */
    public function is_on_sale($is_on_sale, $product) {

        if (!$product instanceof WC_Product) {
            return $is_on_sale;
        }

        if ($this->get_campaign($product)) {
            return true;
        }

        return $is_on_sale;
    }

}
