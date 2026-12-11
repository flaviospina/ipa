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
