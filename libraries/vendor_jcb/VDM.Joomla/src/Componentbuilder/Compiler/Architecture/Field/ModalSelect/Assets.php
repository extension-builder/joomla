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

namespace VDM\Joomla\Componentbuilder\Compiler\Architecture\Field\ModalSelect;


use RuntimeException;
use VDM\Joomla\Componentbuilder\Compiler\Builder\ModalSelect;
use VDM\Joomla\Componentbuilder\Compiler\Config;
use VDM\Joomla\Componentbuilder\Compiler\Language;
use VDM\Joomla\Componentbuilder\Compiler\Placeholder;
use VDM\Joomla\Componentbuilder\Compiler\Utilities\Counter;
use VDM\Joomla\Componentbuilder\Compiler\Utilities\File;
use VDM\Joomla\Componentbuilder\Compiler\Utilities\Folder;
use VDM\Joomla\Componentbuilder\Compiler\Utilities\Indent;
use VDM\Joomla\Componentbuilder\Compiler\Utilities\Paths;


/**
 * Publish the native modal field runtime for forms that opt into filtering.
 *
 * @since  6.3.0
 */
class Assets
{
	/**
	 * The compiled field graph.
	 *
	 * @var    ModalSelect
	 * @since  6.3.0
	 */
	private ModalSelect $fields;

	/**
	 * The compiler configuration.
	 *
	 * @var    Config
	 * @since  6.3.0
	 */
	private Config $config;

	/**
	 * The component namespace placeholders.
	 *
	 * @var    Placeholder
	 * @since  6.3.0
	 */
	private Placeholder $placeholder;

	/**
	 * The component language strings.
	 *
	 * @var    Language
	 * @since  6.3.0
	 */
	private Language $language;

	/**
	 * The build paths.
	 *
	 * @var    Paths
	 * @since  6.3.0
	 */
	private Paths $paths;

	/**
	 * The build directory writer.
	 *
	 * @var    Folder
	 * @since  6.3.0
	 */
	private Folder $folder;

	/**
	 * The build file writer.
	 *
	 * @var    File
	 * @since  6.3.0
	 */
	private File $file;

	/**
	 * The file counter.
	 *
	 * @var    Counter
	 * @since  6.3.0
	 */
	private Counter $counter;

	/**
	 * Whether this component build already includes the runtime.
	 *
	 * @var    bool
	 * @since  6.3.0
	 */
	private bool $published = false;

	/**
	 * Constructor.
	 *
	 * @param   ModalSelect  $fields       The compiled field graph.
	 * @param   Config       $config       The compiler configuration.
	 * @param   Placeholder  $placeholder  The component namespace placeholders.
	 * @param   Language     $language     The component language strings.
	 * @param   Paths        $paths        The build paths.
	 * @param   Folder       $folder       The build directory writer.
	 * @param   File         $file         The build file writer.
	 * @param   Counter      $counter      The file counter.
	 *
	 * @since  6.3.0
	 */
	public function __construct(
		ModalSelect $fields,
		Config $config,
		Placeholder $placeholder,
		Language $language,
		Paths $paths,
		Folder $folder,
		File $file,
		Counter $counter
	)
	{
		$this->fields = $fields;
		$this->config = $config;
		$this->placeholder = $placeholder;
		$this->language = $language;
		$this->paths = $paths;
		$this->folder = $folder;
		$this->file = $file;
		$this->counter = $counter;
	}

	/**
	 * Register the compiled form graph and emit its edit view's document setup.
	 *
	 * @param   string  $owner     The edit view name.
	 * @param   string       $fieldset         The complete generated form fieldsets.
	 * @param   string|null  $resolvedFieldset  The fieldsets with resolved source paths.
	 *
	 * @return  string
	 * @since   6.3.0
	 */
	public function forForm(string $owner, string $fieldset, ?string &$resolvedFieldset = null): string
	{
		$resolvedFieldset = $fieldset;
		if ((int) $this->config->joomla_version < 5)
		{
			return '';
		}

		$component = $this->config->component_code_name;
		$resolvedFieldset = $this->fields->validateForm($owner, $fieldset, $component);

		if (!$this->fields->exists('forms.' . $owner))
		{
			return '';
		}

		if (!$this->published)
		{
			$this->publish();
			$this->published = true;
		}

		$option = 'com_' . $component;

		return PHP_EOL . Indent::_(2) . "\\Joomla\\CMS\\Language\\Text::script('JCB_MODAL_FIRST_SELECT');"
			. PHP_EOL . Indent::_(2) . "\\Joomla\\CMS\\Language\\Text::script('JCB_MODAL_SOURCE_UNAVAILABLE');"
			. PHP_EOL . Indent::_(2) . "\\Joomla\\CMS\\Language\\Text::script('JCB_MODAL_OPEN_FAILED');"
			. PHP_EOL . Indent::_(2) . "\$this->getDocument()->addScriptOptions('csrf.token', \\Joomla\\CMS\\Session\\Session::getFormToken());"
			. PHP_EOL . Indent::_(2) . '$this->getDocument()->getWebAssetManager()->registerAndUseScript('
			. PHP_EOL . Indent::_(3) . "'{$option}.modal-select', '{$option}/modal-select.js',"
			. PHP_EOL . Indent::_(3) . "['version' => 'auto'], ['defer' => true], ['core']"
			. PHP_EOL . Indent::_(2) . ');';
	}

	/**
	 * Ship one runtime, shared by administrator and site edit views.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	private function publish(): void
	{
		$namespace = $this->placeholder->get('NamespacePrefix') . '\\Component\\'
			. $this->placeholder->get('ComponentNamespace');
		$root = $this->paths->component_path;
		$files = [
			'media/js/modal-select.js' => __DIR__ . '/modal-select.js',
			'admin/src/Helper/ModalContextHelper.php' => __DIR__ . '/context-helper.php.tpl',
			'admin/src/Controller/ModalcontextController.php' => __DIR__ . '/context-controller.php.tpl',
			'admin/src/Model/ModalSelectListTrait.php' => dirname(__DIR__, 2) . '/Model/ModalSelectListTrait.template'
		];

		if (is_dir($root . '/site/src/Controller'))
		{
			$files['site/src/Controller/ModalcontextController.php'] = __DIR__ . '/context-controller.php.tpl';
		}

		foreach ($files as $relative => $template)
		{
			$path = $root . '/' . $relative;
			$source = file_get_contents($template);

			if ($source === false || file_exists($path))
			{
				throw new RuntimeException('Cannot publish the modal select runtime at ' . $relative);
			}

			$source = strtr($source, [
				'###COMPONENT_NAMESPACE###' => $namespace,
				'###CLIENT###' => str_starts_with($relative, 'site/') ? 'Site' : 'Administrator'
			]);
			$this->folder->create(dirname($path));

			if (!$this->file->write($path, $source))
			{
				throw new RuntimeException('Cannot write the modal select runtime at ' . $relative);
			}

			$this->counter->file++;
		}

		foreach (['admin', 'site'] as $client)
		{
			$this->language->set($client, 'JCB_MODAL_FIRST_SELECT', 'First select %s.');
			$this->language->set($client, 'JCB_MODAL_SOURCE_UNAVAILABLE', 'The filter source %s is unavailable.');
			$this->language->set($client, 'JCB_MODAL_OPEN_FAILED', 'Could not open the filtered list. Please try again.');
			$this->language->set($client, 'JCB_MODAL_CONTEXT_INVALID', 'The selection settings are invalid. Reopen the picker.');
			$this->language->set($client, 'JCB_MODAL_CONTEXT_EXPIRED', 'This selection has expired. Reopen the picker.');
		}
	}
}
