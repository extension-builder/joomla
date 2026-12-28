<?php
/**
 * @package    Joomla.Component.Builder.Tests
 *
 * @created    5th December 2026
 * @author     Llewellyn van der Merwe <https://dev.vdm.io>
 * @git        Joomla Component Builder <https://git.vdm.dev/joomla/Component-Builder>
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace VDM\Joomla\Tests\Componentbuilder\Compiler\Builder;


use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use VDM\Joomla\Componentbuilder\Compiler\Builder\ModalSelect;


/**
 * Source ownership and target-list registration for generated modal selectors.
 *
 * @since  6.3.0
 */
#[CoversClass(ModalSelect::class)]
final class ModalSelectTest extends TestCase
{
	/**
	 * A nested picker resolves all three scopes, with filter and key unions per local target.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testNestedScopesRegisterKeysFilterShapesAndFormOwners(): void
	{
		$registry = new ModalSelect();
		$form = <<<'XML'
<fieldset>
	<field name="tag" type="list" multiple="true" />
	<field name="cohorts" type="subform" multiple="true"><form>
		<field name="campus" type="text" />
		<field name="enrolments" type="subform" multiple="true"><form>
			<field name="campus" type="text" />
			<field name="student" type="ModalSelect" data-jcb-field="student" data-jcb-key="guid" data-jcb-source-levels="slot-3"
				urlSelect="index.php?option=com_###component###&amp;view=students&amp;titleKey=guid"
				data-jcb-modal-filters="tags=form.tag,main_campus=parent.campus"
				data-jcb-cascade-filters="campus=row.campus" />
		</form></field>
	</form></field>
</fieldset>
XML;
		$compiled = $registry->validateForm('course', $form, 'school');
		$this->assertSame(str_replace(' data-jcb-source-levels="slot-3"', '', $form), $compiled);
		$this->assertTrue($registry->get('forms.course'));
		$this->assertSame(['guid' => 'guid'], $registry->get('targets.students.keys'));
		$this->assertSame(['tags' => 'tags', 'main_campus' => 'main_campus', 'campus' => 'campus'], $registry->get('targets.students.filters'));
		$this->assertSame(['tags' => 'tags'], $registry->get('targets.students.multiple'));

		$field = '<field type="ModalSelect" name="person" data-jcb-field="person" data-jcb-key="id"'
			. ' data-jcb-modal-filter-visibility="hide_preset" urlSelect="index.php?option=com_school&amp;view=students" />';
		$registry->validateForm('register', $field, 'school');
		$this->assertTrue($registry->get('forms.register'));
		$this->assertSame(['guid' => 'guid', 'id' => 'id'], $registry->get('targets.students.keys'));

		$foreign = new ModalSelect();
		$foreign->validateForm('register', $field, 'another');
		$this->assertTrue($foreign->get('forms.register'));
		$this->assertFalse($foreign->exists('targets.students'));
	}

	/**
	 * A row mapping also resolves siblings in a standalone form and its named groups.
	 *
	 * @return  void
	 *
	 * @since   6.3.0
	 */
	public function testNonRepeatingRowScopesResolveTheNearestSourceAndItsExactGroup(): void
	{
		$form = <<<'XML'
<fieldset>
	<field type="text" name="country"/>
	<field type="text" name="language"/>
	<field type="ModalSelect" name="state" data-jcb-field="state" data-jcb-key="id" data-jcb-source-levels="slot-1"
		urlSelect="index.php?option=com_school&amp;view=states" data-jcb-cascade-filters="country=row.country"/>
	<fields name="address">
		<field type="list" name="country" multiple="true"/>
		<field type="text" name="state"/>
		<field type="subform" name="location"><form>
			<field type="text" name="district"/>
			<field type="ModalSelect" name="city" data-jcb-field="city" data-jcb-key="id" data-jcb-source-levels="slot-2"
				urlSelect="index.php?option=com_school&amp;view=cities"
				data-jcb-modal-filters="district=row.district,country=row.country,language=row.language,home_country=form.country"
				data-jcb-cascade-filters="state=row.state"/>
		</form></field>
	</fields>
</fieldset>
XML;
		$registry = new ModalSelect();
		$xml = $registry->validateForm('address', $form, 'school');
		$this->assertSame(str_replace(
			[' data-jcb-source-levels="slot-1"', ' data-jcb-source-levels="slot-2"'],
			['', ' data-jcb-source-levels="country:1,language:2,state:1"'],
			$form
		), $xml);
		$this->assertTrue($registry->get('forms.address'));
		$this->assertSame(['country' => 'country'], $registry->get('targets.states.filters'));
		$this->assertSame(['country' => 'country'], $registry->get('targets.cities.multiple'));
	}

	/**
	 * A parent mapping requires an enclosing repeatable row even on a standalone form.
	 *
	 * @return  void
	 *
	 * @since   6.3.0
	 */
	public function testParentScopeCannotBorrowAStandaloneSibling(): void
	{
		$form = '<field type="text" name="country"/>'
			. '<field type="ModalSelect" name="state" data-jcb-field="state" data-jcb-key="id"'
			. ' data-jcb-cascade-filters="country=parent.country"/>';
		$registry = new ModalSelect();
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("expected one source for 'parent.country', found 0");
		$registry->validateForm('address', $form, 'school');
	}

	/**
	 * Nonrepeatable groups keep their precise name prefixes inside each repeatable scope.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testStaticGroupsPreferAdjacentFieldsAndCanFallBackToTheRepeatingOwner(): void
	{
		$form = <<<'XML'
<fieldset>
	<field type="text" name="campus"/>
	<fields name="metadata"><field type="text" name="campus"/></fields>
	<field name="groups" type="subform" multiple="true"><form>
		<field name="campus" type="list" multiple="true"/>
		<field name="other" type="text"/>
		<field name="details" type="subform"><form>
			<field name="campus" type="text"/>
			<field name="state" type="ModalSelect" data-jcb-field="state" data-jcb-key="id" data-jcb-source-levels="slot-1"
				urlSelect="index.php?option=com_school&amp;view=states" data-jcb-modal-filters="campus=row.campus,other=row.other"/>
			<field name="children" type="subform" multiple="true"><form>
				<field name="city" type="ModalSelect" data-jcb-field="city" data-jcb-key="id" data-jcb-source-levels="slot-2"
					urlSelect="index.php?option=com_school&amp;view=cities" data-jcb-cascade-filters="campus=parent.campus,root=form.campus,other=parent.other"/>
			</form></field>
		</form></field>
	</form></field>
</fieldset>
XML;
		$registry = new ModalSelect();
		$xml = $registry->validateForm('enrolment', $form, 'school');
		$this->assertSame(2, substr_count($xml, 'data-jcb-source-levels="other:1"'));
		$this->assertStringNotContainsString('slot-', $xml);
		$this->assertSame($form, str_replace(
			['data-jcb-field="state" data-jcb-key="id" data-jcb-source-levels="other:1"', 'data-jcb-field="city" data-jcb-key="id" data-jcb-source-levels="other:1"'],
			['data-jcb-field="state" data-jcb-key="id" data-jcb-source-levels="slot-1"', 'data-jcb-field="city" data-jcb-key="id" data-jcb-source-levels="slot-2"'],
			$xml
		));
		$this->assertSame(['campus' => 'campus', 'other' => 'other'], $registry->get('targets.states.filters'));
		$this->assertSame(['campus' => 'campus', 'root' => 'root', 'other' => 'other'], $registry->get('targets.cities.filters'));
		$this->assertFalse($registry->exists('targets.states.multiple'));
		$this->assertFalse($registry->exists('targets.cities.multiple'));
	}

	/**
	 * A nested single-valued subform cannot supply a top-level form field.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testFormScopeCannotEnterAnUnrelatedStaticGroup(): void
	{
		$registry = new ModalSelect();
		$form = '<field type="subform" name="group"><form><field name="campus" type="text"/></form></field>'
			. '<field name="student" type="ModalSelect" data-jcb-key="id" data-jcb-field="student" data-jcb-modal-filters="campus=form.campus"/>';
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("expected one source for 'form.campus', found 0");
		$registry->validateForm('register', $form, 'school');
	}

	/**
	 * Missing siblings cannot borrow a similarly named control from a different row owner.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testIndependentRepeatingGroupsDoNotSupplySiblingFields(): void
	{
		$registry = new ModalSelect();
		$form = '<field name="a" type="subform" multiple="true"><form><field name="campus" type="text"/></form></field>'
			. '<field name="b" type="subform" multiple="true"><form><field name="student" type="ModalSelect" data-jcb-key="id"'
			. ' data-jcb-field="student" data-jcb-modal-filters="campus=row.campus"/></form></field>';
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("expected one source for 'row.campus', found 0");
		$registry->validateForm('register', $form, 'school');
	}

	/**
	 * Cyclic required dependencies cannot produce a valid ordering for cascade propagation.
	 *
	 * @return  void
	 * @since   6.3.0
	 */
	public function testCircularDependenciesFailWithoutPublishingPartialMetadata(): void
	{
		$registry = new ModalSelect();
		$form = '<field name="a" type="ModalSelect" data-jcb-key="id" data-jcb-field="a" data-jcb-cascade-filters="b=form.b"/>'
			. '<field name="b" type="ModalSelect" data-jcb-key="id" data-jcb-field="b" data-jcb-cascade-filters="a=form.a"/>';
		try
		{
			$registry->validateForm('register', $form, 'school');
			self::fail('A circular cascade was accepted.');
		}
		catch (InvalidArgumentException $error)
		{
			$this->assertStringContainsString('circular cascade', $error->getMessage());
			$this->assertFalse($registry->exists('forms.register'));
		}
	}
}
