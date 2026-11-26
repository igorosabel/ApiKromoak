<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\DTO;

use Osumi\OsumiFramework\DTO\ODTOField;

/**
 * Request data required to unlock a user's card.
 */
class UnlockCardDTO extends CardDTO {
	#[ODTOField(required: true)]
	public ?string $code = null;
}
