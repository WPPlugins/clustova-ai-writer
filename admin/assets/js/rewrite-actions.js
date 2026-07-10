(function () {
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init)
	} else {
		init()
	}

	function init() {
		if (!window.ClustovaAIWApi) return
		if (!document.getElementById('aiw-notices')) {
			const notices = document.createElement('div')
			notices.id = 'aiw-notices'
			const wrap = document.querySelector('.wrap')
			if (wrap) wrap.prepend(notices)
		}
		const api = window.ClustovaAIWApi.api
		const notice = window.ClustovaAIWApi.notice
		let active = null
		let lastBulkButton = null
		const modal = buildModal()
		document.body.appendChild(modal)

		document.addEventListener('click', function (event) {
			const bulkButton = event.target.closest('#doaction, #doaction2')
			if (bulkButton) {
				const form = bulkButton.form || bulkButton.closest('form')
				if (form && form.id === 'posts-filter' && shouldOpenBulkRewrite(form, bulkButton)) {
					event.preventDefault()
					event.stopPropagation()
					lastBulkButton = bulkButton
					openBulkRewriteModal(form, bulkButton)
					return
				}
			}

			const link = event.target.closest('.clustova-aiw-rewrite-link')
			if (!link) return
			event.preventDefault()
			active = {
				id: link.getAttribute('data-clustova-rewrite-id'),
				type: link.getAttribute('data-clustova-rewrite-type') || 'post',
				mode: 'single',
			}
			modal.querySelector('[data-aiw-rewrite-title]').textContent = active.type === 'product'
				? 'Rewrite product with Clustova'
				: 'Rewrite post with Clustova'
			modal.querySelector('[type="submit"]').textContent = 'Rewrite'
			setStatus(modal, '', '')
			modal.hidden = false
		})

		document.addEventListener('submit', function (event) {
			const form = event.target
			if (!form || form.id !== 'posts-filter') return
			const submitter = event.submitter || lastBulkButton
			const action = getBulkAction(form, submitter)
			if (action !== 'clustova_aiw_rewrite') return
			event.preventDefault()
			event.stopPropagation()
			openBulkRewriteModal(form, submitter)
		}, true)

		function openBulkRewriteModal(form, submitter) {
			const ids = getSelectedPostIds(form)
			if (!ids.length) {
				notice('warning', 'Select at least one item to rewrite.')
				return
			}

			active = {
				ids,
				type: getListObjectType(),
				mode: 'bulk',
			}
			modal.querySelector('[data-aiw-rewrite-title]').textContent = active.type === 'product'
				? 'Rewrite selected products with Clustova'
				: 'Rewrite selected posts with Clustova'
			modal.querySelector('[type="submit"]').textContent = 'Queue and start'
			setStatus(modal, 'info', ids.length + ' item(s) selected. Choose rewrite settings, then start background processing.')
			modal.hidden = false
			lastBulkButton = submitter || null
		}

		modal.addEventListener('click', function (event) {
			if (event.target.matches('[data-aiw-close]')) {
				modal.hidden = true
			}
		})

		modal.querySelector('form').addEventListener('submit', async function (event) {
			event.preventDefault()
			if (!active) return
			const submit = modal.querySelector('[type="submit"]')
			submit.disabled = true
			submit.textContent = active.mode === 'bulk' ? 'Starting...' : 'Rewriting...'
			setStatus(modal, 'info', active.mode === 'bulk'
				? 'Queueing selected items and starting background processing.'
				: 'Sending rewrite request to Clustova. This can take a minute for longer content.')
			const body = {
				mode: modal.querySelector('[name="mode"]').value,
				tone: modal.querySelector('[name="tone"]').value,
				word_count: parseInt(modal.querySelector('[name="word_count"]').value || '800', 10),
				update_title: modal.querySelector('[name="update_title"]').checked,
				update_excerpt: modal.querySelector('[name="update_excerpt"]').checked,
				update_seo_meta: modal.querySelector('[name="update_seo_meta"]').checked,
			}
			if (active.mode === 'bulk') {
				body.object_type = active.type
				body.object_ids = active.ids
			}
			const path = active.mode === 'bulk' ? 'rewrite-queue/bulk' : (
				active.type === 'product'
					? 'products/' + active.id + '/rewrite'
					: 'posts/' + active.id + '/rewrite'
			)
			try {
				const result = await api(path, { method: 'POST', body })
				if (active.mode === 'bulk') {
					const queued = result.queued || 0
					const skipped = result.skipped || 0
					setStatus(modal, 'success', 'Queued ' + queued + ' item(s). Opening rewrite queue...')
					notice('success', 'Queued ' + queued + ' item(s). Skipped ' + skipped + '.')
					window.location.href = result.rewrite_queue_url || 'admin.php?page=clustova-rewrite-queue'
				} else {
					setStatus(modal, 'success', 'Rewrite completed. Opening the updated item...')
					notice('success', 'Rewrite completed.')
					if (result.edit_url) {
						window.location.href = result.edit_url
					} else {
						window.location.reload()
					}
				}
			} catch (err) {
				const message = err.message || 'Rewrite failed.'
				setStatus(modal, 'error', message)
				notice('error', message)
				submit.disabled = false
				submit.textContent = active.mode === 'bulk' ? 'Queue and start' : 'Rewrite'
			}
		})
	}

	function shouldOpenBulkRewrite(form, submitter) {
		return getBulkAction(form, submitter) === 'clustova_aiw_rewrite'
	}

	function getBulkAction(form, submitter) {
		const top = form.querySelector('select[name="action"]')
		const bottom = form.querySelector('select[name="action2"]')
		if (submitter && submitter.id === 'doaction2') {
			if (bottom && bottom.value && bottom.value !== '-1') return bottom.value
			if (top && top.value && top.value !== '-1') return top.value
			return ''
		}
		if (top && top.value && top.value !== '-1') return top.value
		if (bottom && bottom.value && bottom.value !== '-1') return bottom.value
		return ''
	}

	function getSelectedPostIds(form) {
		return Array.from(form.querySelectorAll('tbody input[name="post[]"]:checked'))
			.map((input) => parseInt(input.value || '0', 10))
			.filter((id) => id > 0)
	}

	function getListObjectType() {
		const params = new URLSearchParams(window.location.search)
		return params.get('post_type') === 'product' ? 'product' : 'post'
	}

	function setStatus(modal, type, message) {
		const status = modal.querySelector('[data-aiw-rewrite-status]')
		if (!status) return
		status.className = 'aiw-rewrite-status'
		if (!message) {
			status.hidden = true
			status.textContent = ''
			return
		}
		status.hidden = false
		status.classList.add('aiw-rewrite-status-' + type)
		status.textContent = message
	}

	function buildModal() {
		const modal = document.createElement('div')
		modal.className = 'aiw-rewrite-modal'
		modal.hidden = true
		modal.innerHTML = [
			'<div class="aiw-rewrite-backdrop" data-aiw-close></div>',
			'<div class="aiw-rewrite-panel" role="dialog" aria-modal="true">',
			'<button type="button" class="button-link aiw-rewrite-close" data-aiw-close>×</button>',
			'<h2 data-aiw-rewrite-title>Rewrite with Clustova</h2>',
			'<form>',
			'<div class="aiw-rewrite-status" data-aiw-rewrite-status role="status" aria-live="polite" hidden></div>',
			'<label>Rewrite mode<select name="mode"><option value="improve">Improve</option><option value="seo_optimize">SEO optimize</option><option value="expand">Expand</option><option value="shorten">Shorten</option><option value="humanize">Humanize</option><option value="make_more_professional">More professional</option><option value="make_more_friendly">More friendly</option></select></label>',
			'<label>Tone<select name="tone"><option value="professional">Professional</option><option value="friendly">Friendly</option><option value="casual">Casual</option><option value="authoritative">Authoritative</option></select></label>',
			'<label>Target words<input type="number" name="word_count" min="50" max="3000" step="50" value="800"></label>',
			'<label><input type="checkbox" name="update_excerpt" checked> Update excerpt / short description</label>',
			'<label><input type="checkbox" name="update_seo_meta" checked> Update SEO meta</label>',
			'<label><input type="checkbox" name="update_title"> Allow title update for posts</label>',
			'<p class="description">Clustova stores a backup before updating content. Product price, SKU, stock, variations, shipping and attributes are never changed.</p>',
			'<p><button type="submit" class="button button-primary">Rewrite</button> <button type="button" class="button" data-aiw-close>Cancel</button></p>',
			'</form>',
			'</div>',
		].join('')
		return modal
	}
})()
