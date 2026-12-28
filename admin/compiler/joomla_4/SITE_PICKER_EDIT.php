<?php
/**
 * @package    Joomla.Component.Builder
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JCB_TEMPLATE') or die;
?>
###BOM###

###SITE_ADMIN_VIEW_HEADER###

defined('_JEXEC') or die;

$ticket = $this->getModel()->getState('jcb.picker.dialog');
if (!$this->isModal || !$ticket)
{
	throw new \RuntimeException(\Joomla\CMS\Language\Text::_('JERROR_ALERTNOAUTHOR'), 403);
}
?>
<form action="<?php echo \Joomla\CMS\Router\Route::_('index.php?option=com_###component###&tmpl=component'); ?>" method="post" name="adminForm" id="adminForm" class="form-validate" enctype="multipart/form-data">
	<div class="mb-3">
		<button type="submit" class="btn btn-success"><?php echo \Joomla\CMS\Language\Text::_('JSAVE'); ?></button>
		<button type="submit" class="btn btn-secondary" name="pickerCancel" value="1" formnovalidate><?php echo \Joomla\CMS\Language\Text::_('JCANCEL'); ?></button>
	</div>
	<input type="hidden" name="pickerDialog" value="<?php echo htmlspecialchars($ticket, ENT_QUOTES, 'UTF-8'); ?>">
	###PICKER_EDIT_BODY###
</form>###EDITBODYSCRIPT###
