<?php
/**
 * @package    Joomla.Component.Builder
 *
 * @created    4th September, 2022
 * @author     Llewellyn van der Merwe <https://dev.vdm.io>
 * @git        Joomla Component Builder <https://git.vdm.dev/joomla/Component-Builder>
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace VDM\Joomla\Componentbuilder\Compiler\Field;


use VDM\Joomla\Componentbuilder\Compiler\Utilities\Structure;
use VDM\Joomla\Componentbuilder\Compiler\Builder\ContentMulti;


/**
 * Compiler Field Modal Select
 * 
 * @since 5.1.1
 */
final class ModalSelect
{
	/**
	 * Optional XML properties which configure the generated modal picker.
	 *
	 * @var    string[]
	 * @since  6.3.0
	 */
	public const OPTIONS = ['unique_in_subform', 'modal_filters', 'cascade_filters', 'modal_filter_visibility'];

	/**
	 * Unique attribute slots in this build, resolved after all sibling fields are known.
	 *
	 * @var    int
	 * @since  6.3.0
	 */
	private int $bindingSlot = 0;

	/**
	 * The Structure Class.
	 *
	 * @var   Structure
	 * @since 5.1.1
	 */
	protected Structure $structure;

	/**
	 * The ContentMulti Class.
	 *
	 * @var   ContentMulti
	 * @since 5.1.1
	 */
	protected ContentMulti $contentmulti;

	/**
	 * The switch to ensure the fix is just added once
	 *
	 * @var    bool
	 * @since 5.1.1
	 */
	protected bool $addedFix = false;

	/**
	 * Constructor.
	 *
	 * @param Structure      $structure      The Structure Class.
	 * @param ContentMulti   $contentmulti   The ContentMulti Class.
	 *
	 * @since 5.1.1
	 */
	public function __construct(Structure $structure, ContentMulti $contentmulti)
	{
		$this->structure = $structure;
		$this->contentmulti = $contentmulti;
	}

	/**
	 * Compile the author-facing properties before extracting the native field metadata.
	 *
	 * @param   array  $attributes   Field XML attributes.
	 * @param   bool   $repeatable   Whether the field is inside a repeatable row.
	 *
	 * @return  array  The regular ModalSelect relationship metadata.
	 * @throws  \InvalidArgumentException  When an authored option is invalid.
	 * @since   6.3.0
	 */
	public function prepare(array &$attributes, bool $repeatable): array
	{
		$options = array_intersect_key($attributes, array_flip(self::OPTIONS));
		if ($options === [])
		{
			return $this->extract($attributes);
		}

		$attributes = array_diff_key($attributes, $options);
		$field = (string) ($attributes['name'] ?? 'ModalSelect');
		$unique = strtolower(trim((string) ($options['unique_in_subform'] ?? 'false')));
		if (!in_array($unique, ['', 'false', '0', 'true', '1'], true))
		{
			throw new \InvalidArgumentException("ModalSelect {$field}: unique_in_subform expects true or false.");
		}

		$visibility = trim((string) ($options['modal_filter_visibility'] ?? 'show'));
		if (!in_array($visibility, ['', 'show', 'hide_preset', 'hide_all'], true))
		{
			throw new \InvalidArgumentException("ModalSelect {$field}: invalid modal_filter_visibility '{$visibility}'.");
		}

		$browser = [];
		if ($repeatable && in_array($unique, ['true', '1'], true))
		{
			$browser['data-jcb-unique-in-subform'] = 'true';
		}
		if ($visibility === 'hide_preset' || $visibility === 'hide_all')
		{
			$browser['data-jcb-modal-filter-visibility'] = $visibility;
		}

		$targets = [];
		foreach (['modal_filters', 'cascade_filters'] as $option)
		{
			$value = trim((string) ($options[$option] ?? ''));
			if ($value === '')
			{
				continue;
			}

			$bindings = [];
			foreach (explode(',', $value) as $binding)
			{
				if (!preg_match('/^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(row|parent|form)\.([A-Za-z_][A-Za-z0-9_]*)\s*$/D', $binding, $match))
				{
					throw new \InvalidArgumentException("ModalSelect {$field}: invalid {$option} binding '{$binding}'.");
				}
				[, $target, $scope, $source] = $match;
				if (isset($targets[$target]))
				{
					throw new \InvalidArgumentException("ModalSelect {$field}: target filter '{$target}' is mapped more than once.");
				}
				$targets[$target] = true;
				if ($repeatable || $scope === 'form')
				{
					$bindings[] = "{$target}={$scope}.{$source}";
				}
			}
			if ($bindings !== [])
			{
				$browser['data-jcb-' . str_replace('_', '-', $option)] = implode(',', $bindings);
			}
		}
		if ($browser !== [])
		{
			// titleKey is the key returned by the picker. sql_title_key looks up its title.
			$url = str_replace('###component###', 'component', (string) ($attributes['urlSelect'] ?? ''));
			parse_str((string) parse_url(html_entity_decode($url, ENT_QUOTES | ENT_XML1), PHP_URL_QUERY), $query);
			$key = $query['titleKey'] ?? 'id';
			if (!is_string($key) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $key))
			{
				throw new \InvalidArgumentException("ModalSelect {$field}: invalid selector return key.");
			}

			$attributes += $browser;
			$attributes['data-jcb-field'] = $field;
			$attributes['data-jcb-key'] = $key;
			if (preg_match('/=(row|parent)\./', ($browser['data-jcb-modal-filters'] ?? '') . ($browser['data-jcb-cascade-filters'] ?? '')))
			{
				$attributes['data-jcb-source-levels'] = 'slot-' . ++$this->bindingSlot;
			}
		}

		return $this->extract($attributes);
	}

	/**
	 * Extracts component and view details from field attributes for a Modal Select field.
	 *
	 * @param array  $fieldAttributes The field attributes containing URLs and SQL table details.
	 *
	 * @return array An associative array with extracted component, view, views, table, id, and text.
	 * @since  5.1.2
	 */
	public function extract(array $fieldAttributes): array
	{
		$component = null;
		$views = null;
		$view = null;

		// Extract parameters from the given URL
		$extractParams = function ($url) {
			if (empty($url)) {
				return ['option' => null, 'view' => null];
			}
			$query = parse_url($url, PHP_URL_QUERY);
			parse_str($query, $params);
			return [
				'option' => $params['option'] ?? $params['amp;option'] ?? null,
				'view' => $params['view'] ?? $params['amp;view'] ?? null,
			];
		};

		// Process URL attributes
		foreach (['urlSelect', 'urlEdit', 'urlNew'] as $urlKey)
		{
			$params = $extractParams($fieldAttributes[$urlKey] ?? '');
			$component ??= $params['option'];
			if ($urlKey === 'urlSelect')
			{
				$views ??= $params['view'];
			}
			else
			{
				$view ??= $params['view'];
			}
		}

		// Determine the target table and extract the view name
		$field_target_table = $fieldAttributes['sql_title_table'] ?? '';
		if (!$view && !empty($field_target_table))
		{
			$clean_table = str_replace('__', '', $field_target_table);
			$view = substr($clean_table, strpos($clean_table, '_') + 1);
		}

		$sql_title_key = $fieldAttributes['sql_title_key'] ?? 'id';
		$sql_title_column = $fieldAttributes['sql_title_column'] ?? 'id';

		// if one field is not id, we add an override to the ModalSelectField as a FIX
		if (!$this->addedFix && $sql_title_key !== 'id')
		{
			$this->structure->build(
				['admin' => 'fieldmodalselect_override'],
				'fieldmodalselect_override'
			);
			$this->structure->build(
				['site' => 'fieldmodalselect_override'],
				'fieldmodalselect_override'
			);
			// to make sure the file is updated TODO
			$this->contentmulti->set('fieldmodalselect_override|BLABLA', 'blabla');

			$this->addedFix = true;
		}

		// make sure we have the target view code name
		$view ??= 'error';

		// add the Title Key for the Modal
		$this->contentmulti->set($view . '|SQL_TITLE_KEY', $sql_title_key);

		// add the Title Column for the Modal
		$this->contentmulti->set($view . '|SQL_TITLE_COLUMN', $sql_title_column);

		return [
			'modal_select' => true,
			'urlSelect' => $fieldAttributes['urlSelect'] ?? '',
			'hint' => $fieldAttributes['hint'] ?? '',
			'titleSelect' => $fieldAttributes['titleSelect'] ?? '',
			'iconSelect' => $fieldAttributes['iconSelect'] ?? '',
			'table' => $field_target_table,
			'id' => $sql_title_key,
			'text' => $sql_title_column,
			'component' => $component ?? 'error',
			'view' => $view,
			'views' => $views ?? 'error',
			'button' => false,
			'extends' => ''
		];
	}
}
