-- SQLite: links de "esqueci minha senha". Guarda só o hash do token, nunca o token.

CREATE TABLE senha_recuperacoes (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    usuario_id INTEGER     NOT NULL REFERENCES usuarios (id),
    token_hash VARCHAR(64) NOT NULL UNIQUE,
    ip         VARCHAR(45) NOT NULL,
    expira_em  DATETIME    NOT NULL,
    usado_em   DATETIME    NULL,
    criado_em  DATETIME    NOT NULL
);

CREATE INDEX idx_senha_recuperacoes_usuario ON senha_recuperacoes (usuario_id, criado_em);
