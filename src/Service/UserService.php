<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\Service;

use PDO;
use Osumi\OsumiFramework\Core\OService;
use Osumi\OsumiFramework\ORM\ODB;

/**
 * Provides the user list and collection progress.
 */
class UserService extends OService {
	/**
	 * Retrieve all users and their current collection progress in ID order.
	 *
	 * @return list<array{id: int, name: string, unlocked: int, total: int}>
	 *         Users and progress.
	 */
	public function getUsers(): array {
		$db = ODB::getInstance();

		$sql = 'SELECT u.`id`, u.`name`,
			COUNT(uc.`id_card`) AS `total`,
			SUM(CASE WHEN uc.`unlocked` = 1 THEN 1 ELSE 0 END) AS `unlocked`
			FROM `user` u
			LEFT JOIN `user_card` uc ON uc.`id_user` = u.`id`
			GROUP BY u.`id`, u.`name`
			ORDER BY u.`id` ASC';

		$stmt = $db->query($sql);
		$users = [];

		foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
			$users[] = [
				'id' => (int) $row['id'],
				'name' => (string) $row['name'],
				'unlocked' => (int) $row['unlocked'],
				'total' => (int) $row['total']
			];
		}

		return $users;
	}
}
