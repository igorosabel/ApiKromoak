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
		$this->test_core->db_container = new ODBContainer();

		$core = $this->test_core;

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
}
