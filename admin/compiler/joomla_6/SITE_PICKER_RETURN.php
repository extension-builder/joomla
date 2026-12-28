<?php
/**
 * @package    Joomla.Component.Builder
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JCB_TEMPLATE') or die;
?>
###BOM###

defined('_JEXEC') or die;

if (!$this->isModal)
{
	throw new \RuntimeException(\Joomla\CMS\Language\Text::_('JERROR_ALERTNOAUTHOR'), 403);
}
// Joomla's modal-content-select script delivers the one-time server result on load.
