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
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\User\User;
use Joomla\CMS\WebAsset\WebAssetManager;
use Joomla\Input\Input;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;


/**
 * Exercise the generated site dialog over independent requests and the native form controller boundary.
 *
 * @since  6.3.0
 */
#[CoversNothing]
final class SiteModalEditTemplatesTest extends TestCase
{
	/**
	 * Per-user state persisted across simulated requests.
	 *
	 * @var    array
	 * @since  6.3.0
	 */
	private array $session = [];
	/**
	 * Event data prepared for the opening field.
	 *
	 * @var    array
	 * @since  6.3.0
	 */
	private array $payload = [];
	/**
	 * Last native redirect URL.
	 *
	 * @var    string
	 * @since  6.3.0
	 */
	private string $redirect = '';
	/**
	 * Ordered calls to the native add, edit, save and cancel methods.
	 *
	 * @var    array
	 * @since  6.3.0
	 */
	private array $writes = [];
	/**
	 * Canonical IDs held by this user for editing.
	 *
	 * @var    array
	 * @since  6.3.0
	 */
	private array $held = [];
	/**
	 * Canonical IDs released through the target model.
	 *
	 * @var    array
	 * @since  6.3.0
	 */
	private array $checkins = [];
	/**
	 * Whether the native controller accepts the submitted data.
	 *
	 * @var    bool
	 * @since  6.3.0
	 */
	private bool $valid = true;
	/**
	 * Whether the current request passes the Joomla token check.
	 *
	 * @var    bool
	 * @since  6.3.0
	 */
	private bool $token = true;
	/**
	 * Generated controller with its infrastructure boundaries substituted.
	 *
	 * @var    FormController
	 * @since  6.3.0
	 */
	private FormController $controller;

	/**
	 * Compiler template families exercised by the same scenario.
	 *
	 * @return  array<string, array{int}>
	 * @since   6.3.0
	 */
	public static function folders(): array
	{
		return ['Joomla 5' => [4], 'Joomla 6' => [6]];
	}

	/**
	 * A GUID resolves to the canonical ID and failed validation stays in its dialog.
	 *
	 * @param   int  $folder  Compiler template folder key.
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('folders')]
	public function testGuidEditValidationAndCancellation(int $folder): void
	{
		$this->boot($folder);
		$this->session['com_demo.edit.country.data'] = ['name' => 'other open tab'];
		$this->request('GET', ['picker' => 'shipment.country', 'pickerParent' => 7, 'guid' => 'NA-guid']);
		$this->controller->jcbModalEdit();
		$ticket = $this->ticket();
		$this->assertSame([['edit', 13]], $this->writes);
		$this->assertSame(['name' => 'other open tab'], $this->session['com_demo.edit.country.data']);

		$this->valid = false;
		$this->request('POST', ['id' => 99], ['pickerDialog' => $ticket]);
		$this->controller->jcbModalSubmit();
		$this->assertSame(['save', 13], end($this->writes));
		$this->assertSame($ticket, $this->ticket());
		$this->assertSame(['name' => 'invalid'], $this->session['com_demo.picker.country'][$ticket]['data']);
		$this->assertSame(['name' => 'other open tab'], $this->session['com_demo.edit.country.data']);

		$this->request('POST', [], ['pickerDialog' => $ticket, 'pickerCancel' => 1]);
		$this->controller->jcbModalSubmit();
		$this->assertSame(['cancel', 13], end($this->writes));
		$this->request('GET', ['pickerDialog' => $ticket]);
		$this->controller->jcbModalForm();
		$this->assertSame(['messageType' => 'joomla:cancel'], $this->payload);
		$this->assertSame([], $this->session['com_demo.picker.country']);
	}

	/**
	 * A create-only caller receives the real saved relation without needing target edit permission.
	 *
	 * @param   int  $folder  Compiler template folder key.
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('folders')]
	public function testCreateOnlyResultUsesSavedModelAndConsumesReceipt(int $folder): void
	{
		$this->boot($folder);
		SiteModalEditTestPolicy::$edit = false;
		$this->request('GET', ['picker' => 'shipment.country', 'pickerParent' => 7]);
		$this->controller->jcbModalNew();
		$ticket = $this->ticket();

		$this->request('POST', ['id' => 99], ['pickerDialog' => $ticket]);
		$this->controller->jcbModalSubmit();
		$this->controller->jcbModalSubmit();
		$this->assertSame([['add', 0], ['save', 0]], $this->writes);
		$this->request('GET', ['pickerDialog' => $ticket, 'id' => 99]);
		$this->controller->jcbModalForm();
		$this->assertSame('new-guid', $this->payload['id']);
		$this->assertSame('New country', $this->payload['title']);
		$this->assertSame('0', $this->payload['canEdit']);
		$this->assertSame([['shipment.country', 7, 'new-guid']], SiteModalEditTestPolicy::$receipts);

		$this->expectExceptionCode(403);
		$this->controller->jcbModalForm();
	}

	/**
	 * A revoked row permission prevents the pending edit from saving.
	 *
	 * @param   int  $folder  Compiler template folder key.
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('folders')]
	public function testChangedRecordPermissionIsCheckedOnSubmit(int $folder): void
	{
		$this->boot($folder);
		$this->request('GET', ['picker' => 'shipment.country', 'pickerParent' => 7, 'guid' => 'NA-guid']);
		$this->controller->jcbModalEdit();
		$ticket = $this->ticket();
		SiteModalEditTestPolicy::$edit = false;
		$this->request('POST', [], ['pickerDialog' => $ticket]);

		try
		{
			$this->controller->jcbModalSubmit();
			$this->fail('The changed target permission must prevent saving.');
		}
		catch (RuntimeException $e)
		{
			$this->assertSame(403, $e->getCode());
		}

		$this->assertSame([['edit', 13]], $this->writes);
	}

	/**
	 * Closing the outer dialog releases only the checkout owned by its final picker.
	 *
	 * @param   int  $folder  Compiler template folder key.
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('folders')]
	public function testDismissalReleasesOnlyItsLastCheckout(int $folder): void
	{
		$this->boot($folder);
		$first = str_repeat('a', 32);
		$second = str_repeat('b', 32);
		foreach ([$first, $second] as $ticket)
		{
			$this->request('GET', ['picker' => 'shipment.country', 'pickerParent' => 7, 'guid' => 'NA-guid', 'pickerDialog' => $ticket]);
			$this->controller->jcbModalEdit();
			$this->assertSame($ticket, $this->ticket());
		}

		$this->request('POST', ['pickerDialog' => $first, 'id' => 99]);
		$this->controller->jcbModalDismiss();
		$this->assertSame([], $this->checkins);
		$this->assertContains(13, $this->held);

		SiteModalEditTestPolicy::$edit = false;
		$this->request('POST', ['pickerDialog' => $second, 'id' => 99]);
		$this->controller->jcbModalDismiss();
		$this->controller->jcbModalDismiss();
		$this->assertSame([13], $this->checkins);
		$this->assertNotContains(13, $this->held);
	}

	/**
	 * Native Save and Cancel preserve an ordinary editor or a second picker on the same record.
	 *
	 * @param   int  $folder  Compiler template folder key.
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('folders')]
	public function testSubmitPreservesAnotherOpenEdit(int $folder): void
	{
		$this->boot($folder);
		$request = ['picker' => 'shipment.country', 'pickerParent' => 7, 'guid' => 'NA-guid'];
		$this->request('GET', $request);
		$this->controller->jcbModalEdit();
		$first = $this->ticket();
		$this->request('GET', $request);
		$this->controller->jcbModalEdit();
		$second = $this->ticket();

		$this->request('POST', [], ['pickerDialog' => $first]);
		$this->controller->jcbModalSubmit();
		$this->assertContains(13, $this->held);
		$this->request('POST', [], ['pickerDialog' => $second, 'pickerCancel' => 1]);
		$this->controller->jcbModalSubmit();
		$this->assertNotContains(13, $this->held);

		$this->held = [13];
		$this->request('GET', $request);
		$this->controller->jcbModalEdit();
		$this->request('POST', [], ['pickerDialog' => $this->ticket(), 'pickerCancel' => 1]);
		$this->controller->jcbModalSubmit();
		$this->assertContains(13, $this->held);
	}

	/**
	 * A fast dismissal prevents the corresponding open request from acquiring a checkout.
	 *
	 * @param   int  $folder  Compiler template folder key.
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('folders')]
	public function testDismissBeforeOpen(int $folder): void
	{
		$this->boot($folder);
		$ticket = str_repeat('c', 32);
		$this->request('POST', ['pickerDialog' => $ticket]);
		$this->controller->jcbModalDismiss();
		$this->request('GET', ['picker' => 'shipment.country', 'pickerParent' => 7, 'guid' => 'NA-guid', 'pickerDialog' => $ticket]);
		$this->expectExceptionCode(403);
		$this->controller->jcbModalEdit();
	}

	/**
	 * The site token is required before the target can open.
	 *
	 * @param   int  $folder  Compiler template folder key.
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('folders')]
	public function testOpeningRequiresSiteToken(int $folder): void
	{
		$this->boot($folder);
		$this->token = false;
		$this->request('GET', ['picker' => 'shipment.country', 'pickerParent' => 7, 'guid' => 'NA-guid']);
		$this->expectExceptionCode(403);
		$this->controller->jcbModalEdit();
	}

	/**
	 * Bind generated PHP to the Joomla MVC, session and document boundaries.
	 *
	 * @param   int  $folder  Compiler template folder key.
	 * @return  void
	 * @since   6.3.0
	 */
	private function boot(int $folder): void
	{
		SiteModalEditTestPolicy::$receipts = [];
		SiteModalEditTestPolicy::$edit = true;
		$namespace = 'JcbModalEditFixture' . $folder;
		$name = $namespace . '\\Component\\Demo\\Site\\Controller\\CountryController';
		if (!class_exists($name, false))
		{
			$directory = dirname(__DIR__, 4) . '/admin/compiler/joomla_' . $folder;
			$source = explode('###BOM###', file_get_contents($directory . '/SITE_PICKER_EDIT_TRAIT.php'), 2)[1];
			$source = str_replace(['###NAMESPACEPREFIX###', '###ComponentNamespace###'], [$namespace, 'Demo'], $source);
			foreach (['Route', 'Session', 'Text', 'SiteModalSelectHelper', 'ModalSelectForm'] as $alias)
			{
				$source = preg_replace('/^use [^;]+\\\\' . $alias . ';$/m', 'use ' . SiteModalEditTestPolicy::class . ' as ' . $alias . ';', $source);
			}
			eval($source . PHP_EOL . 'class CountryController extends \\Joomla\\CMS\\MVC\\Controller\\FormController { use SiteModalEditTrait; }');
		}
		$this->controller = $controller = $this->getMockBuilder($name)
			->disableOriginalConstructor()
			->onlyMethods(['getView', 'setRedirect', 'checkToken', 'checkEditId', 'holdEditId', 'releaseEditId', 'getModel', 'allowAdd', 'add', 'edit', 'save', 'cancel'])
			->getMock();

		$app = $this->createStub(CMSApplication::class);
		$document = $this->createStub(HtmlDocument::class);
		$assets = $this->createStub(WebAssetManager::class);
		$document->method('getWebAssetManager')->willReturn($assets);
		$document->method('addScriptOptions')->willReturnCallback(function ($key, $data) use ($document)
		{
			$this->assertSame('content-select-on-load', $key);
			$this->payload = $data;
			return $document;
		});
		$app->method('getDocument')->willReturn($document);
		$user = $this->createStub(User::class);
		$user->id = 31;
		$app->method('getIdentity')->willReturn($user);
		$app->method('getUserState')->willReturnCallback(fn ($key, $default = null) => $this->session[$key] ?? $default);
		$app->method('setUserState')->willReturnCallback(function ($key, $value)
		{
			$this->session[$key] = $value;
		});
		foreach (['app' => $app, 'context' => 'country', 'view_item' => 'country', 'option' => 'com_demo'] as $key => $value)
		{
			(new ReflectionProperty($controller, $key))->setValue($controller, $value);
		}

		$controller->expects($this->atLeastOnce())->method('checkToken')->willReturnCallback(fn () => $this->token);
		$controller->method('checkEditId')->willReturnCallback(fn ($context, $id) => in_array($id, $this->held, true));
		$controller->method('holdEditId')->willReturnCallback(function ($context, $id)
		{
			$this->held[] = $id;
		});
		$controller->method('releaseEditId')->willReturnCallback(function ($context, $id)
		{
			$this->held = array_values(array_diff($this->held, [$id]));
		});
		$controller->method('allowAdd')->willReturn(true);
		$controller->method('setRedirect')->willReturnCallback(function ($url) use ($controller)
		{
			$this->redirect = $url;
			return $controller;
		});

		$model = $this->createStub(BaseDatabaseModel::class);
		$model->method('getName')->willReturn('country');
		$model->method('getState')->willReturn(41);
		$checkout = $this->createStub(AdminModel::class);
		$table = new class
		{
			/**
			 * User that holds the database checkout.
			 *
			 * @var    int
			 * @since  6.3.0
			 */
			public int $checked_out = 31;

			/**
			 * Report the checkout field supported by the target table.
			 *
			 * @param   string  $field  Database field name.
			 * @return  bool
			 * @since   6.3.0
			 */
			public function hasField(string $field): bool
			{
				return $field === 'checked_out';
			}

			/**
			 * Load the existing state that owns the checkout.
			 *
			 * @param   int  $id  Canonical row ID.
			 * @return  bool
			 * @since   6.3.0
			 */
			public function load(int $id): bool
			{
				return $id === 13;
			}

			/**
			 * Resolve a logical table column.
			 *
			 * @param   string  $field  Logical column name.
			 * @return  string
			 * @since   6.3.0
			 */
			public function getColumnAlias(string $field): string
			{
				return $field;
			}
		};
		$checkout->method('getTable')->willReturn($table);
		$checkout->method('checkout')->willReturnCallback(fn ($id) => $id === 13);
		$checkout->method('checkin')->willReturnCallback(function ($id)
		{
			$this->checkins[] = $id;
			return 1;
		});
		$controller->method('getModel')->willReturn($checkout);

		foreach (['add', 'edit', 'cancel', 'save'] as $method)
		{
			$controller->method($method)->willReturnCallback(function () use ($method, $model, $controller)
			{
				$input = (new ReflectionProperty($controller, 'input'))->getValue($controller);
				$this->writes[] = [$method, $input->getInt('id')];
				if ($method === 'edit')
				{
					$this->held[] = $input->getInt('id');
				}
				if ($method === 'save' && !$this->valid)
				{
					$this->session['com_demo.edit.country.data'] = ['name' => 'invalid'];
					return false;
				}
				if ($method === 'save' || $method === 'cancel')
				{
					$this->held = array_values(array_diff($this->held, [$input->getInt('id')]));
				}
				if ($method === 'save')
				{
					(new ReflectionMethod($controller, 'recordPickerSave'))->invoke($controller, $model);
				}
				return true;
			});
		}
		$view = new class
		{
			/**
			 * Whether the view was dispatched by the modal controller.
			 *
			 * @var    bool
			 * @since  6.3.0
			 */
			public bool $isModal = false;

			/**
			 * Accept the Joomla response document.
			 *
			 * @param   object  $document  Current response document.
			 * @return  void
			 * @since   6.3.0
			 */
			public function setDocument($document): void
			{
			}

			/**
			 * Accept the return layout selected by the controller.
			 *
			 * @param   string  $layout  Layout identifier.
			 * @return  void
			 * @since   6.3.0
			 */
			public function setLayout($layout): void
			{
			}

			/**
			 * Finish the isolated return layout without generating page markup.
			 *
			 * @return  string
			 * @since   6.3.0
			 */
			public function loadTemplate(): string
			{
				return '';
			}
		};
		$controller->method('getView')->willReturn($view);
	}

	/**
	 * Begin a simulated site request.
	 *
	 * @param   string  $method  HTTP method.
	 * @param   array  $query  Routed query arguments.
	 * @param   array  $post  Submitted form data.
	 * @return  void
	 * @since   6.3.0
	 */
	private function request(string $method, array $query, array $post = []): void
	{
		$input = $this->getMockBuilder(Input::class)->setConstructorArgs([$query])->onlyMethods(['getMethod'])->getMock();
		$input->expects($this->atLeastOnce())->method('getMethod')->willReturn($method);
		foreach ($post as $key => $value)
		{
			$input->post->set($key, $value);
		}
		(new ReflectionProperty($this->controller, 'input'))->setValue($this->controller, $input);
	}

	/**
	 * Extract the new dialog ticket from the generated redirect.
	 *
	 * @return  string
	 * @since   6.3.0
	 */
	private function ticket(): string
	{
		parse_str(parse_url($this->redirect, PHP_URL_QUERY), $query);
		$this->assertSame('country.jcbModalForm', $query['task']);
		return $query['pickerDialog'];
	}
}
