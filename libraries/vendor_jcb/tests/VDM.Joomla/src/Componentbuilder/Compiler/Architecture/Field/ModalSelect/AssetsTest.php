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

namespace VDM\Joomla\Tests\Componentbuilder\Compiler\Architecture\Field\ModalSelect;


use Joomla\Session\SessionInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use VDM\Joomla\Componentbuilder\Compiler\Architecture\Field\ModalSelect\Assets;
use VDM\Joomla\Componentbuilder\Compiler\Builder\ModalSelect;
use VDM\Joomla\Componentbuilder\Compiler\Utilities\Counter;
use VDM\Joomla\Componentbuilder\Compiler\Utilities\File;
use VDM\Joomla\Componentbuilder\Compiler\Utilities\Folder;
use VDM\Joomla\Componentbuilder\Compiler\Utilities\Paths;
use VDM\Joomla\Tests\Componentbuilder\Compiler\Architecture\ArchitectureTestCase;


/**
 * Exercise the build products consumed by both Joomla applications.
 *
 * @since  6.3.0
 */
#[CoversClass(Assets::class)]
final class AssetsTest extends ArchitectureTestCase
{
	/**
	 * Plain forms produce no files. Two enhanced forms share one runtime.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testPublishesOnlyForParticipatingFormsAndSharesTheSessionTransport(): void
	{
		$paths = $this->createStub(Paths::class);
		$paths->method('__get')->willReturn($this->temporaryPath());
		$counter = $this->createStub(Counter::class);
		$file = new File($counter, $paths);
		$folder = new Folder($counter, $file);
		$this->placeholder()->set('NamespacePrefix', 'Acme');
		$this->placeholder()->set('ComponentNamespace', 'Demo');
		$subject = new Assets(new ModalSelect(), $this->config(), $this->placeholder(),
			$this->language(), $paths, $folder, $file, $counter);

		$this->assertSame('', $subject->forForm('plain', '<field name="country" type="ModalSelect"/>'));
		$this->assertSame(0, $counter->file);

		foreach (['media/js', 'admin/src/Helper', 'admin/src/Controller', 'admin/src/Model', 'site/src/Controller'] as $dir)
		{
			$this->createTemporaryDirectory($dir);
		}

		$field = '<field name="country" type="ModalSelect" data-jcb-field="country" data-jcb-key="id" '
			. 'urlSelect="index.php?option=com_demo&amp;view=countries&amp;layout=modal" data-jcb-modal-filter-visibility="hide_all"/>';
		$setup = $subject->forForm('student', $field);
		$this->assertStringContainsString('com_demo/modal-select.js', $setup);
		$this->assertStringContainsString('csrf.token', $setup);
		$this->assertSame($setup, $subject->forForm('school', $field));
		$this->assertSame(5, $counter->file);
		$this->assertSame('First select %s.', $this->language()->get('site', 'JCB_MODAL_FIRST_SELECT'));
		$this->assertSame('First select %s.', $this->language()->get('admin', 'JCB_MODAL_FIRST_SELECT'));
		$this->assertStringContainsString('namespace Acme\\Component\\Demo\\Site\\Controller;',
			file_get_contents($this->temporaryPath('site/src/Controller/ModalcontextController.php')));
		$this->assertFileExists($this->temporaryPath('admin/src/Model/ModalSelectListTrait.php'));

		require_once $this->temporaryPath('admin/src/Helper/ModalContextHelper.php');
		$helper = 'Acme\\Component\\Demo\\Administrator\\Helper\\ModalContextHelper';
		$session = $this->createStub(SessionInterface::class);
		$storage = [];
		$session->method('get')->willReturnCallback(static function ($key, $default) use (&$storage)
		{
			return $storage[$key] ?? $default;
		});
		$session->method('set')->willReturnCallback(static function ($key, $items) use (&$storage): void
		{
			$storage[$key] = $items;
		});
		$first = str_repeat('a', 32);
		$helper::store($session, 'countries', $first, 'payload');
		$this->assertSame('payload', $helper::load($session, 'countries', $first));
		$this->assertNull($helper::load($session, 'cities', $first));

		for ($i = 0; $i < 8; $i++)
		{
			$helper::store($session, 'cities', str_pad((string) $i, 32, '0', STR_PAD_LEFT), 'other');
		}

		$this->assertNull($helper::load($session, 'countries', $first));
	}
}
