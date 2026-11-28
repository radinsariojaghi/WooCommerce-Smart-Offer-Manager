
<?php

if (!defined('ABSPATH')) {
    exit;
}

class WCSOM_Discounts {

    public function init() {

        add_filter(
            'woocommerce_product_get_price',
            [$this, 'apply_product_price'],
            100,
            2
        );

        add_filter(
            'woocommerce_product_variation_get_price',
            [$this, 'apply_product_price'],
            100,
            2
        );

        add_filter(
            'woocommerce_product_is_on_sale',
            [$this, 'is_on_sale'],
            100,
            2
        );

        add_action(
            'woocommerce_before_calculate_totals',
            [$this, 'apply_cart_discounts'],
            100
        );
    }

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
                    $parent_id > 0 &&
                    in_array($parent_id, $product_ids, true)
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

            return has_term(
                $category_ids,
                'product_cat',
                $parent_id ?: $product_id
            );
        }

        return false;
    }

    private function calculate_price($price, $campaign) {

        $price = (float) $price;
        $amount = (float) $campaign['amount'];

        if ($price <= 0 || $amount <= 0) {
            return $price;
        }

        if ($campaign['discount_type'] === 'percentage') {

            $amount = min(100, $amount);

            $discount = $price * ($amount / 100);

        } else {

            $discount = $amount;
        }

        return (float) wc_format_decimal(
            max(0, $price - $discount),
            wc_get_price_decimals()
        );
    }

    private function get_discounted_price($product) {

        $campaign = $this->get_campaign($product);

        if (!$campaign) {
            return false;
        }

        $price = $product->get_regular_price('edit');

        if ($price === '') {
            $price = $product->get_price('edit');
        }

        if ($price === '') {
            return false;
        }

        return $this->calculate_price($price, $campaign);
    }

    public function apply_product_price($price, $product) {

        $discounted_price = $this->get_discounted_price($product);

        if ($discounted_price === false) {
            return $price;
        }

        return (string) $discounted_price;
    }

    public function is_on_sale($is_on_sale, $product) {

        return $this->get_campaign($product)
            ? true
            : $is_on_sale;
    }

    public function apply_cart_discounts($cart) {

        if (is_admin() && !defined('DOING_AJAX')) {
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

            $discounted_price = $this->get_discounted_price($product);

            if ($discounted_price === false) {
                continue;
            }

            $product->set_price($discounted_price);
        }
    }
}
