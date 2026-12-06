-- SQLite: executado automaticamente quando o arquivo do banco ainda não existe.

CREATE TABLE usuarios (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    nome       VARCHAR(150) NOT NULL,
    login      VARCHAR(100) NOT NULL UNIQUE,
    email      VARCHAR(150) NULL,
    senha_hash VARCHAR(255) NOT NULL,
    ativo      INTEGER      NOT NULL DEFAULT 1,
    criado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE login_tentativas (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    login     VARCHAR(100) NOT NULL,
    ip        VARCHAR(45)  NOT NULL,
    criado_em DATETIME     NOT NULL
);

CREATE INDEX idx_login_tentativas ON login_tentativas (login, ip, criado_em);

-- Usuário inicial para testes: login "admin", senha "admin".
-- Troque a senha ou remova este usuário antes de usar o sistema de verdade.
INSERT INTO usuarios (nome, login, senha_hash)
VALUES ('Administrador', 'admin', '$2y$10$k9ydAfbDWFe5Qs/H3BmlWeOp4d127fOepenDLSMupFJ4GItkIGJue');
