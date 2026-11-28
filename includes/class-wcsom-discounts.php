<?php

if (!defined('ABSPATH')) {
    exit;
}

class WCSOM_Discounts {

    /**
     * Register WooCommerce price filters.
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
     * Find the first active campaign for a product.
     */
    private function get_campaign($product) {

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
     * Check whether a campaign applies to a product.
     */
    private function matches_product($campaign, $product) {

        $target = $campaign['target_type'] ?? 'all';

        if ($target === 'all') {
            return true;
        }

        $product_id = $product->get_id();
        $parent_id = $product->get_parent_id();

        if ($target === 'products') {

            $ids = array_map(
                'absint',
                $campaign['product_ids'] ?? []
            );

            return in_array($product_id, $ids, true)
                || in_array($parent_id, $ids, true);
        }

        if ($target === 'categories') {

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

        $amount = (float) $campaign['amount'];

        if ($campaign['discount_type'] === 'percentage') {

            $discount = $regular_price * ($amount / 100);

        } else {

            $discount = $amount;

        }

        $new_price = max(0, $regular_price - $discount);

        return wc_format_decimal($new_price);
    }

    /**
     * Apply the campaign discount.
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
            (float) $regular_price,
            $campaign
        );
    }

    /**
     * Check whether the product is on sale.
     */
    public function is_on_sale($is_on_sale, $product) {

        if (!$product instanceof WC_Product) {
            return $is_on_sale;
        }

        return $this->get_campaign($product) ? true : $is_on_sale;
    }

}
