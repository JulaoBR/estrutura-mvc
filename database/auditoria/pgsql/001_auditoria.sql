-- PostgreSQL: auditoria (quem incluiu, alterou ou excluiu cada registro). Ver docs/AUDITORIA.md.
-- Fica no banco de auditoria (AUDITORIA_DB_*) ou, sem ele, no banco do cliente.

CREATE TABLE auditoria (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    operacao     CHAR(32)     NOT NULL,
    sequencia    INTEGER      NOT NULL,
    criado_em    TIMESTAMP    NOT NULL,
    usuario_id   INTEGER      NULL,
    usuario_nome VARCHAR(150) NULL,
    ip           VARCHAR(45)  NULL,
    origem       VARCHAR(255) NULL,
    acao         VARCHAR(20)  NOT NULL,
    tabela       VARCHAR(64)  NOT NULL,
    registro_id  VARCHAR(64)  NOT NULL,
    campos       TEXT         NULL,
    resumo       TEXT         NULL,
    antes        TEXT         NULL,
    depois       TEXT         NULL,
    UNIQUE (operacao, sequencia)
);

CREATE INDEX idx_auditoria_registro ON auditoria (tabela, registro_id);
CREATE INDEX idx_auditoria_criado_em ON auditoria (criado_em);
CREATE INDEX idx_auditoria_usuario ON auditoria (usuario_id);
