<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\Tests\Unit;

use Osumi\OsumiFramework\App\Utils\JsonResponse;
use Osumi\OsumiFramework\Web\OStreamResponse;
use PHPUnit\Framework\TestCase;

final class JsonResponseTest extends TestCase {
	/**
	 * Verify that response data is correctly serialized as JSON.
	 *
	 * @return void
	 */
	public function testJsonResponse(): void {
		$data = [
			'status' => 'ok',
			'users' => [
				[
					'id' => 1,
					'name' => 'Test',
					'unlocked' => 0,
					'total' => 24
				]
			]
		];

		$response = JsonResponse::create($data);

		try {
			self::assertInstanceOf(
				OStreamResponse::class,
				$response
			);

			self::assertSame(
				200,
				$response->getStatusCode()
			);

			self::assertSame(
				$data,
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
	 * Verify that JSON responses preserve Unicode and special characters.
	 *
	 * @return void
	 */
	public function testSpecialCharacters(): void {
		$data = [
			'name' => 'Árbol, ñ, "quotes", $1, \\path',
			'message' => "Lehen lerroa\nBigarren lerroa",
			'code' => '0047',
			'unlocked' => false
		];

		$response = JsonResponse::create($data);

		try {
			self::assertSame(
				$data,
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
	 * Verify that an empty collection remains a JSON array.
	 *
	 * @return void
	 */
	public function testEmptyCollection(): void {
		$response = JsonResponse::create([
			'status' => 'ok',
			'cards' => []
		]);

		try {
			self::assertSame(
				'{"status":"ok","cards":[]}',
				stream_get_contents(
					$response->getStream()
				)
			);
		} finally {
			$response->close();
		}
	}

	/**
	 * Verify that custom HTTP status codes are preserved.
	 *
	 * @return void
	 */
	public function testErrorStatusCode(): void {
		$response = JsonResponse::create([
			'status' => 'not_found'
		], 404);

		try {
			self::assertSame(
				404,
				$response->getStatusCode()
			);

			self::assertSame(
				['status' => 'not_found'],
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
	 * Verify that the JSON response contains the required headers.
	 *
	 * @return void
	 */
	public function testResponseHeaders(): void {
		$response = JsonResponse::create([
			'status' => 'ok'
		]);

		try {
			$headers = $response->getHeaders();

			self::assertSame(
				'application/json; charset=utf-8',
				$headers['Content-Type']
			);

			self::assertSame(
				'no-store',
				$headers['Cache-Control']
			);

			self::assertSame(
				'nosniff',
				$headers['X-Content-Type-Options']
			);
		} finally {
			$response->close();
		}
	}

	/**
	 * Verify that additional HTTP headers are included in the response.
	 *
	 * @return void
	 */
	public function testAdditionalResponseHeaders(): void {
		$response = JsonResponse::create(
			[
				'status' => 'too_many_attempts',
				'retry_after' => 1800
			],
			429,
			[
				'Retry-After' => '1800'
			]
		);

		try {
			$headers = $response->getHeaders();

			self::assertSame(
				429,
				$response->getStatusCode()
			);

			self::assertSame(
				'1800',
				$headers['Retry-After']
			);

			self::assertSame(
				'application/json; charset=utf-8',
				$headers['Content-Type']
			);

			self::assertSame(
				'no-store',
				$headers['Cache-Control']
			);
		} finally {
			$response->close();
		}
	}
}
