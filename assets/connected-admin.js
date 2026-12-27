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
		assistant_name: __('Assistant name', 'doorman-ai'),
		greeting: __('Greeting', 'doorman-ai'),
		business: __('Business facts', 'doorman-ai'),
		instructions: __('Instructions', 'doorman-ai'),
		chat_enabled: __('Chat', 'doorman-ai'),
		voice_enabled: __('Voice', 'doorman-ai'),
		agents_enabled: __('Personal agents', 'doorman-ai'),
		requests_enabled: __('Take requests', 'doorman-ai'),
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
		status.textContent = __('Session ended.', 'doorman-ai');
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
		const show = (value) =>
			typeof value === 'boolean'
				? value
					? __('On', 'doorman-ai')
					: __('Off', 'doorman-ai')
				: value;
		for (const key of keys) {
			const row = document.createElement('p');
			row.style.whiteSpace = 'pre-wrap';
			row.style.overflowWrap = 'anywhere';
			row.textContent =
				labels[key] + '\n' + show(base[key]) + ' → ' + show(changes[key]);
			review.append(row);
		}
		const apply = document.createElement('button');
		apply.type = 'button';
		apply.className = 'button button-primary';
		apply.textContent = __('Apply draft to form', 'doorman-ai');
		apply.onclick = () => {
			if (session !== connection || !unchanged(base)) {
				close();
				status.textContent = __(
					'Settings changed. Save or reload before connecting again.',
					'doorman-ai',
				);
				return;
			}
			for (const key of keys) {
				const el = control(key);
				if (el.type === 'checkbox') el.checked = changes[key];
				else el.value = changes[key];
				el.dispatchEvent(new Event('change', { bubbles: true }));
			}
			close();
			status.textContent = __(
				'Draft applied. Check your settings and choose Save Changes to publish, or reload to discard.',
				'doorman-ai',
			);
		};
		review.append(apply);
		status.textContent = __(
			'Review proposed changes. Nothing has been saved.',
			'doorman-ai',
		);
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
		active.port.onmessage = (event) => handle(active, event.data);
		active.tab.postMessage(
			{ type: 'drmn-admin-v1', ticket: active.ticket },
			origin,
			[channel.port2],
		);
		status.textContent = __(
			'Connected for this session. Keep this page open.',
			'doorman-ai',
		);
	});
	launch.onclick = () => {
		close();
		if (location.protocol !== 'https:' || !window.crypto?.randomUUID) {
			status.textContent = __('Use HTTPS to connect to Admin.', 'doorman-ai');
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
				'Allow a new tab for Admin or use the local settings below.',
				'doorman-ai',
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
			'Finish signing in to Doorman Admin in the new tab. This session lasts up to 30 minutes.',
			'doorman-ai',
		);
	};
	end.onclick = close;
	window.addEventListener('pagehide', close);
})();
