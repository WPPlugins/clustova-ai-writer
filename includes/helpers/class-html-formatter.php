<?php

if (!defined('ABSPATH')) {
	exit;
}

final class Clustova_AI_Writer_HTML_Formatter {
	public function sanitize_html(string $html): string {
		$html = (string) $html;
		$html = $this->clean_escape_sequences($html);
		$html = $this->convert_markdown_fences_to_html($html);
		$html = $this->ensure_pre_code_blocks($html);
		$html = $this->remove_first_h1($html);
		$html = $this->ensure_h2_ids($html);
		return wp_kses_post($html);
	}

	private function clean_escape_sequences(string $html): string {
		// Remove literal \n, \r, \t that appear in the content (not within code blocks)
		// First, protect code blocks
		$code_blocks = [];
		$html = preg_replace_callback(
			'~<pre>.*?</pre>~s',
			function($m) use (&$code_blocks) {
				$placeholder = '<!--CODE_BLOCK_' . count($code_blocks) . '-->';
				$code_blocks[] = $m[0];
				return $placeholder;
			},
			$html
		);

		// Clean escape sequences outside code blocks
		$html = str_replace(['\\n', '\\r', '\\t'], ["\n", '', ' '], $html);

		// Remove excessive newlines
		$html = preg_replace('/\n{3,}/', "\n\n", $html);

		// Restore code blocks
		foreach ($code_blocks as $i => $block) {
			$html = str_replace('<!--CODE_BLOCK_' . $i . '-->', $block, $html);
		}

		return $html;
	}

	private function convert_markdown_fences_to_html(string $html): string {
		return (string) preg_replace_callback(
			'~```\s*([a-zA-Z0-9_-]+)?\s*\R([\s\S]*?)\R```~',
			function (array $m): string {
				$lang = strtolower(trim((string) ($m[1] ?? '')));
				$code = (string) ($m[2] ?? '');
				$code = rtrim($code, "\r\n");
				$escaped = esc_html($code);
				$attr = $lang !== '' ? ' class="language-' . esc_attr($lang) . '"' : '';
				return '<pre><code' . $attr . '>' . $escaped . '</code></pre>';
			},
			$html
		);
	}

	private function ensure_pre_code_blocks(string $html): string {
		return (string) preg_replace(
			'~<pre>\s*<code(?!\s[^>]*class=)[^>]*>~i',
			'<pre><code class="language-text">',
			$html
		);
	}

	private function remove_first_h1(string $html): string {
		// Remove the first H1 heading from content to avoid duplicate titles
		// WordPress uses post_title as the main H1, so content shouldn't have another H1
		return preg_replace('/<h1(\s[^>]*)?>.*?<\/h1>/is', '', $html, 1);
	}

	private function ensure_h2_ids(string $html): string {
		return preg_replace_callback(
			'/<h2(\s[^>]*)?>(.*?)<\/h2>/is',
			function (array $m): string {
				$attrs = $m[1] ?? '';
				$inner = $m[2] ?? '';
				if (stripos($attrs, ' id=') !== false) {
					return '<h2' . $attrs . '>' . $inner . '</h2>';
				}
				$text = wp_strip_all_tags($inner);
				$slug = sanitize_title($text);
				if ($slug === '') {
					$slug = 'section-' . wp_generate_password(6, false, false);
				}
				return '<h2' . $attrs . ' id="' . esc_attr($slug) . '">' . $inner . '</h2>';
			},
			$html
		);
	}
}
