<?php

if (!defined('ABSPATH')) {
	exit;
}

final class Clustova_AI_Writer_Admin_Menu
{
	private Clustova_AI_Writer_Settings $settings;
	private array $pages = [];
	private array $hooks = [];

	public function __construct(Clustova_AI_Writer_Settings $settings)
	{
		$this->settings = $settings;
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
	}

	public function enqueue_assets(string $hook_suffix): void
	{
		if (!in_array($hook_suffix, $this->hooks, true)) {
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

		if (str_contains($hook_suffix, 'clustova-generator')) {
			wp_enqueue_script('clustova-aiw-bulk-generator', CLUSTOVA_AIW_PLUGIN_URL . 'admin/assets/js/bulk-generator.js', ['clustova-aiw-admin-base'], CLUSTOVA_AIW_VERSION, true);
		}
		if (str_contains($hook_suffix, 'clustova-settings')) {
			wp_enqueue_script('clustova-aiw-settings', CLUSTOVA_AIW_PLUGIN_URL . 'admin/assets/js/settings.js', ['clustova-aiw-admin-base'], CLUSTOVA_AIW_VERSION, true);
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

	private function render_view(string $view_slug): void
	{
		if (!current_user_can('manage_options')) {
			wp_die( esc_html__( 'Unauthorized', 'clustova-ai-writer' ) );
		}
		$settings = $this->settings->get_all();
		$queue = (new Clustova_AI_Writer_Bulk_Processor($this->settings, new Clustova_AI_Writer_Post_Generator($this->settings)))->list_queue(50);
		include CLUSTOVA_AIW_PLUGIN_DIR . 'admin/views/' . $view_slug . '.php';
	}
}
