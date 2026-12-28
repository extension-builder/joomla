<?php
/**
 * @package    Joomla.Component.Builder
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JCB_TEMPLATE') or die;
?>
###BOM###
use Joomla\CMS\Factory;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Uri\Uri;
use ###NAMESPACEPREFIX###\Component\###ComponentNamespace###\Site\Helper\SiteModalSelectHelper;

defined('_JEXEC') or die;

$picker = (string) ($displayData['dataAttributes']['data-jcb-picker'] ?? '');
$parentId = (int) ($displayData['dataAttributes']['data-jcb-picker-parent'] ?? 0);
$definition = null;
try
{
	$definition = SiteModalSelectHelper::authorise($picker, $parentId);
}
catch (\RuntimeException $exception)
{
	// The stored relationship still belongs to its owner, even when the target list is inaccessible.
}
$value = (string) ($displayData['value'] ?? '');
$item = $definition !== null && $value !== '' ? SiteModalSelectHelper::find($definition, $value) : null;
$displayData['valueTitle'] = $item ? (string) ($item->{$definition['title']} ?? '') : '';
$flags = $displayData['canDo'];
$displayData['canDo'] = ['select' => false, 'new' => false, 'edit' => false, 'clear' => false];
$mayOfferEdit = false;

if ($definition !== null)
{
	$displayData['canDo']['select'] = !empty($flags['select']) && !empty($definition['select']);
	$displayData['canDo']['clear'] = !empty($flags['clear']) && !empty($definition['clear']);

	// Keep the view in the query string for the short-context POST even when a public SEF menu
	// uses the same view name. The site picker task still derives its model from the authorised field.
	$contextAttributes = ['data-jcb-unique-in-subform', 'data-jcb-modal-filters', 'data-jcb-cascade-filters', 'data-jcb-modal-filter-visibility'];
	if ($displayData['canDo']['select'] && array_intersect($contextAttributes, array_keys($displayData['dataAttributes'])))
	{
		$app = Factory::getApplication();
		$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
		$url = new Uri(Uri::root(true) . '/' . $displayData['urls']['select']);
		if ($itemId = $input->getUint('Itemid'))
		{
			$url->setVar('Itemid', $itemId);
		}
		if ($lang = $input->getCmd('lang'))
		{
			$url->setVar('lang', $lang);
		}
		$displayData['urls']['select'] = $url->toString();
	}

	if (!empty($definition['siteEdit']) && empty($definition['filterOnly']))
	{
		$displayData['urls']['checkin'] = 'index.php?option=com_###component###&task=' . $definition['view']
			. '.jcbModalDismiss&picker=' . rawurlencode($picker) . '&pickerParent=' . $parentId;
		$displayData['canDo']['new'] = !empty($flags['new']) && !empty($definition['allowNew'])
			&& SiteModalSelectHelper::canCreate($definition);
		$mayOfferEdit = empty($displayData['readonly']) && empty($displayData['disabled'])
			&& !empty($flags['edit']) && !empty($definition['allowEdit']);
		$displayData['canDo']['edit'] = $mayOfferEdit && $item && SiteModalSelectHelper::canEdit($definition, $item);
	}
}

if (!$mayOfferEdit)
{
	echo LayoutHelper::render('joomla.form.field.modal-select', $displayData);
	return;
}

$wa = Factory::getApplication()->getDocument()->getWebAssetManager();
$asset = 'com_###component###.site-modal-select';
if (!$wa->assetExists('script', $asset))
{
	$wa->registerScript($asset, 'com_###component###/site/site-modal-select.js', ['version' => 'auto'], ['defer' => true], ['modal-content-select-field']);
}
$wa->useScript($asset);

$editValue = $displayData['canDo']['edit'] ? $value : '';
?>
<div class="jcb-site-modal-select" data-jcb-edit-value="<?php echo htmlspecialchars($editValue, ENT_QUOTES, 'UTF-8'); ?>">
	<?php echo LayoutHelper::render('joomla.form.field.modal-select', $displayData); ?>
	<template class="jcb-modal-edit-button">
		<?php
		// Joomla binds actions on the field container; newly inserted buttons use its normal dialog handler.
		$displayData['canDo'] = ['select' => false, 'new' => false, 'edit' => true, 'clear' => false];
		$displayData['value'] = '1';
		echo LayoutHelper::render('joomla.form.field.modal-select.buttons', $displayData);
		?>
	</template>
</div>
