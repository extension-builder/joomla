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
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\Sqlite\SqliteDriver;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use VDM\Tests\Support\JoomlaTestCase;


/**
 * Execute the two compiler templates with real Joomla list queries against an in-memory database.
 *
 * @since  6.3.0
 */
#[CoversNothing]
#[RequiresPhpExtension('pdo_sqlite')]
final class SiteModalSelectListTest extends JoomlaTestCase
{
	/**
	 * Both modern output families.
	 *
	 * @return  array
	 * @since   6.3.0
	 */
	public static function families(): array
	{
		return [['4'], ['6']];
	}

	/**
	 * Selection uses model visibility before pagination, and lookup retains the same query and item hooks.
	 *
	 * @param   string  $family  Compiler template family.
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('families')]
	public function testPickerUsesTheActualListModelAndPostQueryAccess(string $family): void
	{
		$field = ['views' => 'countries', 'key' => 'guid', 'fixedFilters' => ['published' => '1']];
		$prefix = 'PickerListFixture' . $family;
		$ns = $prefix . '\\Component\\Demo\\Site\\Helper';
		eval('namespace ' . $ns . '; final class SiteModalSelectHelper {'
			. ' public const FIELDS = ' . var_export(['shipment.country' => $field], true) . ';'
			. ' public static function visible(array $field, object $row): bool { return (int) $row->access === 2; } }');
		$source = [
			'###NAMESPACEPREFIX###' => $prefix,
			'###ComponentNamespace###' => 'Demo',
			'###Views###' => 'Countries',
			'###component###' => 'demo',
			'###ADMIN_VIEWS_MODEL_HEADER###' => 'use Joomla\\CMS\\MVC\\Model\\ListModel; use Joomla\\CMS\\MVC\\Factory\\MVCFactoryInterface;',
			'###SITE_MODAL_SELECT_MODEL###' => 'use \\' . $ns . '\\SiteModalSelectModel;',
			'###SITE_MODAL_SELECT_MODEL_INIT###' => '$this->initialiseSiteModalSelect($config);',
			'###POPULATESTATE###' => '$this->setState("filter.project", 7);'
				. '$this->setState("filter.published", $this->app->getInput()->getInt("filter_published")); return;',
			'###LISTQUERY###' => 'return $this->getDatabase()->createQuery()->select("a.*")->from("countries AS a")'
				. '->where(["a.project = " . (int) $this->getState("filter.project"), "a.shared = 1"], "OR")'
				. '->andWhere("a.published = " . (int) $this->getState("filter.published"))->order("a.id");',
			'###GET_ITEMS_METHOD_AFTER_ALL###' => '$items = array_filter($items, static fn ($row) => !(int) $row->removed);'
				. '$input = $this->app->getInput();'
				. 'foreach ($items as $row) { $row->context = [$input->getCmd("view"), $input->getCmd("layout"),'
				. '$input->get->getInt("filter_published"), $input->post->getInt("published"),'
				. '$input->get("filter", [], "array"), $input->getUint("pickerParent"),'
				. '$input->get("jcb_modal"), $input->get->get("jcb_modal_opening"), $input->post->get("jcb_modal_continue")]; }',
			'###MODELEXPORTMETHOD###' => <<<'PHP'
	public function getFilterForm($data = [], $loadData = true)
	{
		$form = new \Joomla\CMS\Form\Form('filter_countries');
		$form->load('<form><fields name="filter"><field name="published" type="list"/></fields></form>');
		if ($this->app->getInput()->getCmd('view') !== 'countries' || $this->app->getInput()->get('jcb_modal') !== null)
		{
			$form->removeField('published', 'filter');
		}

		return $form;
	}
PHP,
			'Joomla___39403062_84fb_46e0_bac4_0023f766e827___Power' => '\\Joomla\\CMS\\Factory',
			'Joomla___a6ee04f5_33c7_4a9b_aa6d_6a03f3715a88___Power' => '\\Joomla\\CMS\\Application\\CMSApplication',
		];
		foreach (['SITE_MODAL_SELECT_MODEL', 'ADMIN_VIEWS_MODEL'] as $file)
		{
			$template = file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/compiler/joomla_' . $family . '/' . $file . '.php');
			$body = explode('###BOM###', $template, 2)[1];
			eval(preg_replace('/###[A-Z_]+###/', '', strtr($body, $source)));
		}

		$app = $this->createStub(CMSApplication::class);
		$app->method('isClient')->willReturn(true);
		$input = new Input();
		$app->method('getInput')->willReturn($input);
		$this->setJoomlaApplication($app);
		$db = new SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:']);
		$db->setQuery('CREATE TABLE countries (id INTEGER, guid TEXT, project INTEGER, shared INTEGER, removed INTEGER, access INTEGER, published INTEGER)')->execute();
		$db->setQuery("INSERT INTO countries VALUES (1,'one',7,0,0,2,1),(2,'two',7,0,1,2,1),(3,'three',9,0,0,2,1),"
			. "(4,'four',7,0,0,5,1),(5,'five',9,1,0,2,1),(6,'six',7,0,0,2,1),(7,'draft',7,0,0,2,0)")->execute();
		$class = $prefix . '\\Component\\Demo\\Administrator\\Model\\CountriesModel';
		$factory = $this->createStub(MVCFactoryInterface::class);
		$model = static function () use ($class, $db, $factory)
		{
			$instance = new $class([
				'option' => 'com_demo', 'name' => 'countries', 'state' => new Registry(),
				'dbo' => null, 'jcb_modal_picker' => 'shipment.country', 'jcb_modal_parent' => 11
			], $factory);
			$instance->setDatabase($db);

			return $instance;
		};

		$input->set('filter_published', 0);
		$input->set('filter', ['published' => '0']);
		$page = $model();
		$this->assertSame('1', $page->getSiteModalState()->get('filter.published'));
		[$first, $more] = $page->getSiteModalPage($field, 0, 0, 2);
		$this->assertSame(['one', 'five'], array_column($first, 'guid'));
		$this->assertIsArray($more);
		$page = $model();
		$page->getSiteModalState();
		[$last, $more] = $page->getSiteModalPage($field, $more[0], $more[1], 2);
		$this->assertSame(['six'], array_column($last, 'guid'));
		$this->assertNull($more);
		// Simulate an unrelated site form's request with conflicting GET, POST and list filters.
		$parent = [
			'view' => 'shipment', 'layout' => 'edit', 'id' => 11,
			'jcb_modal' => '{"key":"id","exclude":[5]}', 'jcb_modal_opening' => str_repeat('a', 32), 'jcb_modal_continue' => '1',
			'filter_published' => '0', 'published' => '0', 'filter' => ['published' => '0', 'search' => 'unrelated'],
		];
		foreach ([$input, $input->get, $input->post] as $bag)
		{
			foreach ($parent as $name => $value)
			{
				$bag->set($name, $value);
			}
		}
		$filterForm = $model()->getSiteModalFilterForm();
		$this->assertSame('1', $filterForm->getValue('published', 'filter'));
		$this->assertSame('true', $filterForm->getFieldAttribute('published', 'disabled', null, 'filter'));
		$this->assertSame('true', $filterForm->getFieldAttribute('published', 'readonly', null, 'filter'));
		$item = $model()->findSiteModalItem($field, '5', true);
		$this->assertSame('five', $item->guid);
		$this->assertSame(['countries', 'modal', 1, 1, ['published' => '1'], 11, null, null, null], $item->context);
		$this->assertSame('six', $model()->findSiteModalItem($field, 'six')->guid);
		foreach (['two', 'three', 'four', 'draft', 'unknown'] as $excluded)
		{
			$this->assertNull($model()->findSiteModalItem($field, $excluded));
		}
		foreach ([$input, $input->get, $input->post] as $bag)
		{
			foreach ($parent as $name => $value)
			{
				$this->assertSame($value, $bag->get($name, null, 'raw'), 'Caller input ' . $name);
			}
		}
	}
}
