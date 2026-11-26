<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\Component\Card\GetCollection;

use Osumi\OsumiFramework\Core\OComponent;
use Osumi\OsumiFramework\Web\OStreamResponse;
use Osumi\OsumiFramework\App\DTO\UserDTO;
use Osumi\OsumiFramework\App\Service\CardService;
use Osumi\OsumiFramework\App\Utils\JsonResponse;

/**
 * Returns the card collection assigned to a user.
 */
class GetCollectionComponent extends OComponent {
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
	 * Retrieve the requested collection without exposing locked card data.
	 *
	 * @param UserDTO $dto User identifier.
	 * @return OStreamResponse JSON response containing the collection.
	 */
	public function run(UserDTO $dto): OStreamResponse {
		if (!$dto->isValid() || !$dto->hasValidUserId()) {
			return JsonResponse::create([
				'status' => 'invalid_request'
			], 400);
		}

		$cards = $this->cs->getCollection($dto->id_user);

		if ($cards === null) {
			return JsonResponse::create([
				'status' => 'not_found'
			], 404);
		}

		return JsonResponse::create([
			'status' => 'ok',
			'cards' => $cards
		]);
	}
}
