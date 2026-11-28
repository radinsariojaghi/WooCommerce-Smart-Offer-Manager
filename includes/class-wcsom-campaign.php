<?php

if (!defined('ABSPATH')) {
    exit;
}

class WCSOM_Campaign {

    const OPTION_NAME = 'wcsom_campaigns';

    /**
     * Get all saved campaigns.
     */
    public static function get_all() {

        $campaigns = get_option(self::OPTION_NAME, []);

        return is_array($campaigns) ? $campaigns : [];
    }

    /**
     * Find a campaign by ID.
     */
    public static function get($campaign_id) {

        foreach (self::get_all() as $campaign) {

            if (($campaign['id'] ?? '') === $campaign_id) {
                return $campaign;
            }

        }

        return false;
    }

    /**
     * Save a new campaign.
     */
    public static function create($data) {

        $campaigns = self::get_all();

        $campaign = [
            'id'            => wp_generate_uuid4(),
            'name'          => sanitize_text_field($data['name']),
            'discount_type' => sanitize_key($data['discount_type']),
            'amount'        => (float) $data['amount'],
            'target_type'   => sanitize_key($data['target_type']),
            'product_ids'   => array_map('absint', $data['product_ids'] ?? []),
            'category_ids'  => array_map('absint', $data
