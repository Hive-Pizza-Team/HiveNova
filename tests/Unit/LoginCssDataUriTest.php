<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Guards login CSS data URIs against the base64/PNG corruption that caused
 * net::ERR_INVALID_URL on the public login and battleHall pages, and against
 * truncated PNGs whose headers still parse.
 */
class LoginCssDataUriTest extends TestCase
{
	private const LOGIN_CSS = 'styles/resource/css/login/main.css';

	/**
	 * .box-out-footer-center payload from ff410627: valid base64, PNG header
	 * readable, but IDAT is truncated (126 bytes vs 210 in the original).
	 */
	private const TRUNCATED_FOOTER_CENTER =
		'iVBORw0KGgoAAAANSUhEUgAAAA4AAAATCAYAAACgADyUAAAAGXRFWHRTb2Z0d2FyZQBBZG9iZSBJbWFnZVJlYWR5ccllPAAAAGpJREFUeNpilJGRYSAOMDEQDUaVjiodVTqqlASlAAEGAPtXAIpjong9AAAAAElFTkSuQmCC';

	public function testLoginCssDataUrisDecodeAsCompletePngImages(): void
	{
		$path = ROOT_PATH.self::LOGIN_CSS;
		$this->assertFileExists($path);

		$css = file_get_contents($path);
		$this->assertNotFalse($css);

		$matched = preg_match_all(
			'#data:image/([a-z0-9+.-]+);base64,([A-Za-z0-9+/=]+)#i',
			$css,
			$matches,
			PREG_SET_ORDER
		);
		$this->assertSame(25, $matched, 'expected 25 data URIs in login CSS');

		foreach ($matches as $index => $match) {
			$mime = strtolower($match[1]);
			$b64 = $match[2];
			$label = 'data URI #'.($index + 1).' (image/'.$mime.')';

			$binary = base64_decode($b64, true);
			$this->assertNotFalse($binary, $label.' must be valid base64');
			$this->assertNotSame('', $binary, $label.' must not decode to empty');

			$info = @getimagesizefromstring($binary);
			$this->assertNotFalse($info, $label.' must be a valid image header');
			$this->assertSame(IMAGETYPE_PNG, $info[2], $label.' must be a PNG');

			$this->assertCompletePng($binary, $label);
		}
	}

	public function testTruncatedFooterCenterPayloadFailsChunkWalk(): void
	{
		$binary = base64_decode(self::TRUNCATED_FOOTER_CENTER, true);
		$this->assertNotFalse($binary);
		// Header-only checks still pass, which is why the earlier test missed this.
		$info = @getimagesizefromstring($binary);
		$this->assertNotFalse($info);
		$this->assertSame(IMAGETYPE_PNG, $info[2]);

		$this->expectException(\PHPUnit\Framework\AssertionFailedError::class);
		$this->assertCompletePng($binary, 'ff410627 .box-out-footer-center');
	}

	/**
	 * Walk every PNG chunk: declared length must fit, CRC32 must match,
	 * IHDR must be first and IEND last, with no trailing bytes.
	 */
	private function assertCompletePng(string $binary, string $label): void
	{
		$signature = "\x89PNG\r\n\x1a\n";
		$this->assertSame(
			$signature,
			substr($binary, 0, 8),
			$label.' must start with a PNG signature'
		);

		$offset = 8;
		$length = strlen($binary);
		$types = [];

		while ($offset < $length) {
			$remaining = $length - $offset;
			$this->assertGreaterThanOrEqual(
				8,
				$remaining,
				$label.' truncated chunk header at byte '.$offset
			);

			$chunkLen = unpack('N', substr($binary, $offset, 4))[1];
			$type = substr($binary, $offset + 4, 4);
			$this->assertMatchesRegularExpression(
				'/^[A-Za-z]{4}$/',
				$type,
				$label.' has an invalid chunk type at byte '.$offset
			);

			$needed = 12 + $chunkLen;
			$this->assertLessThanOrEqual(
				$remaining,
				$needed,
				sprintf(
					'%s chunk %s declares %d data bytes but only %d bytes remain in the file',
					$label,
					$type,
					$chunkLen,
					$remaining
				)
			);

			$typeAndData = substr($binary, $offset + 4, 4 + $chunkLen);
			$storedCrc = unpack('N', substr($binary, $offset + 8 + $chunkLen, 4))[1];
			$calcCrc = unpack('N', hash('crc32b', $typeAndData, true))[1];
			$this->assertSame(
				$calcCrc,
				$storedCrc,
				sprintf('%s chunk %s CRC32 mismatch', $label, $type)
			);

			$types[] = $type;
			$offset += $needed;

			if ($type === 'IEND') {
				$this->assertSame(
					$length,
					$offset,
					$label.' has trailing bytes after IEND'
				);
				break;
			}
		}

		$this->assertNotSame([], $types, $label.' must contain at least one chunk');
		$this->assertSame('IHDR', $types[0], $label.' first chunk must be IHDR');
		$this->assertSame('IEND', $types[array_key_last($types)], $label.' last chunk must be IEND');
	}
}
