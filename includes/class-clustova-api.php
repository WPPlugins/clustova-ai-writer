<?php

if (!defined('ABSPATH')) {
	exit;
}

final class Clustova_AI_Writer_Clustova_API
{
	private Clustova_AI_Writer_Settings $settings;
	private int $timeout = 180;

	public function __construct(Clustova_AI_Writer_Settings $settings)
	{
		$this->settings = $settings;
	}

	public function generate_content(array $params): array
	{
		$url = $this->settings->get_api_url();
		$key = $this->settings->get_api_key();

		if (empty($url) || empty($key)) {
			return ['ok' => false, 'error' => 'Clustova API URL or key not configured.'];
		}

		// URL should be like https://api.clustova.com/api/v1
		// Endpoint is /wp/generate
		$endpoint = trailingslashit($url) . 'wp/generate';

		$blog_info = trim((string) ($this->settings->get_all()['defaults']['blog_info'] ?? ''));

		$body = [
			'topic' => sanitize_text_field((string) ($params['topic'] ?? '')),
			'content_type' => sanitize_key((string) ($params['content_type'] ?? 'blog_post')),
			'word_count' => max(300, (int) ($params['word_count'] ?? 2000)),
			'focus_keyword' => sanitize_text_field((string) ($params['focus_keyword'] ?? '')),
			'language' => sanitize_key((string) ($params['language'] ?? 'en')),
			'tone' => sanitize_key((string) ($params['tone'] ?? 'professional')),
			'country' => sanitize_key((string) ($params['country'] ?? 'us')),
			'serp_enabled' => true,
			'humanize_enabled' => true,
			'include_faq' => (bool) ($params['include_faq'] ?? true),
			'blog_info' => $blog_info !== '' ? $blog_info : null,
		];

		if (!empty($params['model_id'])) {
			$body['model_id'] = sanitize_text_field((string) $params['model_id']);
		}
		if (!empty($params['custom_instructions'])) {
			$body['custom_instructions'] = sanitize_textarea_field((string) $params['custom_instructions']);
		}

		if ($body['blog_info'] === null) {
			unset($body['blog_info']);
		}

		if ($body['topic'] === '') {
			return ['ok' => false, 'error' => 'Topic is required.'];
		}
		if ($body['focus_keyword'] === '') {
			$body['focus_keyword'] = $body['topic'];
		}

		Clustova_AI_Writer_Logger::log('info', 'Clustova API generate request', ['endpoint' => $endpoint, 'topic' => $body['topic']]);

		$response = $this->safe_remote_post($endpoint, [
			'timeout' => $this->timeout,
			'headers' => [
				'Content-Type' => 'application/json',
				'X-Site-API-Key' => $key,
			],
			'body' => wp_json_encode($body),
		]);

		if (is_wp_error($response)) {
			Clustova_AI_Writer_Logger::log('error', 'Clustova API request failed', ['error' => $response->get_error_message()]);
			return ['ok' => false, 'error' => $response->get_error_message()];
		}

		$code = wp_remote_retrieve_response_code($response);
		$data = json_decode(wp_remote_retrieve_body($response), true);

		if ($code !== 200) {
			$error = $data['error'] ?? $data['message'] ?? "HTTP {$code}";
			if (is_array($error) || is_object($error)) {
				$error = $error->message ?? $error['message'] ?? wp_json_encode($error);
			}
			$error = (string) $error;
			Clustova_AI_Writer_Logger::log('error', 'Clustova API error response', ['code' => $code, 'error' => $error]);
			return ['ok' => false, 'error' => $error];
		}

		// Handle both response formats: { ok: true } and { success: true }
		if (empty($data['ok']) && empty($data['success']) && empty($data['data'])) {
			$error = $data['error'] ?? 'Unknown API error';
			if (is_array($error) || is_object($error)) {
				$error = $error->message ?? $error['message'] ?? wp_json_encode($error);
			}
			$error = (string) $error;
			Clustova_AI_Writer_Logger::log('error', 'Clustova API returned error', ['error' => $error]);
			return ['ok' => false, 'error' => $error];
		}

		$result = $data['data'] ?? $data;

		Clustova_AI_Writer_Logger::log('info', 'Clustova API generate success', [
			'word_count' => $result['word_count'] ?? 0,
			'credits_used' => $result['credits_used'] ?? 0,
		]);

		return [
			'ok' => true,
			'data' => $result,
		];
	}

	public function rewrite_product(array $payload): array
	{
		return $this->post_rewrite_request('wp/products/rewrite', $payload);
	}

	public function rewrite_post(array $payload): array
	{
		return $this->post_rewrite_request('wp/posts/rewrite', $payload);
	}

	private function extract_api_error_message($data, string $fallback): string
	{
		if (!is_array($data)) {
			return $fallback;
		}

		$error = $data['error'] ?? $data['message'] ?? $fallback;
		$message = '';
		if (is_array($error)) {
			$message = isset($error['message']) ? (string) $error['message'] : wp_json_encode($error);
			if (!empty($error['details']) && is_array($error['details'])) {
				$detail_messages = [];
				foreach ($error['details'] as $field => $detail) {
					$detail_messages[] = sprintf('%s: %s', (string) $field, is_scalar($detail) ? (string) $detail : wp_json_encode($detail));
				}
				if (!empty($detail_messages)) {
					$message .= ' (' . implode('; ', $detail_messages) . ')';
				}
			}
		} elseif (is_object($error)) {
			$message = isset($error->message) ? (string) $error->message : wp_json_encode($error);
		} else {
			$message = (string) $error;
		}

		return $message !== '' ? $message : $fallback;
	}

	private function post_rewrite_request(string $path, array $payload): array
	{
		$url = $this->settings->get_api_url();
		$key = $this->settings->get_api_key();

		if (empty($url) || empty($key)) {
			return ['ok' => false, 'error' => 'Clustova API URL or key not configured.'];
		}

		$endpoint = trailingslashit($url) . ltrim($path, '/');
		$response = $this->safe_remote_post($endpoint, [
			'timeout' => $this->timeout,
			'headers' => [
				'Content-Type' => 'application/json',
				'X-Site-API-Key' => $key,
			],
			'body' => wp_json_encode($payload),
		]);

		if (is_wp_error($response)) {
			Clustova_AI_Writer_Logger::log('error', 'Clustova rewrite request failed', ['error' => $response->get_error_message()]);
			return ['ok' => false, 'error' => $response->get_error_message()];
		}

		$code = wp_remote_retrieve_response_code($response);
		$data = json_decode(wp_remote_retrieve_body($response), true);
		if ($code !== 200) {
			$error = $this->extract_api_error_message($data, "HTTP {$code}");
			Clustova_AI_Writer_Logger::log('error', 'Clustova rewrite error response', ['code' => $code, 'error' => (string) $error]);
			return ['ok' => false, 'error' => (string) $error];
		}

		if (empty($data['ok']) && empty($data['success']) && empty($data['data'])) {
			$error = $this->extract_api_error_message($data, 'Unknown API error');
			return ['ok' => false, 'error' => (string) $error];
		}

		return [
			'ok' => true,
			'data' => $data['data'] ?? $data,
		];
	}

	public function test_connection(): array
	{
		$url = $this->settings->get_api_url();
		$key = $this->settings->get_api_key();

		if (empty($url) || empty($key)) {
			return ['ok' => false, 'error' => 'API URL or key not configured.', 'connected' => false];
		}

		// URL should be like https://api.clustova.com/api/v1
		// Endpoint is /wp/status
		$endpoint = trailingslashit($url) . 'wp/status';

		$response = wp_remote_get($endpoint, [
			'timeout' => 30,
			'headers' => [
				'X-Site-API-Key' => $key,
			],
		]);

		if (is_wp_error($response)) {
			return ['ok' => false, 'error' => $response->get_error_message(), 'connected' => false];
		}

		$code = wp_remote_retrieve_response_code($response);
		$data = json_decode(wp_remote_retrieve_body($response), true);

		if ($code !== 200) {
			$error = $data['error'] ?? $data['message'] ?? "HTTP {$code}";
			if (is_array($error) || is_object($error)) {
				$error = $error->message ?? $error['message'] ?? wp_json_encode($error);
			}
			return ['ok' => false, 'error' => (string) $error, 'connected' => false];
		}

		// Handle both response formats: { ok: true } and { success: true }
		if (empty($data['ok']) && empty($data['success']) && empty($data['data'])) {
			$error = $data['error'] ?? 'Unknown API error';
			if (is_array($error) || is_object($error)) {
				$error = $error->message ?? $error['message'] ?? wp_json_encode($error);
			}
			return ['ok' => false, 'error' => (string) $error, 'connected' => false];
		}

		$result = $data['data'] ?? $data;

		return [
			'ok' => true,
			'connected' => true,
			'data' => $result,
		];
	}

	public function get_models(): array
	{
		$url = $this->settings->get_api_url();
		$key = $this->settings->get_api_key();

		if (empty($url) || empty($key)) {
			return ['ok' => false, 'error' => 'API URL or key not configured.', 'models' => []];
		}

		// Try both endpoints: /wp/models and /models
		$immediateModels = [];
		$batchModels = [];
		$flatModels = [];
		$modelAccess = [];
		$pipelineDefaults = [];
		$endpoints = [
			trailingslashit($url) . 'wp/models',
			trailingslashit($url) . 'models',
		];

		$lastError = 'No endpoints tried';
		
		foreach ($endpoints as $endpoint) {
			$response = wp_remote_get($endpoint, [
				'timeout' => 30,
				'headers' => [
					'X-Site-API-Key' => $key,
				],
			]);

			if (is_wp_error($response)) {
				$lastError = $response->get_error_message();
				Clustova_AI_Writer_Logger::log('warning', 'Models endpoint failed', ['endpoint' => $endpoint, 'error' => $lastError]);
				continue;
			}

			$code = wp_remote_retrieve_response_code($response);
			
			if ($code !== 200) {
				$body = json_decode(wp_remote_retrieve_body($response), true);
				$lastError = $this->normalize_error_message($body['error'] ?? $body['message'] ?? "HTTP {$code}");
				Clustova_AI_Writer_Logger::log('warning', 'Models endpoint returned error', ['endpoint' => $endpoint, 'code' => $code, 'error' => $lastError]);
				continue;
			}

			$data = json_decode(wp_remote_retrieve_body($response), true);

			// Extract model_access and pipeline_defaults from API response
			if (isset($data['data']['model_access']) && is_array($data['data']['model_access'])) {
				$modelAccess = $data['data']['model_access'];
			} elseif (isset($data['model_access']) && is_array($data['model_access'])) {
				$modelAccess = $data['model_access'];
			}
			if (isset($data['data']['pipeline_defaults']) && is_array($data['data']['pipeline_defaults'])) {
				$pipelineDefaults = $data['data']['pipeline_defaults'];
			} elseif (isset($data['pipeline_defaults']) && is_array($data['pipeline_defaults'])) {
				$pipelineDefaults = $data['pipeline_defaults'];
			}

			// Handle both response formats: { models: [...] } and { data: { models: [...] } }
			$found = [];
			if (isset($data['models']) && is_array($data['models'])) {
				$found = $data['models'];
			} elseif (isset($data['data']['models']) && is_array($data['data']['models'])) {
				$found = $data['data']['models'];
			}

			if (!empty($found)) {
				// Detect format: new grouped { immediate: [...], batch: [...] } vs old { batch: [...], single: [...] } vs flat
				if (isset($found['immediate']) && is_array($found['immediate'])) {
					// New format: immediate + batch groups
					$immediateRaw = $found['immediate'] ?? [];
					$batchRaw = $found['batch'] ?? [];
					$immediateModels = $this->normalize_model_list($immediateRaw);
					$batchModels = $this->normalize_model_list($batchRaw);
					$flatModels = array_merge($immediateModels, $batchModels);
					Clustova_AI_Writer_Logger::log('info', 'Models loaded from Clustova API (immediate/batch)', [
						'endpoint' => $endpoint,
						'immediate_count' => count($immediateModels),
						'batch_count' => count($batchModels),
					]);
				} elseif (isset($found['batch']) && is_array($found['batch'])) {
					// Old grouped: batch + single
					$batchRaw = $found['batch'] ?? [];
					$singleRaw = $found['single'] ?? [];
					$immediateModels = $this->normalize_model_list($singleRaw);
					$batchModels = $this->normalize_model_list($batchRaw);
					$flatModels = array_merge($immediateModels, $batchModels);
					Clustova_AI_Writer_Logger::log('info', 'Models loaded from Clustova API (old grouped)', [
						'endpoint' => $endpoint,
						'single_count' => count($immediateModels),
						'batch_count' => count($batchModels),
					]);
				} else {
					// Legacy flat array - put all in immediate
					$models = $this->normalize_model_list($found);
					$immediateModels = $models;
					$batchModels = [];
					$flatModels = $models;
					Clustova_AI_Writer_Logger::log('info', 'Models loaded from Clustova API (flat)', [
						'endpoint' => $endpoint,
						'count' => count($models),
					]);
				}
				break; // Success, don't try other endpoints
			}
		}

		$totalCount = count($immediateModels) + count($batchModels);

		if ($totalCount === 0) {
			Clustova_AI_Writer_Logger::log('warning', 'No models found', ['last_error' => $lastError]);
		}

		return [
			'ok' => true,
			'immediate_models' => $immediateModels,
			'batch_models' => $batchModels,
			'models' => $flatModels,
			'model_access' => $modelAccess,
			'pipeline_defaults' => $pipelineDefaults,
			'error' => $totalCount === 0 ? $lastError : null,
		];
	}

	private function normalize_model_list(array $raw): array
	{
		$out = [];
		foreach ($raw as $model) {
			if (!is_array($model)) {
				continue;
			}
			$id = $model['id'] ?? $model['name'] ?? '';
			$label = $model['displayName'] ?? $model['label'] ?? $model['name'] ?? $id;
			if ($id === '') {
				continue;
			}
			$out[] = [
				'id' => $id,
				'label' => $label,
				'mode' => $model['mode'] ?? 'immediate',
				'credits_per_use' => $model['credits_per_use'] ?? 1,
				'word_pricing' => $model['word_pricing'] ?? null,
				'display_credits' => $model['display_credits'] ?? null,
				'supports_batch' => $model['supports_batch'] ?? false,
			];
		}
		return $out;
	}

	private function normalize_error_message($error): string
	{
		if (is_array($error)) {
			return (string) ($error['message'] ?? wp_json_encode($error));
		}
		if (is_object($error)) {
			return (string) ($error->message ?? wp_json_encode($error));
		}
		return (string) $error;
	}

	private function safe_remote_post(string $url, array $args)
	{
		if (!$this->is_debug_loopback_url($url)) {
			return wp_safe_remote_post($url, $args);
		}

		$parsed = wp_parse_url($url);
		$port = isset($parsed['port']) ? (int) $parsed['port'] : 0;
		$allow_host = static function ($external, $host, $request_url) use ($url) {
			if ($request_url === $url && in_array($host, ['localhost', '127.0.0.1'], true)) {
				return true;
			}
			return $external;
		};
		$allow_port = static function ($ports, $host, $request_url) use ($url, $port) {
			if ($request_url === $url && $port > 0 && in_array($host, ['localhost', '127.0.0.1'], true)) {
				$ports[] = $port;
				return array_values(array_unique(array_map('intval', $ports)));
			}
			return $ports;
		};

		add_filter('http_request_host_is_external', $allow_host, 10, 3);
		add_filter('http_allowed_safe_ports', $allow_port, 10, 3);
		try {
			return wp_safe_remote_post($url, $args);
		} finally {
			remove_filter('http_allowed_safe_ports', $allow_port, 10);
			remove_filter('http_request_host_is_external', $allow_host, 10);
		}
	}

	private function is_debug_loopback_url(string $url): bool
	{
		if (!defined('WP_DEBUG') || !WP_DEBUG) {
			return false;
		}
		$parsed = wp_parse_url($url);
		$host = strtolower((string) ($parsed['host'] ?? ''));
		return in_array($host, ['localhost', '127.0.0.1'], true);
	}

	public function get_usage(): array
	{
		$url = $this->settings->get_api_url();
		$key = $this->settings->get_api_key();

		if (empty($url) || empty($key)) {
			return ['ok' => false, 'error' => 'API URL or key not configured.'];
		}

		// Usage endpoint is /wp/usage
		$endpoint = trailingslashit($url) . 'wp/usage';

		$response = wp_remote_get($endpoint, [
			'timeout' => 30,
			'headers' => [
				'X-Site-API-Key' => $key,
			],
		]);

		if (is_wp_error($response)) {
			return ['ok' => false, 'error' => $response->get_error_message()];
		}

		$code = wp_remote_retrieve_response_code($response);
		$data = json_decode(wp_remote_retrieve_body($response), true);

		if ($code !== 200) {
			$error = $this->normalize_error_message($data['error'] ?? $data['message'] ?? "HTTP {$code}");
			return ['ok' => false, 'error' => $error];
		}

		$usage = $data['data'] ?? [];

		return [
			'ok' => true,
			'data' => $usage,
		];
	}

	public function batch_generate(array $params): array
	{
		$url = $this->settings->get_api_url();
		$key = $this->settings->get_api_key();

		if (empty($url) || empty($key)) {
			return ['ok' => false, 'error' => 'Clustova API URL or key not configured.'];
		}

		$endpoint = trailingslashit($url) . 'wp/batch';

		$blog_info = trim((string) ($this->settings->get_all()['defaults']['blog_info'] ?? ''));

		$body = [
			'topics' => (array) ($params['topics'] ?? []),
			'content_type' => sanitize_key((string) ($params['content_type'] ?? 'blog_post')),
			'word_count' => max(300, (int) ($params['word_count'] ?? 2000)),
			'language' => sanitize_key((string) ($params['language'] ?? 'en')),
			'tone' => sanitize_key((string) ($params['tone'] ?? 'professional')),
			'country' => sanitize_key((string) ($params['country'] ?? 'us')),
			'serp_enabled' => true,
			'humanize_enabled' => true,
			'include_faq' => (bool) ($params['include_faq'] ?? true),
			'blog_info' => $blog_info !== '' ? $blog_info : null,
		];

		if (!empty($params['model_id'])) {
			$body['model_id'] = sanitize_text_field((string) $params['model_id']);
		}
		if (!empty($params['custom_instructions'])) {
			$body['custom_instructions'] = sanitize_textarea_field((string) $params['custom_instructions']);
		}

		if ($body['blog_info'] === null) {
			unset($body['blog_info']);
		}

		if (empty($body['topics'])) {
			return ['ok' => false, 'error' => 'Topics are required.'];
		}

		Clustova_AI_Writer_Logger::log('info', 'Clustova API batch request', [
			'endpoint' => $endpoint,
			'topics_count' => count($body['topics']),
			'body' => $body,
		]);

		$response = $this->safe_remote_post($endpoint, [
			'timeout' => 300,
			'headers' => [
				'Content-Type' => 'application/json',
				'X-Site-API-Key' => $key,
			],
			'body' => wp_json_encode($body),
		]);

		if (is_wp_error($response)) {
			$error = $response->get_error_message();
			Clustova_AI_Writer_Logger::log('error', 'Clustova API batch request failed', ['error' => $error]);
			return ['ok' => false, 'error' => $error];
		}

		$code = wp_remote_retrieve_response_code($response);
		$rawBody = wp_remote_retrieve_body($response);
		$data = json_decode($rawBody, true);

		Clustova_AI_Writer_Logger::log('info', 'Clustova API batch response', [
			'code' => $code,
			'raw_body' => substr($rawBody, 0, 1000),
			'parsed' => $data,
		]);

		if ($code !== 200) {
			// Handle both formats: { ok: false, error: "msg" } and { success: false, error: { code, message } }
			$error = $data['error'] ?? $data['message'] ?? "HTTP {$code}";
			if (is_array($error) || is_object($error)) {
				$error = $error->message ?? $error['message'] ?? wp_json_encode($error);
			}
			$error = (string) $error;
			Clustova_AI_Writer_Logger::log('error', 'Clustova API batch error', ['code' => $code, 'error' => $error]);
			return ['ok' => false, 'error' => $error];
		}

		// Handle both response formats: { ok: true, data: {...} } and { success: true, data: {...} }
		if (empty($data['ok']) && empty($data['success']) && empty($data['data'])) {
			$error = $data['error'] ?? 'Unknown API error';
			if (is_array($error) || is_object($error)) {
				$error = $error->message ?? $error['message'] ?? wp_json_encode($error);
			}
			$error = (string) $error;
			Clustova_AI_Writer_Logger::log('error', 'Clustova API batch returned error', ['error' => $error, 'response' => $data]);
			return ['ok' => false, 'error' => $error];
		}

		$result = $data['data'] ?? $data;

		Clustova_AI_Writer_Logger::log('info', 'Clustova API batch success', [
			'success_count' => $result['success_count'] ?? 0,
			'failed_count' => $result['failed_count'] ?? 0,
			'credits_used' => $result['credits_used'] ?? 0,
			'has_results' => !empty($result['results']),
			'results_count' => is_array($result['results'] ?? null) ? count($result['results']) : 0,
		]);

		return [
			'ok' => true,
			'data' => $result,
		];
	}

	public function get_batch_status(string $jobId): array
	{
		$url = $this->settings->get_api_url();
		$key = $this->settings->get_api_key();

		if (empty($url) || empty($key)) {
			return ['ok' => false, 'error' => 'Clustova API URL or key not configured.'];
		}

		$endpoint = trailingslashit($url) . 'wp/batch/' . rawurlencode($jobId) . '/status';

		Clustova_AI_Writer_Logger::log('info', 'Clustova API batch status request', [
			'endpoint' => $endpoint,
			'job_id' => $jobId,
		]);

		$response = wp_remote_get($endpoint, [
			'timeout' => 30,
			'headers' => [
				'X-Site-API-Key' => $key,
			],
		]);

		if (is_wp_error($response)) {
			$error = $response->get_error_message();
			Clustova_AI_Writer_Logger::log('error', 'Clustova API batch status request failed', ['error' => $error]);
			return ['ok' => false, 'error' => $error];
		}

		$code = wp_remote_retrieve_response_code($response);
		$rawBody = wp_remote_retrieve_body($response);
		$data = json_decode($rawBody, true);

		if ($code !== 200) {
			$error = $data['error'] ?? $data['message'] ?? "HTTP {$code}";
			if (is_array($error) || is_object($error)) {
				$error = $error->message ?? $error['message'] ?? wp_json_encode($error);
			}
			$error = (string) $error;
			return ['ok' => false, 'error' => $error];
		}

		if (empty($data['ok']) && empty($data['data'])) {
			$error = $data['error'] ?? 'Unknown API error';
			return ['ok' => false, 'error' => (string) $error];
		}

		$result = $data['data'] ?? $data;

		Clustova_AI_Writer_Logger::log('info', 'Clustova API batch status response', [
			'job_id' => $jobId,
			'status' => $result['status'] ?? 'unknown',
			'completed' => $result['progress']['completed'] ?? 0,
			'total' => $result['progress']['total'] ?? 0,
		]);

		return [
			'ok' => true,
			'data' => $result,
		];
	}
}
