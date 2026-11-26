<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\Tests\Integration;

use DateTimeImmutable;
use PDO;
use Osumi\OsumiFramework\Core\OCore;
use Osumi\OsumiFramework\Core\OConfig;
use Osumi\OsumiFramework\ORM\ODB;
use Osumi\OsumiFramework\ORM\ODBContainer;
use Osumi\OsumiFramework\App\Service\CardService;
use Osumi\OsumiFramework\App\Service\UserService;
use Osumi\OsumiFramework\Web\ORequest;
use Osumi\OsumiFramework\Web\OStreamResponse;
use Osumi\OsumiFramework\App\DTO\UserDTO;
use Osumi\OsumiFramework\App\DTO\CardDTO;
use Osumi\OsumiFramework\App\DTO\UnlockCardDTO;
use Osumi\OsumiFramework\App\Component\User\GetUsers\GetUsersComponent;
use Osumi\OsumiFramework\App\Component\Card\GetCollection\GetCollectionComponent;
use Osumi\OsumiFramework\App\Component\Card\UnlockCard\UnlockCardComponent;
use Osumi\OsumiFramework\App\Component\Card\GetCardImage\GetCardImageComponent;
use PHPUnit\Framework\TestCase;

final class CollectionServiceTest extends TestCase {
	private ?PDO $db = null;
	private ?OCore $test_core = null;
	private mixed $previous_core = null;
	private CardService $cards;
	private UserService $users;

	/**
	 * Initialize the framework configuration and create isolated temporary
	 * tables using the application database connection settings.
	 *
	 * Real application tables are never modified by these tests.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		global $core;

		$this->previous_core = $core;

		$this->test_core = new OCore();
		$this->test_core->config = new OConfig(
			dirname(__DIR__, 2) . '/'
		);

		$this->test_core->config->setLog(
			'name',
			'kromoak-test'
		);
		$this->test_core->db_container = new ODBContainer();

		$core = $this->test_core;

		require_once $core->config->getDir('ofw_tools') . 'functions.php';

		$this->db = ODB::getInstance();

		$this->db->exec('CREATE TEMPORARY TABLE `user` (
			`id` INT PRIMARY KEY,
			`name` VARCHAR(50) NOT NULL
		) ENGINE=InnoDB');

		$this->db->exec('CREATE TEMPORARY TABLE `card` (
			`id` INT PRIMARY KEY,
			`number` INT NOT NULL,
			`name` VARCHAR(100) NOT NULL,
			`image` VARCHAR(255) NOT NULL
		) ENGINE=InnoDB');

		$this->db->exec('CREATE TEMPORARY TABLE `user_card` (
			`id_user` INT NOT NULL,
			`id_card` INT NOT NULL,
			`code` CHAR(4) NOT NULL,
			`activation_date` DATE NOT NULL,
			`unlocked` TINYINT(1) NOT NULL DEFAULT 0,
			`unlocked_at` DATETIME NULL,
			`failed_attempts` INT NOT NULL DEFAULT 0,
			`blocked_until` DATETIME NULL,
			`created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			`updated_at` DATETIME NULL,
			PRIMARY KEY (`id_user`, `id_card`)
		) ENGINE=InnoDB');

		$this->db->exec("INSERT INTO `user` VALUES
			(1, 'User A'),
			(2, 'User B'),
			(3, 'User C')");

		$this->db->exec("INSERT INTO `card` VALUES
			(10, 2, 'Second', 'second.png'),
			(20, 1, 'First', 'first.png'),
			(30, 3, 'Third', 'third.png')");

		$this->db->exec("INSERT INTO `user_card`
			(`id_user`, `id_card`, `code`, `activation_date`)
			VALUES
			(1, 10, '0047', '2026-12-01'),
			(1, 20, '1234', '2026-12-02'),
			(1, 30, '4321', '2026-12-03'),
			(2, 10, '6789', '2026-12-02'),
			(2, 20, '5678', '2026-12-01')");

		$this->cards = new CardService();
		$this->users = new UserService();
	}

	/**
	 * Close the test database connection, automatically removing all
	 * temporary tables, and restore the previous framework core.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		global $core;

		try {
			if (
				$this->db !== null &&
				$this->db->inTransaction()
			) {
				$this->db->rollBack();
			}
		} finally {
			unset($this->cards, $this->users);

			$this->db = null;

			$this->test_core?->db_container?->closeAllConnections();
			$this->test_core = null;

			$core = $this->previous_core;
			$this->previous_core = null;
		}
	}

	/**
	 * Verify progress, including a user with no assignments.
	 *
	 * @return void
	 */
	public function testUsersAndProgress(): void {
		self::assertSame([
			[
				'id' => 1,
				'name' => 'User A',
				'unlocked' => 0,
				'total' => 3
			],
			[
				'id' => 2,
				'name' => 'User B',
				'unlocked' => 0,
				'total' => 2
			],
			[
				'id' => 3,
				'name' => 'User C',
				'unlocked' => 0,
				'total' => 0
			]
		], $this->users->getUsers());
	}

	/**
	 * Verify ordering by catalogue number, hidden fields and missing users.
	 *
	 * @return void
	 */
	public function testCollectionVisibility(): void {
		self::assertSame([
			[
				'id' => 20,
				'number' => 1,
				'unlocked' => false
			],
			[
				'id' => 10,
				'number' => 2,
				'unlocked' => false
			],
			[
				'id' => 30,
				'number' => 3,
				'unlocked' => false
			]
		], $this->cards->getCollection(1));

		self::assertSame(
			[],
			$this->cards->getCollection(3)
		);

		self::assertNull(
			$this->cards->getCollection(999)
		);
	}

	/**
	 * Verify a successful unlock, progress update, timestamp
	 * and separate user collections.
	 *
	 * @return void
	 */
	public function testUnlockAndImageVisibility(): void {
		self::assertNull(
			$this->cards->getImageFilename(1, 10)
		);

		$now = new DateTimeImmutable(
			'2026-12-01T09:00:00+01:00'
		);

		$expected = [
			'id' => 10,
			'number' => 2,
			'unlocked' => true,
			'name' => 'Second',
			'image_url' => '/users/1/cards/10/image'
		];

		self::assertSame([
			'status' => 'unlocked',
			'card' => $expected
		], $this->cards->unlock(1, 10, '0047', $now));

		self::assertSame(
			$expected,
			$this->cards->getCollection(1)[1]
		);

		self::assertSame(
			'second.png',
			$this->cards->getImageFilename(1, 10)
		);

		self::assertNull(
			$this->cards->getImageFilename(2, 10)
		);

		self::assertNull(
			$this->cards->getImageFilename(1, 999)
		);

		self::assertSame(
			1,
			$this->users->getUsers()[0]['unlocked']
		);

		self::assertSame(
			0,
			$this->users->getUsers()[1]['unlocked']
		);

		$row = $this->db->query(
			'SELECT `unlocked_at`, `updated_at`
			FROM `user_card`
			WHERE `id_user` = 1 AND `id_card` = 10'
		)->fetch(PDO::FETCH_ASSOC);

		self::assertSame(
			'2026-12-01 09:00:00',
			$row['unlocked_at']
		);

		self::assertSame(
			$row['unlocked_at'],
			$row['updated_at']
		);
	}

	/**
	 * Verify incorrect, other-user, future and nonexistent
	 * assignments remain locked.
	 *
	 * @return void
	 */
	public function testRejectedUnlocks(): void {
		$now = new DateTimeImmutable(
			'2026-12-02T09:00:00+01:00'
		);

		self::assertSame(
			['status' => 'invalid_code'],
			$this->cards->unlock(1, 10, '1111', $now)
		);

		self::assertSame(
			['status' => 'invalid_code'],
			$this->cards->unlock(2, 10, '0047', $now)
		);

		self::assertSame(
			['status' => 'invalid_format'],
			$this->cards->unlock(1, 10, '47', $now)
		);

		self::assertSame(
			['status' => 'not_available'],
			$this->cards->unlock(1, 30, '4321', $now)
		);

		self::assertSame(
			['status' => 'not_found'],
			$this->cards->unlock(1, 999, '1234', $now)
		);

		self::assertSame(
			['status' => 'not_found'],
			$this->cards->unlock(999, 10, '1234', $now)
		);

		self::assertSame(
			['status' => 'not_found'],
			$this->cards->unlock(2, 30, '4321', $now)
		);

		self::assertSame(
			0,
			$this->users->getUsers()[0]['unlocked']
		);

		self::assertSame(
			0,
			$this->users->getUsers()[1]['unlocked']
		);

		self::assertNull(
			$this->db->query(
				'SELECT `unlocked_at`
				FROM `user_card`
				WHERE `id_user` = 1 AND `id_card` = 10'
			)->fetchColumn()
		);
	}

	/**
	 * Verify a past card can be unlocked and repeated requests
	 * preserve the original timestamp.
	 *
	 * @return void
	 */
	public function testPastCardAndRepeatedUnlock(): void {
		$first = new DateTimeImmutable(
			'2026-12-04T10:15:00+01:00'
		);

		$second = new DateTimeImmutable(
			'2026-12-05T11:30:00+01:00'
		);

		self::assertSame(
			'unlocked',
			$this->cards->unlock(
				1, 10, '0047', $first
			)['status']
		);

		self::assertSame(
			'already_unlocked',
			$this->cards->unlock(
				1, 10, '0047', $second
			)['status']
		);

		$row = $this->db->query(
			'SELECT `unlocked_at`, `updated_at`
			FROM `user_card`
			WHERE `id_user` = 1 AND `id_card` = 10'
		)->fetch(PDO::FETCH_ASSOC);

		self::assertSame(
			'2026-12-04 10:15:00',
			$row['unlocked_at']
		);

		self::assertSame(
			$row['unlocked_at'],
			$row['updated_at']
		);

		self::assertSame(
			1,
			$this->users->getUsers()[0]['unlocked']
		);
	}

	/**
	 * Verify that the fifth failed attempt blocks the card,
	 * that correct codes are rejected during the block
	 * and that the card can be unlocked after expiration.
	 *
	 * @return void
	 */
	public function testAttemptLimitAndRecovery(): void {
		$now = new DateTimeImmutable(
			'2026-12-02T09:00:00+01:00'
		);

		for ($i = 0; $i < 4; $i++) {
			self::assertSame(
				['status' => 'invalid_code'],
				$this->cards->unlock(
					1, 10, '9999', $now
				)
			);
		}

		self::assertSame(
			[
				'status' => 'too_many_attempts',
				'retry_after' => 1800
			],
			$this->cards->unlock(
				1, 10, '9999', $now
			)
		);

		$row = $this->db->query(
			'SELECT `failed_attempts`, `blocked_until`, `unlocked`
			FROM `user_card`
			WHERE `id_user` = 1 AND `id_card` = 10'
		)->fetch(PDO::FETCH_ASSOC);

		self::assertSame(
			5,
			(int) $row['failed_attempts']
		);

		self::assertSame(
			'2026-12-02 08:30:00',
			$row['blocked_until']
		);

		self::assertFalse(
			(bool) $row['unlocked']
		);

		$during_block = $now->modify('+10 minutes');

		self::assertSame(
			[
				'status' => 'too_many_attempts',
				'retry_after' => 1200
			],
			$this->cards->unlock(
				1, 10, '0047', $during_block
			)
		);

		self::assertSame(
			[
				'status' => 'too_many_attempts',
				'retry_after' => 1
			],
			$this->cards->unlock(
				1,
				10,
				'0047',
				$now->modify('+1799 seconds')
			)
		);

		$after_block = $now->modify('+30 minutes');

		self::assertSame(
			'unlocked',
			$this->cards->unlock(
				1, 10, '0047', $after_block
			)['status']
		);

		$row = $this->db->query(
			'SELECT `failed_attempts`, `blocked_until`, `unlocked_at`
			FROM `user_card`
			WHERE `id_user` = 1 AND `id_card` = 10'
		)->fetch(PDO::FETCH_ASSOC);

		self::assertSame(
			0,
			(int) $row['failed_attempts']
		);

		self::assertNull(
			$row['blocked_until']
		);

		self::assertSame(
			'2026-12-02 09:30:00',
			$row['unlocked_at']
		);
	}

	/**
	 * Verify that blocking an assignment does not affect
	 * other cards or other users.
	 *
	 * @return void
	 */
	public function testAttemptLimitIsIndependent(): void {
		$now = new DateTimeImmutable(
			'2026-12-02T09:00:00+01:00'
		);

		for ($i = 0; $i < 5; $i++) {
			$this->cards->unlock(
				1, 10, '9999', $now
			);
		}

		self::assertSame(
			'too_many_attempts',
			$this->cards->unlock(
				1, 10, '0047', $now
			)['status']
		);

		self::assertSame(
			'unlocked',
			$this->cards->unlock(
				1, 20, '1234', $now
			)['status']
		);

		self::assertSame(
			'unlocked',
			$this->cards->unlock(
				2, 10, '6789', $now
			)['status']
		);

		self::assertNull(
			$this->cards->getImageFilename(1, 10)
		);

		self::assertSame(
			'second.png',
			$this->cards->getImageFilename(2, 10)
		);

		self::assertSame(
			1,
			$this->users->getUsers()[0]['unlocked']
		);

		self::assertSame(
			1,
			$this->users->getUsers()[1]['unlocked']
		);
	}

	/**
	 * Verify that invalid formats and future cards do not
	 * consume attempts, and that expiration starts a new
	 * set of five attempts.
	 *
	 * @return void
	 */
	public function testAttemptCounterReset(): void {
		$before = new DateTimeImmutable(
			'2026-12-01T09:00:00+01:00'
		);

		for ($i = 0; $i < 5; $i++) {
			self::assertSame(
				['status' => 'not_available'],
				$this->cards->unlock(
					1, 20, '9999', $before
				)
			);
		}

		$now = new DateTimeImmutable(
			'2026-12-02T09:00:00+01:00'
		);

		for ($i = 0; $i < 5; $i++) {
			self::assertSame(
				['status' => 'invalid_format'],
				$this->cards->unlock(
					1, 20, '12', $now
				)
			);
		}

		self::assertSame(
			0,
			(int) $this->db->query(
				'SELECT `failed_attempts`
				FROM `user_card`
				WHERE `id_user` = 1 AND `id_card` = 20'
			)->fetchColumn()
		);

		for ($i = 0; $i < 4; $i++) {
			self::assertSame(
				['status' => 'invalid_code'],
				$this->cards->unlock(
					1, 20, '9999', $now
				)
			);
		}

		self::assertSame(
			'too_many_attempts',
			$this->cards->unlock(
				1, 20, '9999', $now
			)['status']
		);

		$after = $now->modify('+30 minutes');

		self::assertSame(
			['status' => 'invalid_code'],
			$this->cards->unlock(
				1, 20, '9999', $after
			)
		);

		$row = $this->db->query(
			'SELECT `failed_attempts`, `blocked_until`
			FROM `user_card`
			WHERE `id_user` = 1 AND `id_card` = 20'
		)->fetch(PDO::FETCH_ASSOC);

		self::assertSame(
			1,
			(int) $row['failed_attempts']
		);

		self::assertNull(
			$row['blocked_until']
		);

		self::assertSame(
			'unlocked',
			$this->cards->unlock(
				1, 20, '1234', $after
			)['status']
		);

		self::assertSame(
			0,
			(int) $this->db->query(
				'SELECT `failed_attempts`
				FROM `user_card`
				WHERE `id_user` = 1 AND `id_card` = 20'
			)->fetchColumn()
		);
	}

	/**
	 * Create a framework request with the supplied parameters.
	 *
	 * @param array<string, mixed> $params Request parameters.
	 * @param string $method HTTP method.
	 * @return ORequest Framework request instance.
	 */
	private function createRequest(
		array $params = [],
		string $method = 'GET'
	): ORequest {
		return new ORequest([
			'method' => $method,
			'headers' => [],
			'params' => $params
		]);
	}

	/**
	 * Verify the status code and decoded body of a JSON
	 * response and close its stream.
	 *
	 * @param OStreamResponse $response Response to verify.
	 * @param int $status_code Expected HTTP status.
	 * @param array $expected Expected JSON data.
	 * @return void
	 */
	private function assertJsonResponse(
		OStreamResponse $response,
		int $status_code,
		array $expected
	): void {
		try {
			self::assertSame(
				$status_code,
				$response->getStatusCode()
			);

			self::assertSame(
				$expected,
				json_decode(
					stream_get_contents(
						$response->getStream()
					),
					true,
					512,
					JSON_THROW_ON_ERROR
				)
			);
		} finally {
			$response->close();
		}
	}

	/**
	 * Verify DTO validation, component responses,
	 * successful unlocks and HTTP rate limit responses.
	 *
	 * @return void
	 */
	public function testApiComponents(): void {
		// Make fixtures available independently of the real date.
		$this->db->exec(
			"UPDATE `user_card`
			SET `activation_date` = '2000-01-01'"
		);

		$users_component = new GetUsersComponent();
		$collection_component = new GetCollectionComponent();
		$unlock_component = new UnlockCardComponent();

		$this->assertJsonResponse(
			$users_component->run(),
			200,
			[
				'status' => 'ok',
				'users' => $this->users->getUsers()
			]
		);

		$this->assertJsonResponse(
			$collection_component->run(
				new UserDTO(
					$this->createRequest([
						'id_user' => '1'
					])
				)
			),
			200,
			[
				'status' => 'ok',
				'cards' => $this->cards->getCollection(1)
			]
		);

		$this->assertJsonResponse(
			$collection_component->run(
				new UserDTO(
					$this->createRequest([
						'id_user' => '999'
					])
				)
			),
			404,
			['status' => 'not_found']
		);

		$this->assertJsonResponse(
			$collection_component->run(
				new UserDTO(
					$this->createRequest([
						'id_user' => '-1'
					])
				)
			),
			400,
			['status' => 'invalid_request']
		);

		$this->assertJsonResponse(
			$unlock_component->run(
				new UnlockCardDTO(
					$this->createRequest([
						'id_user' => '1',
						'id_card' => '10'
					], 'POST')
				)
			),
			422,
			['status' => 'invalid_format']
		);

		$this->assertJsonResponse(
			$unlock_component->run(
				new UnlockCardDTO(
					$this->createRequest([
						'id_user' => '1',
						'id_card' => '10',
						'code' => '0047'
					], 'POST')
				)
			),
			200,
			[
				'status' => 'unlocked',
				'card' => [
					'id' => 10,
					'number' => 2,
					'unlocked' => true,
					'name' => 'Second',
					'image_url' => '/users/1/cards/10/image'
				]
			]
		);

		for ($i = 0; $i < 4; $i++) {
			$this->assertJsonResponse(
				$unlock_component->run(
					new UnlockCardDTO(
						$this->createRequest([
							'id_user' => '1',
							'id_card' => '20',
							'code' => '9999'
						], 'POST')
					)
				),
				422,
				['status' => 'invalid_code']
			);
		}

		$response = $unlock_component->run(
			new UnlockCardDTO(
				$this->createRequest([
					'id_user' => '1',
					'id_card' => '20',
					'code' => '9999'
				], 'POST')
			)
		);

		self::assertSame(
			'1800',
			$response->getHeaders()['Retry-After']
		);

		$this->assertJsonResponse(
			$response,
			429,
			[
				'status' => 'too_many_attempts',
				'retry_after' => 1800
			]
		);
	}

	/**
	 * Verify private image delivery, assignment authorization
	 * and protection against directory traversal.
	 *
	 * @return void
	 */
	public function testImageComponent(): void {
		$config = $this->test_core->config;

		$original_base = $config->getDir('base');

		$directory = sys_get_temp_dir()
			. '/kromoak-'
			. bin2hex(random_bytes(8));

		$storage = $directory . '/storage';
		$cards_directory = $storage . '/cards';

		$png = base64_decode(
			'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lXcAAAAASUVORK5CYII=',
			true
		);

		self::assertNotFalse($png);

		try {
			self::assertTrue(
				mkdir($cards_directory, 0700, true)
			);

			self::assertSame(
				strlen($png),
				file_put_contents(
					$cards_directory . '/second.png',
					$png
				)
			);

			self::assertSame(
				strlen($png),
				file_put_contents(
					$storage . '/outside.png',
					$png
				)
			);

			$config->setDir(
				'base',
				$directory . '/'
			);

			$component = new GetCardImageComponent();

			$dto = new CardDTO(
				$this->createRequest([
					'id_user' => '1',
					'id_card' => '10'
				])
			);

			$this->assertJsonResponse(
				$component->run($dto),
				404,
				['status' => 'not_found']
			);

			self::assertSame(
				'unlocked',
				$this->cards->unlock(
					1,
					10,
					'0047',
					new DateTimeImmutable(
						'2026-12-02T09:00:00+01:00'
					)
				)['status']
			);

			$response = $component->run($dto);

			try {
				self::assertSame(
					200,
					$response->getStatusCode()
				);

				self::assertSame(
					'image/png',
					$response->getHeaders()['Content-Type']
				);

				self::assertSame(
					'private, no-store',
					$response->getHeaders()['Cache-Control']
				);

				self::assertSame(
					$png,
					stream_get_contents(
						$response->getStream()
					)
				);
			} finally {
				$response->close();
			}

			$this->assertJsonResponse(
				$component->run(
					new CardDTO(
						$this->createRequest([
							'id_user' => '2',
							'id_card' => '10'
						])
					)
				),
				404,
				['status' => 'not_found']
			);

			$this->db->exec(
				"UPDATE `card`
				SET `image` = 'missing.png'
				WHERE `id` = 10"
			);

			$this->assertJsonResponse(
				$component->run($dto),
				404,
				['status' => 'not_found']
			);

			$this->db->exec(
				"UPDATE `card`
				SET `image` = '../outside.png'
				WHERE `id` = 10"
			);

			$this->assertJsonResponse(
				$component->run($dto),
				404,
				['status' => 'not_found']
			);
		} finally {
			$config->setDir(
				'base',
				$original_base
			);

			if (is_file($cards_directory . '/second.png')) {
				unlink($cards_directory . '/second.png');
			}

			if (is_file($storage . '/outside.png')) {
				unlink($storage . '/outside.png');
			}

			if (is_dir($cards_directory)) {
				rmdir($cards_directory);
			}

			if (is_dir($storage)) {
				rmdir($storage);
			}

			if (is_dir($directory)) {
				rmdir($directory);
			}
		}
	}
}
