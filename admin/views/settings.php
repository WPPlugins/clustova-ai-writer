<?php

if (!defined('ABSPATH')) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$clustova_aiw_nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
$tab = isset($_GET['tab']) ? sanitize_key((string) $_GET['tab']) : 'api';
// phpcs:enable WordPress.Security.NonceVerification.Recommended
$tabs = [
	'api' => ['label' => 'Clustova API', 'icon' => 'dashicons-admin-network'],
	'defaults' => ['label' => 'Default Settings', 'icon' => 'dashicons-admin-generic'],
	'usage' => ['label' => 'Usage Stats', 'icon' => 'dashicons-chart-bar'],
];
if (!isset($tabs[$tab])) {
	$tab = 'api'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch
}

$clustova_aiw_has_api_key = $this->settings->has_api_key();
?>
<div class="wrap clustova-aiw">
	<h1>Clustova AI Writer Settings</h1>
	<nav class="nav-tab-wrapper">
		<?php foreach ($tabs as $clustova_aiw_k => $clustova_aiw_t): ?>
			<a class="nav-tab <?php echo $tab === $clustova_aiw_k ? 'nav-tab-active' : ''; ?>"
				href="<?php echo esc_url(wp_nonce_url(admin_url('admin.php?page=clustova-settings&tab=' . $clustova_aiw_k), 'clustova_settings_tabs')); ?>">
				<span class="dashicons <?php echo esc_attr($clustova_aiw_t['icon']); ?>"></span>
				<?php echo esc_html($clustova_aiw_t['label']); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<div class="clustova-card" style="margin-top: 20px; padding: 20px; background: #fff; border: 1px solid #ccc;">
		<?php if ($tab === 'api'): ?>
			<h2>API Configuration</h2>
			<p>Connect to your Clustova account. Get your Site API Key from <a href="https://clustova.com/sites" target="_blank">Clustova Dashboard → Sites</a>.</p>
			<div style="margin-top:20px;padding:16px 20px;background:linear-gradient(135deg,#667eea,#764ba2);border-radius:10px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
				<div>
					<strong style="color:#fff;font-size:15px">🚀 New to Clustova?</strong>
					<p style="color:rgba(255,255,255,0.85);margin:4px 0 0;font-size:13px">Create your free account and start generating AI-powered content in minutes.</p>
				</div>
				<a href="https://clustova.com/auth" target="_blank" style="display:inline-flex;align-items:center;gap:6px;background:#fff;color:#667eea;padding:10px 22px;border-radius:8px;font-weight:600;font-size:14px;text-decoration:none;white-space:nowrap;transition:all 0.2s" onmouseover="this.style.transform='translateY(-1px)';this.style.boxShadow='0 4px 12px rgba(0,0,0,0.2)'" onmouseout="this.style.transform='';this.style.boxShadow=''">
					Sign Up Free →
				</a>
			</div>
			
			<table class="form-table">
				<tr>
					<th><label for="cl-api-key">Site API Key</label></th>
					<td>
						<input type="password" id="cl-api-key" class="regular-text" value="<?php echo esc_attr($settings['api']['key'] ?? ''); ?>" placeholder="<?php echo $clustova_aiw_has_api_key ? '••••••••••••' : 'Enter your API key'; ?>">
						<p class="description">Found in Clustova Dashboard → Sites → Your Site → API Key</p>
					</td>
				</tr>
			</table>
			<p>
				<button type="button" class="button" id="cl-test-connection">Test Connection</button>
				<button type="button" class="button button-primary" id="cl-save-api">Save Settings</button>
			</p>
			<div id="cl-test-result" style="margin-top: 10px;"></div>

		<?php elseif ($tab === 'defaults'): ?>
			<h2>Default Settings</h2>
			<p>These defaults are used when creating new content.</p>
			
			<?php
			$clustova_aiw_content_types = [
				'blog_post' => ['label' => 'Blog Post', 'min' => 800, 'max' => 2500, 'suggested' => 1500],
				'tutorial' => ['label' => 'Tutorial', 'min' => 1000, 'max' => 3000, 'suggested' => 2000],
				'product_description' => ['label' => 'Product Description', 'min' => 150, 'max' => 800, 'suggested' => 500],
				'news' => ['label' => 'News Article', 'min' => 300, 'max' => 1200, 'suggested' => 700],
				'review' => ['label' => 'Review', 'min' => 800, 'max' => 2500, 'suggested' => 1500],
				'comparison' => ['label' => 'Comparison', 'min' => 1000, 'max' => 3000, 'suggested' => 2000],
				'howto' => ['label' => 'How-To Guide', 'min' => 800, 'max' => 2500, 'suggested' => 1800],
				'listicle' => ['label' => 'Listicle', 'min' => 1000, 'max' => 3000, 'suggested' => 2000],
				'product' => ['label' => 'Product Page', 'min' => 300, 'max' => 1200, 'suggested' => 800],
				'affiliate' => ['label' => 'Affiliate Content', 'min' => 1000, 'max' => 3000, 'suggested' => 2000],
			];
			$clustova_aiw_categories = get_categories(['hide_empty' => false]);
			?>
			
			<table class="form-table">
				<tr>
					<th><label for="cl-default-content-type">Content Type</label></th>
					<td>
						<select id="cl-default-content-type">
							<?php foreach ($clustova_aiw_content_types as $clustova_aiw_ival => $clustova_aiw_rule): ?>
							<option value="<?php echo esc_attr($clustova_aiw_ival); ?>" data-min="<?php echo esc_attr((string) $clustova_aiw_rule['min']); ?>" data-max="<?php echo esc_attr((string) $clustova_aiw_rule['max']); ?>" data-suggested="<?php echo esc_attr((string) $clustova_aiw_rule['suggested']); ?>" <?php selected($settings['defaults']['content_type'] ?? 'blog_post', $clustova_aiw_ival); ?>>
								<?php echo esc_html($clustova_aiw_rule['label']); ?>
							</option>
							<?php endforeach; ?>
						</select>
						<p class="description" id="cl-default-word-count-help"></p>
					</td>
				</tr>
				<tr>
					<th><label for="cl-default-country">Country</label></th>
					<td>
						<select id="aiw-default-country">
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
								'in' => 'India', 'id' => 'Indonesia', 'ir' => 'Iran', 'iq' => 'Iraq',
								'ie' => 'Ireland', 'il' => 'Israel', 'it' => 'Italy', 'jm' => 'Jamaica',
								'jp' => 'Japan', 'jo' => 'Jordan', 'kz' => 'Kazakhstan', 'ke' => 'Kenya',
								'ki' => 'Kiribati', 'kp' => 'North Korea', 'kr' => 'South Korea', 'kw' => 'Kuwait',
								'kg' => 'Kyrgyzstan', 'la' => 'Laos', 'lv' => 'Latvia', 'lb' => 'Lebanon',
								'ls' => 'Lesotho', 'lr' => 'Liberia', 'ly' => 'Libya', 'li' => 'Liechtenstein',
								'lt' => 'Lithuania', 'lu' => 'Luxembourg', 'mg' => 'Madagascar', 'mw' => 'Malawi',
								'my' => 'Malaysia', 'mv' => 'Maldives', 'ml' => 'Mali', 'mt' => 'Malta',
								'mh' => 'Marshall Islands', 'mr' => 'Mauritania', 'mu' => 'Mauritius', 'mx' => 'Mexico',
								'fm' => 'Micronesia', 'md' => 'Moldova', 'mc' => 'Monaco', 'mn' => 'Mongolia',
								'me' => 'Montenegro', 'ma' => 'Morocco', 'mz' => 'Mozambique', 'mm' => 'Myanmar',
								'na' => 'Namibia', 'nr' => 'Nauru', 'np' => 'Nepal', 'nl' => 'Netherlands',
								'nz' => 'New Zealand', 'ni' => 'Nicaragua', 'ne' => 'Niger', 'ng' => 'Nigeria',
								'mk' => 'North Macedonia', 'no' => 'Norway', 'om' => 'Oman', 'pk' => 'Pakistan',
								'pw' => 'Palau', 'ps' => 'Palestine', 'pa' => 'Panama', 'pg' => 'Papua New Guinea',
								'py' => 'Paraguay', 'pe' => 'Peru', 'ph' => 'Philippines', 'pl' => 'Poland',
								'pt' => 'Portugal', 'qa' => 'Qatar', 'ro' => 'Romania', 'ru' => 'Russia',
								'rw' => 'Rwanda', 'kn' => 'Saint Kitts and Nevis', 'lc' => 'Saint Lucia',
								'vc' => 'Saint Vincent and the Grenadines', 'ws' => 'Samoa', 'sm' => 'San Marino',
								'st' => 'Sao Tome and Principe', 'sa' => 'Saudi Arabia', 'sn' => 'Senegal',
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
					</td>
				</tr>
				<tr>
					<th><label for="cl-default-word-count">Word Count</label></th>
					<td>
						<input type="number" id="cl-default-word-count" value="<?php echo esc_attr($settings['defaults']['word_count'] ?? 1500); ?>" min="150" max="3000" step="50">
					</td>
				</tr>
				<tr>
					<th><label for="cl-default-include-faq">FAQs</label></th>
					<td>
						<label>
							<input type="checkbox" id="cl-default-include-faq" value="1" <?php checked((bool) ($settings['defaults']['include_faq'] ?? true)); ?>>
							Include FAQ section when it fits within the selected word limit
						</label>
					</td>
				</tr>
				<tr>
					<th><label for="cl-default-language">Language</label></th>
					<td>
						<select id="cl-default-language">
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
					</td>
				</tr>
				<tr>
					<th><label for="cl-default-tone">Tone</label></th>
					<td>
						<select id="cl-default-tone">
							<option value="professional" <?php selected($settings['defaults']['tone'] ?? 'professional', 'professional'); ?>>Professional</option>
							<option value="casual" <?php selected($settings['defaults']['tone'] ?? 'professional', 'casual'); ?>>Casual</option>
							<option value="friendly" <?php selected($settings['defaults']['tone'] ?? 'professional', 'friendly'); ?>>Friendly</option>
							<option value="authoritative" <?php selected($settings['defaults']['tone'] ?? 'professional', 'authoritative'); ?>>Authoritative</option>
						</select>
					</td>
				</tr>
				<tr>
					<th><label for="cl-default-business-name">Business Name</label></th>
					<td>
						<input type="text" id="cl-default-business-name" class="regular-text" value="<?php echo esc_attr($settings['defaults']['business_name'] ?? ''); ?>" placeholder="e.g. XYZ Billboard Co." />
						<p class="description">Your business or brand name. The AI will mention it naturally when writing content about your industry.</p>
					</td>
				</tr>
				<tr>
					<th><label for="cl-default-blog-info">Business &amp; Website Context</label></th>
					<td>
						<textarea id="cl-default-blog-info" class="large-text" rows="5" placeholder="Describe your business, products/services and target audience. Example: We are XYZ Billboard Co., a billboard advertising company in New York and New Jersey. We sell and rent billboard space for businesses."><?php echo esc_textarea($settings['defaults']['blog_info'] ?? ''); ?></textarea>
						<p class="description">Injected into every article so the AI can reference your business, products and audience naturally. Include: what you sell, who your customers are, your niche or location.</p>
					</td>
				</tr>
				<tr>
					<th><label for="cl-default-category">Category</label></th>
					<td>
						<select id="cl-default-category">
							<option value="0">— None —</option>
							<?php foreach ($clustova_aiw_categories as $cat): ?>
							<option value="<?php echo esc_attr($cat->term_id); ?>" <?php selected($settings['defaults']['category_id'] ?? 0, $cat->term_id); ?>>
								<?php echo esc_html($cat->name); ?>
							</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>

			</table>
			<p>
				<button type="button" class="button button-primary" id="cl-save-defaults">Save Defaults</button>
			</p>

		<?php elseif ($tab === 'usage'):
			$clustova_aiw_local_stats = $this->settings->get_usage_stats(30);
		?>
			<h2>Usage & Words</h2>
			
			<div id="cl-usage-loading" style="padding: 20px; text-align: center;">
				<span class="spinner is-active" style="float: none;"></span>
				<span style="margin-left: 10px;">Loading usage from Clustova...</span>
			</div>
			
			<div id="cl-usage-error" style="display: none; padding: 20px; background: #fff; border: 1px solid #ccc; margin-bottom: 20px;">
				<p style="color: #d63638;">
					<span class="dashicons dashicons-warning"></span>
					<span id="cl-usage-error-msg">Unable to load usage from Clustova.</span>
				</p>
			</div>
			
			<div id="cl-usage-content" style="display: none;">
				<div style="display: flex; gap: 20px; flex-wrap: wrap; margin-bottom: 20px;">
					<div style="background: #7c3aed; color: #fff; padding: 25px; border-radius: 10px; min-width: 200px;">
						<div style="font-size: 14px; opacity: 0.9; margin-bottom: 5px;">Available Words</div>
						<div style="font-size: 36px; font-weight: bold;" id="cl-available-words">0</div>
						<div style="font-size: 12px; opacity: 0.8; margin-top: 5px;" id="cl-plan-name">Free Plan</div>
					</div>
					<div style="background: #f0f0f1; padding: 25px; border-radius: 10px; min-width: 180px;">
						<div style="font-size: 14px; color: #666; margin-bottom: 5px;">Words Balance</div>
						<div style="font-size: 28px; font-weight: bold;" id="cl-words-balance">0</div>
						<div style="font-size: 12px; color: #888;">Purchased words</div>
					</div>
					<div style="background: #f0f0f1; padding: 25px; border-radius: 10px; min-width: 180px;">
						<div style="font-size: 14px; color: #666; margin-bottom: 5px;">Used This Month</div>
						<div style="font-size: 28px; font-weight: bold;" id="cl-monthly-words-used">0</div>
					</div>
					<div style="background: #f0f0f1; padding: 25px; border-radius: 10px; min-width: 180px;">
						<div style="font-size: 14px; color: #666; margin-bottom: 5px;">Used (30 days)</div>
						<div style="font-size: 28px; font-weight: bold;" id="cl-total-used-30">0</div>
					</div>
				</div>
				
				<h3 style="margin-top: 30px;">Recent Transactions</h3>
				<table class="widefat striped" id="cl-transactions-table" style="margin-top: 10px;">
					<thead>
						<tr>
							<th>Date</th>
							<th>Description</th>
							<th>Words</th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td colspan="3" style="text-align: center; padding: 20px;">No transactions yet</td>
						</tr>
					</tbody>
				</table>
				
				<h3 style="margin-top: 30px;">Local Statistics</h3>
				<p style="color: #666;">Statistics tracked locally by this WordPress site (30 days):</p>
				<div style="display: flex; gap: 20px; margin-bottom: 20px; flex-wrap: wrap;">
					<div style="background: #f0f0f1; padding: 20px; border-radius: 5px; min-width: 150px;">
						<div style="font-size: 32px; font-weight: bold;"><?php echo number_format($clustova_aiw_local_stats['total_words']); ?></div>
						<div>Total Words Generated</div>
					</div>
					<div style="background: #f0f0f1; padding: 20px; border-radius: 5px; min-width: 150px;">
						<div style="font-size: 32px; font-weight: bold;"><?php echo number_format($clustova_aiw_local_stats['total_topics']); ?></div>
						<div>Topics Processed</div>
					</div>
					<div style="background: #f0f0f1; padding: 20px; border-radius: 5px; min-width: 150px;">
						<div style="font-size: 32px; font-weight: bold;"><?php echo number_format($clustova_aiw_local_stats['this_month_words']); ?></div>
						<div>Words This Month</div>
					</div>
					<div style="background: #f0f0f1; padding: 20px; border-radius: 5px; min-width: 150px;">
						<div style="font-size: 32px; font-weight: bold;"><?php echo number_format($clustova_aiw_local_stats['this_month_topics']); ?></div>
						<div>Topics This Month</div>
					</div>
				</div>
				<p><button type="button" class="button" id="cl-clear-usage">Clear Local Stats</button></p>
			</div>
		<?php endif; ?>
	</div>
</div>
