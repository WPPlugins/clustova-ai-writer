(function () {
	function headers() {
		return {
			'Content-Type': 'application/json',
			'X-WP-Nonce': ClustovaAIW.nonce,
		}
	}

	async function api(path, opts) {
		const res = await fetch(ClustovaAIW.restUrl + path, {
			method: opts?.method || 'GET',
			headers: headers(),
			cache: 'no-store',
			body: opts?.body ? JSON.stringify(opts.body) : undefined,
		})
		const json = await res.json().catch(() => ({}))
		if (!res.ok) {
			const err = new Error(json?.message || 'Request failed')
			err.data = json
			throw err
		}
		return json
	}

	const noticeIcons = {
		success: 'dashicons-yes-alt',
		error: 'dashicons-dismiss',
		info: 'dashicons-info',
		warning: 'dashicons-warning',
	}

	function notice(type, message) {
		const el = document.getElementById('aiw-notices')
		if (!el) return
		const icon = noticeIcons[type] || 'dashicons-info'
		const div = document.createElement('div')
		div.className = 'notice notice-' + type
		const p = document.createElement('p')
		const span = document.createElement('span')
		span.className = 'dashicons ' + icon
		p.appendChild(span)
		p.appendChild(document.createTextNode(' ' + (message || '')))
		div.appendChild(p)
		el.prepend(div)
		setTimeout(() => {
			div.style.opacity = '0'
			div.style.transform = 'translateX(30px)'
			div.style.transition = 'all 0.3s ease'
			setTimeout(() => div.remove(), 300)
		}, 6000)
	}

	function btnLoading(btn, loading) {
		if (!btn) return
		if (loading) {
			btn._aiwPrevHTML = btn.innerHTML
			const label = btn.textContent.trim()
			btn.innerHTML = '<span class="dashicons dashicons-update"></span>' + label + '…'
			btn.classList.add('aiw-btn-loading')
			btn.disabled = true
		} else {
			btn.innerHTML = btn._aiwPrevHTML || btn.innerHTML
			btn.classList.remove('aiw-btn-loading')
			btn.disabled = false
		}
	}

	function btnSuccess(btn) {
		if (!btn) return
		const prevHTML = btn.innerHTML
		btn.innerHTML = '<span class="dashicons dashicons-saved"></span>Saved!'
		btn.classList.add('aiw-btn-saved')
		setTimeout(() => {
			btn.innerHTML = prevHTML
			btn.classList.remove('aiw-btn-saved')
		}, 1800)
	}

	function scrollToFirstError() {
		const first = document.querySelector('.aiw-field.aiw-has-error')
		if (first) {
			first.scrollIntoView({ behavior: 'smooth', block: 'center' })
			const input = first.querySelector('input, select, textarea')
			if (input) setTimeout(() => input.focus(), 400)
		}
	}

	function clearFieldErrors(root) {
		const r = root || document
		r.querySelectorAll('.aiw-field.aiw-has-error').forEach((el) => {
			el.classList.remove('aiw-has-error')
		})
		r.querySelectorAll('[data-aiw-error-for]').forEach((el) => {
			el.textContent = ''
		})
		r.querySelectorAll('[aria-invalid="true"]').forEach((el) => {
			el.removeAttribute('aria-invalid')
		})
	}

	function setFieldErrorById(id, message) {
		const input = document.getElementById(id)
		if (input) {
			input.setAttribute('aria-invalid', 'true')
		}
		const msg = document.querySelector('[data-aiw-error-for="' + id + '"]')
		if (msg) {
			msg.textContent = message || ''
		}
		const wrap = input ? input.closest('.aiw-field') : null
		if (wrap) {
			wrap.classList.add('aiw-has-error')
		}
	}

	function applyValidationErrors(errors) {
		if (!Array.isArray(errors)) return
		errors.forEach((e) => {
			if (!e) return
			const field = String(e.field || '')
			const message = String(e.message || '')
			if (!field) return
			setFieldErrorById(field, message)
		})
		scrollToFirstError()
	}

	function setModelsFromMap(select, map) {
		select.innerHTML = ''
		Object.keys(map).forEach((k) => {
			const opt = document.createElement('option')
			opt.value = k
			opt.textContent = map[k]
			select.appendChild(opt)
		})
	}

	function modelsArrayToMap(arr) {
		const map = {}
		; (arr || []).forEach((m) => {
			if (!m || !m.id) return
			map[m.id] = m.label || m.name || m.id
		})
		return map
	}

	async function fetchClustovaModels(refresh) {
		const qs = refresh ? '?refresh=1' : ''
		try {
			const res = await api('models' + qs)
			const raw = res && res.models ? res.models : {}
			if (res && res.pipeline_defaults) {
				pipelineDefaults = res.pipeline_defaults
			}
			if (res && res.model_access) {
				window.ClustovaAIWModelAccess = res.model_access
			}
			if (Array.isArray(raw)) {
				return { immediate: raw, batch: [] }
			}
			const immediate = Array.isArray(raw.immediate) ? raw.immediate
				: (Array.isArray(raw.single) ? raw.single : [])
			const batch = Array.isArray(raw.batch) ? raw.batch : []
			return { immediate, batch }
		} catch (e) {
			throw e
		}
	}

	function formatModelOptionLabel(model) {
		if (!model) return ''
		const label = model.label || model.id || ''
		const mode = model.mode === 'batch' ? ' [Batch]' : ''
		const creditStr = model.display_credits || (model.credits_per_use || 0 + ' words')
		const total = model.total_credits_per_topic ? ' (' + model.total_credits_per_topic + ' words total/topic)' : ''
		return label + mode + ' — ' + creditStr + total
	}

	function getModelWordsFull(model) {
		if (!model) return ''
		if (model.total_credits_per_topic) {
			return model.total_credits_per_topic + ' words per topic (includes SERP + content + humanizer)'
		}
		return getModelWordsInfo(model) + ' per topic'
	}

	function getModelWordsInfo(model) {
		if (!model) return ''
		if (model.display_credits) return model.display_credits
		if (model.word_pricing && model.word_pricing.words && model.word_pricing.credits) {
			return model.word_pricing.credits + ' words per ' + model.word_pricing.words + ' words'
		}
		return model.credits_per_use || 0 + ' credit' + (model.credits_per_use || 0 !== 1 ? 's' : '') + '/topic'
	}

	async function setModelsWithWords(select, selectedValue, refresh) {
		const hasKey = ClustovaAIW.hasApiKey || false

		if (!hasKey) {
			select.disabled = true
			select.innerHTML = ''
			const opt = document.createElement('option')
			opt.value = ''
			opt.textContent = 'Configure API key in Settings'
			select.appendChild(opt)
			return
		}

		select.disabled = false
		select.innerHTML = ''

		const loadingOpt = document.createElement('option')
		loadingOpt.value = ''
		loadingOpt.textContent = 'Loading models...'
		select.appendChild(loadingOpt)

		try {
			const models = await fetchClustovaModels(refresh)
			ClustovaAIW.modelsData = models

			const immediateModels = Array.isArray(models.immediate) ? models.immediate : []
			const batchModels = Array.isArray(models.batch) ? models.batch : []
			const allModels = immediateModels.concat(batchModels)

			if (allModels.length === 0) {
				select.innerHTML = ''
				const opt = document.createElement('option')
				opt.value = ''
				opt.textContent = 'No models available'
				select.appendChild(opt)
				return
			}

			select.innerHTML = ''

			if (immediateModels.length > 0) {
				const og = document.createElement('optgroup')
				og.label = '⚡ Immediate Processing'
				immediateModels.forEach((m) => {
					const opt = document.createElement('option')
					opt.value = m.id + '|immediate'
					opt.textContent = formatModelOptionLabel(m)
					opt.dataset.mode = 'immediate'
					opt.dataset.supportsBatch = 'false'
					opt.dataset.credits = m.credits_per_use || 1
					og.appendChild(opt)
				})
				select.appendChild(og)
			}

			if (batchModels.length > 0) {
				const og = document.createElement('optgroup')
				og.label = '📦 Batch Processing (cheaper)'
				batchModels.forEach((m) => {
					const opt = document.createElement('option')
					opt.value = m.id + '|batch'
					opt.textContent = formatModelOptionLabel(m)
					opt.dataset.mode = 'batch'
					opt.dataset.supportsBatch = 'true'
					opt.dataset.credits = m.credits_per_use || 1
					og.appendChild(opt)
				})
				select.appendChild(og)
			}

			// Select previously saved model (try immediate first, then batch)
			if (selectedValue) {
				const selectedOpt = select.querySelector(`option[value="${selectedValue}|immediate"]`)
					|| select.querySelector(`option[value="${selectedValue}|batch"]`)
					|| select.querySelector(`option[value^="${selectedValue}|"]`)
					|| select.querySelector(`option[value="${selectedValue}"]`)
				if (selectedOpt) {
					select.value = selectedOpt.value
					const { id, mode } = getSelectedModel(select)
					updateModelWordsDisplay(id, mode)
				}
			}
			if (!select.value && allModels.length > 0) {
				select.value = allModels[0].id + '|immediate'
				updateModelWordsDisplay(allModels[0].id, allModels[0].mode || 'immediate')
			}
		} catch (e) {
			select.innerHTML = ''
			const opt = document.createElement('option')
			opt.value = ''
			opt.textContent = 'Error loading models'
			select.appendChild(opt)
			const errorEl = document.querySelector('[data-aiw-error-for="aiw-bulk-model"]')
			if (errorEl) {
				errorEl.textContent = 'Failed to load models: ' + (e.message || 'Unknown error')
			}
		}
	}

	function updateProcessingModeOptions(processingModeSelect, model) {
		if (!processingModeSelect || !model) return
		const supportsBatch = model.supports_batch !== false
		processingModeSelect.disabled = false

		// Store current value
		const currentValue = processingModeSelect.value

		// Clear and rebuild options
		processingModeSelect.innerHTML = ''

		if (supportsBatch) {
			const batchOpt = document.createElement('option')
			batchOpt.value = 'batch'
			batchOpt.textContent = 'Batch (Queued, 30min polling)'
			processingModeSelect.appendChild(batchOpt)
		}

		const directOpt = document.createElement('option')
		directOpt.value = 'direct'
		directOpt.textContent = 'Direct (Immediate)'
		processingModeSelect.appendChild(directOpt)

		// Auto-select based on capability
		if (supportsBatch) {
			processingModeSelect.value = 'batch'
		} else {
			processingModeSelect.value = 'direct'
		}
	}

	var pipelineDefaults = { serp_credits: 1, humanizer_credits: 2, serp_label: 'SERP', humanizer_label: 'Humanizer' }

	function updateModelWordsDisplay(modelId, mode) {
		const creditsEl = document.getElementById('aiw-bulk-model-credits')
		if (!creditsEl) return
		if (!modelId) {
			creditsEl.textContent = ''
			return
		}
		const models = ClustovaAIW.modelsData || {}
		const allModels = (models.immediate || []).concat(models.batch || [])
		const m = mode || 'immediate'
		const model = allModels.find(md => md.id === modelId && md.mode === m)
			|| allModels.find(md => md.id === modelId)
		if (model) {
			creditsEl.textContent = getModelWordsFull(model)
		} else {
			creditsEl.textContent = ''
		}
		updateTotalWordsEstimate()
	}

	function updateTotalWordsEstimate() {
		const estEl = document.getElementById('aiw-bulk-credits-estimate')
		if (!estEl) return
		const wordCountEl = document.getElementById('aiw-bulk-wordcount')
		const topicsEl = document.getElementById('aiw-bulk-topics')
		const modelSelect = document.getElementById('aiw-bulk-model')

		const wordCount = parseInt(wordCountEl?.value || '2000', 10)
		const topicsText = topicsEl?.value || ''
		const topics = topicsText.split(/\r?\n/).map(s => s.trim()).filter(Boolean)
		if (topics.length === 1 && topics[0].includes(',')) {
			topics.length = 0; topics.push(...topics[0].split(',').map(s => s.trim()).filter(Boolean))
		}
		const topicCount = topics.length || 1

		const { id, mode } = getSelectedModel(modelSelect)
		const models = ClustovaAIW.modelsData || {}
		const allModels = (models.immediate || []).concat(models.batch || [])
		const m = mode || 'immediate'
		const model = allModels.find(md => md.id === id && md.mode === m)
			|| allModels.find(md => md.id === id)

		if (!model || !model.word_pricing || !model.word_pricing.words) {
			const perTopic = model?.total_credits_per_topic
				|| (model?.credits_per_use || 1) + pipelineDefaults.serp_credits + pipelineDefaults.humanizer_credits
			estEl.textContent = '~' + (perTopic * topicCount) + ' credits for ' + topicCount + ' topic' + (topicCount !== 1 ? 's' : '') + ' (' + perTopic + ' words/topic)'
			return
		}

		const wp = model.word_pricing
		const contentCreditsPerTopic = Math.ceil(wordCount / wp.words) * wp.credits
		const totalPerTopic = pipelineDefaults.serp_credits + contentCreditsPerTopic + pipelineDefaults.humanizer_credits
		const grandTotal = totalPerTopic * topicCount

		estEl.innerHTML = '~<strong>' + grandTotal + ' credits</strong> for ' + topicCount + ' topic' + (topicCount !== 1 ? 's' : '') +
			' @ ' + wordCount + ' words each'
	}

	function getSelectedModel(modelSelect) {
		if (!modelSelect) return { id: '', mode: 'immediate' }
		const val = modelSelect.value || ''
		if (val.includes('|')) {
			const [id, mode] = val.split('|')
			return { id, mode: mode || 'immediate' }
		}
		return { id: val, mode: 'immediate' }
	}

	function initModelSelectHandler(modelSelect) {
		if (!modelSelect) return
		modelSelect.addEventListener('change', () => {
			const { id, mode } = getSelectedModel(modelSelect)
			updateModelWordsDisplay(id, mode)
		})
	}

	function hasApiKey() {
		return ClustovaAIW.hasApiKey || false
	}

	function addBlurValidation(id, validateFn) {
		const el = document.getElementById(id)
		if (!el) return
		el.addEventListener('blur', () => {
			const wrap = el.closest('.aiw-field')
			if (wrap) wrap.classList.remove('aiw-has-error')
			const msg = document.querySelector('[data-aiw-error-for="' + id + '"]')
			if (msg) msg.textContent = ''
			el.removeAttribute('aria-invalid')
			const error = validateFn(el.value)
			if (error) {
				setFieldErrorById(id, error)
			}
		})
	}

	window.ClustovaAIWApi = {
		api,
		notice,
		setModels: setModelsWithWords,
		setModelsWithWords,
		fetchClustovaModels: fetchClustovaModels,
		fetchClustovaModels,
		updateModelWordsDisplay,
		updateTotalWordsEstimate,
		initModelSelectHandler,
		getSelectedModel,
		clearFieldErrors,
		setFieldErrorById,
		applyValidationErrors,
		scrollToFirstError,
		btnLoading,
		btnSuccess,
		addBlurValidation,
		hasApiKey,
	}
})()