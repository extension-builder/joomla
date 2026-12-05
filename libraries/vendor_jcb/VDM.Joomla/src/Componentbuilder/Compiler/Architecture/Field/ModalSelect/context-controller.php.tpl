<?php
/**
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ###COMPONENT_NAMESPACE###\###CLIENT###\Controller;

use ###COMPONENT_NAMESPACE###\Administrator\Helper\ModalContextHelper;
use InvalidArgumentException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;

defined('_JEXEC') or die;

/**
 * Short URL transport for native modal select requests too large for the query string.
 */
final class ModalcontextController extends BaseController
{
	/**
	 * Store an opening in this session. The target model applies its normal list permissions.
	 */
	public function store(): void
	{
		$status = 400;
		$data = null;

		if ($this->input->getMethod() !== 'POST')
		{
			$status = 405;
			$this->app->setHeader('Allow', 'POST', true);
		}
		elseif (!Session::checkToken('post'))
		{
			$status = 403;
		}
		else
		{
			$payload = $this->input->post->get('jcb_modal', null, 'raw');

			if (is_string($payload) && strlen($payload) <= ModalContextHelper::MAX_BYTES)
			{
				$context = json_decode($payload, true, 12);
				$opening = $context['opening'] ?? null;

				if (is_string($opening))
				{
					try
					{
						ModalContextHelper::store($this->app->getSession(), $this->input->getCmd('view', ''), $opening, $payload);
						$data = ['opening' => $opening];
						$status = 200;
					}
					catch (InvalidArgumentException $exception)
					{
						$status = 400;
					}
				}
			}
		}

		$this->app->setHeader('Status', (string) $status, true);
		$this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
		$this->app->setHeader('Cache-Control', 'no-store', true);
		$this->app->sendHeaders();
		echo new JsonResponse($data, $status === 200 ? null : Text::_('JINVALID_REQUEST'), $status !== 200, true);
		$this->app->close();
	}
}
