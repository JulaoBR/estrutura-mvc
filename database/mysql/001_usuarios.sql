-- MySQL / MariaDB

CREATE TABLE usuarios (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome       VARCHAR(150) NOT NULL,
    login      VARCHAR(100) NOT NULL UNIQUE,
    email      VARCHAR(150) NULL,
    senha_hash VARCHAR(255) NOT NULL,
    ativo      TINYINT(1)   NOT NULL DEFAULT 1,
    criado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_tentativas (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    login     VARCHAR(100) NOT NULL,
    ip        VARCHAR(45)  NOT NULL,
    criado_em DATETIME     NOT NULL,
    INDEX idx_login_tentativas (login, ip, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
