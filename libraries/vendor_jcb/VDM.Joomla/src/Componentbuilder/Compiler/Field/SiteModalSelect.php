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

namespace VDM\Joomla\Componentbuilder\Compiler\Field;


use DOMDocument;
use DOMElement;
use DOMXPath;
use Joomla\CMS\Application\CMSApplicationInterface;
use VDM\Joomla\Componentbuilder\Compiler\Builder\PermissionFields;
use VDM\Joomla\Componentbuilder\Compiler\Creator\Permission;


/**
 * Resolve site pickers against the actual compiled form and component view catalogue.
 *
 * @since  6.3.0
 */
final class SiteModalSelect
{
	/**
	 * The configured view actions.
	 *
	 * @var    Permission
	 * @since  6.3.0
	 */
	protected Permission $permission;

	/**
	 * The configured source field actions.
	 *
	 * @var    PermissionFields
	 * @since  6.3.0
	 */
	protected PermissionFields $fields;

	/**
	 * The current compiler application for field-specific diagnostics.
	 *
	 * @var    CMSApplicationInterface
	 * @since  6.3.0
	 */
	protected CMSApplicationInterface $app;

	/**
	 * Constructor.
	 *
	 * @param   Permission        $permission  The view action resolver.
	 * @param   PermissionFields  $fields      The protected form fields.
	 * @param   CMSApplicationInterface  $app  The compiler application.
	 *
	 * @since   6.3.0
	 */
	public function __construct(Permission $permission, PermissionFields $fields, CMSApplicationInterface $app)
	{
		$this->permission = $permission;
		$this->fields = $fields;
		$this->app = $app;
	}

	/**
	 * Discover local relationships in a compiled edit form or filter form.
	 *
	 * @param   string  $xml        The emitted XML fragment.
	 * @param   string  $component  The component code name.
	 * @param   string  $source     The source edit model.
	 * @param   array   $targets    The admin plural to singular map.
	 * @param   array   $promoted   The site edit view map.
	 *
	 * @return  array  Picker definitions keyed by the original form path.
	 * @throws  \UnexpectedValueException  When the emitted form XML is malformed.
	 * @since   6.3.0
	 */
	public function discover(string $xml, string $component, string $source, array $targets, array $promoted): array
	{
		if (stripos($xml, 'modalselect') === false)
		{
			return [];
		}

		$document = new DOMDocument();
		if (!$document->loadXML('<form>' . $xml . '</form>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING))
		{
			throw new \UnexpectedValueException('Cannot resolve Modal Select fields in malformed form XML for ' . $source);
		}

		$definitions = [];
		$xpath = new DOMXPath($document);
		foreach ($xpath->query('//field[@name and @type]') as $field)
		{
			if (strcasecmp($field->getAttribute('type'), 'ModalSelect') !== 0)
			{
				continue;
			}

			$target = $this->target($field, $component, $targets, $source);
			if ($target === null)
			{
				continue;
			}

			$path = [];
			$repeat = [];
			$rowNames = [];
			$sourceField = $field->getAttribute('name');
			for ($node = $field; $node instanceof DOMElement; $node = $node->parentNode)
			{
				if ($node->tagName === 'field' || ($node->tagName === 'fields' && $node->hasAttribute('name')))
				{
					$name = $node->getAttribute('name');
					if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name))
					{
						continue 2;
					}

					if ($node->tagName === 'field')
					{
						$sourceField = $name;
					}
					$isSubform = strcasecmp($node->getAttribute('type'), 'subform') === 0;
					$rowName = $isSubform ? ($node->getAttribute('fieldname') ?: $name) : $name;
					if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $rowName))
					{
						continue 2;
					}
					array_unshift($rowNames, $rowName);
					array_unshift($path, $name);
					array_unshift($repeat, $isSubform
						&& in_array(strtolower($node->getAttribute('multiple')), ['true', '1'], true));
				}
			}

			$picker = $source . '.' . implode('.', $path);
			$view = $target['view'];
			$target['access'] = $this->permission->globalExist($view, 'core.access')
				? $this->permission->getGlobal($view, 'core.access') : 'core.manage';
			$target['itemAccess'] = $this->permission->actionExist($view, 'core.access')
				? $this->permission->getAction($view, 'core.access') : null;
			$target['fieldActions'] = [];
			foreach (array_keys($this->fields->get($source . '.' . $sourceField, [])) as $action)
			{
				if (in_array($action, ['access', 'view', 'edit'], true))
				{
					$target['fieldActions'][] = $source . '.' . $action . '.' . $sourceField;
				}
			}
			$target['source'] = $source;
			$target['picker'] = $picker;
			$target['path'] = $path;
			$target['multiple'] = $repeat;
			if ($rowNames !== $path)
			{
				$target['rowNames'] = $rowNames;
			}
			$target['siteEdit'] = isset($promoted[$view]);
			$target['select'] = $field->getAttribute('select') !== 'false';
			$target['clear'] = $field->getAttribute('clear') !== 'false';
			$target['allowNew'] = $this->editAction($field, $component, $view, 'new', 'urlNew', 'add');
			$target['allowEdit'] = $this->editAction($field, $component, $view, 'edit', 'urlEdit', 'edit');
			$definitions[$picker] = $target;
		}

		return $definitions;
	}

	/**
	 * Resolve only a same-component list whose actual table and key agree.
	 *
	 * @param   DOMElement  $field      The compiled field.
	 * @param   string      $component  The component name.
	 * @param   array       $targets    Known admin lists.
	 * @param   string      $source     The consuming form.
	 *
	 * @return  array|null
	 * @since   6.3.0
	 */
	private function target(DOMElement $field, string $component, array $targets, string $source): ?array
	{
		$params = $this->route($field->getAttribute('urlSelect'), $component);
		$list = $params['view'] ?? null;
		if (!is_string($list) || !isset($targets[$list]) || ($params['layout'] ?? '') !== 'modal')
		{
			return null;
		}

		$view = $targets[$list];
		$table = $field->getAttribute('sql_title_table');
		$key = $field->getAttribute('sql_title_key') ?: 'id';
		$title = $field->getAttribute('sql_title_column') ?: 'id';
		$filters = $this->fixedFilters($params);
		// A custom filter, task, or return contract cannot be discarded safely.
		if (array_diff(array_keys($params), ['option', 'view', 'layout', 'tmpl', 'titleKey', 'filter'])
			|| $filters === null
			|| ($params['tmpl'] ?? 'component') !== 'component'
			|| ($params['titleKey'] ?? $key) !== $key
			|| $table !== '#__' . $component . '_' . $view
			|| !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $key)
			|| !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $title))
		{
			$this->app->enqueueMessage(sprintf(
				'Site Modal Select %s.%s uses a custom route, table or key for %s. Its original field is retained.',
				htmlspecialchars($source), htmlspecialchars($field->getAttribute('name')), htmlspecialchars($list)
			), 'warning');

			return null;
		}

		return ['view' => $view, 'views' => $list, 'table' => $table, 'key' => $key, 'title' => $title, 'fixedFilters' => $filters];
	}

	/**
	 * Capture bracket and legacy filter names without discarding literal constraints.
	 *
	 * @param   array  $params  Parsed route, with accepted filter parameters removed.
	 *
	 * @return  array|null  A map of scalar or multi-select values, or null for unsupported routes.
	 * @since   6.3.0
	 */
	private function fixedFilters(array &$params): ?array
	{
		$filters = $params['filter'] ?? [];
		unset($params['filter']);
		if (!is_array($filters))
		{
			return null;
		}

		foreach ($params as $key => $value)
		{
			if (!str_starts_with($key, 'filter_') || in_array($key, ['filter_order', 'filter_order_dir'], true))
			{
				continue;
			}
			$name = substr($key, 7);
			if (array_key_exists($name, $filters))
			{
				return null;
			}
			$filters[$name] = $value;
			unset($params[$key]);
		}

		if (count($filters) > 32)
		{
			return null;
		}
		foreach ($filters as $name => $value)
		{
			if (!is_string($name) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name))
			{
				return null;
			}
			$values = is_array($value) ? $value : [$value];
			if (count($values) > 128)
			{
				return null;
			}
			foreach ($values as $index => $entry)
			{
				if (!is_int($index) || $index < 0 || !is_string($entry) || strlen($entry) > 1024)
				{
					return null;
				}
			}
			$filters[$name] = is_array($value) ? array_values($values) : $value;
		}

		return $filters;
	}

	/**
	 * Check whether the enabled XML action resolves to the same generated edit target.
	 *
	 * @param   DOMElement  $field      The compiled field.
	 * @param   string      $component  The component code.
	 * @param   string      $view       The trusted target.
	 * @param   string      $flag       The XML action switch.
	 * @param   string      $url        The XML URL attribute.
	 * @param   string      $task       The expected controller method.
	 *
	 * @return  bool
	 * @since   6.3.0
	 */
	private function editAction(DOMElement $field, string $component, string $view, string $flag, string $url,
		string $task): bool
	{
		if ($field->getAttribute($flag) !== 'true')
		{
			return false;
		}

		$params = $this->route($field->getAttribute($url), $component);

		$key = $field->getAttribute('sql_title_key') ?: 'id';
		if (($params['layout'] ?? '') !== 'modal' || ($params['tmpl'] ?? 'component') !== 'component'
			|| ($params['titleKey'] ?? $key) !== $key
			|| array_diff(array_keys($params), ['option', 'view', 'task', 'layout', 'tmpl', 'titleKey', $key, 'id']))
		{
			return false;
		}
		foreach (array_unique(['id', $key]) as $name)
		{
			if (isset($params[$name]) && ($task !== 'edit' || $params[$name] !== '{id}'))
			{
				return false;
			}
		}

		return isset($params['task']) ? $params['task'] === $view . '.' . $task : ($params['view'] ?? null) === $view;
	}

	/**
	 * Parse a component-local index.php link from trusted field metadata.
	 *
	 * @param   string  $url        The declared route.
	 * @param   string  $component  The owning component code.
	 *
	 * @return  array
	 * @since   6.3.0
	 */
	private function route(string $url, string $component): array
	{
		$parts = parse_url(html_entity_decode($url, ENT_QUOTES | ENT_XML1, 'UTF-8'));
		if (!is_array($parts) || isset($parts['host']) || isset($parts['scheme'])
			|| !in_array($parts['path'] ?? '', ['index.php', '/index.php', 'administrator/index.php', '/administrator/index.php'], true))
		{
			return [];
		}

		parse_str($parts['query'] ?? '', $query);

		return ($query['option'] ?? '') === 'com_' . $component ? $query : [];
	}
}
