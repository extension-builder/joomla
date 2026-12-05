<?php
/**
 * @package    Joomla.Component.Builder
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JCB_TEMPLATE') or die;
?>
###BOM###
namespace ###NAMESPACEPREFIX###\Component\###ComponentNamespace###\Site\Controller;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use ###NAMESPACEPREFIX###\Component\###ComponentNamespace###\Site\Helper\ModalSelectForm;
use ###NAMESPACEPREFIX###\Component\###ComponentNamespace###\Site\Helper\SiteModalSelectHelper;

\defined('_JEXEC') or die;

/**
 * Opens the explicitly promoted form with its own field context and native edit permissions.
 *
 * @since  6.3.0
 */
trait SiteModalEditTrait
{
	private bool $pickerSaving = false;
	private int $pickerSavedId = 0;

	/**
	 * Open a new record in the originating field's dialog.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function jcbModalNew(): void
	{
		$this->startPickerEdit(true);
	}

	/**
	 * Open an existing record identified by the originating field's relation key.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function jcbModalEdit(): void
	{
		$this->startPickerEdit(false);
	}

	/**
	 * Resume an edit or deliver its once-only result without reopening the saved item for editing.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function jcbModalForm(): void
	{
		$this->requirePickerRequest('get');
		$ticket = $this->input->getCmd('pickerDialog', '');
		$dialog = $this->readPickerDialog($ticket);
		$definition = $this->pickerDefinition($dialog);
		$document = $this->app->getDocument();
		$view = $this->getView($this->view_item, 'html', 'Site');
		$view->setDocument($document);
		$view->isModal = true;

		if (isset($dialog['result']))
		{
			$this->writePickerDialog($ticket, null);
			$data = ['messageType' => 'joomla:cancel'];
			if ($dialog['result'] > 0)
			{
				$item = SiteModalSelectHelper::find($definition, (string) $dialog['result'], true);
				if ($item !== null && isset($item->{$definition['key']}, $item->{$definition['title']}))
				{
					if ($dialog['new'] && !$definition['select'])
					{
						ModalSelectForm::rememberCreated($dialog['picker'], $dialog['parent'], (string) $item->{$definition['key']});
					}
					$data = [
						'contentType' => $this->option . '.' . $this->view_item,
						'id' => (string) $item->{$definition['key']},
						'title' => (string) $item->{$definition['title']},
						'picker' => $dialog['picker'],
						'canEdit' => $definition['allowEdit'] && SiteModalSelectHelper::canEdit($definition, $item) ? '1' : '0'
					];
				}
			}

			$document->getWebAssetManager()->useScript('modal-content-select');
			$document->addScriptOptions('content-select-on-load', $data, false);
			$view->setLayout('pickerreturn');
			echo $view->loadTemplate();

			return;
		}

		$this->requirePickerEdit($dialog, $definition);
		$this->input->set('id', $dialog['id']);
		$this->input->set('a_id', $dialog['id']);
		$this->input->set('view', $this->view_item);
		$this->input->set('layout', 'pickeredit');
		$model = $this->getModel($this->view_item, 'Site', ['ignore_request' => false]);
		$model->getState();
		$model->setState($model->getName() . '.id', $dialog['id']);
		$model->setState('jcb.picker.dialog', $ticket);
		$view->setModel($model, true);
		$view->setLayout('pickeredit');

		// FormController uses one draft-data slot per view. Preserve other open forms.
		$context = $this->option . '.edit.' . $this->context . '.data';
		$previous = $this->app->getUserState($context);
		$this->app->setUserState($context, $dialog['data'] ?? null);
		try
		{
			$view->display();
		}
		finally
		{
			$this->app->setUserState($context, $previous);
		}
	}

	/**
	 * Save or cancel the edit through the target's own Joomla form controller.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function jcbModalSubmit(): void
	{
		$this->requirePickerRequest('post');
		$ticket = $this->input->post->getCmd('pickerDialog', '');
		$dialog = $this->readPickerDialog($ticket);
		$definition = $this->pickerDefinition($dialog);
		if (!isset($dialog['result']))
		{
			$this->requirePickerEdit($dialog, $definition);
			$this->input->set('id', $dialog['id']);
			$this->input->set('a_id', $dialog['id']);
			$this->input->set('view', $this->view_item);
			$context = $this->option . '.edit.' . $this->context . '.data';
			$previous = $this->app->getUserState($context);
			$this->app->setUserState($context, $dialog['data'] ?? null);
			try
			{
				if ($this->input->post->getBool('pickerCancel'))
				{
					$this->task = 'cancel';
					if ($this->cancel('id'))
					{
						$dialog['result'] = 0;
					}
				}
				else
				{
					$this->task = 'save';
					$this->pickerSaving = true;
					if ($this->save('id', 'id'))
					{
						$dialog['result'] = $this->pickerSavedId;
					}
				}

				// Native Save and Cancel check in the row and release its shared Joomla edit ID.
				if (isset($dialog['result']) && !$dialog['new'] && $this->pickerCheckoutIsShared($ticket, $dialog)
					&& $this->getModel()->checkout($dialog['id']))
				{
					$this->holdEditId($this->option . '.edit.' . $this->context, $dialog['id']);
				}

				$dialog['data'] = isset($dialog['result']) ? null : $this->app->getUserState($context);
				$this->writePickerDialog($ticket, $dialog);
			}
			finally
			{
				$this->pickerSaving = false;
				$this->app->setUserState($context, $previous);
			}
		}

		$this->redirectToPickerDialog($ticket);
	}

	/**
	 * Release only the current user's modal checkout when Joomla closes the iframe via X or Escape.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function jcbModalDismiss(): void
	{
		$this->requirePickerRequest('post');
		$ticket = $this->input->getCmd('pickerDialog', '');
		if (!preg_match('/^[0-9a-f]{32}$/D', $ticket))
		{
			throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		// A quick Escape can race the opening GET. A closed ticket cannot later acquire a checkout.
		$closedKey = $this->option . '.picker.closed.' . $this->view_item;
		$closed = $this->app->getUserState($closedKey, []);
		$closed[$ticket] = true;
		$this->app->setUserState($closedKey, array_slice($closed, -32, null, true));

		$dialogs = $this->app->getUserState($this->option . '.picker.' . $this->view_item, []);
		$dialog = $dialogs[$ticket] ?? null;
		if ($dialog === null || isset($dialog['result']))
		{
			return;
		}

		$this->writePickerDialog($ticket, null);
		if ($dialog['new'] || $this->pickerCheckoutIsShared($ticket, $dialog))
		{
			return;
		}

		$context = $this->option . '.edit.' . $this->context;
		if (!$this->checkEditId($context, $dialog['id']))
		{
			return;
		}

		$model = $this->getModel();
		$table = $model->getTable();
		if ($table->hasField('checked_out') && $table->load($dialog['id'])
			&& (int) $table->{$table->getColumnAlias('checked_out')} === (int) $this->app->getIdentity()->id)
		{
			$model->checkin($dialog['id']);
		}
		$this->releaseEditId($context, $dialog['id']);
	}

	/**
	 * Check whether another picker or a pre-existing ordinary edit still needs this row.
	 *
	 * @param   string  $ticket  The dialog closing its edit.
	 * @param   array   $dialog  Its server-bound edit state.
	 * @return  bool
	 * @since   6.3.0
	 */
	private function pickerCheckoutIsShared(string $ticket, array $dialog): bool
	{
		if (empty($dialog['releaseOnDismiss']))
		{
			return true;
		}

		$dialogs = $this->app->getUserState($this->option . '.picker.' . $this->view_item, []);
		foreach ($dialogs as $otherTicket => $other)
		{
			if ($otherTicket !== $ticket && $other['id'] === $dialog['id'] && !isset($other['result']))
			{
				return true;
			}
		}
		return false;
	}

	/**
	 * Capture the canonical ID from the model instance that actually saved.
	 *
	 * @param   BaseDatabaseModel  $model  Saved model.
	 * @return  void
	 * @since   6.3.0
	 */
	private function recordPickerSave(BaseDatabaseModel $model): void
	{
		if ($this->pickerSaving)
		{
			$this->pickerSavedId = (int) $model->getState($model->getName() . '.id');
		}
	}

	/**
	 * @param   bool  $new  Whether to start an add rather than an existing edit.
	 * @return  void
	 * @since   6.3.0
	 */
	private function startPickerEdit(bool $new): void
	{
		$this->requirePickerRequest('get');
		$ticket = $this->input->getCmd('pickerDialog', '');
		if ($ticket === '')
		{
			$ticket = bin2hex(random_bytes(16));
		}
		$dialogs = $this->app->getUserState($this->option . '.picker.' . $this->view_item, []);
		$closed = $this->app->getUserState($this->option . '.picker.closed.' . $this->view_item, []);
		if (!preg_match('/^[0-9a-f]{32}$/D', $ticket) || isset($dialogs[$ticket]) || isset($closed[$ticket]))
		{
			throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$dialog = [
			'picker' => $this->input->getCmd('picker', ''),
			'parent' => $this->input->getInt('pickerParent'),
			'id' => 0,
			'new' => $new
		];
		$definition = $this->pickerDefinition($dialog);
		if (!$new)
		{
			$key = $this->input->getString($definition['key']);
			$item = $key !== '' ? SiteModalSelectHelper::find($definition, (string) $key) : null;
			if ($item === null || empty($item->id) || !SiteModalSelectHelper::canEdit($definition, $item))
			{
				throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
			}
			$dialog['id'] = (int) $item->id;
			$dialog['releaseOnDismiss'] = !$this->checkEditId($this->option . '.edit.' . $this->context, $dialog['id']);
			// Independent dialogs may share the same checkout; a pre-existing ordinary edit owns its lock.
			foreach ($dialogs as $other)
			{
				if ($other['id'] === $dialog['id'] && !isset($other['result']) && !empty($other['releaseOnDismiss']))
				{
					$dialog['releaseOnDismiss'] = true;
					break;
				}
			}
		}

		$this->input->set('id', $dialog['id']);
		$this->input->set('a_id', $dialog['id']);
		$this->input->set('titleKey', 'id');
		$context = $this->option . '.edit.' . $this->context . '.data';
		$previous = $this->app->getUserState($context);
		try
		{
			$opened = $new ? $this->add() : $this->edit('id', 'id');
		}
		finally
		{
			$this->app->setUserState($context, $previous);
		}

		if (!$opened)
		{
			throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$this->writePickerDialog($ticket, $dialog);
		$this->redirectToPickerDialog($ticket);
	}

	/**
	 * @param   array  $dialog  Server-bound field, parent, action and target record.
	 * @return  array  Authorized compiler descriptor.
	 * @since   6.3.0
	 */
	private function pickerDefinition(array $dialog): array
	{
		$definition = SiteModalSelectHelper::authorise($dialog['picker'], $dialog['parent']);
		if (!$definition['siteEdit'] || $definition['view'] !== $this->view_item
			|| !$definition[$dialog['new'] ? 'allowNew' : 'allowEdit'])
		{
			throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}
		return $definition;
	}

	/**
	 * @param   array  $dialog      Server-bound edit context.
	 * @param   array  $definition  Compiled and authorized field descriptor.
	 * @return  void
	 * @since   6.3.0
	 */
	private function requirePickerEdit(array $dialog, array $definition): void
	{
		if ($dialog['new'] && $this->allowAdd())
		{
			return;
		}
		if (!$dialog['new'] && $this->checkEditId($this->option . '.edit.' . $this->context, $dialog['id']))
		{
			$item = SiteModalSelectHelper::find($definition, (string) $dialog['id'], true);
			if ($item !== null && SiteModalSelectHelper::canEdit($definition, $item))
			{
				return;
			}
		}
		throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
	}

	/**
	 * @param   string  $method  Required request and token location.
	 * @return  void
	 * @since   6.3.0
	 */
	private function requirePickerRequest(string $method): void
	{
		$this->app->allowCache(false);
		if (strtolower($this->input->getMethod()) !== $method || !$this->checkToken($method, false))
		{
			throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
		}
	}

	/**
	 * @param   string  $ticket  Session-bound dialog identifier.
	 * @return  array
	 * @since   6.3.0
	 */
	private function readPickerDialog(string $ticket): array
	{
		$dialogs = $this->app->getUserState($this->option . '.picker.' . $this->view_item, []);
		if (!isset($dialogs[$ticket]))
		{
			throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}
		return $dialogs[$ticket];
	}

	/**
	 * @param   string      $ticket  Session-bound dialog identifier.
	 * @param   array|null  $dialog  New state or null to consume the return once.
	 * @return  void
	 * @since   6.3.0
	 */
	private function writePickerDialog(string $ticket, ?array $dialog): void
	{
		$context = $this->option . '.picker.' . $this->view_item;
		$dialogs = $this->app->getUserState($context, []);
		unset($dialogs[$ticket]);
		if ($dialog !== null)
		{
			$dialogs[$ticket] = $dialog;
		}
		$this->app->setUserState($context, $dialogs);
	}

	/**
	 * @param   string  $ticket  Session-bound dialog identifier.
	 * @return  void
	 * @since   6.3.0
	 */
	private function redirectToPickerDialog(string $ticket): void
	{
		$this->setRedirect(Route::_('index.php?' . http_build_query([
			'option' => $this->option,
			'task' => $this->view_item . '.jcbModalForm',
			'tmpl' => 'component',
			'pickerDialog' => $ticket,
			Session::getFormToken() => 1
		]), false));
	}
}
