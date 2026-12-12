-- ============================================================
-- IPA — MIGRAÇÃO "CONTROLES DA ADMINISTRAÇÃO"
--
-- Importe este arquivo no phpMyAdmin (aba "Importar") no banco
-- da HOMOLOGAÇÃO. Pode ser importado mais de uma vez sem risco:
-- só cria o que ainda não existe e não altera nem apaga dados.
--
-- O que ele cria:
--   • ipa_atividades — registro de atividades: quem fez o quê e
--     quando (entradas, cadastros, alterações, exclusões,
--     restaurações, convites e envios). Só leitura pelo sistema.
--
-- Ao final aparece uma conferência: todos os itens devem estar "ok".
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

-- Conferência final: todos os itens devem aparecer com "ok".
SELECT 'tabela ipa_atividades (registro de atividades)' AS item,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_atividades') = 1, 'ok', 'FALTA') AS situacao;
