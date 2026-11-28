<?php
/**
 * Plugin Name: WooCommerce Smart Offer Manager
 * Description: Create and manage discount campaigns in WooCommerce.
 * Version: 1.0.0
 * Author: Radsar
 * Text Domain: wcsom
 * Requires Plugins: woocommerce
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WCSOM_Plugin')) {

    class WCSOM_Plugin {

        const OPTION_NAME = 'wcsom_campaigns';

        public function __construct() {

            add_action('admin_menu', [$this, 'add_admin_menu']);

            add_action('admin_post_wcsom_save_campaign', [$this, 'save_campaign']);

            add_action('admin_post_wcsom_delete_campaign', [$this, 'delete_campaign']);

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
                [$this, 'check_sale_status'],
                20,
                2
            );
        }

        /**
         * Add plugin page to WooCommerce menu.
         */
        public function add_admin_menu() {

            add_submenu_page(
                'woocommerce',
                'Smart Offers',
                'Smart Offers',
                'manage_woocommerce',
                'wcsom',
                [$this, 'admin_page']
            );
        }

        /**
         * Get saved campaigns.
         */
        private function get_campaigns() {

            $campaigns = get_option(self::OPTION_NAME, []);

            return is_array($campaigns) ? $campaigns : [];
        }

        /**
         * Check whether a campaign is currently active.
         */
        private function is_campaign_active($campaign) {

            $timezone = wp_timezone();

            try {

                $now = new DateTimeImmutable('now', $timezone);

                $start = new DateTimeImmutable(
                    $campaign['start'],
                    $timezone
                );

                $end = new DateTimeImmutable(
                    $campaign['end'],
                    $timezone
                );

                return $now >= $start && $now <= $end;

            } catch (Exception $e) {

                return false;
            }
        }

        /**
         * Check whether a campaign applies to a product.
         */
        private function campaign_matches_product($campaign, $product) {

            if (!$this->is_campaign_active($campaign)) {
                return false;
            }

            $type = $campaign['target_type'] ?? 'all';

            $product_id = $product->get_id();

            $parent_id = $product->get_parent_id();

            if ($type === 'all') {
                return true;
            }

            if ($type === 'products') {

                $ids = array_map(
                    'absint',
                    $campaign['product_ids'] ?? []
                );

                return in_array($product_id, $ids, true)
                    || in_array($parent_id, $ids, true);
            }

            if ($type === 'categories') {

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
         * Find the first matching campaign.
         */
        private function get_product_campaign($product) {

            foreach ($this->get_campaigns() as $campaign) {

                if ($this->campaign_matches_product($campaign, $product)) {
                    return $campaign;
                }
            }

            return false;
        }

        /**
         * Calculate discounted price.
         */
        private function calculate_discount($price, $campaign) {

            $amount = (float) $campaign['amount'];

            if ($campaign['discount_type'] === 'percentage') {

                $discount = $price * ($amount / 100);

            } else {

                $discount = $amount;
            }

            $new_price = max(0, $price - $discount);

            return wc_format_decimal($new_price);
        }

        /**
         * Apply campaign discount.
         */
        public function apply_discount($sale_price, $product) {

            if (!$product instanceof WC_Product) {
                return $sale_price;
            }

            $campaign = $this->get_product_campaign($product);

            if (!$campaign) {
                return $sale_price;
            }

            $regular_price = $product->get_regular_price('edit');

            if ($regular_price === '') {
                return $sale_price;
            }

            return $this->calculate_discount(
                (float) $regular_price,
                $campaign
            );
        }

        /**
         * Check whether product is on sale.
         */
        public function check_sale_status($is_on_sale, $product) {

            if (!$product instanceof WC_Product) {
                return $is_on_sale;
            }

            if ($this->get_product_campaign($product)) {
                return true;
            }

            return $is_on_sale;
        }

        /**
         * Save a new campaign.
         */
        public function save_campaign() {

            if (!current_user_can('manage_woocommerce')) {
                wp_die('You do not have permission to do this.');
            }

            check_admin_referer('wcsom_save_campaign');

            $name = sanitize_text_field(
                wp_unslash($_POST['campaign_name'] ?? '')
            );

            $discount_type = sanitize_key(
                $_POST['discount_type'] ?? ''
            );

            $amount = wc_format_decimal(
                wp_unslash($_POST['amount'] ?? 0)
            );

            $target_type = sanitize_key(
                $_POST['target_type'] ?? ''
            );

            $start = sanitize_text_field(
                wp_unslash($_POST['start'] ?? '')
            );

            $end = sanitize_text_field(
                wp_unslash($_POST['end'] ?? '')
            );

            if (
                !$name ||
                !in_array($discount_type, ['percentage', 'fixed'], true) ||
                !in_array($target_type, ['all', 'products', 'categories'], true) ||
                !is_numeric($amount) ||
                (float) $amount <= 0 ||
                ($discount_type === 'percentage' && (float) $amount > 100)
            ) {
                wp_die('Please check your campaign details.');
            }

            try {

                $timezone = wp_timezone();

                $start_date = new DateTimeImmutable($start, $timezone);
                $end_date = new DateTimeImmutable($end, $timezone);

                if ($end_date <= $start_date) {
                    wp_die('The end date must be after the start date.');
                }

            } catch (Exception $e) {

                wp_die('Please enter valid campaign dates.');
            }

            $campaigns = $this->get_campaigns();

            $campaigns[] = [
                'id' => wp_generate_uuid4(),
                'name' => $name,
                'discount_type' => $discount_type,
                'amount' => (float) $amount,
                'target_type' => $target_type,
                'product_ids' => array_map(
                    'absint',
                    (array) ($_POST['product_ids'] ?? [])
                ),
                'category_ids' => array_map(
                    'absint',
                    (array) ($_POST['category_ids'] ?? [])
                ),
                'start' => $start_date->format('Y-m-d H:i:s'),
                'end' => $end_date->format('Y-m-d H:i:s'),
            ];

            update_option(self::OPTION_NAME, $campaigns);

            wp_safe_redirect(
                admin_url('admin.php?page=wcsom&saved=1')
            );

            exit;
        }

        /**
         * Delete a campaign.
         */
        public function delete_campaign() {

            if (!current_user_can('manage_woocommerce')) {
                wp_die('You do not have permission to do this.');
            }

            check_admin_referer('wcsom_delete_campaign');

            $id = sanitize_text_field(
                wp_unslash($_GET['id'] ?? '')
            );

            $campaigns = $this->get_campaigns();

            $campaigns = array_filter(
                $campaigns,
                function ($campaign) use ($id) {
                    return ($campaign['id'] ?? '') !== $id;
                }
            );

            update_option(
                self::OPTION_NAME,
                array_values($campaigns)
            );

            wp_safe_redirect(
                admin_url('admin.php?page=wcsom&deleted=1')
            );

            exit;
        }

        /**
         * Display admin page.
         */
        public function admin_page() {

            if (!current_user_can('manage_woocommerce')) {
                return;
            }

            $campaigns = $this->get_campaigns();

            ?>

            <div class="wrap">

                <h1>WooCommerce Smart Offer Manager</h1>

                <?php if (isset($_GET['saved'])) : ?>
                    <div class="notice notice-success">
                        <p>Campaign saved successfully.</p>
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['deleted'])) : ?>
                    <div class="notice notice-success">
                        <p>Campaign deleted successfully.</p>
                    </div>
                <?php endif; ?>

                <h2>Create New Campaign</h2>

                <form method="post"
                      action="<?php echo esc_url(admin_url('admin-post.php')); ?>">

                    <input type="hidden" name="action"
                           value="wcsom_save_campaign">

                    <?php wp_nonce_field('wcsom_save_campaign'); ?>

                    <table class="form-table">

                        <tr>
                            <th>Campaign Name</th>
                            <td>
                                <input type="text"
                                       name="campaign_name"
                                       class="regular-text"
                                       required>
                            </td>
                        </tr>

                        <tr>
                            <th>Discount Type</th>
                            <td>
                                <select name="discount_type">
                                    <option value="percentage">
                                        Percentage
                                    </option>

                                    <option value="fixed">
                                        Fixed Amount
                                    </option>
                                </select>
                            </td>
                        </tr>

                        <tr>
                            <th>Discount Amount</th>
                            <td>
                                <input type="number"
                                       name="amount"
                                       min="0.01"
                                       step="0.01"
                                       required>
                            </td>
                        </tr>

                        <tr>
                            <th>Apply To</th>
                            <td>
                                <select name="target_type">
                                    <option value="all">
                                        All Products
                                    </option>

                                    <option value="products">
                                        Selected Products
                                    </option>

                                    <option value="categories">
                                        Selected Categories
                                    </option>
                                </select>

                                <p class="description">
                                    For selected products or categories,
                                    enter their IDs below.
                                </p>
                            </td>
                        </tr>

                        <tr>
                            <th>Product IDs</th>
                            <td>
                                <input type="text"
                                       name="product_ids[]"
                                       class="regular-text"
                                       placeholder="Example: 12, 15, 20">

                                <p class="description">
                                    Separate product IDs with commas.
                                </p>
                            </td>
                        </tr>

                        <tr>
                            <th>Category IDs</th>
                            <td>
                                <input type="text"
                                       name="category_ids[]"
                                       class="regular-text"
                                       placeholder="Example: 3, 5, 8">

                                <p class="description">
                                    Separate category IDs with commas.
                                </p>
                            </td>
                        </tr>

                        <tr>
                            <th>Start Date</th>
                            <td>
                                <input type="datetime-local"
                                       name="start"
                                       required>
                            </td>
                        </tr>

                        <tr>
                            <th>End Date</th>
                            <td>
                                <input type="datetime-local"
                                       name="end"
                                       required>
                            </td>
                        </tr>

                    </table>

                    <?php submit_button('Create Campaign'); ?>

                </form>

                <hr>

                <h2>Campaigns</h2>

                <?php if (empty($campaigns)) : ?>

                    <p>No campaigns have been created yet.</p>

                <?php else : ?>

                    <table class="widefat striped">

                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Discount</th>
                                <th>Start</th>
                                <th>End</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($campaigns as $campaign) : ?>

                                <tr>

                                    <td>
                                        <?php echo esc_html($campaign['name']); ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo esc_html(
                                            $campaign['amount'] .
                                            ($campaign['discount_type'] === 'percentage'
                                                ? '%'
                                                : ' ' . get_woocommerce_currency_symbol())
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php echo esc_html($campaign['start']); ?>
                                    </td>

                                    <td>
                                        <?php echo esc_html($campaign['end']); ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo $this->is_campaign_active($campaign)
                                            ? 'Active'
                                            : 'Inactive';
                                        ?>
                                    </td>

                                    <td>
                                        <a href="<?php
                                            echo esc_url(
                                                wp_nonce_url(
                                                    admin_url(
                                                        'admin-post.php?action=wcsom_delete_campaign&id=' .
                                                        rawurlencode($campaign['id'])
                                                    ),
                                                    'wcsom_delete_campaign'
                                                )
                                            );
                                        ?>"
                                        onclick="return confirm('Delete this campaign?');">
                                            Delete
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                <?php endif; ?>

            </div>

            <?php
        }
    }
}

/**
 * Start the plugin.
 */
add_action('plugins_loaded', function () {

    if (class_exists('WooCommerce')) {

        new WCSOM_Plugin();

    }

});
