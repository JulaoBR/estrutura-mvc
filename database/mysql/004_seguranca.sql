-- MySQL / MariaDB: e-mail único, sessão única (um dispositivo por vez) e verificação em 2 etapas.
-- Se houver e-mails repetidos, o índice único falha: corrija os cadastros e rode de novo
-- (consulta em docs/BANCO-DE-DADOS.md). ALTER faz commit sozinho no MySQL: veja o que ficou aplicado.

UPDATE usuarios SET email = LOWER(TRIM(email)) WHERE email IS NOT NULL;
UPDATE usuarios SET email = NULL WHERE email = '';
CREATE UNIQUE INDEX uq_usuarios_email ON usuarios (email);

ALTER TABLE usuarios
    ADD sessao_hash VARCHAR(64) NULL,          -- hash do token da sessão válida
    ADD dois_fatores VARCHAR(10) NULL,         -- NULL (desligada), 'email' ou 'app'
    ADD dois_fatores_segredo VARCHAR(64) NULL, -- segredo TOTP em base32
    ADD dois_fatores_passo BIGINT NULL;        -- último passo TOTP aceito
