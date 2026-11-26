<?php declare(strict_types=1);

use Osumi\OsumiFramework\Core\OCore;
use Osumi\OsumiFramework\Core\OConfig;
use Osumi\OsumiFramework\ORM\ODB;
use Osumi\OsumiFramework\ORM\ODBContainer;

require_once dirname(__DIR__) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

$core = new OCore();

$core->config = new OConfig(
	dirname(__DIR__) . '/'
);

$core->db_container = new ODBContainer();

$db = ODB::getInstance();

/**
 * Generate the activation dates for the Christmas collection.
 *
 * Weekdays receive one card and weekends receive two cards.
 *
 * @return list<string> Activation dates.
 */
function generateDates(): array {
	$dates = [];

	$date = new DateTimeImmutable(
		'2026-12-01',
		new DateTimeZone('Europe/Madrid')
	);

	for ($day = 1; $day <= 24; $day++) {
		$dates[] = $date->format('Y-m-d');

		if ((int) $date->format('N') >= 6) {
			$dates[] = $date->format('Y-m-d');
		}

		$date = $date->modify('+1 day');
	}

	return $dates;
}

/**
 * Generate a unique four-digit unlock code.
 *
 * @param array<string, bool> $used Previously generated codes.
 * @return string Unique four-digit code.
 */
function generateCode(array &$used): string {
	do {
		$code = sprintf(
			'%04d',
			random_int(0, 9999)
		);
	} while (isset($used[$code]));

	$used[$code] = true;

	return $code;
}

/**
 * Check whether the database is empty or contains
 * exclusively the temporary demonstration collection.
 *
 * @param PDO $db Database connection.
 * @return bool Whether initialization is allowed.
 */
function canInitialize(PDO $db): bool {
	$users = (int) $db->query(
		'SELECT COUNT(*) FROM `user`'
	)->fetchColumn();

	$cards = (int) $db->query(
		'SELECT COUNT(*) FROM `card`'
	)->fetchColumn();

	$assignments = (int) $db->query(
		'SELECT COUNT(*) FROM `user_card`'
	)->fetchColumn();

	if (
		$users === 0 &&
		$cards === 0 &&
		$assignments === 0
	) {
		return true;
	}

	if (
		$users !== 2 ||
		$cards !== 30 ||
		$assignments !== 60
	) {
		return false;
	}

	$names = $db->query(
		'SELECT `name`
		FROM `user`
		ORDER BY `name` ASC'
	)->fetchAll(PDO::FETCH_COLUMN);

	if ($names !== ['Demo A', 'Demo B']) {
		return false;
	}

	$demo_cards = (int) $db->query(
		"SELECT COUNT(*)
		FROM `card`
		WHERE `image` = 'demo.png'
		AND `name` LIKE 'Demo card %'"
	)->fetchColumn();

	return $demo_cards === 30;
}

/**
 * Replace the demonstration collection with the final one.
 *
 * All changes are executed within a single transaction.
 *
 * @param PDO $db Database connection.
 * @param list<string> $names User names.
 * @return void
 * @throws Throwable If initialization fails.
 */
function initializeCollection(
	PDO $db,
	array $names
): void {
	$dates = generateDates();

	if (count($dates) !== 30) {
		throw new RuntimeException(
			'Invalid activation calendar.'
		);
	}

	$used_codes = [];
	$card_ids = [];

	$first_order = range(1, 30);
	$second_order = range(1, 30);

	shuffle($first_order);

	do {
		shuffle($second_order);
	} while ($second_order === $first_order);

	$orders = [
		$first_order,
		$second_order
	];

	$db->beginTransaction();

	try {
		if (!canInitialize($db)) {
			throw new RuntimeException(
				'The database contains non-demonstration data. '
				. 'Initialization has been cancelled.'
			);
		}

		// Delete the demonstration collection.
		$db->exec(
			"DELETE FROM `user`
			WHERE `name` IN ('Demo A', 'Demo B')"
		);

		$db->exec(
			"DELETE FROM `card`
			WHERE `image` = 'demo.png'
			AND `name` LIKE 'Demo card %'"
		);

		// Create the final card catalogue.
		$stmt = $db->prepare(
			'INSERT INTO `card`
			(`number`, `name`, `image`)
			VALUES (:number, :name, :image)'
		);

		for ($number = 1; $number <= 30; $number++) {
			$stmt->execute([
				'number' => $number,
				'name' => $number . '. kromoa',
				'image' => sprintf('%03d.png', $number)
			]);

			$card_ids[$number] = (int) $db->lastInsertId();
		}

		// Create both users and their independent collections.
		$user_stmt = $db->prepare(
			'INSERT INTO `user` (`name`)
			VALUES (:name)'
		);

		$assignment_stmt = $db->prepare(
			'INSERT INTO `user_card`
			(`id_user`, `id_card`, `code`, `activation_date`)
			VALUES (:id_user, :id_card, :code, :activation_date)'
		);

		foreach ($names as $index => $name) {
			$user_stmt->execute([
				'name' => $name
			]);

			$id_user = (int) $db->lastInsertId();

			foreach ($orders[$index] as $position => $number) {
				$assignment_stmt->execute([
					'id_user' => $id_user,
					'id_card' => $card_ids[$number],
					'code' => generateCode($used_codes),
					'activation_date' => $dates[$position]
				]);
			}
		}

		$db->commit();

		fwrite(
			STDOUT,
			"Collection initialized successfully.\n"
			. "Users: 2\n"
			. "Cards: 30\n"
			. "Assignments: 60\n"
			. "Unique codes: " . count($used_codes) . "\n"
		);
	} catch (Throwable $e) {
		if ($db->inTransaction()) {
			$db->rollBack();
		}

		throw $e;
	}
}

/**
 * Escape a value for safe inclusion in an HTML document.
 *
 * @param string $value Value to escape.
 * @return string Escaped HTML text.
 */
function escapeHtml(string $value): string {
	return htmlspecialchars(
		$value,
		ENT_QUOTES | ENT_SUBSTITUTE,
		'UTF-8'
	);
}

/**
 * Export the existing collection as a printable HTML document.
 *
 * This operation is read-only and never regenerates codes.
 *
 * @param PDO $db Database connection.
 * @return void
 */
function exportCollection(PDO $db): void {
	$sql = 'SELECT
		u.`id` AS `id_user`,
		u.`name` AS `user_name`,
		c.`number`,
		c.`name` AS `card_name`,
		c.`image`,
		uc.`code`,
		uc.`activation_date`
		FROM `user_card` uc
		INNER JOIN `user` u ON u.`id` = uc.`id_user`
		INNER JOIN `card` c ON c.`id` = uc.`id_card`
		ORDER BY u.`id`, uc.`activation_date`, c.`number`';

	$rows = $db->query($sql)->fetchAll(
		PDO::FETCH_ASSOC
	);

	$users = [];

	foreach ($rows as $row) {
		if ($row['image'] === 'demo.png') {
			throw new RuntimeException(
				'The final collection has not been initialized.'
			);
		}

		$id_user = (int) $row['id_user'];

		if (!isset($users[$id_user])) {
			$users[$id_user] = [
				'name' => $row['user_name'],
				'cards' => []
			];
		}

		$users[$id_user]['cards'][] = $row;
	}

	if (count($users) !== 2 || count($rows) !== 60) {
		throw new RuntimeException(
			'The final collection is incomplete.'
		);
	}

	foreach ($users as $user) {
		if (count($user['cards']) !== 30) {
			throw new RuntimeException(
				'Invalid user collection size.'
			);
		}
	}

	echo '<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<title>Kromoak - Calendario privado</title>
<style>
	@page {
		size: A4 portrait;
		margin: 12mm;
	}
	body {
		font-family: Arial, sans-serif;
		color: #321d12;
		margin: 0;
		font-size: 12px;
	}
	h1 {
		color: #956342;
		font-size: 24px;
		margin: 0 0 4px;
	}
	h2 {
		font-size: 18px;
		margin: 0 0 8px;
	}
	p {
		margin: 0 0 10px;
	}
	table {
		width: 100%;
		border-collapse: collapse;
	}
	th, td {
		border: 1px solid #bda38d;
		padding: 4px 6px;
		text-align: center;
	}
	th {
		background: #f5e6d0;
	}
	td.name {
		text-align: left;
	}
	td.code {
		font-family: monospace;
		font-size: 14px;
		font-weight: bold;
		letter-spacing: 2px;
	}
	tr.weekend {
		background: #edf2ee;
	}
	tr {
		page-break-inside: avoid;
	}
	.page + .page {
		page-break-before: always;
	}
</style>
</head>
<body>';

	foreach ($users as $user) {
		echo '<section class="page">';

		echo '<h1>KROMOAK</h1>';

		echo '<h2>'
			. escapeHtml($user['name'])
			. ' - Diciembre 2026</h2>';

		echo '<p>Documento privado. '
			. 'No entregar a los niños.</p>';

		echo '<table>
			<thead>
				<tr>
					<th>Día</th>
					<th>Cromo</th>
					<th>Nombre</th>
					<th>Código</th>
					<th>Preparado</th>
				</tr>
			</thead>
			<tbody>';

		foreach ($user['cards'] as $card) {
			$date = new DateTimeImmutable(
				$card['activation_date']
			);

			$weekend = (int) $date->format('N') >= 6;

			echo $weekend
				? '<tr class="weekend">'
				: '<tr>';

			echo '<td>' . $date->format('d/m') . '</td>';

			echo '<td>'
				. (int) $card['number']
				. '</td>';

			echo '<td class="name">'
				. escapeHtml($card['card_name'])
				. '</td>';

			echo '<td class="code">'
				. escapeHtml($card['code'])
				. '</td>';

			echo '<td>&#9744;</td>';

			echo '</tr>';
		}

		echo '</tbody></table>';
		echo '</section>';
	}

	echo '</body></html>';
}

try {
	$mode = $argv[1] ?? '';

	switch ($mode) {
		case 'init':
			if (
				count($argv) !== 4 ||
				trim($argv[2]) === '' ||
				trim($argv[3]) === '' ||
				trim($argv[2]) === trim($argv[3]) ||
				in_array(trim($argv[2]), ['Demo A', 'Demo B'], true) ||
				in_array(trim($argv[3]), ['Demo A', 'Demo B'], true)
			) {
				throw new InvalidArgumentException(
					'Usage: php prepare-collection.php init Name1 Name2'
				);
			}

			initializeCollection(
				$db,
				[
					trim($argv[2]),
					trim($argv[3])
				]
			);

			break;

		case 'export':
			exportCollection($db);
			break;

		default:
			throw new InvalidArgumentException(
				'Available modes: init, export'
			);
	}
} catch (Throwable $e) {
	fwrite(
		STDERR,
		'Error: ' . $e->getMessage() . PHP_EOL
	);

	exit(1);
}
