<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\Component\Card\UnlockCard;

use Osumi\OsumiFramework\Core\OComponent;
use Osumi\OsumiFramework\Web\OStreamResponse;
use Osumi\OsumiFramework\App\DTO\UnlockCardDTO;
use Osumi\OsumiFramework\App\Service\CardService;
use Osumi\OsumiFramework\App\Utils\JsonResponse;

/**
 * Handles requests to unlock a card using its assigned code.
 */
class UnlockCardComponent extends OComponent {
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
	 * Validate the request and attempt to unlock the selected card.
	 *
	 * @param UnlockCardDTO $dto User, card and unlock code.
	 * @return OStreamResponse JSON response containing the unlock result.
	 */
	public function run(UnlockCardDTO $dto): OStreamResponse {
		if (
			!$dto->hasValidUserId() ||
			!$dto->hasValidCardId()
		) {
			return JsonResponse::create([
				'status' => 'invalid_request'
			], 400);
		}

		if (!$dto->isValid() || $dto->code === null) {
			return JsonResponse::create([
				'status' => 'invalid_format'
			], 422);
		}

		$result = $this->cs->unlock(
			$dto->id_user,
			$dto->id_card,
			$dto->code
		);

		$status_code = match ($result['status']) {
			'unlocked',
			'already_unlocked' => 200,

			'invalid_format',
			'invalid_code' => 422,

			'not_available' => 409,

			'not_found' => 404,

			'too_many_attempts' => 429,

			default => 500
		};

		$headers = [];

		if ($result['status'] === 'too_many_attempts') {
			$headers['Retry-After'] = (string) $result['retry_after'];
		}

		return JsonResponse::create(
			$result,
			$status_code,
			$headers
		);
	}
}
