<?php
/**
 * @package    Joomla.Component.Builder
 *
 * @created    5th December 2026
 * @author     Llewellyn van der Merwe <https://dev.vdm.io>
 * @git        Joomla Component Builder <https://git.vdm.dev/joomla/Component-Builder>
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace VDM\Joomla\Componentbuilder\Compiler\Builder;


use DOMDocument;
use DOMElement;
use InvalidArgumentException;
use VDM\Joomla\Abstraction\Registry;
use VDM\Joomla\Interfaces\Registryinterface;


/**
 * Compiled edit forms using enhanced pickers and the local list targets they address.
 *
 * @since  6.3.0
 */
final class ModalSelect extends Registry implements Registryinterface
{
	/**
	 * Resolve declared dependencies against the finished form from either fieldset emitter.
	 *
	 * @param   string  $owner      Edit view code name.
	 * @param   string  $fieldset   Generated fieldsets, including nested subform definitions.
	 * @param   string  $component  Component code name without the com_ prefix.
	 *
	 * @return  string  The fieldsets with exact source locations for the pickers.
	 * @throws  InvalidArgumentException  When the form or a mapped dependency is invalid.
	 * @since   6.3.0
	 */
	public function validateForm(string $owner, string $fieldset, string $component): string
	{
		if (!str_contains($fieldset, 'data-jcb-field='))
		{
			return $fieldset;
		}

		$document = new DOMDocument();
		if (!$document->loadXML('<form>' . $fieldset . '</form>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING))
		{
			throw new InvalidArgumentException("ModalSelect: invalid generated XML in form '{$owner}'.");
		}

		$fields = [];
		$pickers = [];
		foreach ($document->getElementsByTagName('field') as $field)
		{
			$scopes = $this->rowScopes($field);
			$name = $field->getAttribute('name');

			$fields[$scopes['local']][$name][] = $field;
			if ($field->hasAttribute('data-jcb-field') && strcasecmp($field->getAttribute('type'), 'ModalSelect') === 0)
			{
				$pickers[] = [$field, $scopes];
			}
		}

		$dependencies = [];
		$targets = [];
		$sourceLevels = [];
		foreach ($pickers as [$picker, $scopes])
		{
			$target = $this->localTarget($picker, $component);
			$slot = $picker->getAttribute('data-jcb-source-levels');
			if ($target !== null)
			{
				$key = $picker->getAttribute('data-jcb-key');
				$targets[$target]['keys'][$key] = $key;
			}

			foreach (['data-jcb-modal-filters', 'data-jcb-cascade-filters'] as $attribute)
			{
				$bindings = $picker->getAttribute($attribute);
				if ($bindings === '')
				{
					continue;
				}

				foreach (explode(',', $bindings) as $binding)
				{
					[$filter, $source] = explode('=', $binding, 2);
					[$scope, $name] = explode('.', $source, 2);
					$matches = [];
					foreach ($scopes[$scope] as $level => $context)
					{
						if (isset($fields[$context][$name]))
						{
							$matches = $fields[$context][$name];
							if ($slot !== '' && $level > 0)
							{
								$sourceLevels[$slot][] = "{$filter}:{$level}";
							}
							break;
						}
					}
					if (count($matches) !== 1)
					{
						$field = $picker->getAttribute('name');
						throw new InvalidArgumentException("ModalSelect {$owner}.{$field}: expected one source for '{$source}', found " . count($matches) . '.');
					}
					if ($attribute === 'data-jcb-cascade-filters')
					{
						$dependencies[$picker->getNodePath()][] = $matches[0]->getNodePath();
					}
					if ($target !== null)
					{
						$targets[$target]['filters'][$filter] = $filter;
						if (in_array($matches[0]->getAttribute('multiple'), ['true', '1', 'multiple'], true)
							|| strcasecmp($matches[0]->getAttribute('type'), 'checkboxes') === 0)
						{
							$targets[$target]['multiple'][$filter] = $filter;
						}
					}
				}
			}
		}

		$complete = [];
		$visiting = [];
		foreach (array_keys($dependencies) as $path)
		{
			$this->checkCycle($owner, $path, $dependencies, $visiting, $complete);
		}

		// Commit only after all bindings validate. More than one form can address a list.
		if ($pickers !== [])
		{
			$this->set('forms.' . $owner, true);
		}
		foreach ($targets as $list => $buckets)
		{
			foreach ($buckets as $bucket => $values)
			{
				$path = "targets.{$list}.{$bucket}";
				$this->set($path, $this->get($path, []) + $values);
			}
		}

		// Only touch the reserved slots. Preserve both emitters' original formatting and escaping.
		return preg_replace_callback('/(\s+)data-jcb-source-levels="(slot-[0-9]+)"/',
			static function (array $match) use ($sourceLevels): string
			{
				return isset($sourceLevels[$match[2]])
					? $match[1] . 'data-jcb-source-levels="' . implode(',', $sourceLevels[$match[2]]) . '"'
					: '';
			}, $fieldset);
	}

	/**
	 * Group names contribute to the submitted control name; fieldset names do not.
	 * Resolve row sources from the nearest named group up to the owning row or form.
	 *
	 * @param   DOMElement  $field  The compiled Joomla field.
	 *
	 * @return  array  Exact field namespace and permitted source namespaces for each scope.
	 * @since   6.3.0
	 */
	private function rowScopes(DOMElement $field): array
	{
		$scopes = ['local' => 'form', 'row' => [], 'parent' => [], 'form' => ['form']];
		$groups = [];
		foreach ($this->enclosingGroups($field) as $node)
		{
			$path = $node->getNodePath();
			if ($scopes['local'] === 'form')
			{
				$scopes['local'] = $path;
			}
			$groups[] = $path;
			if ($node->tagName !== 'field' || !in_array($node->getAttribute('multiple'), ['true', '1', 'multiple'], true))
			{
				continue;
			}

			if ($scopes['row'] !== [])
			{
				$scopes['parent'] = $groups;
				break;
			}
			$scopes['row'] = $groups;
			$groups = [];
		}

		if ($scopes['row'] === [])
		{
			$scopes['row'] = [...$groups, 'form'];
		}

		return $scopes;
	}

	/**
	 * Yield enclosing groups which contribute names to Joomla's form control path.
	 *
	 * @param   DOMElement  $field  The compiled Joomla field.
	 *
	 * @return  iterable<DOMElement>  Named form groups or subform fields, nearest first.
	 * @since   6.3.0
	 */
	private function enclosingGroups(DOMElement $field): iterable
	{
		for ($node = $field->parentNode; $node instanceof DOMElement; $node = $node->parentNode)
		{
			if (($node->tagName === 'fields' && $node->getAttribute('name') !== '')
				|| ($node->tagName === 'field' && strcasecmp($node->getAttribute('type'), 'subform') === 0))
			{
				yield $node;
			}
		}
	}

	/**
	 * Identify the generated local list, allowing deferred component placeholders.
	 *
	 * @param   DOMElement  $field      The compiled picker.
	 * @param   string      $component  Component code name.
	 *
	 * @return  string|null  Local list name or null for another component.
	 * @since   6.3.0
	 */
	private function localTarget(DOMElement $field, string $component): ?string
	{
		$url = str_replace(['###component###', '[[[component]]]'], $component, $field->getAttribute('urlSelect'));
		parse_str((string) parse_url(html_entity_decode($url, ENT_QUOTES | ENT_XML1), PHP_URL_QUERY), $query);
		$view = $query['view'] ?? null;
		if (($query['option'] ?? null) === 'com_' . $component && is_string($view) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $view))
		{
			return $view;
		}

		return null;
	}

	/**
	 * Reject cycles in required bindings; ordinary filter presets do not clear values.
	 *
	 * @param   string  $owner         Edit form being validated.
	 * @param   string  $path          Current field path.
	 * @param   array   $dependencies  Edges from a picker to its prerequisites.
	 * @param   array   $visiting      Fields on the current traversal.
	 * @param   array   $complete      Previously verified fields.
	 *
	 * @return  void
	 * @throws  InvalidArgumentException  When a required binding has a dependency cycle.
	 * @since   6.3.0
	 */
	private function checkCycle(string $owner, string $path, array &$dependencies, array &$visiting, array &$complete): void
	{
		if (isset($complete[$path]))
		{
			return;
		}
		if (isset($visiting[$path]))
		{
			throw new InvalidArgumentException("ModalSelect: circular cascade in form '{$owner}' at {$path}.");
		}

		$visiting[$path] = true;
		foreach ($dependencies[$path] ?? [] as $source)
		{
			$this->checkCycle($owner, $source, $dependencies, $visiting, $complete);
		}
		unset($visiting[$path]);
		$complete[$path] = true;
	}
}
