-- PostgreSQL: perfis de acesso e suas permissões.
-- A permissão '*' libera tudo. Usuários que já existiam viram Administrador (mantém o acesso que tinham).

CREATE TABLE perfis (
    id        INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    nome      VARCHAR(100) NOT NULL UNIQUE,
    criado_em TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE perfil_permissoes (
    perfil_id INTEGER      NOT NULL REFERENCES perfis (id),
    permissao VARCHAR(100) NOT NULL,
    PRIMARY KEY (perfil_id, permissao)
);

ALTER TABLE usuarios ADD COLUMN perfil_id INTEGER NULL REFERENCES perfis (id);

INSERT INTO perfis (nome) VALUES ('Administrador');
INSERT INTO perfil_permissoes (perfil_id, permissao) SELECT id, '*' FROM perfis WHERE nome = 'Administrador';
UPDATE usuarios SET perfil_id = (SELECT id FROM perfis WHERE nome = 'Administrador');
