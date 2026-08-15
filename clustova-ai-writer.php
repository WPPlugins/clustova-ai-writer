<?php
/**
 * Plugin Name: Clustova AI Writer
 * Plugin URI:  https://wordpress.org/plugins/clustova-ai-writer
 * Description: AI-powered content generation integrated with Clustova platform. Generate SEO-optimized articles with SERP intelligence.
 * Version: 2.1.17
 * Author: Clustova
 * Author URI: https://clustova.com
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.3
 * Requires PHP: 7.4
 * Text Domain: clustova-ai-writer
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
	exit;
}

define('CLUSTOVA_AIW_VERSION', '2.1.17');
define('CLUSTOVA_AIW_PLUGIN_FILE', __FILE__);
define('CLUSTOVA_AIW_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CLUSTOVA_AIW_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once CLUSTOVA_AIW_PLUGIN_DIR . 'includes/class-plugin-core.php';

function clustova_aiw_activate(): void
{
	Clustova_AI_Writer_Plugin_Core::instance()->activate();
}

function clustova_aiw_deactivate(): void
{
	Clustova_AI_Writer_Plugin_Core::instance()->deactivate();
}

register_activation_hook(CLUSTOVA_AIW_PLUGIN_FILE, 'clustova_aiw_activate');
register_deactivation_hook(CLUSTOVA_AIW_PLUGIN_FILE, 'clustova_aiw_deactivate');

function clustova_aiw_bootstrap(): void
{
	Clustova_AI_Writer_Plugin_Core::instance();
}

add_action('plugins_loaded', 'clustova_aiw_bootstrap');
