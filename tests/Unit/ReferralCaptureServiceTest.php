<?php

declare(strict_types=1);

use HiveNova\Core\Config;
use HiveNova\Core\DatabaseInterface;
use HiveNova\Core\ReferralCaptureService;
use HiveNova\Core\Universe;
use PHPUnit\Framework\TestCase;

class ReferralCaptureServiceTest extends TestCase
{
	/** @var list<array{name: string, value: string, expire: int}> */
	private array $cookiesWritten = [];

	/** @var array<int, bool> */
	private array $refActiveByUni = [];

	private function service(?array $refActiveByUni = null): ReferralCaptureService
	{
		$this->cookiesWritten = [];
		$this->refActiveByUni = $refActiveByUni ?? [];

		return new ReferralCaptureService(
			function (string $name, string $value, int $expire): void {
				$this->cookiesWritten[] = [
					'name'   => $name,
					'value'  => $value,
					'expire' => $expire,
				];
			},
			function (int $universeId): bool {
				if ($this->refActiveByUni === []) {
					return true;
				}

				return (bool) ($this->refActiveByUni[$universeId] ?? false);
			}
		);
	}

	private function dbWithReferrer(?array $row): DatabaseInterface
	{
		$db = $this->createStub(DatabaseInterface::class);
		$db->method('selectSingle')->willReturn($row ?? []);

		return $db;
	}

	public function testRegisterUrlWithoutReferral(): void
	{
		$this->assertSame('index.php?page=register', $this->service()->registerUrl());
		$this->assertSame('index.php?page=register', $this->service()->registerUrl(0, 3));
	}

	public function testRegisterUrlIncludesReferralAndUniverse(): void
	{
		$this->assertSame(
			'index.php?page=register&referralID=42&uni=3',
			$this->service()->registerUrl(42, 3)
		);
	}

	public function testRegisterUrlReferralOnlyOmitsUni(): void
	{
		$this->assertSame(
			'index.php?page=register&referralID=42',
			$this->service()->registerUrl(42)
		);
	}

	public function testRegisterUrlAppendsSignupSrcWithoutBreakingReferralSignature(): void
	{
		$this->assertSame(
			'index.php?page=register&referralID=42&uni=3&src=discord',
			$this->service()->registerUrl(42, 3, 'Discord')
		);
		$this->assertSame(
			'index.php?page=register&src=peakd',
			$this->service()->registerUrl(0, 0, 'peakd')
		);
		$this->assertSame(
			'index.php?page=register',
			$this->service()->registerUrl(0, 0, '!!!')
		);
	}

	public function testSanitizeSourceTrimsLowercasesAndStripsInvalid(): void
	{
		$this->assertSame('discord', ReferralCaptureService::sanitizeSource('  Discord '));
		$this->assertSame('gtop100', ReferralCaptureService::sanitizeSource('GTop100'));
		$this->assertSame('peakd', ReferralCaptureService::sanitizeSource('Peak_D!'));
		$this->assertSame('peak-d', ReferralCaptureService::sanitizeSource('Peak-D!'));
		$this->assertSame(
			str_repeat('a', 32),
			ReferralCaptureService::sanitizeSource(str_repeat('A', 40))
		);
		$this->assertNull(ReferralCaptureService::sanitizeSource(''));
		$this->assertNull(ReferralCaptureService::sanitizeSource('!!!'));
		$this->assertNull(ReferralCaptureService::sanitizeSource(null));
		$this->assertNull(ReferralCaptureService::sanitizeSource(['x']));
	}

	public function testSourceFromPrefersSrcOverUtmSourceThenCookie(): void
	{
		$this->assertSame('x', ReferralCaptureService::sourceFrom(
			['src' => 'x', 'utm_source' => 'peakd'],
			[ReferralCaptureService::COOKIE_SRC => 'email']
		));
		$this->assertSame('peakd', ReferralCaptureService::sourceFrom(
			['utm_source' => 'PeakD'],
			[ReferralCaptureService::COOKIE_SRC => 'email']
		));
		$this->assertSame('email', ReferralCaptureService::sourceFrom(
			[],
			[ReferralCaptureService::COOKIE_SRC => 'email']
		));
		$this->assertNull(ReferralCaptureService::sourceFrom(
			['src' => '!!!', 'utm_source' => '@@@'],
			[]
		));
		$this->assertSame('reddit', ReferralCaptureService::sourceFrom(
			['src' => '!!!'],
			[ReferralCaptureService::COOKIE_SRC => 'reddit']
		));
	}

	public function testCapturePersistsSrcCookieIndependentlyOfReferral(): void
	{
		$result = $this->service([1 => true])->capture(
			$this->dbWithReferrer([]),
			['src' => 'Discord'],
			[]
		);

		$this->assertSame(['id' => 0, 'name' => '', 'universe' => 0, 'code' => 0], $result);
		$this->assertCount(1, $this->cookiesWritten);
		$this->assertSame(ReferralCaptureService::COOKIE_SRC, $this->cookiesWritten[0]['name']);
		$this->assertSame('discord', $this->cookiesWritten[0]['value']);
		$this->assertSame(
			TIMESTAMP + ReferralCaptureService::COOKIE_TTL_SECONDS,
			$this->cookiesWritten[0]['expire']
		);
	}

	public function testCaptureWithRefAndSrcPersistsBothCookieFamilies(): void
	{
		$result = $this->service([2 => true])->capture(
			$this->dbWithReferrer(['id' => 12, 'username' => 'Bob', 'universe' => 2]),
			['ref' => 12, 'src' => 'x'],
			[]
		);

		$this->assertSame(12, $result['id']);
		$this->assertCount(3, $this->cookiesWritten);
		$this->assertSame(ReferralCaptureService::COOKIE_SRC, $this->cookiesWritten[0]['name']);
		$this->assertSame('x', $this->cookiesWritten[0]['value']);
		$this->assertSame(ReferralCaptureService::COOKIE_REF, $this->cookiesWritten[1]['name']);
		$this->assertSame(ReferralCaptureService::COOKIE_REF_UNI, $this->cookiesWritten[2]['name']);
	}

	public function testCaptureFallsBackToSrcCookieAndUtmSource(): void
	{
		$fromCookie = $this->service()->captureSignupSource(
			[],
			[ReferralCaptureService::COOKIE_SRC => 'reddit']
		);
		$this->assertSame('reddit', $fromCookie);
		$this->assertSame('reddit', $this->cookiesWritten[0]['value']);

		$this->cookiesWritten = [];
		$fromUtm = $this->service()->captureSignupSource(['utm_source' => 'peakd'], []);
		$this->assertSame('peakd', $fromUtm);
		$this->assertSame('peakd', $this->cookiesWritten[0]['value']);
	}

	public function testClearReferralCookiesDoesNotClearSrc(): void
	{
		$result = $this->service([1 => true])->capture(
			$this->dbWithReferrer([]),
			['ref' => 99, 'src' => 'matrix'],
			[]
		);

		$this->assertSame(0, $result['id']);
		$names = array_column($this->cookiesWritten, 'name');
		$this->assertContains(ReferralCaptureService::COOKIE_SRC, $names);
		$this->assertContains(ReferralCaptureService::COOKIE_REF, $names);
		$srcCookie = null;
		foreach ($this->cookiesWritten as $cookie) {
			if ($cookie['name'] === ReferralCaptureService::COOKIE_SRC) {
				$srcCookie = $cookie;
			}
		}
		$this->assertNotNull($srcCookie);
		$this->assertSame('matrix', $srcCookie['value']);
		$this->assertGreaterThan(TIMESTAMP, $srcCookie['expire']);
	}

	public function testIsAliasAndAliasUserId(): void
	{
		$this->assertTrue(ReferralCaptureService::isAlias(1));
		$this->assertFalse(ReferralCaptureService::isAlias(712));
		$this->assertSame(1, ReferralCaptureService::aliasUserId(1, 1));
		$this->assertSame(712, ReferralCaptureService::aliasUserId(1, 3));
		$this->assertSame(0, ReferralCaptureService::aliasUserId(1, 2));
		$this->assertSame(0, ReferralCaptureService::aliasUserId(712, 3));
	}

	public function testPublicCodeFromPrefersRefThenCookieThenReferralId(): void
	{
		$this->assertSame(1, ReferralCaptureService::publicCodeFrom(
			['ref' => 1, 'referralID' => 99],
			[ReferralCaptureService::COOKIE_REF => '7']
		));
		$this->assertSame(7, ReferralCaptureService::publicCodeFrom(
			['referralID' => 99],
			[ReferralCaptureService::COOKIE_REF => '7']
		));
		$this->assertSame(99, ReferralCaptureService::publicCodeFrom(
			['referralID' => 99],
			[]
		));
	}

	public function testCaptureInactiveOnReferrerUniverseReturnsEmpty(): void
	{
		$result = $this->service([2 => false])->capture(
			$this->dbWithReferrer(['id' => 5, 'username' => 'Alice', 'universe' => 2]),
			['ref' => 5],
			[]
		);

		$this->assertSame(['id' => 0, 'name' => '', 'universe' => 0, 'code' => 0], $result);
		$this->assertSame([], $this->cookiesWritten);
	}

	public function testCaptureIgnoresAmbientUniverseRefFlag(): void
	{
		// Referrer lives in uni 2 with refs on; ambient/current uni 1 may be off.
		$result = $this->service([1 => false, 2 => true])->capture(
			$this->dbWithReferrer(['id' => 712, 'username' => 'Referrer', 'universe' => 2]),
			['ref' => 712],
			[]
		);

		$this->assertSame(712, $result['id']);
		$this->assertSame(2, $result['universe']);
		$this->assertSame(712, $result['code']);
		$this->assertCount(2, $this->cookiesWritten);
		$this->assertSame('712', $this->cookiesWritten[0]['value']);
	}

	public function testCaptureFromQueryPersistsCookies(): void
	{
		$result = $this->service([2 => true])->capture(
			$this->dbWithReferrer(['id' => 12, 'username' => 'Bob', 'universe' => 2]),
			['ref' => 12],
			[]
		);

		$this->assertSame([
			'id'       => 12,
			'name'     => 'Bob',
			'universe' => 2,
			'code'     => 12,
		], $result);
		$this->assertCount(2, $this->cookiesWritten);
		$this->assertSame(ReferralCaptureService::COOKIE_REF, $this->cookiesWritten[0]['name']);
		$this->assertSame('12', $this->cookiesWritten[0]['value']);
		$this->assertSame(ReferralCaptureService::COOKIE_REF_UNI, $this->cookiesWritten[1]['name']);
		$this->assertSame('2', $this->cookiesWritten[1]['value']);
		$this->assertSame(
			TIMESTAMP + ReferralCaptureService::COOKIE_TTL_SECONDS,
			$this->cookiesWritten[0]['expire']
		);
	}

	public function testCaptureFromReferralIdQueryPersistsCookies(): void
	{
		$result = $this->service([2 => true])->capture(
			$this->dbWithReferrer(['id' => 12, 'username' => 'Bob', 'universe' => 2]),
			['referralID' => 12],
			[]
		);

		$this->assertSame(12, $result['id']);
		$this->assertCount(2, $this->cookiesWritten);
		$this->assertSame('12', $this->cookiesWritten[0]['value']);
	}

	public function testCapturePrefersRefOverReferralId(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->once())
			->method('selectSingle')
			->with(
				$this->stringContains('WHERE id = :referralID'),
				[':referralID' => 7]
			)
			->willReturn(['id' => 7, 'username' => 'Carol', 'universe' => 1]);

		$result = $this->service([1 => true])->capture(
			$db,
			['ref' => 7, 'referralID' => 99],
			[]
		);

		$this->assertSame(7, $result['id']);
	}

	public function testCaptureQueryOverwritesStaleCookie(): void
	{
		$result = $this->service([1 => true])->capture(
			$this->dbWithReferrer(['id' => 7, 'username' => 'Carol', 'universe' => 1]),
			['ref' => 7],
			[
				ReferralCaptureService::COOKIE_REF     => '99',
				ReferralCaptureService::COOKIE_REF_UNI => '9',
			]
		);

		$this->assertSame(7, $result['id']);
		$this->assertSame('7', $this->cookiesWritten[0]['value']);
		$this->assertSame('1', $this->cookiesWritten[1]['value']);
	}

	public function testCaptureFallsBackToCookie(): void
	{
		$result = $this->service([1 => true])->capture(
			$this->dbWithReferrer(['id' => 9, 'username' => 'Dana', 'universe' => 1]),
			[],
			[ReferralCaptureService::COOKIE_REF => '9']
		);

		$this->assertSame(9, $result['id']);
		$this->assertSame('Dana', $result['name']);
	}

	public function testCaptureCookieUsesRefUniScope(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->once())
			->method('selectSingle')
			->with(
				$this->stringContains('AND universe = :universe'),
				[':referralID' => 9, ':universe' => 3]
			)
			->willReturn(['id' => 9, 'username' => 'Dana', 'universe' => 3]);

		$result = $this->service([3 => true])->capture(
			$db,
			[],
			[
				ReferralCaptureService::COOKIE_REF     => '9',
				ReferralCaptureService::COOKIE_REF_UNI => '3',
			]
		);

		$this->assertSame(9, $result['id']);
		$this->assertSame(3, $result['universe']);
	}

	public function testCaptureInvalidUserClearsCookies(): void
	{
		$result = $this->service()->capture(
			$this->dbWithReferrer(null),
			['ref' => 404],
			[
				ReferralCaptureService::COOKIE_REF     => '9',
				ReferralCaptureService::COOKIE_REF_UNI => '1',
			]
		);

		$this->assertSame(['id' => 0, 'name' => '', 'universe' => 0, 'code' => 0], $result);
		$this->assertCount(2, $this->cookiesWritten);
		$this->assertSame('', $this->cookiesWritten[0]['value']);
		$this->assertSame('', $this->cookiesWritten[1]['value']);
		$this->assertSame(TIMESTAMP - 3600, $this->cookiesWritten[0]['expire']);
	}

	public function testResolveForRegisterPrefersCookieOverReferralId(): void
	{
		$result = $this->service([1 => true])->resolveForRegister(
			$this->dbWithReferrer(['id' => 99, 'username' => 'Cookie', 'universe' => 1]),
			['referralID' => 3],
			[ReferralCaptureService::COOKIE_REF => '99']
		);

		$this->assertSame(99, $result['id']);
		$this->assertSame('Cookie', $result['name']);
		$this->assertSame(99, $result['code']);
		$this->assertCount(2, $this->cookiesWritten);
		$this->assertSame('99', $this->cookiesWritten[0]['value']);
	}

	public function testResolveForRegisterCookieFallbackPersists(): void
	{
		$result = $this->service([2 => true])->resolveForRegister(
			$this->dbWithReferrer(['id' => 8, 'username' => 'Frank', 'universe' => 2]),
			[],
			[ReferralCaptureService::COOKIE_REF => '8']
		);

		$this->assertSame(8, $result['id']);
		$this->assertSame(2, $result['universe']);
		$this->assertCount(2, $this->cookiesWritten);
		$this->assertSame('8', $this->cookiesWritten[0]['value']);
		$this->assertSame('2', $this->cookiesWritten[1]['value']);
	}

	public function testResolveForRegisterFiltersByUniverseMismatch(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->once())
			->method('selectSingle')
			->with(
				$this->stringContains('AND universe = :universe'),
				[':referralID' => 4, ':universe' => 2]
			)
			->willReturn([]);

		$result = $this->service([2 => true])->resolveForRegister(
			$db,
			['referralID' => 4],
			[],
			2
		);

		$this->assertSame(0, $result['id']);
		$this->assertCount(2, $this->cookiesWritten);
		$this->assertSame('', $this->cookiesWritten[0]['value']);
	}

	public function testResolveForRegisterMatchesUniverseSuccess(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->once())
			->method('selectSingle')
			->with(
				$this->stringContains('AND universe = :universe'),
				[':referralID' => 4, ':universe' => 2]
			)
			->willReturn(['id' => 4, 'username' => 'Gina', 'universe' => 2]);

		$result = $this->service([2 => true])->resolveForRegister(
			$db,
			['referralID' => 4],
			[],
			2
		);

		$this->assertSame([
			'id'       => 4,
			'name'     => 'Gina',
			'universe' => 2,
			'code'     => 4,
		], $result);
		$this->assertCount(2, $this->cookiesWritten);
		$this->assertSame('4', $this->cookiesWritten[0]['value']);
		$this->assertSame('2', $this->cookiesWritten[1]['value']);
	}

	public function testResolveForRegisterInactiveOnTargetUniverse(): void
	{
		$result = $this->service([2 => false])->resolveForRegister(
			$this->dbWithReferrer(['id' => 5, 'username' => 'X', 'universe' => 2]),
			['referralID' => 5],
			[],
			2
		);

		$this->assertSame(0, $result['id']);
		$this->assertSame([], $this->cookiesWritten);
	}

	public function testAliasCapturePersistsPublicCode(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->once())
			->method('selectSingle')
			->with(
				$this->stringContains('AND universe = :universe'),
				[':referralID' => 1, ':universe' => 1]
			)
			->willReturn(['id' => 1, 'username' => 'Alpha', 'universe' => 1]);

		$result = $this->service([1 => true, 3 => true])->capture(
			$db,
			['ref' => 1],
			[]
		);

		$this->assertSame(1, $result['id']);
		$this->assertSame(1, $result['code']);
		$this->assertSame('1', $this->cookiesWritten[0]['value']);
		$this->assertSame('1', $this->cookiesWritten[1]['value']);
	}

	public function testAliasResolveForRegisterPerUniverse(): void
	{
		$dbUni1 = $this->createMock(DatabaseInterface::class);
		$dbUni1->expects($this->once())
			->method('selectSingle')
			->with(
				$this->stringContains('AND universe = :universe'),
				[':referralID' => 1, ':universe' => 1]
			)
			->willReturn(['id' => 1, 'username' => 'Alpha', 'universe' => 1]);

		$result1 = $this->service([1 => true, 3 => true])->resolveForRegister(
			$dbUni1,
			[],
			[ReferralCaptureService::COOKIE_REF => '1'],
			1
		);
		$this->assertSame(1, $result1['id']);
		$this->assertSame(1, $result1['code']);
		$this->assertSame('1', $this->cookiesWritten[0]['value']);

		$dbUni3 = $this->createMock(DatabaseInterface::class);
		$dbUni3->expects($this->once())
			->method('selectSingle')
			->with(
				$this->stringContains('AND universe = :universe'),
				[':referralID' => 712, ':universe' => 3]
			)
			->willReturn(['id' => 712, 'username' => 'Gamma', 'universe' => 3]);

		$result3 = $this->service([1 => true, 3 => true])->resolveForRegister(
			$dbUni3,
			[],
			[ReferralCaptureService::COOKIE_REF => '1'],
			3
		);
		$this->assertSame(712, $result3['id']);
		$this->assertSame(1, $result3['code']);
		$this->assertSame('1', $this->cookiesWritten[0]['value']);
		$this->assertSame('3', $this->cookiesWritten[1]['value']);
	}

	public function testAliasResolveUnknownUniverseReturnsEmptyWithoutClearingCookie(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->never())->method('selectSingle');

		$result = $this->service([2 => true])->resolveForRegister(
			$db,
			[],
			[
				ReferralCaptureService::COOKIE_REF     => '1',
				ReferralCaptureService::COOKIE_REF_UNI => '1',
			],
			2
		);

		$this->assertSame(0, $result['id']);
		$this->assertSame([], $this->cookiesWritten);
	}

	public function testAliasCookiePreferredOverResolvedReferralIdPost(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->once())
			->method('selectSingle')
			->with(
				$this->stringContains('AND universe = :universe'),
				[':referralID' => 712, ':universe' => 3]
			)
			->willReturn(['id' => 712, 'username' => 'Gamma', 'universe' => 3]);

		$result = $this->service([3 => true])->resolveForRegister(
			$db,
			['referralID' => 712],
			[ReferralCaptureService::COOKIE_REF => '1'],
			3
		);

		$this->assertSame(712, $result['id']);
		$this->assertSame(1, $result['code']);
		$this->assertSame('1', $this->cookiesWritten[0]['value']);
	}

	public function testNonAlias712ScopedToWrongUniverseReturnsEmpty(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->once())
			->method('selectSingle')
			->with(
				$this->stringContains('AND universe = :universe'),
				[':referralID' => 712, ':universe' => 1]
			)
			->willReturn([]);

		$result = $this->service([1 => true])->resolveForRegister(
			$db,
			['ref' => 712],
			[],
			1
		);

		$this->assertSame(0, $result['id']);
	}

	public function testResolveByUniverseForAlias(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->exactly(2))
			->method('selectSingle')
			->willReturnCallback(function (string $sql, array $params) {
				$id = (int) $params[':referralID'];
				$uni = (int) $params[':universe'];
				if ($id === 1 && $uni === 1) {
					return ['id' => 1, 'username' => 'Alpha', 'universe' => 1];
				}
				if ($id === 712 && $uni === 3) {
					return ['id' => 712, 'username' => 'Gamma', 'universe' => 3];
				}

				return [];
			});

		$map = $this->service([1 => true, 3 => true])->resolveByUniverse($db, 1);

		$this->assertSame([
			1 => ['id' => 1, 'name' => 'Alpha'],
			3 => ['id' => 712, 'name' => 'Gamma'],
		], $map);
	}

	public function testResolveByUniverseOmitsInactiveUniverse(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->once())
			->method('selectSingle')
			->with(
				$this->anything(),
				[':referralID' => 1, ':universe' => 1]
			)
			->willReturn(['id' => 1, 'username' => 'Alpha', 'universe' => 1]);

		$map = $this->service([1 => true, 3 => false])->resolveByUniverse($db, 1);

		$this->assertSame([
			1 => ['id' => 1, 'name' => 'Alpha'],
		], $map);
	}

	public function testRegistrationUniverseIdWhenOpen(): void
	{
		$config = (object) ['game_disable' => 1, 'reg_closed' => 0];
		$this->assertSame(
			2,
			$this->service()->registrationUniverseId(['id' => 5, 'universe' => 2], $config)
		);
	}

	public function testRegistrationUniverseIdWhenClosed(): void
	{
		$config = (object) ['game_disable' => 1, 'reg_closed' => 1];
		$this->assertSame(
			0,
			$this->service()->registrationUniverseId(['id' => 5, 'universe' => 2], $config)
		);
	}

	public function testRegistrationUniverseIdWhenEmptyReferral(): void
	{
		$config = (object) ['game_disable' => 1, 'reg_closed' => 0];
		$this->assertSame(0, $this->service()->registrationUniverseId(['id' => 0, 'universe' => 2], $config));
	}

	public function testIsUniverseOpenForRegistration(): void
	{
		$this->assertTrue(ReferralCaptureService::isUniverseOpenForRegistration(
			(object) ['game_disable' => 1, 'reg_closed' => 0]
		));
		$this->assertFalse(ReferralCaptureService::isUniverseOpenForRegistration(
			(object) ['game_disable' => 0, 'reg_closed' => 0]
		));
	}

	public function testAnyUniverseHasReferralsActive(): void
	{
		$savedConfig = $this->getConfigCache();
		$savedUnis = $this->getUniverseList();
		try {
			$this->resetUniverseList([1, 2]);
			$this->clearConfigCache();
			Config::setInstance(new Config([
				'uni' => 1,
				'uni_name' => 'A',
				'ref_active' => 0,
				'game_disable' => 1,
				'reg_closed' => 0,
			]), 1);
			Config::setInstance(new Config([
				'uni' => 2,
				'uni_name' => 'B',
				'ref_active' => 1,
				'game_disable' => 1,
				'reg_closed' => 0,
			]), 2);

			$this->assertTrue(ReferralCaptureService::anyUniverseHasReferralsActive());

			Config::setInstance(new Config([
				'uni' => 2,
				'uni_name' => 'B',
				'ref_active' => 0,
				'game_disable' => 1,
				'reg_closed' => 0,
			]), 2);
			$this->assertFalse(ReferralCaptureService::anyUniverseHasReferralsActive());

			$this->resetUniverseList([]);
			$this->assertFalse(ReferralCaptureService::anyUniverseHasReferralsActive());
		} finally {
			$this->setConfigCache($savedConfig);
			$this->resetUniverseList($savedUnis);
		}
	}

	public function testDefaultClosuresUseConfigAndHttpCookie(): void
	{
		$savedConfig = $this->getConfigCache();
		try {
			$this->clearConfigCache();
			Config::setInstance(new Config([
				'uni' => 2,
				'uni_name' => 'Live',
				'ref_active' => 1,
				'game_disable' => 1,
				'reg_closed' => 0,
			]), 2);

			// No injectable stubs — exercise default Config/HTTP closures.
			$service = new ReferralCaptureService();
			$result = $service->capture(
				$this->dbWithReferrer(['id' => 712, 'username' => 'Referrer', 'universe' => 2]),
				['ref' => 712],
				[]
			);

			$this->assertSame(712, $result['id']);
			$this->assertSame(2, $result['universe']);
		} finally {
			$this->setConfigCache($savedConfig);
		}
	}

	public function testDefaultCheckerRejectsInactiveUniverse(): void
	{
		$savedConfig = $this->getConfigCache();
		try {
			$this->clearConfigCache();
			Config::setInstance(new Config([
				'uni' => 2,
				'uni_name' => 'Off',
				'ref_active' => 0,
				'game_disable' => 1,
				'reg_closed' => 0,
			]), 2);

			$service = new ReferralCaptureService();
			$result = $service->capture(
				$this->dbWithReferrer(['id' => 5, 'username' => 'Alice', 'universe' => 2]),
				['ref' => 5],
				[]
			);

			$this->assertSame(0, $result['id']);
		} finally {
			$this->setConfigCache($savedConfig);
		}
	}

	public function testRegisterStatesKeepsReferrerWhenReferralsActive(): void
	{
		$savedUnis = $this->getUniverseList();
		try {
			$this->resetUniverseList([1]);
			$states = $this->service([1 => true])->registerStates(
				$this->dbWithReferrer(['id' => 68, 'username' => 'QuartzVellum51', 'universe' => 1]),
				68
			);

			$this->assertSame([
				1 => [
					'id'     => 68,
					'name'   => 'QuartzVellum51',
					'status' => ReferralCaptureService::STATUS_OK,
				],
			], $states);
		} finally {
			$this->resetUniverseList($savedUnis);
		}
	}

	public function testRegisterStatesExplainsInactiveUniverseWithoutCrediting(): void
	{
		$savedUnis = $this->getUniverseList();
		try {
			$this->resetUniverseList([1]);
			$states = $this->service([1 => false])->registerStates(
				$this->dbWithReferrer(['id' => 68, 'username' => 'QuartzVellum51', 'universe' => 1]),
				68
			);

			$this->assertSame([
				1 => [
					'id'     => 0,
					'name'   => 'QuartzVellum51',
					'status' => ReferralCaptureService::STATUS_INACTIVE,
				],
			], $states);
		} finally {
			$this->resetUniverseList($savedUnis);
		}
	}

	public function testRegisterStatesOmitsUnknownCode(): void
	{
		$savedUnis = $this->getUniverseList();
		try {
			$this->resetUniverseList([1]);
			$this->assertSame(
				[],
				$this->service([1 => true])->registerStates($this->dbWithReferrer(null), 404)
			);
			$this->assertSame([], $this->service()->registerStates($this->dbWithReferrer(null), 0));
		} finally {
			$this->resetUniverseList($savedUnis);
		}
	}

	public function testRegisterStatesAliasCanBeActiveOnOneUniverseAndInactiveOnAnother(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->method('selectSingle')->willReturnCallback(static function (string $sql, array $params): array {
			unset($sql);
			if ((int) ($params[':universe'] ?? 0) === 1) {
				return ['id' => 1, 'username' => 'npc', 'universe' => 1];
			}

			return ['id' => 712, 'username' => 'SeasonNpc', 'universe' => 3];
		});

		$states = $this->service([1 => true, 3 => false])->registerStates($db, 1);

		$this->assertSame(ReferralCaptureService::STATUS_OK, $states[1]['status']);
		$this->assertSame(1, $states[1]['id']);
		$this->assertSame('npc', $states[1]['name']);
		$this->assertSame(ReferralCaptureService::STATUS_INACTIVE, $states[3]['status']);
		$this->assertSame(0, $states[3]['id']);
		$this->assertSame('SeasonNpc', $states[3]['name']);
	}

	public function testCaptureRejectsReferrerWithZeroUniverse(): void
	{
		$result = $this->service()->capture(
			$this->dbWithReferrer(['id' => 5, 'username' => 'Broken', 'universe' => 0]),
			['ref' => 5],
			[]
		);

		$this->assertSame(0, $result['id']);
		$this->assertSame([], $this->cookiesWritten);
	}

	public function testSettingsShareUrlUsesCanonicalBaseAndPlayerId(): void
	{
		$this->assertSame(
			'https://moonsiege.com/?ref=68&src=referral',
			ReferralCaptureService::settingsShareUrl(1, 68, 'https://moon.hive.pizza/')
		);
		$this->assertSame('', ReferralCaptureService::settingsShareUrl(1, 0));
	}

	public function testVisitorSignupCtaUrlPreservesQueryRefOverDefault(): void
	{
		$this->assertSame(
			'https://moonsiege.com/?ref=3&src=x',
			ReferralCaptureService::visitorSignupCtaUrl(['ref' => 3, 'src' => 'x'], [], 'battlehall')
		);
	}

	public function testRequestBagTreatsArrayParamsAsEmpty(): void
	{
		$savedGet = $_GET;
		$savedPost = $_POST;
		try {
			$_GET = [
				'ref' => ['1'],
				'src' => ['x'],
				'referralID' => ['9'],
				'utm_source' => ['peakd'],
			];
			$_POST = [];
			$bag = ReferralCaptureService::requestBag();
			$this->assertSame(0, $bag['ref']);
			$this->assertSame(0, $bag['referralID']);
			$this->assertSame('', $bag['src']);
			$this->assertSame('', $bag['utm_source']);
			$this->assertFalse(ReferralCaptureService::hasIncomingTrackingParameters($bag));
		} finally {
			$_GET = $savedGet;
			$_POST = $savedPost;
		}
	}

	public function testSecondaryLobbyPageCapturesIncomingRefAndSrc(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->once())
			->method('selectSingle')
			->willReturn(['id' => 1, 'username' => 'Alpha', 'universe' => 1]);

		$captured = $this->service([1 => true])->captureLobbyPageIfNeeded(
			$db,
			'battleHall',
			['ref' => 1, 'src' => 'x'],
			[]
		);

		$this->assertTrue($captured);
		$this->assertCount(3, $this->cookiesWritten);
		$this->assertSame(ReferralCaptureService::COOKIE_SRC, $this->cookiesWritten[0]['name']);
		$this->assertSame('x', $this->cookiesWritten[0]['value']);
		$this->assertSame(ReferralCaptureService::COOKIE_REF, $this->cookiesWritten[1]['name']);
		$this->assertSame('1', $this->cookiesWritten[1]['value']);
	}

	public function testSecondaryLobbyPageSkipsIndexRegisterAndOrdinaryViews(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->never())->method('selectSingle');
		$service = $this->service([1 => true]);

		$this->assertFalse($service->captureLobbyPageIfNeeded($db, 'index', ['ref' => 1, 'src' => 'x'], []));
		$this->assertFalse($service->captureLobbyPageIfNeeded($db, 'register', ['ref' => 1], []));
		$this->assertFalse($service->captureLobbyPageIfNeeded($db, 'battleHall', [], [ReferralCaptureService::COOKIE_REF => '9']));
		$this->assertFalse($service->captureLobbyPageIfNeeded($db, 'rules', ['page' => 'rules'], []));
		$this->assertSame([], $this->cookiesWritten);
	}

	public function testSecondaryCapturePreservesCookieWhenOnlyReferralIdArrives(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->once())
			->method('selectSingle')
			->with(
				$this->stringContains('WHERE id = :referralID'),
				[':referralID' => 99]
			)
			->willReturn(['id' => 99, 'username' => 'Cookie', 'universe' => 1]);

		$captured = $this->service([1 => true])->captureLobbyPageIfNeeded(
			$db,
			'battle',
			['referralID' => 3, 'src' => 'battlereport'],
			[ReferralCaptureService::COOKIE_REF => '99']
		);

		$this->assertTrue($captured);
		$refCookie = null;
		foreach ($this->cookiesWritten as $cookie) {
			if ($cookie['name'] === ReferralCaptureService::COOKIE_REF) {
				$refCookie = $cookie;
			}
		}
		$this->assertNotNull($refCookie);
		$this->assertSame('99', $refCookie['value']);
	}

	public function testPublicReportCaptureRunsOnlyForIncomingTracking(): void
	{
		$db = $this->createMock(DatabaseInterface::class);
		$db->expects($this->once())
			->method('selectSingle')
			->willReturn(['id' => 42, 'username' => 'Sharer', 'universe' => 2]);

		$service = $this->service([2 => true]);
		$this->assertFalse($service->capturePublicReportIfNeeded($db, [], []));
		$this->assertSame([], $this->cookiesWritten);

		$this->assertTrue($service->capturePublicReportIfNeeded(
			$db,
			['ref' => 42, 'src' => 'battlereport'],
			[]
		));
		$this->assertSame('battlereport', $this->cookiesWritten[0]['value']);
		$this->assertSame('42', $this->cookiesWritten[1]['value']);
	}

	public function testFooterRegisterUrlKeepsPlainLinkWithoutTracking(): void
	{
		$plain = 'https://moon.hive.pizza/index.php?page=register&lang=de';
		$this->assertSame(
			$plain,
			$this->service()->footerRegisterUrl($plain, [], [], 'https://moon.hive.pizza/')
		);
	}

	public function testFooterRegisterUrlPreservesLangFromPlainUrlWhenTracked(): void
	{
		$service = $this->service();
		$plainDe = 'https://moon.hive.pizza/index.php?page=register&lang=de';

		$this->assertSame(
			$plainDe,
			$service->footerRegisterUrl($plainDe, [], [], 'https://moon.hive.pizza/')
		);
		$this->assertSame(
			'https://moon.hive.pizza/index.php?page=register&referralID=1&src=x&lang=de',
			$service->footerRegisterUrl(
				$plainDe,
				['ref' => 1, 'src' => 'x'],
				[],
				'https://moon.hive.pizza/'
			)
		);
		$this->assertSame(
			'index.php?page=register&src=peakd&lang=de',
			$service->footerRegisterUrl(
				'index.php?page=register&lang=de',
				['utm_source' => 'peakd'],
				[]
			)
		);
	}

	public function testFooterRegisterUrlForwardsQueryAndCookiesOnCurrentHost(): void
	{
		$service = $this->service();
		$plain = 'https://moon.hive.pizza/index.php?page=register';

		$this->assertSame(
			'https://moon.hive.pizza/index.php?page=register&referralID=7&src=discord',
			$service->footerRegisterUrl(
				$plain,
				['ref' => 7, 'src' => 'Discord'],
				[],
				'https://moon.hive.pizza/'
			)
		);
		$this->assertSame(
			'https://moonsiege.com/index.php?page=register&referralID=9&src=email',
			$service->footerRegisterUrl(
				'https://moonsiege.com/index.php?page=register',
				[],
				[
					ReferralCaptureService::COOKIE_REF => '9',
					ReferralCaptureService::COOKIE_SRC => 'email',
				],
				'https://moonsiege.com/'
			)
		);
		$this->assertSame(
			'https://moon.hive.pizza/index.php?page=register&src=peakd',
			$service->footerRegisterUrl(
				$plain,
				['utm_source' => 'peakd'],
				[],
				'https://moon.hive.pizza/'
			)
		);
	}

	public function testIncomingTrackingQueryKeepsSanitizedRefReferralIdSrcAndUtm(): void
	{
		$this->assertSame(
			[
				'ref' => 1,
				'referralID' => 9,
				'src' => 'x',
				'utm_source' => 'peakd',
			],
			ReferralCaptureService::incomingTrackingQuery([
				'ref' => 1,
				'referralID' => 9,
				'src' => 'X',
				'utm_source' => 'PeakD',
				'page' => 'disclaimer',
				'redirect' => 'https://evil.example/',
				'lang' => 'de',
			])
		);
		$this->assertSame(
			[],
			ReferralCaptureService::incomingTrackingQuery([
				'ref' => ['1'],
				'referralID' => 'nope',
				'src' => '!!!',
				'utm_source' => ['peakd'],
			])
		);
	}

	public function testRelativeLoginUrlWithIncomingTrackingStaysOnIndexPhp(): void
	{
		$target = ReferralCaptureService::relativeLoginUrlWithIncomingTracking(
			'index.php?page=disclamer&lang=de',
			[
				'ref' => 1,
				'src' => 'x',
				'utm_source' => 'peakd',
				'next' => 'https://evil.example/',
			]
		);

		$this->assertSame(
			'index.php?page=disclamer&lang=de&ref=1&src=x&utm_source=peakd',
			$target
		);
		$this->assertStringStartsWith('index.php?', $target);
		$this->assertDoesNotMatchRegularExpression('#^https?://#i', $target);
		$this->assertStringNotContainsString('evil.example', $target);

		$this->assertSame(
			'index.php?page=disclamer',
			ReferralCaptureService::relativeLoginUrlWithIncomingTracking(
				'index.php?page=disclamer',
				[]
			)
		);
		$this->assertSame(
			'https://evil.example/phish',
			ReferralCaptureService::relativeLoginUrlWithIncomingTracking(
				'https://evil.example/phish',
				['ref' => 1, 'src' => 'x']
			)
		);
	}

	public function testPublicCodeFromIgnoresArrayRef(): void
	{
		$this->assertSame(7, ReferralCaptureService::publicCodeFrom(
			['ref' => ['1'], 'referralID' => 7],
			[]
		));
	}

	/**
	 * @return list<int>
	 */
	private function getUniverseList(): array
	{
		$ref = new ReflectionProperty(Universe::class, 'availableUniverses');
		$ref->setAccessible(true);
		$value = $ref->getValue(null);

		return is_array($value) ? array_map('intval', $value) : [];
	}

	/**
	 * @param list<int> $ids
	 */
	private function resetUniverseList(array $ids): void
	{
		$ref = new ReflectionProperty(Universe::class, 'availableUniverses');
		$ref->setAccessible(true);
		$ref->setValue(null, $ids);

		$cur = new ReflectionProperty(Universe::class, 'currentUniverse');
		$cur->setAccessible(true);
		$cur->setValue(null, null);
	}

	/**
	 * @return array<int|string, Config>
	 */
	private function getConfigCache(): array
	{
		$ref = new ReflectionProperty(Config::class, 'instances');
		$ref->setAccessible(true);
		$value = $ref->getValue(null);

		return is_array($value) ? $value : [];
	}

	private function clearConfigCache(): void
	{
		$this->setConfigCache([]);
	}

	/**
	 * @param array<int|string, Config> $cache
	 */
	private function setConfigCache(array $cache): void
	{
		$ref = new ReflectionProperty(Config::class, 'instances');
		$ref->setAccessible(true);
		$ref->setValue(null, $cache);
	}
}
