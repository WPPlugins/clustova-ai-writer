<?php

if (!defined('ABSPATH')) {
	exit;
}

final class Clustova_AI_Writer_Post_Generator
{
	private Clustova_AI_Writer_Settings $settings;
	private Clustova_AI_Writer_Clustova_API $api;
	private Clustova_AI_Writer_HTML_Formatter $html;
	private Clustova_AI_Writer_Tag_Extractor $tags;
	private Clustova_AI_Writer_RankMath_Integration $rankmath;

	public function __construct(Clustova_AI_Writer_Settings $settings)
	{
		$this->settings = $settings;
		$this->api = new Clustova_AI_Writer_Clustova_API($settings);
		$this->html = new Clustova_AI_Writer_HTML_Formatter();
		$this->tags = new Clustova_AI_Writer_Tag_Extractor();
		$this->rankmath = new Clustova_AI_Writer_RankMath_Integration();
		add_action('wp_head', [$this, 'output_schema']);
	}

	public function generate_post(array $args): array
	{
		$topic = sanitize_text_field((string) ($args['topic'] ?? ''));
		if ($topic === '') {
			return ['ok' => false, 'error' => 'Topic is required.'];
		}

		$settings = $this->settings->get_all();
		$content_type = sanitize_key((string) ($args['content_type'] ?? $settings['defaults']['content_type'] ?? 'tutorial'));
		if ($content_type === '') {
			$content_type = 'tutorial';
		}
		$word_count = (int) ($args['word_count'] ?? $settings['defaults']['word_count'] ?? 2000);
		$category_id = (int) ($args['category_id'] ?? $settings['defaults']['category_id'] ?? 0);
		$post_status = (string) ($args['post_status'] ?? $settings['defaults']['post_status'] ?? 'draft');
		$post_status = in_array($post_status, ['draft', 'pending', 'future'], true) ? $post_status : 'draft';
		$scheduled_date = sanitize_text_field((string) ($args['scheduled_date'] ?? $settings['defaults']['scheduled_date'] ?? ''));
		$language = sanitize_text_field((string) ($args['language'] ?? $settings['defaults']['language'] ?? 'en'));
		$country = sanitize_key((string) ($args['country'] ?? $settings['defaults']['country'] ?? 'us'));
		$include_faq = (bool) ($args['include_faq'] ?? $settings['defaults']['include_faq'] ?? true);

		$focus_keyword = sanitize_text_field((string) ($args['focus_keyword'] ?? ''));
		if ($focus_keyword === '') {
			$focus_keyword = $topic;
		}

		$serp_enabled = (bool) ($settings['serp']['enabled'] ?? true);
		$humanize_enabled = (bool) ($settings['humanize']['enabled'] ?? false);
		$humanize_tone = sanitize_key((string) ($settings['humanize']['tone'] ?? 'professional'));

		// Override from args if specified
		if (isset($args['serp_enabled'])) {
			$serp_enabled = (bool) $args['serp_enabled'];
		}
		if (isset($args['humanize_enabled'])) {
			$humanize_enabled = (bool) $args['humanize_enabled'];
		}

		Clustova_AI_Writer_Logger::log('info', 'Generating post via Clustova API', [
			'topic' => $topic,
			'content_type' => $content_type,
			'word_count' => $word_count,
			'serp_enabled' => $serp_enabled,
			'humanize_enabled' => $humanize_enabled,
		]);

		// Call Clustova API
		$result = $this->api->generate_content([
			'topic' => $topic,
			'content_type' => $content_type,
			'word_count' => $word_count,
			'focus_keyword' => $focus_keyword,
			'language' => $language,
			'country' => $country,
			'model_id' => sanitize_text_field((string) ($args['model_id'] ?? $settings['defaults']['model_id'] ?? '')),
			'serp_enabled' => $serp_enabled,
			'humanize_enabled' => $humanize_enabled,
			'tone' => $humanize_tone,
			'include_faq' => $include_faq,
		]);

		if (empty($result['ok'])) {
			Clustova_AI_Writer_Logger::log('error', 'Clustova API generation failed', ['error' => $result['error'] ?? 'Unknown']);
			return ['ok' => false, 'error' => $result['error'] ?? 'Generation failed'];
		}

		$ai_data = $result['data'];

		// Record usage
		$this->settings->record_usage('clustova', $ai_data['model_used'] ?? 'unknown', [
			'credits_used' => $ai_data['credits_used'] ?? 0,
			'word_count' => $ai_data['word_count'] ?? 0,
		]);

		// Create WordPress post
		$created = $this->create_post_from_ai_data($ai_data, [
			'topic' => $topic,
			'content_type' => $content_type,
			'category_id' => $category_id,
			'post_status' => $post_status,
			'scheduled_date' => $scheduled_date ?? '',
			'include_faq' => $include_faq,
		]);

		if (empty($created['ok'])) {
			return $created;
		}

		Clustova_AI_Writer_Logger::log('info', 'Post generated', ['post_id' => (int) $created['post_id'], 'topic' => $topic]);

		return [
			'ok' => true,
			'post_id' => (int) $created['post_id'],
			'edit_url' => get_edit_post_link((int) $created['post_id'], 'raw'),
			'model_used' => $ai_data['model_used'] ?? 'unknown',
			'word_count' => $ai_data['word_count'] ?? 0,
			'credits_used' => $ai_data['credits_used'] ?? 0,
		];
	}

	public function create_post_from_ai_data(array $data, array $args): array
	{
		$topic = sanitize_text_field((string) ($args['topic'] ?? ''));
		$content_type = sanitize_key((string) ($args['content_type'] ?? 'tutorial'));
		$category_id = (int) ($args['category_id'] ?? 0);
		$post_status = (string) ($args['post_status'] ?? 'draft');
		$post_status = in_array($post_status, ['draft', 'pending', 'future'], true) ? $post_status : 'draft';
		$scheduled_date = (string) ($args['scheduled_date'] ?? '');
		$post_author = (int) ($args['post_author'] ?? get_current_user_id());
		$include_faq = (bool) ($args['include_faq'] ?? true);

		$post_title = sanitize_text_field((string) ($data['post_title'] ?? $topic));
		$raw_content = (string) ($data['post_content'] ?? $data['raw_content'] ?? $data['content'] ?? $data['generated_content'] ?? $data['humanized_content'] ?? '');
		$raw_content = $this->clean_json_artifacts($raw_content);
		$post_content = $raw_content !== '' ? $this->html->sanitize_html($raw_content) : '';
		$tag_names = $this->tags->normalize_tags($data['tags'] ?? $data['tag_names'] ?? []);
		$schema_type = $this->normalize_schema_type((string) ($data['schema_type'] ?? 'Article'), $content_type);

		$seo = [
			'focus_keyword' => (string) ($data['focus_keyword'] ?? $data['focusKeyword'] ?? $data['seo_focus_keyword'] ?? $topic),
			'meta_description' => (string) ($data['meta_description'] ?? $data['metaDescription'] ?? $data['description'] ?? ''),
			'seo_title' => (string) ($data['seo_title'] ?? $data['seoTitle'] ?? $data['title'] ?? $post_title),
			'og_description' => (string) ($data['og_description'] ?? $data['ogDescription'] ?? ''),
			'twitter_description' => (string) ($data['twitter_description'] ?? $data['twitterDescription'] ?? ''),
			'schema_type' => $schema_type,
		];

		$json_ld_schema = $this->generate_json_ld_schema($post_title, $seo, $content_type, $post_content, $include_faq);

		$use_woocommerce = in_array($content_type, ['product_description', 'product'], true)
			&& class_exists('WooCommerce');

		$postarr = [
			'post_title'  => $post_title,
			'post_content' => $post_content,
			'post_status' => $post_status,
			'post_type'   => $use_woocommerce ? 'product' : 'post',
			'post_author' => $post_author > 0 ? $post_author : get_current_user_id(),
		];

		if (!empty($data['post_slug'])) {
			$postarr['post_name'] = sanitize_title((string) $data['post_slug']);
		}
		// post_category only applies to the 'post' post type
		if ($category_id > 0 && !$use_woocommerce) {
			$postarr['post_category'] = [$category_id];
		}

		if ($scheduled_date !== '') {
			$timestamp = strtotime($scheduled_date);
			if ($timestamp && $timestamp > current_time('timestamp')) {
				$postarr['post_status'] = 'future';
				$postarr['post_date'] = gmdate('Y-m-d H:i:s', $timestamp);
				$postarr['post_date_gmt'] = gmdate('Y-m-d H:i:s', $timestamp);
			}
		}

		$post_id = wp_insert_post(wp_slash($postarr), true);

		if (is_wp_error($post_id)) {
			Clustova_AI_Writer_Logger::log('error', 'wp_insert_post returned WP_Error', [
				'error' => $post_id->get_error_message(),
				'topic' => $topic,
			]);
			return ['ok' => false, 'error' => 'Failed to create post: ' . $post_id->get_error_message()];
		}

		if (empty($post_id) || $post_id === 0) {
			Clustova_AI_Writer_Logger::log('error', 'wp_insert_post returned 0', [
				'topic' => $topic,
				'postarr' => array_diff_key($postarr, ['post_content' => '']),
			]);
			return ['ok' => false, 'error' => 'Failed to create post. WordPress returned an invalid post ID.'];
		}

		// Fallback: extract tags from focus keyword if AI didn't provide any
		if (empty($tag_names) && !empty($seo['focus_keyword'])) {
			$keywords = array_filter(array_map('trim', preg_split('/[\s\-,\/|]+/', strtolower($seo['focus_keyword']))));
			$keywords = array_filter($keywords, function($w) { return strlen($w) > 3; });
			$tag_names = array_values(array_unique($keywords));
			if ($use_woocommerce) {
				$tag_names[] = 'product';
			}
		}

		if (!empty($tag_names)) {
			$tag_taxonomy = $use_woocommerce ? 'product_tag' : 'post_tag';
			$tag_ids = [];
			foreach ($tag_names as $tag) {
				$term = wp_insert_term(sanitize_text_field($tag), $tag_taxonomy);
				if (!is_wp_error($term)) {
					$tag_ids[] = (int) $term['term_id'];
				} elseif (isset($term->error_data['term_exists'])) {
					$tag_ids[] = (int) $term->error_data['term_exists'];
				}
			}
			if (!empty($tag_ids)) {
				wp_set_object_terms((int) $post_id, $tag_ids, $tag_taxonomy, false);
			}
		}

		if ($use_woocommerce) {
			update_post_meta((int) $post_id, '_regular_price', '');
			update_post_meta((int) $post_id, '_price', '');
			update_post_meta((int) $post_id, '_visibility', 'visible');
			update_post_meta((int) $post_id, '_stock_status', 'instock');
		} elseif ($category_id > 0) {
			wp_set_post_categories((int) $post_id, [$category_id], false);
		}

		$this->apply_seo_metadata((int) $post_id, $seo);

		// Store metadata
		if (!empty($data['serp_data']) || !empty($data['serpData'])) {
			$serp_raw = $data['serp_data'] ?? $data['serpData'] ?? '';
			update_post_meta((int) $post_id, '_aiw_serp_data', wp_slash(is_string($serp_raw) ? $serp_raw : wp_json_encode($serp_raw)));
		}
		if (!empty($data['original_content'])) {
			update_post_meta((int) $post_id, '_aiw_original_content', wp_slash($data['original_content']));
		}
		if (!empty($data['model_used'])) {
			update_post_meta((int) $post_id, '_aiw_model_used', sanitize_text_field((string) $data['model_used']));
		}
		if (!empty($data['word_count'])) {
			update_post_meta((int) $post_id, '_aiw_word_count', (int) $data['word_count']);
		}
		if (!empty($data['credits_used'])) {
			update_post_meta((int) $post_id, '_aiw_credits_used', (int) $data['credits_used']);
		}
		if (!empty($json_ld_schema)) {
			update_post_meta((int) $post_id, '_clustova_schema', wp_slash($json_ld_schema));
		}

		return ['ok' => true, 'post_id' => (int) $post_id];
	}

	private function apply_seo_metadata(int $post_id, array $seo): void
	{
		$this->rankmath->apply($post_id, $seo);

		if (!defined('WPSEO_VERSION') && !function_exists('wpseo_init')) {
			return;
		}

		$focus = sanitize_text_field((string) ($seo['focus_keyword'] ?? ''));
		$desc = sanitize_text_field((string) ($seo['meta_description'] ?? ''));
		$title = sanitize_text_field((string) ($seo['seo_title'] ?? ''));
		$og = sanitize_text_field((string) ($seo['og_description'] ?? ''));
		$schema = sanitize_text_field((string) ($seo['schema_type'] ?? 'Article'));

		if ($focus !== '') {
			update_post_meta($post_id, '_yoast_wpseo_focuskw', $focus);
		}
		if ($desc !== '') {
			update_post_meta($post_id, '_yoast_wpseo_metadesc', $desc);
		}
		if ($title !== '') {
			update_post_meta($post_id, '_yoast_wpseo_title', $title);
		}
		if ($og !== '') {
			update_post_meta($post_id, '_yoast_wpseo_opengraph-description', $og);
		}
		if ($schema !== '') {
			$yoast_schema_type = $this->to_yoast_schema_type($schema);
			update_post_meta($post_id, '_yoast_wpseo_schema_page_type', $yoast_schema_type);
		}

		update_post_meta($post_id, '_yoast_wpseo_meta-robots-noindex', '2');
		update_post_meta($post_id, '_yoast_wpseo_meta-robots-nofollow', '2');
	}

	private function to_yoast_schema_type(string $schema): string
	{
		$s = strtolower(trim($schema));
		$map = [
			'article' => 'Article',
			'blogposting' => 'Article',
			'howto' => 'HowTo',
			'product' => 'Product',
		];
		return $map[$s] ?? 'Article';
	}

	private function normalize_schema_type(string $schema, string $content_type): string
	{
		$schema = trim($schema);
		$allowed = ['Article', 'BlogPosting', 'HowTo', 'Product'];
		if (in_array($schema, $allowed, true)) {
			return $schema;
		}
		if ($content_type === 'tutorial') {
			return 'HowTo';
		}
		if (in_array($content_type, ['review', 'product_description'], true)) {
			return 'Product';
		}
		return 'Article';
	}

	private function generate_json_ld_schema(string $title, array $seo, string $content_type, string $post_content = '', bool $include_faq = true): string
	{
		$schema_type = $seo['schema_type'] ?? 'Article';
		$focus_keyword = $seo['focus_keyword'] ?? '';
		$meta_desc = $seo['meta_description'] ?? '';

		$site_name = get_bloginfo('name');
		$site_url = get_bloginfo('url');
		$date = current_time('c');
		$logo_url = function_exists('get_site_icon_url') ? (string) get_site_icon_url() : '';

		$schema = [];

		if (in_array($schema_type, ['HowTo', 'howto'], true)) {
			$schema = [
				'@type' => 'HowTo',
				'name' => $title,
				'description' => $meta_desc,
			];
			if ($focus_keyword !== '') {
				$schema['keywords'] = $focus_keyword;
			}
		} elseif (in_array($schema_type, ['Product', 'product'], true)) {
			$schema = [
				'@type' => 'Product',
				'name' => $title,
				'description' => $meta_desc,
			];
		} else {
			$schema = [
				'@type' => in_array($content_type, ['news'], true) ? 'NewsArticle' : 'Article',
				'headline' => $title,
				'description' => $meta_desc,
				'inLanguage' => get_bloginfo('language'),
				'datePublished' => $date,
				'dateModified' => $date,
				'author' => [
					'@type' => 'Organization',
					'name' => $site_name,
					'url' => $site_url,
				],
				'publisher' => [
					'@type' => 'Organization',
					'name' => $site_name,
					'logo' => [
						'@type' => 'ImageObject',
						'url' => $logo_url,
					],
				],
			];
			if ($focus_keyword !== '') {
				$schema['keywords'] = $focus_keyword;
			}
		}

		// Append a FAQPage when the body contains a parseable FAQ section.
		$faqs = $this->extract_faqs($post_content);
		if ($include_faq && count($faqs) >= 2) {
			$faq_entities = [];
			foreach ($faqs as $faq) {
				$faq_entities[] = [
					'@type' => 'Question',
					'name' => $faq['q'],
					'acceptedAnswer' => [
						'@type' => 'Answer',
						'text' => $faq['a'],
					],
				];
			}
			$graph = [
				'@context' => 'https://schema.org',
				'@graph' => [
					$schema,
					[
						'@type' => 'FAQPage',
						'mainEntity' => $faq_entities,
					],
				],
			];
			$json = wp_json_encode($graph, JSON_UNESCAPED_UNICODE);
			return empty($json) ? '' : $json;
		}

		$schema = array_merge(['@context' => 'https://schema.org'], $schema);
		$json = wp_json_encode($schema, JSON_UNESCAPED_UNICODE);
		if (empty($json)) {
			return '';
		}

		return $json;
	}

	/**
	 * Extract FAQ question/answer pairs from generated HTML.
	 * Finds an FAQ section heading, then pulls each H3 question and the text
	 * after it up to the next heading. Returns [] when no FAQ section exists.
	 *
	 * @return array<int, array{q: string, a: string}>
	 */
	private function extract_faqs(string $html): array
	{
		if ($html === '') {
			return [];
		}
		if (!preg_match('/<h[23][^>]*>\s*(?:frequently asked questions|faqs?|common questions)[^<]*<\/h[23]>/i', $html, $m, PREG_OFFSET_CAPTURE)) {
			return [];
		}
		$start = (int) $m[0][1] + strlen($m[0][0]);
		$section = substr($html, $start);
		if (preg_match('/<h2[^>]*>/i', $section, $nm, PREG_OFFSET_CAPTURE)) {
			$section = substr($section, 0, (int) $nm[0][1]);
		}
		$faqs = [];
		if (preg_match_all('/<h3[^>]*>(.*?)<\/h3>(.*?)(?=<h3[^>]*>|$)/is', $section, $matches, PREG_SET_ORDER)) {
			foreach ($matches as $mm) {
				$q = trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags($mm[1])));
				$a = trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags($mm[2])));
				if ($q !== '' && strlen($a) > 15) {
					$faqs[] = ['q' => $q, 'a' => $a];
				}
			}
		}
		return $faqs;
	}

	public function output_schema(): void
	{
		if (!is_singular(['post', 'product'])) {
			return;
		}
		$post_id = get_the_ID();
		if (empty($post_id)) {
			return;
		}
		$raw = get_post_meta((int) $post_id, '_clustova_schema', true);
		if (empty($raw)) {
			return;
		}
		// Strip legacy script-tag wrapper if stored with one.
		if (strpos(trim($raw), '<script') === 0 || strpos($raw, '<script') !== false) {
			$raw = (string) preg_replace('/<script[^>]*>|<\/script>|<!--[^>]*-->/i', '', $raw);
		}
		$data = json_decode(trim($raw), true);
		if (empty($data) || !is_array($data)) {
			return;
		}
		echo '<script type="application/ld+json">' . wp_json_encode($data, JSON_UNESCAPED_UNICODE) . "</script>\n";
	}

	private function clean_json_artifacts(string $html): string
	{
		// Strip JSON-LD script blocks (schema handled separately)
		$html = (string) preg_replace('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>.*?<\/script>/is', '', $html);
		// Strip visible JSON-LD in paragraph tags
		$html = (string) preg_replace('/<p[^>]*>\s*\{[^}]*"@context"[^}]*"@type"[^}]*\}\s*<\/p>/is', '', $html);
		
		if (stripos($html, '\\n') === false && stripos($html, '\\t') === false && stripos($html, '\\"') === false) {
			return $html;
		}

		$code_blocks = [];
		$html = preg_replace_callback(
			'~<pre[^>]*>.*?</pre>~s',
			function($m) use (&$code_blocks) {
				$placeholder = '<!--PROTECTED_CODE_BLOCK_' . count($code_blocks) . '-->';
				$cleaned_block = str_replace(
					['\\n', '\\r', '\\t', '\\"', "\\'"],
					["\n", '', "\t", '"', "'"],
					$m[0]
				);
				$code_blocks[] = $cleaned_block;
				return $placeholder;
			},
			$html
		);

		$replacements = [
			'\\n' => "\n",
			'\\r' => '',
			'\\t' => ' ',
			'\\"' => '"',
			"\\'" => "'",
		];

		$html = str_replace(array_keys($replacements), array_values($replacements), $html);
		$html = preg_replace('/\n{3,}/', "\n\n", $html);
		$html = preg_replace('/[ \t]+/', ' ', $html);

		foreach ($code_blocks as $i => $block) {
			$html = str_replace('<!--PROTECTED_CODE_BLOCK_' . $i . '-->', $block, $html);
		}

		return $html;
	}
}
