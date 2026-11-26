<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Pure validation rules for a card unlock request.
 */
final class UnlockPolicy {
	/**
	 * Check whether the provided code consists of exactly four ASCII digits.
	 *
	 * @param string $code Code entered by the user.
	 * @return bool Whether the code has a valid format.
	 */
	public static function isValidCode(string $code): bool {
		return preg_match('/\A[0-9]{4}\z/', $code) === 1;
	}

	/**
	 * Evaluate the current assignment without modifying any data.
	 *
	 * @param string $code Code entered by the user.
	 * @param string $expected_code Code assigned to this user and card.
	 * @param string $activation_date Minimum activation date (Y-m-d).
	 * @param bool $unlocked Whether the card is already unlocked.
	 * @param DateTimeImmutable $now Current instant.
	 * @return string Result identifier: invalid_format, already_unlocked,
	 *                not_available, invalid_code or ready.
	 */
	public static function evaluate(
		string $code,
		string $expected_code,
		string $activation_date,
		bool $unlocked,
		DateTimeImmutable $now
	): string {
		if (!self::isValidCode($code)) {
			return 'invalid_format';
		}

		if ($unlocked) {
			return 'already_unlocked';
		}

		$today = $now->setTimezone(new DateTimeZone('Europe/Madrid'))->format('Y-m-d');
		if ($today < $activation_date) {
			return 'not_available';
		}

		if (!hash_equals($expected_code, $code)) {
			return 'invalid_code';
		}

		return 'ready';
	}
}
