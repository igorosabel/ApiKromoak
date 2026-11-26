<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\Service;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;
use Osumi\OsumiFramework\App\Domain\UnlockPolicy;
use Osumi\OsumiFramework\Core\OService;
use Osumi\OsumiFramework\ORM\ODB;

/**
 * Handles collection visibility, atomic card unlocks,
 * failed attempts and image authorization.
 */
class CardService extends OService {
	private const int MAX_FAILED_ATTEMPTS = 5;
	private const int BLOCK_DURATION = 1800;

	/**
	 * Retrieve the user's cards in catalogue number order
	 * without exposing locked card data.
	 *
	 * @param int $id_user User identifier.
	 * @return list<array{id: int, number: int, unlocked: bool, name?: string, image_url?: string}>|null
	 *         Collection, or null when the user does not exist.
	 */
	public function getCollection(int $id_user): ?array {
		$db = ODB::getInstance();

		$stmt = $db->prepare(
			'SELECT `id` FROM `user` WHERE `id` = :id_user'
		);

		$stmt->execute([
			'id_user' => $id_user
		]);

		if ($stmt->fetchColumn() === false) {
			return null;
		}

		$sql = 'SELECT c.`id`, c.`number`, c.`name`, uc.`unlocked`
			FROM `user_card` uc
			INNER JOIN `card` c ON c.`id` = uc.`id_card`
			WHERE uc.`id_user` = :id_user
			ORDER BY c.`number` ASC';

		$stmt = $db->prepare($sql);

		$stmt->execute([
			'id_user' => $id_user
		]);

		$cards = [];

		foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
			$cards[] = $this->formatCard($id_user, $row);
		}

		return $cards;
	}

	/**
	 * Unlock a card when its code and date are valid,
	 * enforcing failed attempt limits and preserving
	 * the first unlock time.
	 *
	 * This method owns its transaction and must not be
	 * called inside another transaction.
	 *
	 * @param int $id_user User identifier.
	 * @param int $id_card Card identifier.
	 * @param string $code Four-digit code entered by the user.
	 * @param DateTimeImmutable|null $now Optional instant for deterministic tests.
	 * @return array{
	 *   status: string,
	 *   retry_after?: int,
	 *   card?: array{id: int, number: int, unlocked: bool, name?: string, image_url?: string}
	 * } Unlock outcome and optional response data.
	 * @throws Throwable If a database operation fails.
	 */
	public function unlock(
		int $id_user,
		int $id_card,
		string $code,
		?DateTimeImmutable $now = null
	): array {
		if (!UnlockPolicy::isValidCode($code)) {
			return ['status' => 'invalid_format'];
		}

		$db = ODB::getInstance();
		$db->beginTransaction();

		try {
			$sql = 'SELECT c.`id`, c.`number`, c.`name`,
				uc.`code`, uc.`activation_date`, uc.`unlocked`,
				uc.`failed_attempts`, uc.`blocked_until`
				FROM `user_card` uc
				INNER JOIN `card` c ON c.`id` = uc.`id_card`
				WHERE uc.`id_user` = :id_user
				AND uc.`id_card` = :id_card
				FOR UPDATE';

			$stmt = $db->prepare($sql);

			$stmt->execute([
				'id_user' => $id_user,
				'id_card' => $id_card
			]);

			$row = $stmt->fetch(PDO::FETCH_ASSOC);

			if ($row === false) {
				$db->commit();

				return ['status' => 'not_found'];
			}

			$timezone = new DateTimeZone('Europe/Madrid');

			$now = (
				$now ?? new DateTimeImmutable('now', $timezone)
			)->setTimezone($timezone);

			$status = UnlockPolicy::evaluate(
				$code,
				(string) $row['code'],
				(string) $row['activation_date'],
				(bool) $row['unlocked'],
				$now
			);

			if ($status === 'already_unlocked') {
				$db->commit();

				return [
					'status' => $status,
					'card' => $this->formatCard($id_user, $row)
				];
			}

			if ($status === 'not_available') {
				$db->commit();

				return ['status' => $status];
			}

			$failed_attempts = (int) $row['failed_attempts'];
			$blocked_until = $row['blocked_until'];

			if ($blocked_until !== null) {
				$expiration = new DateTimeImmutable(
					(string) $blocked_until,
					new DateTimeZone('UTC')
				);

				$retry_after = $expiration->getTimestamp()
					- $now->getTimestamp();

				if ($retry_after > 0) {
					$db->commit();

					return [
						'status' => 'too_many_attempts',
						'retry_after' => $retry_after
					];
				}

				// An expired block starts a fresh set of attempts.
				$failed_attempts = 0;
			}

			if ($status === 'invalid_code') {
				$result = $this->registerFailedAttempt(
					$id_user,
					$id_card,
					$failed_attempts,
					$now
				);

				$db->commit();

				return $result;
			}

			if ($status !== 'ready') {
				$db->commit();

				return ['status' => $status];
			}

			$timestamp = $now->format('Y-m-d H:i:s');

			$sql = 'UPDATE `user_card`
				SET `unlocked` = 1,
					`unlocked_at` = :unlocked_at,
					`failed_attempts` = 0,
					`blocked_until` = NULL,
					`updated_at` = :updated_at
				WHERE `id_user` = :id_user
				AND `id_card` = :id_card
				AND `unlocked` = 0';

			$stmt = $db->prepare($sql);

			$stmt->execute([
				'unlocked_at' => $timestamp,
				'updated_at' => $timestamp,
				'id_user' => $id_user,
				'id_card' => $id_card
			]);

			if ($stmt->rowCount() !== 1) {
				throw new \RuntimeException(
					'The card assignment could not be updated.'
				);
			}

			$row['unlocked'] = 1;

			$db->commit();

			return [
				'status' => 'unlocked',
				'card' => $this->formatCard($id_user, $row)
			];
		} catch (Throwable $e) {
			if ($db->inTransaction()) {
				$db->rollBack();
			}

			throw $e;
		}
	}

	/**
	 * Register an incorrect unlock code and establish a
	 * temporary block when the maximum number of attempts
	 * is reached.
	 *
	 * Must be called inside the unlock transaction while
	 * the assignment row is locked.
	 *
	 * @param int $id_user User identifier.
	 * @param int $id_card Card identifier.
	 * @param int $failed_attempts Previous failed attempt count.
	 * @param DateTimeImmutable $now Current instant.
	 * @return array{status: string, retry_after?: int}
	 *         Incorrect code or temporary block response.
	 */
	private function registerFailedAttempt(
		int $id_user,
		int $id_card,
		int $failed_attempts,
		DateTimeImmutable $now
	): array {
		$failed_attempts++;
		$blocked_until = null;

		$result = [
			'status' => 'invalid_code'
		];

		if ($failed_attempts >= self::MAX_FAILED_ATTEMPTS) {
			$blocked_until = $now
				->setTimezone(new DateTimeZone('UTC'))
				->setTimestamp(
					$now->getTimestamp() + self::BLOCK_DURATION
				)
				->format('Y-m-d H:i:s');

			$result = [
				'status' => 'too_many_attempts',
				'retry_after' => self::BLOCK_DURATION
			];
		}

		$db = ODB::getInstance();

		$sql = 'UPDATE `user_card`
			SET `failed_attempts` = :failed_attempts,
				`blocked_until` = :blocked_until,
				`updated_at` = :updated_at
			WHERE `id_user` = :id_user
			AND `id_card` = :id_card';

		$stmt = $db->prepare($sql);

		$stmt->execute([
			'failed_attempts' => $failed_attempts,
			'blocked_until' => $blocked_until,
			'updated_at' => $now->format('Y-m-d H:i:s'),
			'id_user' => $id_user,
			'id_card' => $id_card
		]);

		return $result;
	}

	/**
	 * Retrieve the private filename only when the
	 * specified user has unlocked the card.
	 *
	 * @param int $id_user User identifier.
	 * @param int $id_card Card identifier.
	 * @return string|null Private filename or null when access is not allowed.
	 */
	public function getImageFilename(
		int $id_user,
		int $id_card
	): ?string {
		$db = ODB::getInstance();

		$sql = 'SELECT c.`image` FROM `user_card` uc
			INNER JOIN `card` c ON c.`id` = uc.`id_card`
			WHERE uc.`id_user` = :id_user
			AND uc.`id_card` = :id_card
			AND uc.`unlocked` = 1';

		$stmt = $db->prepare($sql);

		$stmt->execute([
			'id_user' => $id_user,
			'id_card' => $id_card
		]);

		$image = $stmt->fetchColumn();

		return $image === false
			? null
			: (string) $image;
	}

	/**
	 * Convert a database row into a public card
	 * without exposing private metadata.
	 *
	 * @param int $id_user User identifier.
	 * @param array<string, mixed> $row Card and assignment row.
	 * @return array{id: int, number: int, unlocked: bool, name?: string, image_url?: string}
	 *         Public card data.
	 */
	private function formatCard(
		int $id_user,
		array $row
	): array {
		$id_card = (int) $row['id'];

		$card = [
			'id' => $id_card,
			'number' => (int) $row['number'],
			'unlocked' => (bool) $row['unlocked']
		];

		if ($card['unlocked']) {
			$card['name'] = (string) $row['name'];

			$card['image_url'] = '/users/' . $id_user
				. '/cards/' . $id_card . '/image';
		}

		return $card;
	}
}
