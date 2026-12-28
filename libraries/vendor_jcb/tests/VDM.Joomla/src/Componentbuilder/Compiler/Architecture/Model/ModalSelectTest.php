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

namespace VDM\Joomla\Tests\Componentbuilder\Compiler\Architecture\Model;


use InvalidArgumentException;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Session\Session;
use Joomla\Database\ParameterType;
use Joomla\Database\Sqlite\SqliteDriver;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesNamespace;
use ReflectionClass;
use ReflectionProperty;
use VDM\Joomla\Componentbuilder\Compiler\Architecture\Model\ModalSelect;
use VDM\Joomla\Componentbuilder\Compiler\Builder\ContentMulti;
use VDM\Joomla\Componentbuilder\Compiler\Builder\DatabaseTables;
use VDM\Joomla\Componentbuilder\Compiler\Builder\Filter;
use VDM\Joomla\Componentbuilder\Compiler\Builder\ModalSelect as ModalTargets;
use VDM\Joomla\Tests\Componentbuilder\Compiler\Architecture\ArchitectureTestCase;


/**
 * Exercise the final target schema and its generated PHP against Joomla's actual list-state processing.
 *
 * @since  6.3.0
 */
#[CoversClass(ModalSelect::class)]
#[UsesNamespace('VDM\Joomla\Componentbuilder\Compiler')]
#[UsesNamespace('VDM\Joomla\Abstraction')]
#[UsesNamespace('VDM\Joomla\Utilities')]
final class ModalSelectTest extends ArchitectureTestCase
{
	/**
	 * A later owner enables only its target's model and fixed identifiers.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testOnlyReferencedModelsReceiveTheTargetSchema(): void
	{
		[$renderer, $content] = $this->target();
		$renderer->finalize($this->views());

		$this->assertSame('', $content->get('schools|MODAL_PICKER_MEMBERS'));
		$members = $content->get('students|MODAL_PICKER_MEMBERS');
		$this->assertStringContainsString("'guid' => 'string'", $members);
		$this->assertStringContainsString("'campus' => 'integer'", $members);
		$this->assertStringNotContainsString("'unmapped'", $members);
		$this->assertSame('BeforeModalExclusion', $content->get('students|MODAL_PICKER_QUERY_SUFFIX'));
	}

	/**
	 * An unknown filter fails at compile time even if a database column with that name exists.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testAnUnfilterableColumnIsRejected(): void
	{
		[$renderer, , $targets] = $this->target();
		$targets->set('targets.students.filters', ['unmapped']);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("no generated filter named 'unmapped'");
		$renderer->finalize($this->views());
	}

	/**
	 * Array-valued mappings require a target with a generated array filter.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testIncompatibleFilterShapesAreRejected(): void
	{
		[$renderer, , $targets] = $this->target();
		$targets->set('targets.students.multiple', ['campus']);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('accepts a single value');
		$renderer->finalize($this->views());
	}

	/**
	 * Generated PHP keeps UI filters, fixed cascades, typed exclusions and page links local to one picker.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testGeneratedModelProcessesNativeFilterAndPageRequests(): void
	{
		$state = new Registry(['demo' => ['students' => ['modal' => ['filter' => ['search' => 'ordinary']]]]]);
		$class = $this->modelClass();
		$context = [
			'opening' => str_repeat('a', 32), 'key' => 'guid', 'visibility' => 'show',
			'presets' => ['search' => 'Ada'], 'cascade' => ['campus' => '0'], 'exclude' => ['002', '001', '001']
		];
		$route = ['layout' => 'modal', 'titleKey' => 'guid'];
		$first = $this->model($class, $state, $route + ['jcb_modal' => json_encode($context), 'limitstart' => 75]);
		$this->assertSame('Ada', $first->getState('filter.search'));
		$this->assertSame(0, $first->getState('filter.campus'));
		$this->assertSame(0, $first->getState('list.start'));
		$this->assertSame(['campus'], $first->getModalHiddenFilters());

		$query = $first->query();
		$this->assertStringContainsString('NOT IN', (string) $query);
		$this->assertSame(['001', '002'], array_column(array_values($query->getBounded()), 'value'));
		foreach ($query->getBounded() as $bound)
		{
			$this->assertSame(ParameterType::STRING, $bound->dataType);
		}

		$db = new SqliteDriver(['driver' => 'sqlite', 'version' => 3, 'database' => ':memory:']);
		$first->setDatabase($db);
		$db->setQuery('CREATE TABLE students (id INTEGER PRIMARY KEY, guid TEXT, title TEXT, campus INTEGER)')->execute();
		$db->setQuery("INSERT INTO students VALUES (1, '001', 'Ada', 0), (2, '002', 'Ada', 0),"
			. " (3, '003', 'Ada', 0), (4, '004', 'John', 0), (5, '005', 'Ada', 1)")->execute();
		$this->assertSame(1, $first->getTotal());
		$this->assertSame(['003'], array_column($first->getItems(), 'guid'));

		$second = $this->model($class, $state, $route + $first->getModalNavigation() + [
			'filter' => ['search' => '', 'campus' => '44'], 'list' => ['limit' => 10]
		]);
		$this->assertSame('', $second->getState('filter.search'));
		$this->assertSame(0, $second->getState('filter.campus'));
		$next = $this->model($class, $state, $route + $second->getModalNavigation() + ['limitstart' => 20]);
		$this->assertSame('', $next->getState('filter.search'));
		$this->assertSame(20, $next->getState('list.start'));
		$this->assertSame('ordinary', $state->get('demo.students.modal.filter.search'));
		$this->assertNull($state->get('demo.students.modal.picker.' . $context['opening']));

		$ordinary = $this->model($class, $state, ['layout' => 'default', 'jcb_modal' => 'ignored']);
		$this->assertNull($ordinary->getState('filter.search'));
		$this->assertNull($ordinary->getModalContext());
		$this->assertStringNotContainsString('NOT IN', (string) $ordinary->query());
	}

	/**
	 * Sibling exclusions must narrow both branches of a developer's OR-based visibility rule.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testSiblingExclusionsPreserveAnAuthoredOrScope(): void
	{
		$model = $this->model($this->modelClass(), new Registry(), [
			'layout' => 'modal', 'titleKey' => 'guid',
			'jcb_modal' => json_encode(['opening' => str_repeat('c', 32), 'key' => 'guid', 'exclude' => ['001', '003']]),
		]);
		$model->setState('author.shared_scope', true);
		$db = new SqliteDriver(['driver' => 'sqlite', 'version' => 3, 'database' => ':memory:']);
		$model->setDatabase($db);
		$db->setQuery('CREATE TABLE students (id INTEGER PRIMARY KEY, guid TEXT, title TEXT, campus INTEGER)')->execute();
		$db->setQuery("INSERT INTO students VALUES (1, '001', 'Ann', 14), (2, '002', 'Bob', 14),"
			. " (3, '003', 'Shared', 16), (4, '004', 'Shared', 16), (5, '005', 'Other', 16)")->execute();

		$this->assertSame(2, $model->getTotal());
		$this->assertEqualsCanonicalizing(['002', '004'], array_column($model->getItems(), 'guid'));
	}

	/**
	 * A hidden preset stays fixed through Clear, including a zero publication state and an empty mapped search.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testHiddenPresetsAndIntegerKeys(): void
	{
		$class = $this->modelClass();
		$session = new Registry();
		$route = ['layout' => 'modal'];
		$context = [
			'opening' => str_repeat('b', 32), 'key' => 'id', 'visibility' => 'hide_preset',
			'presets' => ['published' => '0', 'search' => ''], 'exclude' => ['07', 7, 19]
		];
		$first = $this->model($class, $session, $route + ['jcb_modal' => json_encode($context)]);
		$this->assertSame(0, $first->getState('filter.published'));
		$this->assertSame(['published', 'search'], $first->getModalHiddenFilters());
		$continued = $this->model($class, $session, $route + $first->getModalNavigation() + [
			'filter' => ['published' => 1, 'search' => 'different', 'campus' => '12']
		]);
		$this->assertSame(0, $continued->getState('filter.published'));
		$this->assertSame('', $continued->getState('filter.search'));
		$this->assertSame('12', $continued->getState('filter.campus'));
		$values = array_values($continued->query()->getBounded());
		$this->assertEqualsCanonicalizing([7, 19], array_column($values, 'value'));
		$this->assertSame(ParameterType::INTEGER, $values[0]->dataType);
	}

	/**
	 * Build a real target registry, including a database column without a filter.
	 *
	 * @return  array
	 * @since   6.3.0
	 */
	private function target(): array
	{
		$content = new ContentMulti();
		$targets = new ModalTargets();
		$targets->set('targets.students.keys', ['guid' => 'guid']);
		$targets->set('targets.students.filters', ['campus' => 'campus']);
		$fields = new DatabaseTables();
		$fields->set('student.guid.type', 'VARCHAR');
		$fields->set('student.campus.type', 'INT');
		$fields->set('student.unmapped.type', 'VARCHAR');
		$filters = new Filter();
		$filters->set('students', [['type' => 'list', 'code' => 'campus', 'multi' => 1]]);
		$renderer = $this->renderer(ModalSelect::class, [
			'targets' => $targets, 'content' => $content, 'columns' => $fields, 'filters' => $filters,
		]);

		return [$renderer, $content, $targets];
	}

	/**
	 * The target and an unchanged list in definition order.
	 *
	 * @return  array
	 * @since   6.3.0
	 */
	private function views(): array
	{
		return [
			['settings' => (object) ['name_single_code' => 'student', 'name_list_code' => 'students']],
			['settings' => (object) ['name_single_code' => 'school', 'name_list_code' => 'schools']],
		];
	}

	/**
	 * Load the emitted trait and per-view constants into a native ListModel test boundary.
	 *
	 * @return  string
	 * @since   6.3.0
	 */
	private function modelClass(): string
	{
		$namespace = 'ModalSelectTest' . bin2hex(random_bytes(4));
		$path = dirname((new ReflectionClass(ModalSelect::class))->getFileName()) . '/ModalSelectListTrait.template';
		$trait = str_replace('###COMPONENT_NAMESPACE###', $namespace, file_get_contents($path));
		eval(substr($trait, strlen('<?php')));
		[$renderer, $content] = $this->target();
		$renderer->finalize($this->views());
		$members = $content->get('students|MODAL_PICKER_MEMBERS');
		$class = $namespace . '\\Administrator\\Model\\StudentsModel';
		eval('namespace ' . $namespace . '\\Administrator\\Model; class StudentsModel extends \\Joomla\\CMS\\MVC\\Model\\ListModel {'
			. $members . <<<'MODEL'

			protected $app;
			public function __construct($app)
			{
				$this->app = $app;
				$this->name = 'students';
				$this->context = 'demo.students';
				$this->state = new \Joomla\CMS\MVC\Model\State();
			}
			protected function populateState($ordering = null, $direction = null)
			{
				$input = $this->app->getInput();
				$this->context .= '.' . $input->getCmd('layout');
				$this->beginModalPicker($input);
				parent::populateState($ordering, $direction);
				$this->finishModalPicker($input);
			}
			protected function getListQueryBeforeModalExclusion()
			{
				$db = $this->getDatabase();
				$query = $db->createQuery()->select('*')->from('students AS a');
				if ($this->getState('author.shared_scope'))
				{
					$query->where(['a.campus = 14', "a.title = 'Shared'"], 'OR');
				}
				if (($campus = $this->getState('filter.campus')) !== null)
				{
					$query->where('a.campus = ' . (int) $campus);
				}
				if (($search = $this->getState('filter.search', '')) !== '')
				{
					$query->where('a.title = ' . $db->quote($search));
				}
				return $query;
			}
			public function query()
			{
				return $this->getListQuery();
			}
		}
MODEL
		);

		return $class;
	}

	/**
	 * Create an isolated request using Joomla's input, application state and query builder.
	 *
	 * @param   string    $class    Generated class under test.
	 * @param   Registry  $state    Shared application user state.
	 * @param   array     $request  The form or navigation request.
	 *
	 * @return  object
	 * @since   6.3.0
	 */
	private function model(string $class, Registry $state, array $request): object
	{
		$session = $this->createStub(Session::class);
		$session->method('get')->willReturn($state);
		$app = $this->createPartialMock(AdministratorApplication::class, ['getSession', 'get']);
		$app->expects($this->atLeastOnce())->method('getSession')->willReturn($session);
		$app->method('get')->willReturn(25);
		(new ReflectionProperty($app, 'input'))->setValue($app, new Input($request));
		$this->setJoomlaApplication($app);
		$model = new $class($app);
		$model->setDatabase(new SqliteDriver(['driver' => 'sqlite', 'version' => 3, 'database' => ':memory:']));

		return $model;
	}
}
