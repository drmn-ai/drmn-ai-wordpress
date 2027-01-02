// Session lives in the two tabs. It cannot outlive the authenticated wp-admin page.
(() => {
	const panel = document.querySelector('#doorman-connected');
	if (!panel) return;
	const { __ } = wp.i18n;
	const origin = 'https://app.drmn.ai';
	const launch = panel.querySelector('[data-launch]');
	const end = panel.querySelector('[data-end]');
	const status = panel.querySelector('[role=status]');
	const review = panel.querySelector('[data-review]');
	const labels = {
		assistant_name: __('Doorman name', 'drmn-ai'),
		greeting: __('First message', 'drmn-ai'),
		business: __('Business facts', 'drmn-ai'),
		pages_scope: __('Pages the assistant reads', 'drmn-ai'),
		instructions: __('Instructions', 'drmn-ai'),
		chat_enabled: __('Chat', 'drmn-ai'),
		voice_enabled: __('Voice', 'drmn-ai'),
		agents_enabled: __('Personal agents', 'drmn-ai'),
		requests_enabled: __('Take requests', 'drmn-ai'),
	};
	const fields = Object.keys(labels);
	let session;
	const control = (key) => document.getElementById('fd-' + key);
	const current = (key) => {
		const el = control(key);
		return el.type === 'checkbox' ? el.checked : el.value;
	};
	function unchanged(base) {
		return fields.every(
			(key) =>
				control(key) &&
				current(key) ===
					(typeof base[key] === 'string'
						? base[key].replace(/\r\n?/g, '\n')
						: base[key]),
		);
	}
	function close() {
		if (!session) return;
		clearInterval(session.timer);
		session.port?.postMessage({ ended: true });
		session.port?.close();
		session = undefined;
		end.hidden = true;
		review.replaceChildren();
		status.textContent = __('Session ended.', 'drmn-ai');
	}
	function stage(connection, base, changes) {
		const keys = Object.keys(changes);
		if (
			!keys.length ||
			!keys.every((key) => fields.includes(key)) ||
			!unchanged(base)
		)
			return false;
		review.replaceChildren();
		const show = (key, value) => {
			if (key === 'pages_scope')
				return value === 'menus'
					? __('Only pages in your menus', 'drmn-ai')
					: __('All published pages', 'drmn-ai');
			if (typeof value === 'boolean') return value ? __('On', 'drmn-ai') : __('Off', 'drmn-ai');
			return value;
		};
		for (const key of keys) {
			const row = document.createElement('p');
			row.style.whiteSpace = 'pre-wrap';
			row.style.overflowWrap = 'anywhere';
			row.textContent =
				labels[key] + '\n' + show(key, base[key]) + ' → ' + show(key, changes[key]);
			review.append(row);
		}
		const apply = document.createElement('button');
		apply.type = 'button';
		apply.className = 'button button-primary';
		apply.textContent = __('Apply draft to form', 'drmn-ai');
		apply.onclick = () => {
			if (session !== connection || !unchanged(base)) {
				close();
				status.textContent = __(
					'Settings changed. Save or reload before connecting again.',
					'drmn-ai',
				);
				return;
			}
			for (const key of keys) {
				const el = control(key);
				if (el.type === 'checkbox') el.checked = changes[key];
				else {
					el.value = changes[key];
					el.dispatchEvent(new Event('input', { bubbles: true }));
				}
				el.dispatchEvent(new Event('change', { bubbles: true }));
			}
			close();
			const changed = control(keys[0]);
			const panelId = changed.closest('.doorman-ai-panel')?.id.replace('doorman-panel-', '');
			if (panelId) document.querySelector('#doorman-ai-tabs [data-tab="' + panelId + '"]')?.click();
			changed.focus();
			status.textContent = __(
				'Draft applied. Check your settings and choose Save Changes to publish, or reload to discard.',
				'drmn-ai',
			);
		};
		review.append(apply);
		status.textContent = __(
			'Review proposed changes. Nothing has been saved.',
			'drmn-ai',
		);
		document.querySelector('#doorman-ai-tabs [data-tab="overview"]')?.click();
		panel.scrollIntoView({ block: 'start' });
		return true;
	}
	async function handle(connection, data) {
		if (session !== connection || !data || !Number.isSafeInteger(data.id))
			return;
		const { id, request } = data;
		if (connection.busy || !['test', 'read', 'review'].includes(request?.op))
			return;
		connection.busy = true;
		try {
			const result = await fetch(window.ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				mode: 'same-origin',
				redirect: 'error',
				cache: 'no-store',
				body: new URLSearchParams({
					action: 'doorman_admin_preview',
					nonce: panel.dataset.nonce,
					request: JSON.stringify(request),
				}),
			});
			const reply = await result.json();
			if (session !== connection) return;
			if (
				reply.success &&
				request.op === 'review' &&
				!stage(connection, request.base, reply.data.fields)
			) {
				connection.port.postMessage({ id, success: false, data: 'stale' });
			} else {
				connection.port.postMessage({
					id,
					success: reply.success === true,
					data: reply.data,
				});
			}
		} catch {
			if (session === connection)
				connection.port.postMessage({ id, success: false, data: 'denied' });
		} finally {
			connection.busy = false;
		}
	}
	window.addEventListener('message', (event) => {
		const active = session;
		if (
			!active ||
			active.port ||
			event.origin !== origin ||
			event.source !== active.tab ||
			event.data?.type !== 'drmn-ready-v1' ||
			event.data.ticket !== active.ticket
		)
			return;
		const channel = new MessageChannel();
		active.port = channel.port1;
		// Navigation stays in this tab. No URL, provider request or form submission.
		const routes = new Map();
		for (const link of document.querySelectorAll('#doorman-ai-tabs a[data-tab], .drmn-play-tabs a[data-tab]')) {
			routes.set(link.dataset.tab, link);
		}
		if (routes.has('knowledge') && control('skip_pages')) routes.set('skip_pages', routes.get('knowledge'));
		active.port.onmessage = (event) => {
			if (session !== active) return;
			const key = event.data?.show;
			const link = routes.get(key);
			if (link) {
				link.click();
				const target = key === 'skip_pages' ? control(key) : link;
				target.focus({ preventScroll: true });
				(key === 'skip_pages' ? target : link.closest('nav') || link).scrollIntoView({ block: 'center' });
				return;
			}
			handle(active, event.data);
		};
		active.tab.postMessage(
			{ type: 'drmn-admin-v1', ticket: active.ticket, shopperTab: routes.has('shopper'), routes: [...routes.keys()] },
			origin,
			[channel.port2],
		);
		status.textContent = __(
			'Connected for this session. Keep this page open.',
			'drmn-ai',
		);
	});
	launch.onclick = () => {
		close();
		if (location.protocol !== 'https:' || !window.crypto?.randomUUID) {
			status.textContent = __('Use HTTPS to open the preview on drmn.ai.', 'drmn-ai');
			return;
		}
		const ticket = crypto.randomUUID();
		const tab = window.open(
			origin +
				'/connect#' +
				new URLSearchParams({ wp: location.origin, ticket }),
			'_blank',
		);
		if (!tab || tab.closed) {
			status.textContent = __(
				'Allow a new tab for drmn.ai or use the local settings below.',
				'drmn-ai',
			);
			return;
		}
		const until = Date.now() + 30 * 60 * 1000;
		session = {
			tab,
			ticket,
			timer: setInterval(() => {
				if (tab.closed || Date.now() >= until) close();
			}, 1000),
		};
		end.hidden = false;
		status.textContent = __(
			'Keep this page open. Sign in to drmn.ai in the new tab, then choose Playground. This session lasts up to 30 minutes.',
			'drmn-ai',
		);
	};
	end.onclick = close;
	window.addEventListener('pagehide', close);
})();
