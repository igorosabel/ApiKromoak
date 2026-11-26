<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\Component\Card\GetCardImage;

use Osumi\OsumiFramework\Core\OComponent;
use Osumi\OsumiFramework\Web\OStreamResponse;
use Osumi\OsumiFramework\App\DTO\CardDTO;
use Osumi\OsumiFramework\App\Service\CardService;
use Osumi\OsumiFramework\App\Utils\JsonResponse;

/**
 * Streams private images belonging to unlocked cards.
 */
class GetCardImageComponent extends OComponent {
	private CardService $cs;

	/**
	 * Initialize the component and inject the card service.
	 *
	 * @param array $vars Initial component properties.
	 */
	public function __construct(array $vars = []) {
		parent::__construct($vars);

		$this->cs = inject(CardService::class);
	}

	/**
	 * Return an image only if the selected user has unlocked the card.
	 *
	 * @param CardDTO $dto User and card identifiers.
	 * @return OStreamResponse Image stream or JSON error response.
	 */
	public function run(CardDTO $dto): OStreamResponse {
		if (
			!$dto->isValid() ||
			!$dto->hasValidUserId() ||
			!$dto->hasValidCardId()
		) {
			return JsonResponse::create([
				'status' => 'invalid_request'
			], 400);
		}

		$filename = $this->cs->getImageFilename(
			$dto->id_user,
			$dto->id_card
		);

		if ($filename === null) {
			return $this->notFound();
		}

		$path = $this->resolveImagePath($filename);

		if ($path === null) {
			return $this->notFound();
		}

		$image_info = @getimagesize($path);

		if ($image_info === false) {
			return $this->notFound();
		}

		$mime_type = match ($image_info[2]) {
			IMAGETYPE_PNG => 'image/png',
			IMAGETYPE_JPEG => 'image/jpeg',
			default => null
		};

		if ($mime_type === null) {
			return $this->notFound();
		}

		$stream = @fopen($path, 'rb');

		if ($stream === false) {
			return $this->notFound();
		}

		return new OStreamResponse(
			$stream,
			[
				'Content-Type' => $mime_type,
				'Cache-Control' => 'private, no-store',
				'Content-Disposition' => 'inline',
				'X-Content-Type-Options' => 'nosniff'
			]
		);
	}

	/**
	 * Resolve an image filename within the private cards directory.
	 *
	 * Rejects directory traversal, invalid filenames and symbolic links
	 * pointing outside the cards directory.
	 *
	 * @param string $filename Private image filename.
	 * @return string|null Absolute image path or null when unavailable.
	 */
	private function resolveImagePath(
		string $filename
	): ?string {
		if (
			$filename === '' ||
			$filename !== basename($filename) ||
			str_contains($filename, '\\') ||
			str_contains($filename, "\0")
		) {
			return null;
		}

		$directory = realpath(
			$this->getConfig()->getDir('base') .
			'storage/cards'
		);

		if (
			$directory === false ||
			!is_dir($directory)
		) {
			return null;
		}

		$path = realpath(
			$directory . DIRECTORY_SEPARATOR . $filename
		);

		if (
			$path === false ||
			!str_starts_with(
				$path,
				$directory . DIRECTORY_SEPARATOR
			) ||
			!is_file($path) ||
			!is_readable($path)
		) {
			return null;
		}

		return $path;
	}

	/**
	 * Create a generic response for unavailable images.
	 *
	 * @return OStreamResponse JSON response with HTTP status 404.
	 */
	private function notFound(): OStreamResponse {
		return JsonResponse::create([
			'status' => 'not_found'
		], 404);
	}
}
