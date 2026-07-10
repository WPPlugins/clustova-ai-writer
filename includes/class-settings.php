<?php

if (!defined('ABSPATH')) {
	exit;
}

final class Clustova_AI_Writer_Settings
{
	private string $option_name = 'clustova_aiw_settings';
	private string $default_api_url = 'https://api.clustova.com/api/v1';

	public function defaults(): array
	{
		return [
			'api' => [
				'url' => $this->default_api_url,
				'key' => '',
			],
			'defaults' => [
				'content_type' => 'blog_post',
				'word_count' => 2000,
				'category_id' => 0,
				'post_status' => 'draft',
				'scheduled_date' => '',
				'country' => 'us',
				'language' => 'en',
				'model_id' => '',
				'tone' => 'professional',
				'business_name' => '',
				'blog_info' => '',
				'include_faq' => true,
			],

			'bulk' => [
				'auto_process' => false,
				'cron_type' => 'wp_cron',
				'cron_interval' => '10min',
				'posts_per_run' => 3,
				'email_notify' => false,
				'email_to' => get_option('admin_email'),
			],
			'tracking' => [
				'enabled' => true,
			],
		];
	}

	public function ensure_defaults(): void
	{
		$current = get_option($this->option_name, null);
		if (!is_array($current)) {
			update_option($this->option_name, $this->defaults());
			return;
		}
		update_option($this->option_name, $this->sanitize($this->merge_defaults($current)));
	}

	public function get_all(): array
	{
		$current = get_option($this->option_name, []);
		if (!is_array($current)) {
			$current = [];
		}
		return $this->merge_defaults($current);
	}

	public function update(array $updates): array
	{
		$current = $this->get_all();
		$merged = array_replace_recursive($current, $updates);
		$sanitized = $this->sanitize($merged);
		update_option($this->option_name, $sanitized);
		return $sanitized;
	}

	public function get_api_url(): string
	{
		$all = $this->get_all();
		return $this->normalize_api_url((string) ($all['api']['url'] ?? ''));
	}

	public function get_api_key(): string
	{
		$all = $this->get_all();
		return (string) ($all['api']['key'] ?? '');
	}

	public function has_api_key(): bool
	{
		return trim($this->get_api_key()) !== '';
	}

	public function has_key(string $provider): bool
	{
		return $this->has_api_key();
	}

	public function get_key(string $provider): string
	{
		return $this->get_api_key();
	}

	public function get_batch_poll_interval_slug(): string
	{
		$all = $this->get_all();
		$slug = (string) ($all['bulk']['batch_poll_interval'] ?? '1min');
		$allowed = ['1min', '5min', '10min'];
		return in_array($slug, $allowed, true) ? $slug : '1min';
	}

	public function is_claude_batch_enabled(): bool
	{
		return false;
	}

	public function is_openai_batch_enabled(): bool
	{
		return false;
	}

	public function is_grok_batch_enabled(): bool
	{
		return false;
	}

	public function is_gemini_batch_enabled(): bool
	{
		return false;
	}

	public function is_openrouter_batch_enabled(): bool
	{
		return false;
	}

	public function is_deepseek_batch_enabled(): bool
	{
		return false;
	}

	public function get_default_content_type(): string
	{
		$all = $this->get_all();
		return sanitize_key((string) ($all['defaults']['content_type'] ?? 'tutorial'));
	}

	public function get_default_word_count(): int
	{
		$all = $this->get_all();
		return max(300, (int) ($all['defaults']['word_count'] ?? 2000));
	}

	public function get_default_language(): string
	{
		$all = $this->get_all();
		return sanitize_key((string) ($all['defaults']['language'] ?? 'en'));
	}

	public function get_cron_interval_slug(): string
	{
		$all = $this->get_all();
		$slug = (string) ($all['bulk']['cron_interval'] ?? '10min');
		$allowed = ['5min', '10min', '15min', '30min'];
		return in_array($slug, $allowed, true) ? $slug : '10min';
	}

	public function get_cron_type(): string
	{
		$all = $this->get_all();
		return (string) ($all['bulk']['cron_type'] ?? 'wp_cron');
	}

	public function get_posts_per_run(): int
	{
		$all = $this->get_all();
		$n = (int) ($all['bulk']['posts_per_run'] ?? 3);
		if ($n < 1) {
			return 1;
		}
		if ($n > 10) {
			return 10;
		}
		return $n;
	}

	public function is_bulk_auto_process_enabled(): bool
	{
		$all = $this->get_all();
		return (bool) ($all['bulk']['auto_process'] ?? false);
	}

	public function get_server_cron_url(): string
	{
		return admin_url('admin-post.php?action=clustova_aiw_cron');
	}

	public function is_tracking_enabled(): bool
	{
		$all = $this->get_all();
		return (bool) ($all['tracking']['enabled'] ?? true);
	}

	public function record_usage(string $provider, string $model, array $usage): void
	{
		if (!$this->is_tracking_enabled()) {
			return;
		}

		$usage_log = get_option('clustova_aiw_usage_log', []);
		if (!is_array($usage_log)) {
			$usage_log = [];
		}

		$entry = [
			'provider' => $provider,
			'model' => $model,
			'word_count' => isset($usage['word_count']) ? (int) $usage['word_count'] : (isset($usage['credits_used']) ? (int) $usage['credits_used'] : 0),
			'topic_count' => isset($usage['topic_count']) ? (int) $usage['topic_count'] : 1,
			'created_at' => current_time('mysql'),
		];

		$usage_log[] = $entry;

		if (count($usage_log) > 1000) {
			$usage_log = array_slice($usage_log, -1000);
		}

		update_option('clustova_aiw_usage_log', $usage_log, false);
	}

	public function get_usage_stats(int $days = 30): array
	{
		$usage_log = get_option('clustova_aiw_usage_log', []);
		if (!is_array($usage_log)) {
			$usage_log = [];
		}

		$cutoff = strtotime("-{$days} days");

		$now = current_time('timestamp');
		$month_start = strtotime(gmdate('Y-m-01', $now));

		$stats = [
			'total_requests' => 0,
			'total_words' => 0,
			'total_topics' => 0,
			'this_month_words' => 0,
			'this_month_topics' => 0,
			'by_date' => [],
		];

		foreach ($usage_log as $entry) {
			$entry_time = strtotime($entry['created_at'] ?? '');
			if ($entry_time && $entry_time >= $cutoff) {
				$stats['total_requests']++;
				$stats['total_words'] += (int) ($entry['word_count'] ?? $entry['credits_used'] ?? 0);
				$stats['total_topics'] += (int) ($entry['topic_count'] ?? 1);

				if ($entry_time >= $month_start) {
					$stats['this_month_words'] += (int) ($entry['word_count'] ?? $entry['credits_used'] ?? 0);
					$stats['this_month_topics'] += (int) ($entry['topic_count'] ?? 1);
				}

				$date_key = gmdate('Y-m-d', $entry_time);
				if (!isset($stats['by_date'][$date_key])) {
					$stats['by_date'][$date_key] = ['requests' => 0, 'words' => 0, 'topics' => 0];
				}
				$stats['by_date'][$date_key]['requests']++;
				$stats['by_date'][$date_key]['words'] += (int) ($entry['word_count'] ?? $entry['credits_used'] ?? 0);
				$stats['by_date'][$date_key]['topics'] += (int) ($entry['topic_count'] ?? 1);
			}
		}

		return $stats;
	}

	public function clear_usage_stats(): void
	{
		delete_option('clustova_aiw_usage_log');
	}

	private function merge_defaults(array $current): array
	{
		return array_replace_recursive($this->defaults(), $current);
	}

	private function sanitize(array $data): array
	{
		$defaults = $this->defaults();
		$data = array_replace_recursive($defaults, $data);

		// API settings (Clustova)
		$data['api']['url'] = $this->normalize_api_url((string) ($data['api']['url'] ?? ''));
		$data['api']['key'] = sanitize_text_field((string) ($data['api']['key'] ?? ''));

		// Defaults
		$data['defaults']['content_type'] = sanitize_key((string) ($data['defaults']['content_type'] ?? 'tutorial'));
		$data['defaults']['word_count'] = max(300, (int) ($data['defaults']['word_count'] ?? 2000));
		$data['defaults']['category_id'] = max(0, (int) ($data['defaults']['category_id'] ?? 0));
		$status = (string) ($data['defaults']['post_status'] ?? 'draft');
		$data['defaults']['post_status'] = in_array($status, ['draft', 'pending', 'future'], true) ? $status : 'draft';
		$data['defaults']['language'] = sanitize_key((string) ($data['defaults']['language'] ?? 'en'));
		$data['defaults']['country'] = sanitize_key((string) ($data['defaults']['country'] ?? 'us'));
		$valid_tones = ['professional', 'casual', 'friendly', 'authoritative'];
		$tone = (string) ($data['defaults']['tone'] ?? 'professional');
		$data['defaults']['tone'] = in_array($tone, $valid_tones, true) ? $tone : 'professional';
		$data['defaults']['business_name'] = sanitize_text_field((string) ($data['defaults']['business_name'] ?? ''));
		$data['defaults']['blog_info'] = sanitize_textarea_field((string) ($data['defaults']['blog_info'] ?? ''));
		$data['defaults']['include_faq'] = (bool) ($data['defaults']['include_faq'] ?? true);

		$scheduled = sanitize_text_field((string) ($data['defaults']['scheduled_date'] ?? ''));
		if ($scheduled !== '') {
			$timestamp = strtotime($scheduled);
			if ($timestamp && $timestamp > current_time('timestamp')) {
				$data['defaults']['scheduled_date'] = gmdate('Y-m-d H:i:s', $timestamp);
			} else {
				$data['defaults']['scheduled_date'] = '';
			}
		} else {
			$data['defaults']['scheduled_date'] = '';
		}

		// Bulk
		$data['bulk']['auto_process'] = (bool) ($data['bulk']['auto_process'] ?? false);
		$cron_type = (string) ($data['bulk']['cron_type'] ?? 'wp_cron');
		$data['bulk']['cron_type'] = in_array($cron_type, ['wp_cron', 'server_cron'], true) ? $cron_type : 'wp_cron';
		$allowed = ['5min', '10min', '15min', '30min'];
		$ci = (string) ($data['bulk']['cron_interval'] ?? '10min');
		$data['bulk']['cron_interval'] = in_array($ci, $allowed, true) ? $ci : '10min';
		$pp = (int) ($data['bulk']['posts_per_run'] ?? 3);
		$data['bulk']['posts_per_run'] = max(1, min(10, $pp));
		$data['bulk']['email_notify'] = (bool) ($data['bulk']['email_notify'] ?? false);
		$data['bulk']['email_to'] = sanitize_email((string) ($data['bulk']['email_to'] ?? ''));

		// Tracking
		$data['tracking']['enabled'] = (bool) ($data['tracking']['enabled'] ?? true);

		return $data;
	}

	private function normalize_api_url(string $url): string
	{
		$url = esc_url_raw(trim($url));
		if ($url === '') {
			return $this->default_api_url;
		}
		if ($this->is_loopback_url($url) && !$this->is_local_api_allowed()) {
			return $this->default_api_url;
		}
		return untrailingslashit($url);
	}

	private function is_loopback_url(string $url): bool
	{
		$parsed = wp_parse_url($url);
		$host = strtolower((string) ($parsed['host'] ?? ''));
		return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
	}

	private function is_local_api_allowed(): bool
	{
		return defined('CLUSTOVA_AIW_ALLOW_LOCAL_API') && CLUSTOVA_AIW_ALLOW_LOCAL_API;
	}
}
