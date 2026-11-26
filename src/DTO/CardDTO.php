<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\DTO;

use Osumi\OsumiFramework\DTO\ODTOField;

/**
 * Request data identifying a user's card.
 */
class CardDTO extends UserDTO {
	#[ODTOField(required: true)]
	public ?int $id_card = null;

	/**
	 * Check whether the card identifier is valid.
	 *
	 * @return bool Whether the card identifier is valid.
	 */
	public function hasValidCardId(): bool {
		return $this->id_card !== null &&
			$this->id_card > 0 &&
			$this->id_card <= 2147483647;
	}
}
