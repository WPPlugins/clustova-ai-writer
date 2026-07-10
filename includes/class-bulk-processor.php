<?php

if (!defined('ABSPATH')) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
// This processor manages its own custom tables and requires direct DB access
final class Clustova_AI_Writer_Bulk_Processor
{
	private Clustova_AI_Writer_Settings $settings;
	private Clustova_AI_Writer_Post_Generator $generator;

	public function __construct(Clustova_AI_Writer_Settings $settings, Clustova_AI_Writer_Post_Generator $generator)
	{
		$this->settings = $settings;
		$this->generator = $generator;
	}

	public function add_topics(array $topics, array $defaults): array
	{
		global $wpdb;
		$table = $wpdb->prefix . 'clustova_aiw_bulk_queue';
		$added = 0;
		$ids = [];
		$errors = [];

		$word_count = isset($defaults['word_count']) ? max(300, (int) $defaults['word_count']) : 2000;
		$category_id = isset($defaults['category_id']) ? (int) $defaults['category_id'] : 0;
		$content_type = sanitize_key((string) ($defaults['content_type'] ?? 'tutorial'));
		$language = sanitize_key((string) ($defaults['language'] ?? 'en'));
		$serp_enabled = (bool) ($defaults['serp_enabled'] ?? true);
		$humanize_enabled = (bool) ($defaults['humanize_enabled'] ?? false);

		foreach ($topics as $t) {
			$topic = sanitize_text_field((string) $t);
			if ($topic === '') {
				continue;
			}
			$ins = $wpdb->insert(
				$table,
				[
					'topic' => $topic,
					'content_type' => $content_type,
					'category_id' => $category_id,
					'word_count' => $word_count,
					'status' => 'pending',
				],
				['%s', '%s', '%d', '%d', '%s']
			);
			if ($ins === false) {
				$errors[] = $topic;
				Clustova_AI_Writer_Logger::log('error', 'Queue insert failed', ['wpdb_error' => $wpdb->last_error, 'topic' => $topic]);
				continue;
			}
			$added++;
			$ids[] = (int) $wpdb->insert_id;
		}
		if ($added > 0) {
			update_option('clustova_aiw_queue_updated_at', time(), false);
		}
		$out = ['ok' => true, 'added' => $added, 'ids' => $ids, 'errors' => $errors];
		if ($added === 0 && !empty($errors)) {
			$out['message'] = 'Failed to add topics to queue.';
		}
		return $out;
	}

	public function list_queue(int $limit = 200): array
	{
		global $wpdb;
		$table = $wpdb->prefix . 'clustova_aiw_bulk_queue';
		$limit = max(1, min(500, $limit));
		$rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit), ARRAY_A) ?: [];
		foreach ($rows as &$r) {
			$r['edit_url'] = $r['post_id'] ? get_edit_post_link((int) $r['post_id'], 'raw') : null;
		}
		return $rows;
	}

	public function get_queue_item(int $id): ?array
	{
		global $wpdb;
		$table = $wpdb->prefix . 'clustova_aiw_bulk_queue';
		$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
		return $row ?: null;
	}

	public function delete_queue_item(int $id): bool
	{
		global $wpdb;
		$table = $wpdb->prefix . 'clustova_aiw_bulk_queue';
		$del = $wpdb->delete($table, ['id' => $id], ['%d']);
		return $del !== false;
	}

	public function update_queue_item(int $id, array $data): bool
	{
		global $wpdb;
		$table = $wpdb->prefix . 'clustova_aiw_bulk_queue';
		
		$update_data = ['updated_at' => current_time('mysql')];
		$format = ['%s'];
		
		foreach ($data as $key => $value) {
			$update_data[$key] = $value;
			if ($key === 'post_id' || $key === 'word_count' || $key === 'credits_used') {
				$format[] = '%d';
			} else {
				$format[] = '%s';
			}
		}
		
		$result = $wpdb->update($table, $update_data, ['id' => $id], $format, ['%d']);
		return $result !== false;
	}

	public function clear_queue(string $status = ''): int
	{
		global $wpdb;
		$table = $wpdb->prefix . 'clustova_aiw_bulk_queue';
		if ($status === '') {
			$del = $wpdb->query("TRUNCATE TABLE {$table}");
			return $del === false ? 0 : 1;
		}
		$del = $wpdb->delete($table, ['status' => $status], ['%s']);
		return $del === false ? 0 : $del;
	}

	public function count_queue(): array
	{
		global $wpdb;
		$table = $wpdb->prefix . 'clustova_aiw_bulk_queue';
		$counts = ['pending' => 0, 'processing' => 0, 'completed' => 0, 'failed' => 0];
		$rows = $wpdb->get_results("SELECT status, COUNT(*) as cnt FROM {$table} GROUP BY status", ARRAY_A);
		foreach ($rows as $r) {
			if (isset($counts[$r['status']])) {
				$counts[$r['status']] = (int) $r['cnt'];
			}
		}
		return $counts;
	}

	public function process_pending(int $limit = 3): array
	{
		global $wpdb;
		$table = $wpdb->prefix . 'clustova_aiw_bulk_queue';
		$limit = max(1, min(20, $limit));
		
		$items = $wpdb->get_results(
			$wpdb->prepare("SELECT * FROM {$table} WHERE status = 'pending' ORDER BY id ASC LIMIT %d", $limit),
			ARRAY_A
		);

		if (empty($items)) {
			return ['processed' => 0, 'success' => 0, 'failed' => 0];
		}

		$processed = 0;
		$success = 0;
		$failed = 0;

		$all_settings = $this->settings->get_all();
		$serp_enabled = (bool) ($all_settings['serp']['enabled'] ?? true);
		$humanize_enabled = (bool) ($all_settings['humanize']['enabled'] ?? false);
		$humanize_tone = sanitize_key((string) ($all_settings['humanize']['tone'] ?? 'professional'));
		$language = sanitize_key((string) ($all_settings['defaults']['language'] ?? 'en'));

		foreach ($items as $item) {
			$id = (int) $item['id'];
			$topic = sanitize_text_field((string) $item['topic']);
			$content_type = sanitize_key((string) ($item['content_type'] ?? 'tutorial'));
			$word_count = max(300, (int) ($item['word_count'] ?? 2000));
			$category_id = (int) ($item['category_id'] ?? 0);

			// Mark as processing
			$wpdb->update($table, ['status' => 'processing', 'updated_at' => current_time('mysql')], ['id' => $id], ['%s', '%s'], ['%d']);
			$processed++;

			// Generate content via Clustova API
			$result = $this->generator->generate_post([
				'topic' => $topic,
				'content_type' => $content_type,
				'word_count' => $word_count,
				'category_id' => $category_id,
				'language' => $language,
				'serp_enabled' => $serp_enabled,
				'humanize_enabled' => $humanize_enabled,
			]);

			if ($result['ok'] && !empty($result['post_id'])) {
				$wpdb->update(
					$table,
					[
						'status' => 'completed',
						'post_id' => (int) $result['post_id'],
						'error_message' => null,
						'updated_at' => current_time('mysql'),
					],
					['id' => $id],
					['%s', '%d', '%s', '%s'],
					['%d']
				);
				$success++;
				Clustova_AI_Writer_Logger::log('info', 'Bulk item completed', ['id' => $id, 'post_id' => $result['post_id'], 'topic' => $topic]);
			} else {
				$error_msg = substr((string) ($result['error'] ?? 'Unknown error'), 0, 500);
				$wpdb->update(
					$table,
					[
						'status' => 'failed',
						'error_message' => $error_msg,
						'updated_at' => current_time('mysql'),
					],
					['id' => $id],
					['%s', '%s', '%s'],
					['%d']
				);
				$failed++;
				Clustova_AI_Writer_Logger::log('error', 'Bulk item failed', ['id' => $id, 'error' => $error_msg, 'topic' => $topic]);
			}
		}

		return [
			'processed' => $processed,
			'success' => $success,
			'failed' => $failed,
		];
	}

	public function retry_failed(int $limit = 10): array
	{
		global $wpdb;
		$table   = $wpdb->prefix . 'clustova_aiw_bulk_queue';
		$limit   = max(1, min(100, $limit));
		$now     = current_time('mysql');

		// Fetch IDs of failed items up to $limit so we can target them precisely
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE status = 'failed' ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$limit
			)
		);

		if (empty($ids)) {
			return ['ok' => true, 'retried' => 0];
		}

		$placeholders = implode(',', array_fill(0, count($ids), '%d'));
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'pending', error_message = NULL, updated_at = %s WHERE id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge([$now], $ids)
			)
		);

		return [
			'ok'      => true,
			'retried' => $updated === false ? 0 : (int) $updated,
		];
	}

	public function poll_batch_job(string $jobId, array $queueIds): array
	{
		require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-clustova-api.php';
		$api = new Clustova_AI_Writer_Clustova_API($this->settings);

		$statusResult = $api->get_batch_status($jobId);

		if (!$statusResult['ok']) {
			Clustova_AI_Writer_Logger::log('error', 'poll_batch_job failed to get status', [
				'job_id' => $jobId,
				'error' => $statusResult['error'] ?? 'Unknown',
			]);
			return ['ok' => false, 'error' => $statusResult['error'] ?? 'Failed to get batch status'];
		}

		$data = $statusResult['data'];
		$jobStatus = sanitize_key((string) ($data['status'] ?? 'unknown'));
		$items = $data['items'] ?? [];

		$processed = 0;
		$created = 0;
		$failed = 0;

		$queueIdToTopic = [];
		foreach ($queueIds as $qid) {
			$item = $this->get_queue_item((int) $qid);
			if ($item) {
				$queueIdToTopic[$qid] = $item['topic'];
			}
		}

		foreach ($items as $item) {
			$topic = sanitize_text_field((string) ($item['topic'] ?? ''));
			$itemStatus = sanitize_key((string) ($item['status'] ?? 'pending'));

			$matchedQid = null;
			foreach ($queueIdToTopic as $qid => $t) {
				if ($t === $topic) {
					$matchedQid = $qid;
					break;
				}
			}

			if ($matchedQid === null) {
				continue;
			}

			$queueItem = $this->get_queue_item((int) $matchedQid);
			if (!$queueItem || in_array($queueItem['status'], ['completed', 'failed', 'cancelled'], true)) {
				continue;
			}

			if ($itemStatus === 'completed' && !empty($item['generated_content'])) {
				$genContent = $item['generated_content'];
				$genContent['topic'] = $topic;
				$genContent['content_type'] = $queueItem['content_type'] ?? 'blog_post';

				$createResult = $this->generator->create_post_from_ai_data($genContent, [
					'topic' => $topic,
					'content_type' => $queueItem['content_type'] ?? 'blog_post',
					'category_id' => (int) ($queueItem['category_id'] ?? 0),
					'post_status' => 'draft',
					'scheduled_date' => '',
				]);

				if (!empty($createResult['ok']) && !empty($createResult['post_id'])) {
					$this->update_queue_item((int) $matchedQid, [
						'status' => 'completed',
						'post_id' => (int) $createResult['post_id'],
						'error_message' => null,
					]);
					$created++;
					Clustova_AI_Writer_Logger::log('info', 'Batch item post created', [
						'queue_id' => $matchedQid,
						'post_id' => $createResult['post_id'],
						'topic' => $topic,
					]);
				} else {
					$errMsg = substr((string) ($createResult['error'] ?? 'Failed to create post'), 0, 500);
					$this->update_queue_item((int) $matchedQid, [
						'status' => 'failed',
						'error_message' => $errMsg,
					]);
					$failed++;
				}
				$processed++;
			} elseif ($itemStatus === 'failed') {
				$errMsg = substr((string) ($item['error_message'] ?? 'Generation failed'), 0, 500);
				$this->update_queue_item((int) $matchedQid, [
					'status' => 'failed',
					'error_message' => $errMsg,
				]);
				$failed++;
				$processed++;
			} elseif ($jobStatus === 'failed') {
				// API item is still processing but the overall job already failed
				$this->update_queue_item((int) $matchedQid, [
					'status' => 'failed',
					'error_message' => 'Batch job failed — item did not complete',
				]);
				$failed++;
				$processed++;
			}
		}

	$allDone = $jobStatus === 'completed' || $jobStatus === 'failed' || $jobStatus === 'partial';

	// If the overall job is done but some queue items are still pending/processing,
	// mark them as failed so they don't get orphaned
	if ($allDone) {
		foreach ($queueIds as $qid) {
			$qItem = $this->get_queue_item((int) $qid);
			if ($qItem && ($qItem['status'] === 'pending' || $qItem['status'] === 'processing')) {
				$this->update_queue_item((int) $qid, [
					'status' => 'failed',
					'error_message' => $jobStatus === 'failed' ? 'Batch job failed' : 'Batch job completed but item was not processed',
				]);
				$failed++;
			}
		}
	}

	return [
			'ok' => true,
			'job_status' => $jobStatus,
			'processed' => $processed,
			'created' => $created,
			'failed' => $failed,
			'all_done' => $allDone,
		];
	}

	public function process_batch_jobs(): array
	{
		$jobs = get_option('clustova_aiw_batch_jobs', []);
		if (!is_array($jobs)) {
			$jobs = [];
		}

		$results = [];
		$stillRunning = [];

		foreach ($jobs as $jobId => $job) {
			if (!is_array($job)) {
				continue;
			}
			if (($job['status'] ?? '') === 'completed') {
				continue;
			}

			$queueIds = $job['queue_ids'] ?? [];
			$pollResult = $this->poll_batch_job($jobId, $queueIds);

			$results[$jobId] = $pollResult;

			if (!empty($pollResult['all_done'])) {
				$jobs[$jobId]['status'] = $pollResult['job_status'] ?? 'completed';
				$jobs[$jobId]['updated_at'] = time();
			} else {
				$stillRunning[$jobId] = $job;
			}
		}

		update_option('clustova_aiw_batch_jobs', $stillRunning, false);

		return [
			'ok' => true,
			'results' => $results,
		];
	}
}
