-- MySQL / MariaDB: links de "esqueci minha senha". Guarda só o hash do token, nunca o token.

CREATE TABLE senha_recuperacoes (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64)     NOT NULL UNIQUE,
    ip         VARCHAR(45)  NOT NULL,
    expira_em  DATETIME     NOT NULL,
    usado_em   DATETIME     NULL,
    criado_em  DATETIME     NOT NULL,
    INDEX idx_senha_recuperacoes_usuario (usuario_id, criado_em),
    FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
