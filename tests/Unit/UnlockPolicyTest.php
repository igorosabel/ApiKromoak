<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\Tests\Unit;

use DateTimeImmutable;
use Osumi\OsumiFramework\App\Domain\UnlockPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UnlockPolicyTest extends TestCase {
	/**
	 * Provide valid and invalid code formats, including leading zeroes.
	 *
	 * @return iterable<string, array{string, bool}> Code and expected validity.
	 */
	public static function codeProvider(): iterable {
		yield 'normal' => ['1234', true];
		yield 'leading zeros' => ['0047', true];
		yield 'all zeroes' => ['0000', true];
		yield 'too short' => ['123', false];
		yield 'too long' => ['12345', false];
		yield 'letters' => ['12ab', false];
		yield 'space' => [' 1234', false];
		yield 'newline' => ["1234\n", false];
		yield 'unicode digits' => ['１２３４', false];
		yield 'empty' => ['', false];
	}

	/**
	 * Ensure only exactly four ASCII digits are accepted.
	 *
	 * @param string $code Entered code.
	 * @param bool $expected Expected validity.
	 * @return void
	 */
	#[DataProvider('codeProvider')]
	public function testCodeFormat(string $code, bool $expected): void {
		self::assertSame($expected, UnlockPolicy::isValidCode($code));
	}

	/**
	 * Provide unlock scenarios with UTC instants around the Madrid date boundary.
	 *
	 * @return iterable<string, array{string, string, string, bool, string, string}> Unlock input and expected outcome.
	 */
	public static function unlockProvider(): iterable {
		yield 'correct on activation day' => ['0047', '0047', '2026-12-01', false, '2026-12-01T09:00:00+00:00', 'ready'];
		yield 'previous day card' => ['0047', '0047', '2026-12-01', false, '2026-12-03T09:00:00+00:00', 'ready'];
		yield 'incorrect' => ['0048', '0047', '2026-12-01', false, '2026-12-01T09:00:00+00:00', 'invalid_code'];
		yield 'before midnight' => ['0047', '0047', '2026-12-01', false, '2026-11-30T22:59:59+00:00', 'not_available'];
		yield 'at midnight in Madrid' => ['0047', '0047', '2026-12-01', false, '2026-11-30T23:00:00+00:00', 'ready'];
		yield 'future date hides code validity' => ['9999', '0047', '2026-12-02', false, '2026-12-01T09:00:00+00:00', 'not_available'];
		yield 'already unlocked' => ['9999', '0047', '2026-12-01', true, '2026-12-01T09:00:00+00:00', 'already_unlocked'];
		yield 'invalid format' => ['47', '0047', '2026-12-01', false, '2026-12-01T09:00:00+00:00', 'invalid_format'];
	}

	/**
	 * Verify the result of each unlock rule independently of persistence.
	 *
	 * @param string $code Entered code.
	 * @param string $expected_code Assigned code.
	 * @param string $activation_date Minimum activation date.
	 * @param bool $unlocked Current unlock state.
	 * @param string $now Current instant in ISO 8601 format.
	 * @param string $expected Expected outcome identifier.
	 * @return void
	 */
	#[DataProvider('unlockProvider')]
	public function testUnlockRules(string $code, string $expected_code, string $activation_date, bool $unlocked, string $now, string $expected): void {
		self::assertSame($expected, UnlockPolicy::evaluate($code, $expected_code, $activation_date, $unlocked, new DateTimeImmutable($now)));
	}
}
