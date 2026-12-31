<?php

namespace HiveNova\Core;

/**
 * Captures referral link params on the public lobby and carries them into registration.
 *
 * Settings and overview share links use PublicSeo::CANONICAL_BASE?ref={userid}&src=referral.
 * Visitors stay on the lobby; cookies plus register CTAs preserve tracking until signup.
 * Secondary lobby pages and public battle reports capture only when the request carries
 * explicit tracking params, and skip pages that already run capture (index, register).
 *
 * Public codes may be aliases (multi-uni maps) or raw user ids. Cookie `ref` always stores
 * the public code; the resolved user id is per selected universe.
 *
 * ref_active is evaluated for the referrer's (or target) universe — not Universe::current()
 * on the multi-uni lobby, which often has referrals disabled while live unis do not.
 */
class ReferralCaptureService
{
	public const COOKIE_REF = 'ref';
	public const COOKIE_REF_UNI = 'ref_uni';
	public const COOKIE_SRC = 'src';
	public const COOKIE_TTL_SECONDS = 2592000; // 30 days
	public const SIGNUP_SRC_MAX_LENGTH = 32;

	public const STATUS_OK = 'ok';
	public const STATUS_INACTIVE = 'inactive';

	/**
	 * Public referral codes that map to different user ids per universe.
	 *
	 * @var array<int, array<int, int>> publicCode => [universeId => userId]
	 */
	private const ALIASES = [
		1 => [1 => 1, 3 => 712],
	];

	/** @var callable(string, string, int): void */
	private $cookieWriter;

	/** @var callable(int): bool */
	private $refActiveChecker;

	/**
	 * @param callable(string $name, string $value, int $expire): void|null $cookieWriter
	 * @param callable(int $universeId): bool|null $refActiveChecker
	 */
	public function __construct(?callable $cookieWriter = null, ?callable $refActiveChecker = null)
	{
		$this->cookieWriter = $cookieWriter ?? static function (string $name, string $value, int $expire): void {
			HTTP::sendCookie($name, $value, $expire);
		};
		$this->refActiveChecker = $refActiveChecker ?? static function (int $universeId): bool {
			return (int) (Config::get($universeId)->ref_active ?? 0) === 1;
		};
	}

	/**
	 * @return array{ref: int, referralID: int, src: string, utm_source: string}
	 */
	public static function requestBag(): array
	{
		return [
			'ref'         => self::requestIntParam('ref'),
			'referralID'  => self::requestIntParam('referralID'),
			'src'         => self::requestStringParam('src'),
			'utm_source'  => self::requestStringParam('utm_source'),
		];
	}

	/**
	 * True when the request itself carries tracking params. Cookie-only visits are not incoming.
	 *
	 * @param array<string, mixed> $request
	 */
	public static function hasIncomingTrackingParameters(array $request): bool
	{
		if (self::intFromMixed($request['ref'] ?? 0) > 0) {
			return true;
		}
		if (self::intFromMixed($request['referralID'] ?? 0) > 0) {
			return true;
		}

		return self::sanitizeSource($request['src'] ?? null) !== null
			|| self::sanitizeSource($request['utm_source'] ?? null) !== null;
	}

	/**
	 * Lobby pages that already run capture/resolve. Other index.php pages use the shared hook.
	 */
	public static function lobbyPageOwnsCapture(string $page): bool
	{
		$page = strtolower(trim($page));

		return $page === '' || $page === 'index' || $page === 'overview' || $page === 'register';
	}

	/**
	 * Capture on a secondary lobby page when the request has explicit tracking params.
	 * No-op on index/register and on ordinary views/POSTs (no cookie writes, no DB).
	 *
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $cookies
	 */
	public function captureLobbyPageIfNeeded(
		DatabaseInterface $db,
		string $page,
		array $request,
		array $cookies,
	): bool {
		if (self::lobbyPageOwnsCapture($page) || !self::hasIncomingTrackingParameters($request)) {
			return false;
		}

		$this->capture($db, $request, $cookies);

		return true;
	}

	/**
	 * Capture on a public battle report (lobby or game.php guest view) when tracking params are present.
	 *
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $cookies
	 */
	public function capturePublicReportIfNeeded(
		DatabaseInterface $db,
		array $request,
		array $cookies,
	): bool {
		if (!self::hasIncomingTrackingParameters($request)) {
			return false;
		}

		$this->capture($db, $request, $cookies);

		return true;
	}

	/**
	 * Sanitize a channel-source slug: trim, lowercase, [a-z0-9-] only, max 32.
	 * Empty / invalid results become null.
	 */
	public static function sanitizeSource(mixed $raw): ?string
	{
		if ($raw === null || is_array($raw) || is_object($raw) || is_bool($raw)) {
			return null;
		}

		$value = strtolower(trim((string) $raw));
		$value = preg_replace('/[^a-z0-9-]/', '', $value) ?? '';
		$value = substr($value, 0, self::SIGNUP_SRC_MAX_LENGTH);

		return $value === '' ? null : $value;
	}

	/**
	 * Channel source priority: query src, then utm_source, then cookie.
	 * Independent of referralID / ref so universe switches that clear a referral
	 * do not drop the signup source.
	 *
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $cookies
	 */
	public static function sourceFrom(array $request, array $cookies): ?string
	{
		foreach (['src', 'utm_source'] as $key) {
			if (!array_key_exists($key, $request)) {
				continue;
			}

			$raw = $request[$key];
			if ((!is_string($raw) && !is_numeric($raw)) || trim((string) $raw) === '') {
				continue;
			}

			$sanitized = self::sanitizeSource($raw);
			if ($sanitized !== null) {
				return $sanitized;
			}
		}

		return self::sanitizeSource($cookies[self::COOKIE_SRC] ?? null);
	}

	public static function isAlias(int $code): bool
	{
		return $code > 0 && isset(self::ALIASES[$code]);
	}

	/**
	 * Resolved user id for an alias in a universe, or 0 if unmapped.
	 */
	public static function aliasUserId(int $code, int $universeId): int
	{
		if ($code <= 0 || $universeId <= 0 || !isset(self::ALIASES[$code][$universeId])) {
			return 0;
		}

		return (int) self::ALIASES[$code][$universeId];
	}

	/**
	 * Public code priority: query ref, then cookie, then referralID.
	 * Cookie wins over form referralID so resolved ids do not rewrite alias cookies.
	 *
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $cookies
	 */
	public static function publicCodeFrom(array $request, array $cookies): int
	{
		$ref = self::intFromMixed($request['ref'] ?? 0);
		if ($ref > 0) {
			return $ref;
		}

		$cookie = self::intFromMixed($cookies[self::COOKIE_REF] ?? 0);
		if ($cookie > 0) {
			return $cookie;
		}

		return self::intFromMixed($request['referralID'] ?? 0);
	}

	/**
	 * True when any available universe has referral links enabled.
	 */
	public static function anyUniverseHasReferralsActive(): bool
	{
		foreach (Universe::availableUniverses() as $uniId) {
			if ((int) (Config::get((int) $uniId)->ref_active ?? 0) === 1) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Build the register CTA URL, optionally with referral + universe + source context.
	 *
	 * Signature stays backward compatible: callers that only pass referral/universe
	 * behave as before. Source is independent so a missing referral still keeps src.
	 */
	public function registerUrl(int $referralId = 0, int $universeId = 0, ?string $signupSrc = null): string
	{
		$signupSrc = self::sanitizeSource($signupSrc);
		if ($referralId <= 0 && $signupSrc === null) {
			return 'index.php?page=register';
		}

		$query = [
			'page' => 'register',
		];
		if ($referralId > 0) {
			$query['referralID'] = $referralId;
		}
		if ($universeId > 0) {
			$query['uni'] = $universeId;
		}
		if ($signupSrc !== null) {
			$query['src'] = $signupSrc;
		}

		return 'index.php?' . http_build_query($query);
	}

	/**
	 * Footer Register CTA: keep the current-host plain URL unless query or cookies carry tracking.
	 *
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $cookies
	 */
	public function footerRegisterUrl(
		string $plainRegisterUrl,
		array $request,
		array $cookies,
		string $basePath = '',
	): string {
		$code = self::publicCodeFrom($request, $cookies);
		$src = self::sourceFrom($request, $cookies);
		if ($code <= 0 && $src === null) {
			return $plainRegisterUrl;
		}

		$url = $this->registerUrl($code, 0, $src);
		$lang = self::langFromFooterUrl($plainRegisterUrl);
		if ($lang !== null) {
			$url .= '&lang='.rawurlencode($lang);
		}
		if ($basePath === '' || preg_match('#^https?://#i', $url) === 1) {
			return $url;
		}

		return rtrim($basePath, '/').'/'.ltrim($url, '/');
	}

	/**
	 * Sanitized tracking query keys to carry through a login alias 301.
	 * Only ref, referralID, src, and utm_source — never a caller-supplied Location.
	 *
	 * @param array<string, mixed> $request
	 * @return array<string, int|string>
	 */
	public static function incomingTrackingQuery(array $request): array
	{
		$query = [];
		$ref = self::intFromMixed($request['ref'] ?? 0);
		if ($ref > 0) {
			$query['ref'] = $ref;
		}
		$referralId = self::intFromMixed($request['referralID'] ?? 0);
		if ($referralId > 0) {
			$query['referralID'] = $referralId;
		}
		$src = self::sanitizeSource($request['src'] ?? null);
		if ($src !== null) {
			$query['src'] = $src;
		}
		$utm = self::sanitizeSource($request['utm_source'] ?? null);
		if ($utm !== null) {
			$query['utm_source'] = $utm;
		}

		return $query;
	}

	/**
	 * Append sanitized incoming tracking onto a relative login Location.
	 * Leaves the URL unchanged when it is not a same-site index.php target.
	 *
	 * @param array<string, mixed> $request
	 */
	public static function relativeLoginUrlWithIncomingTracking(string $relativeUrl, array $request): string
	{
		if ($relativeUrl === '' || !str_starts_with($relativeUrl, 'index.php?')) {
			return $relativeUrl;
		}

		$tracking = self::incomingTrackingQuery($request);
		if ($tracking === []) {
			return $relativeUrl;
		}

		return $relativeUrl.'&'.http_build_query($tracking, '', '&', PHP_QUERY_RFC3986);
	}

	/**
	 * Language query already present on the untracked footer Register URL.
	 */
	private static function langFromFooterUrl(string $url): ?string
	{
		$query = parse_url($url, PHP_URL_QUERY);
		if (!is_string($query) || $query === '') {
			return null;
		}

		parse_str($query, $params);
		$lang = $params['lang'] ?? null;
		if (!is_string($lang)) {
			return null;
		}

		$lang = trim($lang);
		if ($lang === '' || preg_match('/^[a-zA-Z0-9_-]+$/', $lang) !== 1) {
			return null;
		}

		return $lang;
	}

	/**
	 * If the referrer's universe is open for registration, return its id; else 0.
	 *
	 * @param array{id?: int, universe?: int} $referral
	 */
	public function registrationUniverseId(array $referral, ?object $config = null): int
	{
		$universeId = (int) ($referral['universe'] ?? 0);
		if ($universeId <= 0 || (int) ($referral['id'] ?? 0) <= 0) {
			return 0;
		}

		$config ??= Config::get($universeId);
		if (!self::isUniverseOpenForRegistration($config)) {
			return 0;
		}

		return $universeId;
	}

	public static function isUniverseOpenForRegistration(object $config): bool
	{
		return (int) ($config->game_disable ?? 0) === 1
			&& (int) ($config->reg_closed ?? 0) === 0;
	}

	/**
	 * Copyable Settings / overview invite. Empty when referrals are off for this universe.
	 *
	 * $httpPath is unused; share links always use PublicSeo::CANONICAL_BASE.
	 */
	public static function settingsShareUrl(int $refActive, int $userId, string $httpPath = ''): string
	{
		if ($refActive !== 1 || $userId <= 0) {
			return '';
		}

		return PublicSeo::CANONICAL_BASE.'?'.http_build_query([
			'ref' => $userId,
			'src' => 'referral',
		], '', '&', PHP_QUERY_RFC3986);
	}

	/**
	 * Public signup CTA that keeps a visitor's captured referral and source.
	 * Query/cookie priority matches capture; missing values fall back to the page defaults.
	 *
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $cookies
	 */
	public static function visitorSignupCtaUrl(
		array $request,
		array $cookies,
		string $defaultSrc = 'battlehall',
		int $defaultRef = PublicSeo::SIGNUP_REF,
	): string {
		$ref = self::publicCodeFrom($request, $cookies);
		if ($ref <= 0) {
			$ref = $defaultRef;
		}

		$src = self::sourceFrom($request, $cookies);
		if ($src === null) {
			$src = $defaultSrc;
		}

		return PublicSeo::signupCtaUrl($src, $ref);
	}

	/**
	 * Sanitized visitor tracking to carry across public hosts.
	 *
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $cookies
	 * @return array<string, int|string>
	 */
	public static function visitorTrackingQuery(array $request, array $cookies): array
	{
		$query = [];
		$ref = self::publicCodeFrom($request, $cookies);
		if ($ref > 0) {
			$query['ref'] = $ref;
		}
		$src = self::sourceFrom($request, $cookies);
		if ($src !== null) {
			$query['src'] = $src;
		}

		return $query;
	}

	/**
	 * Append sanitized visitor ref/src onto a public navigation URL.
	 * Leaves the URL unchanged when the visitor has no tracking.
	 *
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $cookies
	 */
	public static function urlWithVisitorTracking(string $url, array $request, array $cookies): string
	{
		if ($url === '') {
			return $url;
		}

		$query = self::visitorTrackingQuery($request, $cookies);
		if ($query === []) {
			return $url;
		}

		$separator = str_contains($url, '?') ? '&' : '?';

		return $url.$separator.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
	}

	/**
	 * Per-universe register-form state for a public code.
	 *
	 * Active universes keep the resolved user id. Inactive universes keep the
	 * referrer name with id 0 so the form can explain the dropped invite
	 * instead of looking like the link never arrived.
	 *
	 * @return array<int, array{id: int, name: string, status: string}>
	 */
	public function registerStates(DatabaseInterface $db, int $publicCode): array
	{
		if ($publicCode <= 0) {
			return [];
		}

		$universeIds = self::isAlias($publicCode)
			? array_keys(self::ALIASES[$publicCode])
			: Universe::availableUniverses();

		$map = [];
		foreach ($universeIds as $uniId) {
			$uniId = (int) $uniId;
			if ($uniId <= 0) {
				continue;
			}

			$userId = self::isAlias($publicCode)
				? self::aliasUserId($publicCode, $uniId)
				: $publicCode;
			if ($userId <= 0) {
				continue;
			}

			$referrer = $this->lookupReferrerInUniverse($db, $userId, $uniId);
			if ($referrer === null) {
				continue;
			}

			if ($this->isRefActive($uniId)) {
				$map[$uniId] = [
					'id'     => $referrer['id'],
					'name'   => $referrer['name'],
					'status' => self::STATUS_OK,
				];
				continue;
			}

			$map[$uniId] = [
				'id'     => 0,
				'name'   => $referrer['name'],
				'status' => self::STATUS_INACTIVE,
			];
		}

		return $map;
	}

	/**
	 * Lobby capture: prefer query `ref`, else cookies, else `referralID`. Persist on success.
	 * Also captures/persists channel source independently of referral resolution.
	 *
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $cookies
	 * @return array{id: int, name: string, universe: int, code: int}
	 */
	public function capture(DatabaseInterface $db, array $request, array $cookies): array
	{
		$this->captureSignupSource($request, $cookies);

		return $this->resolve($db, $request, $cookies, null);
	}

	/**
	 * Register show/send. When $universeId is set, resolve for that universe only.
	 * Refreshes the source cookie alongside referral resolution.
	 *
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $cookies
	 * @return array{id: int, name: string, universe: int, code: int}
	 */
	public function resolveForRegister(
		DatabaseInterface $db,
		array $request,
		array $cookies,
		?int $universeId = null,
	): array {
		$this->captureSignupSource($request, $cookies);

		return $this->resolve($db, $request, $cookies, $universeId);
	}

	/**
	 * Read channel source from request/cookie and persist the cookie when present.
	 * Does not clear the source cookie when referral resolution fails.
	 *
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $cookies
	 */
	public function captureSignupSource(array $request, array $cookies): ?string
	{
		$source = self::sourceFrom($request, $cookies);
		if ($source !== null) {
			$this->persistSourceCookie($source);
		}

		return $source;
	}

	/**
	 * Per-universe resolved referrers for a public code (JS dropdown sync).
	 *
	 * @return array<int, array{id: int, name: string}>
	 */
	public function resolveByUniverse(DatabaseInterface $db, int $publicCode): array
	{
		if ($publicCode <= 0) {
			return [];
		}

		$map = [];
		$universeIds = self::isAlias($publicCode)
			? array_keys(self::ALIASES[$publicCode])
			: Universe::availableUniverses();

		foreach ($universeIds as $uniId) {
			$uniId = (int) $uniId;
			if ($uniId <= 0 || !$this->isRefActive($uniId)) {
				continue;
			}

			$userId = self::isAlias($publicCode)
				? self::aliasUserId($publicCode, $uniId)
				: $publicCode;
			if ($userId <= 0) {
				continue;
			}

			$referrer = $this->lookupReferrerInUniverse($db, $userId, $uniId);
			if ($referrer === null) {
				continue;
			}

			$map[$uniId] = [
				'id'   => $referrer['id'],
				'name' => $referrer['name'],
			];
		}

		return $map;
	}

	/**
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $cookies
	 * @return array{id: int, name: string, universe: int, code: int}
	 */
	private function resolve(
		DatabaseInterface $db,
		array $request,
		array $cookies,
		?int $universeId,
	): array {
		$publicCode = self::publicCodeFrom($request, $cookies);
		if ($publicCode <= 0) {
			return $this->emptyReferral();
		}

		$fromRefQuery = self::intFromMixed($request['ref'] ?? 0) > 0;
		$fromCookie = !$fromRefQuery && self::intFromMixed($cookies[self::COOKIE_REF] ?? 0) > 0;
		$clearOnMiss = $fromRefQuery
			|| (!$fromCookie && self::intFromMixed($request['referralID'] ?? 0) > 0);

		if (self::isAlias($publicCode)) {
			$referrer = $this->resolveAlias($db, $publicCode, $universeId);
		} else {
			$referrer = $this->resolveRawId($db, $publicCode, $universeId, $fromCookie, $cookies);
		}

		if ($referrer === null) {
			if ($clearOnMiss) {
				$this->clearCookies();
			}

			return $this->emptyReferral();
		}

		$activeUni = ($universeId !== null && $universeId > 0)
			? $universeId
			: (int) $referrer['universe'];
		if (!$this->isRefActive($activeUni)) {
			return $this->emptyReferral();
		}

		$this->persistCookies($publicCode, (int) $referrer['universe']);

		$referrer['code'] = $publicCode;

		return $referrer;
	}

	/**
	 * @return array{id: int, name: string, universe: int}|null
	 */
	private function resolveAlias(DatabaseInterface $db, int $publicCode, ?int $universeId): ?array
	{
		if ($universeId !== null && $universeId > 0) {
			$userId = self::aliasUserId($publicCode, $universeId);
			if ($userId <= 0) {
				return null;
			}

			return $this->lookupReferrerInUniverse($db, $userId, $universeId);
		}

		foreach (self::ALIASES[$publicCode] as $uniId => $userId) {
			$uniId = (int) $uniId;
			$userId = (int) $userId;
			if ($uniId <= 0 || $userId <= 0 || !$this->isRefActive($uniId)) {
				continue;
			}

			$referrer = $this->lookupReferrerInUniverse($db, $userId, $uniId);
			if ($referrer !== null) {
				return $referrer;
			}
		}

		return null;
	}

	/**
	 * @param array<string, mixed> $cookies
	 * @return array{id: int, name: string, universe: int}|null
	 */
	private function resolveRawId(
		DatabaseInterface $db,
		int $id,
		?int $universeId,
		bool $fromCookie,
		array $cookies,
	): ?array {
		$scopeUni = ($universeId !== null && $universeId > 0) ? $universeId : 0;
		if ($scopeUni <= 0 && $fromCookie) {
			$scopeUni = (int) ($cookies[self::COOKIE_REF_UNI] ?? 0);
		}

		if ($scopeUni > 0) {
			$referrer = $this->lookupReferrerInUniverse($db, $id, $scopeUni);
			// Cookie uni can go stale; fall back to global id lookup when scoping came from cookie only.
			if ($referrer === null && $fromCookie && ($universeId === null || $universeId <= 0)) {
				$referrer = $this->lookupReferrer($db, $id);
			}

			return $referrer;
		}

		return $this->lookupReferrer($db, $id);
	}

	private function isRefActive(int $universeId): bool
	{
		if ($universeId <= 0) {
			return false;
		}

		return (bool) ($this->refActiveChecker)($universeId);
	}

	/**
	 * @return array{id: int, name: string, universe: int, code: int}
	 */
	private function emptyReferral(): array
	{
		return ['id' => 0, 'name' => '', 'universe' => 0, 'code' => 0];
	}

	/**
	 * @return array{id: int, name: string, universe: int}|null
	 */
	private function lookupReferrer(DatabaseInterface $db, int $referralId): ?array
	{
		$row = $db->selectSingle(
			'SELECT id, username, universe FROM %%USERS%% WHERE id = :referralID;',
			[':referralID' => $referralId]
		);

		return $this->mapReferrerRow($row);
	}

	/**
	 * @return array{id: int, name: string, universe: int}|null
	 */
	private function lookupReferrerInUniverse(DatabaseInterface $db, int $referralId, int $universeId): ?array
	{
		$row = $db->selectSingle(
			'SELECT id, username, universe FROM %%USERS%% WHERE id = :referralID AND universe = :universe;',
			[
				':referralID' => $referralId,
				':universe'   => $universeId,
			]
		);

		return $this->mapReferrerRow($row);
	}

	/**
	 * @param array<string, mixed>|false|null $row
	 * @return array{id: int, name: string, universe: int}|null
	 */
	private function mapReferrerRow($row): ?array
	{
		if (!is_array($row) || empty($row['id'])) {
			return null;
		}

		return [
			'id'       => (int) $row['id'],
			'name'     => (string) ($row['username'] ?? ''),
			'universe' => (int) ($row['universe'] ?? 0),
		];
	}

	private static function requestIntParam(string $name): int
	{
		$raw = self::rawRequestValue($name);
		if ($raw === null || is_array($raw) || is_object($raw) || is_bool($raw)) {
			return 0;
		}

		return HTTP::_GP($name, 0);
	}

	private static function requestStringParam(string $name): string
	{
		$raw = self::rawRequestValue($name);
		if ($raw === null || is_array($raw) || is_object($raw) || is_bool($raw)) {
			return '';
		}

		return HTTP::_GP($name, '');
	}

	private static function rawRequestValue(string $name): mixed
	{
		if (array_key_exists($name, $_POST)) {
			return $_POST[$name];
		}
		if (array_key_exists($name, $_GET)) {
			return $_GET[$name];
		}
		if (array_key_exists($name, $_REQUEST) && !array_key_exists($name, $_COOKIE)) {
			return $_REQUEST[$name];
		}

		return null;
	}

	private static function intFromMixed(mixed $raw): int
	{
		if (is_int($raw)) {
			return $raw;
		}
		if (is_string($raw) || is_float($raw)) {
			return (int) $raw;
		}

		return 0;
	}

	private function persistCookies(int $publicCode, int $universeId): void
	{
		$expire = TIMESTAMP + self::COOKIE_TTL_SECONDS;
		($this->cookieWriter)(self::COOKIE_REF, (string) $publicCode, $expire);
		($this->cookieWriter)(self::COOKIE_REF_UNI, (string) $universeId, $expire);
	}

	private function persistSourceCookie(string $source): void
	{
		$expire = TIMESTAMP + self::COOKIE_TTL_SECONDS;
		($this->cookieWriter)(self::COOKIE_SRC, $source, $expire);
	}

	private function clearCookies(): void
	{
		// Only clear referral cookies. Channel source persists independently.
		$expire = TIMESTAMP - 3600;
		($this->cookieWriter)(self::COOKIE_REF, '', $expire);
		($this->cookieWriter)(self::COOKIE_REF_UNI, '', $expire);
	}
}
