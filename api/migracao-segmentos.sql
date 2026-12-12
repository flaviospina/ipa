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
