// Enhance the existing WordPress settings form. Every section stays in the same submission.
(() => {
	'use strict';
	const root = document.querySelector('.rejima-ui');
	if (!root) return;

	const form = root.querySelector('#rj-settings');
	const links = Array.from(root.querySelectorAll('#rj-links a'));
	const panels = Array.from(root.querySelectorAll('.rj-content section'));
	const menu = root.querySelector('.rj-menu');
	const bar = root.querySelector('.rj-save');
	const status = bar.querySelector('[role=status]');
	const search = root.querySelector('#rj-find');
	const results = root.querySelector('#rj-results');
	const label = node => node.textContent.trim().replace(/\s+/g, ' ');
	const panelId = node => node.id || 'rj-' + node.dataset.extra;
	const anchor = id => links.find(link => link.hash === '#' + id);
	// WordPress fields that change without a user edit: restored nonces and the return address.
	const bookkeeping = new Set(['_wpnonce', '_wp_http_referer', 'option_page', 'action']);
	const serialize = source => {
		const data = new URLSearchParams();
		for (const [name, value] of new FormData(source)) {
			if (!bookkeeping.has(name)) data.append(name, value);
		}
		return data.toString();
	};
	function savedValues() {
		// The browser may have restored edits before this script ran. Reset only
		// a detached copy so native input, checkbox and select defaults apply.
		const defaults = form.cloneNode(true);
		defaults.reset();
		return serialize(defaults);
	}
	const saved = savedValues();
	let active;
	let dirty = false;

	function updateBar() {
		bar.hidden = !dirty && !form.contains(active);
		bar.querySelector('button').disabled = !dirty;
		status.textContent = dirty ? status.dataset.dirty : status.dataset.clean;
	}
	function trackChanges() {
		dirty = saved !== serialize(form);
		if (dirty) root.querySelectorAll('#setting-error-settings_updated').forEach(notice => { notice.hidden = true; });
		updateBar();
	}
	function closeMenu() {
		menu.setAttribute('aria-expanded', 'false');
	}
	function show(id, focus = false) {
		const link = anchor(id);
		if (!link) return;
		active = document.getElementById(id);
		for (const item of links) {
			if (item === link) item.setAttribute('aria-current', 'location');
			else item.removeAttribute('aria-current');
		}
		for (const panel of panels) panel.hidden = panelId(panel) !== id;
		menu.querySelector('strong').textContent = label(link);
		closeMenu();
		updateBar();
		if (focus) {
			active.focus({ preventScroll: true });
			root.scrollIntoView({ block: 'start' });
		}
	}
	function navigate(id) {
		if (!anchor(id)) return;
		if (location.hash !== '#' + id) history.pushState(null, '', '#' + id);
		show(id, true);
	}
	root.addEventListener('click', event => {
		const link = event.target.closest('a[href^="#rj-"]');
		if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
		event.preventDefault();
		navigate(link.hash.slice(1));
	});
	menu.addEventListener('click', () => menu.setAttribute('aria-expanded', String(menu.getAttribute('aria-expanded') !== 'true')));
	root.querySelector('.rj-nav').addEventListener('keydown', event => {
		if (event.key === 'Escape' && menu.offsetWidth) {
			closeMenu();
			menu.focus();
		}
	});
	window.addEventListener('hashchange', () => show(anchor(location.hash.slice(1)) ? location.hash.slice(1) : 'rj-overview', true));

	form.addEventListener('input', trackChanges);
	form.addEventListener('change', trackChanges);
	window.addEventListener('pageshow', trackChanges);
	window.addEventListener('beforeunload', event => {
		if (dirty) {
			event.preventDefault();
			event.returnValue = '';
		}
	});
	// Reveal the first invalid field before the browser tries to focus a hidden control.
	form.addEventListener('invalid', event => {
		if (event.target !== form.querySelector(':invalid')) return;
		const panel = event.target.closest('section');
		if (panel) navigate(panel.id);
		const details = event.target.closest('details');
		if (details) details.open = true;
	}, true);
	form.addEventListener('submit', event => {
		if (event.defaultPrevented) return;
		dirty = false;
		// WordPress uses this field to return to the settings page after a save. Keep it
		// relative: options.php rejects absolute addresses outside the home_url() host,
		// which differs from the admin host on some installs.
		const back = new URL(form.dataset.return, location.href);
		form.elements._wp_http_referer.value = location.pathname + back.search + '#' + active.id;
	});

	form.querySelectorAll('.rj-template').forEach(details => {
		details.addEventListener('toggle', () => {
			if (!details.open || !details.querySelector('summary:focus')) return;
			if (details.getBoundingClientRect().bottom > window.innerHeight - bar.offsetHeight) {
				details.scrollIntoView({ block: 'center' });
			}
		});
	});

	// Index labels and section names only. Do not copy saved values or credentials.
	const entries = [];
	for (const link of links) {
		const id = link.hash.slice(1);
		entries.push({ id, name: label(link), group: '' });
		for (const panel of panels.filter(item => panelId(item) === id)) {
			for (const field of panel.querySelectorAll('input:not([type=hidden]):not([type=submit]),select,textarea')) {
				const row = field.closest('tr');
				const heading = field.closest('details')?.querySelector('summary') || row?.querySelector('th');
				const parts = [heading, ...field.labels].filter(Boolean).map(label);
				const name = [...new Set(parts)].join(' · ');
				if (name) entries.push({ id, name, group: label(link), field, options: field.options ? label(field) : '' });
			}
		}
	}
	for (const link of root.querySelectorAll('.rj-tools a, .rj-hero a, .rj-content section:not(#rj-overview) > a')) {
		entries.push({ name: label(link.querySelector('strong') || link), destination: link });
	}
	function closeSearch() {
		results.hidden = true;
		results.replaceChildren();
		root.querySelector('#rj-search-status').textContent = '';
	}
	function findSettings() {
		const query = search.value.toLocaleLowerCase().trim();
		if (!query) return closeSearch();
		const words = query.split(/\s+/);
		const matches = entries.filter(entry => {
			const text = ([entry.name, entry.group, entry.options].join(' ')).toLocaleLowerCase();
			return words.every(word => text.includes(word));
		});
		results.replaceChildren();
		if (!matches.length) results.textContent = root.querySelector('#rj-empty').content.textContent;
		for (const entry of matches) {
			const button = document.createElement('button');
			button.type = 'button';
			button.textContent = entry.name;
			if (entry.group) {
				const section = document.createElement('small');
				section.textContent = entry.group;
				button.append(section);
			}
			button.addEventListener('click', () => {
				search.value = '';
				closeSearch();
				if (entry.destination) return entry.destination.click();
				navigate(entry.id);
				if (!entry.field) return;
				const details = entry.field.closest('details');
				if (details) details.open = true;
				entry.field.focus({ preventScroll: true });
				entry.field.scrollIntoView({ block: 'center' });
			});
			results.append(button);
		}
		root.querySelector('#rj-search-status').textContent = matches.length ? matches[0].name : results.textContent;
		results.hidden = false;
	}
	search.addEventListener('input', findSettings);
	search.addEventListener('focus', findSettings);
	const finder = search.closest('.rj-search');
	// Keep focus in the search box until the click fires, including in Safari.
	results.addEventListener('mousedown', event => {
		if (event.target.closest('button')) event.preventDefault();
	});
	finder.addEventListener('focusout', event => {
		if (!finder.contains(event.relatedTarget)) closeSearch();
	});
	finder.addEventListener('keydown', event => {
		// Leave keys that confirm or cancel IME composition to the input method.
		if (event.isComposing || event.keyCode === 229) return;
		if (event.key === 'Escape') {
			search.focus();
			closeSearch();
		} else if (event.key === 'Enter' && event.target === search && !results.hidden) {
			event.preventDefault();
			results.querySelector('button')?.click();
		} else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
			if (results.hidden || (event.target === search && event.key === 'ArrowUp')) return;
			const next = event.key === 'ArrowDown'
				? (event.target === search ? results.firstElementChild : event.target.nextElementSibling)
				: (event.target.previousElementSibling || search);
			if (next) {
				event.preventDefault();
				next.focus();
			}
		}
	});

	let initial = location.hash.slice(1);
	if (!anchor(initial)) initial = 'rj-' + root.dataset.initial;
	if (!location.hash && initial !== 'rj-overview') history.replaceState(null, '', '#' + initial);
	show(initial);
	trackChanges();
	finder.hidden = false;
	menu.hidden = false;
	root.classList.add('rj-ready');
})();
