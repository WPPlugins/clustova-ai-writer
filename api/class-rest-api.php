<?php

if (!defined('ABSPATH')) {
	exit;
}

final class Clustova_AI_Writer_REST_API
{
	private Clustova_AI_Writer_Settings $settings;
	private Clustova_AI_Writer_Post_Generator $generator;
	private Clustova_AI_Writer_Bulk_Processor $bulk;
	private Clustova_AI_Writer_Rewrite_Manager $rewrite_manager;

	public function __construct(Clustova_AI_Writer_Settings $settings, Clustova_AI_Writer_Post_Generator $generator, Clustova_AI_Writer_Bulk_Processor $bulk, Clustova_AI_Writer_Rewrite_Manager $rewrite_manager)
	{
		$this->settings = $settings;
		$this->generator = $generator;
		$this->bulk = $bulk;
		$this->rewrite_manager = $rewrite_manager;
		add_action('rest_api_init', [$this, 'register_routes']);
	}

	public function register_routes(): void
	{
		register_rest_route('clustova-aiw/v1', '/models', [
			'methods' => 'GET',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'get_models'],
		]);
		register_rest_route('clustova-aiw/v1', '/connection/test', [
			'methods' => 'POST',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'test_connection'],
		]);
		register_rest_route('clustova-aiw/v1', '/settings', [
			'methods' => ['GET', 'POST'],
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'handle_settings'],
		]);
		register_rest_route('clustova-aiw/v1', '/generate', [
			'methods' => 'POST',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'generate_single'],
		]);
		// Push endpoint: called by Clustova API to create draft posts (auth via site API key)
		register_rest_route('clustova-aiw/v1', '/create-post', [
			'methods' => 'POST',
			'permission_callback' => [$this, 'can_push'],
			'callback' => [$this, 'create_post_from_pipeline'],
		]);
		register_rest_route('clustova-aiw/v1', '/queue', [
			'methods' => 'GET',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'get_queue'],
		]);
		register_rest_route('clustova-aiw/v1', '/queue/add', [
			'methods' => 'POST',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'add_to_queue'],
		]);
		register_rest_route('clustova-aiw/v1', '/queue/process', [
			'methods' => 'POST',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'process_queue'],
		]);
		register_rest_route('clustova-aiw/v1', '/queue/delete/(?P<id>\d+)', [
			'methods' => 'DELETE',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'delete_queue_item'],
		]);
		register_rest_route('clustova-aiw/v1', '/batch/status/(?P<job_id>[a-zA-Z0-9_-]+)', [
			'methods' => 'GET',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'get_batch_status'],
		]);
		register_rest_route('clustova-aiw/v1', '/usage', [
			'methods' => 'GET',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'get_usage'],
		]);
		register_rest_route('clustova-aiw/v1', '/usage/clear', [
			'methods' => 'POST',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'clear_usage'],
		]);
		register_rest_route('clustova-aiw/v1', '/clustova/usage', [
			'methods' => 'GET',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'get_clustova_usage'],
		]);
		register_rest_route('clustova-aiw/v1', '/products/(?P<id>\d+)/rewrite', [
			'methods' => 'POST',
			'permission_callback' => [$this, 'can_rewrite_object'],
			'callback' => [$this, 'rewrite_product'],
		]);
		register_rest_route('clustova-aiw/v1', '/posts/(?P<id>\d+)/rewrite', [
			'methods' => 'POST',
			'permission_callback' => [$this, 'can_rewrite_object'],
			'callback' => [$this, 'rewrite_post'],
		]);
		register_rest_route('clustova-aiw/v1', '/rewrite-queue/bulk', [
			'methods' => 'POST',
			'permission_callback' => [$this, 'can_bulk_rewrite'],
			'callback' => [$this, 'bulk_rewrite'],
		]);
		register_rest_route('clustova-aiw/v1', '/rewrite-queue', [
			'methods' => 'GET',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'get_rewrite_queue'],
		]);
		register_rest_route('clustova-aiw/v1', '/rewrite-queue/process', [
			'methods' => 'POST',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'process_rewrite_queue'],
		]);
		register_rest_route('clustova-aiw/v1', '/rewrite-queue/delete/(?P<id>\d+)', [
			'methods' => 'DELETE',
			'permission_callback' => [$this, 'can_manage'],
			'callback' => [$this, 'delete_rewrite_queue_item'],
		]);
	}

	public function can_manage(WP_REST_Request $request): bool
	{
		if (!is_user_logged_in()) {
			return false;
		}
		if (!current_user_can('manage_options')) {
			return false;
		}
		$nonce = (string) $request->get_header('X-WP-Nonce');
		return wp_verify_nonce($nonce, 'wp_rest') !== false;
	}

	public function can_rewrite_object(WP_REST_Request $request): bool
	{
		if (!is_user_logged_in()) {
			return false;
		}
		$nonce = (string) $request->get_header('X-WP-Nonce');
		if (wp_verify_nonce($nonce, 'wp_rest') === false) {
			return false;
		}
		$id = (int) $request->get_param('id');
		return $id > 0 && current_user_can('edit_post', $id);
	}

	public function can_bulk_rewrite(WP_REST_Request $request): bool
	{
		if (!is_user_logged_in()) {
			return false;
		}
		$nonce = (string) $request->get_header('X-WP-Nonce');
		return wp_verify_nonce($nonce, 'wp_rest') !== false;
	}

	public function get_models(WP_REST_Request $request): WP_REST_Response
	{
		require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-clustova-api.php';
		$api = new Clustova_AI_Writer_Clustova_API($this->settings);
		$result = $api->get_models();
		
		if ($result['ok']) {
			return new WP_REST_Response([
				'ok' => true,
				'models' => [
					'immediate' => $result['immediate_models'] ?? [],
					'batch' => $result['batch_models'] ?? [],
				],
				'model_access' => $result['model_access'] ?? [],
				'pipeline_defaults' => $result['pipeline_defaults'] ?? [],
			]);
		}
		
		return new WP_REST_Response([
			'ok' => false,
			'message' => $result['error'] ?? 'Failed to fetch models',
		], 400);
	}

	public function test_connection(WP_REST_Request $request): WP_REST_Response
	{
		require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-clustova-api.php';
		$api = new Clustova_AI_Writer_Clustova_API($this->settings);
		$result = $api->test_connection();
		
		if ($result['ok'] && ($result['connected'] ?? false)) {
			// Register the configured API key for push-back authorization
			$apiKey = $this->settings->get_api_key();
			if (!empty($apiKey)) {
				$storedKeys = get_option('clustova_aiw_site_api_keys', []);
				if (!in_array($apiKey, $storedKeys, true)) {
					$storedKeys[] = $apiKey;
					update_option('clustova_aiw_site_api_keys', $storedKeys, false);
				}
			}
			return new WP_REST_Response([
				'ok' => true,
				'connected' => true,
				'site_name' => $result['data']['site_name'] ?? 'Clustova',
				'site_url' => $result['data']['site_url'] ?? '',
			]);
		}
		
		return new WP_REST_Response([
			'ok' => false,
			'message' => $result['error'] ?? 'Connection failed',
		], 400);
	}

	public function handle_settings(WP_REST_Request $request): WP_REST_Response
	{
		if ($request->get_method() === 'POST') {
			$params = $request->get_json_params();
			
			$updates = [];
			
			if (isset($params['api'])) {
				$updates['api'] = [
					'url' => esc_url_raw((string) ($params['api']['url'] ?? '')),
					'key' => sanitize_text_field((string) ($params['api']['key'] ?? '')),
				];
			}
			
			if (isset($params['defaults'])) {
				$updates['defaults'] = [
					'content_type' => sanitize_key((string) ($params['defaults']['content_type'] ?? 'blog_post')),
					'word_count' => max(50, (int) ($params['defaults']['word_count'] ?? 2000)),
					'language' => sanitize_key((string) ($params['defaults']['language'] ?? 'en')),
					'country' => sanitize_key((string) ($params['defaults']['country'] ?? 'us')),
					'tone' => sanitize_key((string) ($params['defaults']['tone'] ?? 'professional')),
					'blog_info' => sanitize_textarea_field((string) ($params['defaults']['blog_info'] ?? '')),
					'include_faq' => (bool) ($params['defaults']['include_faq'] ?? true),
					'category_id' => max(0, (int) ($params['defaults']['category_id'] ?? 0)),
					'model_id' => sanitize_text_field((string) ($params['defaults']['model_id'] ?? '')),
				];
			}
			
			if (isset($params['serp'])) {
				$updates['serp'] = [
					'enabled' => (bool) ($params['serp']['enabled'] ?? true),
				];
			}
			
			if (isset($params['humanize'])) {
				$updates['humanize'] = [
					'enabled' => (bool) ($params['humanize']['enabled'] ?? false),
					'tone' => sanitize_key((string) ($params['humanize']['tone'] ?? 'professional')),
				];
			}
			
			$this->settings->update($updates);

			// Register API key for push-back authorization
			if (!empty($updates['api']['key'])) {
				$apiKey = $updates['api']['key'];
				$storedKeys = get_option('clustova_aiw_site_api_keys', []);
				if (!in_array($apiKey, $storedKeys, true)) {
					$storedKeys[] = $apiKey;
					update_option('clustova_aiw_site_api_keys', $storedKeys, false);
				}
			}
		}
		
		$all = $this->settings->get_all();
		unset($all['api']['key']);
		
		return new WP_REST_Response(['ok' => true, 'data' => $all]);
	}

	public function generate_single(WP_REST_Request $request): WP_REST_Response
	{
		$params = $request->get_json_params();
		
		$result = $this->generator->generate_post([
			'topic' => sanitize_text_field((string) ($params['topic'] ?? '')),
			'content_type' => sanitize_key((string) ($params['content_type'] ?? 'blog_post')),
			'word_count' => max(50, (int) ($params['word_count'] ?? 2000)),
			'focus_keyword' => sanitize_text_field((string) ($params['focus_keyword'] ?? '')),
			'category_id' => (int) ($params['category_id'] ?? 0),
			'language' => sanitize_key((string) ($params['language'] ?? 'en')),
			'country' => sanitize_key((string) ($params['country'] ?? 'us')),
			'tone' => sanitize_key((string) ($params['tone'] ?? 'professional')),
			'model_id' => sanitize_text_field((string) ($params['model_id'] ?? '')),
			'serp_enabled' => (bool) ($params['serp_enabled'] ?? true),
			'humanize_enabled' => (bool) ($params['humanize_enabled'] ?? false),
			'include_faq' => (bool) ($params['include_faq'] ?? true),
		]);
		
		if ($result['ok']) {
			return new WP_REST_Response([
				'ok' => true,
				'post_id' => $result['post_id'],
				'edit_url' => $result['edit_url'],
				'word_count' => $result['word_count'] ?? 0,
				'credits_used' => $result['credits_used'] ?? 0,
				'model_used' => $result['model_used'] ?? 'unknown',
			]);
		}
		
		return new WP_REST_Response([
			'ok' => false,
			'message' => $result['error'] ?? __( 'Generation failed', 'clustova-ai-writer' ),
		], 400);
	}

	public function rewrite_product(WP_REST_Request $request): WP_REST_Response
	{
		$id = (int) $request->get_param('id');
		$params = $request->get_json_params();
		$options = $this->extract_rewrite_options(is_array($params) ? $params : []);
		$queued = $this->rewrite_manager->queue_item($id, 'product', $options);
		if (empty($queued['ok'])) {
			return new WP_REST_Response([
				'ok' => false,
				'message' => $queued['error'] ?? __('Failed to queue rewrite item.', 'clustova-ai-writer'),
			], 400);
		}
		$result = $this->rewrite_manager->process_queue_item((int) $queued['queue_id']);
		if (!empty($result['ok'])) {
			return new WP_REST_Response($result);
		}
		return new WP_REST_Response([
			'ok' => false,
			'queue_id' => (int) $queued['queue_id'],
			'message' => $result['error'] ?? __('Rewrite failed.', 'clustova-ai-writer'),
		], 400);
	}

	public function rewrite_post(WP_REST_Request $request): WP_REST_Response
	{
		$id = (int) $request->get_param('id');
		$params = $request->get_json_params();
		$options = $this->extract_rewrite_options(is_array($params) ? $params : []);
		$queued = $this->rewrite_manager->queue_item($id, 'post', $options);
		if (empty($queued['ok'])) {
			return new WP_REST_Response([
				'ok' => false,
				'message' => $queued['error'] ?? __('Failed to queue rewrite item.', 'clustova-ai-writer'),
			], 400);
		}
		$result = $this->rewrite_manager->process_queue_item((int) $queued['queue_id']);
		if (!empty($result['ok'])) {
			return new WP_REST_Response($result);
		}
		return new WP_REST_Response([
			'ok' => false,
			'queue_id' => (int) $queued['queue_id'],
			'message' => $result['error'] ?? __('Rewrite failed.', 'clustova-ai-writer'),
		], 400);
	}

	public function bulk_rewrite(WP_REST_Request $request): WP_REST_Response
	{
		$params = $request->get_json_params();
		if (!is_array($params)) {
			$params = [];
		}

		$object_type = sanitize_key((string) ($params['object_type'] ?? 'post'));
		$object_type = $object_type === 'product' ? 'product' : 'post';
		$raw_ids = isset($params['object_ids']) && is_array($params['object_ids']) ? $params['object_ids'] : [];
		$object_ids = [];
		foreach ($raw_ids as $raw_id) {
			$id = absint($raw_id);
			if ($id > 0 && !in_array($id, $object_ids, true)) {
				$object_ids[] = $id;
			}
		}
		$object_ids = array_slice($object_ids, 0, 100);
		if (empty($object_ids)) {
			return new WP_REST_Response([
				'ok' => false,
				'message' => __('Select at least one item to rewrite.', 'clustova-ai-writer'),
			], 400);
		}

		$options = $this->extract_rewrite_options($params);
		$queued = 0;
		$skipped = 0;
		$errors = [];
		foreach ($object_ids as $object_id) {
			if (!current_user_can('edit_post', $object_id) || get_post_type($object_id) !== $object_type) {
				$skipped++;
				continue;
			}
			$result = $this->rewrite_manager->queue_item($object_id, $object_type, $options);
			if (!empty($result['ok'])) {
				$queued++;
				continue;
			}
			$skipped++;
			if (!empty($result['error'])) {
				$errors[] = (string) $result['error'];
			}
		}

		if ($queued > 0) {
			$this->rewrite_manager->schedule_queue_processing();
		}

		return new WP_REST_Response([
			'ok' => $queued > 0,
			'queued' => $queued,
			'skipped' => $skipped,
			'pending' => $this->rewrite_manager->count_pending_queue_items(),
			'message' => $queued > 0
				? __('Rewrite jobs queued and background processing started.', 'clustova-ai-writer')
				: __('No selected items could be queued for rewrite.', 'clustova-ai-writer'),
			'errors' => array_values(array_unique(array_slice($errors, 0, 5))),
			'rewrite_queue_url' => add_query_arg([
				'page' => 'clustova-rewrite-queue',
				'clustova_queued' => $queued,
				'clustova_rewrite_notice_nonce' => wp_create_nonce('clustova_aiw_rewrite_notice'),
			], admin_url('admin.php')),
		], $queued > 0 ? 200 : 400);
	}

	public function get_rewrite_queue(WP_REST_Request $request): WP_REST_Response
	{
		return new WP_REST_Response([
			'ok' => true,
			'items' => $this->rewrite_manager->list_queue(100),
		]);
	}

	public function process_rewrite_queue(WP_REST_Request $request): WP_REST_Response
	{
		$params = $request->get_json_params();
		$limit = max(1, min(10, (int) ($params['limit'] ?? 3)));
		return new WP_REST_Response($this->rewrite_manager->process_queue($limit));
	}

	public function delete_rewrite_queue_item(WP_REST_Request $request): WP_REST_Response
	{
		$id = (int) $request->get_param('id');
		$result = $this->rewrite_manager->delete_queue_item($id);
		return new WP_REST_Response($result, !empty($result['ok']) ? 200 : 400);
	}

	private function extract_rewrite_options(array $params): array
	{
		return [
			'mode' => sanitize_key((string) ($params['mode'] ?? 'improve')),
			'tone' => sanitize_key((string) ($params['tone'] ?? 'professional')),
			'word_count' => max(50, (int) ($params['word_count'] ?? 800)),
			'language' => sanitize_key((string) ($params['language'] ?? 'en')),
			'update_title' => (bool) ($params['update_title'] ?? false),
			'update_excerpt' => (bool) ($params['update_excerpt'] ?? true),
			'update_seo_meta' => (bool) ($params['update_seo_meta'] ?? true),
			'model_id' => sanitize_text_field((string) ($params['model_id'] ?? '')),
		];
	}

	public function get_queue(WP_REST_Request $request): WP_REST_Response
	{
		$items = $this->bulk->list_queue(50);
		foreach ($items as &$item) {
			if (!empty($item['post_id'])) {
				$item['edit_url'] = get_edit_post_link((int) $item['post_id'], 'raw');
			}
		}
		return new WP_REST_Response(['ok' => true, 'items' => $items]);
	}

	public function add_to_queue(WP_REST_Request $request): WP_REST_Response
	{
		$params = $request->get_json_params();

		$topics = (array) ($params['topics'] ?? []);
		if (empty($topics)) {
			return new WP_REST_Response(['ok' => false, 'message' => 'No topics provided'], 400);
		}

		$content_type = sanitize_key((string) ($params['content_type'] ?? 'blog_post'));
		$word_count = max(50, (int) ($params['word_count'] ?? 2000));
		$language = sanitize_key((string) ($params['language'] ?? 'en'));
		$category_id = (int) ($params['category_id'] ?? 0);
		$model_id = sanitize_text_field((string) ($params['model_id'] ?? ''));
		$serp_enabled = (bool) ($params['serp_enabled'] ?? true);
		$humanize_enabled = (bool) ($params['humanize_enabled'] ?? false);
		$include_faq = (bool) ($params['include_faq'] ?? true);
		$processing_mode = sanitize_key((string) ($params['processing_mode'] ?? 'batch'));
		$tone = sanitize_key((string) ($params['tone'] ?? 'professional'));
		$country = sanitize_key((string) ($params['country'] ?? 'us'));

		// Build custom_instructions from business context stored in Default Settings.
		// This injects the customer's business name and website info into every generated article.
		$defaults   = $this->settings->get_all()['defaults'] ?? [];
		$business_name = sanitize_text_field((string) ($defaults['business_name'] ?? ''));
		$blog_info     = sanitize_textarea_field((string) ($defaults['blog_info'] ?? ''));
		$custom_instructions = '';
		if ( $business_name !== '' ) {
			$custom_instructions .= "Business name: {$business_name}. ";
		}
		if ( $blog_info !== '' ) {
			$custom_instructions .= $blog_info;
		}
		$custom_instructions = trim($custom_instructions);

		$request_fingerprint = md5(wp_json_encode([
			'topics' => array_values(array_map('sanitize_text_field', $topics)),
			'content_type' => $content_type,
			'word_count' => $word_count,
			'language' => $language,
			'country' => $country,
			'category_id' => $category_id,
			'model_id' => $model_id,
			'serp_enabled' => $serp_enabled,
			'humanize_enabled' => $humanize_enabled,
			'include_faq' => $include_faq,
			'processing_mode' => $processing_mode,
			'tone' => $tone,
			'custom_instructions' => $custom_instructions,
		]));
		$request_lock_key = 'clustova_aiw_queue_req_' . $request_fingerprint;
		$existing_request = get_transient($request_lock_key);
		if (is_array($existing_request)) {
			return new WP_REST_Response([
				'ok' => true,
				'mode' => $existing_request['mode'] ?? $processing_mode,
				'duplicate' => true,
				'status' => $existing_request['status'] ?? 'processing',
				'job_id' => $existing_request['job_id'] ?? null,
				'queue_ids' => $existing_request['queue_ids'] ?? [],
				'message' => __( 'This generation request is already being processed. Refresh the queue for the latest status.', 'clustova-ai-writer' ),
			]);
		}
		set_transient($request_lock_key, [
			'mode' => $processing_mode,
			'status' => 'starting',
			'queue_ids' => [],
			'created_at' => time(),
		], 2 * HOUR_IN_SECONDS);

		require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-clustova-api.php';
		$api = new Clustova_AI_Writer_Clustova_API($this->settings);

		// Check monthly topic limits (cumulative)
		$usageResult = $api->get_usage();
		$monthlyTopicsLimit = 10; $topicsUsedThisMonth = 0;
		if ($usageResult['ok']) {
			$monthlyTopicsLimit = (int) ($usageResult['data']['topics_limit'] ?? 10);
			$topicsUsedThisMonth = (int) ($usageResult['data']['topics_used'] ?? 0);
		}
		// Per-batch check
		if (count($topics) > 50) {
			delete_transient($request_lock_key);
			return new WP_REST_Response(['ok' => false, 'message' => "Maximum 50 topics per batch. You submitted " . count($topics) . "."], 400);
		}
		// Monthly cumulative check
		if ($monthlyTopicsLimit > 0 && ($topicsUsedThisMonth + count($topics)) > $monthlyTopicsLimit) {
			delete_transient($request_lock_key);
			return new WP_REST_Response(['ok' => false, 'message' => "Monthly topic limit ({$monthlyTopicsLimit}) would be exceeded. Used {$topicsUsedThisMonth} of {$monthlyTopicsLimit} this month."], 403);
		}

		// Check word balance
		$wordsNeeded = count($topics) * $word_count;
		$usageResult = $api->get_usage();
		if ($usageResult['ok']) {
			$totalAvailable = (int) ($usageResult['data']['total_available'] ?? $usageResult['data']['words_balance'] ?? 0);
			if ($totalAvailable < $wordsNeeded) {
				delete_transient($request_lock_key);
				return new WP_REST_Response(['ok' => false, 'message' => "Insufficient word balance. Need {$wordsNeeded} words, have {$totalAvailable}."], 402);
			}
		}

		// Direct mode: send all topics in one batch API call
		if ($processing_mode === 'direct') {
			$results = [];
			$successCount = 0;
			$failedCount = 0;

			// Step 1: Add topics to local queue
			$queueResult = $this->bulk->add_topics($topics, [
				'content_type' => $content_type,
				'word_count' => $word_count,
				'language' => $language,
				'category_id' => $category_id,
				'model_id' => $model_id,
				'serp_enabled' => $serp_enabled,
				'humanize_enabled' => $humanize_enabled,
				'include_faq' => $include_faq,
			]);
			$queueIds = $queueResult['ids'] ?? [];

			if ($queueResult['added'] === 0 && !empty($queueResult['errors'])) {
				delete_transient($request_lock_key);
				return new WP_REST_Response([
					'ok' => false,
					'message' => 'Failed to add topics to queue. ' . $queueResult['message'] . ' Errors: ' . implode(', ', $queueResult['errors']),
					'errors' => $queueResult['errors'],
				], 500);
			}

			// Step 2: Send ALL topics to Clustova in one batch API call
			$batchPayload = [
				'topics' => $topics,
				'content_type' => $content_type,
				'word_count' => $word_count,
				'language' => $language,
				'country' => $country,
				'tone' => $tone,
				'model_id' => $model_id,
				'serp_enabled' => $serp_enabled,
				'humanize_enabled' => $humanize_enabled,
				'include_faq' => $include_faq,
			];
			if ( $custom_instructions !== '' ) {
				$batchPayload['custom_instructions'] = $custom_instructions;
			}
			$batchResult = $api->batch_generate( $batchPayload );

			if (!empty($batchResult['ok'])) {
				$batchData = $batchResult['data'] ?? $batchResult;
				$jobId = $batchData['job_id'] ?? null;
				if ($jobId && !empty($queueIds)) {
					$batchJobs = get_option('clustova_aiw_batch_jobs', []);
					if (!is_array($batchJobs)) {
						$batchJobs = [];
					}
					$batchJobs[$jobId] = [
						'created_at' => time(),
						'updated_at' => time(),
						'status' => 'processing',
						'queue_ids' => $queueIds,
						'job_id' => $jobId,
					];
					update_option('clustova_aiw_batch_jobs', $batchJobs, false);
				}

				// Update queue items with job ID and processing status
				for ($i = 0; $i < count($topics); $i++) {
					$queueId = isset($queueIds[$i]) ? (int) $queueIds[$i] : null;
					if ($queueId !== null) {
						$this->bulk->update_queue_item($queueId, [
							'status' => 'processing',
							'model_id' => $jobId ?: '',
						]);
					}
					$results[] = [
						'topic' => $topics[$i],
						'success' => true,
						'post_id' => 0,
						'edit_url' => null,
						'credits_used' => 0,
					];
					$successCount++;
				}
				set_transient($request_lock_key, [
					'mode' => 'direct',
					'status' => 'processing',
					'job_id' => $jobId,
					'queue_ids' => $queueIds,
					'created_at' => time(),
				], 2 * HOUR_IN_SECONDS);
			} else {
				// Batch failed — mark all as failed
				for ($i = 0; $i < count($topics); $i++) {
					$queueId = isset($queueIds[$i]) ? (int) $queueIds[$i] : null;
					if ($queueId !== null) {
						$this->bulk->update_queue_item($queueId, [
							'status' => 'failed',
							'error_message' => $batchResult['error'] ?? 'Batch generation failed',
						]);
					}
					$results[] = [
						'topic' => $topics[$i],
						'success' => false,
						'error' => $batchResult['error'] ?? __( 'Generation failed', 'clustova-ai-writer' ),
					];
					$failedCount++;
				}
				delete_transient($request_lock_key);
			}

			Clustova_AI_Writer_Logger::log('info', 'Batch direct processing submitted', [
				'topics_count' => count($topics),
				'success' => $successCount,
				'failed' => $failedCount,
			]);

			return new WP_REST_Response([
				'ok' => true,
				'mode' => 'direct',
				'processed' => count($topics),
				'success_count' => $successCount,
				'failed_count' => $failedCount,
				'job_id' => $jobId ?? null,
				'queue_ids' => $queueIds,
				'results' => $results,
			]);
		}

		// Batch mode: queue topics and send to Clustova batch endpoint
		// Step 1: Add topics to local queue
		$queueResult = $this->bulk->add_topics($topics, [
			'content_type' => $content_type,
			'word_count' => $word_count,
			'language' => $language,
			'category_id' => $category_id,
			'model_id' => $model_id,
			'serp_enabled' => $serp_enabled,
			'humanize_enabled' => $humanize_enabled,
			'include_faq' => $include_faq,
		]);

		if ($queueResult['added'] === 0 && !empty($queueResult['errors'])) {
			delete_transient($request_lock_key);
			return new WP_REST_Response([
				'ok' => false,
				'message' => 'Failed to add topics to queue. ' . $queueResult['message'] . ' Errors: ' . implode(', ', $queueResult['errors']),
				'errors' => $queueResult['errors'],
			], 500);
		}

		Clustova_AI_Writer_Logger::log('info', 'Topics added to queue', [
			'count' => $queueResult['added'],
			'ids' => $queueResult['ids'] ?? [],
		]);

		// Step 2: Send to Clustova API for batch processing
		$batchPayload2 = [
			'topics' => $topics,
			'content_type' => $content_type,
			'word_count' => $word_count,
			'language' => $language,
			'country' => $country,
			'tone' => $tone,
			'model_id' => $model_id,
			'serp_enabled' => $serp_enabled,
			'humanize_enabled' => $humanize_enabled,
			'include_faq' => $include_faq,
		];
		if ( $custom_instructions !== '' ) {
			$batchPayload2['custom_instructions'] = $custom_instructions;
		}
		$batchResult = $api->batch_generate( $batchPayload2 );

		Clustova_AI_Writer_Logger::log('info', 'Batch generate response', $batchResult);

		if ($batchResult['ok']) {
			// Job was queued - return success with job info
			$jobId = $batchResult['data']['job_id'] ?? null;
			$topicCount = $batchResult['data']['topics_count'] ?? count($topics);
			$queueIds = $queueResult['ids'] ?? [];

			// Store batch job for polling
			if ($jobId && !empty($queueIds)) {
				$batchJobs = get_option('clustova_aiw_batch_jobs', []);
				if (!is_array($batchJobs)) {
					$batchJobs = [];
				}
				$batchJobs[$jobId] = [
					'created_at' => time(),
					'updated_at' => time(),
					'status' => 'processing',
					'queue_ids' => $queueIds,
					'job_id' => $jobId,
				];
				update_option('clustova_aiw_batch_jobs', $batchJobs, false);
				Clustova_AI_Writer_Logger::log('info', 'Batch job registered for polling', [
					'job_id' => $jobId,
					'queue_ids' => $queueIds,
				]);
			}
			set_transient($request_lock_key, [
				'mode' => 'batch',
				'status' => 'processing',
				'job_id' => $jobId,
				'queue_ids' => $queueIds,
				'created_at' => time(),
			], 2 * HOUR_IN_SECONDS);

			return new WP_REST_Response([
				'ok' => true,
				'mode' => 'batch',
				'added' => $queueResult['added'],
				'job_id' => $jobId,
				'topics_count' => $topicCount,
				'status' => 'processing',
				'message' => 'Topics queued for processing. Posts will be created automatically.',
				'queue_ids' => $queueIds,
			]);
		}

		// Batch call failed - return error
		delete_transient($request_lock_key);
		$errorMsg = is_array($batchResult['error'] ?? null)
			? json_encode($batchResult['error'])
			: (string) ($batchResult['error'] ?? 'Batch processing failed');

		return new WP_REST_Response([
			'ok' => false,
			'message' => $errorMsg,
			'added' => $queueResult['added'],
			'queue_ids' => $queueResult['ids'] ?? [],
		], 400);
	}

	public function process_queue(WP_REST_Request $request): WP_REST_Response
	{
		$params = $request->get_json_params() ?? [];
		$limit = max(1, min(20, (int) ($params['limit'] ?? 10)));
		
		Clustova_AI_Writer_Logger::log('info', 'Queue process requested', ['limit' => $limit]);
		
		$result = $this->bulk->process_pending($limit);
		
		Clustova_AI_Writer_Logger::log('info', 'Queue process completed', $result);
		
		return new WP_REST_Response(['ok' => true, 'processed' => $result['processed'], 'success' => $result['success'], 'failed' => $result['failed']]);
	}

	public function delete_queue_item(WP_REST_Request $request): WP_REST_Response
	{
		$id = (int) $request->get_param('id');
		$deleted = $this->bulk->delete_queue_item($id);
		return new WP_REST_Response(['ok' => true, 'deleted' => $deleted]);
	}

	public function get_usage(WP_REST_Request $request): WP_REST_Response
	{
		$days = (int) ($request->get_param('days') ?? 30);
		$stats = $this->settings->get_usage_stats($days);
		return new WP_REST_Response(['ok' => true, 'stats' => $stats]);
	}

	public function clear_usage(WP_REST_Request $request): WP_REST_Response
	{
		$this->settings->clear_usage_stats();
		return new WP_REST_Response(['ok' => true, 'message' => 'Usage stats cleared']);
	}

	public function get_clustova_usage(WP_REST_Request $request): WP_REST_Response
	{
		require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-clustova-api.php';
		$api = new Clustova_AI_Writer_Clustova_API($this->settings);
		$result = $api->get_usage();

		if ($result['ok']) {
			return new WP_REST_Response([
				'ok' => true,
				'data' => $result['data'],
			]);
		}

		return new WP_REST_Response([
			'ok' => false,
			'message' => $result['error'] ?? 'Failed to fetch usage from Clustova API',
			'code' => 'api_error',
		], 502);
	}

	public function get_batch_status(WP_REST_Request $request): WP_REST_Response
	{
		$jobId = sanitize_text_field((string) ($request->get_param('job_id') ?? ''));
		if ($jobId === '') {
			return new WP_REST_Response(['ok' => false, 'message' => 'Job ID is required'], 400);
		}

		require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-clustova-api.php';
		$api = new Clustova_AI_Writer_Clustova_API($this->settings);
		$result = $api->get_batch_status($jobId);

		if ($result['ok']) {
			return new WP_REST_Response([
				'ok' => true,
				'data' => $result['data'],
			]);
		}

		return new WP_REST_Response([
			'ok' => false,
			'message' => $result['error'] ?? 'Failed to get batch status',
		], 400);
	}

	public function can_push(WP_REST_Request $request): bool
	{
		$key = (string) $request->get_header('X-Site-API-Key');
		if (empty($key)) return false;

		$storedKeys = get_option('clustova_aiw_site_api_keys', []);

		// Keys must be explicitly configured by admin — never auto-accept
		if (empty($storedKeys)) {
			return false;
		}

		foreach ($storedKeys as $stored) {
			if (hash_equals((string) $stored, $key)) {
				return true;
			}
		}

		return false;
	}

	public function create_post_from_pipeline(WP_REST_Request $request): WP_REST_Response
	{
		$params = $request->get_json_params();
		
		$title = sanitize_text_field((string) ($params['title'] ?? ''));
		$content = wp_kses_post((string) ($params['content'] ?? ''));
		// Strip any visible JSON-LD schema blocks from content (schema is handled separately)
		$content = preg_replace('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>.*?<\/script>/is', '', $content);
		$content = preg_replace('/<p[^>]*>\s*\{[^}]*"@context"[^}]*"@type"[^}]*\}\s*<\/p>/is', '', $content);
		$content = trim($content);
		$seoTitle = sanitize_text_field((string) ($params['seo_title'] ?? ''));
		$metaDescription = sanitize_text_field((string) ($params['meta_description'] ?? ''));
		$focusKeyword = sanitize_text_field((string) ($params['focus_keyword'] ?? ''));
		$tags = (array) ($params['tags'] ?? []);
		$contentType = sanitize_key((string) ($params['content_type'] ?? 'blog_post'));
		$schemaType = sanitize_text_field((string) ($params['schema_type'] ?? ''));
		$ogDescription = sanitize_text_field((string) ($params['og_description'] ?? ''));
		$twitterDescription = sanitize_text_field((string) ($params['twitter_description'] ?? ''));

		if (empty($title) || empty($content)) {
			return new WP_REST_Response([
				'ok' => false, 'message' => 'Title and content are required.',
			], 400);
		}

		$useWooCommerce = ( $contentType === 'product_description' || $contentType === 'product' )
			&& class_exists( 'WooCommerce' );

		$postId = wp_insert_post([
			'post_title'   => $title,
			'post_content' => $content,
			'post_status'  => 'draft',
			'post_type'    => $useWooCommerce ? 'product' : 'post',
			'post_author'  => 1,
		], true);

		if (is_wp_error($postId) || $postId === 0) {
			return new WP_REST_Response([
				'ok' => false,
				'message' => is_wp_error($postId) ? $postId->get_error_message() : 'Post creation failed',
			], 500);
		}

		// Fallback: extract tags from focus keyword if push didn't provide any
		if (empty($tags) && !empty($focusKeyword)) {
			$keywords = array_filter(array_map('trim', preg_split('/[\s\-,\/|]+/', strtolower($focusKeyword))));
			$keywords = array_filter($keywords, function($w) { return strlen($w) > 3; });
			$tags = array_values(array_unique($keywords));
			if ($useWooCommerce) {
				$tags[] = 'product';
			}
		}

		// Apply tags — WooCommerce products use 'product_tag', posts use 'post_tag'
		if (!empty($tags)) {
			$taxonomy = $useWooCommerce ? 'product_tag' : 'post_tag';
			$tagIds   = [];
			foreach ($tags as $tag) {
				$term = wp_insert_term(sanitize_text_field($tag), $taxonomy);
				if (!is_wp_error($term)) {
					$tagIds[] = (int) $term['term_id'];
				} elseif (isset($term->error_data['term_exists'])) {
					$tagIds[] = (int) $term->error_data['term_exists'];
				}
			}
			if (!empty($tagIds)) {
				wp_set_object_terms($postId, $tagIds, $taxonomy, false);
			}
		}

		// WooCommerce requires _price / _regular_price meta to show the product correctly
		if ($useWooCommerce) {
			update_post_meta($postId, '_regular_price', '');
			update_post_meta($postId, '_price', '');
			update_post_meta($postId, '_visibility', 'visible');
			update_post_meta($postId, '_stock_status', 'instock');
		}

		// Apply SEO metadata
		if (!empty($focusKeyword)) {
			update_post_meta($postId, 'rank_math_focus_keyword', $focusKeyword);
			update_post_meta($postId, '_yoast_wpseo_focuskw', $focusKeyword);
		}
		if (!empty($seoTitle)) {
			update_post_meta($postId, 'rank_math_title', $seoTitle);
			update_post_meta($postId, '_yoast_wpseo_title', $seoTitle);
		}
		if (!empty($metaDescription)) {
			update_post_meta($postId, 'rank_math_description', $metaDescription);
			update_post_meta($postId, '_yoast_wpseo_metadesc', $metaDescription);
		}
		if (!empty($ogDescription)) {
			update_post_meta($postId, 'rank_math_facebook_description', $ogDescription);
			update_post_meta($postId, 'rank_math_og_description', $ogDescription);
		}
		if (!empty($twitterDescription)) {
			update_post_meta($postId, 'rank_math_twitter_description', $twitterDescription);
		}

		// JSON-LD schema — resolve type from content_type when the pipeline didn't supply one
		$contentTypeSchemaMap = [
			'blog_post'           => 'Article',
			'tutorial'            => 'Article',
			'product_description' => 'Product',
			'product'             => 'Product',
			'news'                => 'NewsArticle',
			'review'              => 'Review',
			'comparison'          => 'Article',
			'howto'               => 'HowTo',
			'listicle'            => 'Article',
			'affiliate'           => 'Article',
		];
		$schemaType = !empty($schemaType) ? $schemaType : ( $contentTypeSchemaMap[ $contentType ] ?? 'Article' );
		$schema = json_encode([
			'@context' => 'https://schema.org',
			'@type' => $schemaType,
			'headline' => $title,
			'description' => $metaDescription ?: $title,
		]);
		update_post_meta($postId, '_clustova_schema', wp_slash($schema));

		// Update queue item if matching topic found
		global $wpdb;
		$topic = sanitize_text_field((string) ($params['topic'] ?? ''));
		if (!empty($topic)) {
			$queue_table = $wpdb->prefix . 'clustova_aiw_bulk_queue';
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query($wpdb->prepare(
				"UPDATE {$queue_table} SET status = 'completed', post_id = %d, updated_at = %s WHERE topic = %s AND status = 'processing'",
				$postId, current_time('mysql'), $topic
			));
			// phpcs:enable
		}

		return new WP_REST_Response([
			'ok' => true,
			'post_id' => (int) $postId,
			'edit_url' => get_edit_post_link($postId, 'raw'),
		]);
	}
}
