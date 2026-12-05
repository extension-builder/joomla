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


use VDM\Joomla\Componentbuilder\Compiler\Utilities\Indent;


/**
 * Complete the existing modal layout after all edit forms have declared their target lists.
 *
 * @since  6.3.0
 */
final class ModalSelectPresentation
{
	/**
	 * Expand the insertion points without firing the view generation events a second time.
	 *
	 * @param   string  $body      The modal body built in the list view pass.
	 * @param   bool    $enhanced  Whether an enhanced ModalSelect references this list.
	 * @param   bool    $sitePicker  Whether the protected site route handles its own navigation.
	 *
	 * @return  string  The final modal layout.
	 * @since   6.3.0
	 */
	public static function prepare(string $body, bool $enhanced, bool $sitePicker = false): string
	{
		$parts = [
			'###JCB_MODAL_OPEN###' => '',
			'###JCB_MODAL_TOKEN###' => '',
			'###JCB_MODAL_INPUTS###' => '',
			'###JCB_MODAL_SEARCH###' => '',
			'###JCB_MODAL_SEARCH_END###' => '',
			'###JCB_MODAL_EMPTY_END###' => '',
		];

		if ($enhanced)
		{
			$parts['###JCB_MODAL_OPEN###'] = $sitePicker
				? '<?php $model = $this->getModel(); $modalContext = $model->getModalContext(); $modalNavigation = $model->getModalNavigation(); ?>' . PHP_EOL
				: self::layout('ModalSelectNavigation');
			$parts['###JCB_MODAL_TOKEN###'] = ' . $modalTokenQuery';
			$parts['###JCB_MODAL_INPUTS###'] = PHP_EOL . Indent::_(1) . '<?php foreach ($modalNavigation as $name => $value) : ?>'
				. PHP_EOL . Indent::_(2) . '<input type="hidden" name="<?php echo htmlspecialchars($name, ENT_QUOTES, \'UTF-8\'); ?>"'
				. ' value="<?php echo htmlspecialchars($value, ENT_QUOTES, \'UTF-8\'); ?>">'
				. PHP_EOL . Indent::_(1) . '<?php endforeach; ?>';
			$parts['###JCB_MODAL_SEARCH###'] = self::layout('ModalSelectSearchTools');
			$parts['###JCB_MODAL_SEARCH_END###'] = PHP_EOL . '<?php endif; ?>';
			$parts['###JCB_MODAL_EMPTY_END###'] = PHP_EOL . "	</div>";
		}

		return strtr($body, $parts);
	}

	/**
	 * Keep an enhanced modal on its own layout when its model reports an empty table.
	 *
	 * @return  string  The code appended to the target view's display method body.
	 * @since   6.3.0
	 */
	public static function display(): string
	{
		return PHP_EOL . Indent::_(2) . 'if ($this->getLayout() === \'modal\' && $model->getModalContext() !== null)'
			. PHP_EOL . Indent::_(2) . '{'
			. PHP_EOL . Indent::_(3) . '$this->isEmptyState = false;'
			. PHP_EOL . Indent::_(2) . '}';
	}

	/**
	 * Load one of the two shipped modal fragments and resolve its Joomla Power references.
	 *
	 * @param   string  $name  The layout template basename.
	 *
	 * @return  string  The generated fragment.
	 * @throws  \RuntimeException  If the compiler template cannot be read.
	 * @since   6.3.0
	 */
	private static function layout(string $name): string
	{
		$source = file_get_contents(__DIR__ . '/' . $name . '.template');
		if ($source === false)
		{
			throw new \RuntimeException('Unable to read the modal layout template ' . $name);
		}

		return strtr($source, [
			'{Session}' => 'Joomla__' . '_5ba38513_5c4f_4b0d_935e_49e986a6bce8___Power',
			'{Text}' => 'Joomla__' . '_ba6326ef_cb79_4348_80f4_ab086082e3c5___Power',
			'{Layout}' => 'Joomla__' . '_7ab82272_0b3d_4bb1_af35_e63a096cfe0b___Power',
		]);
	}
}
