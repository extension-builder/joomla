/**
 * Joomla Component Builder - context for native Joomla ModalSelect fields.
 * @license GNU General Public License version 2 or later
 */
(() => {
	'use strict';

	const installed = Symbol.for('JCB.ModalSelect');
	if (document[installed]) return;
	document[installed] = true;

	const picker = '.js-modal-content-select-field';
	const selector = ['unique-in-subform', 'modal-filters', 'cascade-filters', 'modal-filter-visibility']
		.map(name => picker + '[data-jcb-' + name + ']').join(',');
	const actionSelector = '[data-button-action="select"],[data-button-action="create"]';
	const states = new WeakMap();
	const subscribers = new WeakMap();
	const unresolved = new WeakMap();
	const pending = new WeakSet();
	const replay = new WeakMap();
	const internalChange = new WeakSet();
	let noticeId = 0;
	let activation = 0;
	class PickerError extends Error {}

	function message(key, fallback, name) {
		const translated = window.Joomla?.Text?._(key, fallback) || fallback;
		return name === undefined ? translated : translated.replace('%s', () => name);
	}

	function unavailable(name) {
		return message('JCB_MODAL_SOURCE_UNAVAILABLE', 'The filter source %s is unavailable.', name);
	}

	function announce(state, text) {
		if (!text && !state.notice) return;
		if (!state.notice) {
			const note = document.createElement('div');
			note.className = 'form-text';
			note.id = 'jcb-modal-help-' + (++noticeId);
			note.setAttribute('aria-live', 'polite');
			state.field.append(note);
			for (const el of [state.field.querySelector('.js-input-title'), ...state.actions]) {
				if (el) {
					const ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
					el.setAttribute('aria-describedby', [...ids, note.id].join(' '));
				}
			}
			state.notice = note;
		}
		// Some subform renderers clone live markup, so only update changed text.
		if (state.notice.textContent !== text) state.notice.textContent = text;
		state.notice.hidden = !text;
	}

	function rowContext(node, name) {
		while (node) {
			const owner = node.closest('joomla-field-subform');
			if (!owner) break;
			const selector = owner.getAttribute('repeatable-element');
			const row = selector && node.closest(selector);
			const context = { owner, row };
			// Joomla's repeatable layouts can render single-valued forms with the
			// same wrapper, but only a repeated row adds its group to the control name.
			if (row && row.closest('joomla-field-subform') === owner && name.startsWith(rowPrefix(context) + '[')
				&& owner.querySelector(':scope > .subform-repeatable-template-section')) return context;
			node = owner.parentElement;
		}
		return null;
	}

	function rowPrefix({ owner, row }) {
		return owner.getAttribute('name') + '[' + row.dataset.group + ']';
	}

	function parentPrefix(name) {
		const fieldName = name.replace(/\[\]$/, '');
		const bracket = fieldName.lastIndexOf('[');
		return bracket === -1 ? '' : fieldName.slice(0, bracket);
	}

	function mappings(field) {
		const result = [];
		const targets = new Set();
		const levels = new Map();
		for (const entry of (field.dataset.jcbSourceLevels || '').split(',').filter(Boolean)) {
			const match = /^([A-Za-z_][\w-]*):(\d+)$/.exec(entry.trim());
			if (!match) throw new PickerError(unavailable(entry));
			levels.set(match[1], Number(match[2]));
		}
		for (const [property, required] of [['jcbModalFilters', false], ['jcbCascadeFilters', true]]) {
			const text = field.dataset[property]?.trim();
			if (!text) continue;
			for (const entry of text.split(',')) {
				const match = /^\s*([a-zA-Z_][\w-]*)\s*=\s*(row|parent|form)\.([a-zA-Z_][\w-]*)\s*$/.exec(entry);
				if (!match || targets.has(match[1])) throw new PickerError(unavailable(entry.trim()));
				targets.add(match[1]);
				result.push({ target: match[1], scope: match[2], name: match[3], required, level: levels.get(match[1]) || 0 });
			}
		}
		return result;
	}

	function controls(state, binding) {
		const inputName = state.input.name;
		let context = rowContext(state.field, inputName);
		let container = state.form;
		let owner = null;
		const formControl = state.field.dataset.jcbFormControl;
		let prefix = formControl ?? (inputName.includes('[') ? inputName.split('[')[0] : '');
		let boundary = prefix;
		if (binding.scope !== 'form') {
			const sourceName = binding.scope === 'parent' ? context?.owner.getAttribute('name') : inputName;
			if (binding.scope === 'parent') {
				context = rowContext(context?.owner.parentElement, inputName);
				if (!context) return [];
			}
			if (context) {
				({ owner, row: container } = context);
				boundary = rowPrefix(context);
			} else {
				boundary = formControl ?? '';
			}
			prefix = parentPrefix(sourceName);
			if (boundary && prefix !== boundary && !prefix.startsWith(boundary + '[')) return [];
		}
		// The compiler resolves the lexical source definition. Ascend exactly its
		// number of static groups; a missing restricted source cannot fall back
		// to a different person's same-named field in an enclosing group.
		for (let level = 0; level < binding.level; level++) {
			if (prefix === boundary) return [];
			prefix = parentPrefix(prefix);
		}
		// form.elements also contains controls associated through HTML's form attribute.
		// namedItem returns either one control or a RadioNodeList of same-name controls.
		const named = key => {
			const match = state.form.elements.namedItem(key);
			return match instanceof Element ? [match] : Array.from(match || []);
		};
		const name = prefix ? prefix + '[' + binding.name + ']' : binding.name;
		const escaped = CSS.escape(name);
		const candidates = owner ? container.querySelectorAll('[name="' + escaped + '"],[name="' + escaped + '[]"]')
			: [...named(name), ...named(name + '[]')];
		const elements = Array.from(candidates)
			.filter(el => el.form === state.form && (el.name === name || el.name === name + '[]')
				&& el.matches('input,textarea,select') && !el.matches('.js-input-title')
				&& (rowContext(el, el.name)?.owner ?? null) === owner);
		if (elements.length === 1 || elements.every(el => el.type === 'radio') || elements.every(el => el.type === 'checkbox')) return elements;
		return [];
	}

	function read(elements) {
		if (!elements.length) return null;
		const first = elements[0];
		if (first.multiple) return Array.from(first.selectedOptions, option => option.value).filter(value => value !== '');
		if (first.type === 'radio' || first.type === 'checkbox') {
			const checked = elements.filter(el => el.checked).map(el => el.value);
			return first.type === 'checkbox' && (elements.length > 1 || first.name.endsWith('[]')) ? checked : checked[0] ?? '';
		}
		return first.value;
	}

	function label(binding) {
		const el = binding.elements[0];
		const title = el?.closest(picker)?.querySelector('.js-input-title') || el;
		return title?.labels?.[0]?.textContent.trim().replace(/\s*\*\s*$/, '')
			|| title?.closest('.control-group')?.querySelector('.control-label label')?.textContent.trim()
			|| binding.name;
	}

	function detach(state) {
		for (const binding of state.bindings) {
			for (const el of binding.elements || []) subscribers.get(el)?.delete(state);
		}
		unresolved.get(state.form)?.delete(state);
	}

	function bind(state) {
		detach(state);
		for (const binding of state.bindings) {
			binding.elements = controls(state, binding);
			binding.previous = JSON.stringify(read(binding.elements));
			if (binding.required) {
				for (const el of binding.elements) {
					if (!subscribers.has(el)) subscribers.set(el, new Set());
					subscribers.get(el).add(state);
				}
			}
		}
		if (state.bindings.some(binding => !binding.elements.length)) {
			if (!unresolved.has(state.form)) unresolved.set(state.form, new Set());
			unresolved.get(state.form).add(state);
		}
		gate(state);
	}

	function gate(state) {
		let reason = state.error;
		if (state.cyclic) reason ||= unavailable(state.field.dataset.jcbField || state.input.name);
		for (const binding of state.bindings) {
			const value = read(binding.elements);
			if (value === null) reason ||= unavailable(binding.scope + '.' + binding.name);
			else if (binding.required && !value.length) {
				reason ||= message('JCB_MODAL_FIRST_SELECT', 'First select %s.', label(binding));
			}
		}
		state.blocked = Boolean(reason);
		for (const button of state.actions) {
			if (state.blocked && !button.disabled) {
				button.disabled = true;
				state.gated.add(button);
			} else if (!state.blocked && state.gated.delete(button)) {
				button.disabled = false;
			}
		}
		announce(state, reason || '');
	}

	function initialise(field) {
		if (states.has(field)) return;
		const input = field.querySelector('.js-input-value');
		if (!input?.form) return;
		const state = { field, input, form: input.form, actions: [...field.querySelectorAll(actionSelector)],
			gated: new Set(), bindings: [], error: '', blocked: false, notice: null };
		try {
			state.bindings = mappings(field);
		} catch (e) {
			state.error = e.message;
		}
		states.set(field, state);
		bind(state);
		return state;
	}

	function visit(root, callback) {
		if (root.matches?.(selector)) callback(root);
		root.querySelectorAll(selector).forEach(callback);
	}

	function refresh(root) {
		const updated = [];
		visit(root, field => {
			const state = initialise(field);
			if (state) updated.push(state);
		});
		const form = root.closest?.('form');
		if (form) {
			for (const state of [...(unresolved.get(form) || [])]) {
				bind(state);
				updated.push(state);
			}
		}
		// Compile-time validation normally rejects cycles. Also guard dynamically
		// inserted definitions, retaining their values for the editor to correct.
		const checked = new Map();
		function cyclic(state, path) {
			if (checked.has(state)) return checked.get(state);
			if (path.has(state)) return true;
			path.add(state);
			const result = state.bindings.some(binding => binding.required && binding.elements.some(el => {
				const source = states.get(el.closest(picker));
				return source && cyclic(source, path);
			}));
			path.delete(state);
			checked.set(state, result);
			return result;
		}
		for (const state of updated) cyclic(state, new Set());
		for (const [state, result] of checked) {
			if (state.cyclic !== result) {
				state.cyclic = result;
				gate(state);
			}
		}
	}

	function onChange(event) {
		if (internalChange.has(event.target)) return;
		const queue = [];
		for (const state of subscribers.get(event.target) || []) {
			const changed = state.bindings.some(binding => binding.required && binding.elements.includes(event.target)
				&& JSON.stringify(read(binding.elements)) !== binding.previous);
			if (changed) queue.push(state);
		}
		const seen = new Set();
		for (const state of queue) {
			if (seen.has(state) || state.cyclic || !state.field.isConnected) continue;
			seen.add(state);
			// Joomla omits all editing buttons for a readonly or ACL-disabled picker.
			if (!state.field.querySelector('[data-button-action]')) continue;
			const title = state.field.querySelector('.js-input-title');
			if (title) title.value = '';
			if (state.input.value !== '') {
				state.input.value = '';
				internalChange.add(state.input);
				try {
					state.input.dispatchEvent(new CustomEvent('change', { bubbles: true, cancelable: true }));
				} finally {
					internalChange.delete(state.input);
				}
			}
			for (const child of subscribers.get(state.input) || []) queue.push(child);
		}
		// A picker can depend on both the changed field and a sibling cleared later in the queue.
		// Snapshot and gate only after all affected inputs have their final values.
		for (const state of seen) {
			for (const binding of state.bindings) binding.previous = JSON.stringify(read(binding.elements));
			gate(state);
		}
	}

	function exclusions(state) {
		if (state.field.dataset.jcbUniqueInSubform !== 'true') return [];
		const context = rowContext(state.field, state.input.name);
		if (!context) return [];
		const prefix = rowPrefix(context);
		const suffix = state.input.name.slice(prefix.length);
		const ids = new Set();
		for (const row of context.owner.getRows()) {
			if (row === context.row) continue;
			const name = rowPrefix({ owner: context.owner, row }) + suffix;
			const el = row.querySelector('.js-input-value[name="' + CSS.escape(name) + '"]');
			if (el?.value && rowContext(el, name)?.owner === context.owner) ids.add(el.value);
		}
		return [...ids];
	}

	function staticPresets(url) {
		const presets = Object.create(null);
		for (const [key, value] of [...url.searchParams]) {
			const match = /^filter\[([\w-]+)\](\[\d*\])?$/.exec(key) || /^filter_([\w-]+)(\[\d*\])?$/.exec(key);
			if (!match || ['filter_order', 'filter_order_dir'].includes(key.toLowerCase())) continue;
			const target = match[1];
			if (Object.hasOwn(presets, target)) {
				presets[target] = [].concat(presets[target], value);
			} else {
				presets[target] = match[2] ? [value] : value;
			}
			url.searchParams.delete(key);
		}
		return presets;
	}

	function openingId() {
		return Array.from(crypto.getRandomValues(new Uint8Array(16)), n => n.toString(16).padStart(2, '0')).join('');
	}

	function contextFor(state, src, opening) {
		const url = new URL(src, window.location.origin);
		if (url.origin !== window.location.origin) throw new PickerError(openFailed());
		const presets = staticPresets(url);
		const cascade = Object.create(null);
		for (const binding of state.bindings) {
			const value = read(controls(state, binding));
			if (value === null) throw new PickerError(unavailable(binding.scope + '.' + binding.name));
			if (binding.required && !value.length) throw new PickerError(message('JCB_MODAL_FIRST_SELECT', 'First select %s.', label(binding)));
			if (binding.required) {
				delete presets[binding.target];
				cascade[binding.target] = value;
			} else {
				presets[binding.target] = value;
			}
		}
		url.searchParams.delete('jcb_modal');
		url.searchParams.delete('jcb_modal_opening');
		const json = JSON.stringify({ presets, cascade, exclude: exclusions(state),
			visibility: state.field.dataset.jcbModalFilterVisibility || 'show',
			key: state.field.dataset.jcbKey || state.field.dataset.keyName || 'id', opening, initial: true });
		return { url, json };
	}

	function openFailed() {
		return message('JCB_MODAL_OPEN_FAILED', 'Could not open the filtered list. Please try again.');
	}

	async function storeContext(url, json, opening) {
		const token = window.Joomla?.getOptions('csrf.token');
		if (!token) throw new Error(openFailed());
		const endpoint = new URL(url);
		endpoint.searchParams.set('task', 'modalcontext.store');
		const response = await fetch(endpoint, { method: 'POST', mode: 'same-origin', credentials: 'same-origin',
			headers: { Accept: 'application/json' }, body: new URLSearchParams({ [token]: '1', jcb_modal: json }) });
		if (!response.ok) throw new Error(openFailed());
		const result = await response.json();
		if (!result.success || result.data?.opening !== opening) throw new Error(openFailed());
	}

	// Core parses the button's JSON synchronously in its bubbling click handler.
	function useNative(button, config, url) {
		const original = button.dataset.modalConfig;
		const current = JSON.stringify({ ...config, src: url.href });
		button.dataset.modalConfig = current;
		// Browser-generated clicks can drain microtasks between capture and bubble.
		setTimeout(() => {
			if (button.dataset.modalConfig === current) button.dataset.modalConfig = original;
		}, 0);
	}

	function stop(event) {
		event.preventDefault();
		event.stopImmediatePropagation();
	}

	document.addEventListener('click', event => {
		const button = event.target.closest?.('[data-button-action]');
		if (!button || !button.closest(picker) || !['select', 'create', 'edit'].includes(button.dataset.buttonAction)) return;
		const field = button.closest(selector);
		if (!field || button.dataset.buttonAction === 'edit') {
			activation++;
			return;
		}
		initialise(field);
		const state = states.get(field);
		if (!state) return;
		if (state.blocked || button.disabled || pending.has(button)) {
			stop(event);
			return;
		}
		const currentActivation = ++activation;
		if (button.dataset.buttonAction !== 'select') return;
		try {
			announce(state, '');
			const config = JSON.parse(button.dataset.modalConfig);
			if (replay.has(button)) {
				useNative(button, config, replay.get(button));
				replay.delete(button);
				return;
			}
			const opening = openingId();
			const { url, json } = contextFor(state, config.src, opening);
			const direct = new URL(url);
			direct.searchParams.set('jcb_modal', json);
			if (direct.href.length <= 1800) {
				useNative(button, config, direct);
				return;
			}
			stop(event);
			pending.add(button);
			storeContext(url, json, opening).then(() => {
				pending.delete(button);
				if (currentActivation !== activation || !button.isConnected || button.disabled || state.blocked) return;
				// The form may have changed while the POST was in flight.
				if (JSON.parse(button.dataset.modalConfig).src === config.src && contextFor(state, config.src, opening).json === json) {
					url.searchParams.set('jcb_modal_opening', opening);
					replay.set(button, url);
				}
				try { button.click(); } finally { replay.delete(button); }
			}).catch(() => {
				pending.delete(button);
				announce(state, openFailed());
			});
		} catch (error) {
			stop(event);
			announce(state, error instanceof PickerError ? error.message : openFailed());
		}
	}, true);

	document.addEventListener('change', onChange);
	document.addEventListener('input', onChange);
	document.addEventListener('joomla:updated', event => refresh(event.target));
	document.addEventListener('joomla:removed', event => visit(event.target, field => {
		const state = states.get(field);
		if (state) detach(state);
		states.delete(field);
	}));
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => refresh(document));
	else refresh(document);
})();
