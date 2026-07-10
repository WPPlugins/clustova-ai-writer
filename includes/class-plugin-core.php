<?php

if (!defined('ABSPATH')) {
	exit;
}

require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-settings.php';
require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-clustova-api.php';
require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/helpers/class-logger.php';
require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/helpers/class-html-formatter.php';
require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/helpers/class-tag-extractor.php';
require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-rankmath-integration.php';
require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-post-generator.php';
require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-bulk-processor.php';
require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-rewrite-manager.php';

require_once CLUSTOVA_AIW_PLUGIN_DIR . 'admin/class-admin-menu.php';
require_once CLUSTOVA_AIW_PLUGIN_DIR . 'admin/class-settings-page.php';

require_once CLUSTOVA_AIW_PLUGIN_DIR . 'api/class-rest-api.php';

final class Clustova_AI_Writer_Plugin_Core
{
	private static ?self $instance = null;

	public Clustova_AI_Writer_Settings $settings;
	public Clustova_AI_Writer_Admin_Menu $admin_menu;
	public Clustova_AI_Writer_REST_API $rest_api;
	public Clustova_AI_Writer_Post_Generator $post_generator;
	public Clustova_AI_Writer_Bulk_Processor $bulk;
	public Clustova_AI_Writer_Rewrite_Manager $rewrite_manager;

	public static function instance(): self
	{
		if (self::$instance === null) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct()
	{
		$this->settings = new Clustova_AI_Writer_Settings();
		$this->post_generator = new Clustova_AI_Writer_Post_Generator($this->settings);
		$this->bulk = new Clustova_AI_Writer_Bulk_Processor($this->settings, $this->post_generator);
		$this->rewrite_manager = new Clustova_AI_Writer_Rewrite_Manager($this->settings);
		$this->admin_menu = new Clustova_AI_Writer_Admin_Menu($this->settings, $this->rewrite_manager);
		$this->rest_api = new Clustova_AI_Writer_REST_API($this->settings, $this->post_generator, $this->bulk, $this->rewrite_manager);

		add_action('init', [$this, 'maybe_upgrade']);
		add_action('admin_init', [$this, 'admin_init']);
		add_filter('manage_edit-product_columns', [$this, 'remove_seo_columns_from_product_list']);
	}

	public function activate(): void
	{
		$this->create_tables();
		$this->settings->ensure_defaults();
		update_option('clustova_aiw_version', CLUSTOVA_AIW_VERSION);
	}

	public function deactivate(): void
	{
		wp_clear_scheduled_hook('clustova_aiw_cron_event');
		wp_clear_scheduled_hook('clustova_aiw_process_rewrite_queue');
	}

	public function maybe_upgrade(): void
	{
		$stored = (string) get_option('clustova_aiw_version', '0.0.0');
		if (version_compare($stored, CLUSTOVA_AIW_VERSION, '<')) {
			$this->create_tables();
			$this->run_upgrades($stored);
			update_option('clustova_aiw_version', CLUSTOVA_AIW_VERSION);
		}
	}

	private function run_upgrades(string $from_version): void
	{
		global $wpdb;
		// Rename tables from legacy iotsnacks_* prefix (pre-2.0.2)
		$renames = [
			'iotsnacks_bulk_queue'         => 'clustova_aiw_bulk_queue',
			'iotsnacks_batch_jobs'         => 'clustova_aiw_batch_jobs',
			'iotsnacks_aiw_logs'           => 'clustova_aiw_logs',
			'iotsnacks_humanizer_batch_jobs' => 'clustova_aiw_humanizer_batch_jobs',
		];
		foreach ($renames as $old => $new) {
			$old_table = $wpdb->prefix . $old;
			$new_table = $wpdb->prefix . $new;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$old_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $old_table)) === $old_table;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
			$new_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $new_table)) === $new_table;
			if ($old_exists && !$new_exists) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
				$wpdb->query($wpdb->prepare("RENAME TABLE %i TO %i", $old_table, $new_table));
			}
		}
	}

	public function admin_init(): void
	{
		if (!current_user_can('manage_options')) {
			return;
		}
		$this->admin_menu->init_pages(
			new Clustova_AI_Writer_Settings_Page($this->settings)
		);
	}

	private function create_tables(): void
	{
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$bulk_queue = $wpdb->prefix . 'clustova_aiw_bulk_queue';
		$logs = $wpdb->prefix . 'clustova_aiw_logs';
		$batch_jobs = $wpdb->prefix . 'clustova_aiw_batch_jobs';
		$humanizer_batch_jobs = $wpdb->prefix . 'clustova_aiw_humanizer_batch_jobs';
		$rewrite_queue = $wpdb->prefix . 'clustova_aiw_rewrite_queue';

		$sql1 = "CREATE TABLE {$bulk_queue} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			topic TEXT NOT NULL,
			content_type VARCHAR(50) DEFAULT 'blog_post',
			model_id VARCHAR(100) DEFAULT NULL,
			category_id BIGINT UNSIGNED DEFAULT 0,
			word_count INT DEFAULT 2000,
			status VARCHAR(20) DEFAULT 'pending',
			post_id BIGINT UNSIGNED DEFAULT NULL,
			error_message TEXT DEFAULT NULL,
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY status (status)
		) {$charset_collate};";

		$sql2 = "CREATE TABLE {$logs} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			level VARCHAR(20) DEFAULT 'info',
			message TEXT NOT NULL,
			context LONGTEXT DEFAULT NULL,
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY level (level),
			KEY created_at (created_at)
		) {$charset_collate};";

		$sql3 = "CREATE TABLE {$batch_jobs} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			job_id VARCHAR(255) NOT NULL,
			status VARCHAR(50) DEFAULT 'pending',
			queue_ids TEXT DEFAULT NULL,
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY job_id (job_id),
			KEY status (status)
		) {$charset_collate};";

		$sql4 = "CREATE TABLE {$humanizer_batch_jobs} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			job_id VARCHAR(255) NOT NULL,
			status VARCHAR(50) DEFAULT 'pending',
			queue_ids TEXT DEFAULT NULL,
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY job_id (job_id),
			KEY status (status)
		) {$charset_collate};";

		$sql5 = "CREATE TABLE {$rewrite_queue} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			object_id BIGINT UNSIGNED NOT NULL,
			object_type VARCHAR(20) NOT NULL DEFAULT 'post',
			object_title TEXT DEFAULT NULL,
			rewrite_mode VARCHAR(50) DEFAULT 'improve',
			tone VARCHAR(50) DEFAULT 'professional',
			target_word_count INT DEFAULT 800,
			update_title TINYINT(1) DEFAULT 0,
			update_excerpt TINYINT(1) DEFAULT 1,
			update_seo_meta TINYINT(1) DEFAULT 1,
			status VARCHAR(20) DEFAULT 'pending',
			clustova_job_id VARCHAR(255) DEFAULT NULL,
			error_message TEXT DEFAULT NULL,
			result_summary LONGTEXT DEFAULT NULL,
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY status (status),
			KEY clustova_job_id (clustova_job_id),
			KEY object_type (object_type),
			KEY object_id (object_id)
		) {$charset_collate};";

		dbDelta($sql1);
		dbDelta($sql2);
		dbDelta($sql3);
		dbDelta($sql4);
		dbDelta($sql5);
	}

	/**
	 * Remove third-party SEO plugin columns from the WooCommerce products list.
	 * These columns (RankMath, Yoast) make product rows excessively tall and add
	 * little value for auto-generated product descriptions.
	 *
	 * @param array<string,string> $columns
	 * @return array<string,string>
	 */
	public function remove_seo_columns_from_product_list(array $columns): array
	{
		unset($columns['rank_math_seo_details']); // RankMath
		unset($columns['wpseo-score']);            // Yoast SEO
		unset($columns['wpseo-score-readability']); // Yoast readability
		return $columns;
	}
}
