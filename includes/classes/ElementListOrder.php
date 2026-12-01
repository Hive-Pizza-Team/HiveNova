<?php

namespace HiveNova\Core;

/**
 * Presentation ordering for buildings / research / shipyard element lists.
 */
class ElementListOrder
{
	/**
	 * Put requirement-unlocked rows first; keep relative order within each group.
	 *
	 * @param array<int|string, array{techAccessible?: bool|int|string|null}> $list
	 * @return array<int|string, array{techAccessible?: bool|int|string|null}>
	 */
	public static function unlockedFirst(array $list): array
	{
		$unlocked = array();
		$locked = array();

		foreach ($list as $key => $element) {
			if (!empty($element['techAccessible'])) {
				$unlocked[$key] = $element;
			} else {
				$locked[$key] = $element;
			}
		}

		return $unlocked + $locked;
	}
}
