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

use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

\defined('_JEXEC') or die;

/**
 * Renders the administrator list in its generated, isolated site picker layout.
 *
 * @since  6.3.0
 */
trait SiteModalSelectView
{
	/** @var  ?string  Compiler-owned descriptor ID. */
	private ?string $siteModalPicker = null;

	/** @var  array  Descriptor authorised by the site controller. */
	private array $siteModalField = [];

	/** @var  array  Navigation state validated by an enhanced modal list model. */
	private array $siteModalNavigation = [];

	/** @var  int  Source record, or zero for a new form. */
	private int $siteModalParent = 0;

	/** @var  int  Current offset in visible results. */
	protected int $siteModalStart = 0;

	/** @var  int  Current page size. */
	protected int $siteModalLimit = 20;

	/** @var  string  Session-issued cursor for returning to the preceding page. */
	protected string $siteModalPrevious = '';

	/** @var  ?string  Session-issued cursor for the next visible row. */
	protected ?string $siteModalNext = null;

	/**
	 * Bind a checked route to this fresh view instance.
	 *
	 * @param   string  $picker  Compiler-owned descriptor ID.
	 * @param   int     $parent  Source record.
	 * @param   array   $field   Authorised descriptor.
	 * @return  void
	 * @since   6.3.0
	 */
	public function setSiteModalPicker(string $picker, int $parent, array $field): void
	{
		$this->siteModalPicker = $picker;
		$this->siteModalParent = $parent;
		$this->siteModalField = $field;
		$this->modalTitleKey = $field['key'];
		$this->setLayout('modal');
	}

	/**
	 * Load the actual list in bounded batches and expose only visible results.
	 *
	 * @param   object  $model  The target administrator list model.
	 * @return  void
	 * @since   6.3.0
	 */
	private function loadSiteModalPage(object $model): void
	{
		$app = \Joomla\CMS\Factory::getApplication();
		$this->state = $model->getSiteModalState();
		$this->siteModalLimit = min(100, max(1, (int) ($this->state->get('list.limit') ?: $app->get('list_limit', 20))));
		$cursor = $app->getInput()->getCmd('pickerPage', '');
		$state = $this->state->toArray();
		unset($state['list.start'], $state['list']['start'], $state['task']);
		ksort($state);
		$opening = method_exists($model, 'getModalContext') ? $model->getModalContext() : null;
		if ($opening !== null)
		{
			// Carry the validated request or its short session handle through search and pagination.
			$this->siteModalNavigation = array_intersect_key($model->getModalNavigation(), array_flip([
				'jcb_modal', 'jcb_modal_opening', 'jcb_modal_continue'
			]));
			$this->siteModalNavigation += [
				'view' => $this->siteModalField['views'], 'layout' => 'modal', 'titleKey' => $this->siteModalField['key']
			];
			$opening = array_intersect_key($opening, array_flip([
				'opening', 'key', 'presets', 'cascade', 'exclude', 'visibility'
			]));
		}
		$scope = hash('sha256', json_encode([
			$this->siteModalPicker, $this->siteModalParent, $app->getIdentity()->id,
			$app->getLanguage()->getTag(), $this->siteModalLimit, $state, $opening
		], JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR));
		$sessionKey = 'com_###component###.modalSelect.pages';
		$pages = $app->getUserState($sessionKey, []);
		$page = $cursor === '' ? null : ($pages[$cursor] ?? null);
		if ($cursor !== '' && (!$page || $page['scope'] !== $scope))
		{
			throw new \RuntimeException(\Joomla\CMS\Language\Text::_('JERROR_PAGE_NOT_FOUND'), 404);
		}

		[$offset, $skip] = $page['position'] ?? [0, 0];
		$this->siteModalStart = $page['start'] ?? 0;
		$this->siteModalPrevious = $page['previous'] ?? '';
		[$this->items, $next] = $model->getSiteModalPage($this->siteModalField, $offset, $skip, $this->siteModalLimit);
		if ($next !== null)
		{
			// The browser never supplies a database offset. Reuse a repeated navigation link.
			$key = hash_hmac('sha256', $scope . ':' . implode(':', $next) . ':' . $cursor, Session::getFormToken());
			$pages[$key] = [
				'scope' => $scope, 'start' => $this->siteModalStart + count($this->items),
				'position' => $next, 'previous' => $cursor
			];
			$app->setUserState($sessionKey, array_slice($pages, -128, null, true));
			$this->siteModalNext = $key;
		}
		$this->isEmptyState = false;
		// Search tools use the limit selector. Navigation is rendered by the picker footer.
		$this->pagination = new Pagination(
			$this->siteModalStart + count($this->items) + (int) ($this->siteModalNext !== null),
			$this->siteModalStart, $this->siteModalLimit
		);
	}

	/**
	 * Keep native sorting, filters and page links in the original site session.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	private function prepareSiteModalSelect(): void
	{
		if ($this->siteModalPicker === null)
		{
			return;
		}

		$this->setLayout('modal');
		$this->saveOrder = false;
		if (isset($this->filterForm) && $this->filterForm instanceof \Joomla\CMS\Form\Form)
		{
			$this->getModel()->pinSiteModalFilterForm($this->filterForm);
			ModalSelectForm::prepareFilters($this->filterForm, $this->siteModalField, $this->siteModalParent);
		}
		foreach ($this->siteModalParameters() as $name => $value)
		{
			$this->pagination->setAdditionalUrlParam($name, $value);
		}
	}

	/**
	 * Use only the compiler-owned directory for the modal and all nested partials.
	 *
	 * @param   ?string  $tpl  Optional partial name.
	 * @return  string
	 * @since   6.3.0
	 */
	public function loadTemplate($tpl = null)
	{
		if ($this->siteModalPicker !== null)
		{
			$this->setLayout('modal');
			$this->_path['template'] = [
				JPATH_SITE . '/components/com_###component###/tmpl/_modal_select_lists/' . $this->siteModalField['views']
			];
		}

		return parent::loadTemplate($tpl);
	}

	/**
	 * Route arguments shared by the form and all pagination controls.
	 *
	 * @return  array
	 * @since   6.3.0
	 */
	private function siteModalParameters(): array
	{
		$params = [
			'option' => 'com_###component###',
			'task' => 'display.jcbModalSelect',
			'picker' => $this->siteModalPicker,
			'pickerParent' => $this->siteModalParent,
			'tmpl' => 'component',
			Session::getFormToken() => 1
		];
		$input = \Joomla\CMS\Factory::getApplication()->getInput();
		if ($itemId = $input->getUint('Itemid'))
		{
			$params['Itemid'] = $itemId;
		}
		if ($language = $input->getCmd('lang'))
		{
			$params['lang'] = $language;
		}

		return $params + $this->siteModalNavigation;
	}

	/**
	 * Return the escaped form or navigation URL.
	 *
	 * @param   string  $cursor  Session-issued page cursor, or empty for the first page.
	 * @return  string
	 * @since   6.3.0
	 */
	protected function siteModalUrl(string $cursor = ''): string
	{
		$params = $this->siteModalParameters();
		if ($cursor !== '')
		{
			$params['pickerPage'] = $cursor;
		}

		return Route::_('index.php?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
	}

	/**
	 * Native modal selection payloads indexed by the actual configured return key.
	 *
	 * @return  array
	 * @since   6.3.0
	 */
	protected function siteModalRows(): array
	{
		$rows = [];
		$key = $this->siteModalField['key'];
		$title = $this->siteModalField['title'];

		foreach ($this->items as $row)
		{
			if (!isset($row->$key, $row->$title))
			{
				continue;
			}

			$rows[(string) $row->$key] = [
				'title' => (string) $row->$title,
				'canEdit' => SiteModalSelectHelper::canEdit($this->siteModalField, $row) ? '1' : '0',
				'picker' => $this->siteModalPicker
			];
		}

		return $rows;
	}
}
