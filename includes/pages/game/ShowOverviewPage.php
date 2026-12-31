<?php

namespace HiveNova\Page\Game;

use HiveNova\Core\Database;
use HiveNova\Core\DatabaseSeasonStore;
use HiveNova\Core\Config;
use HiveNova\Core\Cache;
use HiveNova\Core\HTTP;
use HiveNova\Core\Session;
use HiveNova\Core\SeasonService;
use HiveNova\Core\Universe;
use HiveNova\Core\BuildFunctions;
use HiveNova\Core\DirectiveService;
use HiveNova\Core\FlyingFleetsTable;
use HiveNova\Core\PlayerUtil;
use HiveNova\Core\AuthLevel;
use HiveNova\Core\ReferralCaptureService;

/**
 *  2Moons 
 *   by Jan-Otto Kröpke 2009-2016
 *
 * For the full copyright and license information, please view the LICENSE
 *
 * @package 2Moons
 * @author Jan-Otto Kröpke <slaver7@gmail.com>
 * @copyright 2009 Lucky
 * @copyright 2016 Jan-Otto Kröpke <slaver7@gmail.com>
 * @licence MIT
 * @version 1.8.0
 * @link https://github.com/jkroepke/2Moons
 */

class ShowOverviewPage extends AbstractGamePage
{
	public static $requireModule = 0;

	function __construct() 
	{
		parent::__construct();
	}
	
	private function GetTeamspeakData()
	{
		global $USER, $LNG;

		$config = Config::get();

		if ($config->ts_modon == 0)
		{
			return false;
		}
		
		Cache::get()->add('teamspeak', 'HiveNova\\Core\\Cache\\TeamspeakBuildCache');
		$tsInfo	= Cache::get()->getData('teamspeak', false);
		
		if(empty($tsInfo))
		{
			return array(
				'error'	=> $LNG['ov_teamspeak_not_online']
			);
		}

		$url = '';

		switch($config->ts_version)
		{
			case 2:
				$url = 'teamspeak://%s:%s?nickname=%s';
			break;
			case 3:
				$url = 'ts3server://%s?port=%d&amp;nickname=%s&amp;password=%s';
			break;
		}
		
		return array(
			'url'		=> sprintf($url, $config->ts_server, $config->ts_tcpport, $USER['username'], $tsInfo['password']),
			'current'	=> $tsInfo['current'],
			'max'		=> $tsInfo['maxuser'],
			'error'		=> false,
		);
	}

	private function GetFleets() {
		global $USER, $PLANET;
		$fleetTableObj = new FlyingFleetsTable;
		$fleetTableObj->setUser($USER['id']);
		$fleetTableObj->setPlanet($PLANET['id']);
		if ((($_COOKIE['hn_compact'] ?? '') === '1')) {
			$fleetTableObj->setCompactOmitTooltips(true);
		}
		return $fleetTableObj->renderTable();
	}

	/**
	 * Session-cached universe activity counts (15s), same pattern as attack-alert cache.
	 *
	 * @return array{0: int|string, 1: int|string}
	 */
	private function universeActivityCounts(int $universe): array
	{
		$session = Session::load();
		$cachedAt = isset($session->overviewActivityAt) ? (int) $session->overviewActivityAt : 0;
		if (
			$cachedAt > 0
			&& (TIMESTAMP - $cachedAt) < 15
			&& isset($session->overviewUsersOnline, $session->overviewFleetsOnline)
			&& (int) ($session->overviewActivityUni ?? 0) === $universe
		) {
			return [$session->overviewUsersOnline, $session->overviewFleetsOnline];
		}

		$usersOnline = Database::get()->selectSingle(
			'SELECT COUNT(*)
			FROM %%USERS%% WHERE universe = :universe AND onlinetime >= UNIX_TIMESTAMP(NOW() - INTERVAL 15 MINUTE)',
			array(':universe' => $universe)
		)['COUNT(*)'];

		$fleetsOnline = Database::get()->selectSingle(
			'SELECT COUNT(*)
			FROM %%FLEETS%% WHERE fleet_universe = :universe',
			array(':universe' => $universe)
		)['COUNT(*)'];

		$session->overviewUsersOnline = $usersOnline;
		$session->overviewFleetsOnline = $fleetsOnline;
		$session->overviewActivityAt = TIMESTAMP;
		$session->overviewActivityUni = $universe;

		return [$usersOnline, $fleetsOnline];
	}

	private function buildPlanetVizData($moonRow = null)
	{
		global $PLANET, $resource, $reslist, $THEME;

		$buildings = array();
		foreach ($reslist['build'] as $elementID) {
			$level = (int) $PLANET[$resource[$elementID]];
			if ($level > 0) {
				$buildings[$elementID] = $level;
			}
		}

		$fleet = array();
		foreach ($reslist['fleet'] as $elementID) {
			$count = (int) $PLANET[$resource[$elementID]];
			if ($count > 0) {
				$fleet[$elementID] = $count;
			}
		}

		$defense = array();
		foreach ($reslist['defense'] as $elementID) {
			$count = (int) $PLANET[$resource[$elementID]];
			if ($count > 0) {
				$defense[$elementID] = $count;
			}
		}

		$hasBuildingQueue = ($PLANET['b_building'] - TIMESTAMP) > 0;
		$hasHangarQueue = !empty($PLANET['b_hangar_id']);

		$moon = null;
		if ($PLANET['planet_type'] == 1 && !empty($moonRow)) {
			$moon = array(
				'id'       => (int) $moonRow['id'],
				'name'     => $moonRow['name'],
				'diameter' => (int) $moonRow['diameter'],
			);
		}

		return array(
			'shareIntel' => true,
			'texture'   => $PLANET['planet_type'] == 3 ? 'mond' : $PLANET['image'],
			'type'      => (int) $PLANET['planet_type'],
			'tempMin'   => (int) $PLANET['temp_min'],
			'tempMax'   => (int) $PLANET['temp_max'],
			'diameter'  => (int) $PLANET['diameter'],
			'fields'    => array(
				'current' => (int) $PLANET['field_current'],
				'max'     => (int) CalculateMaxPlanetFields($PLANET),
			),
			'galaxy'    => (int) $PLANET['galaxy'],
			'system'    => (int) $PLANET['system'],
			'planet'    => (int) $PLANET['planet'],
			'buildings' => $buildings,
			'fleet'     => $fleet,
			'defense'   => $defense,
			'queue'     => array(
				'building' => $hasBuildingQueue ? 1 : 0,
				'hangar'   => $hasHangarQueue ? 1 : 0,
			),
			'moon'      => $moon,
			'debris'    => array(
				'metal'   => (int) $PLANET['der_metal'],
				'crystal' => (int) $PLANET['der_crystal'],
			),
			'dpath'     => $THEME->getTheme(),
		);
	}
		
	function show()
	{
		global $LNG, $PLANET, $USER, $THEME;
		
		$AdminsOnline 	= array();
		$chatOnline 	= array();
		$AllPlanets		= array();
		$Moon 			= array();
		$RefLinks		= array();

        $db = Database::get();
		
		foreach($USER['PLANETS'] as $ID => $CPLANET)
		{		
			if ($ID == $PLANET['id'] || $CPLANET['planet_type'] == 3)
				continue;

			if (!empty($CPLANET['b_building']) && $CPLANET['b_building'] > TIMESTAMP) {
				$Queue				= safe_unserialize($CPLANET['b_building_id']);
				$BuildPlanet		= $LNG['tech'][$Queue[0][0]]." (".$Queue[0][1].")<br><span style=\"color:#7F7F7F;\">(".pretty_time($Queue[0][3] - TIMESTAMP).")</span>";
			} else {
				$BuildPlanet     = $LNG['ov_free'];
			}
			
			$AllPlanets[] = array(
				'id'	=> $CPLANET['id'],
				'name'	=> $CPLANET['name'],
				'image'	=> $CPLANET['image'],
				'build'	=> $BuildPlanet,
			);
		}
		
		if ($PLANET['id_luna'] != 0) {
			$sql = "SELECT id, name, diameter FROM %%PLANETS%% WHERE id = :lunaID;";
            $Moon = $db->selectSingle($sql, array(
                ':lunaID'   => $PLANET['id_luna']
            ));
        }
			
		if ($PLANET['b_building'] - TIMESTAMP > 0) {
			$Queue			= safe_unserialize($PLANET['b_building_id']);
			$buildInfo['buildings']	= array(
				'id'		=> $Queue[0][0],
				'level'		=> $Queue[0][1],
				'timeleft'	=> $PLANET['b_building'] - TIMESTAMP,
				'time'		=> $PLANET['b_building'],
				'starttime'	=> pretty_time($PLANET['b_building'] - TIMESTAMP),
			);
		}
		else {
			$buildInfo['buildings']	= false;
		}
		
		if (!empty($PLANET['b_hangar_id'])) {
			$Queue	= safe_unserialize($PLANET['b_hangar_id']);
			$time	= BuildFunctions::getBuildingTime($USER, $PLANET, $Queue[0][0]) * $Queue[0][1];
			$timeleft = max($time - $PLANET['b_hangar'], 0);
			if ($timeleft > 0) {
				$buildInfo['fleet']	= array(
					'id'		=> $Queue[0][0],
					'level'		=> $Queue[0][1],
					'timeleft'	=> $timeleft,
					'time'		=> $time,
					'endtime'	=> TIMESTAMP + $timeleft,
					'starttime'	=> pretty_time($timeleft),
				);
			}
		}
		else {
			$buildInfo['fleet']	= false;
		}
		
		if ($USER['b_tech'] - TIMESTAMP > 0) {
			$Queue			= safe_unserialize($USER['b_tech_queue']);
			$buildInfo['tech']	= array(
				'id'		=> $Queue[0][0],
				'level'		=> $Queue[0][1],
				'timeleft'	=> $USER['b_tech'] - TIMESTAMP,
				'time'		=> $USER['b_tech'],
				'starttime'	=> pretty_time($USER['b_tech'] - TIMESTAMP),
			);
		}
		else {
			$buildInfo['tech']	= false;
		}
		
		
		$sql = "SELECT id,username FROM %%USERS%% WHERE universe = :universe AND onlinetime >= :onlinetime AND authlevel >= :authlevel;";
        $onlineAdmins = $db->select($sql, array(
            ':universe'     => Universe::current(),
            ':onlinetime'   => TIMESTAMP-10*60,
            ':authlevel'    => AuthLevel::staffMinAuthlevel()
        ));

        foreach ($onlineAdmins as $AdminRow) {
			$AdminsOnline[$AdminRow['id']]	= $AdminRow['username'];
		}

		$Messages		= $USER['messages'];
		$config	= Config::get();

		// Referral list is only rendered when ref_active; skip the JOIN otherwise.
        if($config->ref_active)
		{
			$sql = "SELECT u.id, u.username, s.total_points FROM %%USERS%% as u
			LEFT JOIN %%STATPOINTS%% as s ON s.id_owner = u.id AND s.stat_type = '1' WHERE ref_id = :userID;";
			$RefLinksRAW = $db->select($sql, array(
				':userID'   => $USER['id']
			));
			foreach ($RefLinksRAW as $RefRow) {
				$RefLinks[$RefRow['id']]	= array(
					'username'	=> $RefRow['username'],
					'points'	=> min($RefRow['total_points'], $config->ref_minpoints)
				);
			}
		}

		$sql	= 'SELECT total_points, total_rank
		FROM %%STATPOINTS%%
		WHERE id_owner = :userId AND stat_type = :statType';

		$statData	= Database::get()->selectSingle($sql, array(
			':userId'	=> $USER['id'],
			':statType'	=> 1
		));

		if(!is_array($statData) || !isset($statData['total_rank']) || $statData['total_rank'] == 0) {
			$rankInfo	= "-";
		} else {
			$rankInfo	= sprintf($LNG['ov_userrank_info'], pretty_number($statData['total_points']), $LNG['ov_place'],
				$statData['total_rank'], $statData['total_rank'], $LNG['ov_of'], $config->users_amount);
		}
		
		$universe = Universe::current();
		[$usersOnline, $fleetsOnline] = $this->universeActivityCounts((int) $universe);

		$commanderBriefing = null;
		$commanderEnabled = defined('MODULE_COMMANDER') && isModuleAvailable(MODULE_COMMANDER);
		if ($commanderEnabled) {
			$this->tplObj->loadscript('commander-briefing.js');
			$commanderBriefing = DirectiveService::getBriefingData(
				(int) $USER['id'],
				(int) Universe::current(),
				$USER,
				$PLANET
			);
		}

		$this->tplObj->loadscript('overview.js');

		$seasonWipe = (new SeasonService(new DatabaseSeasonStore()))->overviewWipeCountdown($config);
		if (!empty($seasonWipe['show'])) {
			$seasonWipe['wipe_label'] = pretty_time((int) $seasonWipe['wipe_seconds']);
		}

		$this->assign(array(
			'rankInfo'					=> $rankInfo,
			'is_news'					=> $config->OverviewNewsFrame,
			'news'						=> makebr(htmlspecialchars((string) ($config->OverviewNewsText ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
			'seasonWipe'				=> $seasonWipe,
			'featBanner'				=> $this->featBannerAssign($config, $USER, $LNG),
			'usersOnline'				=> $usersOnline,
			'fleetsOnline'				=> $fleetsOnline,
			'planetname'				=> $PLANET['name'],
			'planetimage'				=> $PLANET['image'],
			'galaxy'					=> $PLANET['galaxy'],
			'system'					=> $PLANET['system'],
			'planet'					=> $PLANET['planet'],
			'planet_type'				=> $PLANET['planet_type'],
			'username'					=> $USER['username'],
			'userid'					=> $USER['id'],
			'buildInfo'					=> $buildInfo,
			'Moon'						=> $Moon,
			'fleets'					=> $this->GetFleets(),
			'AllPlanets'				=> $AllPlanets,
			'AdminsOnline'				=> $AdminsOnline,
			'teamspeakData'				=> $this->GetTeamspeakData(),
			'messages'					=> ($Messages > 0) ? (($Messages == 1) ? $LNG['ov_have_new_message'] : sprintf($LNG['ov_have_new_messages'], $Messages)): false,
			'planet_diameter'			=> pretty_number($PLANET['diameter']),
			'planet_field_current' 		=> $PLANET['field_current'],
			'planet_field_max' 			=> CalculateMaxPlanetFields($PLANET),
			'planet_temp_min' 			=> $PLANET['temp_min'],
			'planet_temp_max' 			=> $PLANET['temp_max'],
			'ref_active'				=> $config->ref_active,
			'referralLink'				=> ReferralCaptureService::settingsShareUrl(
				(int) $config->ref_active,
				(int) $USER['id'],
				PROTOCOL.HTTP_HOST.HTTP_ROOT
			),
			'ref_minpoints'				=> $config->ref_minpoints,
			'RefLinks'					=> $RefLinks,
			'chatOnline'				=> [],
			'servertime'				=> _date("M D d H:i:s", TIMESTAMP, $USER['timezone']),
			'path'						=> HTTP_PATH,
			'planetVizJson'				=> json_encode(
				$this->buildPlanetVizData(!empty($Moon) ? $Moon : null),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			),
			'planetVizEnabled'			=> str_contains($THEME->getTheme(), '/hive/'),
			'commanderEnabled'			=> $commanderEnabled,
			'commanderBriefing'			=> $commanderBriefing,
		));
		
		$this->display('page.overview.default.tpl');
	}
	
	function actions() 
	{
		global $LNG, $PLANET;

		$this->initTemplate();
		$this->setWindow('popup');

		$this->assign(array(
			'ov_security_confirm'		=> sprintf($LNG['ov_security_confirm'], $PLANET['name'].' ['.$PLANET['galaxy'].':'.$PLANET['system'].':'.$PLANET['planet'].']'),
		));
		$this->display('page.overview.actions.tpl');
	}
	
	function rename() 
	{
		global $LNG, $PLANET;

		$newname        = HTTP::_GP('name', '', UTF8_SUPPORT);
		if (!empty($newname))
		{
			if (!PlayerUtil::isNameValid($newname)) {
				$this->sendJSON(array('message' => $LNG['ov_newname_specialchar'], 'error' => true));
			} else {
				$db = Database::get();
                $sql = "UPDATE %%PLANETS%% SET name = :newName WHERE id = :planetID;";
                $db->update($sql, array(
                    ':newName'  => $newname,
                    ':planetID' => $PLANET['id']
                ));

                $this->sendJSON(array('message' => $LNG['ov_newname_done'], 'error' => false));
			}
		}
	}
	
	function delete() 
	{
		global $LNG, $PLANET, $USER;
		$password	= HTTP::_GP('password', '', true);
		
		if (!empty($password))
		{
            $db = Database::get();
            $sql = "SELECT COUNT(*) as state FROM %%FLEETS%% WHERE
                      (fleet_owner = :userID AND (fleet_start_id = :planetID OR fleet_start_id = :lunaID)) OR
                      (fleet_target_owner = :userID AND (fleet_end_id = :planetID OR fleet_end_id = :lunaID));";
            $IfFleets = $db->selectSingle($sql, array(
                ':userID'   => $USER['id'],
                ':planetID' => $PLANET['id'],
                ':lunaID'   => $PLANET['id_luna']
            ), 'state');
			
		if ($USER['b_tech_planet'] == $PLANET['id'] && !empty($USER['b_tech_queue'])) {
			$TechQueue = safe_unserialize($USER['b_tech_queue']);
			$NewCurrentQueue = array();
			foreach($TechQueue as $ID => $ListIDArray) {
				if ($ListIDArray[4] == $PLANET['id']) {
					$ListIDArray[4] = $USER['id_planet'];
					$NewCurrentQueue[] = $ListIDArray;
				}
			}
			
			$USER['b_tech_planet'] = $USER['id_planet'];
			$USER['b_tech_queue'] = serialize($NewCurrentQueue);
		}

			$sql	= 'SELECT COUNT(*) as state
						FROM %%PLANETS%%
						WHERE `id_owner`	= :userId
						AND `planet_type`	= :type
						AND `destruyed`		= :destroyed;';
			$currentPlanetCount	= $db->selectSingle($sql, array(
					':userId'		=> $USER['id'],
					':type'			=> 1,
					':destroyed'	=> 0
				), 'state');

			if ($IfFleets > 0) {
				$this->sendJSON(array('message' => $LNG['ov_abandon_planet_not_possible']));
			} elseif ($USER['id_planet'] == $PLANET['id'] && $currentPlanetCount == 1) {
				$this->sendJSON(array('message' => $LNG['ov_principal_planet_cant_abanone']));
			} elseif ($password != $PLANET['name']) {
				$this->sendJSON(array('message' => $LNG['ov_wrong_name']));
			} else {
                if($PLANET['planet_type'] == 1) {
                    $sql = "UPDATE %%PLANETS%% SET destruyed = :time WHERE id = :planetID;";
                    $db->update($sql, array(
                        ':time'   => TIMESTAMP+ 86400,
                        ':planetID' => $PLANET['id'],
                    ));
                    $sql = "DELETE FROM %%PLANETS%% WHERE id = :lunaID;";
                    $db->delete($sql, array(
                        ':lunaID' => $PLANET['id_luna']
                    ));

					if ($USER['id_planet'] == $PLANET['id']) {
						// set id_planet to next non-destroyed planet
						$sql	= "SELECT `id` FROM %%PLANETS%%
									WHERE `id_owner` = :userId
									AND `id` != :planetId
									AND `destruyed` = :destroyed
									LIMIT 1;";
						$NEXT_PLANET	= $db->selectSingle($sql, array(
							':userId'	=> $USER['id'],
							':planetId'	=> $PLANET['id'],
							':destroyed'=> 0
						));
						if (!is_array($NEXT_PLANET)) {
							$this->sendJSON(array('message' => $LNG['ov_abandon_planet_not_possible']));
						}

						$sql = "UPDATE %%USERS%% SET id_planet = :new_main_planet_id WHERE id = :userId;";
						$db->update($sql, array(
							':new_main_planet_id'   => $NEXT_PLANET['id'],
							':userId' => $USER['id'],
						));
						// refresh the page
						Session::load()->planetId     = $NEXT_PLANET['id'];
						\HiveNova\Core\FeatHooks::afterAbandonPlanet((int) $USER['universe'], (int) $USER['id'], true);
						$this->sendJSON(array('ok' => true, 'message' => $LNG['ov_planet_abandoned']));
					}
                } else {
                    $sql = "UPDATE %%PLANETS%% SET id_luna = 0 WHERE id_luna = :planetID;";
                    $db->update($sql, array(
                        ':planetID' => $PLANET['id'],
                    ));
                    $sql = "DELETE FROM %%PLANETS%% WHERE id = :planetID;";
                    $db->delete($sql, array(
                        ':planetID' => $PLANET['id'],
                    ));
                }

                Session::load()->planetId     = $USER['id_planet'];
				\HiveNova\Core\FeatHooks::afterAbandonPlanet((int) $USER['universe'], (int) $USER['id'], false);
				$this->sendJSON(array('ok' => true, 'message' => $LNG['ov_planet_abandoned']));
			}
		}
	}

	/**
	 * @param array<string, mixed> $USER
	 * @return array{show: bool, text: string}
	 */
	private function featBannerAssign(Config $config, array $USER, $LNG): array
	{
		if (!isModuleAvailable(MODULE_FEATS)) {
			return ['show' => false, 'text' => ''];
		}

		$key = (string) ($config->feat_banner_key ?? '');
		$userId = (int) ($config->feat_banner_user_id ?? 0);
		if ($key === '' || $userId <= 0) {
			return ['show' => false, 'text' => ''];
		}

		$username = Database::get()->selectSingle(
			'SELECT username FROM %%USERS%% WHERE id = :id;',
			[':id' => $userId],
			'username'
		);
		$player = is_string($username) && $username !== '' ? $username : '#' . $userId;
		$featName = $LNG[$key . '_name'] ?? $key;
		$text = sprintf($LNG['feat_banner_text'] ?? '%s claimed %s', $player, $featName);

		return ['show' => true, 'text' => $text];
	}
}
