<?php

if (!defined('ABSPATH')) {
	exit;
}

?>

<div class="wrap clustova-aiw aiw-page">
	<div class="aiw-page-header">
		<h1 class="aiw-page-title"><span class="dashicons dashicons-database"></span>Bulk Topic Generator</h1>
		<p class="aiw-page-subtitle">Add multiple topics, validate inputs, and process in the background.</p>
	</div>
	<div class="clustova-aiw-card">
		<div class="aiw-card-header">
			<div>
				<p class="aiw-card-title"><span class="dashicons dashicons-list-view"></span>Add Topics</p>
				<p class="aiw-card-desc">Paste one topic per line (or comma-separated) and generate content via Clustova.</p>
			</div>
		</div>
		<div class="aiw-field" data-aiw-field="bulk_topics">
			<label for="aiw-bulk-topics"><span class="dashicons dashicons-edit"></span>Topics</label>
			<textarea id="aiw-bulk-topics" rows="8" class="large-text" placeholder="One topic per line"></textarea>
			<p class="aiw-topic-count" id="aiw-bulk-topic-count"></p>
			<p class="aiw-help"><span class="dashicons dashicons-lightbulb"></span>Tip: One topic per line (max 50).</p>
			<p class="aiw-field-error" data-aiw-error-for="aiw-bulk-topics"></p>
		</div>
		<div class="aiw-grid aiw-grid-4 aiw-mt-12">
			<div class="aiw-field" data-aiw-field="bulk_content_type">
				<label for="aiw-bulk-content-type"><span class="dashicons dashicons-media-document"></span>Content
					Type</label>
				<select id="aiw-bulk-content-type">
					<option value="blog_post" data-min="800" data-max="2500" data-suggested="1500" <?php selected($settings['defaults']['content_type'] ?? 'blog_post', 'blog_post'); ?>>Blog Post</option>
					<option value="tutorial" data-min="1000" data-max="3000" data-suggested="2000" <?php selected($settings['defaults']['content_type'] ?? 'blog_post', 'tutorial'); ?>>Tutorial</option>
					<option value="product_description" data-min="150" data-max="800" data-suggested="500" <?php selected($settings['defaults']['content_type'] ?? 'blog_post', 'product_description'); ?>>Product Description</option>
					<option value="news" data-min="300" data-max="1200" data-suggested="700" <?php selected($settings['defaults']['content_type'] ?? 'blog_post', 'news'); ?>>News Article</option>
					<option value="review" data-min="800" data-max="2500" data-suggested="1500" <?php selected($settings['defaults']['content_type'] ?? 'blog_post', 'review'); ?>>Review</option>
					<option value="comparison" data-min="1000" data-max="3000" data-suggested="2000" <?php selected($settings['defaults']['content_type'] ?? 'blog_post', 'comparison'); ?>>Comparison</option>
					<option value="howto" data-min="800" data-max="2500" data-suggested="1800" <?php selected($settings['defaults']['content_type'] ?? 'blog_post', 'howto'); ?>>How-To Guide</option>
					<option value="listicle" data-min="1000" data-max="3000" data-suggested="2000" <?php selected($settings['defaults']['content_type'] ?? 'blog_post', 'listicle'); ?>>Listicle</option>
					<option value="product" data-min="300" data-max="1200" data-suggested="800" <?php selected($settings['defaults']['content_type'] ?? 'blog_post', 'product'); ?>>Product Page</option>
					<option value="affiliate" data-min="1000" data-max="3000" data-suggested="2000" <?php selected($settings['defaults']['content_type'] ?? 'blog_post', 'affiliate'); ?>>Affiliate Content</option>
				</select>
				<p class="aiw-help" id="aiw-bulk-wordcount-help"></p>
				<p class="aiw-field-error" data-aiw-error-for="aiw-bulk-content-type"></p>
			</div>
			<div class="aiw-field" data-aiw-field="bulk_country">
				<label for="aiw-bulk-country"><span class="dashicons dashicons-location"></span>Country</label>
				<select id="aiw-bulk-country">
					<?php
					$clustova_aiw_all_countries = [
						'af' => 'Afghanistan', 'al' => 'Albania', 'dz' => 'Algeria', 'ad' => 'Andorra',
						'ao' => 'Angola', 'ag' => 'Antigua and Barbuda', 'ar' => 'Argentina', 'am' => 'Armenia',
						'au' => 'Australia', 'at' => 'Austria', 'az' => 'Azerbaijan', 'bs' => 'Bahamas',
						'bh' => 'Bahrain', 'bd' => 'Bangladesh', 'bb' => 'Barbados', 'by' => 'Belarus',
						'be' => 'Belgium', 'bz' => 'Belize', 'bj' => 'Benin', 'bt' => 'Bhutan',
						'bo' => 'Bolivia', 'ba' => 'Bosnia and Herzegovina', 'bw' => 'Botswana', 'br' => 'Brazil',
						'bn' => 'Brunei', 'bg' => 'Bulgaria', 'bf' => 'Burkina Faso', 'bi' => 'Burundi',
						'cv' => 'Cabo Verde', 'kh' => 'Cambodia', 'cm' => 'Cameroon', 'ca' => 'Canada',
						'cf' => 'Central African Republic', 'td' => 'Chad', 'cl' => 'Chile', 'cn' => 'China',
						'co' => 'Colombia', 'km' => 'Comoros', 'cg' => 'Congo', 'cr' => 'Costa Rica',
						'ci' => "Côte d'Ivoire", 'hr' => 'Croatia', 'cu' => 'Cuba', 'cy' => 'Cyprus',
						'cz' => 'Czech Republic', 'dk' => 'Denmark', 'dj' => 'Djibouti', 'dm' => 'Dominica',
						'do' => 'Dominican Republic', 'ec' => 'Ecuador', 'eg' => 'Egypt', 'sv' => 'El Salvador',
						'gq' => 'Equatorial Guinea', 'er' => 'Eritrea', 'ee' => 'Estonia', 'sz' => 'Eswatini',
						'et' => 'Ethiopia', 'fj' => 'Fiji', 'fi' => 'Finland', 'fr' => 'France',
						'ga' => 'Gabon', 'gm' => 'Gambia', 'ge' => 'Georgia', 'de' => 'Germany',
						'gh' => 'Ghana', 'gr' => 'Greece', 'gd' => 'Grenada', 'gt' => 'Guatemala',
						'gn' => 'Guinea', 'gw' => 'Guinea-Bissau', 'gy' => 'Guyana', 'ht' => 'Haiti',
						'hn' => 'Honduras', 'hk' => 'Hong Kong', 'hu' => 'Hungary', 'is' => 'Iceland',
						'in' => 'India',
						'id' => 'Indonesia', 'ir' => 'Iran', 'iq' => 'Iraq', 'ie' => 'Ireland',
						'il' => 'Israel', 'it' => 'Italy', 'jm' => 'Jamaica', 'jp' => 'Japan',
						'jo' => 'Jordan', 'kz' => 'Kazakhstan', 'ke' => 'Kenya', 'ki' => 'Kiribati',
						'kp' => 'North Korea', 'kr' => 'South Korea', 'kw' => 'Kuwait', 'kg' => 'Kyrgyzstan',
						'la' => 'Laos', 'lv' => 'Latvia', 'lb' => 'Lebanon', 'ls' => 'Lesotho',
						'lr' => 'Liberia', 'ly' => 'Libya', 'li' => 'Liechtenstein', 'lt' => 'Lithuania',
						'lu' => 'Luxembourg', 'mg' => 'Madagascar', 'mw' => 'Malawi', 'my' => 'Malaysia',
						'mv' => 'Maldives', 'ml' => 'Mali', 'mt' => 'Malta', 'mh' => 'Marshall Islands',
						'mr' => 'Mauritania', 'mu' => 'Mauritius', 'mx' => 'Mexico', 'fm' => 'Micronesia',
						'md' => 'Moldova', 'mc' => 'Monaco', 'mn' => 'Mongolia', 'me' => 'Montenegro',
						'ma' => 'Morocco', 'mz' => 'Mozambique', 'mm' => 'Myanmar', 'na' => 'Namibia',
						'nr' => 'Nauru', 'np' => 'Nepal', 'nl' => 'Netherlands', 'nz' => 'New Zealand',
						'ni' => 'Nicaragua', 'ne' => 'Niger', 'ng' => 'Nigeria', 'mk' => 'North Macedonia',
						'no' => 'Norway', 'om' => 'Oman', 'pk' => 'Pakistan', 'pw' => 'Palau',
						'ps' => 'Palestine', 'pa' => 'Panama', 'pg' => 'Papua New Guinea', 'py' => 'Paraguay',
						'pe' => 'Peru', 'ph' => 'Philippines', 'pl' => 'Poland', 'pt' => 'Portugal',
						'qa' => 'Qatar', 'ro' => 'Romania', 'ru' => 'Russia', 'rw' => 'Rwanda',
						'kn' => 'Saint Kitts and Nevis', 'lc' => 'Saint Lucia', 'vc' => 'Saint Vincent and the Grenadines', 'ws' => 'Samoa',
						'sm' => 'San Marino', 'st' => 'Sao Tome and Principe', 'sa' => 'Saudi Arabia', 'sn' => 'Senegal',
						'rs' => 'Serbia', 'sc' => 'Seychelles', 'sl' => 'Sierra Leone', 'sg' => 'Singapore',
						'sk' => 'Slovakia', 'si' => 'Slovenia', 'sb' => 'Solomon Islands', 'so' => 'Somalia',
						'za' => 'South Africa', 'ss' => 'South Sudan', 'es' => 'Spain', 'lk' => 'Sri Lanka',
						'sd' => 'Sudan', 'sr' => 'Suriname', 'se' => 'Sweden', 'ch' => 'Switzerland',
						'sy' => 'Syria', 'tw' => 'Taiwan', 'tj' => 'Tajikistan', 'tz' => 'Tanzania',
						'th' => 'Thailand', 'tl' => 'Timor-Leste', 'tg' => 'Togo', 'to' => 'Tonga',
						'tt' => 'Trinidad and Tobago', 'tn' => 'Tunisia', 'tr' => 'Turkey', 'tm' => 'Turkmenistan',
						'tv' => 'Tuvalu', 'ug' => 'Uganda', 'ua' => 'Ukraine', 'ae' => 'United Arab Emirates',
						'gb' => 'United Kingdom', 'us' => 'United States', 'uy' => 'Uruguay', 'uz' => 'Uzbekistan',
						'vu' => 'Vanuatu', 'va' => 'Vatican City', 've' => 'Venezuela', 'vn' => 'Vietnam',
						'ye' => 'Yemen', 'zm' => 'Zambia', 'zw' => 'Zimbabwe',
					];
					$clustova_aiw_default_country = $settings['defaults']['country'] ?? 'us';
					foreach ($clustova_aiw_all_countries as $clustova_aiw_code => $clustova_aiw_name):
					?>
					<option value="<?php echo esc_attr($clustova_aiw_code); ?>" <?php selected($clustova_aiw_default_country, $clustova_aiw_code); ?>><?php echo esc_html($clustova_aiw_name); ?> (<?php echo esc_html(strtoupper($clustova_aiw_code)); ?>)</option>
					<?php endforeach; ?>
				</select>
				<p class="aiw-field-error" data-aiw-error-for="aiw-bulk-country"></p>
			</div>
			<div class="aiw-field aiw-model-select" id="aiw-model-field" style="display:none">
				<label for="aiw-bulk-model"><span class="dashicons dashicons-database"></span>Model</label>
				<select id="aiw-bulk-model"></select>
				<p class="aiw-model-credits" id="aiw-bulk-model-credits" style="margin:4px 0 0;font-size:12px;color:#666;"></p>
				<p class="aiw-credits-estimate" id="aiw-bulk-credits-estimate" style="margin:4px 0 0;font-size:12px;color:#2271b1;font-weight:500;min-height:18px;"></p>
				<p class="aiw-field-error" data-aiw-error-for="aiw-bulk-model"></p>
			</div>
			<div class="aiw-field" data-aiw-field="bulk_word_count">
				<label for="aiw-bulk-wordcount"><span class="dashicons dashicons-editor-spellcheck"></span>Word
					Count</label>
				<input id="aiw-bulk-wordcount" type="number" min="150" max="3000" step="50"
					value="<?php echo esc_attr((string) $settings['defaults']['word_count']); ?>" />
				<p class="aiw-field-error" data-aiw-error-for="aiw-bulk-wordcount"></p>
			</div>
			<div class="aiw-field" data-aiw-field="bulk_include_faq">
				<label for="aiw-bulk-include-faq">FAQs</label>
				<label>
					<input id="aiw-bulk-include-faq" type="checkbox" value="1" <?php checked((bool) ($settings['defaults']['include_faq'] ?? true)); ?> />
					Include FAQs
				</label>
				<p class="aiw-help">FAQs are included only when they fit within the word limit.</p>
			</div>
			<div class="aiw-field" data-aiw-field="bulk_tone">
				<label for="aiw-bulk-tone">Tone</label>
				<select id="aiw-bulk-tone">
					<option value="professional" <?php selected($settings['defaults']['tone'] ?? 'professional', 'professional'); ?>>Professional</option>
					<option value="casual" <?php selected($settings['defaults']['tone'] ?? 'professional', 'casual'); ?>>Casual</option>
					<option value="friendly" <?php selected($settings['defaults']['tone'] ?? 'professional', 'friendly'); ?>>Friendly</option>
					<option value="authoritative" <?php selected($settings['defaults']['tone'] ?? 'professional', 'authoritative'); ?>>Authoritative</option>
				</select>
			</div>
			<div class="aiw-field" data-aiw-field="bulk_language">
				<label for="aiw-bulk-language"><span class="dashicons dashicons-translation"></span>Language</label>
				<select id="aiw-bulk-language">
					<?php
					$clustova_aiw_all_languages = [
						'af' => 'Afrikaans', 'sq' => 'Albanian', 'am' => 'Amharic', 'ar' => 'Arabic',
						'hy' => 'Armenian', 'az' => 'Azerbaijani', 'eu' => 'Basque', 'be' => 'Belarusian',
						'bn' => 'Bengali', 'bs' => 'Bosnian', 'bg' => 'Bulgarian', 'my' => 'Burmese',
						'ca' => 'Catalan', 'zh' => 'Chinese', 'hr' => 'Croatian', 'cs' => 'Czech',
						'da' => 'Danish', 'nl' => 'Dutch', 'en' => 'English', 'et' => 'Estonian',
						'fi' => 'Finnish', 'fr' => 'French', 'gl' => 'Galician', 'ka' => 'Georgian',
						'de' => 'German', 'el' => 'Greek', 'gu' => 'Gujarati', 'ht' => 'Haitian Creole',
						'ha' => 'Hausa', 'he' => 'Hebrew', 'hi' => 'Hindi', 'hu' => 'Hungarian',
						'is' => 'Icelandic', 'ig' => 'Igbo', 'id' => 'Indonesian', 'ga' => 'Irish',
						'it' => 'Italian', 'ja' => 'Japanese', 'jv' => 'Javanese', 'kn' => 'Kannada',
						'kk' => 'Kazakh', 'km' => 'Khmer', 'ko' => 'Korean', 'ku' => 'Kurdish',
						'ky' => 'Kyrgyz', 'lo' => 'Lao', 'la' => 'Latin', 'lv' => 'Latvian',
						'lt' => 'Lithuanian', 'lb' => 'Luxembourgish', 'mk' => 'Macedonian', 'mg' => 'Malagasy',
						'ms' => 'Malay', 'ml' => 'Malayalam', 'mt' => 'Maltese', 'mi' => 'Maori',
						'mr' => 'Marathi', 'mn' => 'Mongolian', 'ne' => 'Nepali', 'nb' => 'Norwegian',
						'ps' => 'Pashto', 'fa' => 'Persian', 'pl' => 'Polish', 'pt' => 'Portuguese',
						'pa' => 'Punjabi', 'ro' => 'Romanian', 'ru' => 'Russian', 'sm' => 'Samoan',
						'sr' => 'Serbian', 'st' => 'Sesotho', 'sn' => 'Shona', 'sd' => 'Sindhi',
						'si' => 'Sinhala', 'sk' => 'Slovak', 'sl' => 'Slovenian', 'so' => 'Somali',
						'es' => 'Spanish', 'su' => 'Sundanese', 'sw' => 'Swahili', 'sv' => 'Swedish',
						'tl' => 'Tagalog', 'tg' => 'Tajik', 'ta' => 'Tamil', 'te' => 'Telugu',
						'th' => 'Thai', 'tr' => 'Turkish', 'uk' => 'Ukrainian', 'ur' => 'Urdu',
						'uz' => 'Uzbek', 'vi' => 'Vietnamese', 'cy' => 'Welsh', 'xh' => 'Xhosa',
						'yi' => 'Yiddish', 'yo' => 'Yoruba', 'zu' => 'Zulu',
					];
					$clustova_aiw_default_language = $settings['defaults']['language'] ?? 'en';
					foreach ($clustova_aiw_all_languages as $clustova_aiw_lcode => $clustova_aiw_lname):
					?>
					<option value="<?php echo esc_attr($clustova_aiw_lcode); ?>" <?php selected($clustova_aiw_default_language, $clustova_aiw_lcode); ?>><?php echo esc_html($clustova_aiw_lname); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="aiw-field-error" data-aiw-error-for="aiw-bulk-language"></p>
			</div>
		</div>
		<div class="aiw-field aiw-mt-12" data-aiw-field="bulk_category">
			<label for="aiw-bulk-category"><span class="dashicons dashicons-category"></span>Category</label>
			<?php wp_dropdown_categories(['show_option_all' => '—', 'hide_empty' => 0, 'name' => 'aiw-bulk-category', 'id' => 'aiw-bulk-category', 'selected' => (int) $settings['defaults']['category_id']]); ?>
			<p class="aiw-field-error" data-aiw-error-for="aiw-bulk-category"></p>
		</div>
		<div class="aiw-card-header aiw-mt-16">
			<div>
				<p class="aiw-card-title"><span class="dashicons dashicons-editor-code"></span>Settings</p>
				<p class="aiw-card-desc">Content generation settings are managed in <a href="<?php echo esc_url(admin_url('admin.php?page=clustova-settings&tab=defaults')); ?>">Settings → Defaults</a>.</p>
			</div>
		</div>
		<div class="aiw-btn-group aiw-mt-16">
			<button type="button" class="button button-primary" id="aiw-bulk-add"><span
					class="dashicons dashicons-plus-alt2"></span>Add to Queue</button>
			<span id="aiw-bulk-status" class="aiw-text-muted"></span>
		</div>
	</div>

	<div class="clustova-aiw-card">
		<div class="aiw-card-header">
			<div>
				<p class="aiw-card-title"><span class="dashicons dashicons-portfolio"></span>Queue</p>
				<p class="aiw-card-desc">Monitor queued topics and manage processing.</p>
			</div>
		</div>
		<div class="aiw-grid aiw-grid-4">
			<div class="aiw-field">
				<label for="aiw-queue-status-filter"><span class="dashicons dashicons-filter"></span>Status</label>
				<select id="aiw-queue-status-filter">
					<option value="">All</option>
					<option value="pending">Pending</option>
					<option value="processing">Processing</option>
					<option value="completed">Completed</option>
					<option value="failed">Failed</option>
					<option value="cancelled">Cancelled</option>
				</select>
			</div>
			<div class="aiw-field">
				<label for="aiw-queue-type-filter"><span class="dashicons dashicons-media-document"></span>Type</label>
				<select id="aiw-queue-type-filter">
					<option value="">All Types</option>
					<option value="blog_post">Blog Post</option>
					<option value="tutorial">Tutorial</option>
					<option value="product_description">Product Description</option>
					<option value="news">News Article</option>
					<option value="review">Review</option>
					<option value="comparison">Comparison</option>
					<option value="howto">How-To Guide</option>
					<option value="listicle">Listicle</option>
					<option value="product">Product Page</option>
					<option value="affiliate">Affiliate Content</option>
				</select>
			</div>
			<div class="aiw-field">
				<label for="aiw-queue-page-size"><span class="dashicons dashicons-editor-table"></span>Per Page</label>
				<select id="aiw-queue-page-size">
					<option value="25">25</option>
					<option value="50" selected>50</option>
					<option value="100">100</option>
					<option value="200">200</option>
				</select>
			</div>
			<div class="aiw-field">
				<label><span class="dashicons dashicons-admin-tools"></span>Bulk Actions</label>
				<div class="aiw-btn-group">
					<button type="button" class="button aiw-btn-danger" id="aiw-queue-bulk-delete"><span
							class="dashicons dashicons-trash"></span>Delete</button>
				</div>
			</div>
		</div>
		<div class="aiw-pagination aiw-mt-12">
			<button type="button" class="button aiw-btn-icon" id="aiw-queue-prev"><span
					class="dashicons dashicons-arrow-left-alt2"></span></button>
			<span id="aiw-queue-page" class="aiw-text-muted"></span>
			<button type="button" class="button aiw-btn-icon" id="aiw-queue-next"><span
					class="dashicons dashicons-arrow-right-alt2"></span></button>
		</div>
		<table class="widefat striped" id="aiw-queue-table">
			<thead>
				<tr>
					<th style="width:40px;"><input type="checkbox" id="aiw-queue-select-all" /></th>
					<th><span class="dashicons dashicons-edit"></span> Topic</th>
					<th><span class="dashicons dashicons-media-document"></span> Type</th>
					<th><span class="dashicons dashicons-clock"></span> Date</th>
					<th><span class="dashicons dashicons-yes-alt"></span> Status</th>
					<th><span class="dashicons dashicons-admin-tools"></span> Actions</th>
				</tr>
			</thead>
			<tbody></tbody>
		</table>
	</div>
	<div id="aiw-notices" class="aiw-notices"></div>
</div>
