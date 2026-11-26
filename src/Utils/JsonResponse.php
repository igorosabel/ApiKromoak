<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\Utils;

use RuntimeException;
use Throwable;
use Osumi\OsumiFramework\Web\OStreamResponse;

/**
 * Creates JSON responses for the REST API.
 */
final class JsonResponse {
	/**
	 * Encode the provided data and create a JSON HTTP response.
	 *
	 * @param array $data Response data.
	 * @param int $status_code HTTP status code.
	 * @param array<string, string> $headers Additional response headers.
	 * @return OStreamResponse JSON HTTP response.
	 * @throws Throwable If the response cannot be created.
	 */
	public static function create(
		array $data,
		int $status_code = 200,
		array $headers = []
	): OStreamResponse {
		$json = json_encode(
			$data,
			JSON_UNESCAPED_UNICODE |
			JSON_UNESCAPED_SLASHES |
			JSON_THROW_ON_ERROR
		);

		$stream = fopen('php://memory', 'w+b');

		if ($stream === false) {
			throw new RuntimeException(
				'Could not create JSON response stream.'
			);
		}

		try {
			if (fwrite($stream, $json) !== strlen($json)) {
				throw new RuntimeException(
					'Could not write JSON response.'
				);
			}

			if (!rewind($stream)) {
				throw new RuntimeException(
					'Could not rewind JSON response stream.'
				);
			}

			$default_headers = [
				'Content-Type' => 'application/json; charset=utf-8',
				'Cache-Control' => 'no-store',
				'X-Content-Type-Options' => 'nosniff'
			];

			return new OStreamResponse(
				$stream,
				$default_headers + $headers,
				$status_code
			);
		} catch (Throwable $e) {
			fclose($stream);
			throw $e;
		}
	}
}
