-- ============================================================
-- IPA — MIGRAÇÃO "ENTREGA" (relatório completo enviado no prazo)
--
-- Importe este arquivo no phpMyAdmin (aba "Importar") no banco
-- da HOMOLOGAÇÃO. Pode ser importado mais de uma vez sem risco:
-- só cria o que ainda não existe e não altera nem apaga dados.
--
-- O que ele cria:
--   • ipa_empresas.rel_envio_dias — prazo, em dias após a conclusão
--     do IPA, para o envio automático do relatório completo. Só é
--     usado quando a empresa escolhe a forma de entrega "prazo".
--     Padrão 0: nenhuma empresa passa a enviar sozinha.
--
-- As formas de entrega ficam na coluna ipa_empresas.rel_envio, que
-- já existe e não é alterada:
--   'gestor'   somente quando o responsável enviar (padrão)
--   'auto'     por e-mail, ao final do preenchimento
--   'lider'    em reunião conduzida pelo líder da área
--   'workshop' em workshop conduzido pela Equipe ACPE
--   'prazo'    por e-mail, rel_envio_dias dias após a conclusão
--
-- Ao final aparece uma conferência: o item deve estar "ok".
-- ============================================================

SET @falta = (SELECT COUNT(*) = 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_empresas')
          AND (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_empresas' AND COLUMN_NAME = 'rel_envio_dias');
SET @sql = IF(@falta, 'ALTER TABLE ipa_empresas ADD COLUMN rel_envio_dias SMALLINT UNSIGNED NOT NULL DEFAULT 0', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;

-- Conferência final: o item deve aparecer com "ok".
SELECT 'ipa_empresas.rel_envio_dias' AS item,
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_empresas' AND COLUMN_NAME = 'rel_envio_dias') = 1, 'ok',
          'FALTA - este banco não tem a tabela ipa_empresas. Importe no banco que a homologação usa (DB_NAME do api/config.php)') AS situacao;
