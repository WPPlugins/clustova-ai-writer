<?php

if (!defined('ABSPATH')) {
	exit;
}

final class Clustova_AI_Writer_RankMath_Integration {
	public function apply(int $post_id, array $seo): void {
		$focus = sanitize_text_field((string) ($seo['focus_keyword'] ?? ''));
		$desc = sanitize_text_field((string) ($seo['meta_description'] ?? ''));
		$title = sanitize_text_field((string) ($seo['seo_title'] ?? ''));
		$og = sanitize_text_field((string) ($seo['og_description'] ?? ''));
		$tw = sanitize_text_field((string) ($seo['twitter_description'] ?? ''));
		$schema = sanitize_text_field((string) ($seo['schema_type'] ?? 'Article'));
		$snippet = $this->to_rankmath_snippet_type($schema);

		update_post_meta($post_id, 'rank_math_focus_keyword', $focus);
		update_post_meta($post_id, 'rank_math_description', $desc);
		update_post_meta($post_id, 'rank_math_title', $title);
		update_post_meta($post_id, 'rank_math_og_description', $og);
		update_post_meta($post_id, 'rank_math_twitter_description', $tw);
		update_post_meta($post_id, 'rank_math_robots', 'index,follow');
		update_post_meta($post_id, 'rank_math_rich_snippet', $snippet);
	}

	private function to_rankmath_snippet_type(string $schema): string {
		$s = strtolower(trim($schema));
		$map = [
			'article' => 'article',
			'blogposting' => 'article',
			'blog_posting' => 'article',
			'blog-posting' => 'article',
			'blog_post' => 'article',
			'blogpost' => 'article',
			'howto' => 'howto',
			'how_to' => 'howto',
			'product' => 'product',
		];
		return $map[$s] ?? 'article';
	}
}
