-- PostgreSQL

CREATE TABLE usuarios (
    id         INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nome       VARCHAR(150) NOT NULL,
    login      VARCHAR(100) NOT NULL UNIQUE,
    email      VARCHAR(150) NULL,
    senha_hash VARCHAR(255) NOT NULL,
    ativo      BOOLEAN      NOT NULL DEFAULT TRUE,
    criado_em  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE login_tentativas (
    id        INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    login     VARCHAR(100) NOT NULL,
    ip        VARCHAR(45)  NOT NULL,
    criado_em TIMESTAMP    NOT NULL
);

CREATE INDEX idx_login_tentativas ON login_tentativas (login, ip, criado_em);
