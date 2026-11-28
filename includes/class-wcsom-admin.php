<?php

if (!defined('ABSPATH')) {
    exit;
}

class WCSOM_Admin {

    public function init() {

        add_action('admin_menu', [$this, 'add_menu']);

    }

    /**
     * Add Smart Offers to WooCommerce menu.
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
     * Display the admin page.
     */
    public function render_page() {

        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        ?>

        <div class="wrap">

            <h1>Smart Offers</h1>

            <p>
                Create and manage your discount campaigns.
            </p>

            <div class="card">

                <h2>Create New Campaign</h2>

                <form method="post"
                      action="<?php echo esc_url(admin_url('admin-post.php')); ?>">

                    <input type="hidden"
                           name="action"
                           value="wcsom_save_campaign">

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
                                <select name="discount_type"
                                        id="discount_type">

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
                            <th>
                                <label for="discount_amount">
                                    Discount Amount
                                </label>
                            </th>

                            <td>
                                <input
                                    type="number"
                                    id="discount_amount"
                                    name="amount"
                                    min="0.01"
                                    step="0.01"
                                    required
                                >
                            </td>
                        </tr>

                        <tr>
                            <th>
                                Campaign Start
                            </th>

                            <td>
                                <input
                                    type="datetime-local"
                                    name="start"
                                    required
                                >
                            </td>
                        </tr>

                        <tr>
                            <th>
                                Campaign End
                            </th>

                            <td>
                                <input
                                    type="datetime-local"
                                    name="end"
                                    required
                                >
                            </td>
                        </tr>

                    </table>

                    <?php submit_button('Create Campaign'); ?>

                </form>

            </div>

        </div>

        <?php
    }

}
