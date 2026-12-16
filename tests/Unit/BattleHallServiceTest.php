<?php

use HiveNova\Core\BattleHallService;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/RecordingDatabase.php';
require_once __DIR__ . '/../Support/SwapDatabaseInstance.php';

class BattleHallServiceTest extends TestCase
{
	use SwapDatabaseInstance;

	protected function tearDown(): void
	{
		$this->restoreDatabaseInstance();
		parent::tearDown();
	}

	public function testEmptyUniverseReturnsNoRowsAndSkipsNameQuery(): void
	{
		$db = new class extends RecordingDatabase {
			public int $selectCalls = 0;

			public function select($qry, array $params = array())
			{
				$this->selectCalls++;
				$this->selects[] = [$qry, $params];

				return [];
			}
		};
		$this->swapDatabaseInstance($db);

		$out = (new BattleHallService($db))->listTopBattles(1);

		$this->assertSame([], $out);
		$this->assertSame(1, $db->selectCalls);
		$this->assertStringContainsString('FROM %%TOPKB%%', $db->selects[0][0]);
		$this->assertStringNotContainsString('TOPKB_USERS', $db->selects[0][0]);
	}

	public function testAssemblesAttackerAndDefenderFromSingleJoinPass(): void
	{
		$db = new class extends RecordingDatabase {
			public function select($qry, array $params = array())
			{
				$this->selects[] = [$qry, $params];

				if (str_contains($qry, 'FROM %%TOPKB%%')) {
					return [
						[
							'rid'    => 'abc',
							'units'  => 5000,
							'result' => 'a',
							'time'   => 1700000000,
						],
						[
							'rid'    => 'def',
							'units'  => 1000,
							'result' => 'w',
							'time'   => 1700000100,
						],
					];
				}

				return [
					['rid' => 'abc', 'role' => 1, 'uid' => 2, 'snapshot_name' => 'Bob', 'live_name' => 'Robert'],
					['rid' => 'abc', 'role' => 1, 'uid' => 1, 'snapshot_name' => 'Alice', 'live_name' => 'Alice'],
					['rid' => 'abc', 'role' => 2, 'uid' => 3, 'snapshot_name' => '', 'live_name' => 'Carol'],
					['rid' => 'abc', 'role' => 9, 'uid' => 8, 'snapshot_name' => 'Ignored', 'live_name' => 'Ignored'],
					['rid' => 'def', 'role' => 1, 'uid' => 4, 'snapshot_name' => 'Dave', 'live_name' => null],
					['rid' => 'def', 'role' => 2, 'uid' => 5, 'snapshot_name' => 'Eve', 'live_name' => 'Eve'],
				];
			}

			public function quote($str)
			{
				return "'" . addslashes((string) $str) . "'";
			}
		};
		$this->swapDatabaseInstance($db);

		$out = (new BattleHallService($db))->listTopBattles(3, 50);

		$this->assertCount(2, $db->selects);
		$this->assertSame(3, $db->selects[0][1][':universe']);
		$this->assertStringContainsString('LIMIT 50', $db->selects[0][0]);
		$this->assertStringContainsString('ORDER BY units DESC', $db->selects[0][0]);
		$this->assertStringContainsString('FROM %%TOPKB_USERS%%', $db->selects[1][0]);
		$this->assertStringContainsString('LEFT JOIN %%USERS%%', $db->selects[1][0]);
		$this->assertStringNotContainsString('INNER JOIN', $db->selects[1][0]);
		$this->assertStringContainsString('tk.username AS snapshot_name', $db->selects[1][0]);
		$this->assertStringContainsString("'abc'", $db->selects[1][0]);
		$this->assertStringContainsString("'def'", $db->selects[1][0]);
		$this->assertStringNotContainsString('SELECT *', $db->selects[0][0]);

		$this->assertSame([
			[
				'result'   => 'a',
				'time'     => 1700000000,
				'units'    => 5000,
				'rid'      => 'abc',
				'attacker' => 'Alice & Bob',
				'defender' => 'Carol',
			],
			[
				'result'   => 'w',
				'time'     => 1700000100,
				'units'    => 1000,
				'rid'      => 'def',
				'attacker' => 'Dave',
				'defender' => 'Eve',
			],
		], $out);
	}

	public function testCapsLimitAt100(): void
	{
		$db = new class extends RecordingDatabase {
			public function select($qry, array $params = array())
			{
				$this->selects[] = [$qry, $params];

				return [];
			}
		};
		$this->swapDatabaseInstance($db);

		(new BattleHallService($db))->listTopBattles(1, 999);

		$this->assertStringContainsString('LIMIT 100', $db->selects[0][0]);
	}

	public function testFindByRidReturnsNullForUnknown(): void
	{
		$db = new class extends RecordingDatabase {
			public function selectSingle($qry, array $params = array(), $field = null)
			{
				$this->selectSingles[] = [$qry, $params];
				return [];
			}
		};
		$this->swapDatabaseInstance($db);
		$this->assertNull((new BattleHallService($db))->findByRid('missing'));
		$this->assertNull((new BattleHallService($db))->findByRid(''));
	}

	public function testFindByRidAssemblesSidesAndKeepsDeletedSnapshot(): void
	{
		$db = new class extends RecordingDatabase {
			public function selectSingle($qry, array $params = array(), $field = null)
			{
				return [
					'rid' => 'abc',
					'units' => 5000,
					'result' => 'a',
					'time' => 1700000000,
					'universe' => 1,
				];
			}
			public function select($qry, array $params = array())
			{
				return [
					['rid' => 'abc', 'role' => 1, 'uid' => 1, 'snapshot_name' => 'Alice', 'live_name' => 'Alice'],
					['rid' => 'abc', 'role' => 2, 'uid' => 2, 'snapshot_name' => 'Bob', 'live_name' => null],
				];
			}
			public function quote($str)
			{
				return "'" . addslashes((string) $str) . "'";
			}
		};
		$this->swapDatabaseInstance($db);
		$row = (new BattleHallService($db))->findByRid('abc');
		$this->assertSame('Alice', $row['attacker']);
		$this->assertSame('Bob', $row['defender']);
		$this->assertSame(1, $row['universe']);
	}

	public function testDeletedUserKeepsSnapshotName(): void
	{
		$db = new class extends RecordingDatabase {
			public function select($qry, array $params = array())
			{
				$this->selects[] = [$qry, $params];

				if (str_contains($qry, 'FROM %%TOPKB%%')) {
					return [
						[
							'rid'    => 'fight-1',
							'units'  => 9000,
							'result' => 'a',
							'time'   => 1700000200,
						],
						[
							'rid'    => 'fight-2',
							'units'  => 8000,
							'result' => 'r',
							'time'   => 1700000300,
						],
						[
							'rid'    => 'fight-3',
							'units'  => 7000,
							'result' => 'a',
							'time'   => 1700000400,
						],
					];
				}

				return [
					['rid' => '', 'role' => 1, 'uid' => 1, 'snapshot_name' => 'Skip', 'live_name' => 'Skip'],
					// Defender account was deleted; snapshot still has the fight name.
					['rid' => 'fight-1', 'role' => 1, 'uid' => 10, 'snapshot_name' => 'eco', 'live_name' => 'eco'],
					['rid' => 'fight-1', 'role' => 2, 'uid' => 404, 'snapshot_name' => 'SomePlayer', 'live_name' => null],
					// Snapshot empty, live account renamed away — use the current username.
					['rid' => 'fight-2', 'role' => 1, 'uid' => 11, 'snapshot_name' => '', 'live_name' => 'Current'],
					['rid' => 'fight-2', 'role' => 2, 'uid' => 12, 'snapshot_name' => 'OldName', 'live_name' => 'NewName'],
					// Both the snapshot and the user row are gone.
					['rid' => 'fight-3', 'role' => 1, 'uid' => 13, 'snapshot_name' => '   ', 'live_name' => null],
					['rid' => 'fight-3', 'role' => 2, 'uid' => 14, 'snapshot_name' => '', 'live_name' => ''],
				];
			}

			public function quote($str)
			{
				return "'" . addslashes((string) $str) . "'";
			}
		};
		$this->swapDatabaseInstance($db);

		$out = (new BattleHallService($db))->listTopBattles(1, 100, '(deleted)');

		$this->assertSame('eco', $out[0]['attacker']);
		$this->assertSame('SomePlayer', $out[0]['defender']);
		$this->assertSame('Current', $out[1]['attacker']);
		$this->assertSame('OldName', $out[1]['defender']);
		$this->assertSame('(deleted)', $out[2]['attacker']);
		$this->assertSame('(deleted)', $out[2]['defender']);
		$this->assertStringContainsString('LEFT JOIN %%USERS%%', $db->selects[1][0]);
		$this->assertStringNotContainsString('INNER JOIN', $db->selects[1][0]);

		$fallback = (new BattleHallService($db))->listTopBattles(1, 100, '   ');
		$this->assertSame(BattleHallService::MISSING_NAME, $fallback[2]['defender']);
	}

	/**
	 * Hall row with attackers but zero role=2 TOPKB_USERS rows (#561 / #824).
	 * joinSide must not leave the defender blank — reuse the missing-name label.
	 */
	public function testMissingDefenderRowsUsesMissingLabel(): void
	{
		$db = new class extends RecordingDatabase {
			public function select($qry, array $params = array())
			{
				$this->selects[] = [$qry, $params];

				if (str_contains($qry, 'FROM %%TOPKB%%')) {
					return [
						[
							'rid'    => 'hall-row-5',
							'units'  => 200347000,
							'result' => 'r',
							'time'   => 1700000500,
						],
					];
				}

				// Attackers present; no role=2 defender rows at all.
				return [
					['rid' => 'hall-row-5', 'role' => 1, 'uid' => 101, 'snapshot_name' => 'AttackerOne', 'live_name' => 'AttackerOne'],
					['rid' => 'hall-row-5', 'role' => 1, 'uid' => 102, 'snapshot_name' => 'AttackerTwo', 'live_name' => 'AttackerTwo'],
				];
			}

			public function quote($str)
			{
				return "'" . addslashes((string) $str) . "'";
			}
		};
		$this->swapDatabaseInstance($db);

		$out = (new BattleHallService($db))->listTopBattles(1, 100, '(deleted)');

		$this->assertSame('AttackerOne & AttackerTwo', $out[0]['attacker']);
		$this->assertSame('(deleted)', $out[0]['defender']);

		$custom = (new BattleHallService($db))->listTopBattles(1, 100, 'gone');
		$this->assertSame('gone', $custom[0]['defender']);
	}

	/**
	 * Symmetric case: defenders present, zero role=1 attacker rows (#561 / #824).
	 */
	public function testMissingAttackerRowsUsesMissingLabel(): void
	{
		$db = new class extends RecordingDatabase {
			public function select($qry, array $params = array())
			{
				$this->selects[] = [$qry, $params];

				if (str_contains($qry, 'FROM %%TOPKB%%')) {
					return [
						[
							'rid'    => 'no-attackers',
							'units'  => 111,
							'result' => 'a',
							'time'   => 1700000600,
						],
					];
				}

				return [
					['rid' => 'no-attackers', 'role' => 2, 'uid' => 201, 'snapshot_name' => 'DefenderOne', 'live_name' => 'DefenderOne'],
					['rid' => 'no-attackers', 'role' => 2, 'uid' => 202, 'snapshot_name' => 'DefenderTwo', 'live_name' => null],
				];
			}

			public function quote($str)
			{
				return "'" . addslashes((string) $str) . "'";
			}
		};
		$this->swapDatabaseInstance($db);

		$out = (new BattleHallService($db))->listTopBattles(1, 100, '(deleted)');

		$this->assertSame('(deleted)', $out[0]['attacker']);
		$this->assertSame('DefenderOne & DefenderTwo', $out[0]['defender']);
	}

	public function testFindByRidUsesMissingLabelWhenSideHasNoRows(): void
	{
		$db = new class extends RecordingDatabase {
			public function selectSingle($qry, array $params = array(), $field = null)
			{
				return [
					'rid' => 'solo-side',
					'units' => 42,
					'result' => 'a',
					'time' => 1700000700,
					'universe' => 1,
				];
			}

			public function select($qry, array $params = array())
			{
				return [
					['rid' => 'solo-side', 'role' => 1, 'uid' => 1, 'snapshot_name' => 'OnlyAttacker', 'live_name' => 'OnlyAttacker'],
				];
			}

			public function quote($str)
			{
				return "'" . addslashes((string) $str) . "'";
			}
		};
		$this->swapDatabaseInstance($db);

		$row = (new BattleHallService($db))->findByRid('solo-side');
		$this->assertSame('OnlyAttacker', $row['attacker']);
		$this->assertSame(BattleHallService::MISSING_NAME, $row['defender']);
	}

	public function testMissingSideUsesReportNameThenDeletedLabel(): void
	{
		$withDefender = serialize([
			'players' => [
				10 => ['name' => 'crazyphantombr'],
				11 => ['name' => 'vanen3'],
				404 => ['name' => 'SomePlayer'],
			],
		]);
		$attackerOnly = serialize([
			'players' => [
				20 => ['name' => 'Solo'],
			],
		]);

		$db = new class($withDefender, $attackerOnly) extends RecordingDatabase {
			public function __construct(
				private string $withDefender,
				private string $attackerOnly,
			) {
			}

			public function select($qry, array $params = array())
			{
				$this->selects[] = [$qry, $params];

				if (str_contains($qry, 'FROM %%TOPKB%%')) {
					return [
						['rid' => 'no-defender-rows', 'units' => 9000, 'result' => 'a', 'time' => 1700000500],
						['rid' => 'no-report', 'units' => 8000, 'result' => 'r', 'time' => 1700000600],
						['rid' => 'blank-report-name', 'units' => 7000, 'result' => 'a', 'time' => 1700000700],
					];
				}

				if (str_contains($qry, 'FROM %%RW%%')) {
					return [
						[
							'rid' => 'no-defender-rows',
							'attacker' => '10,11',
							'defender' => '404',
							'raport' => $this->withDefender,
						],
						[
							'rid' => 'blank-report-name',
							'attacker' => '20',
							'defender' => '21',
							'raport' => $this->attackerOnly,
						],
					];
				}

				return [
					['rid' => 'no-defender-rows', 'role' => 1, 'uid' => 11, 'snapshot_name' => 'vanen3', 'live_name' => null],
					['rid' => 'no-defender-rows', 'role' => 1, 'uid' => 10, 'snapshot_name' => 'crazyphantombr', 'live_name' => 'crazyphantombr'],
					['rid' => 'blank-report-name', 'role' => 1, 'uid' => 20, 'snapshot_name' => '', 'live_name' => null],
				];
			}

			public function quote($str)
			{
				return "'" . addslashes((string) $str) . "'";
			}
		};
		$this->swapDatabaseInstance($db);

		$out = (new BattleHallService($db))->listTopBattles(1);

		$this->assertSame('crazyphantombr & vanen3', $out[0]['attacker']);
		$this->assertSame('SomePlayer', $out[0]['defender']);
		$this->assertSame('(deleted)', $out[1]['attacker']);
		$this->assertSame('(deleted)', $out[1]['defender']);
		$this->assertSame('(deleted)', $out[2]['attacker']);
		$this->assertSame('(deleted)', $out[2]['defender']);

		$rwQuery = $db->selects[2][0];
		$this->assertStringContainsString('FROM %%RW%%', $rwQuery);
		$this->assertStringContainsString("'no-defender-rows'", $rwQuery);
		$this->assertStringContainsString("'no-report'", $rwQuery);
		$this->assertStringContainsString("'blank-report-name'", $rwQuery);
		$this->assertStringNotContainsString('SELECT *', $rwQuery);
	}
}
