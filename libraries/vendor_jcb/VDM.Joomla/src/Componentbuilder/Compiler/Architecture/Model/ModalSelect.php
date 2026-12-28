<?php
/**
 * @package    Joomla.Component.Builder
 *
 * @created    5th December, 2026
 * @author     Llewellyn van der Merwe <https://dev.vdm.io>
 * @git        Joomla Component Builder <https://git.vdm.dev/joomla/Component-Builder>
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace VDM\Joomla\Componentbuilder\Compiler\Architecture\Model;


use VDM\Joomla\Componentbuilder\Compiler\Architecture\AdminViews\ModalSelectPresentation;
use VDM\Joomla\Componentbuilder\Compiler\Builder\AccessSwitch;
use VDM\Joomla\Componentbuilder\Compiler\Builder\AdminFilterType;
use VDM\Joomla\Componentbuilder\Compiler\Builder\Category;
use VDM\Joomla\Componentbuilder\Compiler\Builder\ContentMulti;
use VDM\Joomla\Componentbuilder\Compiler\Builder\DatabaseTables;
use VDM\Joomla\Componentbuilder\Compiler\Builder\Filter;
use VDM\Joomla\Componentbuilder\Compiler\Builder\ModalSelect as ModalTargets;


/**
 * Finish generated modal list models after every owning form is known.
 *
 * @since  6.3.0
 */
final class ModalSelect
{
	/**
	 * @var    ModalTargets
	 * @since  6.3.0
	 */
	protected ModalTargets $targets;

	/**
	 * @var    ContentMulti
	 * @since  6.3.0
	 */
	protected ContentMulti $content;

	/**
	 * @var    Filter
	 * @since  6.3.0
	 */
	protected Filter $filters;

	/**
	 * @var    AdminFilterType
	 * @since  6.3.0
	 */
	protected AdminFilterType $filterType;

	/**
	 * @var    DatabaseTables
	 * @since  6.3.0
	 */
	protected DatabaseTables $columns;

	/**
	 * @var    AccessSwitch
	 * @since  6.3.0
	 */
	protected AccessSwitch $access;

	/**
	 * @var    Category
	 * @since  6.3.0
	 */
	protected Category $category;

	/**
	 * @param   ModalTargets     $targets     Opted-in modal lists and return keys.
	 * @param   ContentMulti     $content     Generated per-view placeholders.
	 * @param   Filter           $filters     List filters with generated query handlers.
	 * @param   AdminFilterType  $filterType  The target view's filter style.
	 * @param   DatabaseTables   $columns     Database columns for each single view.
	 * @param   AccessSwitch     $access      Views with the core access column.
	 * @param   Category         $category    Target category filter settings.
	 *
	 * @since   6.3.0
	 */
	public function __construct(ModalTargets $targets, ContentMulti $content, Filter $filters,
		AdminFilterType $filterType, DatabaseTables $columns, AccessSwitch $access, Category $category)
	{
		$this->targets = $targets;
		$this->content = $content;
		$this->filters = $filters;
		$this->filterType = $filterType;
		$this->columns = $columns;
		$this->access = $access;
		$this->category = $category;
	}

	/**
	 * Resolve all list targets, including lists compiled before their owning form.
	 *
	 * @param   array  $views  The ordered admin views.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function finalize(array $views): void
	{
		foreach ($views as $view)
		{
			$single = $view['settings']->name_single_code;
			$list = $view['settings']->name_list_code;
			$body = $this->content->get($list . '|VIEWS_MODAL_BODY');
			$enhanced = $this->targets->exists('targets.' . $list);

			if (is_string($body))
			{
				$this->content->set($list . '|VIEWS_MODAL_BODY', ModalSelectPresentation::prepare($body, $enhanced));
			}

			if ($enhanced)
			{
				$display = $this->content->get($list . '|ADMIN_DIPLAY_METHOD', '');
				$this->content->set($list . '|ADMIN_DIPLAY_METHOD', $display . ModalSelectPresentation::display());
			}

			$settings = $enhanced ? $this->members($single, $list) : '';
			$this->content->set($list . '|MODAL_PICKER_MEMBERS', $settings);
			$this->content->set($list . '|MODAL_PICKER_QUERY_SUFFIX', $enhanced ? 'BeforeModalExclusion' : '');
			$this->content->set($list . '|MODAL_PICKER_BEGIN', $enhanced ? "\n\t\t\$this->beginModalPicker(\$input);" : '');
			$this->content->set($list . '|MODAL_PICKER_FINISH', $enhanced ? "\n\t\t\$this->finishModalPicker(\$input);" : '');
			$this->content->set($list . '|MODAL_PICKER_STORE', $enhanced
				? "\n\t\tif (\$this->modalContext !== null)\n\t\t{\n\t\t\t\$id .= ':' . hash('sha256', serialize(\$this->modalContext));\n\t\t}"
				: '');
		}
	}

	/**
	 * Render only compiler-approved identifiers and query-supported filter shapes.
	 *
	 * @param   string  $single  The single view name.
	 * @param   string  $list    The list view name.
	 *
	 * @return  string  Generated model members.
	 * @since   6.3.0
	 */
	private function members(string $single, string $list): string
	{
		$keys = ['id' => 'integer'];
		foreach ($this->targets->get('targets.' . $list . '.keys', []) as $key)
		{
			if ($key === 'id')
			{
				continue;
			}
			if (!is_string($key) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $key)
				|| !$this->columns->exists($single . '.' . $key))
			{
				throw new \InvalidArgumentException("ModalSelect return key '$key' is not a column of '$list'.");
			}
			$keys[$key] = $this->columnType($single, $key);
		}

		$filters = ['published' => 'integer', 'search' => 'string'];
		if ($this->access->exists($single))
		{
			$filters['access'] = 'integer[]';
		}
		if ($this->category->get($list . '.filter', 0) >= 1 && $this->category->exists($list . '.code'))
		{
			$filters['category_id'] = 'integer[]';
		}
		foreach ($this->filters->get($list, []) as $filter)
		{
			if ($filter['type'] === 'category')
			{
				continue;
			}

			$code = $filter['code'];
			$multi = $this->filterType->get($list, 1) == 2 && ($filter['multi'] ?? 0) == 2;
			$filters[$code] = $this->columnType($single, $code) . ($multi ? '[]' : '');
		}

		foreach ($this->targets->get('targets.' . $list . '.filters', []) as $name)
		{
			if (!isset($filters[$name]))
			{
				throw new \InvalidArgumentException("ModalSelect target '$list' has no generated filter named '$name'.");
			}
		}
		foreach ($this->targets->get('targets.' . $list . '.multiple', []) as $name)
		{
			if (isset($filters[$name]) && !str_ends_with($filters[$name], '[]'))
			{
				throw new \InvalidArgumentException("ModalSelect target filter '$list.$name' accepts a single value.");
			}
		}

		return "\n\tuse ModalSelectListTrait;\n"
			. "\n\tprivate const MODAL_PICKER_KEYS = " . $this->literal($keys) . ";\n"
			. "\n\tprivate const MODAL_PICKER_FILTERS = " . $this->literal($filters) . ";\n";
	}

	/**
	 * Render an associative constant with variables escaped as PHP string literals.
	 *
	 * @param   array  $values  The compiler-approved identifier/type pairs.
	 *
	 * @return  string
	 * @since   6.3.0
	 */
	private function literal(array $values): string
	{
		$lines = [];
		foreach ($values as $name => $type)
		{
			$lines[] = "\t\t" . var_export($name, true) . ' => ' . var_export($type, true);
		}

		return "[\n" . implode(",\n", $lines) . "\n\t]";
	}

	/**
	 * Resolve the generated key's binding type from its target column.
	 *
	 * @param   string  $single  The single view name.
	 * @param   string  $name    The database column.
	 *
	 * @return  string
	 * @since   6.3.0
	 */
	private function columnType(string $single, string $name): string
	{
		$type = strtoupper((string) $this->columns->get($single . '.' . $name . '.type', ''));

		return preg_match('/^(TINYINT|SMALLINT|MEDIUMINT|INT|INTEGER|BIGINT)(?:\b|\()/D', $type) ? 'integer' : 'string';
	}
}
