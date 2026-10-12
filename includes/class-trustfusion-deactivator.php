<?php
/**
 * TrustFusion - Deactivator Class
 *
 * Handles plugin deactivation:
 * - Clears scheduled cron jobs.
 *
 * @package TrustFusion
 */

if (!defined('ABSPATH')) {
    exit; // Prevent direct access.
}

class TrustFusion_Free_Deactivator
{

    /**
     * Runs on plugin deactivation.
     *
     * @return void
     */
    public static function deactivate()
    {
        // Clear the scheduled cron event.
        $timestamp = wp_next_scheduled('trustfusion_cron_sync');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'trustfusion_cron_sync');
        }
    }
}
