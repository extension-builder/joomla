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

namespace VDM\Tests\Contract;


use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Extension\MVCComponent;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Language;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Table\Table;
use Joomla\CMS\User\User;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use VDM\Tests\Support\JoomlaTestCase;


/**
 * Run the installed-component helper template with controlled MVC and ACL boundaries.
 *
 * @since  6.3.0
 */
#[CoversNothing]
final class SiteModalSelectHelperTest extends JoomlaTestCase
{
	/**
	 * Unique fixture namespace per simulated request.
	 *
	 * @var    int
	 * @since  6.3.0
	 */
	private static int $sequence = 0;

	/**
	 * Serve both supported output families.
	 *
	 * @return  array<string, array{int}>
	 * @since   6.3.0
	 */
	public static function families(): array
	{
		return ['Joomla 5' => [4], 'Joomla 6' => [6]];
	}

	/**
	 * Missing fields and denied list access must stop before touching either model.
	 *
	 * @param   int  $folder  JCB template folder key.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('families')]
	public function testDirectRequestsCannotChooseAnUnknownOrInaccessibleTarget(int $folder): void
	{
		$helper = $this->helper($folder);
		$factory = $this->createMock(MVCFactoryInterface::class);
		$factory->expects($this->never())->method('createModel');
		$factory->expects($this->never())->method('createController');
		$this->application($factory, []);

		foreach (['shipment.unknown' => 404, 'shipment.country' => 403] as $field => $code)
		{
			try
			{
				$helper::authorise($field, 9);
				$this->fail('The picker granted access to ' . $field);
			}
			catch (RuntimeException $error)
			{
				$this->assertSame($code, $error->getCode());
			}
		}
	}

	/**
	 * The parent model decides ownership from storage and field grants apply to its asset.
	 *
	 * @param   int  $folder  JCB template folder key.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('families')]
	public function testExistingOwnerAndFieldPermissionAreCheckedBeforeSelection(int $folder): void
	{
		$helper = $this->helper($folder);
		$factory = $this->createMock(MVCFactoryInterface::class);
		$user = $this->application($factory, [
			'com_demo' => ['country.access'],
			'com_demo.shipment.11' => ['shipment.edit.country'],
		]);
		$model = $this->createMock(SiteModalSelectModelFixture::class);
		$model->expects($this->once())->method('setCurrentUser')->with($user);
		$factory->expects($this->once())->method('createModel')->with('shipment', 'Site')->willReturn($model);
		$table = $this->createStub(Table::class);
		$table->method('load')->willReturnCallback(static function ($id) use ($table): bool
		{
			$table->id = $id;
			$table->created_by = $id === 12 ? 99 : 41;

			return $id !== 14;
		});
		$model->method('getTable')->willReturn($table);
		$form = new Form('shipment');
		$form->load('<form><field name="country" type="ModalSelect" select="true" new="true" edit="false"'
			. ' urlSelect="index.php?view=countries" urlNew="index.php?task=country.add" urlEdit="index.php?task=country.edit"/></form>');
		$formHelper = substr($helper, 0, (int) strrpos($helper, '\\') + 1) . 'ModalSelectForm';
		$model->expects($this->once())->method('getForm')->with(
			['id' => 11], false, ['control' => 'jform', 'jcb_picker_parent' => true]
		)->willReturnCallback(
			static function () use ($formHelper, $form): Form
			{
				$formHelper::prepare($form, 'shipment', 11);

				return $form;
			}
		);
		$model->method('canEditModalRecord')->willReturnCallback(static fn (array $row): bool => $row['created_by'] === 41);

		$definition = $helper::authorise('shipment.country', 11);
		$this->assertSame('country', $definition['view']);
		$this->assertTrue($definition['select']);
		$this->assertTrue($definition['allowNew']);
		$this->assertTrue($definition['clear']);
		$this->assertFalse($definition['allowEdit'], 'An authored form hook may narrow the compiled actions.');

		// A disabled field, different owner, ungranted field, and nonexistent parent.
		$form->setFieldAttribute('country', 'disabled', 'true');
		foreach ([11, 12, 13, 14] as $id)
		{
			try
			{
				$helper::authorise('shipment.country', $id);
				$this->fail('The relation was writable on parent ' . $id);
			}
			catch (RuntimeException $error)
			{
				$this->assertSame(403, $error->getCode());
			}
		}
	}

	/**
	 * A new parent's explicit zero wins over the request, and its actual form must still expose the field.
	 *
	 * @param   int  $folder  JCB template folder key.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('families')]
	public function testNewOwnerChecksCreatePermissionAndActualForm(int $folder): void
	{
		$helper = $this->helper($folder);
		$factory = $this->createMock(MVCFactoryInterface::class);
		$user = $this->application($factory, ['com_demo' => ['country.access', 'shipment.edit.country']]);
		$controller = new class
		{
			/**
			 * Grant the test parent creation through its normal controller entry point.
			 *
			 * @param   array  $row  Starting record data.
			 * @param   bool   $new  Whether the request is for a new record.
			 *
			 * @return  bool
			 * @since   6.3.0
			 */
			public function allowModalAction(array $row, bool $new): bool
			{
				return $new && $row === [];
			}
		};
		$factory->expects($this->once())->method('createController')->with('shipment', 'Site')->willReturn($controller);
		$model = $this->createMock(SiteModalSelectModelFixture::class);
		$factory->expects($this->once())->method('createModel')->with('shipment', 'Site')->willReturn($model);
		$model->expects($this->once())->method('setCurrentUser')->with($user);
		$model->expects($this->never())->method('getTable');
		$form = new Form('shipment');
		$form->load('<form><field name="description" type="text"/></form>');
		$model->expects($this->once())->method('getForm')->with(
			['id' => 0], false, ['control' => 'jform', 'jcb_picker_parent' => true]
		)->willReturn($form);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(403);
		$helper::authorise('shipment.country', 0);
	}

	/**
	 * Permission and runtime form changes at each filter hop.
	 *
	 * @return  array<string, array{int, string}>
	 * @since   6.3.0
	 */
	public static function nestedFilters(): array
	{
		$cases = [];
		foreach (self::families() as $version => [$folder])
		{
			foreach (['visible', 'denied region', 'missing region', 'disabled zone'] as $condition)
			{
				$cases[$version . ' ' . $condition] = [$folder, $condition];
			}
		}

		return $cases;
	}

	/**
	 * A nested list filter requires the intermediate list and its current filter form.
	 *
	 * @param   int     $folder     JCB template folder key.
	 * @param   string  $condition  Which filter hop, if any, should deny access.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('nestedFilters')]
	public function testDirectFilterRequestRequiresTheEntireRoute(int $folder, string $condition): void
	{
		$helper = $this->helper($folder);
		$factory = $this->createStub(MVCFactoryInterface::class);
		$grants = ['com_demo' => ['country.access', 'zone.access'], 'com_demo.shipment.11' => ['shipment.edit.country']];
		if ($condition !== 'denied region')
		{
			$grants['com_demo'][] = 'region.access';
		}
		$this->application($factory, $grants);
		$table = $this->createStub(Table::class);
		$table->id = 11;
		$table->method('load')->willReturn(true);
		$source = $this->createStub(SiteModalSelectModelFixture::class);
		$source->method('getTable')->willReturn($table);
		$source->method('canEditModalRecord')->willReturn(true);

		$root = 'shipment.country';
		$region = $root . '.filter.countries.region';
		$zone = $region . '.filter.regions.zone';
		$form = new Form('shipment');
		$form->load('<form><field name="country" type="ModalSelect" urlSelect="index.php?view=countries"/></form>');
		$formHelper = substr($helper, 0, (int) strrpos($helper, '\\') + 1) . 'ModalSelectForm';
		$formHelper::prepare($form, 'shipment', 11);

		$models = ['shipment' => $source];
		foreach (['countries' => 'region', 'regions' => 'zone'] as $list => $name)
		{
			$filterForm = new Form('filter_' . $list);
			$filterForm->load('<form><fields name="filter"><field name="' . $name . '" type="ModalSelect"'
				. ' urlSelect="index.php?view=' . $name . '"/></fields></form>');
			if ($name === 'region' && $condition === 'missing region')
			{
				$filterForm->removeField($name, 'filter');
			}
			if ($name === 'zone' && $condition === 'disabled zone')
			{
				$filterForm->setFieldAttribute($name, 'disabled', 'true', 'filter');
			}
			$models[$list] = $this->createStub(SiteModalSelectModelFixture::class);
			$models[$list]->method('getSiteModalFilterForm')->willReturn($filterForm);
		}

		$factory->method('createModel')->willReturnCallback(function ($name, $prefix, $config) use ($models, $region, $root)
		{
			if ($name !== 'shipment')
			{
				$this->assertSame('Administrator', $prefix);
				$this->assertSame($name === 'regions' ? $region : $root, $config['jcb_modal_picker']);
				$this->assertSame(11, $config['jcb_modal_parent']);
			}

			return $models[$name];
		});

		if ($condition !== 'visible')
		{
			$this->expectException(RuntimeException::class);
			$this->expectExceptionCode(403);
		}
		$field = $helper::authorise($zone, 11);
		$this->assertTrue($field['select']);
		$this->assertFalse($field['allowEdit']);
		$this->assertSame($zone, $field['picker']);
	}

	/**
	 * Delegate ID/GUID relationship resolution to the administrator model and recheck visibility.
	 *
	 * @param   int  $folder  JCB template folder key.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('families')]
	public function testLookupPreservesModelRestrictionsAndConfiguredReturnKey(int $folder): void
	{
		$helper = $this->helper($folder);
		$field = $helper::get('shipment.country');
		$factory = $this->createMock(MVCFactoryInterface::class);
		$user = $this->application($factory, [
			'com_demo' => ['country.access'],
			'com_demo.country.7' => ['country.access'],
			'com_demo.country.8' => ['country.access'],
		]);
		$allowed = (object) ['id' => 7, 'guid' => '70ef544d-9ad8-42fc-b1f2-0cd0625161bd', 'access' => 2, 'name' => 'Model formatted label'];
		$restricted = (object) ['id' => 8, 'guid' => 'hidden-level', 'access' => 5];
		$denied = (object) ['id' => 9, 'guid' => 'denied-asset', 'access' => 2];
		$model = $this->createMock(SiteModalSelectModelFixture::class);
		$model->expects($this->exactly(5))->method('setCurrentUser')->with($user);
		$model->expects($this->exactly(5))->method('findSiteModalItem')->willReturnCallback(
			static function (array $definition, string $value, bool $byId) use ($allowed, $restricted, $denied): ?object
			{
				foreach ([$allowed, $restricted, $denied] as $row)
				{
					if ((string) $row->{$byId ? 'id' : $definition['key']} === $value)
					{
						return $row;
					}
				}

				// The model excluded this value through its own list restrictions.
				return null;
			}
		);
		$factory->expects($this->exactly(5))->method('createModel')->with(
			'countries', 'Administrator', $this->callback(static fn (array $config): bool => $config['jcb_modal_picker'] === 'shipment.country')
		)->willReturn($model);

		$this->assertSame($allowed, $helper::find($field, $allowed->guid));
		$this->assertSame($allowed, $helper::find($field, '7', true));
		$this->assertNull($helper::find($field, 'unpublished-by-model'));
		$this->assertNull($helper::find($field, 'hidden-level'));
		$this->assertNull($helper::find($field, 'denied-asset'));
		$this->assertNull($helper::find($field, ''));
	}

	/**
	 * Selection and edit-own decisions follow the target promotion and the actual row.
	 *
	 * @param   int  $folder  JCB template folder key.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('families')]
	public function testOnlyPromotedAndEditableRowsCanOfferEdit(int $folder): void
	{
		$helper = $this->helper($folder);
		$field = $helper::get('shipment.country');
		$factory = $this->createMock(MVCFactoryInterface::class);
		$user = $this->application($factory, [
			'com_demo' => ['country.access'],
			'com_demo.country.7' => ['country.access'],
			'com_demo.country.8' => ['country.access'],
		]);
		$model = $this->createMock(SiteModalSelectModelFixture::class);
		$model->expects($this->once())->method('setCurrentUser')->with($user);
		$model->expects($this->exactly(2))->method('canEditModalRecord')->willReturnCallback(
			static fn (array $row): bool => $row['created_by'] === 41
		);
		$factory->expects($this->once())->method('createModel')->with('country', 'Site')->willReturn($model);
		$mine = (object) ['id' => 7, 'created_by' => 41, 'access' => 2];
		$other = (object) ['id' => 8, 'created_by' => 99, 'access' => 2];

		$adminOnly = ['siteEdit' => false] + $field;
		$this->assertTrue($helper::visible($adminOnly, $mine));
		$this->assertFalse($helper::canEdit($adminOnly, $mine));
		$this->assertFalse($helper::canCreate($adminOnly));
		$this->assertFalse($helper::canEdit(['allowEdit' => false] + $field, $mine));
		$this->assertTrue($helper::canEdit($field, $mine));
		$this->assertFalse($helper::canEdit($field, $other));
	}

	/**
	 * Install a site identity with a precise component/record grant map.
	 *
	 * @param   MVCFactoryInterface  $factory  Component MVC boundary.
	 * @param   array                $grants   Actions keyed by Joomla asset.
	 *
	 * @return  User
	 * @since   6.3.0
	 */
	private function application(MVCFactoryInterface $factory, array $grants): User
	{
		$user = $this->createStub(User::class);
		$user->id = 41;
		$user->method('getAuthorisedViewLevels')->willReturn([1, 2]);
		$user->method('authorise')->willReturnCallback(
			static fn (string $action, string $asset): bool => in_array($action, $grants[$asset] ?? [], true)
		);
		$component = $this->createStub(MVCComponent::class);
		$component->method('getMVCFactory')->willReturn($factory);
		$app = $this->createStub(CMSApplication::class);
		$app->method('getIdentity')->willReturn($user);
		$app->method('bootComponent')->willReturn($component);
		$app->method('isClient')->willReturnCallback(static fn (string $name): bool => $name === 'site');
		$this->setJoomlaApplication($app);
		$this->setJoomlaFactoryProperty('language', $this->createStub(Language::class));

		return $user;
	}

	/**
	 * Load a fresh compiled helper so static request state cannot cross tests.
	 *
	 * @param   int  $folder  JCB template folder key.
	 *
	 * @return  class-string
	 * @since   6.3.0
	 */
	private function helper(int $folder): string
	{
		$field = [
			'source' => 'shipment', 'path' => ['country'], 'view' => 'country', 'views' => 'countries',
			'access' => 'country.access', 'itemAccess' => 'country.access', 'fieldActions' => ['shipment.edit.country'],
			'key' => 'guid', 'title' => 'name', 'select' => true, 'clear' => true, 'siteEdit' => true, 'allowEdit' => true, 'allowNew' => true,
		];
		$root = 'shipment.country';
		$region = $root . '.filter.countries.region';
		$zone = $region . '.filter.regions.zone';
		$filter = ['filterOnly' => true, 'allowEdit' => false, 'allowNew' => false] + $field;
		$catalogue = [
			$root => $field,
			$region => [
				'view' => 'region', 'views' => 'regions', 'access' => 'region.access', 'parentPicker' => $root,
				'filterView' => 'countries', 'filterName' => 'region', 'path' => ['filter', 'region'],
			] + $filter,
			$zone => [
				'view' => 'zone', 'views' => 'zones', 'access' => 'zone.access', 'parentPicker' => $region,
				'filterView' => 'regions', 'filterName' => 'zone', 'path' => ['filter', 'zone'],
			] + $filter,
		];
		$prefix = 'SiteModalFixture' . ++self::$sequence;
		$replacements = [
			'###NAMESPACEPREFIX###' => $prefix,
			'###ComponentNamespace###' => 'Demo',
			'###component###' => 'demo',
			'###SITE_MODAL_SELECT_FIELDS###' => var_export($catalogue, true),
		];

		foreach (['SITE_MODAL_SELECT_HELPER', 'SITE_MODAL_SELECT_FORM'] as $name)
		{
			$template = file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/compiler/joomla_' . $folder . '/' . $name . '.php');
			$body = explode('###BOM###', $template, 2)[1];
			eval(strtr($body, $replacements));
		}

		return $prefix . '\\Component\\Demo\\Site\\Helper\\SiteModalSelectHelper';
	}
}
