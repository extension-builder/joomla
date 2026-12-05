<?php
/**
 * @package    Joomla.Component.Builder.Tests
 *
 * @created    5th December, 2026
 * @author     Llewellyn van der Merwe <https://dev.vdm.io>
 * @git        Joomla Component Builder <https://git.vdm.dev/joomla/Component-Builder>
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace VDM\Joomla\Tests\Componentbuilder\Compiler\Field;


use Joomla\CMS\Application\CMSApplicationInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesNamespace;
use VDM\Joomla\Componentbuilder\Compiler\Builder\PermissionFields;
use VDM\Joomla\Componentbuilder\Compiler\Field\SiteModalSelect;
use VDM\Joomla\Tests\Componentbuilder\Compiler\Architecture\ArchitectureTestCase;


/**
 * Source form resolution and field-specific ACL contracts.
 *
 * @since  6.3.0
 */
#[CoversClass(SiteModalSelect::class)]
#[UsesNamespace('VDM\Joomla\Componentbuilder\Compiler')]
final class SiteModalSelectTest extends ArchitectureTestCase
{
	/**
	 * Build from the final field path, returning both per-field key and label contracts.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testNestedAndDirectFieldsKeepTheirSeparateScopes(): void
	{
		$acl = new PermissionFields();
		$acl->set('order.lines.edit', 'subform');
		$permission = $this->permissionWith(['country|core.access' => 'country.access'],
			['country.access|country' => 'country'], ['country.access|country' => 'country']);
		$fields = new SiteModalSelect($permission, $acl, $this->createStub(CMSApplicationInterface::class));
		$direct = '<field type="ModalSelect" name="shipping" sql_title_table="#__shop_country" sql_title_key="id"'
			. ' sql_title_column="name" urlSelect="index.php?option=com_shop&amp;view=countries&amp;layout=modal" />';
		$line = '<field type="ModalSelect" name="country" sql_title_table="#__shop_country" sql_title_key="guid"'
			. ' sql_title_column="code" urlSelect="index.php?option=com_shop&amp;view=countries&amp;layout=modal&amp;titleKey=guid"'
			. ' edit="true" clear="false" urlEdit="index.php?option=com_shop&amp;task=country.edit&amp;guid={id}&amp;layout=modal" />';
		$xml = '<fieldset name="details">' . $direct . '<field name="lines" type="subform" fieldname="productLine" multiple="true">'
			. '<form><fieldset name="row">' . $line . '</fieldset></form></field></fieldset>';
		$definitions = $fields->discover($xml, 'shop', 'order', ['countries' => 'country'], ['country' => 'countries']);
		$this->assertSame(['order.shipping', 'order.lines.country'], array_keys($definitions));
		$this->assertSame('id', $definitions['order.shipping']['key']);
		$this->assertSame('code', $definitions['order.lines.country']['title']);
		$this->assertSame(['lines', 'country'], $definitions['order.lines.country']['path']);
		$this->assertSame([true, false], $definitions['order.lines.country']['multiple']);
		$this->assertSame(['productLine', 'country'], $definitions['order.lines.country']['rowNames']);
		$this->assertSame(['order.edit.lines'], $definitions['order.lines.country']['fieldActions']);
		$this->assertSame('country.access', $definitions['order.lines.country']['access']);
		$this->assertSame('country.access', $definitions['order.lines.country']['itemAccess']);
		$this->assertTrue($definitions['order.lines.country']['allowEdit']);
		$this->assertFalse($definitions['order.lines.country']['clear']);
		$this->assertFalse($definitions['order.shipping']['allowEdit']);
	}

	/**
	 * A custom filter, foreign route, and real public site layout must keep their original semantics.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testOnlyDeclaredCanonicalLocalPickerIsPromoted(): void
	{
		$app = $this->createMock(CMSApplicationInterface::class);
		$app->expects($this->once())->method('enqueueMessage')->with($this->stringContains('order.limited'), 'warning');
		$fields = new SiteModalSelect($this->permission(), new PermissionFields(), $app);
		$links = [
			'limited' => 'index.php?option=com_shop&amp;view=countries&amp;layout=modal&amp;filter_order=na',
			'foreign' => 'https://example.org/index.php?option=com_shop&amp;view=countries&amp;layout=modal',
			'other' => 'index.php?option=com_elsewhere&amp;view=countries&amp;layout=modal',
			'public' => 'index.php?option=com_shop&amp;view=countries&amp;layout=public',
			'local' => 'index.php?option=com_shop&amp;view=countries&amp;layout=modal',
			'plugin' => 'index.php?option=com_shop&amp;view=countries&amp;layout=modal&amp;filter[extension_type]=plugins',
			'group' => 'index.php?option=com_shop&amp;view=countries&amp;layout=modal&amp;filter[getgroup]=main',
			'presets' => 'index.php?option=com_shop&amp;view=countries&amp;layout=modal&amp;filter_published=1'
				. '&amp;filter[tags][]=red&amp;filter[tags][]=green&amp;filter_regions[2]=na&amp;filter_regions[4]=za'
		];
		$xml = '';
		foreach ($links as $name => $link)
		{
			$xml .= '<field name="' . $name . '" type="ModalSelect" sql_title_table="#__shop_country"'
				. ' urlSelect="' . $link . '"/>';
		}
		$definitions = $fields->discover($xml, 'shop', 'order', ['countries' => 'country'], []);
		$this->assertSame(['order.local', 'order.plugin', 'order.group', 'order.presets'], array_keys($definitions));
		$this->assertSame(['extension_type' => 'plugins'], $definitions['order.plugin']['fixedFilters']);
		$this->assertSame(['getgroup' => 'main'], $definitions['order.group']['fixedFilters']);
		$this->assertSame(['tags' => ['red', 'green'], 'published' => '1', 'regions' => ['na', 'za']],
			$definitions['order.presets']['fixedFilters']);
		$this->assertSame('core.manage', $definitions['order.local']['access']);
		$this->assertFalse($definitions['order.local']['siteEdit']);
	}
}
