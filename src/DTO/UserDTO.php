<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\DTO;

use Osumi\OsumiFramework\DTO\ODTO;
use Osumi\OsumiFramework\DTO\ODTOField;

/**
 * Request data identifying a user.
 */
class UserDTO extends ODTO {
	#[ODTOField(required: true)]
	public ?int $id_user = null;

	/**
	 * Check whether the user identifier is valid.
	 *
	 * @return bool Whether the user identifier is valid.
	 */
	public function hasValidUserId(): bool {
		return $this->id_user !== null &&
			$this->id_user > 0 &&
			$this->id_user <= 2147483647;
	}
}
