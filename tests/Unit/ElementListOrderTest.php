<?php

declare(strict_types=1);

use HiveNova\Core\ElementListOrder;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../bootstrap.php';

class ElementListOrderTest extends TestCase
{
	public function test_unlocked_rows_come_before_locked_preserving_relative_order(): void
	{
		$list = array(
			106 => array('id' => 106, 'techAccessible' => false),
			108 => array('id' => 108, 'techAccessible' => true),
			109 => array('id' => 109, 'techAccessible' => false),
			110 => array('id' => 110, 'techAccessible' => true),
		);

		$ordered = ElementListOrder::unlockedFirst($list);

		$this->assertSame(array(108, 110, 106, 109), array_keys($ordered));
		$this->assertTrue($ordered[108]['techAccessible']);
		$this->assertFalse($ordered[106]['techAccessible']);
	}

	public function test_empty_list_is_unchanged(): void
	{
		$this->assertSame(array(), ElementListOrder::unlockedFirst(array()));
	}

	public function test_missing_tech_accessible_counts_as_locked(): void
	{
		$list = array(
			1 => array('id' => 1),
			2 => array('id' => 2, 'techAccessible' => true),
		);

		$this->assertSame(array(2, 1), array_keys(ElementListOrder::unlockedFirst($list)));
	}
}
