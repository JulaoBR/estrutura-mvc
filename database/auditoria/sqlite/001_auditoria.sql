-- SQLite: auditoria (quem incluiu, alterou ou excluiu cada registro). Ver docs/AUDITORIA.md.
-- Fica no banco de auditoria (AUDITORIA_DB_*) ou, sem ele, no banco do cliente.

CREATE TABLE auditoria (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    operacao     CHAR(32)     NOT NULL, -- agrupa o que uma requisição gravou
    sequencia    INTEGER      NOT NULL, -- ordem dentro da operação
    criado_em    DATETIME     NOT NULL,
    usuario_id   INTEGER      NULL,
    usuario_nome VARCHAR(150) NULL,
    ip           VARCHAR(45)  NULL,
    origem       VARCHAR(255) NULL,     -- 'PUT /api/usuarios/5' ou 'terminal: scripts/criar-usuario.php'
    acao         VARCHAR(20)  NOT NULL, -- inclusao, alteracao, exclusao, exclusao_virtual, restauracao
    tabela       VARCHAR(64)  NOT NULL,
    registro_id  VARCHAR(64)  NOT NULL,
    campos       TEXT         NULL,     -- títulos dos campos alterados: 'Nome, E-mail'
    resumo       TEXT         NULL,     -- 'Nome: Ana → Ana Maria · E-mail: (vazio) → ana@x.com'
    antes        TEXT         NULL,     -- JSON
    depois       TEXT         NULL,     -- JSON
    UNIQUE (operacao, sequencia)
);

CREATE INDEX idx_auditoria_registro ON auditoria (tabela, registro_id);
CREATE INDEX idx_auditoria_criado_em ON auditoria (criado_em);
CREATE INDEX idx_auditoria_usuario ON auditoria (usuario_id);
