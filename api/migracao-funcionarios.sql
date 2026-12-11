-- ============================================================
-- Migração "Funcionários, entrega do relatório e IA"
-- Rodar UMA vez no phpMyAdmin, no banco onde o sistema está.
-- PURAMENTE ADITIVA: cria 1 tabela e acrescenta colunas; nada do
-- que já existe é apagado ou alterado.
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

-- Respostas: vínculo com o funcionário, textos da IA (cache) e marca do
-- envio automático do relatório completo por e-mail.
ALTER TABLE ipa_respostas
    ADD COLUMN funcionario_id INT UNSIGNED NULL,
    ADD COLUMN ia_json        LONGTEXT     NULL,
    ADD COLUMN rel_email_em   DATETIME     NULL,
    ADD KEY ix_resp_funcionario (funcionario_id);

-- Empresas: como o relatório completo chega ao funcionário.
--   'gestor' = somente quando o responsável enviar (padrão)
--   'auto'   = automaticamente por e-mail ao final do preenchimento
ALTER TABLE ipa_empresas
    ADD COLUMN rel_envio VARCHAR(10) NOT NULL DEFAULT 'gestor';
