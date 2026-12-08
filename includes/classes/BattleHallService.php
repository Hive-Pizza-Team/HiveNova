<?php

namespace HiveNova\Core;

/**
 * Battle hall TOPKB listing without correlated per-row subqueries.
 *
 * Names come from the fight snapshot on TOPKB_USERS. A deleted account
 * (no USERS row) still shows that snapshot. Live USERS.username is only
 * the fallback when the snapshot is empty. A side with no TOPKB_USERS
 * rows uses the names stored on the combat report, then the missing-player
 * label.
 */
class BattleHallService
{
	public const MISSING_NAME = '(deleted)';

	public function __construct(
		private readonly ?DatabaseInterface $db = null,
	) {
	}

	private function db(): DatabaseInterface
	{
		return $this->db ?? Database::get();
	}

	/**
	 * Top battles for a universe, names resolved in one join pass.
	 *
	 * @return list<array{result: string, time: int, units: float|int|string, rid: string, attacker: string, defender: string}>
	 */
	public function listTopBattles(int $universe, int $limit = 100, string $missingLabel = self::MISSING_NAME): array
	{
		$limit = max(1, min(100, $limit));
		$db = $this->db();

		$top = $db->select(
			'SELECT rid, units, result, time
			FROM %%TOPKB%%
			WHERE universe = :universe
			ORDER BY units DESC
			LIMIT ' . $limit,
			[':universe' => $universe]
		);

		if ($top === []) {
			return [];
		}

		$missingLabel = $this->normalizeMissingLabel($missingLabel);
		$namesByRid = $this->participantNames(array_column($top, 'rid'), $missingLabel);

		$out = [];
		foreach ($top as $row) {
			$rid = (string) $row['rid'];
			$sides = $namesByRid[$rid] ?? [
				'attacker' => $missingLabel,
				'defender' => $missingLabel,
			];
			$out[] = [
				'result'   => (string) $row['result'],
				'time'     => (int) $row['time'],
				'units'    => $row['units'],
				'rid'      => $rid,
				'attacker' => $sides['attacker'],
				'defender' => $sides['defender'],
			];
		}

		return $out;
	}


	/**
	 * Single TOPKB hall row by rid (any universe), with side names.
	 *
	 * @return array{result: string, time: int, units: float|int|string, rid: string, universe: int, attacker: string, defender: string}|null
	 */
	public function findByRid(string $rid): ?array
	{
		$rid = trim($rid);
		if ($rid === '') {
			return null;
		}

		$row = $this->db()->selectSingle(
			'SELECT rid, units, result, time, universe
			FROM %%TOPKB%%
			WHERE rid = :rid
			LIMIT 1',
			[':rid' => $rid]
		);
		if ($row === false || $row === null || $row === []) {
			return null;
		}

		$missingLabel = self::MISSING_NAME;
		$names = $this->participantNames([(string) $row['rid']], $missingLabel);
		$sides = $names[(string) $row['rid']] ?? [
			'attacker' => $missingLabel,
			'defender' => $missingLabel,
		];

		return [
			'result'   => (string) $row['result'],
			'time'     => (int) $row['time'],
			'units'    => $row['units'],
			'rid'      => (string) $row['rid'],
			'universe' => (int) $row['universe'],
			'attacker' => $sides['attacker'],
			'defender' => $sides['defender'],
		];
	}

	/**
	 * Attacker and defender labels for the given report ids.
	 *
	 * Each TOPKB_USERS row is kept even when its uid is gone from USERS
	 * (LEFT JOIN). Display order is snapshot username, then the live
	 * username, then $missingLabel. A side with no rows is filled from
	 * the combat report's stored player names, then $missingLabel.
	 *
	 * @param list<mixed> $rids
	 * @return array<string, array{attacker: string, defender: string}>
	 */
	public function participantNames(array $rids, string $missingLabel = self::MISSING_NAME): array
	{
		$rids = array_values(array_unique(array_filter(
			array_map('strval', $rids),
			static fn (string $rid): bool => $rid !== ''
		)));
		if ($rids === []) {
			return [];
		}

		$missingLabel = $this->normalizeMissingLabel($missingLabel);

		$db = $this->db();
		$quoted = [];
		foreach ($rids as $rid) {
			$quoted[] = $db->quote($rid);
		}
		$inList = implode(',', $quoted);

		$rows = $db->select(
			'SELECT tk.rid, tk.role, tk.uid, tk.username AS snapshot_name, u.username AS live_name
			FROM %%TOPKB_USERS%% tk
			LEFT JOIN %%USERS%% u ON u.id = tk.uid
			WHERE tk.rid IN (' . $inList . ')
			ORDER BY tk.rid, tk.role, tk.uid'
		);

		$grouped = [];
		foreach ($rows as $row) {
			$rid = (string) ($row['rid'] ?? '');
			$role = (int) ($row['role'] ?? 0);
			if ($rid === '' || ($role !== 1 && $role !== 2)) {
				continue;
			}
			$live = $row['live_name'] ?? null;
			$grouped[$rid][$role][] = [
				'uid'  => (int) ($row['uid'] ?? 0),
				'name' => $this->resolveDisplayName(
					isset($row['snapshot_name']) ? (string) $row['snapshot_name'] : '',
					$live === null ? null : (string) $live,
					$missingLabel
				),
			];
		}

		$out = [];
		$blankRids = [];
		foreach ($rids as $rid) {
			$attackers = $grouped[$rid][1] ?? [];
			$defenders = $grouped[$rid][2] ?? [];
			$out[$rid] = [
				'attacker' => $attackers === [] ? '' : $this->joinSide($attackers, $missingLabel),
				'defender' => $defenders === [] ? '' : $this->joinSide($defenders, $missingLabel),
			];
			if ($attackers === [] || $defenders === []) {
				$blankRids[] = $rid;
			}
		}

		if ($blankRids === []) {
			return $out;
		}

		$fromReports = $this->reportSideNames($blankRids);
		foreach ($blankRids as $rid) {
			if ($out[$rid]['attacker'] === '') {
				$recovered = $fromReports[$rid]['attacker'] ?? '';
				$out[$rid]['attacker'] = $recovered !== '' ? $recovered : $missingLabel;
			}
			if ($out[$rid]['defender'] === '') {
				$recovered = $fromReports[$rid]['defender'] ?? '';
				$out[$rid]['defender'] = $recovered !== '' ? $recovered : $missingLabel;
			}
		}

		return $out;
	}

	/**
	 * Names stored on the combat report for sides missing from TOPKB_USERS.
	 *
	 * @param list<string> $rids
	 * @return array<string, array{attacker: string, defender: string}>
	 */
	private function reportSideNames(array $rids): array
	{
		$db = $this->db();
		$quoted = [];
		foreach ($rids as $rid) {
			$quoted[] = $db->quote($rid);
		}

		$rows = $db->select(
			'SELECT rid, attacker, defender, raport
			FROM %%RW%%
			WHERE rid IN (' . implode(',', $quoted) . ')'
		);

		$out = [];
		foreach ($rows as $row) {
			$rid = (string) ($row['rid'] ?? '');
			if ($rid === '') {
				continue;
			}
			$players = $this->reportPlayers($row['raport'] ?? null);
			$out[$rid] = [
				'attacker' => $this->namesFromPlayerMap($players, (string) ($row['attacker'] ?? '')),
				'defender' => $this->namesFromPlayerMap($players, (string) ($row['defender'] ?? '')),
			];
		}

		return $out;
	}

	/**
	 * @return array<int|string, mixed>
	 */
	private function reportPlayers(mixed $raport): array
	{
		if (!is_string($raport) || $raport === '') {
			return [];
		}

		$combat = safe_unserialize($raport);
		if (!is_array($combat) || !isset($combat['players']) || !is_array($combat['players'])) {
			return [];
		}

		return $combat['players'];
	}

	/**
	 * @param array<int|string, mixed> $players
	 */
	private function namesFromPlayerMap(array $players, string $idList): string
	{
		$names = [];
		foreach (explode(',', $idList) as $rawId) {
			$id = (int) trim($rawId);
			if ($id <= 0) {
				continue;
			}
			$player = $players[$id] ?? $players[(string) $id] ?? null;
			if (!is_array($player)) {
				continue;
			}
			$name = trim((string) ($player['name'] ?? ''));
			if ($name !== '') {
				$names[] = $name;
			}
		}

		return implode(' & ', $names);
	}

	/**
	 * @param list<array{uid: int, name: string}> $participants
	 */
	private function joinSide(array $participants, string $missingLabel): string
	{
		usort($participants, static fn (array $a, array $b): int => $a['uid'] <=> $b['uid']);
		$names = [];
		foreach ($participants as $participant) {
			if ($participant['name'] !== '') {
				$names[] = $participant['name'];
			}
		}

		if ($names === []) {
			return $missingLabel;
		}

		return implode(' & ', $names);
	}

	private function normalizeMissingLabel(string $missingLabel): string
	{
		$missingLabel = trim($missingLabel);
		if ($missingLabel === '') {
			return self::MISSING_NAME;
		}

		return $missingLabel;
	}

	private function resolveDisplayName(?string $snapshot, ?string $live, string $missingLabel): string
	{
		$snapshotName = trim((string) $snapshot);
		if ($snapshotName !== '') {
			return $snapshotName;
		}
		$liveName = trim((string) $live);
		if ($liveName !== '') {
			return $liveName;
		}

		return $missingLabel;
	}
}
