<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class ReferralLobbyTrackingUiTest extends TestCase
{
	public function testSecondaryLobbyPagesHookCaptureAndSkipOwners(): void
	{
		$src = file_get_contents(__DIR__ . '/../../includes/pages/login/AbstractLoginPage.php');
		$this->assertIsString($src);
		$this->assertStringContainsString('captureIncomingLobbyTracking', $src);
		$this->assertStringContainsString('lobbyPageOwnsCapture', $src);
		$this->assertStringContainsString('hasIncomingTrackingParameters', $src);
		$this->assertStringContainsString('footerRegisterUrl', $src);
	}

	public function testGameRaportCapturesIncomingTrackingForGuests(): void
	{
		$src = file_get_contents(__DIR__ . '/../../includes/pages/game/ShowRaportPage.php');
		$this->assertIsString($src);
		$this->assertStringContainsString('capturePublicReportIfNeeded', $src);
		$this->assertStringContainsString('hasIncomingTrackingParameters', $src);

		$common = file_get_contents(__DIR__ . '/../../includes/common.php');
		$this->assertIsString($common);
		$this->assertStringContainsString('$_GET[\'page\']=="raport"', $common);
		$this->assertStringContainsString('count($_GET)>=2', $common);
	}

	public function testIndexAliasRedirectPreservesTrackingParams(): void
	{
		$src = file_get_contents(__DIR__ . '/../../index.php');
		$this->assertIsString($src);
		$this->assertStringContainsString('loginAliasRedirectTarget', $src);
		$this->assertStringContainsString('relativeLoginUrlWithIncomingTracking', $src);
		$this->assertStringContainsString('ReferralCaptureService::requestBag()', $src);
		$this->assertStringContainsString("header('Location: '.\$aliasTarget, true, 301);", $src);
		$this->assertDoesNotMatchRegularExpression('/header\(\s*[\'"]Location:\s*https?:/i', $src);

		$disclaimer = file_get_contents(__DIR__ . '/../../includes/pages/login/ShowDisclaimerPage.php');
		$this->assertIsString($disclaimer);
		$this->assertStringContainsString('relativeLoginUrlWithIncomingTracking', $disclaimer);
		$this->assertStringContainsString("header('Location: '.\$location, true, 301);", $disclaimer);
	}

	public function testCombatReportRedirectPreservesTrackingParams(): void
	{
		$src = file_get_contents(__DIR__ . '/../../CombatReport.php');
		$this->assertIsString($src);
		$this->assertStringContainsString('ReferralCaptureService::requestBag()', $src);
		$this->assertStringContainsString("\$query['ref']", $src);
		$this->assertStringContainsString("\$query['src']", $src);
		$this->assertStringContainsString("HTTP::redirectTo('game.php?'", $src);
		$this->assertDoesNotMatchRegularExpression('/redirectTo\([\'"]https?:/i', $src);
	}

	public function testOverviewAssignsCanonicalReferralLink(): void
	{
		$page = file_get_contents(__DIR__ . '/../../includes/pages/game/ShowOverviewPage.php');
		$tpl = file_get_contents(__DIR__ . '/../../styles/templates/game/page.overview.default.tpl');
		$this->assertIsString($page);
		$this->assertIsString($tpl);
		$this->assertStringContainsString('settingsShareUrl', $page);
		$this->assertStringContainsString('{$referralLink|escape}', $tpl);
		$this->assertStringNotContainsString('index.php?ref={$userid}', $tpl);
	}

	public function testSettingsBannerUsesCanonicalReferralLink(): void
	{
		$tpl = file_get_contents(__DIR__ . '/../../styles/templates/game/page.settings.default.tpl');
		$this->assertIsString($tpl);
		$this->assertStringContainsString('{$referralLink|escape:\'html\'}', $tpl);
		$this->assertStringNotContainsString('index.php?ref={$userid}', $tpl);
	}

	public function testReferralStatsDashboardUsesCanonicalShareUrl(): void
	{
		$src = file_get_contents(__DIR__ . '/../../includes/classes/ReferralStatsService.php');
		$this->assertIsString($src);
		$this->assertStringContainsString('ReferralCaptureService::settingsShareUrl', $src);
		$this->assertStringNotContainsString("index.php?ref=", $src);
	}
}
