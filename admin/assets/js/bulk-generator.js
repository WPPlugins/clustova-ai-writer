(function () {
	// Wait for DOM to be ready
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initBulkGenerator);
	} else {
		initBulkGenerator();
	}

	function initBulkGenerator() {
		// Check if API is available
		if (!window.ClustovaAIWApi) {
			console.error('ClustovaAIWApi not loaded. Check if admin-base.js is loaded correctly.');
			return;
		}

		const { api, notice, setModelsWithWords, initModelSelectHandler, updateModelWordsDisplay, updateTotalWordsEstimate, getSelectedModel, clearFieldErrors, applyValidationErrors, btnLoading, hasApiKey, addBlurValidation } = window.ClustovaAIWApi;
		const modelField = document.getElementById('aiw-model-field');
		const modelEl = document.getElementById('aiw-bulk-model');
		const topicCountEl = document.getElementById('aiw-bulk-topic-count');
		let queueItemsData = [];
		let canSelectModel = false;
		let defaultModelId = null;

		async function checkModelAccess() {
			try {
				const res = await api('models');
				if (res.model_access) {
					canSelectModel = res.model_access.can_select || false;
					defaultModelId = res.model_access.default_model_id || null;
				}
			} catch(e) { /* use defaults */ }

			if (canSelectModel && modelField) {
				modelField.style.display = '';
				await setModelsWithWords(modelEl, '', false);
				initModelSelectHandler(modelEl);
			}
		}

		checkModelAccess();

	function parseTopicsFromTextarea() {
		const topicsText = document.getElementById('aiw-bulk-topics')?.value || ''
		let topics = topicsText
			.split(/\r?\n/)
			.map((s) => s.trim())
			.filter(Boolean)
		if (topics.length === 1 && topics[0].includes(',')) {
			topics = topics[0]
				.split(',')
				.map((s) => s.trim())
				.filter(Boolean)
		}
		return topics
	}

	function updateTopicCount() {
		if (!topicCountEl) return
		const topics = parseTopicsFromTextarea()
		if (topics.length === 0) {
			topicCountEl.innerHTML = ''
		} else {
			topicCountEl.innerHTML = '<span class="dashicons dashicons-list-view"></span>' + topics.length + ' topic' + (topics.length !== 1 ? 's' : '') + ' detected'
		}
	}

	const topicsTextarea = document.getElementById('aiw-bulk-topics')
	if (topicsTextarea) {
		topicsTextarea.addEventListener('input', updateTopicCount)
		topicsTextarea.addEventListener('input', updateTotalWordsEstimate)
		topicsTextarea.addEventListener('change', updateTopicCount)
		updateTopicCount()
	}

	const wordCountInput = document.getElementById('aiw-bulk-wordcount')
	if (wordCountInput) {
		wordCountInput.addEventListener('input', updateTotalWordsEstimate)
		wordCountInput.addEventListener('change', updateTotalWordsEstimate)
	}

	function updateBulkWordCountForType(resetToSuggested) {
		const typeEl = document.getElementById('aiw-bulk-content-type')
		const wordEl = document.getElementById('aiw-bulk-wordcount')
		const helpEl = document.getElementById('aiw-bulk-wordcount-help')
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
		updateTotalWordsEstimate()
	}

	const bulkTypeEl = document.getElementById('aiw-bulk-content-type')
	if (bulkTypeEl) bulkTypeEl.addEventListener('change', () => updateBulkWordCountForType(true))
	if (wordCountInput) wordCountInput.addEventListener('blur', () => updateBulkWordCountForType(false))
	updateBulkWordCountForType(false)

	function validateInputs({ requireTopics } = { requireTopics: false }) {
		clearFieldErrors(document)
		const errors = []
		const topics = parseTopicsFromTextarea()
		if (requireTopics) {
			if (topics.length === 0) {
				errors.push({ field: 'aiw-bulk-topics', message: 'Please enter at least one topic.' })
			} else if (topics.length > 50) {
				errors.push({ field: 'aiw-bulk-topics', message: 'Too many topics. Please submit 50 or fewer at a time.' })
			}
		}
		const wc = parseInt(document.getElementById('aiw-bulk-wordcount')?.value || '2000', 10)
		const option = document.getElementById('aiw-bulk-content-type')?.selectedOptions?.[0]
		const min = parseInt(option?.getAttribute('data-min') || '300', 10)
		const max = parseInt(option?.getAttribute('data-max') || '3000', 10)
		if (!Number.isFinite(wc) || wc < min || wc > max) {
			errors.push({ field: 'aiw-bulk-wordcount', message: 'Word count must be between ' + min.toLocaleString() + ' and ' + max.toLocaleString() + ' for this content type.' })
		}
		if (!hasApiKey()) {
			errors.push({ field: 'aiw-bulk-model', message: 'Configure your Clustova API key in Settings first.' })
		}
		if (errors.length > 0) {
			applyValidationErrors(errors)
			return { ok: false, topics }
		}
		return { ok: true, topics }
	}

	addBlurValidation('aiw-bulk-wordcount', (val) => {
		const n = parseInt(val, 10)
		const option = document.getElementById('aiw-bulk-content-type')?.selectedOptions?.[0]
		const min = parseInt(option?.getAttribute('data-min') || '300', 10)
		const max = parseInt(option?.getAttribute('data-max') || '3000', 10)
		if (!Number.isFinite(n) || n < min || n > max) return 'Word count must be between ' + min.toLocaleString() + ' and ' + max.toLocaleString() + ' for this content type.'
		return null
	})

	function selectedQueueIds() {
		return Array.from(document.querySelectorAll('input[data-aiw-queue-id]:checked')).map((el) => parseInt(el.getAttribute('data-aiw-queue-id'), 10))
	}

	function formatDate(dateStr) {
		if (!dateStr) return ''
		try {
			const d = new Date(dateStr)
			if (isNaN(d.getTime())) return ''
			const month = String(d.getMonth() + 1).padStart(2, '0')
			const day = String(d.getDate()).padStart(2, '0')
			const year = d.getFullYear()
			const hours = String(d.getHours()).padStart(2, '0')
			const minutes = String(d.getMinutes()).padStart(2, '0')
			return year + '-' + month + '-' + day + ' ' + hours + ':' + minutes
		} catch (e) {
			return ''
		}
	}

	async function refreshBatchStatus() {
		try {
			const res = await api('queue')
			const items = Array.isArray(res.items) ? res.items : []
			for (const item of items) {
				if (item.status === 'processing' && item.model_id) {
					try {
						const usageRes = await api('../clustova/usage')
						// Job completed if API returns data without errors
						if (usageRes.ok) {
							await api('queue/update', { method: 'POST', body: { id: item.id, status: 'completed' } })
						}
					} catch(e) {}
				}
			}
		} catch(e) {}
	}

	async function loadQueue() {
		const status = document.getElementById('aiw-queue-status-filter')?.value || ''
		const contentType = document.getElementById('aiw-queue-type-filter')?.value || ''
		const perPage = parseInt(document.getElementById('aiw-queue-page-size')?.value || '50', 10)
		const prevBtn = document.getElementById('aiw-queue-prev')
		const page = parseInt(prevBtn?.getAttribute('data-aiw-page') || '1', 10)
		const qs = new URLSearchParams()
		if (status) qs.set('status', status)
		if (contentType) qs.set('content_type', contentType)
		qs.set('page', String(page))
		qs.set('per_page', String(perPage))
		qs.set('_', String(Date.now()))
		const res = await api('queue?' + qs.toString())
		const tbody = document.querySelector('#aiw-queue-table tbody')
		if (!tbody) return
		tbody.innerHTML = ''
		const items = Array.isArray(res.items) ? res.items : []
		queueItemsData = items
		const total = parseInt(res.total || '0', 10)
		const curPage = parseInt(res.page || String(page), 10)
		const curPer = parseInt(res.per_page || String(perPage), 10)
		const totalPages = Math.max(1, Math.ceil(total / curPer))
		const pageEl = document.getElementById('aiw-queue-page')
		if (pageEl) {
			pageEl.textContent = 'Page ' + curPage + ' of ' + totalPages + ' (' + total + ' total)'
		}
		const nextBtn = document.getElementById('aiw-queue-next')
		if (prevBtn) {
			prevBtn.setAttribute('data-aiw-page', String(curPage))
			prevBtn.disabled = curPage <= 1
		}
		if (nextBtn) {
			nextBtn.setAttribute('data-aiw-page', String(curPage))
			nextBtn.disabled = curPage >= totalPages
		}
		if (items.length === 0) {
			if (total > 0 && curPage > 1) {
				if (prevBtn) prevBtn.setAttribute('data-aiw-page', String(curPage - 1))
				return await loadQueue()
			}
			const tr = document.createElement('tr')
			tr.innerHTML = '<td colspan="6"><div style="text-align:center;padding:20px;color:#666;">No items in queue. Add topics above to generate content.</div></td>'
			tbody.appendChild(tr)
			return
		}
		// Helper: safely set textContent in a new element
		function el(tag, props, text) {
			const node = document.createElement(tag)
			if (props) Object.assign(node, props)
			if (text !== undefined) node.textContent = text
			return node
		}

		items.forEach((row) => {
			const tr = document.createElement('tr')
			const st = String(row.status || 'pending')
			const statusIcon = st === 'completed' ? 'dashicons-yes-alt' : (st === 'failed' ? 'dashicons-dismiss' : (st === 'processing' ? 'dashicons-update' : 'dashicons-clock'))
			const statusClass = 'aiw-badge aiw-badge-' + (st === 'completed' ? 'completed' : (st === 'failed' ? 'failed' : (st === 'processing' ? 'processing' : 'pending')))
			const statusLabel = st.charAt(0).toUpperCase() + st.slice(1)

			// Checkbox cell
			const tdCheck = document.createElement('td')
			const cb = document.createElement('input')
			cb.type = 'checkbox'
			cb.setAttribute('data-aiw-queue-id', String(row.id))
			tdCheck.appendChild(cb)

			// Topic cell (text only — no HTML)
			const tdTopic = el('td', { style: 'max-width:300px;overflow:hidden;text-overflow:ellipsis;' }, row.topic || '')

			// Content type cell
			const tdType = el('td', null, row.content_type || '-')

			// Date cell
			const tdDate = document.createElement('td')
			const dateStr = formatDate(row.created_at)
			if (dateStr) {
				const dateSpan = el('span', { style: 'white-space:nowrap;font-size:12px;' }, dateStr)
				tdDate.appendChild(dateSpan)
			}

			// Status cell
			const tdStatus = document.createElement('td')
			const badge = document.createElement('span')
			badge.className = statusClass
			const statusIco = document.createElement('span')
			statusIco.className = 'dashicons ' + statusIcon
			badge.appendChild(statusIco)
			badge.appendChild(document.createTextNode(' ' + statusLabel))
			tdStatus.appendChild(badge)
			if (row.post_id) {
				const code = el('code', { style: 'font-size:11px;' }, 'ID:' + row.post_id)
				tdStatus.appendChild(document.createTextNode(' '))
				tdStatus.appendChild(code)
			}
			const err = row.error_message ? String(row.error_message) : ''
			if (err) {
				const errSpan = el('span', { className: 'aiw-field-error', style: 'font-size:11px;' }, ' ' + err.substring(0, 80) + (err.length > 80 ? '...' : ''))
				tdStatus.appendChild(errSpan)
			}

			// Actions cell
			const tdActions = document.createElement('td')
			const actionsDiv = document.createElement('div')
			actionsDiv.className = 'aiw-table-actions'
			if (row.edit_url) {
				const editLink = document.createElement('a')
				editLink.href = row.edit_url
				editLink.className = 'button aiw-btn-icon'
				editLink.title = 'Edit Post'
				editLink.target = '_blank'
				editLink.rel = 'noopener'
				const editIco = document.createElement('span')
				editIco.className = 'dashicons dashicons-edit'
				editLink.appendChild(editIco)
				actionsDiv.appendChild(editLink)
				actionsDiv.appendChild(document.createTextNode(' '))
			} else if (st === 'completed' && !row.post_id) {
				const noPost = el('span', { className: 'aiw-field-error', style: 'font-size:11px;', title: 'Post was not created' }, 'No post')
				actionsDiv.appendChild(noPost)
				actionsDiv.appendChild(document.createTextNode(' '))
			}
			const delBtn = document.createElement('button')
			delBtn.type = 'button'
			delBtn.className = 'button aiw-btn-icon aiw-btn-danger'
			delBtn.setAttribute('data-aiw-delete', String(row.id))
			delBtn.title = 'Delete'
			const delIco = document.createElement('span')
			delIco.className = 'dashicons dashicons-trash'
			delBtn.appendChild(delIco)
			actionsDiv.appendChild(delBtn)
			tdActions.appendChild(actionsDiv)

			tr.appendChild(tdCheck)
			tr.appendChild(tdTopic)
			tr.appendChild(tdType)
			tr.appendChild(tdDate)
			tr.appendChild(tdStatus)
			tr.appendChild(tdActions)
			tbody.appendChild(tr)
		})
	}

	document.addEventListener('click', async (e) => {
		const del = e.target.closest('[data-aiw-delete]')
		if (del) {
			e.preventDefault()
			btnLoading(del, true)
			try {
				await api('queue/delete/' + del.getAttribute('data-aiw-delete'), { method: 'DELETE' })
				await loadQueue()
			} catch (err) {
				btnLoading(del, false)
				notice('error', err.message)
			}
		}
	})

	const selectAll = document.getElementById('aiw-queue-select-all')
	if (selectAll) {
		selectAll.addEventListener('change', () => {
			const checked = !!selectAll.checked
			document.querySelectorAll('input[data-aiw-queue-id]').forEach((el) => {
				el.checked = checked
			})
		})
	}

	function setQueuePage(n) {
		const prevBtn = document.getElementById('aiw-queue-prev')
		if (prevBtn) prevBtn.setAttribute('data-aiw-page', String(Math.max(1, n)))
	}

	const addBtn = document.getElementById('aiw-bulk-add')
	if (addBtn) {
		addBtn.addEventListener('click', async () => {
			btnLoading(addBtn, true)
			try {
				const v = validateInputs({ requireTopics: true })
				if (!v.ok) {
					notice('error', 'Please fix the highlighted fields.')
					btnLoading(addBtn, false)
					return
				}
				if (!hasApiKey()) {
					notice('error', 'Configure your Clustova API key in Settings first.')
					btnLoading(addBtn, false)
					return
				}
				
				const topics = v.topics
				const contentType = document.getElementById('aiw-bulk-content-type')?.value || 'blog_post'
				const wordCount = parseInt(document.getElementById('aiw-bulk-wordcount')?.value || '2000', 10)
				const language = document.getElementById('aiw-bulk-language')?.value || 'en'
				const tone = document.getElementById('aiw-bulk-tone')?.value || 'professional'
				const country = document.getElementById('aiw-bulk-country')?.value || 'us'
				const categoryId = parseInt(document.getElementById('aiw-bulk-category')?.value || '0', 10)
				const modelId = canSelectModel ? getSelectedModel(modelEl).id : '';

				notice('info', 'Sending ' + topics.length + ' topic' + (topics.length !== 1 ? 's' : '') + ' to Clustova...')

				const body = {
					topics: topics,
					content_type: contentType,
					word_count: wordCount,
					language: language,
					tone: tone,
					country: country,
					category_id: categoryId,
					serp_enabled: true,
					humanize_enabled: true,
					include_faq: !!document.getElementById('aiw-bulk-include-faq')?.checked,
					processing_mode: 'direct',
				};
				if (canSelectModel && modelId) body.model_id = modelId;
			const res = await api('queue/add', {
				method: 'POST',
				body: body,
			})

		btnLoading(addBtn, false)

		if (res.ok) {
			const addedCount = res.added || 0
			const jobId = res.job_id

			document.getElementById('aiw-bulk-topics').value = ''
			updateTopicCount()
			await loadQueue()

			if (res.mode === 'direct') {
				const count = res.processed || res.success_count || 0
				notice('success', count + ' topic' + (count !== 1 ? 's' : '') + ' submitted. Content is being generated.')
				notice('info', 'Posts will appear in WordPress when processing completes. Check the queue for status.')
			} else if (addedCount > 0) {
				notice('success', addedCount + ' topic' + (addedCount !== 1 ? 's' : '') + ' queued for processing.')
				notice('info', 'Posts will be created automatically. Check the queue for status updates.')
			}

			if (res.post_urls && res.post_urls.length > 0) {
				for (const url of res.post_urls) {
					if (url) window.open(url, '_blank')
				}
			}
		} else {
			notice('error', res.message || 'Failed to queue topics')
		}
		} catch (e) {
			btnLoading(addBtn, false)
			if (e?.data?.errors) {
				applyValidationErrors(e.data.errors)
			}
			notice('error', e.message || 'Request failed')
		}
		})
	}

	loadQueue().catch((e) => notice('error', e.message))

	const bulkDeleteBtn = document.getElementById('aiw-queue-bulk-delete')
	if (bulkDeleteBtn) {
		bulkDeleteBtn.addEventListener('click', async (e) => {
			e.preventDefault()
			const ids = selectedQueueIds()
			if (ids.length === 0) {
				notice('error', 'Select at least one queue item.')
				return
			}
			if (!window.confirm('Delete ' + ids.length + ' queue items?')) return
			btnLoading(bulkDeleteBtn, true)
			try {
				let deleted = 0
				for (const id of ids) {
					await api('queue/delete/' + id, { method: 'DELETE' })
					deleted++
				}
				if (deleted > 0) {
					notice('success', 'Deleted ' + deleted + ' item' + (deleted !== 1 ? 's' : ''))
				} else {
					notice('error', 'No items were deleted.')
				}
				await loadQueue()
			} catch (err) {
				notice('error', err.message)
			} finally {
				btnLoading(bulkDeleteBtn, false)
			}
		})
	}

	const statusFilter = document.getElementById('aiw-queue-status-filter')
	if (statusFilter) {
		statusFilter.addEventListener('change', () => {
			setQueuePage(1)
			loadQueue().catch((e) => notice('error', e.message))
		})
	}

	const typeFilter = document.getElementById('aiw-queue-type-filter')
	if (typeFilter) {
		typeFilter.addEventListener('change', () => {
			setQueuePage(1)
			loadQueue().catch((e) => notice('error', e.message))
		})
	}

	const pageSize = document.getElementById('aiw-queue-page-size')
	if (pageSize) {
		pageSize.addEventListener('change', () => {
			setQueuePage(1)
			loadQueue().catch((e) => notice('error', e.message))
		})
	}

	const prevBtn = document.getElementById('aiw-queue-prev')
	if (prevBtn) {
		if (!prevBtn.getAttribute('data-aiw-page')) prevBtn.setAttribute('data-aiw-page', '1')
		prevBtn.addEventListener('click', async (e) => {
			e.preventDefault()
			const p = parseInt(prevBtn.getAttribute('data-aiw-page') || '1', 10)
			prevBtn.setAttribute('data-aiw-page', String(Math.max(1, p - 1)))
			await loadQueue()
		})
	}

	const nextBtn = document.getElementById('aiw-queue-next')
	if (nextBtn) {
		nextBtn.addEventListener('click', async (e) => {
			e.preventDefault()
			const cur = parseInt(document.getElementById('aiw-queue-prev')?.getAttribute('data-aiw-page') || '1', 10)
			const newPage = cur + 1
			const prevBtn = document.getElementById('aiw-queue-prev')
			if (prevBtn) prevBtn.setAttribute('data-aiw-page', String(newPage))
			await loadQueue()
		})
	}
	}
})()
