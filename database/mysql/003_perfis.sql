-- MySQL / MariaDB: perfis de acesso e suas permissões.
-- A permissão '*' libera tudo. Usuários que já existiam viram Administrador (mantém o acesso que tinham).

CREATE TABLE perfis (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome      VARCHAR(100) NOT NULL UNIQUE,
    criado_em DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE perfil_permissoes (
    perfil_id INT UNSIGNED NOT NULL,
    permissao VARCHAR(100) NOT NULL,
    PRIMARY KEY (perfil_id, permissao),
    CONSTRAINT fk_perfil_permissoes_perfil FOREIGN KEY (perfil_id) REFERENCES perfis (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE usuarios
    ADD perfil_id INT UNSIGNED NULL,
    ADD CONSTRAINT fk_usuarios_perfil FOREIGN KEY (perfil_id) REFERENCES perfis (id);

INSERT INTO perfis (nome) VALUES ('Administrador');
INSERT INTO perfil_permissoes (perfil_id, permissao) SELECT id, '*' FROM perfis WHERE nome = 'Administrador';
UPDATE usuarios SET perfil_id = (SELECT id FROM perfis WHERE nome = 'Administrador');
