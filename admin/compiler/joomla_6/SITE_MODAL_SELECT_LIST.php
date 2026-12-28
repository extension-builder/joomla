<?php
/**
 * @package    Joomla.Component.Builder
 *
 * @created    4th September 2022
 * @author     Llewellyn van der Merwe <https://dev.vdm.io>
 * @git        Joomla Component Builder <https://git.vdm.dev/joomla/Component-Builder>
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

// No direct access to this JCB template file (EVER)
defined('_JCB_TEMPLATE') or die;
?>
###BOM###

###ADMIN_VIEWS_MODAL_HEADER###

\defined('_JEXEC') or die;###LICENSE_LOCKED_DEFINED###

$document = $this->getDocument();
$document->addScriptOptions('com_###component###.modalSelectRows', (object) $this->siteModalRows());
$document->getWebAssetManager()
	->useScript('core')
	->useScript('multiselect')
	->useScript('modal-content-select')
	->addInlineScript(<<<'JS'
document.addEventListener('click', (event) => {
	const link = event.target.closest('#adminForm [data-content-select]');
	if (!link) return;
	const rows = Joomla.getOptions('com_###component###.modalSelectRows', {});
	if (!Object.prototype.hasOwnProperty.call(rows, link.dataset.id)) {
		event.preventDefault();
		event.stopImmediatePropagation();
		return;
	}
	// The native helper reads the dataset during the subsequent bubble phase.
	Object.assign(link.dataset, rows[link.dataset.id]);
	delete link.dataset.uri;
	delete link.dataset.html;
}, true);
JS
	);
?>
###SITE_MODAL_SELECT_BODY######VIEWS_FOOTER_SCRIPT###
