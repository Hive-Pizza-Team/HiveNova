<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Guards login CSS data URIs against the base64/PNG corruption that caused
 * net::ERR_INVALID_URL on the public login and battleHall pages.
 */
class LoginCssDataUriTest extends TestCase
{
	public function testLoginCssDataUrisDecodeAsValidPngImages(): void
	{
		$path = ROOT_PATH.'styles/resource/css/login/main.css';
		$this->assertFileExists($path);

		$css = file_get_contents($path);
		$this->assertNotFalse($css);

		$matched = preg_match_all(
			'#data:image/([a-z0-9+.-]+);base64,([A-Za-z0-9+/=]+)#i',
			$css,
			$matches,
			PREG_SET_ORDER
		);
		$this->assertGreaterThan(0, $matched, 'expected at least one data URI in login CSS');

		foreach ($matches as $index => $match) {
			$mime = strtolower($match[1]);
			$b64 = $match[2];
			$label = 'data URI #'.($index + 1).' (image/'.$mime.')';

			$binary = base64_decode($b64, true);
			$this->assertNotFalse($binary, $label.' must be valid base64');
			$this->assertNotSame('', $binary, $label.' must not decode to empty');

			$info = @getimagesizefromstring($binary);
			$this->assertNotFalse($info, $label.' must be a valid image payload');
			$this->assertSame(IMAGETYPE_PNG, $info[2], $label.' must be a PNG');
		}
	}
}
