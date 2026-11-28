
<?php

if (!defined('ABSPATH')) {
    exit;
}

class WCSOM_Campaign {

    const OPTION_NAME = 'wcsom_campaigns';

    /**
     * Get all campaigns.
     */
    public static function get_all() {

        $campaigns = get_option(self::OPTION_NAME, []);

        return is_array($campaigns) ? $campaigns : [];
    }

    /**
     * Get a campaign by ID.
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
     * Create a new campaign.
     */
    public static function create($data) {

        $campaigns = self::get_all();

        $campaign = [
            'id'            => wp_generate_uuid4(),
            'name'          => sanitize_text_field($data['name']),
            'discount_type' => sanitize_key($data['discount_type']),
            'amount'        => (float) $data['amount'],
            'target_type'   => sanitize_key($data['target_type']),
            'product_ids'   => array_map(
                'absint',
                $data['product_ids'] ?? []
            ),
            'category_ids'  => array_map(
                'absint',
                $data['category_ids'] ?? []
            ),
            'start'         => sanitize_text_field($data['start']),
            'end'           => sanitize_text_field($data['end']),
        ];

        $campaigns[] = $campaign;

        update_option(self::OPTION_NAME, $campaigns);

        return $campaign['id'];
    }

    /**
     * Delete a campaign.
     */
    public static function delete($campaign_id) {

        $campaigns = self::get_all();

        $campaigns = array_filter(
            $campaigns,
            function ($campaign) use ($campaign_id) {

                return ($campaign['id'] ?? '') !== $campaign_id;
            }
        );

        update_option(
            self::OPTION_NAME,
            array_values($campaigns)
        );

        return true;
    }

    /**
     * Check whether a campaign is active.
     */
    public static function is_active($campaign) {

        try {

            $timezone = wp_timezone();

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
}
