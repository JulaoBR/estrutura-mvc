-- PostgreSQL: links de "esqueci minha senha". Guarda só o hash do token, nunca o token.

CREATE TABLE senha_recuperacoes (
    id         INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    usuario_id INTEGER     NOT NULL REFERENCES usuarios (id),
    token_hash CHAR(64)    NOT NULL UNIQUE,
    ip         VARCHAR(45) NOT NULL,
    expira_em  TIMESTAMP   NOT NULL,
    usado_em   TIMESTAMP   NULL,
    criado_em  TIMESTAMP   NOT NULL
);

CREATE INDEX idx_senha_recuperacoes_usuario ON senha_recuperacoes (usuario_id, criado_em);
