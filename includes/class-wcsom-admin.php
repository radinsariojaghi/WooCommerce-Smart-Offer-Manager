
<?php

if (!defined('ABSPATH')) {
    exit;
}

class WCSOM_Admin {

    public function init() {

        add_action('admin_menu', [$this, 'add_menu']);

        add_action(
            'admin_post_wcsom_save_campaign',
            [$this, 'save_campaign']
        );

        add_action(
            'admin_post_wcsom_delete_campaign',
            [$this, 'delete_campaign']
        );

        add_action(
            'admin_enqueue_scripts',
            [$this, 'enqueue_admin_styles']
        );
    }

    /**
     * Load admin CSS and JavaScript.
     */
    public function enqueue_admin_styles($hook) {

        if ($hook !== 'woocommerce_page_wcsom') {
            return;
        }

        wp_enqueue_style(
            'wcsom-admin',
            WCSOM_URL . 'assets/css/admin.css',
            [],
            WCSOM_VERSION
        );

        wp_enqueue_script(
            'wcsom-admin',
            WCSOM_URL . 'assets/js/admin.js',
            [],
            WCSOM_VERSION,
            true
        );
    }

    /**
     * Add WooCommerce submenu.
     */
    public function add_menu() {

        add_submenu_page(
            'woocommerce',
            'Smart Offers',
            'Smart Offers',
            'manage_woocommerce',
            'wcsom',
            [$this, 'render_page']
        );
    }

    /**
     * Convert comma-separated IDs into an array.
     */
    private function parse_ids($value) {

        $value = sanitize_text_field($value);

        $ids = explode(',', $value);

        $ids = array_map('absint', $ids);

        return array_values(
            array_unique(
                array_filter($ids)
            )
        );
    }

    /**
     * Save or update campaign.
     */
    public function save_campaign() {

        if (!current_user_can('manage_woocommerce')) {
            wp_die('You do not have permission to do this.');
        }

        check_admin_referer('wcsom_save_campaign');

        $campaign_id = sanitize_text_field(
            wp_unslash($_POST['campaign_id'] ?? '')
        );

        $name = sanitize_text_field(
            wp_unslash($_POST['campaign_name'] ?? '')
        );

        $discount_type = sanitize_key(
            wp_unslash($_POST['discount_type'] ?? '')
        );

        $amount = isset($_POST['amount'])
            ? wc_format_decimal(wp_unslash($_POST['amount']))
            : '';

        $target_type = sanitize_key(
            wp_unslash($_POST['target_type'] ?? '')
        );

        $start = sanitize_text_field(
            wp_unslash($_POST['start'] ?? '')
        );

        $end = sanitize_text_field(
            wp_unslash($_POST['end'] ?? '')
        );

        $raw_product_ids = sanitize_text_field(
            wp_unslash($_POST['product_ids'] ?? '')
        );

        $raw_category_ids = sanitize_text_field(
            wp_unslash($_POST['category_ids'] ?? '')
        );

        if ($name === '') {
            wp_die('Please enter a campaign name.');
        }

        if (!in_array($discount_type, ['percentage', 'fixed'], true)) {
            wp_die('Invalid discount type.');
        }

        if (!is_numeric($amount) || (float) $amount <= 0) {
            wp_die('Please enter a valid discount amount.');
        }

        if (
            $discount_type === 'percentage'
            && (float) $amount > 100
        ) {
            wp_die('Percentage discount cannot exceed 100%.');
        }

        if (!in_array($target_type, ['all', 'products', 'categories'], true)) {
            wp_die('Invalid campaign target.');
        }

        if (
            $target_type === 'products'
            && (
                trim($raw_product_ids) === ''
                || strtolower(trim($raw_product_ids)) === 'all'
            )
        ) {
            $target_type = 'all';
        }

        try {

            $timezone = wp_timezone();

            $start_date = DateTimeImmutable::createFromFormat(
                '!Y-m-d\TH:i',
                $start,
                $timezone
            );

            $end_date = DateTimeImmutable::createFromFormat(
                '!Y-m-d\TH:i',
                $end,
                $timezone
            );

            if (!$start_date || !$end_date) {
                wp_die('Please enter valid campaign dates.');
            }

            if ($end_date <= $start_date) {
                wp_die('The end date must be after the start date.');
            }

        } catch (Exception $e) {

            wp_die('Invalid campaign dates.');
        }

        $product_ids = $this->parse_ids($raw_product_ids);
        $category_ids = $this->parse_ids($raw_category_ids);

        if ($target_type === 'products' && empty($product_ids)) {
            wp_die('Please enter at least one product ID.');
        }

        if ($target_type === 'categories' && empty($category_ids)) {
            wp_die('Please enter at least one category ID.');
        }

        $data = [
            'name'          => $name,
            'discount_type' => $discount_type,
            'amount'        => (float) $amount,
            'target_type'   => $target_type,
            'product_ids'   => $product_ids,
            'category_ids'  => $category_ids,
            'start'         => $start_date->format('Y-m-d H:i:s'),
            'end'           => $end_date->format('Y-m-d H:i:s'),
        ];

        /*
         * Update existing campaign.
         */
        if ($campaign_id !== '') {

            $campaigns = WCSOM_Campaign::get_all();
            $found = false;

            foreach ($campaigns as $index => $campaign) {

                if (($campaign['id'] ?? '') === $campaign_id) {

                    $data['id'] = $campaign_id;

                    $campaigns[$index] = $data;

                    $found = true;

                    break;
                }
            }

            if (!$found) {
                wp_die('Campaign not found.');
            }

            update_option(
                WCSOM_Campaign::OPTION_NAME,
                array_values($campaigns)
            );

            wp_safe_redirect(
                admin_url('admin.php?page=wcsom&updated=1')
            );

            exit;
        }

        /*
         * Create new campaign.
         */
        WCSOM_Campaign::create($data);

        wp_safe_redirect(
            admin_url('admin.php?page=wcsom&saved=1')
        );

        exit;
    }

    /**
     * Delete campaign.
     */
    public function delete_campaign() {

        if (!current_user_can('manage_woocommerce')) {
            wp_die('You do not have permission to do this.');
        }

        check_admin_referer('wcsom_delete_campaign');

        $campaign_id = sanitize_text_field(
            wp_unslash($_GET['id'] ?? '')
        );

        if ($campaign_id === '') {
            wp_die('Invalid campaign ID.');
        }

        WCSOM_Campaign::delete($campaign_id);

        wp_safe_redirect(
            admin_url('admin.php?page=wcsom&deleted=1')
        );

        exit;
    }

    /**
     * Convert stored date to datetime-local format.
     */
    private function datetime_local_value($date) {

        if (empty($date)) {
            return '';
        }

        $timestamp = strtotime($date);

        if (!$timestamp) {
            return '';
        }

        return wp_date(
            'Y-m-d\TH:i',
            $timestamp,
            wp_timezone()
        );
    }

    /**
     * Render admin page.
     */
    public function render_page() {

        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        $campaigns = WCSOM_Campaign::get_all();

        $editing_campaign = false;

        if (isset($_GET['edit'])) {

            $edit_id = sanitize_text_field(
                wp_unslash($_GET['edit'])
            );

            $editing_campaign = WCSOM_Campaign::get($edit_id);

            if (!$editing_campaign) {
                echo '<div class="notice notice-error"><p>Campaign not found.</p></div>';
            }
        }

        $form_name = $editing_campaign['name'] ?? '';
        $form_discount_type = $editing_campaign['discount_type'] ?? 'percentage';
        $form_amount = $editing_campaign['amount'] ?? '';
        $form_target_type = $editing_campaign['target_type'] ?? 'all';

        $form_product_ids = isset($editing_campaign['product_ids'])
            ? implode(', ', $editing_campaign['product_ids'])
            : '';

        $form_category_ids = isset($editing_campaign['category_ids'])
            ? implode(', ', $editing_campaign['category_ids'])
            : '';

        $form_start = $this->datetime_local_value(
            $editing_campaign['start'] ?? ''
        );

        $form_end = $this->datetime_local_value(
            $editing_campaign['end'] ?? ''
        );

        ?>

        <div class="wrap wcsom-wrap wcsom-admin">

            <div class="wcsom-header">

                <img
                    src="<?php echo esc_url(WCSOM_URL . 'assets/images/wcsom-logo.png'); ?>"
                    alt="Radsar WCSOM"
                    class="wcsom-logo"
                >

                <div class="wcsom-header-content">

                    <h1>Smart Offer Manager</h1>

                    <p class="wcsom-subtitle">
                        Create and manage your store discount campaigns.
                    </p>

                    <span class="wcsom-brand">
                        Powered by Radsar
                    </span>

                </div>

            </div>

            <?php if (isset($_GET['saved'])) : ?>
                <div class="notice notice-success is-dismissible">
                    <p>Campaign created successfully.</p>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['updated'])) : ?>
                <div class="notice notice-success is-dismissible">
                    <p>Campaign updated successfully.</p>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['deleted'])) : ?>
                <div class="notice notice-success is-dismissible">
                    <p>Campaign deleted successfully.</p>
                </div>
            <?php endif; ?>

            <div class="wcsom-card">

                <h2>
                    <?php
                    echo $editing_campaign
                        ? 'Edit Campaign'
                        : 'Create New Campaign';
                    ?>
                </h2>

                <form
                    method="post"
                    action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                >

                    <input
                        type="hidden"
                        name="action"
                        value="wcsom_save_campaign"
                    >

                    <input
                        type="hidden"
                        name="campaign_id"
                        value="<?php echo esc_attr($editing_campaign['id'] ?? ''); ?>"
                    >

                    <?php wp_nonce_field('wcsom_save_campaign'); ?>

                    <table class="form-table">

                        <tr>
                            <th>
                                <label for="campaign_name">
                                    Campaign Name
                                </label>
                            </th>

                            <td>
                                <input
                                    type="text"
                                    id="campaign_name"
                                    name="campaign_name"
                                    class="regular-text"
                                    value="<?php echo esc_attr($form_name); ?>"
                                    required
                                >
                            </td>
                        </tr>

                        <tr>
                            <th>
                                <label for="discount_type">
                                    Discount Type
                                </label>
                            </th>

                            <td>
                                <select
                                    name="discount_type"
                                    id="discount_type"
                                >
                                    <option
                                        value="percentage"
                                        <?php selected($form_discount_type, 'percentage'); ?>
                                    >
                                        Percentage
                                    </option>

                                    <option
                                        value="fixed"
                                        <?php selected($form_discount_type, 'fixed'); ?>
                                    >
                                        Fixed Amount
                                    </option>
                                </select>
                            </td>
                        </tr>

                        <tr>
                            <th>
                                <label for="amount">
                                    Discount Amount
                                </label>
                            </th>

                            <td>
                                <input
                                    type="number"
                                    id="amount"
                                    name="amount"
                                    min="0.01"
                                    step="0.01"
                                    value="<?php echo esc_attr($form_amount); ?>"
                                    required
                                >
                            </td>
                        </tr>

                        <tr>
                            <th>
                                <label for="target_type">
                                    Apply To
                                </label>
                            </th>

                            <td>
                                <select
                                    name="target_type"
                                    id="target_type"
                                >
                                    <option
                                        value="all"
                                        <?php selected($form_target_type, 'all'); ?>
                                    >
                                        All Products
                                    </option>

                                    <option
                                        value="products"
                                        <?php selected($form_target_type, 'products'); ?>
                                    >
                                        Selected Products
                                    </option>

                                    <option
                                        value="categories"
                                        <?php selected($form_target_type, 'categories'); ?>
                                    >
                                        Selected Categories
                                    </option>
                                </select>
                            </td>
                        </tr>

                        <tr>
                            <th>
                                <label for="product_ids">
                                    Product IDs
                                </label>
                            </th>

                            <td>
                                <input
                                    type="text"
                                    id="product_ids"
                                    name="product_ids"
                                    class="regular-text"
                                    placeholder="12, 15, 20 or all"
                                    value="<?php echo esc_attr($form_product_ids); ?>"
                                >

                                <p class="description">
                                    Leave empty or type "all" to include every product.
                                    Otherwise enter product IDs separated by commas.
                                </p>
                            </td>
                        </tr>

                        <tr>
                            <th>
                                <label for="category_ids">
                                    Category IDs
                                </label>
                            </th>

                            <td>
                                <input
                                    type="text"
                                    id="category_ids"
                                    name="category_ids"
                                    class="regular-text"
                                    placeholder="3, 5, 8"
                                    value="<?php echo esc_attr($form_category_ids); ?>"
                                >

                                <p class="description">
                                    Enter category IDs separated by commas.
                                </p>
                            </td>
                        </tr>

                        <tr>
                            <th>
                                <label for="start">
                                    Start Date
                                </label>
                            </th>

                            <td>
                                <input
                                    type="datetime-local"
                                    id="start"
                                    name="start"
                                    value="<?php echo esc_attr($form_start); ?>"
                                    required
                                >
                            </td>
                        </tr>

                        <tr>
                            <th>
                                <label for="end">
                                    End Date
                                </label>
                            </th>

                            <td>
                                <input
                                    type="datetime-local"
                                    id="end"
                                    name="end"
                                    value="<?php echo esc_attr($form_end); ?>"
                                    required
                                >
                            </td>
                        </tr>

                    </table>

                    <?php
                    submit_button(
                        $editing_campaign
                            ? 'Update Campaign'
                            : 'Create Campaign'
                    );
                    ?>

                    <?php if ($editing_campaign) : ?>

                        <a
                            href="<?php echo esc_url(admin_url('admin.php?page=wcsom')); ?>"
                            class="button"
                        >
                            Cancel
                        </a>

                    <?php endif; ?>

                </form>

            </div>

            <div class="wcsom-card">

                <h2>Campaigns</h2>

                <?php if (empty($campaigns)) : ?>

                    <div class="wcsom-empty">
                        <p>No campaigns have been created yet.</p>
                    </div>

                <?php else : ?>

                    <table class="widefat striped wcsom-table">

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
                                        <strong>
                                            <?php echo esc_html($campaign['name']); ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?php
                                        echo esc_html(
                                            $campaign['amount'] .
                                            (
                                                $campaign['discount_type'] === 'percentage'
                                                    ? '%'
                                                    : ' ' . get_woocommerce_currency_symbol()
                                            )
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

                                        <?php if (WCSOM_Campaign::is_active($campaign)) : ?>

                                            <span class="wcsom-status wcsom-status-active">
                                                Active
                                            </span>

                                        <?php else : ?>

                                            <span class="wcsom-status wcsom-status-inactive">
                                                Inactive
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <?php
                                        $edit_url = add_query_arg(
                                            [
                                                'page' => 'wcsom',
                                                'edit' => $campaign['id'],
                                            ],
                                            admin_url('admin.php')
                                        );

                                        $delete_url = wp_nonce_url(
                                            admin_url(
                                                'admin-post.php?action=wcsom_delete_campaign&id=' .
                                                rawurlencode($campaign['id'])
                                            ),
                                            'wcsom_delete_campaign'
                                        );
                                        ?>

                                        <a
                                            href="<?php echo esc_url($edit_url); ?>"
                                            class="button button-small"
                                        >
                                            Edit
                                        </a>

                                        <a
                                            class="wcsom-delete-link"
                                            href="<?php echo esc_url($delete_url); ?>"
                                            onclick="return confirm('Are you sure you want to delete this campaign?');"
                                        >
                                            Delete
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                <?php endif; ?>

            </div>

        </div>

        <?php
    }
}
