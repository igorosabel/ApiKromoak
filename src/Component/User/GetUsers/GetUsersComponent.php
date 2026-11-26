<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\Component\User\GetUsers;

use Osumi\OsumiFramework\Core\OComponent;
use Osumi\OsumiFramework\Web\OStreamResponse;
use Osumi\OsumiFramework\App\Service\UserService;
use Osumi\OsumiFramework\App\Utils\JsonResponse;

/**
 * Returns the available users and their collection progress.
 */
class GetUsersComponent extends OComponent {
	private UserService $us;

	/**
	 * Initialize the component and inject the user service.
	 *
	 * @param array $vars Initial component properties.
	 */
	public function __construct(array $vars = []) {
		parent::__construct($vars);

		$this->us = inject(UserService::class);
	}

	/**
	 * Retrieve the users and return their collection progress.
	 *
	 * @return OStreamResponse JSON response containing the users.
	 */
	public function run(): OStreamResponse {
		return JsonResponse::create([
			'status' => 'ok',
			'users' => $this->us->getUsers()
		]);
	}
}
