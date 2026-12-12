-- ============================================================
-- IPA — Esquema MySQL (HostGator / cPanel)
-- Importar uma vez via phpMyAdmin: aba "Importar" > este arquivo
-- ============================================================

CREATE TABLE IF NOT EXISTS ipa_respostas (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    criado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cliente_id    VARCHAR(48)  NOT NULL,             -- id gerado pelo navegador (vincula o arquivamento)
    token         CHAR(32)     NOT NULL,             -- token secreto do link do relatório
    organizacao   VARCHAR(200) NOT NULL,
    nome          VARCHAR(200) NOT NULL,
    funcao        VARCHAR(200) NOT NULL,
    consentimento VARCHAR(48)  NOT NULL,             -- timestamp do aceite LGPD
    respostas     TEXT         NOT NULL,             -- JSON { "Q1_ABERTO": 11, ... } (36 palavras)
    score_a       TINYINT UNSIGNED NOT NULL,
    score_c       TINYINT UNSIGNED NOT NULL,
    score_p       TINYINT UNSIGNED NOT NULL,
    score_e       TINYINT UNSIGNED NOT NULL,
    total         SMALLINT UNSIGNED NOT NULL,        -- sempre 198 (validado no servidor)
    predominante  VARCHAR(20)  NOT NULL,
    regra         VARCHAR(32)  NOT NULL,
    relatorio     LONGTEXT     NULL,                 -- HTML completo do relatório (arquivado)
    ip            VARCHAR(45)  NULL,
    UNIQUE KEY uq_cliente (cliente_id),
    UNIQUE KEY uq_token (token),
    KEY idx_org (organizacao),
    KEY idx_criado (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/* Detalhe normalizado: uma linha por palavra respondida (36 por diagnóstico).
   Permite consultas SQL diretas (médias por palavra, distribuições etc.)
   sem depender do JSON da coluna `respostas`. */
CREATE TABLE IF NOT EXISTS ipa_respostas_palavras (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    resposta_id INT UNSIGNED NOT NULL,
    quadro      TINYINT UNSIGNED NOT NULL,             -- 1=Início, 2=Durante, 3=Término
    palavra_id  VARCHAR(24) NOT NULL,                  -- ex.: Q1_ABERTO
    estilo      CHAR(1) NOT NULL,                      -- A / C / P / E
    peso        TINYINT UNSIGNED NOT NULL,             -- 0..11
    CONSTRAINT fk_resp FOREIGN KEY (resposta_id) REFERENCES ipa_respostas(id) ON DELETE CASCADE,
    KEY idx_palavra (palavra_id),
    KEY idx_resposta (resposta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ipa_360 (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    criado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    avaliado      VARCHAR(200) NOT NULL,
    organizacao   VARCHAR(200) NOT NULL,
    relacao       VARCHAR(60)  NOT NULL,             -- Gestor(a) / Colega / Cliente / Outra (anônimo)
    respostas     TEXT         NOT NULL,             -- JSON (36 palavras)
    score_a       TINYINT UNSIGNED NOT NULL,
    score_c       TINYINT UNSIGNED NOT NULL,
    score_p       TINYINT UNSIGNED NOT NULL,
    score_e       TINYINT UNSIGNED NOT NULL,
    total         SMALLINT UNSIGNED NOT NULL,
    ip            VARCHAR(45)  NULL,
    KEY idx_avaliado (avaliado, organizacao),
    KEY idx_criado (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ipa_360_palavras (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    avaliacao_id INT UNSIGNED NOT NULL,
    quadro       TINYINT UNSIGNED NOT NULL,
    palavra_id   VARCHAR(24) NOT NULL,
    estilo       CHAR(1) NOT NULL,
    peso         TINYINT UNSIGNED NOT NULL,
    CONSTRAINT fk_360 FOREIGN KEY (avaliacao_id) REFERENCES ipa_360(id) ON DELETE CASCADE,
    KEY idx_palavra360 (palavra_id),
    KEY idx_avaliacao (avaliacao_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/* ===== Módulo Empresas (admin + acesso do gestor) ===== */

CREATE TABLE IF NOT EXISTS ipa_empresas (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    nome      VARCHAR(120) NOT NULL,
    codigo    VARCHAR(32)  NOT NULL,                 -- código opaco da URL (?e=)
    ativo     TINYINT(1)   NOT NULL DEFAULT 1,
    UNIQUE KEY uq_emp_nome (nome),
    UNIQUE KEY uq_emp_codigo (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ipa_gestores (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    criado_em  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    empresa_id INT UNSIGNED NOT NULL,
    nome       VARCHAR(120) NOT NULL,
    email      VARCHAR(190) NOT NULL,
    senha_hash VARCHAR(255) NOT NULL,                -- Argon2id/bcrypt (nunca texto puro)
    ativo      TINYINT(1)   NOT NULL DEFAULT 1,
    UNIQUE KEY uq_gestor_email (email),
    CONSTRAINT fk_gestor_emp FOREIGN KEY (empresa_id) REFERENCES ipa_empresas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/* Auditoria e bloqueio de força bruta dos logins (admin e gestores) */
CREATE TABLE IF NOT EXISTS ipa_login_log (
    id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    email     VARCHAR(190) NOT NULL DEFAULT '',
    ip        VARCHAR(45)  NOT NULL DEFAULT '',
    ok        TINYINT(1)   NOT NULL DEFAULT 0,
    KEY idx_login_janela (criado_em, ip),
    KEY idx_login_email (email, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/* vínculo dos diagnósticos com a empresa (nulo = registro avulso/legado) */
ALTER TABLE ipa_respostas ADD COLUMN empresa_id INT UNSIGNED NULL AFTER ip;
ALTER TABLE ipa_respostas ADD KEY idx_resp_empresa (empresa_id);
ALTER TABLE ipa_360 ADD COLUMN empresa_id INT UNSIGNED NULL AFTER ip;
ALTER TABLE ipa_360 ADD KEY idx_360_empresa (empresa_id);

/* Contas de acesso à Área Administrativa (além da chave mestra ADMIN_KEY) */
CREATE TABLE IF NOT EXISTS ipa_admins (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    criado_em  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    nome       VARCHAR(120) NOT NULL,
    email      VARCHAR(190) NOT NULL,
    senha_hash VARCHAR(255) NOT NULL,
    ativo      TINYINT(1)   NOT NULL DEFAULT 1,
    UNIQUE KEY uq_admin_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Migração "Funcionários, entrega do relatório e IA"
-- Rodar no phpMyAdmin, no banco onde o sistema está.
-- PURAMENTE ADITIVA: cria 1 tabela e acrescenta colunas; nada do
-- que já existe é apagado ou alterado.
-- PODE SER EXECUTADA MAIS DE UMA VEZ: cada item só é criado se
-- ainda não existir. Ao final, mostra a situação de cada item.
-- ============================================================

-- Funcionários cadastrados pelo responsável da empresa: cada um recebe um
-- código exclusivo (link pessoal ?f=CODIGO do IPA).
CREATE TABLE IF NOT EXISTS ipa_funcionarios (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    criado_em    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    empresa_id   INT UNSIGNED NOT NULL,
    nome         VARCHAR(200) NOT NULL,
    email        VARCHAR(190) NOT NULL,
    funcao       VARCHAR(120) NOT NULL,
    area_atuacao VARCHAR(120) NOT NULL,
    segmento     VARCHAR(120) NOT NULL,
    obs          VARCHAR(500) NULL,
    codigo       VARCHAR(32)  NOT NULL,
    ativo        TINYINT(1)   NOT NULL DEFAULT 1,
    UNIQUE KEY uq_func_codigo (codigo),
    UNIQUE KEY uq_func_email_empresa (empresa_id, email),
    KEY ix_func_empresa (empresa_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Respostas: vínculo com o funcionário
SET @falta = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_respostas' AND COLUMN_NAME = 'funcionario_id');
SET @sql = IF(@falta, 'ALTER TABLE ipa_respostas ADD COLUMN funcionario_id INT UNSIGNED NULL', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;

-- Respostas: textos da IA (cache)
SET @falta = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_respostas' AND COLUMN_NAME = 'ia_json');
SET @sql = IF(@falta, 'ALTER TABLE ipa_respostas ADD COLUMN ia_json LONGTEXT NULL', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;

-- Respostas: marca do envio do relatório completo por e-mail
SET @falta = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_respostas' AND COLUMN_NAME = 'rel_email_em');
SET @sql = IF(@falta, 'ALTER TABLE ipa_respostas ADD COLUMN rel_email_em DATETIME NULL', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;

-- Respostas: índice do vínculo com o funcionário
SET @falta = (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_respostas' AND INDEX_NAME = 'ix_resp_funcionario');
SET @sql = IF(@falta, 'ALTER TABLE ipa_respostas ADD KEY ix_resp_funcionario (funcionario_id)', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;

-- Empresas: como o relatório completo chega ao funcionário.
--   'gestor' = somente quando o responsável enviar (padrão)
--   'auto'   = automaticamente por e-mail ao final do preenchimento
SET @falta = (SELECT COUNT(*) = 1 FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_empresas')
          AND (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_empresas' AND COLUMN_NAME = 'rel_envio');
SET @sql = IF(@falta, 'ALTER TABLE ipa_empresas ADD COLUMN rel_envio VARCHAR(10) NOT NULL DEFAULT ''gestor''', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;

-- Conferência final: todos os itens devem aparecer com "ok".
SELECT 'tabela ipa_funcionarios' AS item,
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_funcionarios' AND COLUMN_NAME = 'empresa_id') = 1,
          'ok', 'ESTRUTURA DIFERENTE - nao use; avise o suporte') AS situacao
UNION ALL SELECT 'ipa_respostas.funcionario_id',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_respostas' AND COLUMN_NAME = 'funcionario_id') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'ipa_respostas.ia_json',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_respostas' AND COLUMN_NAME = 'ia_json') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'ipa_respostas.rel_email_em',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_respostas' AND COLUMN_NAME = 'rel_email_em') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'ipa_empresas.rel_envio',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_empresas' AND COLUMN_NAME = 'rel_envio') = 1, 'ok', 'FALTA - a tabela ipa_empresas existe neste banco?')
UNION ALL SELECT 'tabelas da producao (8)',
       CONCAT((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
              ('ipa_respostas','ipa_respostas_palavras','ipa_360','ipa_360_palavras','ipa_empresas','ipa_gestores','ipa_admins','ipa_login_log')), ' de 8');

-- ============================================================
-- Migração "Segmentos, funções, exclusão reversível e tempo de espera"
-- Rodar no phpMyAdmin, no banco da HOMOLOGAÇÃO, depois da
-- migracao-funcionarios.sql.
-- PURAMENTE ADITIVA: cria 3 tabelas e acrescenta colunas; nada do
-- que já existe é apagado ou alterado.
-- PODE SER EXECUTADA MAIS DE UMA VEZ. Ao final, mostra a situação
-- de cada item. Se você já a importou antes de 12/dez/2026, importe
-- de novo: só os dois acréscimos do fim do arquivo serão aplicados.
-- ============================================================

-- Segmentos definidos pelo administrador (ex.: Vendas Consultivas B2B)
CREATE TABLE IF NOT EXISTS ipa_segmentos (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    nome        VARCHAR(120) NOT NULL,
    excluido_em DATETIME     NULL,
    UNIQUE KEY uq_segmento_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Funções (cargos) oferecidas dentro de cada segmento
CREATE TABLE IF NOT EXISTS ipa_segmento_funcoes (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    segmento_id INT UNSIGNED NOT NULL,
    nome        VARCHAR(120) NOT NULL,
    excluido_em DATETIME     NULL,
    UNIQUE KEY uq_funcao_segmento (segmento_id, nome),
    KEY ix_funcao_segmento (segmento_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Configurações gerais do sistema, definidas pelo administrador.
-- Tempo de espera para um funcionário cadastrado preencher o IPA de novo:
--   espera_valor = número; espera_unidade = dias | semanas | meses | anos
CREATE TABLE IF NOT EXISTS ipa_config (
    chave VARCHAR(60)  NOT NULL PRIMARY KEY,
    valor VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO ipa_config (chave, valor) VALUES ('espera_valor', '6'), ('espera_unidade', 'meses');

-- Colunas novas:
--   segmento_id = segmento da empresa / do funcionário
--   excluido_em = exclusão reversível: o item some das telas e de todos os
--                 cálculos, mas continua no banco e pode ser restaurado
SET @falta = (SELECT COUNT(*) = 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_empresas')
          AND (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_empresas' AND COLUMN_NAME = 'segmento_id');
SET @sql = IF(@falta, 'ALTER TABLE ipa_empresas ADD COLUMN segmento_id INT UNSIGNED NULL', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;
SET @falta = (SELECT COUNT(*) = 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_empresas')
          AND (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_empresas' AND COLUMN_NAME = 'excluido_em');
SET @sql = IF(@falta, 'ALTER TABLE ipa_empresas ADD COLUMN excluido_em DATETIME NULL', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;
SET @falta = (SELECT COUNT(*) = 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_gestores')
          AND (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_gestores' AND COLUMN_NAME = 'excluido_em');
SET @sql = IF(@falta, 'ALTER TABLE ipa_gestores ADD COLUMN excluido_em DATETIME NULL', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;
SET @falta = (SELECT COUNT(*) = 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_funcionarios')
          AND (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_funcionarios' AND COLUMN_NAME = 'segmento_id');
SET @sql = IF(@falta, 'ALTER TABLE ipa_funcionarios ADD COLUMN segmento_id INT UNSIGNED NULL', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;
SET @falta = (SELECT COUNT(*) = 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_funcionarios')
          AND (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_funcionarios' AND COLUMN_NAME = 'excluido_em');
SET @sql = IF(@falta, 'ALTER TABLE ipa_funcionarios ADD COLUMN excluido_em DATETIME NULL', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;
SET @falta = (SELECT COUNT(*) = 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_respostas')
          AND (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_respostas' AND COLUMN_NAME = 'excluido_em');
SET @sql = IF(@falta, 'ALTER TABLE ipa_respostas ADD COLUMN excluido_em DATETIME NULL', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;

-- Acréscimos de 12/dez/2026:
--   ipa_funcionarios.cargo = cargo digitado pelo responsável da empresa
--                            (a função continua vindo da lista do segmento)
--   ipa_360.excluido_em    = exclusão reversível das avaliações 360°
SET @falta = (SELECT COUNT(*) = 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_funcionarios')
          AND (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_funcionarios' AND COLUMN_NAME = 'cargo');
SET @sql = IF(@falta, 'ALTER TABLE ipa_funcionarios ADD COLUMN cargo VARCHAR(200) NULL', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;
SET @falta = (SELECT COUNT(*) = 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_360')
          AND (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_360' AND COLUMN_NAME = 'excluido_em');
SET @sql = IF(@falta, 'ALTER TABLE ipa_360 ADD COLUMN excluido_em DATETIME NULL', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;

-- Conferência final: todos os itens devem aparecer com "ok".
SELECT 'tabelas ipa_segmentos, ipa_segmento_funcoes, ipa_config' AS item,
       CONCAT((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
              ('ipa_segmentos','ipa_segmento_funcoes','ipa_config')), ' de 3') AS situacao
UNION ALL SELECT 'ipa_empresas.segmento_id',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_empresas' AND COLUMN_NAME = 'segmento_id') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'ipa_empresas.excluido_em',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_empresas' AND COLUMN_NAME = 'excluido_em') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'ipa_gestores.excluido_em',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_gestores' AND COLUMN_NAME = 'excluido_em') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'ipa_funcionarios.segmento_id',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_funcionarios' AND COLUMN_NAME = 'segmento_id') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'ipa_funcionarios.excluido_em',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_funcionarios' AND COLUMN_NAME = 'excluido_em') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'ipa_respostas.excluido_em',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_respostas' AND COLUMN_NAME = 'excluido_em') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'ipa_funcionarios.cargo',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_funcionarios' AND COLUMN_NAME = 'cargo') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'ipa_360.excluido_em',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_360' AND COLUMN_NAME = 'excluido_em') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'tempo de espera configurado',
       IFNULL((SELECT CONCAT(MAX(IF(chave = 'espera_valor', valor, NULL)), ' ', MAX(IF(chave = 'espera_unidade', valor, NULL))) FROM ipa_config), 'FALTA');

-- ============================================================
-- CONTROLES DA ADMINISTRAÇÃO (mesmo conteúdo de migracao-administracao.sql)
-- Registro de atividades: quem fez o quê e quando.
-- ============================================================
CREATE TABLE IF NOT EXISTS ipa_atividades (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    criado_em    DATETIME      NOT NULL,                 -- data e hora em UTC
    ator_tipo    VARCHAR(12)   NOT NULL,                 -- admin | gestor | visitante
    ator_id      INT           NOT NULL DEFAULT 0,       -- 0 = chave mestra / não identificado
    ator_nome    VARCHAR(190)  NOT NULL DEFAULT '',
    empresa_id   INT           NULL,                     -- empresa a que a ação se refere
    empresa_nome VARCHAR(190)  NOT NULL DEFAULT '',
    categoria    VARCHAR(40)   NOT NULL,
    acao         VARCHAR(190)  NOT NULL,                 -- o que foi feito
    alvo         VARCHAR(250)  NOT NULL DEFAULT '',      -- sobre qual item
    detalhe      VARCHAR(1000) NOT NULL DEFAULT '',      -- o que mudou (antes → depois)
    ip           VARCHAR(45)   NOT NULL DEFAULT '',
    KEY idx_ativ_data (criado_em),
    KEY idx_ativ_empresa (empresa_id),
    KEY idx_ativ_categoria (categoria)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
