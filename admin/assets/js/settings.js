(function () {
	const { api, notice, btnLoading, btnSuccess, hasApiKey } = window.ClustovaAIWApi

	/* ── Word Balance Banner ── */
	async function fetchWordBalance() {
		if (!hasApiKey) return
		try {
			const res = await api('clustova/usage')
			if (res && res.ok && res.data) {
				const data = res.data
				const totalAvailable = data.total_available || 0
				const monthlyWords = data.words_monthly || 0
				const planName = data.plan_name || 'Free'
				showBalanceBanner(totalAvailable, monthlyWords, planName)
			}
		} catch (e) {
			// Silently fail - balance banner is non-critical
		}
	}

	function showBalanceBanner(total, monthly, planName) {
		const existing = document.getElementById('cl-word-balance-banner')
		if (existing) existing.remove()

		const banner = document.createElement('div')
		banner.id = 'cl-word-balance-banner'
		banner.style.cssText = 'margin: 12px 0 20px 0; padding: 16px 20px; background: linear-gradient(135deg, #7c3aed, #6d28d9); color: #fff; border-radius: 10px; display: flex; align-items: center; gap: 24px; flex-wrap: wrap;'
		banner.innerHTML =
			'<div style="min-width: 160px;">' +
				'<div style="font-size: 12px; opacity: 0.85; margin-bottom: 4px;">Word Balance</div>' +
				'<div style="font-size: 32px; font-weight: 700;">' + total.toLocaleString() + '</div>' +
			'</div>' +
			'<div style="min-width: 140px;">' +
				'<div style="font-size: 12px; opacity: 0.85; margin-bottom: 4px;">Monthly Words</div>' +
				'<div style="font-size: 24px; font-weight: 600;">' + monthly.toLocaleString() + '</div>' +
			'</div>' +
			'<div style="min-width: 120px; margin-left: auto;">' +
				'<div style="font-size: 12px; opacity: 0.85; margin-bottom: 4px;">Plan</div>' +
				'<div style="font-size: 18px; font-weight: 600;">' + planName + ' Plan</div>' +
			'</div>'

		const h1 = document.querySelector('.clustova-aiw h1')
		if (h1) {
			h1.parentNode.insertBefore(banner, h1.nextSibling)
		} else {
			const wrap = document.querySelector('.clustova-aiw')
			if (wrap) wrap.insertBefore(banner, wrap.firstChild)
		}
	}

	fetchWordBalance()

	/* ── Clustova Usage Tab ── */
	async function loadClustovaUsage() {
		const loadingEl = document.getElementById('cl-usage-loading')
		if (!loadingEl) return

		const contentEl  = document.getElementById('cl-usage-content')
		const errorEl    = document.getElementById('cl-usage-error')
		const errorMsgEl = document.getElementById('cl-usage-error-msg')

		try {
			const res = await api('clustova/usage')
			if (!res || !res.ok || !res.data) {
				throw new Error((res && res.message) || 'Failed to load usage data')
			}
			const data = res.data

			const set = (id, val) => {
				const el = document.getElementById(id)
				if (el) el.textContent = val
			}

			set('cl-available-words',    Number(data.total_available   || 0).toLocaleString())
			set('cl-plan-name',          (data.plan_name || 'Free') + ' Plan')
			set('cl-words-balance',      Number(data.words_balance      || 0).toLocaleString())
			set('cl-monthly-words-used', Number(data.total_used_30_days || 0).toLocaleString())
			set('cl-total-used-30',      Number(data.total_used_30_days || 0).toLocaleString())

			const tbody = document.querySelector('#cl-transactions-table tbody')
			if (tbody) {
				const txns = Array.isArray(data.recent_transactions) ? data.recent_transactions : []
				if (txns.length === 0) {
					const tr = document.createElement('tr')
					const td = document.createElement('td')
					td.setAttribute('colspan', '3')
					td.style.cssText = 'text-align:center;padding:20px;'
					td.textContent = 'No transactions yet'
					tr.appendChild(td)
					tbody.innerHTML = ''
					tbody.appendChild(tr)
				} else {
					tbody.innerHTML = ''
					txns.forEach(function(t) {
						const tr   = document.createElement('tr')
						const tdD  = document.createElement('td')
						const tdDesc = document.createElement('td')
						const tdW  = document.createElement('td')
						tdD.textContent    = t.date ? new Date(t.date).toLocaleDateString() : '\u2014'
						tdDesc.textContent = t.description || ''
						tdW.textContent    = Number(t.words || 0).toLocaleString()
						tr.appendChild(tdD)
						tr.appendChild(tdDesc)
						tr.appendChild(tdW)
						tbody.appendChild(tr)
					})
				}
			}

			loadingEl.style.display = 'none'
			if (contentEl) contentEl.style.display = 'block'
		} catch (e) {
			loadingEl.style.display = 'none'
			if (errorEl)    errorEl.style.display = 'block'
			if (errorMsgEl) errorMsgEl.textContent = e.message || 'Unable to load usage from Clustova.'
		}
	}

	loadClustovaUsage()

	/* ── Clustova API Key Save ── */
	const saveApiKeyBtn = document.getElementById('cl-save-api')
	if (saveApiKeyBtn) {
		saveApiKeyBtn.addEventListener('click', async () => {
			const key = document.getElementById('cl-api-key')?.value || ''
			btnLoading(saveApiKeyBtn, true)
			try {
				const res = await api('settings', { method: 'POST', body: { api: { key } } })
				btnLoading(saveApiKeyBtn, false)
				btnSuccess(saveApiKeyBtn)
				notice('success', res.message || 'API settings saved. Reloading...')
				setTimeout(() => window.location.reload(), 1000)
			} catch (e) {
				btnLoading(saveApiKeyBtn, false)
				notice('error', e.message)
			}
		})
	}

	/* ── Clustova API Connection Test ── */
	const testConnectionBtn = document.getElementById('cl-test-connection')
	if (testConnectionBtn) {
		testConnectionBtn.addEventListener('click', async () => {
			const resultEl = document.getElementById('cl-test-result')
			btnLoading(testConnectionBtn, true)
			if (resultEl) resultEl.innerHTML = 'Testing...'
			try {
				const res = await api('connection/test', { method: 'POST' })
				btnLoading(testConnectionBtn, false)
				if (res.connected) {
					if (resultEl) resultEl.innerHTML = '<span style="color:green">\u2705 Connected to ' + (res.site_name || 'Clustova') + '</span>'
					notice('success', 'Connected successfully!')
				} else {
					if (resultEl) resultEl.innerHTML = '<span style="color:red">\u274c Connection failed</span>'
					notice('error', res.message || 'Connection failed')
				}
			} catch (e) {
				btnLoading(testConnectionBtn, false)
				if (resultEl) resultEl.innerHTML = '<span style="color:red">\u274c ' + (e.message || 'Connection failed') + '</span>'
				notice('error', e.message)
			}
		})
	}

	/* ── Clustova Default Settings Save ── */
	function updateDefaultWordCountForType(resetToSuggested) {
		const typeEl = document.getElementById('cl-default-content-type')
		const wordEl = document.getElementById('cl-default-word-count')
		const helpEl = document.getElementById('cl-default-word-count-help')
		const option = typeEl?.selectedOptions?.[0]
		if (!option || !wordEl) return
		const min = parseInt(option.getAttribute('data-min') || '300', 10)
		const max = parseInt(option.getAttribute('data-max') || '3000', 10)
		const suggested = parseInt(option.getAttribute('data-suggested') || String(min), 10)
		wordEl.min = String(min)
		wordEl.max = String(max)
		wordEl.step = '50'
		if (resetToSuggested) {
			wordEl.value = String(suggested)
		} else {
			const current = parseInt(wordEl.value || String(suggested), 10)
			wordEl.value = String(Math.min(max, Math.max(min, Number.isFinite(current) ? current : suggested)))
		}
		if (helpEl) {
			helpEl.textContent = 'Suggested ' + suggested.toLocaleString() + ' words. Min ' + min.toLocaleString() + ', max ' + max.toLocaleString() + '.'
		}
	}
	const defaultTypeEl = document.getElementById('cl-default-content-type')
	const defaultWordEl = document.getElementById('cl-default-word-count')
	if (defaultTypeEl) defaultTypeEl.addEventListener('change', () => updateDefaultWordCountForType(true))
	if (defaultWordEl) defaultWordEl.addEventListener('blur', () => updateDefaultWordCountForType(false))
	updateDefaultWordCountForType(false)

	const saveDefaultsBtn = document.getElementById('cl-save-defaults')
	if (saveDefaultsBtn) {
		saveDefaultsBtn.addEventListener('click', async () => {
			const data = {
				content_type: document.getElementById('cl-default-content-type')?.value || 'blog_post',
				country: document.getElementById('aiw-default-country')?.value || 'us',
				word_count: parseInt(document.getElementById('cl-default-word-count')?.value || '2000', 10),
				language: document.getElementById('cl-default-language')?.value || 'en',
				tone: document.getElementById('cl-default-tone')?.value || 'professional',
				blog_info: document.getElementById('cl-default-blog-info')?.value || '',
				include_faq: !!document.getElementById('cl-default-include-faq')?.checked,
				category_id: parseInt(document.getElementById('cl-default-category')?.value || '0', 10),
			}
			btnLoading(saveDefaultsBtn, true)
			try {
				const res = await api('settings', { method: 'POST', body: { defaults: data } })
				btnLoading(saveDefaultsBtn, false)
				btnSuccess(saveDefaultsBtn)
				notice('success', res.message || 'Default settings saved!')
			} catch (e) {
				btnLoading(saveDefaultsBtn, false)
				notice('error', e.message)
			}
		})
	}

	/* ── Usage Stats Tab ── */
	const clearUsageBtn = document.getElementById('cl-clear-usage')
	if (clearUsageBtn) {
		clearUsageBtn.addEventListener('click', async () => {
			if (!confirm('Clear all usage statistics?')) return
			btnLoading(clearUsageBtn, true)
			try {
				await api('usage/clear', { method: 'POST' })
				btnLoading(clearUsageBtn, false)
				notice('success', 'Usage stats cleared. Reloading...')
				setTimeout(() => window.location.reload(), 1000)
			} catch (e) {
				btnLoading(clearUsageBtn, false)
				notice('error', e.message)
			}
		})
	}

})()
