-- SQLite: e-mail único, sessão única (um dispositivo por vez) e verificação em 2 etapas.
-- Se houver e-mails repetidos, o índice único falha: corrija os cadastros e rode de novo
-- (consulta em docs/BANCO-DE-DADOS.md).

UPDATE usuarios SET email = LOWER(TRIM(email)) WHERE email IS NOT NULL;
UPDATE usuarios SET email = NULL WHERE email = '';
CREATE UNIQUE INDEX uq_usuarios_email ON usuarios (email);

-- Hash do token da sessão válida: logar em outro dispositivo troca o hash e derruba a sessão anterior.
ALTER TABLE usuarios ADD COLUMN sessao_hash VARCHAR(64) NULL;

-- Verificação em 2 etapas: NULL (desligada), 'email' ou 'app' (TOTP, segredo em base32).
ALTER TABLE usuarios ADD COLUMN dois_fatores VARCHAR(10) NULL;
ALTER TABLE usuarios ADD COLUMN dois_fatores_segredo VARCHAR(64) NULL;
-- Último passo TOTP aceito (30 s cada): o mesmo código não serve duas vezes.
ALTER TABLE usuarios ADD COLUMN dois_fatores_passo BIGINT NULL;
