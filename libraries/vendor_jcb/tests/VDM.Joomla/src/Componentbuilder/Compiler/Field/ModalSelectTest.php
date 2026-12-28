<?php
/**
 * @package    Joomla.Component.Builder.Tests
 *
 * @created    14th August, 2026
 * @author     Llewellyn van der Merwe <https://dev.vdm.io>
 * @git        Joomla Component Builder <https://git.vdm.dev/joomla/Component-Builder>
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace VDM\Joomla\Tests\Componentbuilder\Compiler\Field;


use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use VDM\Joomla\Componentbuilder\Compiler\Builder\ContentMulti;
use VDM\Joomla\Componentbuilder\Compiler\Field\ModalSelect;
use VDM\Joomla\Componentbuilder\Compiler\Utilities\Structure;
use VDM\Tests\Support\CompilerDomainTestCase;


/**
 * Modal-select field metadata extraction contracts.
 *
 * @since  6.1.6
 */
#[CoversClass(ModalSelect::class)]
#[UsesClass(ContentMulti::class)]
final class ModalSelectTest extends CompilerDomainTestCase
{
	/**
	 * Filter mappings survive every placement while uniqueness remains repeatable-only.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testPrepareNormalizesOptionsAndKeepsTheConfiguredReturnKey(): void
	{
		$subject = new ModalSelect($this->createStub(Structure::class), new ContentMulti());
		$configured = [
			'name' => 'student',
			'urlSelect' => 'index.php?option=com_###component###&amp;view=students&amp;titleKey=guid',
			'unique_in_subform' => 'true',
			'modal_filters' => ' campus_id = form.campus , class_id = parent.class_id , division_id = row.division ',
			'cascade_filters' => 'programme_id = row.programme',
			'modal_filter_visibility' => 'hide_preset'
		];
		$row = $configured;
		$subject->prepare($row, true);
		$this->assertSame('student', $row['data-jcb-field']);
		$this->assertSame('guid', $row['data-jcb-key']);
		$this->assertSame('true', $row['data-jcb-unique-in-subform']);
		$this->assertSame('campus_id=form.campus,class_id=parent.class_id,division_id=row.division', $row['data-jcb-modal-filters']);
		$this->assertSame('programme_id=row.programme', $row['data-jcb-cascade-filters']);
		$this->assertSame('hide_preset', $row['data-jcb-modal-filter-visibility']);
		$this->assertArrayNotHasKey('unique_in_subform', $row);
		$this->assertSame($configured['urlSelect'], $row['urlSelect']);

		$subject->prepare($configured, false);
		$this->assertArrayNotHasKey('data-jcb-unique-in-subform', $configured);
		$this->assertSame($row['data-jcb-cascade-filters'], $configured['data-jcb-cascade-filters']);
		$this->assertSame($row['data-jcb-modal-filters'], $configured['data-jcb-modal-filters']);
		$this->assertSame('slot-2', $configured['data-jcb-source-levels']);

		$defaults = ['name' => 'student', 'unique_in_subform' => 'false', 'modal_filter_visibility' => 'show'];
		$subject->prepare($defaults, true);
		$this->assertSame(['name' => 'student'], $defaults);
	}

	/**
	 * A preset and required dependency cannot claim the same target.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testPrepareRejectsDuplicateTargetBindings(): void
	{
		$subject = new ModalSelect($this->createStub(Structure::class), new ContentMulti());
		$field = ['name' => 'student', 'modal_filters' => 'school=form.school', 'cascade_filters' => 'school=row.school'];

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage("target filter 'school' is mapped more than once");
		$subject->prepare($field, true);
	}

	/**
	 * URLs define the component and plural/singular views and custom keys request one override.
	 *
	 * @return  void
	 * @since   6.1.6
	 */
	public function testExtractPersistsResolvedMetadataAndBuildsCustomKeyOverrideOnce(): void
	{
		$structure = $this->createMock(Structure::class);
		$structure->expects($this->exactly(2))
			->method('build')
			->willReturn(true);
		$content = new ContentMulti();
		$subject = new ModalSelect($structure, $content);
		$attributes = [
			'urlSelect' => 'index.php?option=com_catalog&view=products',
			'urlEdit' => 'index.php?option=com_catalog&view=product',
			'urlNew' => 'index.php?option=com_catalog&view=product',
			'hint' => 'Choose a product',
			'titleSelect' => 'Select Product',
			'iconSelect' => 'box',
			'sql_title_table' => '#__catalog_product',
			'sql_title_key' => 'guid',
			'sql_title_column' => 'name'
		];

		$first = $subject->extract($attributes);
		$second = $subject->extract($attributes);

		$this->assertSame($first, $second);
		$this->assertSame('com_catalog', $first['component']);
		$this->assertSame('product', $first['view']);
		$this->assertSame('products', $first['views']);
		$this->assertSame('guid', $first['id']);
		$this->assertSame('name', $first['text']);
		$this->assertSame('guid', $content->get('product|SQL_TITLE_KEY'));
		$this->assertSame('name', $content->get('product|SQL_TITLE_COLUMN'));
		$this->assertSame('blabla', $content->get('fieldmodalselect_override|BLABLA'));
	}

	/**
	 * The table name supplies a singular view when edit/new URLs do not.
	 *
	 * @return  void
	 * @since   6.1.6
	 */
	public function testExtractFallsBackToTableViewAndSafeDefaults(): void
	{
		$structure = $this->createMock(Structure::class);
		$structure->expects($this->never())->method('build');
		$content = new ContentMulti();
		$subject = new ModalSelect($structure, $content);

		$result = $subject->extract(['sql_title_table' => '#__shop_order']);

		$this->assertSame('order', $result['view']);
		$this->assertSame('error', $result['component']);
		$this->assertSame('error', $result['views']);
		$this->assertSame('id', $result['id']);
		$this->assertSame('id', $result['text']);
		$this->assertSame('id', $content->get('order|SQL_TITLE_KEY'));
		$this->assertSame('id', $content->get('order|SQL_TITLE_COLUMN'));
	}
}
