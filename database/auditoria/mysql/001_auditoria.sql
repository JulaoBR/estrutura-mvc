-- MySQL / MariaDB: auditoria (quem incluiu, alterou ou excluiu cada registro). Ver docs/AUDITORIA.md.
-- Fica no banco de auditoria (AUDITORIA_DB_*) ou, sem ele, no banco do cliente.

CREATE TABLE auditoria (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    operacao     CHAR(32)     NOT NULL,
    sequencia    INT UNSIGNED NOT NULL,
    criado_em    DATETIME     NOT NULL,
    usuario_id   INT UNSIGNED NULL,
    usuario_nome VARCHAR(150) NULL,
    ip           VARCHAR(45)  NULL,
    origem       VARCHAR(255) NULL,
    acao         VARCHAR(20)  NOT NULL,
    tabela       VARCHAR(64)  NOT NULL,
    registro_id  VARCHAR(64)  NOT NULL,
    campos       TEXT         NULL,
    resumo       TEXT         NULL,
    antes        MEDIUMTEXT   NULL,
    depois       MEDIUMTEXT   NULL,
    UNIQUE KEY uq_auditoria_operacao (operacao, sequencia),
    INDEX idx_auditoria_registro (tabela, registro_id),
    INDEX idx_auditoria_criado_em (criado_em),
    INDEX idx_auditoria_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
