<?php

declare(strict_types=1);

use HiveNova\Core\PublicSeo;
use HiveNova\Core\ReferralCaptureService;
use PHPUnit\Framework\TestCase;

class ReferralPublicCtaTrackingTest extends TestCase
{
	public function testBattleHallCtaKeepsVisitorRefAndSrcFromQuery(): void
	{
		$this->assertSame(
			'https://moonsiege.com/?ref=3&src=x',
			ReferralCaptureService::visitorSignupCtaUrl(
				['ref' => 3, 'src' => 'x'],
				[],
				'battlehall'
			)
		);
	}

	public function testBattleReportCtaKeepsVisitorRefAndSrcFromCookies(): void
	{
		$this->assertSame(
			'https://moonsiege.com/?ref=9&src=email',
			ReferralCaptureService::visitorSignupCtaUrl(
				[],
				[
					ReferralCaptureService::COOKIE_REF => '9',
					ReferralCaptureService::COOKIE_SRC => 'email',
				],
				'battlereport'
			)
		);
	}

	public function testCtaUsesCapturePriorityForRefAndSource(): void
	{
		$this->assertSame(
			'https://moonsiege.com/?ref=7&src=discord',
			ReferralCaptureService::visitorSignupCtaUrl(
				['ref' => 7, 'referralID' => 99, 'src' => 'Discord', 'utm_source' => 'peakd'],
				[
					ReferralCaptureService::COOKIE_REF => '3',
					ReferralCaptureService::COOKIE_SRC => 'email',
				],
				'battlehall'
			)
		);
		$this->assertSame(
			'https://moonsiege.com/?ref=3&src=peakd',
			ReferralCaptureService::visitorSignupCtaUrl(
				['referralID' => 99, 'utm_source' => 'PeakD'],
				[ReferralCaptureService::COOKIE_REF => '3'],
				'battlehall'
			)
		);
	}

	public function testCtaFallsBackToSignupRefAndPageSourceWhenVisitorHasNone(): void
	{
		$this->assertSame(
			'https://moonsiege.com/?ref=1&src=battlehall',
			ReferralCaptureService::visitorSignupCtaUrl(
				['ref' => 0, 'referralID' => 0, 'src' => '', 'utm_source' => ''],
				[],
				'battlehall'
			)
		);
		$this->assertSame(
			'https://moonsiege.com/?ref='.PublicSeo::SIGNUP_REF.'&src=battlereport',
			ReferralCaptureService::visitorSignupCtaUrl([], [], 'battlereport', PublicSeo::SIGNUP_REF)
		);
		$this->assertSame(
			PublicSeo::CANONICAL_BASE.'?ref='.PublicSeo::SIGNUP_REF.'&src=battlereport',
			ReferralCaptureService::visitorSignupCtaUrl([], [], 'battlereport')
		);
	}

	public function testCtaKeepsVisitorRefWhenSourceIsMissingAndViceVersa(): void
	{
		$this->assertSame(
			'https://moonsiege.com/?ref=3&src=battlehall',
			ReferralCaptureService::visitorSignupCtaUrl(['ref' => 3], [], 'battlehall')
		);
		$this->assertSame(
			'https://moonsiege.com/?ref=1&src=x',
			ReferralCaptureService::visitorSignupCtaUrl(['src' => 'x'], [], 'battlehall')
		);
	}

	public function testGuestPlayMoonUrlDefaultsToCanonicalBattlereportCta(): void
	{
		$this->assertSame(
			'https://moonsiege.com/?ref=12&src=discord',
			ReferralCaptureService::visitorSignupCtaUrl(
				[],
				[
					ReferralCaptureService::COOKIE_REF => '12',
					ReferralCaptureService::COOKIE_SRC => 'discord',
				],
				'battlereport',
				PublicSeo::SIGNUP_REF
			)
		);
		$this->assertStringStartsWith(
			PublicSeo::CANONICAL_BASE,
			ReferralCaptureService::visitorSignupCtaUrl([], [], 'battlereport')
		);
	}

	public function testNavigationLinksStayCanonicalWithoutVisitorTracking(): void
	{
		$hall = PublicSeo::canonicalUrl(PublicSeo::CANONICAL_BASE, 'battleHall', 'en');
		$report = PublicSeo::battleReportUrl(PublicSeo::CANONICAL_BASE, 'abc123', 'en');

		$this->assertSame($hall, ReferralCaptureService::urlWithVisitorTracking($hall, [], []));
		$this->assertSame($report, ReferralCaptureService::urlWithVisitorTracking($report, [], []));
		$this->assertSame(
			'https://moonsiege.com/index.php?page=battleHall',
			ReferralCaptureService::urlWithVisitorTracking($hall, ['ref' => 0, 'src' => ''], [])
		);
		$this->assertStringNotContainsString('ref=', $hall);
		$this->assertStringNotContainsString('src=', $report);
	}

	public function testNavigationLinksForwardSanitizedVisitorTrackingWhenPresent(): void
	{
		$report = PublicSeo::battleReportUrl(PublicSeo::CANONICAL_BASE, 'abc123', 'en');
		$hall = PublicSeo::canonicalUrl(PublicSeo::CANONICAL_BASE, 'battleHall', 'de');

		$this->assertSame(
			'https://moonsiege.com/index.php?page=battle&rid=abc123&ref=3&src=x',
			ReferralCaptureService::urlWithVisitorTracking(
				$report,
				['ref' => 3, 'src' => 'X!'],
				[]
			)
		);
		$this->assertSame(
			'https://moonsiege.com/index.php?page=battleHall&lang=de&ref=9&src=email',
			ReferralCaptureService::urlWithVisitorTracking(
				$hall,
				[],
				[
					ReferralCaptureService::COOKIE_REF => '9',
					ReferralCaptureService::COOKIE_SRC => 'email',
				]
			)
		);
		$this->assertSame(
			'https://moonsiege.com/index.php?page=battle&rid=abc123&src=peakd',
			ReferralCaptureService::urlWithVisitorTracking(
				$report,
				['utm_source' => 'PeakD'],
				[]
			)
		);
		$this->assertSame('', ReferralCaptureService::urlWithVisitorTracking('', ['ref' => 3], []));
	}

	public function testCanonicalSeoHelpersStillStripTrackingParams(): void
	{
		$this->assertSame(
			'https://moonsiege.com/index.php?page=battleHall',
			PublicSeo::canonicalUrl(PublicSeo::CANONICAL_BASE, 'battleHall', 'en', 'en', [
				'ref' => 3,
				'src' => 'x',
			])
		);
		$this->assertSame(
			'https://moonsiege.com/index.php?page=battle&rid=abc123',
			PublicSeo::battleReportUrl(PublicSeo::CANONICAL_BASE, 'abc123', 'en')
		);
	}

	public function testPublicBattlePagesPreserveVisitorTrackingOnCtasAndNav(): void
	{
		$hallPage = file_get_contents(__DIR__ . '/../../includes/pages/login/ShowBattleHallPage.php');
		$reportPage = file_get_contents(__DIR__ . '/../../includes/pages/login/ShowBattlePage.php');
		$hallTpl = file_get_contents(__DIR__ . '/../../styles/templates/login/page.battleHall.default.tpl');
		$reportTpl = file_get_contents(__DIR__ . '/../../styles/templates/login/page.battle.default.tpl');

		$this->assertIsString($hallPage);
		$this->assertIsString($reportPage);
		$this->assertIsString($hallTpl);
		$this->assertIsString($reportTpl);

		$this->assertStringContainsString('visitorSignupCtaUrl', $hallPage);
		$this->assertStringContainsString("'battlehall'", $hallPage);
		$this->assertStringContainsString('urlWithVisitorTracking', $hallPage);
		$this->assertStringContainsString('battleReportUrl', $hallPage);
		$this->assertStringNotContainsString('PublicSeo::signupCtaUrl', $hallPage);

		$this->assertStringContainsString('visitorSignupCtaUrl', $reportPage);
		$this->assertStringContainsString("'battlereport'", $reportPage);
		$this->assertStringContainsString('urlWithVisitorTracking', $reportPage);
		$this->assertStringContainsString('PublicSeo::battleReportUrl($seoBase', $reportPage);
		$this->assertStringContainsString('PublicSeo::canonicalUrl($seoBase, \'battleHall\', $lang)', $reportPage);
		$this->assertStringNotContainsString('PublicSeo::signupCtaUrl', $reportPage);

		$this->assertStringContainsString('{$ctaHref|escape:\'html\'}', $hallTpl);
		$this->assertStringContainsString('{$hallRow.reportUrl|escape:\'html\'}', $hallTpl);
		$this->assertStringContainsString('{$ctaHref|escape:\'html\'}', $reportTpl);
		$this->assertStringContainsString('{$hallHref|escape:\'html\'}', $reportTpl);
	}

	public function testSharedBattleReportShowsGuestPlayMoonLink(): void
	{
		$page = file_get_contents(__DIR__ . '/../../includes/pages/game/ShowRaportPage.php');
		$tpl = file_get_contents(__DIR__ . '/../../styles/templates/game/shared.mission.raport.tpl');

		$this->assertIsString($page);
		$this->assertIsString($tpl);
		$this->assertStringContainsString('guestPlayMoonAssignVars', $page);
		$this->assertSame(2, substr_count($page, 'guestPlayMoonAssignVars($USER)'));
		$this->assertStringContainsString('CombatReportChrome::showGameMenus', $page);
		$this->assertStringContainsString("'battlereport'", $page);
		$this->assertStringContainsString('PublicSeo::SIGNUP_REF', $page);
		$this->assertStringContainsString('{if $showGuestPlayMoon|default:false}', $tpl);
		$this->assertStringContainsString('{$guestPlayMoonHref|escape:\'html\'}', $tpl);
		$this->assertStringContainsString("{\$LNG.battleHallCtaButton|default:'Play Moon'}", $tpl);
	}
}
