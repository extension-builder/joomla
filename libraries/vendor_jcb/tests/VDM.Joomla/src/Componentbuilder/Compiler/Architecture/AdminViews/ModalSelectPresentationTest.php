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


use Joomla\CMS\Form\Form;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use VDM\Joomla\Componentbuilder\Compiler\Architecture\AdminViews\ModalSelectPresentation;
use VDM\Joomla\Tests\Componentbuilder\Compiler\Architecture\ArchitectureTestCase;


/**
 * Execute the generated presentation with a native Joomla filter form.
 *
 * @since  6.3.0
 */
#[CoversClass(ModalSelectPresentation::class)]
final class ModalSelectPresentationTest extends ArchitectureTestCase
{
	/**
	 * Filter names, ordinary Search Tools, and Clear visibility for each opening.
	 *
	 * @return  iterable<string, array>
	 * @since   6.3.0
	 */
	public static function modes(): iterable
	{
		yield 'ordinary picker' => [null, [], ['search', 'campus', 'access'], true, false];
		yield 'editable ordinary preset' => ['show', ['campus'], ['search', 'access'], true, false];
		yield 'hide mapped search only' => ['hide_preset', ['search'], ['campus', 'access'], false, true];
		yield 'hide all including dynamic filters' => ['hide_all', ['campus'], [], false, false];
	}

	/**
	 * Render empty modal results, retaining its navigation and appropriate filter controls.
	 *
	 * @param   string|null  $mode        The picker visibility or null for a stock opening.
	 * @param   array        $hidden      Fixed model filter names.
	 * @param   array        $remaining   Expected editable filter names.
	 * @param   bool         $stockBar    Whether the stock search bar is present.
	 * @param   bool         $clear       Whether the independent Clear action is present.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	#[DataProvider('modes')]
	public function testFilterFormAndNavigation(?string $mode, array $hidden, array $remaining, bool $stockBar, bool $clear): void
	{
		$template = '###JCB_MODAL_OPEN###<form action="<?php echo \'index.php?titleKey=guid\'###JCB_MODAL_TOKEN###; ?>">'
			. '###JCB_MODAL_INPUTS######JCB_MODAL_SEARCH###ordinary-search-tools###JCB_MODAL_SEARCH_END###</form>';

		// Substitute the native helper calls and model results at the layout boundary.
		$code = strtr(ModalSelectPresentation::prepare($template, true), [
			'$model = $this->getModel();' => '',
			'$model->getModalContext()' => '$context',
			'$model->getModalNavigation()' => '$navigation',
			'$model->getModalHiddenFilters()' => '$hidden',
			'$this->getModalTitleKey()' => "'guid'",
			'$this->' => '$view->',
			'$app->isClient(\'site\')' => 'true',
			'Joomla___5ba38513_5c4f_4b0d_935e_49e986a6bce8___Power::getFormToken()' => "'formtoken'",
			'Joomla___7ab82272_0b3d_4bb1_af35_e63a096cfe0b___Power::render' => '$helper',
			'Joomla___ba6326ef_cb79_4348_80f4_ab086082e3c5___Power::_' => '$helper',
			'Html::_' => '$helper',
		]);
		$context = $mode === null ? null : ['visibility' => $mode];
		$navigation = ['jcb_modal' => '{"value":"a&b"}'];
		$input = new Input(['option' => 'com_demo', 'view' => 'students']);
		$helper = static fn (string $name) => $name;
		$view = new \stdClass();
		$view->filterForm = new Form('demo', ['control' => '']);
		$view->filterForm->setDatabase($this->createStub(DatabaseInterface::class));
		$view->filterForm->setCurrentUser($this->createStub(User::class));
		$view->filterForm->load('<form><fields name="filter"><field name="search" type="text"/>'
			. '<field name="campus" type="text"/><field name="access" type="text"/></fields>'
			. '<fields name="list"><field name="limit" type="text"/><field name="fullordering" type="text"/></fields></form>');
		$view->activeFilters = ['campus' => 7, 'access' => 0];
		$view->state = new Registry(['filter' => ['access' => 0, 'campus' => 7], 'list' => ['limit' => 5, 'ordering' => 'a.id', 'direction' => 'desc']]);
		$params = [];
		$view->pagination = $this->createStub(Pagination::class);
		$view->pagination->method('setAdditionalUrlParam')->willReturnCallback(
			static function ($name, $value) use (&$params)
			{
				$params[$name] = $value;
			}
		);

		ob_start();
		try
		{
			eval('?>' . $code);
			$html = ob_get_contents();
		}
		finally
		{
			ob_end_clean();
		}

		$this->assertSame($remaining, array_values(array_map(
			static fn ($field) => $field->fieldname,
			$view->filterForm->getGroup('filter')
		)));
		$this->assertSame($stockBar, str_contains($html, 'ordinary-search-tools'));
		$this->assertSame($clear, str_contains($html, 'js-stools-btn-clear'));
		$this->assertSame($clear, str_contains($html, '>JAPPLY</button>'));

		if ($mode === null)
		{
			$this->assertSame([], $params);
			$this->assertStringNotContainsString('name="jcb_modal"', $html);

			return;
		}

		$this->assertSame($navigation + [
			'option' => 'com_demo', 'view' => 'students', 'layout' => 'modal',
			'tmpl' => 'component', 'titleKey' => 'guid', 'formtoken' => '1',
		], $params);
		$this->assertStringContainsString('name="jcb_modal" value="{&quot;value&quot;:&quot;a&amp;b&quot;}"', $html);
		$this->assertStringContainsString('titleKey=guid&formtoken=1', $html);
		$this->assertSame('a.id DESC', $view->filterForm->getValue('fullordering', 'list'));
		$this->assertSame(5, $view->filterForm->getValue('limit', 'list'));
		$this->assertSame([], array_diff(array_keys($view->activeFilters), $remaining));

		if (in_array('access', $remaining, true))
		{
			$this->assertSame(0, $view->filterForm->getValue('access', 'filter'));
		}
		if (!$stockBar)
		{
			$this->assertStringContainsString('joomla.searchtools.default.list', $html);
		}
	}
}
