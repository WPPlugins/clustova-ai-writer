(function () {
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init)
	} else {
		init()
	}

	function init() {
		if (!window.ClustovaAIWApi) return
		const api = window.ClustovaAIWApi.api
		const notice = window.ClustovaAIWApi.notice
		let refreshTimer = null
		let activeRefresh = null

		function queueRoot() {
			return document.querySelector('.clustova-aiw.aiw-page')
		}

		function setRootLoading(loading) {
			const root = queueRoot()
			if (!root) return
			root.classList.toggle('aiw-loading', Boolean(loading))
			root.setAttribute('aria-busy', loading ? 'true' : 'false')
		}

		function hasActiveRows() {
			return Boolean(document.querySelector('#aiw-rewrite-queue-table tbody .aiw-badge-pending, #aiw-rewrite-queue-table tbody .aiw-badge-processing'))
		}

		function scheduleAutoRefresh() {
			if (refreshTimer) {
				clearTimeout(refreshTimer)
				refreshTimer = null
			}
			if (!hasActiveRows()) return
			refreshTimer = setTimeout(function () {
				loadQueuePage(window.location.href, { replaceHistory: true, silent: true })
			}, 10000)
		}

		async function loadQueuePage(url, options) {
			const root = queueRoot()
			if (!root) return false
			const opts = options || {}
			if (activeRefresh) {
				activeRefresh.abort()
			}
			const controller = new AbortController()
			activeRefresh = controller
			setRootLoading(true)
			try {
				const response = await fetch(url, {
					cache: 'no-store',
					credentials: 'same-origin',
					headers: { 'X-Requested-With': 'XMLHttpRequest' },
					signal: controller.signal,
				})
				if (!response.ok) {
					throw new Error('Refresh failed.')
				}
				const html = await response.text()
				const doc = new DOMParser().parseFromString(html, 'text/html')
				const fresh = doc.querySelector('.clustova-aiw.aiw-page')
				if (!fresh) {
					throw new Error('Queue markup was not found.')
				}
				root.innerHTML = fresh.innerHTML
				if (opts.pushHistory) {
					window.history.pushState({}, '', url)
				} else if (opts.replaceHistory) {
					window.history.replaceState({}, '', url)
				}
				scheduleAutoRefresh()
				return true
			} catch (err) {
				if (err.name !== 'AbortError' && !opts.silent) {
					notice('error', err.message || 'Queue refresh failed.')
				}
				return false
			} finally {
				if (activeRefresh === controller) {
					activeRefresh = null
					setRootLoading(false)
				}
			}
		}

		function formUrl(form) {
			const url = new URL(window.location.href)
			url.search = ''
			const data = new FormData(form)
			data.delete('paged')
			data.forEach(function (value, key) {
				if (value !== '') {
					url.searchParams.append(key, value)
				}
			})
			return url.toString()
		}

		async function processQueue(btn) {
			if (!btn) return
			btn.disabled = true
			btn.innerHTML = '<span class="dashicons dashicons-update"></span>'
			btn.classList.add('aiw-btn-loading')
			try {
				const result = await api('rewrite-queue/process', { method: 'POST', body: { limit: 3 } })
				const refreshed = await loadQueuePage(window.location.href, { replaceHistory: true })
				if (refreshed) {
					notice('success', 'Processed ' + (result.processed || 0) + ' item(s). Failed ' + (result.failed || 0) + '.')
				}
			} catch (err) {
				notice('error', err.message || 'Queue processing failed.')
				btn.disabled = false
				btn.classList.remove('aiw-btn-loading')
				btn.innerHTML = '<span class="dashicons dashicons-controls-play"></span>'
			}
		}

		document.addEventListener('click', async function (event) {
			const processBtn = event.target.closest('#aiw-process-rewrite-queue')
			if (processBtn) {
				event.preventDefault()
				processQueue(processBtn)
				return
			}

			const refreshBtn = event.target.closest('#aiw-refresh-rewrite-queue')
			if (refreshBtn) {
				event.preventDefault()
				refreshBtn.disabled = true
				refreshBtn.classList.add('aiw-btn-loading')
				const refreshed = await loadQueuePage(window.location.href, { replaceHistory: true })
				if (refreshed) {
					notice('success', 'Queue refreshed.')
				} else {
					refreshBtn.disabled = false
					refreshBtn.classList.remove('aiw-btn-loading')
				}
				return
			}

			const deleteBtn = event.target.closest('.aiw-delete-rewrite-item')
			if (deleteBtn) {
				event.preventDefault()
				deleteBtn.disabled = true
				deleteBtn.classList.add('aiw-btn-loading')
				try {
					await api('rewrite-queue/delete/' + deleteBtn.getAttribute('data-id'), { method: 'DELETE' })
					const refreshed = await loadQueuePage(window.location.href, { replaceHistory: true })
					if (refreshed) {
						notice('success', 'Queue item deleted.')
					}
				} catch (err) {
					notice('error', err.message || 'Delete failed.')
					deleteBtn.disabled = false
					deleteBtn.classList.remove('aiw-btn-loading')
				}
				return
			}

			const pageLink = event.target.closest('.aiw-pagination a.button, .aiw-rewrite-filters a.button')
			if (pageLink && !pageLink.classList.contains('disabled') && pageLink.getAttribute('href') && pageLink.getAttribute('href') !== '#') {
				event.preventDefault()
				loadQueuePage(pageLink.href, { pushHistory: true })
			}
		})

		document.addEventListener('submit', function (event) {
			const form = event.target.closest('.aiw-rewrite-filters')
			if (!form) return
			event.preventDefault()
			loadQueuePage(formUrl(form), { pushHistory: true })
		})

		window.addEventListener('popstate', function () {
			loadQueuePage(window.location.href, { replaceHistory: true })
		})

		scheduleAutoRefresh()
	}
})()
