<?php

if (!defined('ABSPATH')) {
	exit;
}

final class Clustova_AI_Writer_Rewrite_Manager
{
	private Clustova_AI_Writer_Settings $settings;
	private Clustova_AI_Writer_Clustova_API $api;
	private Clustova_AI_Writer_HTML_Formatter $html_formatter;

	public function __construct(Clustova_AI_Writer_Settings $settings)
	{
		$this->settings = $settings;
		$this->api = new Clustova_AI_Writer_Clustova_API($settings);
		$this->html_formatter = new Clustova_AI_Writer_HTML_Formatter();

		add_filter('post_row_actions', [$this, 'add_row_action'], 20, 2);
		add_filter('bulk_actions-edit-post', [$this, 'register_bulk_action']);
		add_filter('bulk_actions-edit-product', [$this, 'register_bulk_action']);
		add_filter('handle_bulk_actions-edit-post', [$this, 'handle_bulk_action'], 10, 3);
		add_filter('handle_bulk_actions-edit-product', [$this, 'handle_bulk_action'], 10, 3);
		add_action('clustova_aiw_process_rewrite_queue', [$this, 'process_scheduled_queue']);
	}

	public function table_name(): string
	{
		global $wpdb;
		return $wpdb->prefix . 'clustova_aiw_rewrite_queue';
	}

	public function add_row_action(array $actions, WP_Post $post): array
	{
		if (!in_array($post->post_type, ['post', 'product'], true)) {
			return $actions;
		}
		if ($post->post_type === 'product' && !class_exists('WooCommerce')) {
			return $actions;
		}
		if (!current_user_can('edit_post', $post->ID)) {
			return $actions;
		}

		$type = $post->post_type === 'product' ? 'product' : 'post';
		$actions['clustova_rewrite'] = sprintf(
			'<a href="#" class="clustova-aiw-rewrite-link" data-clustova-rewrite-id="%1$d" data-clustova-rewrite-type="%2$s">%3$s</a>',
			(int) $post->ID,
			esc_attr($type),
			esc_html__('Rewrite with Clustova', 'clustova-ai-writer')
		);

		return $actions;
	}

	public function register_bulk_action(array $actions): array
	{
		$actions['clustova_aiw_rewrite'] = __('Rewrite selected with Clustova', 'clustova-ai-writer');
		return $actions;
	}

	public function handle_bulk_action(string $redirect_to, string $action, array $post_ids): string
	{
		if ($action !== 'clustova_aiw_rewrite') {
			return $redirect_to;
		}

		$queued = 0;
		foreach ($post_ids as $post_id) {
			$post_id = (int) $post_id;
			if (!$this->can_rewrite($post_id)) {
				continue;
			}
			$type = get_post_type($post_id) === 'product' ? 'product' : 'post';
			$result = $this->queue_item($post_id, $type, $this->default_options());
			if (!empty($result['ok'])) {
				$queued++;
			}
		}
		if ($queued > 0) {
			$this->schedule_queue_processing();
		}

		return add_query_arg([
			'page' => 'clustova-rewrite-queue',
			'clustova_queued' => $queued,
			'clustova_rewrite_notice_nonce' => wp_create_nonce('clustova_aiw_rewrite_notice'),
		], admin_url('admin.php'));
	}

	public function default_options(): array
	{
		$settings = $this->settings->get_all();
		return [
			'mode' => 'improve',
			'tone' => sanitize_key((string) ($settings['defaults']['tone'] ?? 'professional')),
			'word_count' => 800,
			'language' => sanitize_key((string) ($settings['defaults']['language'] ?? 'en')),
			'update_title' => false,
			'update_excerpt' => true,
			'update_seo_meta' => true,
		];
	}

	public function rewrite_now(int $object_id, string $object_type, array $options, bool $require_capability = true): array
	{
		if ($require_capability && !$this->can_rewrite($object_id)) {
			return ['ok' => false, 'error' => __('You are not allowed to rewrite this item.', 'clustova-ai-writer')];
		}

		$object_type = $object_type === 'product' ? 'product' : 'post';
		if (!$require_capability && !$this->can_process_queued_rewrite($object_id, $object_type)) {
			return ['ok' => false, 'error' => __('Queued rewrite item is no longer available.', 'clustova-ai-writer')];
		}
		$options = $this->sanitize_options($options);
		$payload = $object_type === 'product'
			? $this->build_product_payload($object_id, $options)
			: $this->build_post_payload($object_id, $options);

		if (empty($payload['ok'])) {
			return $payload;
		}

		$result = $object_type === 'product'
			? $this->api->rewrite_product($payload['payload'])
			: $this->api->rewrite_post($payload['payload']);

		if (empty($result['ok'])) {
			return ['ok' => false, 'error' => $result['error'] ?? __('Rewrite failed.', 'clustova-ai-writer')];
		}

		$updated = $this->apply_rewrite($object_id, $object_type, $result['data'], $options);
		if (empty($updated['ok'])) {
			return $updated;
		}

		return [
			'ok' => true,
			'post_id' => $object_id,
			'edit_url' => get_edit_post_link($object_id, 'raw'),
			'clustova_job_id' => sanitize_text_field((string) ($result['data']['job_id'] ?? '')),
			'word_count' => (int) ($result['data']['word_count'] ?? 0),
			'model_used' => sanitize_text_field((string) ($result['data']['model_used'] ?? '')),
		];
	}

	public function queue_item(int $object_id, string $object_type, array $options): array
	{
		if (!$this->can_rewrite($object_id)) {
			return ['ok' => false, 'error' => __('You are not allowed to queue this item.', 'clustova-ai-writer')];
		}

		global $wpdb;
		$table = $this->table_name();
		$options = $this->sanitize_options($options);
		$title = get_the_title($object_id);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->insert($table, [
			'object_id' => $object_id,
			'object_type' => $object_type === 'product' ? 'product' : 'post',
			'object_title' => sanitize_text_field($title),
			'rewrite_mode' => $options['mode'],
			'tone' => $options['tone'],
			'target_word_count' => (int) $options['word_count'],
			'update_title' => !empty($options['update_title']) ? 1 : 0,
			'update_excerpt' => !empty($options['update_excerpt']) ? 1 : 0,
			'update_seo_meta' => !empty($options['update_seo_meta']) ? 1 : 0,
			'status' => 'pending',
			'created_at' => current_time('mysql'),
			'updated_at' => current_time('mysql'),
		], ['%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s']);

		if (!$inserted) {
			return ['ok' => false, 'error' => __('Failed to queue rewrite item.', 'clustova-ai-writer')];
		}

		return ['ok' => true, 'queue_id' => (int) $wpdb->insert_id];
	}

	public function schedule_queue_processing(): bool
	{
		if ($this->count_pending_queue_items() < 1) {
			return false;
		}
		if (!wp_next_scheduled('clustova_aiw_process_rewrite_queue')) {
			wp_schedule_single_event(time() + 1, 'clustova_aiw_process_rewrite_queue');
		}
		if (function_exists('spawn_cron')) {
			spawn_cron(time());
		}

		return true;
	}

	public function process_scheduled_queue(): void
	{
		$this->process_queue(3);
		if ($this->count_pending_queue_items() > 0) {
			$this->schedule_queue_processing();
		}
	}

	public function count_pending_queue_items(): int
	{
		global $wpdb;
		$table = $this->table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE status = %s", $table, 'pending'));
	}

	public function process_queue(int $limit = 3): array
	{
		global $wpdb;
		$table = $this->table_name();
		$limit = max(1, min(10, $limit));
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$items = $wpdb->get_results($wpdb->prepare("SELECT id FROM %i WHERE status = %s ORDER BY id ASC LIMIT %d", $table, 'pending', $limit), ARRAY_A);
		$processed = 0;
		$failed = 0;

		foreach ($items as $item) {
			$result = $this->process_queue_item((int) $item['id']);
			if (!empty($result['ok'])) {
				$processed++;
			} else {
				$failed++;
			}
		}

		return ['ok' => true, 'processed' => $processed, 'failed' => $failed];
	}

	public function process_queue_item(int $id): array
	{
		global $wpdb;
		$table = $this->table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$item = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $table, $id), ARRAY_A);
		if (!is_array($item)) {
			return ['ok' => false, 'error' => __('Rewrite queue item not found.', 'clustova-ai-writer')];
		}
		if (!in_array((string) $item['status'], ['pending', 'failed'], true)) {
			return ['ok' => false, 'error' => __('Rewrite queue item is not ready to process.', 'clustova-ai-writer')];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update($table, [
			'status' => 'processing',
			'error_message' => null,
			'updated_at' => current_time('mysql'),
		], ['id' => $id], ['%s', '%s', '%s'], ['%d']);

		$options = [
			'mode' => (string) $item['rewrite_mode'],
			'tone' => (string) $item['tone'],
			'word_count' => (int) $item['target_word_count'],
			'update_title' => (bool) $item['update_title'],
			'update_excerpt' => (bool) $item['update_excerpt'],
			'update_seo_meta' => (bool) $item['update_seo_meta'],
		];
		$result = $this->rewrite_now((int) $item['object_id'], (string) $item['object_type'], $options, false);
		if (!empty($result['ok'])) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update($table, [
				'status' => 'completed',
				'clustova_job_id' => sanitize_text_field((string) ($result['clustova_job_id'] ?? '')),
				'error_message' => null,
				'result_summary' => wp_json_encode($result),
				'updated_at' => current_time('mysql'),
			], ['id' => $id], ['%s', '%s', '%s', '%s', '%s'], ['%d']);
			$result['queue_id'] = $id;
			return $result;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update($table, [
			'status' => 'failed',
			'error_message' => sanitize_text_field((string) ($result['error'] ?? 'Rewrite failed.')),
			'updated_at' => current_time('mysql'),
		], ['id' => $id], ['%s', '%s', '%s'], ['%d']);
		$result['queue_id'] = $id;
		return $result;
	}

	public function list_queue(int $limit = 50, array $filters = [], int $offset = 0): array
	{
		global $wpdb;
		$table = $this->table_name();
		$limit = max(1, min(100, $limit));
		$offset = max(0, $offset);
		$filter_sql = $this->build_queue_filter_sql($filters);
		$args = array_merge([$table], $filter_sql['args'], [$limit, $offset]);
		// Safe: build_queue_filter_sql() returns only hard-coded SQL fragments and prepared placeholder values.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQL.NotPrepared
		$items = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE " . $filter_sql['where'] . " ORDER BY id DESC LIMIT %d OFFSET %d", ...$args), ARRAY_A);
		foreach ($items as &$clustova_aiw_queue_item) {
			$clustova_aiw_queue_item['edit_url'] = get_edit_post_link((int) $clustova_aiw_queue_item['object_id'], 'raw');
		}
		unset($clustova_aiw_queue_item);
		return is_array($items) ? $items : [];
	}

	public function count_queue(array $filters = []): int
	{
		global $wpdb;
		$table = $this->table_name();
		$filter_sql = $this->build_queue_filter_sql($filters);
		$args = array_merge([$table], $filter_sql['args']);
		// Safe: build_queue_filter_sql() returns only hard-coded SQL fragments and prepared placeholder values.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE " . $filter_sql['where'], ...$args));
	}

	private function build_queue_filter_sql(array $filters): array
	{
		global $wpdb;
		$where = ['1=1'];
		$args = [];
		$allowed_statuses = ['pending', 'processing', 'completed', 'failed', 'cancelled'];
		$status = sanitize_key((string) ($filters['status'] ?? ''));
		if ($status !== '' && in_array($status, $allowed_statuses, true)) {
			$where[] = 'status = %s';
			$args[] = $status;
		}
		$search = sanitize_text_field((string) ($filters['search'] ?? ''));
		if ($search !== '') {
			$where[] = 'object_title LIKE %s';
			$args[] = '%' . $wpdb->esc_like($search) . '%';
		}
		$date = sanitize_text_field((string) ($filters['date'] ?? ''));
		if ($date !== '') {
			$timestamp = strtotime($date);
			if ($timestamp) {
				$where[] = 'DATE(created_at) = %s';
				$args[] = gmdate('Y-m-d', $timestamp);
			}
		}

		return [
			'where' => implode(' AND ', $where),
			'args' => $args,
		];
	}

	public function delete_queue_item(int $id): array
	{
		global $wpdb;
		$table = $this->table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete($table, ['id' => $id], ['%d']);
		return ['ok' => (bool) $deleted];
	}

	private function can_rewrite(int $object_id): bool
	{
		$type = get_post_type($object_id);
		if (!in_array($type, ['post', 'product'], true)) {
			return false;
		}
		if ($type === 'product' && !class_exists('WooCommerce')) {
			return false;
		}
		return current_user_can('edit_post', $object_id);
	}

	private function can_process_queued_rewrite(int $object_id, string $object_type): bool
	{
		$type = get_post_type($object_id);
		if ($object_type === 'product') {
			return $type === 'product' && class_exists('WooCommerce');
		}

		return $type === 'post';
	}

	private function sanitize_options(array $options): array
	{
		$defaults = $this->default_options();
		$options = array_merge($defaults, $options);
		$allowed_modes = ['improve', 'seo_optimize', 'expand', 'shorten', 'humanize', 'make_more_professional', 'make_more_friendly'];
		$allowed_tones = ['professional', 'casual', 'friendly', 'authoritative'];
		$mode = sanitize_key((string) $options['mode']);
		$tone = sanitize_key((string) $options['tone']);
		return [
			'mode' => in_array($mode, $allowed_modes, true) ? $mode : 'improve',
			'tone' => in_array($tone, $allowed_tones, true) ? $tone : 'professional',
			'word_count' => max(50, min(3000, (int) $options['word_count'])),
			'language' => sanitize_key((string) ($options['language'] ?? $defaults['language'])),
			'update_title' => (bool) $options['update_title'],
			'update_excerpt' => (bool) $options['update_excerpt'],
			'update_seo_meta' => (bool) $options['update_seo_meta'],
			'model_id' => sanitize_text_field((string) ($options['model_id'] ?? '')),
		];
	}

	private function sanitize_string_list($value): array
	{
		if (is_wp_error($value) || !is_array($value)) {
			return [];
		}

		$items = [];
		foreach ($value as $item) {
			if (!is_scalar($item)) {
				continue;
			}
			$item = sanitize_text_field((string) $item);
			if ($item !== '') {
				$items[] = $item;
			}
		}

		return $items;
	}

	private function sanitize_string_map(array $value): array
	{
		$items = [];
		foreach ($value as $key => $item) {
			if (is_array($item)) {
				$item = implode(', ', $this->sanitize_string_list($item));
			}
			if (!is_scalar($item)) {
				continue;
			}
			$key = sanitize_text_field((string) $key);
			$item = sanitize_text_field((string) $item);
			if ($key !== '' && $item !== '') {
				$items[$key] = $item;
			}
		}

		return $items;
	}

	private function get_term_names(int $object_id, string $taxonomy): array
	{
		return $this->sanitize_string_list(wp_get_post_terms($object_id, $taxonomy, ['fields' => 'names']));
	}

	private function extract_wrapped_rewrite_field(string $content, string $field): string
	{
		$fields = $this->extract_wrapped_rewrite_fields($content);
		if (isset($fields[$field]) && is_scalar($fields[$field])) {
			return (string) $fields[$field];
		}

		return $content;
	}

	private function extract_wrapped_rewrite_fields(string $content): array
	{
		$trimmed = trim($content);
		if ($trimmed === '' || strpos($trimmed, '{"') !== 0) {
			return [];
		}

		$decoded = json_decode($trimmed, true);
		if (is_array($decoded)) {
			return $decoded;
		}

		$fields = [];
		foreach ($this->rewrite_response_fields() as $field) {
			$pattern = '/"' . preg_quote($field, '/') . '"\s*:\s*"((?:\\\\.|[^"\\\\])*)"/';
			if (!preg_match($pattern, $trimmed, $matches)) {
				continue;
			}

			$value = json_decode('"' . $matches[1] . '"');
			if (is_string($value)) {
				$fields[$field] = $value;
			} else {
				$fields[$field] = trim(str_replace(['\"', '\n'], ['"', "\n"], (string) $matches[1]));
			}
		}

		return $fields;
	}

	private function rewrite_response_fields(): array
	{
		return [
			'long_description_html',
			'short_description_html',
			'content_html',
			'content',
			'description',
			'excerpt',
			'short_description',
			'title',
			'seo_title',
			'meta_description',
			'focus_keyword',
			'tags',
			'job_id',
			'word_count',
			'model_used',
		];
	}

	private function normalize_wrapped_rewrite_data(array $data): array
	{
		foreach ($this->rewrite_response_fields() as $source_field) {
			if (empty($data[$source_field]) || !is_scalar($data[$source_field])) {
				continue;
			}

			$wrapped = $this->extract_wrapped_rewrite_fields((string) $data[$source_field]);
			foreach ($wrapped as $field => $value) {
				if (!in_array($field, $this->rewrite_response_fields(), true) || !is_scalar($value)) {
					continue;
				}
				$data[$field] = $value;
			}
		}

		foreach ($this->rewrite_response_fields() as $field) {
			if (isset($data[$field]) && is_scalar($data[$field])) {
				$data[$field] = $this->clean_rewrite_field_value((string) $data[$field], $field);
			}
		}

		return $data;
	}

	private function clean_rewrite_field_value(string $value, string $field): string
	{
		$value = trim($this->strip_markdown_code_fence($value));
		if ($value === '') {
			return '';
		}

		$wrapped = $this->extract_wrapped_rewrite_fields($value);
		if (isset($wrapped[$field]) && is_scalar($wrapped[$field])) {
			$value = trim((string) $wrapped[$field]);
		}

		$value = $this->remove_json_field_artifacts($value, $field);
		if (in_array($field, ['long_description_html', 'short_description_html', 'content_html', 'content', 'description', 'excerpt', 'short_description'], true)) {
			$value = $this->convert_simple_markdown_to_html($value);
		}

		return trim($value);
	}

	private function strip_markdown_code_fence(string $value): string
	{
		$value = trim($value);
		if (preg_match('/^```(?:json|html)?\s*(.*?)\s*```$/is', $value, $matches)) {
			return (string) $matches[1];
		}

		return $value;
	}

	private function remove_json_field_artifacts(string $value, string $field): string
	{
		$value = trim($value);
		$had_wrapped_prefix = (bool) preg_match('/^\{\s*"' . preg_quote($field, '/') . '"\s*:\s*"/s', $value);
		$fields = array_values(array_diff($this->rewrite_response_fields(), [$field]));
		$field_pattern = implode('|', array_map(static function (string $item): string {
			return preg_quote($item, '/');
		}, $fields));

		if ($field_pattern !== '') {
			$patterns = [
				'/\s*,\s*"(?:' . $field_pattern . ')"\s*:/s',
				'/\s+"(?:' . $field_pattern . ')"\s*:/s',
				'/\s*,?\s*"?meta_description"?\s*\{?\s*"long_description_html"\s*:/is',
			];

			foreach ($patterns as $pattern) {
				if (preg_match($pattern, $value, $matches, PREG_OFFSET_CAPTURE)) {
					$value = substr($value, 0, (int) $matches[0][1]);
				}
			}
		}

		if ($had_wrapped_prefix) {
			$value = preg_replace('/^\{\s*"' . preg_quote($field, '/') . '"\s*:\s*"/s', '', $value);
			$value = preg_replace('/"\s*,?\s*\}?\s*$/s', '', (string) $value);
		}

		return trim((string) $value);
	}

	private function convert_simple_markdown_to_html(string $value): string
	{
		$value = (string) preg_replace('/\*\*([^*\r\n][^*\r\n]*?)\*\*/', '<strong>$1</strong>', $value);
		$value = (string) preg_replace('/(?<!\*)\*([^*\r\n][^*\r\n]*?)\*(?!\*)/', '<em>$1</em>', $value);

		return $value;
	}

	private function rewrite_content_fields(string $object_type): array
	{
		return $object_type === 'product'
			? ['long_description_html', 'content_html', 'content', 'description']
			: ['content_html', 'long_description_html', 'content', 'description'];
	}

	private function rewrite_excerpt_fields(string $object_type): array
	{
		return $object_type === 'product'
			? ['short_description_html', 'excerpt', 'short_description']
			: ['excerpt', 'short_description_html', 'short_description'];
	}

	private function resolve_rewrite_field(array $data, array $fields): string
	{
		foreach ($fields as $field) {
			if (!isset($data[$field]) || !is_scalar($data[$field])) {
				continue;
			}

			$value = (string) $data[$field];
			$wrapped = $this->extract_wrapped_rewrite_fields($value);
			foreach ($fields as $wrapped_field) {
				if (isset($wrapped[$wrapped_field]) && is_scalar($wrapped[$wrapped_field]) && trim((string) $wrapped[$wrapped_field]) !== '') {
					return $this->clean_rewrite_field_value((string) $wrapped[$wrapped_field], $wrapped_field);
				}
			}

			if (trim($value) !== '') {
				return $this->clean_rewrite_field_value($this->extract_wrapped_rewrite_field($value, $field), $field);
			}
		}

		foreach ($data as $value) {
			if (!is_scalar($value)) {
				continue;
			}

			$wrapped = $this->extract_wrapped_rewrite_fields((string) $value);
			foreach ($fields as $wrapped_field) {
				if (isset($wrapped[$wrapped_field]) && is_scalar($wrapped[$wrapped_field]) && trim((string) $wrapped[$wrapped_field]) !== '') {
					return $this->clean_rewrite_field_value((string) $wrapped[$wrapped_field], $wrapped_field);
				}
			}
		}

		return '';
	}

	private function build_product_payload(int $product_id, array $options): array
	{
		$post = get_post($product_id);
		if (!$post || $post->post_type !== 'product') {
			return ['ok' => false, 'error' => __('Product not found.', 'clustova-ai-writer')];
		}

		$attributes = [];
		if (function_exists('wc_get_product')) {
			$product = wc_get_product($product_id);
			if ($product) {
				foreach ($product->get_attributes() as $attribute) {
					if (!is_object($attribute)) {
						continue;
					}
					$name = wc_attribute_label($attribute->get_name());
					$value = $attribute->is_taxonomy()
						? implode(', ', wc_get_product_terms($product_id, $attribute->get_name(), ['fields' => 'names']))
						: implode(', ', $attribute->get_options());
					if ($name !== '' && $value !== '') {
						$attributes[$name] = $value;
					}
				}
			}
		}

		return [
			'ok' => true,
			'payload' => [
				'product' => [
					'id' => $product_id,
					'name' => get_the_title($product_id),
					'long_description' => $post->post_content,
					'short_description' => $post->post_excerpt,
					'sku' => (string) get_post_meta($product_id, '_sku', true),
					'categories' => $this->get_term_names($product_id, 'product_cat'),
					'tags' => $this->get_term_names($product_id, 'product_tag'),
					'attributes' => $this->sanitize_string_map($attributes),
					'focus_keyword' => $this->get_focus_keyword($product_id),
				],
				'rewrite_options' => $options,
			],
		];
	}

	private function build_post_payload(int $post_id, array $options): array
	{
		$post = get_post($post_id);
		if (!$post || $post->post_type !== 'post') {
			return ['ok' => false, 'error' => __('Post not found.', 'clustova-ai-writer')];
		}

		return [
			'ok' => true,
			'payload' => [
				'post' => [
					'id' => $post_id,
					'title' => get_the_title($post_id),
					'content' => $post->post_content,
					'excerpt' => $post->post_excerpt,
					'categories' => $this->get_term_names($post_id, 'category'),
					'tags' => $this->get_term_names($post_id, 'post_tag'),
					'focus_keyword' => $this->get_focus_keyword($post_id),
				],
				'rewrite_options' => $options,
			],
		];
	}

	private function apply_rewrite(int $object_id, string $object_type, array $data, array $options): array
	{
		$post = get_post($object_id);
		if (!$post) {
			return ['ok' => false, 'error' => __('Post not found.', 'clustova-ai-writer')];
		}

		$data = $this->normalize_wrapped_rewrite_data($data);
		$this->store_backup($object_id, $object_type, $post);
		$new_content = $this->resolve_rewrite_field($data, $this->rewrite_content_fields($object_type));
		$new_content = $this->html_formatter->sanitize_html($new_content);
		if (trim(wp_strip_all_tags($new_content)) === '') {
			return ['ok' => false, 'error' => __('Clustova returned empty rewritten content.', 'clustova-ai-writer')];
		}
		$postarr = [
			'ID' => $object_id,
			'post_content' => $new_content,
		];
		if (!empty($options['update_excerpt'])) {
			$postarr['post_excerpt'] = $this->html_formatter->sanitize_html($this->resolve_rewrite_field($data, $this->rewrite_excerpt_fields($object_type)));
		}
		if ($object_type === 'post' && !empty($options['update_title']) && !empty($data['title'])) {
			$postarr['post_title'] = sanitize_text_field((string) $data['title']);
		}

		$updated = wp_update_post(wp_slash($postarr), true);
		if (is_wp_error($updated)) {
			return ['ok' => false, 'error' => $updated->get_error_message()];
		}

		if (!empty($options['update_seo_meta'])) {
			$this->apply_seo_metadata($object_id, $data, $object_type);
		}

		update_post_meta($object_id, '_clustova_aiw_rewrite_date', current_time('mysql'));
		update_post_meta($object_id, '_clustova_aiw_rewrite_type', $object_type);

		return ['ok' => true];
	}

	private function store_backup(int $object_id, string $object_type, WP_Post $post): void
	{
		update_post_meta($object_id, '_clustova_aiw_previous_content', wp_slash($post->post_content));
		update_post_meta($object_id, '_clustova_aiw_previous_excerpt', wp_slash($post->post_excerpt));
		update_post_meta($object_id, '_clustova_aiw_previous_title', sanitize_text_field($post->post_title));
		update_post_meta($object_id, '_clustova_aiw_previous_type', sanitize_key($object_type));
	}

	private function get_focus_keyword(int $post_id): string
	{
		$rank_math = (string) get_post_meta($post_id, 'rank_math_focus_keyword', true);
		if ($rank_math !== '') {
			return $rank_math;
		}
		return (string) get_post_meta($post_id, '_yoast_wpseo_focuskw', true);
	}

	private function apply_seo_metadata(int $post_id, array $data, string $object_type): void
	{
		$focus = sanitize_text_field($this->clean_rewrite_field_value((string) ($data['focus_keyword'] ?? ''), 'focus_keyword'));
		$title = sanitize_text_field($this->clean_rewrite_field_value((string) ($data['seo_title'] ?? ''), 'seo_title'));
		$desc = sanitize_text_field($this->clean_rewrite_field_value((string) ($data['meta_description'] ?? ''), 'meta_description'));
		if ($focus !== '') {
			update_post_meta($post_id, 'rank_math_focus_keyword', $focus);
			update_post_meta($post_id, '_yoast_wpseo_focuskw', $focus);
		}
		if ($title !== '') {
			update_post_meta($post_id, 'rank_math_title', $title);
			update_post_meta($post_id, '_yoast_wpseo_title', $title);
		}
		if ($desc !== '') {
			update_post_meta($post_id, 'rank_math_description', $desc);
			update_post_meta($post_id, '_yoast_wpseo_metadesc', $desc);
		}

		$schema = wp_json_encode([
			'@context' => 'https://schema.org',
			'@type' => $object_type === 'product' ? 'Product' : 'Article',
			'name' => get_the_title($post_id),
			'description' => $desc !== '' ? $desc : get_the_title($post_id),
		]);
		if ($schema) {
			update_post_meta($post_id, '_clustova_schema', wp_slash($schema));
		}
	}
}
