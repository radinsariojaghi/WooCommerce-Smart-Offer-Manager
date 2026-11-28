
<?php

if (!defined('ABSPATH')) {
    exit;
}

class WCSOM_Discounts {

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
     * Get the active campaign for a product.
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
     * Check whether a campaign applies to a product.
     */
    private function matches_product($campaign, $product) {

        $target_type = $campaign['target_type'] ?? 'all';

        $product_id = $product->get_id();

        $parent_id = $product->get_parent_id();

        /*
         * Apply to all products.
         */
        if ($target_type === 'all') {
            return true;
        }

        /*
         * Apply to selected products.
         */
        if ($target_type === 'products') {

            $product_ids = array_map(
                'absint',
                $campaign['product_ids'] ?? []
            );

            if (empty($product_ids)) {
                return true;
            }

            return in_array($product_id, $product_ids, true)
                || (
                    $parent_id > 0
                    && in_array($parent_id, $product_ids, true)
                );
        }

        /*
         * Apply to selected categories.
         */
        if ($target_type === 'categories') {

            $category_ids = array_map(
                'absint',
                $campaign['category_ids'] ?? []
            );

            if (empty($category_ids)) {
                return false;
            }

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
     * Calculate discounted price.
     */
    private function calculate_price($regular_price, $campaign) {

        $regular_price = (float) $regular_price;

        $amount = (float) $campaign['amount'];

        if ($regular_price <= 0) {
            return $regular_price;
        }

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
     * Apply campaign discount to sale price.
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
     * Mark product as on sale.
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
