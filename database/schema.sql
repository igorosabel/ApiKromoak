CREATE TABLE `user` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(50) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT NULL,

  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `card` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `number` INT NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `image` VARCHAR(255) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT NULL,

  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_card_number` (`number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `user_card` (
  `id_user` INT NOT NULL,
  `id_card` INT NOT NULL,
  `code` CHAR(4) NOT NULL,
  `activation_date` DATE NOT NULL,
  `unlocked` TINYINT(1) NOT NULL DEFAULT 0,
  `unlocked_at` DATETIME DEFAULT NULL,
  `unlocked_at` DATETIME DEFAULT NULL,
  `failed_attempts` INT NOT NULL DEFAULT 0,
  `blocked_until` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT NULL,

  PRIMARY KEY (`id_user`, `id_card`),

  UNIQUE KEY `uk_user_card_code` (`code`),
  UNIQUE KEY `uk_user_card_date` (`id_user`, `activation_date`),

  KEY `idx_user_card_card` (`id_card`),

  CONSTRAINT `fk_user_card_user`
    FOREIGN KEY (`id_user`) REFERENCES `user` (`id`)
    ON DELETE CASCADE,

  CONSTRAINT `fk_user_card_card`
    FOREIGN KEY (`id_card`) REFERENCES `card` (`id`)
    ON DELETE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
