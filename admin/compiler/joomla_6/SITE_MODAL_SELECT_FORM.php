<?php
/**
 * @package    Joomla.Component.Builder
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JCB_TEMPLATE') or die;
?>
###BOM###
namespace ###NAMESPACEPREFIX###\Component\###ComponentNamespace###\Site\Helper;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\AdminModel;

// No direct access to this file
\defined('_JEXEC') or die;

/**
 * Bind compiled site pickers to the owning form and validate submitted relationships.
 */
final class ModalSelectForm
{
	/** @var array<int, array<string, bool>> Receipts accepted by an active model save. */
	private static array $accepted = [];

	/**
	 * Adapt inline XML before Joomla instantiates each field or subform row.
	 */
	public static function prepare(Form $form, string $source, int $parentId): void
	{
		foreach ($form->getXml()->xpath('.//field') ?: [] as $field)
		{
			if (strcasecmp((string) $field['type'], 'ModalSelect') !== 0)
			{
				continue;
			}

			$path = [];
			foreach ($field->xpath('ancestor-or-self::*[self::field or self::fields[@name]]') as $part)
			{
				$path[] = (string) $part['name'];
			}

			$picker = $source . '.' . implode('.', $path);
			if (!isset(SiteModalSelectHelper::FIELDS[$picker]) || !empty(SiteModalSelectHelper::FIELDS[$picker]['filterOnly']))
			{
				continue;
			}

			self::mark($field, $picker, $parentId);
		}
		SiteModalSelectHelper::rememberForm($source, $parentId, $form);
	}

	/**
	 * Adapt the actual list model's filter form without exposing a second public list.
	 */
	public static function prepareFilters(Form $form, array $definition, int $parentId): void
	{
		$owner = $definition['picker'];
		foreach ($form->getXml()->xpath('.//field[@type]') ?: [] as $field)
		{
			if (strcasecmp((string) $field['type'], 'ModalSelect') !== 0)
			{
				continue;
			}

			$name = (string) $field['name'];
			$picker = $owner . '.filter.' . $definition['views'] . '.' . $name;
			if ($field->xpath('ancestor::fields[@name="filter"]') && !empty(SiteModalSelectHelper::FIELDS[$picker]['filterOnly']))
			{
				self::mark($field, $picker, $parentId);
				$field['new'] = 'false';
				$field['edit'] = 'false';
				continue;
			}

			// A local filter injected at runtime has no compiled target or corresponding ACL policy.
			$url = html_entity_decode((string) $field['urlSelect'], ENT_QUOTES, 'UTF-8');
			parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
			if (($query['option'] ?? '') === 'com_###component###' && ($query['layout'] ?? '') === 'modal')
			{
				$field['readonly'] = 'true';
				$field['sql_title_table'] = '';
			}
		}
	}

	/**
	 * Select the native site layout before Joomla instantiates each row.
	 */
	private static function mark(\SimpleXMLElement $field, string $picker, int $parentId): void
	{
		$definition = SiteModalSelectHelper::FIELDS[$picker];
		$query = 'index.php?option=com_###component###&tmpl=component&layout=modal&picker='
			. rawurlencode($picker) . '&pickerParent=' . $parentId . '&task=';
		// Context-aware pickers also use this URL for their token-checked, same-site modalcontext.store POST.
		// Both transports identify the target by the compiled list name and relationship key.
		$params = ['view' => $definition['views'], 'titleKey' => $definition['key'], 'filter' => $definition['fixedFilters'] ?? []];
		$field['urlSelect'] = (string) $field['urlSelect'] !== ''
			? $query . 'display.jcbModalSelect&' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '';

		// A promoted edit form may reference a target which is only a site picker.
		foreach (['new' => ['allowNew', 'urlNew', 'jcbModalNew'], 'edit' => ['allowEdit', 'urlEdit', 'jcbModalEdit']] as $flag => $action)
		{
			[$grant, $url, $task] = $action;
			if (!empty($definition['siteEdit']) && !empty($definition[$grant]) && (string) $field[$flag] === 'true'
				&& (string) $field[$url] !== '' && empty($definition['filterOnly']))
			{
				$field[$url] = $query . $definition['view'] . '.' . $task;
			}
			else
			{
				$field[$flag] = 'false';
				$field[$url] = '';
			}
		}

		$field['layout'] = 'jcb.modal-select';
		$field['data-jcb-picker'] = $picker;
		$field['data-jcb-picker-parent'] = (string) $parentId;
		$field['data-key-name'] = SiteModalSelectHelper::FIELDS[$picker]['key'];
		// The site layout obtains the visible title from the same policy as the picker.
		$field['sql_title_table'] = '';
		$field['urlCheckin'] = '';
	}

	/**
	 * Read the effective field restrictions after Joomla and the source model have prepared the form.
	 */
	public static function actions(Form $form, string $picker): ?array
	{
		foreach ($form->getXml()->xpath('.//field[@data-jcb-picker]') ?: [] as $field)
		{
			if ((string) $field['data-jcb-picker'] !== $picker)
			{
				continue;
			}

			foreach ($field->xpath('ancestor-or-self::*[self::field or self::fields or self::fieldset]') as $part)
			{
				foreach (['readonly', 'disabled', 'hidden'] as $flag)
				{
					if (in_array(strtolower((string) $part[$flag]), ['true', '1', $flag], true))
					{
						return null;
					}
				}
				if (strtolower((string) $part['type']) === 'hidden' || strtolower((string) $part['filter']) === 'unset')
				{
					return null;
				}
			}

			return [
				'select' => (string) $field['select'] !== 'false' && (string) $field['urlSelect'] !== '',
				'clear' => (string) $field['clear'] !== 'false',
				'allowNew' => (string) $field['new'] === 'true' && (string) $field['urlNew'] !== '',
				'allowEdit' => (string) $field['edit'] === 'true' && (string) $field['urlEdit'] !== '',
			];
		}

		return null;
	}

	/**
	 * Retain proof that a New-only picker created this particular relationship candidate.
	 */
	public static function rememberCreated(string $picker, int $parentId, string $value): void
	{
		Factory::getApplication()->getSession()->set(self::receiptKey($picker, $parentId, $value), true);
	}

	private static function receiptKey(string $picker, int $parentId, string $value): string
	{
		$userId = Factory::getApplication()->getIdentity()->id;

		return 'com_###component###.modal.created.' . hash('sha256', serialize([$userId, $picker, $parentId, $value]));
	}

	/**
	 * Compare with the persisted owner, allowing unrelated edits to retain inaccessible values.
	 */
	public static function validate(AdminModel $model, array &$data, string $source): bool
	{
		$instance = spl_object_id($model);
		unset(self::$accepted[$instance]);
		$accepted = [];
		$parentId = (int) ($data['id'] ?? 0);
		$stored = $parentId ? $model->getItem($parentId) : null;
		if ($parentId && (!$stored || (int) ($stored->id ?? 0) !== $parentId))
		{
			$model->setError(Text::_('JLIB_APPLICATION_ERROR_RECORD'));

			return false;
		}

		foreach (SiteModalSelectHelper::FIELDS as $picker => $definition)
		{
			if ($definition['source'] !== $source || !empty($definition['filterOnly']))
			{
				continue;
			}

			$name = $definition['path'][0];
			$previous = $stored->{$name} ?? null;
			if (!array_key_exists($name, $data))
			{
				// Generated model save transforms can replace an omitted subform with an empty string.
				if ($previous !== null)
				{
					$data[$name] = $previous;
				}
				continue;
			}

			$check = static function (string $value, bool $clear) use ($picker, $parentId, &$accepted): bool
			{
				try
				{
					$field = SiteModalSelectHelper::authorise($picker, $parentId);
					if ($clear)
					{
						return $field['clear'];
					}
					if (!$field['select'])
					{
						$receipt = self::receiptKey($picker, $parentId, $value);
						if (!$field['allowNew'] || !SiteModalSelectHelper::canCreate($field)
							|| !Factory::getApplication()->getSession()->get($receipt))
						{
							return false;
						}
						$accepted[$receipt] = true;
					}

					return SiteModalSelectHelper::find($field, $value) !== null;
				}
				catch (\RuntimeException $exception)
				{
					return false;
				}
			};

			if (!self::checkValue($data[$name], $previous, $definition, 0, $check))
			{
				$model->setError(Text::_('JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN'));

				return false;
			}
		}

		if ($accepted)
		{
			self::$accepted[$instance] = $accepted;
		}

		return true;
	}

	/**
	 * Consume the validated New-only receipts only after the owning record is saved.
	 */
	public static function saved(AdminModel $model): void
	{
		$instance = spl_object_id($model);
		if (!isset(self::$accepted[$instance]))
		{
			return;
		}

		$session = Factory::getApplication()->getSession();
		foreach (array_keys(self::$accepted[$instance]) as $receipt)
		{
			$session->remove($receipt);
		}
		unset(self::$accepted[$instance]);
	}

	/**
	 * Validate each relationship in its original form row, retaining an omitted leaf in a surviving row.
	 */
	private static function checkValue(&$value, $old, array $field, int $depth, callable $check, bool $removed = false, bool $sameRow = true): bool
	{
		if (!isset($field['path'][$depth + 1]))
		{
			if ((!is_scalar($value) && $value !== null) || (!is_scalar($old) && $old !== null))
			{
				return false;
			}
			$valueKey = (string) $value;
			$oldKey = (string) $old;
			$empty = $valueKey === '' || ($field['key'] === 'id' && $valueKey === '0');

			return ($sameRow && $valueKey === $oldKey) || ($empty && ($oldKey === '' || ($field['key'] === 'id' && $oldKey === '0')))
				|| $check($valueKey, $empty);
		}

		$old = self::rows($old);
		$rows = self::rows($value);
		if ($rows === null || $old === null)
		{
			return false;
		}
		$name = $field['path'][$depth + 1];
		if (empty($field['multiple'][$depth]))
		{
			if (!array_key_exists($name, $rows) && array_key_exists($name, $old))
			{
				$rows[$name] = $removed ? null : $old[$name];
			}
			$ok = !array_key_exists($name, $rows)
				|| self::checkValue($rows[$name], $old[$name] ?? null, $field, $depth + 1, $check, $removed, $sameRow);
			$value = $rows;

			return $ok;
		}

		// Joomla renders stored repeatable rows in order as fieldname0, fieldname1, etc.
		$rowName = $field['rowNames'][$depth] ?? $field['path'][$depth];
		$original = [];
		foreach (array_values($old) as $index => $row)
		{
			$original[$rowName . $index] = (array) $row;
		}

		foreach ($rows as $index => &$row)
		{
			if (!is_array($row) && !is_object($row))
			{
				return false;
			}
			$row = (array) $row;
			$rowKey = is_int($index) ? $rowName . $index : $index;
			$oldRow = $original[$rowKey] ?? [];
			unset($original[$rowKey]);

			if (!array_key_exists($name, $row) && array_key_exists($name, $oldRow))
			{
				$row[$name] = $oldRow[$name];
			}
			// Joomla's row index is supplied by the browser. Only an unchanged row may
			// keep a reference that the editor would no longer be allowed to assign.
			$unchangedRow = $sameRow && self::comparable($row) === self::comparable($oldRow);
			if (array_key_exists($name, $row)
				&& !self::checkValue($row[$name], $oldRow[$name] ?? null, $field, $depth + 1, $check, false, $unchangedRow))
			{
				return false;
			}
		}
		unset($row);

		// Removing a row clears every relationship it held, including those in nested subforms.
		foreach ($original as $oldRow)
		{
			$empty = null;
			if (isset($oldRow[$name]) && !self::checkValue($empty, $oldRow[$name], $field, $depth + 1, $check, true))
			{
				return false;
			}
		}
		$value = $rows;

		return true;
	}

	/**
	 * Database scalar types, form strings and associative insertion order may differ after a round trip.
	 */
	private static function comparable($value)
	{
		if (is_object($value))
		{
			$value = $value instanceof \Joomla\Registry\Registry ? $value->toArray() : (array) $value;
		}
		if (!is_array($value))
		{
			return (string) $value;
		}

		ksort($value);
		return array_map([self::class, 'comparable'], $value);
	}

	/**
	 * A generated JCB subform may be returned by the model as JSON, a Registry or an array.
	 */
	private static function rows($value): ?array
	{
		if ($value === null || $value === '')
		{
			return [];
		}
		if (is_string($value))
		{
			$value = json_decode($value, true);
		}
		if ($value instanceof \Joomla\Registry\Registry)
		{
			return $value->toArray();
		}

		return is_array($value) || is_object($value) ? (array) $value : null;
	}
}
