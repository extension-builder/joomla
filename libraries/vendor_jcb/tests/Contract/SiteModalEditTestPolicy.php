<?php
/**
 * @package    Joomla.Component.Builder.Tests
 *
 * @created    5th December, 2026
 * @author     Llewellyn van der Merwe <https://dev.vdm.io>
 * @git        Joomla Component Builder <https://git.vdm.dev/joomla/Component-Builder>
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace VDM\Tests\Contract;


use RuntimeException;


/**
 * Simulate a compiled field policy, its authorized relation and native URL/translation boundaries.
 *
 * @since  6.3.0
 */
final class SiteModalEditTestPolicy
{
	/**
	 * Whether the owning test allows this user to edit the existing state.
	 *
	 * @var    bool
	 * @since  6.3.0
	 */
	public static bool $edit = true;
	/**
	 * Relations returned to a create-only field during this test.
	 *
	 * @var    array
	 * @since  6.3.0
	 */
	public static array $receipts = [];

	/**
	 * Resolve the accessible field for the expected owning record.
	 *
	 * @param   string  $picker  Compiled field identifier.
	 * @param   int  $parent  Parent record ID.
	 * @return  array
	 * @since   6.3.0
	 */
	public static function authorise(string $picker, int $parent): array
	{
		if ($picker !== 'shipment.country' || $parent !== 7)
		{
			throw new RuntimeException('Denied', 403);
		}
		return ['view' => 'country', 'siteEdit' => true, 'allowEdit' => true, 'allowNew' => true,
			'key' => 'guid', 'title' => 'name', 'select' => false];
	}

	/**
	 * Look up one visible record using the selected or canonical key.
	 *
	 * @param   array  $definition  Compiled field descriptor.
	 * @param   string  $key  Requested value.
	 * @param   bool  $byId  Whether the lookup uses the canonical row ID.
	 * @return  ?object
	 * @since   6.3.0
	 */
	public static function find(array $definition, string $key, bool $byId = false): ?object
	{
		foreach ([['id' => 13, 'guid' => 'NA-guid', 'name' => 'Namibia'],
			['id' => 41, 'guid' => 'new-guid', 'name' => 'New country']] as $row)
		{
			if ((string) $row[$byId ? 'id' : $definition['key']] === $key)
			{
				return (object) $row;
			}
		}
		return null;
	}

	/**
	 * Evaluate the current edit-own grant.
	 *
	 * @param   array  $definition  Compiled field descriptor.
	 * @param   object  $item  Actual target row.
	 * @return  bool
	 * @since   6.3.0
	 */
	public static function canEdit(array $definition, object $item): bool
	{
		return self::$edit && $item->id === 13;
	}

	/**
	 * Record the exact value returned to the create-only field.
	 *
	 * @param   string  $picker  Compiled field identifier.
	 * @param   int  $parent  Parent record ID.
	 * @param   string  $key  Created relation key.
	 * @return  void
	 * @since   6.3.0
	 */
	public static function rememberCreated(string $picker, int $parent, string $key): void
	{
		self::$receipts[] = [$picker, $parent, $key];
	}

	/**
	 * Resolve a routed URL or a language key without an installed site.
	 *
	 * @param   string  $value  URL or language key.
	 * @param   bool  $xhtml  Whether to escape a URL.
	 * @return  string
	 * @since   6.3.0
	 */
	public static function _(string $value, bool $xhtml = false): string
	{
		return $value;
	}

	/**
	 * Provide the site token name for the generated redirect.
	 *
	 * @return  string
	 * @since   6.3.0
	 */
	public static function getFormToken(): string
	{
		return 'test_token';
	}
}
