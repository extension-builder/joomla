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

namespace VDM\Joomla\Tests\Componentbuilder\Compiler\Architecture\AdminViews;


use Joomla\CMS\Application\CMSApplicationInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesNamespace;
use VDM\Joomla\Componentbuilder\Compiler\Architecture\AdminViews\SiteModalSelect;
use VDM\Joomla\Componentbuilder\Compiler\Architecture\View\Placeholders;
use VDM\Joomla\Componentbuilder\Compiler\Builder\ContentMulti;
use VDM\Joomla\Componentbuilder\Compiler\Builder\ContentOne;
use VDM\Joomla\Componentbuilder\Compiler\Builder\PermissionFields;
use VDM\Joomla\Componentbuilder\Compiler\Field\SiteModalSelect as Fields;
use VDM\Joomla\Componentbuilder\Compiler\Interfaces\Architecture\AdminViews\ViewBodyInterface;
use VDM\Joomla\Componentbuilder\Compiler\Interfaces\Architecture\AdminViews\ListLinkInterface;
use VDM\Joomla\Componentbuilder\Compiler\Utilities\Structure;
use VDM\Joomla\Tests\Componentbuilder\Compiler\Architecture\ArchitectureTestCase;


/**
 * Site selector structure and registry generation.
 *
 * @since  6.3.0
 */
#[CoversClass(SiteModalSelect::class)]
#[UsesNamespace('VDM\Joomla\Componentbuilder\Compiler')]
final class SiteModalSelectTest extends ArchitectureTestCase
{
	/**
	 * Compile the target list once, keep an unrelated public view independent and break filter cycles.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testOnlyReachableTargetsAcquirePickerArtifacts(): void
	{
		$config = $this->config();
		$config->set('component_code_name', 'shop');
		$config->set('joomla_version', 6);
		$one = new ContentOne();
		$one->set('NAMESPACEPREFIX', 'Vendor');
		$one->set('ComponentNamespace', 'Shop');
		$multi = new ContentMulti();
		$xml = '<field name="country" type="ModalSelect" sql_title_table="#__shop_country"'
			. ' urlSelect="index.php?option=com_shop&amp;view=countries&amp;layout=modal" />';
		$multi->set('order|FIELDSETS', $xml);
		$multi->set('filter_countries|FIELDFILTERSETS', '<fields name="filter">' . $xml . '</fields>');
		$multi->set('countries|CHECKINCALL', "\n\t\t\$this->checkInNow();");
		$structure = $this->createMock(Structure::class);
		$built = [];
		$structure->expects($this->exactly(2))->method('build')->willReturnCallback(
			function (array $target, string $type) use (&$built): bool
			{
				$built[] = [$target, $type];

				return true;
			}
		);
		$multi->set('countries|MODAL_PICKER_MEMBERS', 'enhanced members');
		$body = $this->createMock(ViewBodyInterface::class);
		$body->expects($this->once())->method('getModal')->with('country', 'countries', true, true)->willReturn('custom picker body');
		$links = $this->createStub(ListLinkInterface::class);
		$links->method('getButtons')->willReturn('<a class="admin-task"></a>');
		$multi->set('countries|LISTBODY', '<a class="admin-task"></a><span>Authored title</span>');
		$subject = new SiteModalSelect($config,
			new Fields($this->permission(), new PermissionFields(), $this->createStub(CMSApplicationInterface::class)),
			$one, $multi, $structure, $body, $this->renderer(Placeholders::class), $links);
		$views = [];
		foreach (['order' => 'orders', 'country' => 'countries', 'customer' => 'customers'] as $single => $list)
		{
			$views[] = ['settings' => (object) ['name_single_code' => $single, 'name_list_code' => $list]];
		}
		$subject->build($views, ['order' => 'orders']);
		$this->assertSame([[['site' => 'sitemodalselect'], 'sitemodalselect'],
			[['site' => 'countries'], 'site_modal_select_list']], $built);
		$this->assertStringContainsString('order.country.filter.countries.country', $multi->get('sitemodalselect|SITE_MODAL_SELECT_FIELDS'));
		$this->assertStringContainsString('SiteModalSelectController', $one->get('SITE_MODAL_SELECT_DISPATCH'));
		$this->assertStringContainsString('ModalSelectForm::validate', $multi->get('order|SITE_MODAL_SELECT_VALIDATE'));
		$this->assertStringContainsString('siteModalScope === null', $multi->get('countries|CHECKINCALL'));
		$this->assertSame('<span>Authored title</span>', $multi->get('countries|SITE_MODAL_SELECT_ROWS'));
		$this->assertSame('custom picker body', $multi->get('countries|SITE_MODAL_SELECT_BODY'));
		$this->assertSame('', $multi->get('customers|SITE_MODAL_SELECT_VIEW'));
		$this->assertSame('', $multi->get('country|SITE_PICKER_EDIT_TRAIT'));
	}
}
