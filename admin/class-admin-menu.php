<?php

if (!defined('ABSPATH')) {
	exit;
}

final class Clustova_AI_Writer_Admin_Menu
{
	private Clustova_AI_Writer_Settings $settings;
	private Clustova_AI_Writer_Rewrite_Manager $rewrite_manager;
	private array $pages = [];
	private array $hooks = [];

	public function __construct(Clustova_AI_Writer_Settings $settings, Clustova_AI_Writer_Rewrite_Manager $rewrite_manager)
	{
		$this->settings = $settings;
		$this->rewrite_manager = $rewrite_manager;
		add_action('admin_menu', [$this, 'register_menu']);
		add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
	}

	public function init_pages(
		Clustova_AI_Writer_Settings_Page $settings_page
	): void {
		$this->pages = [
			$settings_page,
		];
	}

	public function register_menu(): void
	{
		if (!current_user_can('manage_options')) {
			return;
		}
		$this->hooks[] = add_menu_page(
			'Clustova AI Writer',
			'Clustova AI',
			'manage_options',
			'clustova-settings',
			[$this, 'render_settings'],
			'dashicons-edit-page',
			58
		);

		$this->hooks[] = add_submenu_page(
			'clustova-settings',
			'Settings',
			'Settings',
			'manage_options',
			'clustova-settings',
			[$this, 'render_settings']
		);
		$this->hooks[] = add_submenu_page(
			'clustova-settings',
			'Content Generator',
			'Content Generator',
			'manage_options',
			'clustova-generator',
			[$this, 'render_bulk']
		);
		$this->hooks[] = add_submenu_page(
			'clustova-settings',
			'Rewrite Queue',
			'Rewrite Queue',
			'manage_options',
			'clustova-rewrite-queue',
			[$this, 'render_rewrite_queue']
		);
	}

	public function enqueue_assets(string $hook_suffix): void
	{
		$screen = function_exists('get_current_screen') ? get_current_screen() : null;
		$is_rewrite_list = $screen && $screen->base === 'edit' && in_array($screen->post_type, ['post', 'product'], true);
		/**
		 * Allow trusted admin integrations to reuse AI Writer's rewrite modal.
		 *
		 * @param bool        $enabled     Whether rewrite assets should load.
		 * @param object|null $screen      Current WordPress screen.
		 * @param string      $hook_suffix Current admin page hook suffix.
		 */
		$rewrite_assets_enabled = (bool) apply_filters('clustova_aiw_rewrite_assets_enabled', $is_rewrite_list, $screen, $hook_suffix);
		if (!in_array($hook_suffix, $this->hooks, true) && !$rewrite_assets_enabled) {
			return;
		}
		wp_enqueue_style('clustova-aiw-admin', CLUSTOVA_AIW_PLUGIN_URL . 'admin/assets/css/admin-style.css', [], CLUSTOVA_AIW_VERSION);
		
		$all_settings = $this->settings->get_all();
		$base = [
			'restUrl' => esc_url_raw(rest_url('clustova-aiw/v1/')),
			'nonce' => wp_create_nonce('wp_rest'),
			'hasApiKey' => $this->settings->has_api_key(),
			'apiUrl' => $all_settings['api']['url'] ?? '',
		];
		wp_enqueue_script('clustova-aiw-admin-base', CLUSTOVA_AIW_PLUGIN_URL . 'admin/assets/js/admin-base.js', ['wp-api-fetch'], CLUSTOVA_AIW_VERSION, true);
		wp_localize_script('clustova-aiw-admin-base', 'ClustovaAIW', $base);

		if ($rewrite_assets_enabled) {
			wp_enqueue_script('clustova-aiw-rewrite-actions', CLUSTOVA_AIW_PLUGIN_URL . 'admin/assets/js/rewrite-actions.js', ['clustova-aiw-admin-base'], CLUSTOVA_AIW_VERSION, true);
		}
		if (false !== strpos($hook_suffix, 'clustova-generator')) {
			wp_enqueue_script('clustova-aiw-bulk-generator', CLUSTOVA_AIW_PLUGIN_URL . 'admin/assets/js/bulk-generator.js', ['clustova-aiw-admin-base'], CLUSTOVA_AIW_VERSION, true);
		}
		if (false !== strpos($hook_suffix, 'clustova-settings')) {
			wp_enqueue_script('clustova-aiw-settings', CLUSTOVA_AIW_PLUGIN_URL . 'admin/assets/js/settings.js', ['clustova-aiw-admin-base'], CLUSTOVA_AIW_VERSION, true);
		}
		if (false !== strpos($hook_suffix, 'clustova-rewrite-queue')) {
			wp_enqueue_script('clustova-aiw-rewrite-queue', CLUSTOVA_AIW_PLUGIN_URL . 'admin/assets/js/rewrite-queue.js', ['clustova-aiw-admin-base'], CLUSTOVA_AIW_VERSION, true);
		}
	}

	public function render_settings(): void
	{
		$this->render_view('settings');
	}

	public function render_bulk(): void
	{
		$this->render_view('generator');
	}

	public function render_rewrite_queue(): void
	{
		$this->render_view('rewrite-queue');
	}

	private function render_view(string $view_slug): void
	{
		if (!current_user_can('manage_options')) {
			wp_die( esc_html__( 'Unauthorized', 'clustova-ai-writer' ) );
		}
		$settings = $this->settings->get_all();
		$queue = (new Clustova_AI_Writer_Bulk_Processor($this->settings, new Clustova_AI_Writer_Post_Generator($this->settings)))->list_queue(50);
		$rewrite_filters = ['search' => '', 'status' => '', 'date' => ''];
		$rewrite_per_page = 25;
		$rewrite_current_page = 1;
		if (
			isset($_GET['clustova_rewrite_filters_nonce'])
			&& wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['clustova_rewrite_filters_nonce'])), 'clustova_aiw_rewrite_filters')
		) {
			$rewrite_filters = [
				'search' => isset($_GET['aiw_rewrite_search']) ? sanitize_text_field(wp_unslash($_GET['aiw_rewrite_search'])) : '',
				'status' => isset($_GET['aiw_rewrite_status']) ? sanitize_key(wp_unslash($_GET['aiw_rewrite_status'])) : '',
				'date' => isset($_GET['aiw_rewrite_date']) ? sanitize_text_field(wp_unslash($_GET['aiw_rewrite_date'])) : '',
			];
			$rewrite_per_page = isset($_GET['aiw_rewrite_per_page']) ? absint(wp_unslash($_GET['aiw_rewrite_per_page'])) : 25;
			$rewrite_current_page = isset($_GET['paged']) ? max(1, absint(wp_unslash($_GET['paged']))) : 1;
		}
		$rewrite_per_page = in_array($rewrite_per_page, [10, 25, 50, 100], true) ? $rewrite_per_page : 25;
		$rewrite_total_items = $this->rewrite_manager->count_queue($rewrite_filters);
		$rewrite_total_pages = max(1, (int) ceil($rewrite_total_items / $rewrite_per_page));
		$rewrite_current_page = min($rewrite_current_page, $rewrite_total_pages);
		$rewrite_offset = ($rewrite_current_page - 1) * $rewrite_per_page;
		$rewrite_queue = $this->rewrite_manager->list_queue($rewrite_per_page, $rewrite_filters, $rewrite_offset);
		include CLUSTOVA_AIW_PLUGIN_DIR . 'admin/views/' . $view_slug . '.php';
	}
}
