-- ============================================================
-- IPA — Análise da IA por seções (Fase 2: relatório rápido)
-- Importar uma vez via phpMyAdmin: aba "Importar" > este arquivo.
-- Pode ser importado de novo sem risco (não apaga nem duplica nada).
--
-- Cada relatório passa a ter uma linha por seção da análise. A seção
-- é reservada antes de ser gerada (estado = gerando), o que impede a
-- geração em dobro; o texto pronto fica guardado e é reaproveitado.
-- Duração, modelo e motivo da falha ficam registrados para medição.
-- Depois de importar, ligue IA_POR_SECOES no api/config.php.
-- ============================================================

CREATE TABLE IF NOT EXISTS ipa_ia_secoes (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    resposta_id  INT UNSIGNED NOT NULL,                -- ipa_respostas.id
    secao        VARCHAR(20)  NOT NULL,                -- interpretacao | momentos | talentos | desenvolvimento | recomendacoes | conclusao | plano
    estado       VARCHAR(10)  NOT NULL DEFAULT 'pendente',  -- pendente | gerando | pronta | falhou
    texto        MEDIUMTEXT   NULL,                    -- texto da seção (o plano fica em JSON)
    tentativas   TINYINT UNSIGNED NOT NULL DEFAULT 0,
    criado_em    DATETIME     NOT NULL,                -- data e hora em UTC
    iniciado_em  DATETIME     NULL,
    concluido_em DATETIME     NULL,
    duracao_ms   INT UNSIGNED NULL,                    -- tempo da última chamada à IA
    modelo       VARCHAR(60)  NULL,                    -- modelo que respondeu
    erro         VARCHAR(200) NULL,                    -- motivo da última falha
    UNIQUE KEY uq_secao (resposta_id, secao),
    KEY idx_estado (estado, iniciado_em),
    KEY idx_concluido (concluido_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'tabela ipa_ia_secoes' AS item,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_ia_secoes') = 1, 'ok', 'FALTA') AS situacao;
