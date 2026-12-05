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
use Joomla\Session\SessionInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use VDM\Tests\Support\JoomlaTestCase;


/**
 * Exercise the emitted form and relationship checks at the site's model boundary.
 *
 * @since  6.3.0
 */
#[CoversNothing]
final class SiteModalSelectFormTest extends JoomlaTestCase
{
	/**
	 * Fresh generated namespace for each request.
	 *
	 * @var    int
	 * @since  6.3.0
	 */
	private static int $sequence = 0;

	/**
	 * Templates generated for Joomla 5 and 6.
	 *
	 * @return  array
	 * @since   6.3.0
	 */
	public static function targets(): array
	{
		return ['J5' => [4], 'J6' => [6]];
	}

	/**
	 * Test omission, reordering, row-forgery and a newly chosen relationship.
	 *
	 * @param   int  $folder  Source template family.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('targets')]
	public function testChangesAreCheckedAndOriginalValuesSurvive(int $folder): void
	{
		[$helper, $model, $form] = $this->fixture($folder);
		$helper::prepare($form, 'shipment', 11);
		$picker = 'shipment.details.lines.country';
		$this->assertTrue($helper::actions($form, $picker)['select']);

		$field = $form->getXml()->xpath('.//field[@name="country"]')[0];
		parse_str(parse_url((string) $field['urlSelect'], PHP_URL_QUERY), $query);
		$this->assertSame('display.jcbModalSelect', $query['task']);
		$this->assertSame('countries', $query['view'], 'The context store and the administrator list use the same view key.');
		$this->assertSame('guid', $query['titleKey']);
		$this->assertSame(['published' => '1'], $query['filter']);
		$this->assertSame($picker, $query['picker']);
		$this->assertSame('11', $query['pickerParent']);
		$this->assertSame('true', (string) $field['data-jcb-unique-in-subform']);
		$this->assertSame('guid', (string) $field['data-jcb-key']);

		$first = ['label' => 'First', 'country' => 'hidden'];
		$second = ['label' => 'Second', 'country' => 'visible'];
		$model->method('getItem')->willReturn((object) [
			'id' => 11, 'details' => ['lines' => [$first, $second]],
		]);
		$data = ['id' => 11];
		$this->assertTrue($helper::validate($model, $data, 'shipment'));
		$this->assertSame([$first, $second], $data['details']['lines']);

		$data = ['id' => 11, 'details' => ['lines' => ['line1' => $second, 'line0' => ['label' => 'First']]]];
		$this->assertTrue($helper::validate($model, $data, 'shipment'));
		$this->assertSame($first, $data['details']['lines']['line0']);

		$data['details']['lines']['line0']['label'] = 'Different row';
		$this->assertFalse($helper::validate($model, $data, 'shipment'), 'A browser row index cannot transfer a now-inaccessible key.');
		$data['details']['lines']['line0']['country'] = 'visible';
		$this->assertTrue($helper::validate($model, $data, 'shipment'), 'A current model result can be selected.');
		$data['details']['lines']['line0']['country'] = 'hidden-other';
		$this->assertFalse($helper::validate($model, $data, 'shipment'), 'A key excluded from the target model cannot be introduced.');

		$data = ['id' => 11, 'details' => ['lines' => []]];
		$this->assertFalse($helper::validate($model, $data, 'shipment'), 'Deleting whole rows must respect clear=false.');
		$lines = $form->getXml()->xpath('.//field[@name="lines"]')[0];
		$lines['disabled'] = 'true';
		$this->assertNull($helper::actions($form, $picker), 'A protected parent subform locks its child fields.');
	}

	/**
	 * A New-only field accepts its own fresh value across retries and consumes it after save.
	 *
	 * @param   int  $folder  Source template family.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('targets')]
	public function testNewOnlyReceiptsBindToTheirOwnerAndExpireAfterPersistence(int $folder): void
	{
		[$helper, $model, $form] = $this->fixture($folder, true);
		$helper::prepare($form, 'shipment', 0);
		$picker = 'shipment.details.lines.country';
		$data = ['details' => ['lines' => [['label' => 'new', 'country' => 'visible']]]];
		$this->assertFalse($helper::validate($model, $data, 'shipment'));
		$helper::rememberCreated($picker, 11, 'visible');
		$this->assertFalse($helper::validate($model, $data, 'shipment'), 'A receipt on another owner cannot be reused.');
		$helper::rememberCreated($picker, 0, 'visible');
		$this->assertTrue($helper::validate($model, $data, 'shipment'));
		$this->assertTrue($helper::validate($model, $data, 'shipment'), 'Validation can be retried before storage succeeds.');
		$helper::saved($model);
		$this->assertFalse($helper::validate($model, $data, 'shipment'), 'A later new form must not inherit the previous receipt.');
	}

	/**
	 * Compile both helpers and provide real Joomla form XML and controlled MVC boundaries.
	 *
	 * @param   int   $folder   Template family.
	 * @param   bool  $newOnly  Exercise a field configured with New as its only assignment action.
	 *
	 * @return  array
	 * @since   6.3.0
	 */
	private function fixture(int $folder, bool $newOnly = false): array
	{
		$prefix = 'SiteModalFormFixture' . ++self::$sequence;
		$field = [
			'source' => 'shipment', 'path' => ['details', 'lines', 'country'], 'multiple' => [false, true, false],
			'rowNames' => ['details', 'line', 'country'],
			'view' => 'country', 'views' => 'countries', 'key' => 'guid', 'title' => 'name', 'fieldActions' => [],
			'access' => 'country.access', 'itemAccess' => null, 'select' => true, 'clear' => false,
			'fixedFilters' => ['published' => '1'],
			'siteEdit' => $newOnly, 'allowEdit' => false, 'allowNew' => $newOnly,
		];
		$markers = [
			'###NAMESPACEPREFIX###' => $prefix, '###ComponentNamespace###' => 'Demo', '###component###' => 'demo',
			'###SITE_MODAL_SELECT_FIELDS###' => var_export(['shipment.details.lines.country' => $field], true),
		];
		foreach (['SITE_MODAL_SELECT_HELPER', 'SITE_MODAL_SELECT_FORM'] as $name)
		{
			$template = file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/compiler/joomla_' . $folder . '/' . $name . '.php');
			eval(strtr(explode('###BOM###', $template, 2)[1], $markers));
		}

		$form = new Form('shipment');
		$form->load('<form><fields name="details"><fieldset><field type="subform" name="lines" fieldname="line" multiple="true">
			<form hidden="true"><field type="ModalSelect" name="country" clear="false" urlSelect="index.php" data-jcb-unique-in-subform="true" data-jcb-key="guid" /></form>
			</field></fieldset></fields></form>');
		if ($newOnly)
		{
			$leaf = $form->getXml()->xpath('.//field[@name="country"]')[0];
			$leaf['select'] = 'false';
			$leaf['new'] = 'true';
			$leaf['urlNew'] = 'index.php?task=country.add';
		}
		$model = $this->createStub(SiteModalSelectModelFixture::class);
		$table = $this->createStub(Table::class);
		$table->method('load')->willReturn(true);
		$model->method('getTable')->willReturn($table);
		$model->method('canEditModalRecord')->willReturn(true);
		$model->method('findSiteModalItem')->willReturnCallback(
			static fn (array $definition, string $key): ?object => $key === 'visible' ? (object) ['id' => 7] : null
		);
		$user = $this->createStub(User::class);
		$user->id = 41;
		$user->method('authorise')->willReturn(true);
		$factory = $this->createStub(MVCFactoryInterface::class);
		$factory->method('createModel')->willReturn($model);
		$factory->method('createController')->willReturn(new class
		{
			/**
			 * Permit the target create action on an empty row.
			 *
			 * @param   array  $row  The target row context.
			 * @param   bool   $new  Whether this is the create action.
			 *
			 * @return  bool
			 * @since   6.3.0
			 */
			public function allowModalAction(array $row, bool $new): bool
			{
				return $new && $row === [];
			}
		});
		$component = $this->createStub(MVCComponent::class);
		$component->method('getMVCFactory')->willReturn($factory);
		$app = $this->createStub(CMSApplication::class);
		$app->method('isClient')->willReturn(true);
		$app->method('getIdentity')->willReturn($user);
		$app->method('bootComponent')->willReturn($component);
		$values = [];
		$session = $this->createStub(SessionInterface::class);
		$session->method('set')->willReturnCallback(static function ($key, $value) use (&$values): void
		{
			$values[$key] = $value;
		});
		$session->method('get')->willReturnCallback(static function ($key) use (&$values)
		{
			return $values[$key] ?? null;
		});
		$session->method('remove')->willReturnCallback(static function ($key) use (&$values): void
		{
			unset($values[$key]);
		});
		$app->method('getSession')->willReturn($session);
		$this->setJoomlaApplication($app);
		$this->setJoomlaFactoryProperty('language', $this->createStub(Language::class));

		return [$prefix . '\\Component\\Demo\\Site\\Helper\\ModalSelectForm', $model, $form];
	}
}
