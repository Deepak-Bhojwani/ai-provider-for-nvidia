<?php

/**
 * Uninstall handler for AI Provider for NVIDIA.
 *
 * The plugin stores no options, tables, or cron events. It persists a per-user
 * meta flag recording dismissal of the "PHP AI Client is missing" admin notice,
 * and short-lived transients caching the API-key check (dbaipfn_key_*). Both
 * are removed here.
 *
 * @package WordPress\NvidiaAiProvider
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Remove the dismissal flag for all users. Keep this key in sync with
// DISMISS_NOTICE_META in ai-provider-for-nvidia.php.
delete_metadata('user', 0, 'dbaipfn_notice_dismissed', '', true);

// Remove cached API-key check results. Keep this prefix in sync with
// NvidiaProviderAvailability::CACHE_PREFIX.
global $wpdb;
$dbaipfn_like = $wpdb->esc_like('_transient_dbaipfn_key_') . '%';
$dbaipfn_names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $dbaipfn_like)
);
foreach ($dbaipfn_names as $dbaipfn_name) {
    delete_transient(substr($dbaipfn_name, strlen('_transient_')));
}
