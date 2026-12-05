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

namespace VDM\Joomla\Componentbuilder\Compiler\Architecture\AdminViews;


use VDM\Joomla\Componentbuilder\Compiler\Architecture\View\Placeholders;
use VDM\Joomla\Componentbuilder\Compiler\Builder\ContentMulti;
use VDM\Joomla\Componentbuilder\Compiler\Builder\ContentOne;
use VDM\Joomla\Componentbuilder\Compiler\Config;
use VDM\Joomla\Componentbuilder\Compiler\Field\SiteModalSelect as Fields;
use VDM\Joomla\Componentbuilder\Compiler\Interfaces\Architecture\AdminViews\ViewBodyInterface;
use VDM\Joomla\Componentbuilder\Compiler\Interfaces\Architecture\AdminViews\ListLinkInterface;
use VDM\Joomla\Componentbuilder\Compiler\Utilities\Structure;


/**
 * Package the site modal picker after all source forms and target list hooks exist.
 *
 * @since  6.3.0
 */
final class SiteModalSelect
{
	/**
	 * Target configuration.
	 *
	 * @var    Config
	 * @since  6.3.0
	 */
	protected Config $config;

	/**
	 * Form discovery.
	 *
	 * @var    Fields
	 * @since  6.3.0
	 */
	protected Fields $fields;

	/**
	 * Component placeholders.
	 *
	 * @var    ContentOne
	 * @since  6.3.0
	 */
	protected ContentOne $one;

	/**
	 * Per-view placeholders.
	 *
	 * @var    ContentMulti
	 * @since  6.3.0
	 */
	protected ContentMulti $multi;

	/**
	 * Component structure.
	 *
	 * @var    Structure
	 * @since  6.3.0
	 */
	protected Structure $structure;

	/**
	 * Existing list body renderer.
	 *
	 * @var    ViewBodyInterface
	 * @since  6.3.0
	 */
	protected ViewBodyInterface $body;

	/**
	 * Set the correct view context for existing compiler hooks.
	 *
	 * @var    Placeholders
	 * @since  6.3.0
	 */
	protected Placeholders $placeholders;

	/**
	 * The administrator-only action links generated in list cells.
	 *
	 * @var    ListLinkInterface
	 * @since  6.3.0
	 */
	protected ListLinkInterface $links;

	/**
	 * Constructor.
	 *
	 * @param   Config             $config        The target configuration.
	 * @param   Fields             $fields        The form discovery.
	 * @param   ContentOne         $one           Component placeholders.
	 * @param   ContentMulti       $multi         Per-view placeholders.
	 * @param   Structure          $structure     The file builder.
	 * @param   ViewBodyInterface  $body          The list body renderer.
	 * @param   Placeholders       $placeholders  The view placeholder builder.
	 * @param   ListLinkInterface  $links         The generated admin action links.
	 *
	 * @since   6.3.0
	 */
	public function __construct(Config $config, Fields $fields, ContentOne $one, ContentMulti $multi,
		Structure $structure, ViewBodyInterface $body, Placeholders $placeholders, ListLinkInterface $links)
	{
		$this->config = $config;
		$this->fields = $fields;
		$this->one = $one;
		$this->multi = $multi;
		$this->structure = $structure;
		$this->body = $body;
		$this->placeholders = $placeholders;
		$this->links = $links;
	}

	/**
	 * Resolve and package the pickers reachable from promoted forms.
	 *
	 * @param   array  $views     The component's admin view definitions.
	 * @param   array  $promoted  Site edit views indexed by singular name.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function build(array $views, array $promoted): void
	{
		$this->one->set('SITE_MODAL_SELECT_DISPATCH', '');
		$targets = [];
		$siteBodies = [];
		$idTest = "(int) \$data['id'] > 0";
		$settings = [];
		foreach ($views as $view)
		{
			$item = $view['settings'];
			$single = $item->name_single_code;
			$list = $item->name_list_code;
			$settings[$list] = $item;
			if (isset($promoted[$single]))
			{
				$siteBodies[$single] = (string) $this->multi->get($single . '|SITE_GETFORM_BODY');
				$this->multi->set($single . '|SITE_GETFORM_BODY', str_replace('###SITE_MODAL_PARENT_TEST###',
					$idTest, $siteBodies[$single]));
			}
			foreach (['SITE_MODAL_SELECT_VIEW', 'SITE_MODAL_SELECT_MODEL', 'SITE_MODAL_SELECT_MODEL_INIT',
				'SITE_MODAL_SELECT_VIEW_PREPARE', 'SITE_MODAL_SELECT_COLLECT_OPEN', 'SITE_MODAL_SELECT_COLLECT_CLOSE'] as $key)
			{
				$this->multi->set($list . '|' . $key, '');
			}
			foreach (['SITE_MODAL_SELECT_PERMISSION', 'SITE_MODAL_SELECT_RECORD_PERMISSION', 'SITE_MODAL_SELECT_PREPARE',
				'SITE_MODAL_SELECT_VALIDATE', 'SITE_MODAL_SELECT_SAVED', 'SITE_PICKER_EDIT_TRAIT', 'SITE_PICKER_AFTER_SAVE'] as $key)
			{
				$this->multi->set($single . '|' . $key, '');
			}
			if ($single !== 'null' && $list !== 'null')
			{
				$targets[$list] = $single;
			}
		}

		if (!$promoted || (int) $this->config->joomla_version < 5)
		{
			return;
		}

		$component = $this->config->component_code_name;
		$fields = [];
		foreach ($promoted as $single => $list)
		{
			$xml = (string) $this->multi->get($single . '|FIELDSETS');
			$fields += $this->fields->discover($xml, $component, $single, $targets, $promoted);
		}
		if (!$fields)
		{
			return;
		}

		$fields += $this->filters($fields, $component, $targets, $promoted);
		$namespace = '\\' . $this->one->get('NAMESPACEPREFIX') . '\\Component\\'
			. $this->one->get('ComponentNamespace') . '\\Site\\Helper\\';
		$this->one->set('SITE_MODAL_SELECT_DISPATCH', "\n\tuse " . $namespace . "SiteModalSelectController;\n");
		$this->multi->set('sitemodalselect|SITE_MODAL_SELECT_FIELDS', var_export($fields, true));
		$this->structure->build(['site' => 'sitemodalselect'], 'sitemodalselect');
		$lists = [];
		$editTargets = [];
		$owners = [];
		foreach ($fields as $field)
		{
			$lists[$field['views']] = $field['view'];
			$owners[$field['source']] = true;
			if ($field['siteEdit'] && ($field['allowNew'] || $field['allowEdit']))
			{
				$editTargets[$field['view']] = true;
			}
		}

		foreach ($owners as $single => $enabled)
		{
			// A picker for an unsaved parent may share the request with an existing target item.
			$this->multi->set($single . '|SITE_GETFORM_BODY', str_replace('###SITE_MODAL_PARENT_TEST###',
				"(" . $idTest . " || (\$options['jcb_picker_parent'] ?? false) === true)", $siteBodies[$single]));
			$this->multi->set($single . '|SITE_MODAL_SELECT_PREPARE',
				"\n\t\t" . $namespace . "ModalSelectForm::prepare(\$form, " . var_export($single, true) . ", (int) \$id);");
			$this->multi->set($single . '|SITE_MODAL_SELECT_SAVED',
				"\n\t\t\t" . $namespace . "ModalSelectForm::saved(\$this);");
			$this->multi->set($single . '|SITE_MODAL_SELECT_VALIDATE',
				"\n\t\tif (!" . $namespace . "ModalSelectForm::validate(\$this, \$data, " . var_export($single, true)
				. "))\n\t\t{\n\t\t\treturn false;\n\t\t}\n");
		}
		foreach ($owners + $editTargets as $single => $enabled)
		{
			$this->multi->set($single . '|SITE_MODAL_SELECT_PERMISSION',
				"\n\n\t/** Authorise a new site modal record through the normal controller policy. */"
				. "\n\tpublic function allowModalAction(?array \$record = null, bool \$create = false): bool"
				. "\n\t{\n\t\treturn \$record !== null && \$create && \$this->allowAdd(\$record);\n\t}\n");
			$this->multi->set($single . '|SITE_MODAL_SELECT_RECORD_PERMISSION',
				"\n\n\t/** Authorise a stored modal record through the normal edit policy. */"
				. "\n\tpublic function canEditModalRecord(array \$record): bool"
				. "\n\t{\n\t\treturn \$this->allowEdit(\$record);\n\t}\n");
		}
		if ($editTargets)
		{
			$this->structure->build(['site' => 'sitemodalselect'], 'site_picker_edit_trait');
			foreach ($editTargets as $single => $enabled)
			{
				$this->multi->set($single . '|SITE_PICKER_EDIT_TRAIT', "\n\tuse SiteModalEditTrait;\n");
				$this->multi->set($single . '|SITE_PICKER_AFTER_SAVE', "\n\t\t\$this->recordPickerSave(\$model);");
				$task = '<input type="hidden" name="task" value="' . $single;
				$this->multi->set($single . '|PICKER_EDIT_BODY', str_replace($task . '.edit" />',
					$task . '.jcbModalSubmit" />', (string) $this->multi->get($single . '|EDITBODY')));
				$this->structure->build(['site' => $single], 'site_picker_edit');
			}
		}
		foreach ($lists as $list => $single)
		{
			$this->placeholders->set($settings[$list]);
			$this->buildList($list, $single, $namespace);
		}
		// Restore the same active view that the original admin loop left in scope.
		if ($views)
		{
			$last = end($views);
			$this->placeholders->set($last['settings']);
		}
	}

	/**
	 * Discover the modal filters inherited by each originating relationship.
	 *
	 * @param   array   $roots      The source form fields.
	 * @param   string  $component  The component code.
	 * @param   array   $targets    The resolved admin list map.
	 * @param   array   $promoted   The site edit view map.
	 *
	 * @return  array
	 * @since   6.3.0
	 */
	private function filters(array $roots, string $component, array $targets, array $promoted): array
	{
		$result = [];
		foreach ($roots as $rootKey => $root)
		{
			$queue = [[$rootKey, $root['views'], []]];
			while ($queue)
			{
				[$parentKey, $list, $ancestors] = array_pop($queue);
				$ancestors[$list] = true;
				$xml = (string) $this->multi->get('filter_' . $list . '|FIELDFILTERSETS');
				foreach ($this->fields->discover($xml, $component, $root['source'], $targets, $promoted) as $filter)
				{
					$name = end($filter['path']);
					$id = $parentKey . '.filter.' . $list . '.' . $name;
					$filter['picker'] = $id;
					$filter['fieldActions'] = $root['fieldActions'];
					$filter['filterOnly'] = true;
					$filter['parentPicker'] = $parentKey;
					$filter['filterView'] = $list;
					$filter['filterName'] = $name;
					$filter['allowNew'] = false;
					$filter['allowEdit'] = false;
					$result[$id] = $filter;
					if (!isset($ancestors[$filter['views']]))
					{
						$queue[] = [$id, $filter['views'], $ancestors];
					}
				}
			}
		}

		return $result;
	}

	/**
	 * Bind the same target admin list and its formatted partials to the site picker.
	 *
	 * @param   string  $list       The target admin plural.
	 * @param   string  $single     The target admin singular.
	 * @param   string  $namespace  Generated helper namespace with leading and trailing separator.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	private function buildList(string $list, string $single, string $namespace): void
	{
		$this->multi->set($list . '|SITE_MODAL_SELECT_VIEW', "\n\tuse " . $namespace . "SiteModalSelectView;\n");
		$this->multi->set($list . '|SITE_MODAL_SELECT_MODEL', "\n\tuse " . $namespace . "SiteModalSelectModel;\n");
		$this->multi->set($list . '|SITE_MODAL_SELECT_MODEL_INIT', "\n\t\t\$this->initialiseSiteModalSelect(\$config);");
		$this->multi->set($list . '|SITE_MODAL_SELECT_COLLECT_OPEN',
			"\n\t\tif (\$this->siteModalPicker !== null)\n\t\t{\n\t\t\t\$this->loadSiteModalPage(\$model);\n\t\t}\n\t\telse\n\t\t{");
		$this->multi->set($list . '|SITE_MODAL_SELECT_COLLECT_CLOSE', "\n\t\t}");
		$this->multi->set($list . '|SITE_MODAL_SELECT_VIEW_PREPARE', "\n\t\t\$this->prepareSiteModalSelect();");
		$checkin = $this->multi->get($list . '|CHECKINCALL');
		if ($checkin)
		{
			$this->multi->set($list . '|CHECKINCALL',
				"\n\t\tif (\$this->siteModalScope === null)\n\t\t{" . $checkin . "\n\t\t}");
		}
		$enhanced = (bool) $this->multi->get($list . '|MODAL_PICKER_MEMBERS');
		$this->multi->set($list . '|SITE_MODAL_SELECT_BODY', $this->body->getModal($single, $list, true, $enhanced));
		$rows = (string) $this->multi->get($list . '|LISTBODY');
		$buttons = $this->links->getButtons($list);
		$this->multi->set($list . '|SITE_MODAL_SELECT_ROWS', $buttons === '' ? $rows : str_replace($buttons, '', $rows));
		$this->structure->build(['site' => $list], 'site_modal_select_list');
	}
}
