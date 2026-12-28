-- ============================================================
-- IPA — MIGRAÇÃO "ACESSO" (esqueci a senha e responsáveis com
-- acesso de administrador)
--
-- Importe este arquivo no phpMyAdmin (aba "Importar") no banco
-- da HOMOLOGAÇÃO. Pode ser importado mais de uma vez sem risco:
-- só cria o que ainda não existe e não altera nem apaga dados.
--
-- O que ele cria:
--   • ipa_senha_tokens — links de "Esqueci a senha". Guarda só o
--     SHA-256 do código do link (nunca o código), a validade e o
--     momento do uso. Cada link serve uma única vez.
--   • ipa_gestores.acesso_admin — 1 = o responsável também entra
--     na Administração, com o mesmo e-mail e a mesma senha da
--     Área da Empresa. Padrão 0: ninguém ganha acesso sozinho.
--   • ipa_gestores.senha_alterada_em e ipa_admins.senha_alterada_em
--     — momento da última troca de senha (UTC). As sessões abertas
--     antes dele são encerradas.
--
-- Ao final aparece uma conferência: todos os itens devem estar "ok".
-- ============================================================

CREATE TABLE IF NOT EXISTS ipa_senha_tokens (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    criado_em  DATETIME     NOT NULL,                 -- data e hora em UTC
    tipo       VARCHAR(10)  NOT NULL,                 -- admin (ipa_admins) | gestor (ipa_gestores)
    conta_id   INT UNSIGNED NOT NULL,
    area       CHAR(1)      NOT NULL,                 -- A = Administração | E = Área da Empresa
    token_hash CHAR(64)     NOT NULL,                 -- SHA-256 do código enviado por e-mail
    expira_em  DATETIME     NOT NULL,                 -- UTC
    usado_em   DATETIME     NULL,                     -- preenchido = link usado ou anulado
    ip         VARCHAR(45)  NOT NULL DEFAULT '',
    UNIQUE KEY uq_senha_token (token_hash),
    KEY idx_senha_conta (tipo, conta_id, usado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @falta = (SELECT COUNT(*) = 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_gestores')
          AND (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_gestores' AND COLUMN_NAME = 'acesso_admin');
SET @sql = IF(@falta, 'ALTER TABLE ipa_gestores ADD COLUMN acesso_admin TINYINT(1) NOT NULL DEFAULT 0', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;
SET @falta = (SELECT COUNT(*) = 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_gestores')
          AND (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_gestores' AND COLUMN_NAME = 'senha_alterada_em');
SET @sql = IF(@falta, 'ALTER TABLE ipa_gestores ADD COLUMN senha_alterada_em DATETIME NULL', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;
SET @falta = (SELECT COUNT(*) = 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_admins')
          AND (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_admins' AND COLUMN_NAME = 'senha_alterada_em');
SET @sql = IF(@falta, 'ALTER TABLE ipa_admins ADD COLUMN senha_alterada_em DATETIME NULL', 'DO 0');
PREPARE passo FROM @sql; EXECUTE passo; DEALLOCATE PREPARE passo;

-- Conferência final: todos os itens devem aparecer com "ok".
SELECT 'tabela ipa_senha_tokens' AS item,
       IF((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_senha_tokens') = 1, 'ok', 'FALTA') AS situacao
UNION ALL SELECT 'ipa_gestores.acesso_admin',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_gestores' AND COLUMN_NAME = 'acesso_admin') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'ipa_gestores.senha_alterada_em',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_gestores' AND COLUMN_NAME = 'senha_alterada_em') = 1, 'ok', 'FALTA')
UNION ALL SELECT 'ipa_admins.senha_alterada_em',
       IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ipa_admins' AND COLUMN_NAME = 'senha_alterada_em') = 1, 'ok',
          'FALTA - importe antes o api/migracao-admins.sql e depois este arquivo de novo')
UNION ALL SELECT 'responsáveis com acesso de administrador',
       CONCAT((SELECT COUNT(*) FROM ipa_gestores WHERE acesso_admin = 1), ' conta(s)');
