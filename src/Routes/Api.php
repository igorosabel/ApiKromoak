<?php declare(strict_types=1);

use Osumi\OsumiFramework\Routing\ORoute;

use Osumi\OsumiFramework\App\Component\User\GetUsers\GetUsersComponent;

use Osumi\OsumiFramework\App\Component\Card\GetCollection\GetCollectionComponent;
use Osumi\OsumiFramework\App\Component\Card\UnlockCard\UnlockCardComponent;
use Osumi\OsumiFramework\App\Component\Card\GetCardImage\GetCardImageComponent;

ORoute::prefix('/users', static function (): void {
	ORoute::get(
		'/',
		GetUsersComponent::class
	);

	ORoute::prefix('/:id_user/cards', static function (): void {
		ORoute::get(
			'/',
			GetCollectionComponent::class
		);

		ORoute::post(
			'/:id_card/unlock',
			UnlockCardComponent::class
		);

		ORoute::get(
			'/:id_card/image',
			GetCardImageComponent::class
		);
	});
});
