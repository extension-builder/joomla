/**
 * Keep the native Joomla Edit action in step with the selected record's permissions.
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
(() => {
	'use strict';

	const dialogs = new WeakMap();
	let opening = null;

	const apply = (wrapper) => {
		const field = wrapper.querySelector('.js-modal-content-select-field');
		const value = field.querySelector('.js-input-value').value;
		const button = field.querySelector('[data-button-action="edit"]');
		if (!value || value !== wrapper.dataset.jcbEditValue) {
			button?.remove();
			return;
		}
		if (!button) {
			const template = wrapper.querySelector('template.jcb-modal-edit-button');
			field.querySelector('.input-group').append(template.content.cloneNode(true));
		}
	};

	// Associate the clicked instance (including newly added subform rows) with its actual iframe.
	document.addEventListener('click', (event) => {
		const button = event.target.closest?.('[data-button-action]');
		const wrapper = button?.closest('.jcb-site-modal-select');
		opening = wrapper && ['select', 'create', 'edit'].includes(button.dataset.buttonAction) ? wrapper : null;
		if (opening && button.dataset.buttonAction === 'edit' && button.dataset.checkinUrl) {
			// The dialog and Joomla's close-triggered check-in request must identify the same checkout.
			const ticket = Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
			const config = JSON.parse(button.dataset.modalConfig);
			const src = new URL(config.src, document.baseURI);
			const checkin = new URL(button.dataset.checkinUrl, document.baseURI);
			src.searchParams.set('pickerDialog', ticket);
			checkin.searchParams.set('pickerDialog', ticket);
			config.src = src.href;
			button.dataset.modalConfig = JSON.stringify(config);
			button.dataset.checkinUrl = checkin.href;
		}
	}, true);

	document.addEventListener('joomla-dialog:open', (event) => {
		if (!opening || !event.target.matches('.joomla-dialog-content-select-field')) return;
		const frame = event.target.querySelector('iframe');
		if (frame?.contentWindow) dialogs.set(frame.contentWindow, { wrapper: opening, frame });
		opening = null;
	});

	// Joomla opens the iframe in its own bubbling click handler before this listener runs.
	document.addEventListener('click', () => { opening = null; });

	window.addEventListener('message', (event) => {
		if (event.origin !== window.location.origin || event.data?.messageType !== 'joomla:content-select') return;
		const dialog = dialogs.get(event.source);
		if (!dialog || !dialog.frame.isConnected || !dialog.wrapper.isConnected) return;
		const field = dialog.wrapper.querySelector('.js-modal-content-select-field');
		if (event.data.picker !== field.dataset.jcbPicker) return;

		dialog.wrapper.dataset.jcbEditValue = String(event.data.canEdit) === '1' ? String(event.data.id) : '';
		// Joomla writes the hidden value and emits change in its own message handler.
		queueMicrotask(() => apply(dialog.wrapper));
	}, true);

	document.addEventListener('change', (event) => {
		const wrapper = event.target.closest?.('.jcb-site-modal-select');
		if (wrapper && event.target.matches('.js-input-value')) apply(wrapper);
	});

	const refresh = (event) => {
		const root = event.detail?.row || event.target;
		if (root.matches?.('.jcb-site-modal-select')) apply(root);
		root.querySelectorAll?.('.jcb-site-modal-select').forEach(apply);
	};
	document.addEventListener('joomla:updated', refresh);
	document.addEventListener('subform-row-add', refresh);
})();
