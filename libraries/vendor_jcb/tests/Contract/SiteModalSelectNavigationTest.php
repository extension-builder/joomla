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
use Joomla\CMS\Language\Language;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\DI\Container;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use RuntimeException;
use VDM\Tests\Support\JoomlaTestCase;


/**
 * Exercise the protected site navigation path with contextual subform list models.
 *
 * @since  6.3.0
 */
#[CoversNothing]
final class SiteModalSelectNavigationTest extends JoomlaTestCase
{
	/**
	 * Both output families and both sibling-context transports.
	 *
	 * @return  array
	 * @since   6.3.0
	 */
	public static function families(): array
	{
		return [[4, false], [6, false], [4, true], [6, true]];
	}

	/**
	 * A cursor keeps its opening's exclusions and cannot resume with a different sibling set.
	 *
	 * @param   int   $folder  JCB template folder key.
	 * @param   bool  $handle  Whether the opening is stored in the site's session.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('families')]
	public function testContextStaysWithItsCursor(int $folder, bool $handle): void
	{
		$input = new Input();
		$session = $this->createStub(Session::class);
		$user = $this->createStub(User::class);
		$user->id = 57;
		$session->method('get')->willReturn($user);
		$session->method('getToken')->willReturn('token');
		$state = new Registry();
		$app = $this->createStub(CMSApplication::class);
		$app->method('getSession')->willReturn($session);
		$app->method('getIdentity')->willReturn($user);
		$app->method('getLanguage')->willReturn($language = $this->createStub(Language::class));
		$language->method('getTag')->willReturn('en-GB');
		$app->method('getInput')->willReturn($input);
		$app->method('getName')->willReturn('site');
		$app->method('getUserState')->willReturnCallback($state->get(...));
		$app->method('setUserState')->willReturnCallback($state->set(...));
		$this->setJoomlaApplication($app);
		$this->setJoomlaFactoryProperty('language', $language);
		$container = new Container();
		$container->set('SiteRouter', new \stdClass());
		$this->setJoomlaContainer($container);

		$prefix = 'ContextNavigation' . $folder . (int) $handle;
		$template = file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/compiler/joomla_' . $folder . '/SITE_MODAL_SELECT_VIEW.php');
		$code = strtr(explode('###BOM###', $template, 2)[1], [
			'###NAMESPACEPREFIX###' => $prefix, '###ComponentNamespace###' => 'Demo', '###component###' => 'demo'
		]);
		eval($code . ' #[\AllowDynamicProperties] class TestView extends \Joomla\CMS\MVC\View\HtmlView { use SiteModalSelectView; }');
		$view = new ReflectionClass($prefix . '\\Component\\Demo\\Site\\Helper\\TestView');
		$field = ['views' => 'countries', 'key' => 'guid'];
		$opening = ['opening' => str_repeat('a', 32), 'key' => 'guid', 'exclude' => ['sibling'],
			'cascade' => ['state' => 'north'], 'presets' => [], 'visibility' => 'show'];
		$navigation = $handle
			? ['jcb_modal_opening' => $opening['opening'], 'jcb_modal_continue' => '1']
			: ['jcb_modal' => json_encode($opening, JSON_THROW_ON_ERROR)];
		$model = $this->createStub(SiteModalSelectModelFixture::class);
		$model->method('getModalContext')->willReturnCallback(static function () use (&$opening): array
		{
			return $opening;
		});
		$model->method('getModalNavigation')->willReturn($navigation);
		$model->method('getSiteModalState')->willReturn(new Registry(['list' => ['limit' => 2]]));
		$model->method('getSiteModalPage')->willReturnCallback(static fn ($field, $offset, $skip): array =>
			$skip === 0 ? [[(object) ['id' => 1], (object) ['id' => 2]], [0, 2]] : [[(object) ['id' => 4]], null]);
		$display = static function () use ($view, $model, $field): object
		{
			$instance = $view->newInstanceWithoutConstructor();
			$instance->setSiteModalPicker('shipment.lines.country', 11, $field);
			$view->getMethod('loadSiteModalPage')->invoke($instance, $model);

			return $instance;
		};

		$first = $display();
		$params = $view->getMethod('siteModalParameters')->invoke($first);
		foreach ($navigation as $key => $value)
		{
			$this->assertSame($value, $params[$key]);
		}
		$this->assertSame('display.jcbModalSelect', $params['task']);
		$this->assertSame('countries', $params['view']);
		$this->assertSame('shipment.lines.country', $params['picker']);
		$this->assertSame(11, $params['pickerParent']);
		$cursor = $view->getProperty('siteModalNext')->getValue($first);
		$this->assertNotEmpty($cursor);
		$input->set('pickerPage', $cursor);
		$second = $display();
		$this->assertSame([4], array_column($second->items, 'id'));

		$opening['exclude'][] = 'another-sibling';
		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(404);
		$display();
	}
}
