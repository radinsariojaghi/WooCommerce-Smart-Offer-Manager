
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

        add_action(
            'woocommerce_before_calculate_totals',
            [$this, 'apply_cart_discounts'],
            20
        );
    }

    /**
     * Get the active campaign for a product.
     */
    private function get_campaign($product) {

        if (!$product instanceof WC_Product) {
            return false;
        }

        foreach (WCSOM_Campaign::get_all() as $campaign) {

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
     * Check campaign target.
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

            if (empty($product_ids)) {
                return true;
            }

            return in_array($product_id, $product_ids, true)
                || (
                    $parent_id > 0
                    && in_array($parent_id, $product_ids, true)
                );
        }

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
     * Calculate campaign price.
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

        return (float) wc_format_decimal(
            max(0, $regular_price - $discount),
            wc_get_price_decimals()
        );
    }

    /**
     * Get campaign price for a product.
     */
    private function get_discounted_price($product) {

        $campaign = $this->get_campaign($product);

        if (!$campaign) {
            return false;
        }

        $regular_price = $product->get_regular_price('edit');

        if ($regular_price === '') {
            $regular_price = $product->get_price('edit');
        }

        if ($regular_price === '') {
            return false;
        }

        return $this->calculate_price(
            $regular_price,
            $campaign
        );
    }

    /**
     * Apply discount to displayed sale price.
     */
    public function apply_discount($sale_price, $product) {

        $discounted_price = $this->get_discounted_price($product);

        if ($discounted_price === false) {
            return $sale_price;
        }

        return $discounted_price;
    }

    /**
     * Mark product as on sale.
     */
    public function is_on_sale($is_on_sale, $product) {

        if ($this->get_campaign($product)) {
            return true;
        }

        return $is_on_sale;
    }

    /**
     * Apply discounts to cart items.
     */
    public function apply_cart_discounts($cart) {

        if (
            is_admin()
            && !defined('DOING_AJAX')
        ) {
            return;
        }

        if (!$cart instanceof WC_Cart || $cart->is_empty()) {
            return;
        }

        foreach ($cart->get_cart() as $cart_item) {

            if (empty($cart_item['data'])) {
                continue;
            }

            $product = $cart_item['data'];

            if (!$product instanceof WC_Product) {
                continue;
            }

            $original_price = $product->get_regular_price('edit');

            if ($original_price === '') {
                $original_price = $product->get_price('edit');
            }

            if ($original_price === '') {
                continue;
            }

            $discounted_price = $this->get_discounted_price($product);

            if ($discounted_price === false) {
                continue;
            }

            $product->set_price($discounted_price);
        }
    }
}
