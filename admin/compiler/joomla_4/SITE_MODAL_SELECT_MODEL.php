<?php
/**
 * @package    Joomla.Component.Builder
 *
 * @created    4th September 2022
 * @author     Llewellyn van der Merwe <https://dev.vdm.io>
 * @git        Joomla Component Builder <https://git.vdm.dev/joomla/Component-Builder>
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

// No direct access to this JCB template file (EVER)
defined('_JCB_TEMPLATE') or die;
?>
###BOM###
namespace ###NAMESPACEPREFIX###\Component\###ComponentNamespace###\Site\Helper;

\defined('_JEXEC') or die;

/**
 * Applies the target model's own query and item hooks to site lookups and pages.
 *
 * @since  6.3.0
 */
trait SiteModalSelectModel
{
	/** @var  ?string  Trusted field context supplied by the MVC caller. */
	protected ?string $siteModalScope = null;

	/** @var  ?array  One bound lookup on a short-lived model. */
	private ?array $siteModalLookup = null;

	/**
	 * Isolate this instance's filters from the public site list and other pickers.
	 *
	 * @param   array  $config  Constructor options.
	 * @return  void
	 * @since   6.3.0
	 */
	private function initialiseSiteModalSelect(array $config): void
	{
		$picker = $config['jcb_modal_picker'] ?? null;
		if (!is_string($picker) || !$this->app->isClient('site'))
		{
			return;
		}

		$field = SiteModalSelectHelper::FIELDS[$picker] ?? null;
		if (!$field || $field['views'] !== $this->getName())
		{
			throw new \UnexpectedValueException('Unknown site modal list.', 404);
		}

		$this->siteModalScope = $picker;
		$this->setState('picker.field', $picker);
		$this->setState('picker.parent', (int) ($config['jcb_modal_parent'] ?? 0));
		$this->context .= '.picker.' . hash('sha256', $picker . ':' . (int) ($config['jcb_modal_parent'] ?? 0));
		$this->filterFormName = JPATH_ADMINISTRATOR . '/components/com_###component###/forms/filter_' . $field['views'] . '.xml';
	}

	/**
	 * Look up one value using the same query, custom filtering and row transformations as the list.
	 *
	 * @param   array   $definition  The compiler-owned field definition.
	 * @param   string  $value       The submitted value.
	 * @param   bool    $byId        Resolve a canonical record ID instead of the field's key.
	 * @return  ?object
	 * @since   6.3.0
	 */
	public function findSiteModalItem(array $definition, string $value, bool $byId = false): ?object
	{
		if ($this->siteModalScope === null || $value === '')
		{
			return null;
		}

		$field = SiteModalSelectHelper::FIELDS[$this->siteModalScope];
		$key = $byId ? 'id' : $field['key'];
		if ($definition['views'] !== $field['views'] || $definition['key'] !== $field['key'])
		{
			return null;
		}

		// The parent save request is not a new set of browse filters. The target retains its
		// normal populateState, query and item hooks, including trusted project/language rules.
		$this->context .= '.lookup';
		return $this->withSiteModalInput($field, function () use ($key, $value, $definition): ?object
		{
			$this->getSiteModalState();
			$this->setState('list.start', 0);
			$this->setState('list.limit', 2);
			$this->siteModalLookup = [$key, $value];
			$this->cache = [];

			foreach ($this->getItems() ?: [] as $row)
			{
				if (isset($row->$key) && (string) $row->$key === $value && SiteModalSelectHelper::visible($definition, $row))
				{
					return $row;
				}
			}

			return null;
		});
	}

	/**
	 * Rebuild the actual parent list filter form in that list's trusted context.
	 *
	 * @return  ?\Joomla\CMS\Form\Form
	 * @since   6.3.0
	 */
	public function getSiteModalFilterForm(): ?\Joomla\CMS\Form\Form
	{
		$field = SiteModalSelectHelper::FIELDS[$this->siteModalScope];
		return $this->withSiteModalInput($field, function ()
		{
			$this->getSiteModalState();
			$form = $this->getFilterForm();
			if ($form)
			{
				$this->pinSiteModalFilterForm($form);
			}

			return $form ?: null;
		});
	}

	/**
	 * Preserve fixed filter values even when the target adds its own filter fields.
	 *
	 * @param   \Joomla\CMS\Form\Form  $form  Live, fully built target filter form.
	 * @return  void
	 * @since   6.3.0
	 */
	public function pinSiteModalFilterForm(\Joomla\CMS\Form\Form $form): void
	{
		$field = SiteModalSelectHelper::FIELDS[$this->siteModalScope];
		foreach ($field['fixedFilters'] ?? [] as $name => $value)
		{
			$form->setValue($name, 'filter', $value);
			$form->setFieldAttribute($name, 'disabled', 'true', 'filter');
			$form->setFieldAttribute($name, 'readonly', 'true', 'filter');
		}
	}

	/**
	 * Run a related-record lookup without changing the outer request's input.
	 *
	 * @param   array     $field   Compiler-owned descriptor.
	 * @param   \Closure  $action  Operation which needs the target list request.
	 * @return  mixed
	 * @since   6.3.0
	 */
	private function withSiteModalInput(array $field, \Closure $action)
	{
		$restore = $this->prepareSiteModalInput($field, true);
		try
		{
			return $action();
		}
		finally
		{
			foreach ($restore as [$bag, $previous])
			{
				foreach ($previous as $name => $original)
				{
					$bag->set($name, $original);
				}
			}
		}
	}

	/**
	 * Apply the author-specified filter constraints to native and custom model state.
	 *
	 * @return  object
	 * @since   6.3.0
	 */
	public function getSiteModalState(): object
	{
		$field = SiteModalSelectHelper::FIELDS[$this->siteModalScope];
		$this->prepareSiteModalInput($field, false);
		$state = $this->getState();
		foreach ($field['fixedFilters'] ?? [] as $name => $value)
		{
			$this->setState('filter.' . $name, $value);
		}

		return $state;
	}

	/**
	 * Give request-aware list hooks a consistent site list context. Snapshot lookup changes
	 * so an edit form can validate several relationships without changing the calling request.
	 *
	 * @param   array  $field   The compiler-owned descriptor.
	 * @param   bool   $lookup  Whether to isolate the parent edit request from browsing inputs.
	 * @return  array
	 * @since   6.3.0
	 */
	private function prepareSiteModalInput(array $field, bool $lookup): array
	{
		$input = $this->app->getInput();
		$fixed = $field['fixedFilters'] ?? [];
		$restore = [];
		foreach ([$input, $input->get, $input->post] as $bag)
		{
			$values = [];
			if ($lookup)
			{
				$values = [
					'view' => $field['views'], 'layout' => 'modal', 'tmpl' => 'component',
					'controller' => 'display', 'task' => 'jcbModalSelect',
					'picker' => $this->siteModalScope, 'pickerParent' => $this->state->get('picker.parent', 0),
					'titleKey' => $field['key'], 'id' => null, 'filter' => null, 'list' => null,
					'form_submited' => null, 'limit' => null, 'limitstart' => null,
					'jcb_modal' => null, 'jcb_modal_opening' => null, 'jcb_modal_continue' => null
				];
				foreach (array_keys($bag->getArray()) as $name)
				{
					if (str_starts_with((string) $name, 'filter_') || str_starts_with((string) $name, 'list_'))
					{
						$values[$name] = null;
					}
				}
			}

			if ($fixed)
			{
				$values['filter'] = $fixed + ($lookup ? [] : (array) $bag->get('filter', [], 'array'));
				foreach ($fixed as $name => $value)
				{
					$values['filter_' . $name] = $value;
					if ($bag === $input->post)
					{
						$values[$name] = $value;
					}
				}
			}

			$previous = [];
			foreach ($values as $name => $value)
			{
				if ($lookup)
				{
					$previous[$name] = $bag->get($name, null, 'raw');
				}
				$bag->set($name, $value);
			}
			if ($lookup)
			{
				$restore[] = [$bag, $previous];
			}
		}

		return $restore;
	}

	/**
	 * Extend the normal list query with the single trusted column and bound submitted value.
	 *
	 * @return  mixed  The target's native list query.
	 * @since   6.3.0
	 */
	protected function _getListQuery()
	{
		$query = parent::_getListQuery();
		if ($this->siteModalLookup === null)
		{
			return $query;
		}

		if (!is_object($query))
		{
			throw new \UnexpectedValueException('The site modal lookup requires a Joomla database query.');
		}

		$query = clone $query;
		[$key, $value] = $this->siteModalLookup;
		$condition = $this->getDatabase()->quoteName('a.' . $key) . ' = :jcbModalSelectedValue';
		if ($query->where === null)
		{
			$query->where($condition);
		}
		else
		{
			$query->andWhere($condition);
		}
		return $query->bind(':jcbModalSelectedValue', $value);
	}

	/**
	 * Read a page of visible rows. Look ahead one visible item without publishing the raw SQL total.
	 *
	 * @param   array  $field  The descriptor authorised by the controller.
	 * @param   int    $offset  Offset of the server-issued source batch.
	 * @param   int    $skip    Position within that batch after target model transformations.
	 * @param   int    $limit  Maximum visible rows.
	 * @return  array  The page rows and whether a further visible row exists.
	 * @since   6.3.0
	 */
	public function getSiteModalPage(array $field, int $offset, int $skip, int $limit): array
	{
		if ($this->siteModalScope === null)
		{
			throw new \LogicException('The site modal model must be initialised.');
		}

		$total = (int) $this->getTotal();
		$batch = max(64, $limit);
		$start = $this->getState('list.start', 0);
		$rows = [];
		try
		{
			$this->setState('list.limit', $batch);
			for (; $offset < $total; $offset += $batch)
			{
				$this->setState('list.start', $offset);
				foreach (array_values($this->getItems() ?: []) as $position => $row)
				{
					if ($position < $skip || !SiteModalSelectHelper::visible($field, $row))
					{
						continue;
					}

					if (count($rows) === $limit)
					{
						return [$rows, [$offset, $position]];
					}

					$rows[] = $row;
				}

				$skip = 0;
				// The list stores each page and count under its offset; discard old batch entries.
				$this->cache = [];
			}

			return [$rows, null];
		}
		finally
		{
			$this->setState('list.start', $start);
			$this->setState('list.limit', $limit);
		}
	}
}
