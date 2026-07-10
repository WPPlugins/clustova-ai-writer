<?php
if (!defined('ABSPATH')) {
	exit;
}

$clustova_aiw_queued_count = 0;
if (
	isset($_GET['clustova_queued'], $_GET['clustova_rewrite_notice_nonce'])
	&& wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['clustova_rewrite_notice_nonce'])), 'clustova_aiw_rewrite_notice')
) {
	$clustova_aiw_queued_count = absint(wp_unslash($_GET['clustova_queued']));
}

$clustova_aiw_rewrite_filters = isset($rewrite_filters) && is_array($rewrite_filters) ? $rewrite_filters : [];
$clustova_aiw_search = (string) ($clustova_aiw_rewrite_filters['search'] ?? '');
$clustova_aiw_status = (string) ($clustova_aiw_rewrite_filters['status'] ?? '');
$clustova_aiw_date = (string) ($clustova_aiw_rewrite_filters['date'] ?? '');
$clustova_aiw_per_page = isset($rewrite_per_page) ? (int) $rewrite_per_page : 25;
$clustova_aiw_current_page = isset($rewrite_current_page) ? (int) $rewrite_current_page : 1;
$clustova_aiw_total_pages = isset($rewrite_total_pages) ? (int) $rewrite_total_pages : 1;
$clustova_aiw_total_items = isset($rewrite_total_items) ? (int) $rewrite_total_items : count($rewrite_queue);
$clustova_aiw_page_base_args = [
	'page' => 'clustova-rewrite-queue',
	'aiw_rewrite_search' => $clustova_aiw_search,
	'aiw_rewrite_date' => $clustova_aiw_date,
	'aiw_rewrite_status' => $clustova_aiw_status,
	'aiw_rewrite_per_page' => $clustova_aiw_per_page,
	'clustova_rewrite_filters_nonce' => wp_create_nonce('clustova_aiw_rewrite_filters'),
];
$clustova_aiw_page_base_args = array_filter($clustova_aiw_page_base_args, static function ($value): bool {
	return $value !== '';
});
$clustova_aiw_status_icons = [
	'pending' => 'dashicons-clock',
	'processing' => 'dashicons-update',
	'completed' => 'dashicons-yes-alt',
	'failed' => 'dashicons-dismiss',
	'cancelled' => 'dashicons-minus',
];
$clustova_aiw_status_counts = [
	'pending' => 0,
	'processing' => 0,
	'completed' => 0,
	'failed' => 0,
];
foreach ($rewrite_queue as $clustova_aiw_count_item) {
	$clustova_aiw_count_status = (string) ($clustova_aiw_count_item['status'] ?? 'pending');
	if (isset($clustova_aiw_status_counts[$clustova_aiw_count_status])) {
		$clustova_aiw_status_counts[$clustova_aiw_count_status]++;
	}
}
?>
<div class="wrap clustova-aiw aiw-page">
	<div class="aiw-page-header">
		<h1 class="aiw-page-title"><span class="dashicons dashicons-update"></span><?php esc_html_e('Rewrite Queue', 'clustova-ai-writer'); ?></h1>
		<p class="aiw-page-subtitle"><?php esc_html_e('Track bulk post and product rewrites while Clustova processes them in the background.', 'clustova-ai-writer'); ?></p>
	</div>

	<div id="aiw-notices" class="aiw-notices"></div>

	<?php if ($clustova_aiw_queued_count > 0) : ?>
		<div class="notice notice-success">
			<p>
				<span class="dashicons dashicons-yes-alt"></span>
				<?php
				/* translators: %d: Number of queued rewrite items. */
				echo esc_html(sprintf(__('%d item(s) queued for rewrite. Background processing has started automatically.', 'clustova-ai-writer'), $clustova_aiw_queued_count));
				?>
			</p>
		</div>
	<?php endif; ?>

	<div class="clustova-aiw-card">
		<div class="aiw-card-header">
			<div>
				<p class="aiw-card-title"><span class="dashicons dashicons-filter"></span><?php esc_html_e('Find Rewrites', 'clustova-ai-writer'); ?></p>
				<p class="aiw-card-desc"><?php esc_html_e('Filter by product or post name, creation date, and processing status.', 'clustova-ai-writer'); ?></p>
			</div>
			<div class="aiw-btn-group">
				<button type="button" class="button aiw-btn-icon" id="aiw-refresh-rewrite-queue" title="<?php esc_attr_e('Refresh queue', 'clustova-ai-writer'); ?>" aria-label="<?php esc_attr_e('Refresh queue', 'clustova-ai-writer'); ?>">
					<span class="dashicons dashicons-update"></span>
				</button>
				<button type="button" class="button aiw-btn-icon" id="aiw-process-rewrite-queue" title="<?php esc_attr_e('Process stalled items', 'clustova-ai-writer'); ?>" aria-label="<?php esc_attr_e('Process stalled items', 'clustova-ai-writer'); ?>">
					<span class="dashicons dashicons-controls-play"></span>
				</button>
			</div>
		</div>

		<form method="get" class="aiw-rewrite-filters">
			<input type="hidden" name="page" value="clustova-rewrite-queue">
			<?php wp_nonce_field('clustova_aiw_rewrite_filters', 'clustova_rewrite_filters_nonce', false); ?>
			<div class="aiw-grid aiw-grid-4">
				<div class="aiw-field">
					<label for="aiw-rewrite-search"><span class="dashicons dashicons-search"></span><?php esc_html_e('Product or post name', 'clustova-ai-writer'); ?></label>
					<input id="aiw-rewrite-search" type="search" name="aiw_rewrite_search" value="<?php echo esc_attr($clustova_aiw_search); ?>" placeholder="<?php esc_attr_e('Search queue items', 'clustova-ai-writer'); ?>">
				</div>
				<div class="aiw-field">
					<label for="aiw-rewrite-date"><span class="dashicons dashicons-calendar-alt"></span><?php esc_html_e('Date', 'clustova-ai-writer'); ?></label>
					<input id="aiw-rewrite-date" type="date" name="aiw_rewrite_date" value="<?php echo esc_attr($clustova_aiw_date); ?>">
				</div>
				<div class="aiw-field">
					<label for="aiw-rewrite-status"><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Status', 'clustova-ai-writer'); ?></label>
					<select id="aiw-rewrite-status" name="aiw_rewrite_status">
						<option value=""><?php esc_html_e('All statuses', 'clustova-ai-writer'); ?></option>
						<option value="pending" <?php selected($clustova_aiw_status, 'pending'); ?>><?php esc_html_e('Pending', 'clustova-ai-writer'); ?></option>
						<option value="processing" <?php selected($clustova_aiw_status, 'processing'); ?>><?php esc_html_e('Processing', 'clustova-ai-writer'); ?></option>
						<option value="completed" <?php selected($clustova_aiw_status, 'completed'); ?>><?php esc_html_e('Completed', 'clustova-ai-writer'); ?></option>
						<option value="failed" <?php selected($clustova_aiw_status, 'failed'); ?>><?php esc_html_e('Failed', 'clustova-ai-writer'); ?></option>
						<option value="cancelled" <?php selected($clustova_aiw_status, 'cancelled'); ?>><?php esc_html_e('Cancelled', 'clustova-ai-writer'); ?></option>
					</select>
				</div>
				<div class="aiw-field">
					<label for="aiw-rewrite-per-page"><span class="dashicons dashicons-editor-table"></span><?php esc_html_e('Per page', 'clustova-ai-writer'); ?></label>
					<select id="aiw-rewrite-per-page" name="aiw_rewrite_per_page">
						<option value="10" <?php selected($clustova_aiw_per_page, 10); ?>>10</option>
						<option value="25" <?php selected($clustova_aiw_per_page, 25); ?>>25</option>
						<option value="50" <?php selected($clustova_aiw_per_page, 50); ?>>50</option>
						<option value="100" <?php selected($clustova_aiw_per_page, 100); ?>>100</option>
					</select>
				</div>
			</div>
			<div class="aiw-btn-group aiw-mt-16">
				<button type="submit" class="button button-primary"><span class="dashicons dashicons-filter"></span><?php esc_html_e('Apply', 'clustova-ai-writer'); ?></button>
				<a class="button aiw-btn-icon" href="<?php echo esc_url(admin_url('admin.php?page=clustova-rewrite-queue')); ?>" title="<?php esc_attr_e('Clear filters', 'clustova-ai-writer'); ?>" aria-label="<?php esc_attr_e('Clear filters', 'clustova-ai-writer'); ?>"><span class="dashicons dashicons-dismiss"></span></a>
			</div>
		</form>
	</div>

	<div class="clustova-aiw-card">
		<div class="aiw-card-header">
			<div>
				<p class="aiw-card-title"><span class="dashicons dashicons-list-view"></span><?php esc_html_e('Rewrite Jobs', 'clustova-ai-writer'); ?></p>
				<p class="aiw-card-desc"><?php esc_html_e('Background jobs update automatically. Product price, SKU, stock, variations, shipping, and attributes are never changed.', 'clustova-ai-writer'); ?></p>
			</div>
			<div class="aiw-rewrite-stats">
				<span class="aiw-badge aiw-badge-pending"><span class="dashicons dashicons-clock"></span><?php echo esc_html((string) $clustova_aiw_status_counts['pending']); ?></span>
				<span class="aiw-badge aiw-badge-processing"><span class="dashicons dashicons-update"></span><?php echo esc_html((string) $clustova_aiw_status_counts['processing']); ?></span>
				<span class="aiw-badge aiw-badge-completed"><span class="dashicons dashicons-yes-alt"></span><?php echo esc_html((string) $clustova_aiw_status_counts['completed']); ?></span>
				<span class="aiw-badge aiw-badge-failed"><span class="dashicons dashicons-dismiss"></span><?php echo esc_html((string) $clustova_aiw_status_counts['failed']); ?></span>
			</div>
		</div>

		<div class="aiw-pagination aiw-flex-between">
			<span class="aiw-text-muted">
				<?php
				printf(
					/* translators: 1: Current page. 2: Total pages. 3: Total item count. */
					esc_html__('Page %1$d of %2$d · %3$d item(s)', 'clustova-ai-writer'),
					(int) $clustova_aiw_current_page,
					(int) $clustova_aiw_total_pages,
					(int) $clustova_aiw_total_items
				);
				?>
			</span>
			<div class="aiw-btn-group">
				<?php
				$clustova_aiw_prev_url = add_query_arg(array_merge($clustova_aiw_page_base_args, ['paged' => max(1, $clustova_aiw_current_page - 1)]), admin_url('admin.php'));
				$clustova_aiw_next_url = add_query_arg(array_merge($clustova_aiw_page_base_args, ['paged' => min($clustova_aiw_total_pages, $clustova_aiw_current_page + 1)]), admin_url('admin.php'));
				?>
				<a class="button aiw-btn-icon <?php echo $clustova_aiw_current_page <= 1 ? 'disabled' : ''; ?>" href="<?php echo esc_url($clustova_aiw_current_page <= 1 ? '#' : $clustova_aiw_prev_url); ?>" title="<?php esc_attr_e('Previous page', 'clustova-ai-writer'); ?>" aria-label="<?php esc_attr_e('Previous page', 'clustova-ai-writer'); ?>"><span class="dashicons dashicons-arrow-left-alt2"></span></a>
				<a class="button aiw-btn-icon <?php echo $clustova_aiw_current_page >= $clustova_aiw_total_pages ? 'disabled' : ''; ?>" href="<?php echo esc_url($clustova_aiw_current_page >= $clustova_aiw_total_pages ? '#' : $clustova_aiw_next_url); ?>" title="<?php esc_attr_e('Next page', 'clustova-ai-writer'); ?>" aria-label="<?php esc_attr_e('Next page', 'clustova-ai-writer'); ?>"><span class="dashicons dashicons-arrow-right-alt2"></span></a>
			</div>
		</div>

		<table class="widefat striped" id="aiw-rewrite-queue-table">
			<thead>
				<tr>
					<th><span class="dashicons dashicons-products"></span><?php esc_html_e('Item', 'clustova-ai-writer'); ?></th>
					<th><span class="dashicons dashicons-media-document"></span><?php esc_html_e('Type', 'clustova-ai-writer'); ?></th>
					<th><span class="dashicons dashicons-edit"></span><?php esc_html_e('Rewrite', 'clustova-ai-writer'); ?></th>
					<th><span class="dashicons dashicons-calendar-alt"></span><?php esc_html_e('Date', 'clustova-ai-writer'); ?></th>
					<th><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Status', 'clustova-ai-writer'); ?></th>
					<th><span class="dashicons dashicons-database"></span><?php esc_html_e('Clustova Job', 'clustova-ai-writer'); ?></th>
					<th><span class="dashicons dashicons-admin-tools"></span><?php esc_html_e('Actions', 'clustova-ai-writer'); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if (empty($rewrite_queue)) : ?>
					<tr>
						<td colspan="7">
							<div class="aiw-empty-state">
								<span class="dashicons dashicons-search"></span>
								<p><?php esc_html_e('No rewrite jobs match these filters.', 'clustova-ai-writer'); ?></p>
							</div>
						</td>
					</tr>
				<?php else : ?>
					<?php foreach ($rewrite_queue as $clustova_aiw_queue_item) : ?>
						<?php
						$clustova_aiw_item_status = (string) ($clustova_aiw_queue_item['status'] ?? 'pending');
						$clustova_aiw_status_icon = $clustova_aiw_status_icons[$clustova_aiw_item_status] ?? 'dashicons-marker';
						$clustova_aiw_created = (string) ($clustova_aiw_queue_item['created_at'] ?? '');
						$clustova_aiw_updated = (string) ($clustova_aiw_queue_item['updated_at'] ?? '');
						?>
						<tr>
							<td>
								<strong><?php echo esc_html((string) ($clustova_aiw_queue_item['object_title'] ?? '')); ?></strong>
								<?php if (!empty($clustova_aiw_queue_item['error_message'])) : ?>
									<br><span class="aiw-field-error"><?php echo esc_html((string) $clustova_aiw_queue_item['error_message']); ?></span>
								<?php endif; ?>
							</td>
							<td><span class="aiw-badge aiw-badge-muted"><?php echo esc_html((string) ($clustova_aiw_queue_item['object_type'] ?? '')); ?></span></td>
							<td>
								<strong><?php echo esc_html(ucwords(str_replace('_', ' ', (string) ($clustova_aiw_queue_item['rewrite_mode'] ?? '')))); ?></strong>
								<br><span class="aiw-description"><?php echo esc_html(ucfirst((string) ($clustova_aiw_queue_item['tone'] ?? 'professional'))); ?> · <?php echo esc_html((string) ((int) ($clustova_aiw_queue_item['target_word_count'] ?? 0))); ?> <?php esc_html_e('words', 'clustova-ai-writer'); ?></span>
							</td>
							<td>
								<?php echo esc_html($clustova_aiw_created !== '' ? mysql2date(get_option('date_format'), $clustova_aiw_created) : ''); ?>
								<?php if ($clustova_aiw_updated !== '') : ?>
									<br><span class="aiw-description"><?php echo esc_html(mysql2date(get_option('time_format'), $clustova_aiw_updated)); ?></span>
								<?php endif; ?>
							</td>
							<td><span class="aiw-badge aiw-badge-<?php echo esc_attr($clustova_aiw_item_status); ?>"><span class="dashicons <?php echo esc_attr($clustova_aiw_status_icon); ?>"></span><?php echo esc_html($clustova_aiw_item_status); ?></span></td>
							<td>
								<?php if (!empty($clustova_aiw_queue_item['clustova_job_id'])) : ?>
									<code class="aiw-mono"><?php echo esc_html((string) $clustova_aiw_queue_item['clustova_job_id']); ?></code>
								<?php else : ?>
									<span class="aiw-description"><?php esc_html_e('Not created yet', 'clustova-ai-writer'); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<div class="aiw-table-actions">
									<?php if (!empty($clustova_aiw_queue_item['edit_url'])) : ?>
										<a class="button aiw-btn-icon" href="<?php echo esc_url((string) $clustova_aiw_queue_item['edit_url']); ?>" title="<?php esc_attr_e('Edit item', 'clustova-ai-writer'); ?>" aria-label="<?php esc_attr_e('Edit item', 'clustova-ai-writer'); ?>"><span class="dashicons dashicons-edit"></span></a>
									<?php endif; ?>
									<button type="button" class="button aiw-btn-icon aiw-btn-danger aiw-delete-rewrite-item" data-id="<?php echo esc_attr((string) $clustova_aiw_queue_item['id']); ?>" title="<?php esc_attr_e('Delete queue item', 'clustova-ai-writer'); ?>" aria-label="<?php esc_attr_e('Delete queue item', 'clustova-ai-writer'); ?>"><span class="dashicons dashicons-trash"></span></button>
								</div>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<div class="aiw-pagination aiw-flex-between aiw-mt-16">
			<span class="aiw-text-muted">
				<?php
				printf(
					/* translators: 1: Current page. 2: Total pages. */
					esc_html__('Page %1$d of %2$d', 'clustova-ai-writer'),
					(int) $clustova_aiw_current_page,
					(int) $clustova_aiw_total_pages
				);
				?>
			</span>
			<div class="aiw-btn-group">
				<a class="button aiw-btn-icon <?php echo $clustova_aiw_current_page <= 1 ? 'disabled' : ''; ?>" href="<?php echo esc_url($clustova_aiw_current_page <= 1 ? '#' : $clustova_aiw_prev_url); ?>" title="<?php esc_attr_e('Previous page', 'clustova-ai-writer'); ?>" aria-label="<?php esc_attr_e('Previous page', 'clustova-ai-writer'); ?>"><span class="dashicons dashicons-arrow-left-alt2"></span></a>
				<a class="button aiw-btn-icon <?php echo $clustova_aiw_current_page >= $clustova_aiw_total_pages ? 'disabled' : ''; ?>" href="<?php echo esc_url($clustova_aiw_current_page >= $clustova_aiw_total_pages ? '#' : $clustova_aiw_next_url); ?>" title="<?php esc_attr_e('Next page', 'clustova-ai-writer'); ?>" aria-label="<?php esc_attr_e('Next page', 'clustova-ai-writer'); ?>"><span class="dashicons dashicons-arrow-right-alt2"></span></a>
			</div>
		</div>
	</div>
</div>
