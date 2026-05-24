<?php

if (!defined('ABSPATH')) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
// This logger manages its own custom table and requires direct DB access
final class Clustova_AI_Writer_Logger {
	public static function log(string $level, string $message, array $context = []): void {
		global $wpdb;
		$table = $wpdb->prefix . 'clustova_aiw_logs';
		$level = sanitize_key($level);
		if ($level === '') {
			$level = 'info';
		}
		$message = wp_strip_all_tags($message);
		$context_json = null;
		if (!empty($context)) {
			$context_json = wp_json_encode($context);
		}

		$inserted = $wpdb->insert(
			$table,
			[
				'level' => $level,
				'message' => $message,
				'context' => $context_json,
			],
			['%s', '%s', '%s']
		);

		if ($inserted === false) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[Clustova AI Writer][' . $level . '] ' . $message );
		}
	}

	public static function recent(int $limit = 100): array {
		global $wpdb;
		$table = $wpdb->prefix . 'clustova_aiw_logs';
		$limit = max(1, min(200, $limit));
		return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit), ARRAY_A) ?: [];
	}

	public static function get_filtered(array $filters = [], int $limit = 100, int $page = 1): array {
		global $wpdb;
		$table = $wpdb->prefix . 'clustova_aiw_logs';
		$limit = max(1, min(10000, $limit));
		$page = max(1, $page);
		$offset = ($page - 1) * $limit;
		
		$where = [];
		$values = [];
		
		if (!empty($filters['level'])) {
			$where[] = 'level = %s';
			$values[] = sanitize_key($filters['level']);
		}
		
		if (!empty($filters['date_from'])) {
			$where[] = 'created_at >= %s';
			$values[] = sanitize_text_field($filters['date_from']) . ' 00:00:00';
		}
		
		if (!empty($filters['message'])) {
			$where[] = 'message LIKE %s';
			$values[] = '%' . sanitize_text_field($filters['message']) . '%';
		}
		
		$where_sql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
		$values[] = $limit;
		$values[] = $offset;
		
		$items = $wpdb->get_results($wpdb->prepare(
			"SELECT * FROM {$table} {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d",
			...$values
		), ARRAY_A) ?: [];
		
		foreach ($items as &$item) {
			$item['time'] = $item['created_at'];
		}
		
		return $items;
	}

	public static function clear(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'clustova_aiw_logs';
		$wpdb->query("TRUNCATE TABLE {$table}");
	}
}

