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

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;

\defined('_JEXEC') or die;

/**
 * Resolve compiled site relationships using the component's own model and ACL.
 */
final class SiteModalSelectHelper
{
	public const FIELDS = ###SITE_MODAL_SELECT_FIELDS###;

	/** @var array<string, BaseDatabaseModel> Promoted models in this request. */
	private static array $models = [];

	/** @var array<string, bool> Parent create/edit decisions shared by fields. */
	private static array $parents = [];

	/** @var array<string, Form> Prepared forms, including the developer's php_getform restrictions. */
	private static array $forms = [];

	/** @var array<string, Form|null> Effective filter forms on authorized parent lists. */
	private static array $filters = [];

	/**
	 * Keep the prepared owner form for field checks in this request.
	 */
	public static function rememberForm(string $source, int $parentId, Form $form): void
	{
		$user = Factory::getApplication()->getIdentity();
		self::$forms[$user->id . ':' . $source . ':' . $parentId] = $form;
	}

	/**
	 * Resolve a field only within this component's compiled picker catalogue.
	 */
	public static function get(string $picker): ?array
	{
		if (!isset(self::FIELDS[$picker]))
		{
			return null;
		}

		return ['picker' => $picker] + self::FIELDS[$picker];
	}

	/**
	 * Check the source form, field and target list before loading any list data.
	 */
	public static function authorise(string $picker, int $parentId): array
	{
		$field = self::get($picker);

		if ($field === null)
		{
			throw new \RuntimeException(Text::_('JERROR_PAGE_NOT_FOUND'), 404);
		}

		$app = Factory::getApplication();
		$user = $app->getIdentity();

		if (!$app->isClient('site') || $parentId < 0
			|| !$user->authorise($field['access'], 'com_###component###')
			|| !self::canUseParent($field['source'], $parentId))
		{
			throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$asset = 'com_###component###' . ($parentId ? '.' . $field['source'] . '.' . $parentId : '');
		foreach ($field['fieldActions'] as $action)
		{
			if (!$user->authorise($action, $asset))
			{
				throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
			}
		}

		$field['pickerParent'] = $parentId;
		if (!empty($field['parentPicker']))
		{
			$parent = self::authorise($field['parentPicker'], $parentId);
			if (!$parent['select'])
			{
				throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
			}

			$context = $user->id . ':' . $parent['picker'] . ':' . $parentId;
			if (!array_key_exists($context, self::$filters))
			{
				$list = self::listModel($parent);
				$form = $list ? $list->getSiteModalFilterForm() : null;
				if ($form instanceof Form)
				{
					ModalSelectForm::prepareFilters($form, $parent, $parentId);
				}
				self::$filters[$context] = $form instanceof Form ? $form : null;
			}
			$form = self::$filters[$context];
		}
		else
		{
			$context = $user->id . ':' . $field['source'] . ':' . $parentId;
			$form = self::$forms[$context] ?? self::siteModel($field['source'])->getForm(
				['id' => $parentId], false, ['control' => 'jform', 'jcb_picker_parent' => true]
			);
		}
		$actions = $form ? ModalSelectForm::actions($form, $picker) : null;
		if ($actions === null)
		{
			throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		foreach (['select', 'clear', 'allowNew', 'allowEdit'] as $action)
		{
			$field[$action] = $field[$action] && $actions[$action];
		}

		return $field;
	}

	/**
	 * Apply asset permissions and viewing levels to an actual model result.
	 */
	public static function visible(array $field, object $row): bool
	{
		$user = Factory::getApplication()->getIdentity();
		$id = (int) ($row->id ?? 0);

		if ($id < 1 || !$user->authorise($field['access'], 'com_###component###'))
		{
			return false;
		}

		if ($field['itemAccess'] && (!$user->authorise($field['itemAccess'], 'com_###component###')
			|| !$user->authorise($field['itemAccess'], 'com_###component###.' . $field['view'] . '.' . $id)))
		{
			return false;
		}

		return !isset($row->access) || $user->authorise('core.options', 'com_###component###')
			|| in_array((int) $row->access, $user->getAuthorisedViewLevels());
	}

	/**
	 * Test editing on the promoted model using its own edit/ownership logic.
	 */
	public static function canEdit(array $field, object $row): bool
	{
		return $field['siteEdit'] && $field['allowEdit'] && self::visible($field, $row)
			&& self::siteModel($field['view'])->canEditModalRecord(get_object_vars($row));
	}

	/**
	 * Test creation with the target site's normal form controller.
	 */
	public static function canCreate(array $field): bool
	{
		return $field['siteEdit'] && $field['allowNew'] && self::canUseParent($field['view'], 0);
	}

	/**
	 * Resolve by the relationship key, or by the canonical ID of a saved item.
	 * The actual administrator model applies the same query and retrieval hooks
	 * used to populate the modal list.
	 */
	public static function find(array $field, string $value, bool $byId = false): ?object
	{
		if ($value === '')
		{
			return null;
		}

		$model = self::listModel($field);
		if ($model === null)
		{
			return null;
		}

		$item = $model->findSiteModalItem($field, $value, $byId);

		return $item && self::visible($field, $item) ? $item : null;
	}

	/**
	 * Load the actual list under the current site identity and owner context.
	 */
	private static function listModel(array $field): ?BaseDatabaseModel
	{
		$app = Factory::getApplication();
		$model = $app->bootComponent('com_###component###')->getMVCFactory()->createModel(
			$field['views'], 'Administrator',
			['jcb_modal_picker' => $field['picker'], 'jcb_modal_parent' => $field['pickerParent'] ?? 0]
		);
		if ($model !== null)
		{
			$model->setCurrentUser($app->getIdentity());
		}

		return $model;
	}

	/**
	 * Authorize the persisted owner of the relationship, or its create form.
	 */
	private static function canUseParent(string $view, int $id): bool
	{
		$app = Factory::getApplication();
		$user = $app->getIdentity();
		$context = $user->id . ':' . $view . ':' . $id;

		if (!array_key_exists($context, self::$parents))
		{
			if ($id === 0)
			{
				$input = method_exists($app, 'getInput') ? $app->getInput() : $app->input;
				$controller = $app->bootComponent('com_###component###')->getMVCFactory()->createController(
					$view, 'Site', ['option' => 'com_###component###'], $app, $input
				);
				self::$parents[$context] = $controller && $controller->allowModalAction([], true);
			}
			else
			{
				$model = self::siteModel($view);
				$table = $model->getTable();
				self::$parents[$context] = $table->load($id)
					&& $model->canEditModalRecord(get_object_vars($table));
			}
		}

		return self::$parents[$context];
	}

	/**
	 * Load the explicitly promoted model with the site identity.
	 */
	private static function siteModel(string $view): BaseDatabaseModel
	{
		$app = Factory::getApplication();
		$user = $app->getIdentity();
		$context = $user->id . ':' . $view;

		if (!isset(self::$models[$context]))
		{
			$model = $app->bootComponent('com_###component###')->getMVCFactory()->createModel(
				$view, 'Site', ['ignore_request' => true]
			);

			if ($model === null)
			{
				throw new \RuntimeException(Text::_('JERROR_PAGE_NOT_FOUND'), 404);
			}

			$model->setCurrentUser($user);
			self::$models[$context] = $model;
		}

		return self::$models[$context];
	}
}
