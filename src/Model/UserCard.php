<?php declare(strict_types=1);

namespace Osumi\OsumiFramework\App\Model;

use Osumi\OsumiFramework\ORM\OModel;
use Osumi\OsumiFramework\ORM\OPK;
use Osumi\OsumiFramework\ORM\OField;
use Osumi\OsumiFramework\ORM\OCreatedAt;
use Osumi\OsumiFramework\ORM\OUpdatedAt;
use Osumi\OsumiFramework\ORM\ODeletedAt;

class UserCard extends OModel {
	#[OPK(
		comment: '',
		nullable: false,
		type: OField::NUMBER,
		incr: false,
		ref: 'user.id'
	)]
	public ?int $id_user;

	#[OPK(
		comment: '',
		nullable: false,
		type: OField::NUMBER,
		incr: false,
		ref: 'card.id'
	)]
	public ?int $id_card;

	#[OField(
		comment: '',
		nullable: false,
		type: OField::TEXT,
		max: 4
	)]
	public ?string $code;

	#[OField(
		comment: '',
		nullable: false,
		type: OField::DATE
	)]
	public ?string $activation_date;

	#[OField(
		comment: '',
		nullable: false,
		type: OField::BOOL,
		default: false
	)]
	public ?bool $unlocked;

	#[OField(
		comment: '',
		nullable: true,
		type: OField::DATETIME
	)]
	public ?string $unlocked_at;

	#[OCreatedAt(
		comment: ''
	)]
	public ?string $created_at;

	#[OUpdatedAt(
		comment: ''
	)]
	public ?string $updated_at;
}
