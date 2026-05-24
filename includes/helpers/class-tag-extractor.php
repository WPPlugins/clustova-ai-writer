<?php

if (!defined('ABSPATH')) {
	exit;
}

final class Clustova_AI_Writer_Tag_Extractor {
	public function normalize_tags($tags): array {
		if (!is_array($tags)) {
			return [];
		}
		$out = [];
		foreach ($tags as $t) {
			$t = sanitize_text_field((string) $t);
			if ($t === '') {
				continue;
			}
			$out[] = $t;
		}
		return array_values(array_unique($out));
	}
}

