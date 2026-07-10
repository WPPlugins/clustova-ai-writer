<?php

if (!defined('ABSPATH')) {
	exit;
}

final class Clustova_AI_Writer_Settings_Page
{
	private Clustova_AI_Writer_Settings $settings;

	public function __construct(Clustova_AI_Writer_Settings $settings)
	{
		$this->settings = $settings;
		add_action('wp_ajax_clustova_aiw_generate', [$this, 'ajax_generate']);
		add_action('wp_ajax_clustova_aiw_get_queue', [$this, 'ajax_get_queue']);
		add_action('wp_ajax_clustova_aiw_process_queue', [$this, 'ajax_process_queue']);
		add_action('wp_ajax_clustova_aiw_delete_queue', [$this, 'ajax_delete_queue']);
		add_action('wp_ajax_clustova_aiw_get_usage', [$this, 'ajax_get_clustova_usage']);
	}

	public function ajax_generate(): void
	{
		check_ajax_referer('wp_rest', 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => __( 'Unauthorized', 'clustova-ai-writer' )]);
		}

		require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-post-generator.php';
		$generator = new Clustova_AI_Writer_Post_Generator($this->settings);

		$word_count_raw  = isset($_POST['word_count']) ? absint(wp_unslash($_POST['word_count'])) : 2000;
		$category_id_raw = isset($_POST['category_id']) ? absint(wp_unslash($_POST['category_id'])) : 0;
		$serp_raw        = isset($_POST['serp_enabled']) ? sanitize_text_field(wp_unslash($_POST['serp_enabled'])) : '1';
		$humanize_raw    = isset($_POST['humanize_enabled']) ? sanitize_text_field(wp_unslash($_POST['humanize_enabled'])) : '0';
		$include_faq_raw = isset($_POST['include_faq']) ? sanitize_text_field(wp_unslash($_POST['include_faq'])) : '1';

		$result = $generator->generate_post([
			'topic' => sanitize_text_field(isset($_POST['topic']) ? wp_unslash($_POST['topic']) : ''),
			'content_type' => sanitize_key(isset($_POST['content_type']) ? wp_unslash($_POST['content_type']) : 'blog_post'),
			'word_count' => max(300, $word_count_raw),
			'focus_keyword' => sanitize_text_field(isset($_POST['focus_keyword']) ? wp_unslash($_POST['focus_keyword']) : ''),
			'category_id' => max(0, $category_id_raw),
			'language' => sanitize_key(isset($_POST['language']) ? wp_unslash($_POST['language']) : 'en'),
			'model_id' => sanitize_text_field(isset($_POST['model_id']) ? wp_unslash($_POST['model_id']) : ''),
			'serp_enabled' => rest_sanitize_boolean($serp_raw),
			'humanize_enabled' => rest_sanitize_boolean($humanize_raw),
			'include_faq' => rest_sanitize_boolean($include_faq_raw),
		]);

		if ($result['ok']) {
			wp_send_json_success([
				'post_id' => $result['post_id'],
				'edit_url' => $result['edit_url'],
				'word_count' => $result['word_count'] ?? 0,
				'credits_used' => $result['credits_used'] ?? 0,
				'model_used' => $result['model_used'] ?? 'unknown',
			]);
		} else {
			wp_send_json_error(['message' => $result['error'] ?? __( 'Generation failed', 'clustova-ai-writer' )]);
		}
	}

	public function ajax_get_queue(): void
	{
		check_ajax_referer('wp_rest', 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => __( 'Unauthorized', 'clustova-ai-writer' )]);
		}

		require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-bulk-processor.php';
		$bulk = new Clustova_AI_Writer_Bulk_Processor($this->settings, new Clustova_AI_Writer_Post_Generator($this->settings));
		$items = $bulk->list_queue(50);

		wp_send_json_success(['items' => $items]);
	}

	public function ajax_process_queue(): void
	{
		check_ajax_referer('wp_rest', 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => __( 'Unauthorized', 'clustova-ai-writer' )]);
		}

		require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-bulk-processor.php';
		$bulk = new Clustova_AI_Writer_Bulk_Processor($this->settings, new Clustova_AI_Writer_Post_Generator($this->settings));
		$result = $bulk->process_pending(3);

		wp_send_json_success($result);
	}

	public function ajax_delete_queue(): void
	{
		check_ajax_referer('wp_rest', 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => __( 'Unauthorized', 'clustova-ai-writer' )]);
		}

		$id = isset($_POST['id']) ? absint(wp_unslash($_POST['id'])) : 0;
		if ($id < 1) {
			wp_send_json_error(['message' => __( 'Invalid ID', 'clustova-ai-writer' )]);
		}

		require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-bulk-processor.php';
		$bulk = new Clustova_AI_Writer_Bulk_Processor($this->settings, new Clustova_AI_Writer_Post_Generator($this->settings));
		$deleted = $bulk->delete_queue_item($id);

		wp_send_json_success(['deleted' => $deleted]);
	}

	public function ajax_get_clustova_usage(): void
	{
		check_ajax_referer('wp_rest', 'nonce');

		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => __( 'Unauthorized', 'clustova-ai-writer' )]);
		}

		require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-clustova-api.php';
		$api = new Clustova_AI_Writer_Clustova_API($this->settings);
		$result = $api->get_usage();

		if ($result['ok']) {
			wp_send_json_success(['data' => $result['data']]);
		} else {
			wp_send_json_error(['message' => $result['error'] ?? __( 'Failed to fetch usage', 'clustova-ai-writer' )]);
		}
	}
}
