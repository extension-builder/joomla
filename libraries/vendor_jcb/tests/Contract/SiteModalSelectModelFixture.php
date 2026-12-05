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


use Joomla\CMS\Form\Form;
use Joomla\CMS\MVC\Model\AdminModel;


/**
 * Generated model entry points exercised through the actual picker helper.
 *
 * @since  6.3.0
 */
abstract class SiteModalSelectModelFixture extends AdminModel
{
	/**
	 * Evaluate the site's policy against a loaded record.
	 *
	 * @param   array  $record  Persisted row.
	 *
	 * @return  bool
	 * @since   6.3.0
	 */
	abstract public function canEditModalRecord(array $record): bool;

	/**
	 * Obtain the effective filter form in the originating list model's context.
	 *
	 * @return  Form|null
	 * @since   6.3.0
	 */
	abstract public function getSiteModalFilterForm(): ?Form;

	/**
	 * Read the target list model's native state.
	 *
	 * @return  object
	 * @since   6.3.0
	 */
	abstract public function getSiteModalState(): object;

	/**
	 * Read one window of the target's visible rows.
	 *
	 * @return  array
	 * @since   6.3.0
	 */
	abstract public function getSiteModalPage(array $field, int $offset, int $skip, int $limit): array;

	/**
	 * Read the current opening of a contextual subform picker.
	 *
	 * @return  array|null
	 * @since   6.3.0
	 */
	abstract public function getModalContext(): ?array;

	/**
	 * Reuse the current contextual opening's transport arguments on the next request.
	 *
	 * @return  array
	 * @since   6.3.0
	 */
	abstract public function getModalNavigation(): array;

	/**
	 * Look up a row through the configured administrator list model.
	 *
	 * @param   array   $field  Compiled field definition.
	 * @param   string  $value  Relationship key or canonical row ID.
	 * @param   bool    $byId   Use the canonical ID.
	 *
	 * @return  object|null
	 * @since   6.3.0
	 */
	abstract public function findSiteModalItem(array $field, string $value, bool $byId = false): ?object;
}
