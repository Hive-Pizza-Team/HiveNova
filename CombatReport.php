<?php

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

define('MODE', 'INGAME');
define('ROOT_PATH', str_replace('\\', '/',dirname(__FILE__)).'/');
set_include_path(ROOT_PATH);

require 'includes/common.php';

use HiveNova\Core\HTTP;
use HiveNova\Core\ReferralCaptureService;

$raportRaw = $_POST['raport'] ?? $_GET['raport'] ?? '';
$raport = is_string($raportRaw) || is_numeric($raportRaw) ? HTTP::_GP('raport', '') : '';

$query = [
	'page'   => 'raport',
	'raport' => $raport,
];
$tracking = ReferralCaptureService::requestBag();
if ($tracking['ref'] > 0) {
	$query['ref'] = $tracking['ref'];
}
$src = ReferralCaptureService::sanitizeSource($tracking['src']);
if ($src !== null) {
	$query['src'] = $src;
} else {
	$utm = ReferralCaptureService::sanitizeSource($tracking['utm_source']);
	if ($utm !== null) {
		$query['utm_source'] = $utm;
	}
}

HTTP::redirectTo('game.php?'.http_build_query($query));