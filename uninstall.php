<?php

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
// Uninstall routine must drop plugin tables directly
if (!defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

global $wpdb;

$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}clustova_aiw_bulk_queue");
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}clustova_aiw_batch_jobs");
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}clustova_aiw_logs");
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}clustova_aiw_humanizer_batch_jobs");

delete_option('clustova_aiw_settings');
delete_option('clustova_aiw_version');
delete_option('clustova_aiw_batch_jobs');
delete_option('clustova_aiw_queue_updated_at');
delete_option('clustova_aiw_site_api_keys');
delete_option('clustova_aiw_usage_log');
