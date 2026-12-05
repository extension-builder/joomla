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
namespace ###NAMESPACEPREFIX###\Component\###ComponentNamespace###\Site\Helper;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;

\defined('_JEXEC') or die;

/**
 * Dispatches only the generated list picker in the site application.
 *
 * @since  6.3.0
 */
trait SiteModalSelectController
{
	/**
	 * Display the modal using the current site identity and the target's administrator MVC.
	 *
	 * @return  void
	 * @throws  \RuntimeException
	 * @since   6.3.0
	 */
	public function jcbModalSelect(): void
	{
		if (!$this->app->isClient('site') || $this->app->getDocument()->getType() !== 'html')
		{
			throw new \RuntimeException(Text::_('JERROR_PAGE_NOT_FOUND'), 404);
		}

		if (!Session::checkToken('get'))
		{
			throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
		}

		$picker = $this->input->getCmd('picker', '');
		$parent = $this->input->getUint('pickerParent', 0);
		$field = SiteModalSelectHelper::authorise($picker, $parent);

		if (!$field['select'])
		{
			throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$list = $field['views'];
		$this->input->set('view', $list);
		$this->input->set('layout', 'modal');
		$this->input->set('tmpl', 'component');
		$this->input->set('titleKey', $field['key']);

		$language = $this->app->getLanguage();
		$language->load('com_###component###', JPATH_ADMINISTRATOR)
			|| $language->load('com_###component###', JPATH_ADMINISTRATOR . '/components/com_###component###');

		$model = $this->createModel($list, 'Administrator', [
			'jcb_modal_picker' => $picker,
			'jcb_modal_parent' => $parent
		]);
		$view = $this->createView($list, 'Administrator', 'Html', ['layout' => 'modal']);

		if (!$model || !$view)
		{
			throw new \RuntimeException(Text::_('JERROR_PAGE_NOT_FOUND'), 404);
		}

		$view->setSiteModalPicker($picker, $parent, $field);
		$view->setModel($model, true);
		$view->setDocument($this->app->getDocument());
		$this->app->allowCache(false);
		$view->display();
	}
}
