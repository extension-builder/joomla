<?php
/**
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace ###COMPONENT_NAMESPACE###\Administrator\Helper;

use InvalidArgumentException;
use Joomla\Session\SessionInterface;

defined('_JEXEC') or die;

/**
 * Store large picker requests in the opening user's component session.
 */
final class ModalContextHelper
{
	private const LIFETIME = 900;
	private const MAX_OPENINGS = 8;
	public const MAX_BYTES = 262144;

	/**
	 * Store a request under its opening identifier. The model may update it during navigation.
	 */
	public static function store(SessionInterface $session, string $view, string $opening, string $payload): void
	{
		if (!preg_match('/^[a-z][a-z0-9_]*$/iD', $view) || !preg_match('/^[0-9a-f]{32}$/D', $opening)
			|| strlen($payload) > self::MAX_BYTES)
		{
			throw new InvalidArgumentException('Invalid modal context.');
		}

		$now = time();
		$entries = $session->get(__CLASS__, []);

		foreach ($entries as $id => $entry)
		{
			if ($entry['expires'] <= $now)
			{
				unset($entries[$id]);
			}
		}

		$id = strtolower($view) . '.' . $opening;
		unset($entries[$id]);

		while (count($entries) >= self::MAX_OPENINGS)
		{
			array_shift($entries);
		}

		$entries[$id] = ['expires' => $now + self::LIFETIME, 'data' => $payload];
		$session->set(__CLASS__, $entries);
	}

	/**
	 * Recover only an unexpired opening for this list and session.
	 */
	public static function load(SessionInterface $session, string $view, string $opening): ?string
	{
		$id = strtolower($view) . '.' . $opening;
		$entry = $session->get(__CLASS__, [])[$id] ?? null;

		return $entry !== null && $entry['expires'] > time() ? $entry['data'] : null;
	}
}
