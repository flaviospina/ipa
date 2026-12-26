<?php
/* ============================================================
   IPA — tarefa agendada da análise por seções (Fase 2)

   Rede de segurança: conclui as análises que ficaram pela metade
   (a pessoa fechou a página, a conexão caiu) e envia o e-mail
   "quando a análise ficar pronta" que tenha ficado para trás.
   Com a página aberta, quem conduz a geração é o navegador; esta
   tarefa só cuida do que sobrou.

   Como agendar (cPanel > Cron Jobs), a cada 15 minutos:
       php /home/USUARIO/public_html/CAMINHO/api/cron-ia.php
   Só roda pela linha de comando: pelo navegador responde 403.
   Opcional: o primeiro argumento é o tempo máximo em minutos
   (padrão 8), para caber no intervalo do agendamento.
   ============================================================ */
if (PHP_SAPI !== 'cli') { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); exit("Somente pela tarefa agendada.\n"); }

define('IPA_SOMENTE_FUNCOES', true);
require __DIR__ . '/api.php';

if (!ia_secoes_ativo()) { echo "analise por secoes desligada (IA_POR_SECOES ou migracao-ia-secoes.sql)\n"; exit(0); }

$limite = time() + 60 * max(1, (int)($argv[1] ?? 8));
$geradas = 0; $falhas = 0; $fechadas = 0; $emails = 0;

/* relatórios com seção em aberto há mais de 2 minutos (os mais antigos primeiro) */
$st = db()->prepare(
    "SELECT DISTINCT r.id, r.cliente_id, r.nome, r.funcao, r.organizacao, r.respostas
     FROM ipa_ia_secoes s JOIN ipa_respostas r ON r.id = s.resposta_id
     WHERE s.estado <> 'pronta' AND s.tentativas < ? AND s.criado_em < ?
       AND (s.estado <> 'gerando' OR s.iniciado_em < ?)" . ativos('r') . "
     ORDER BY r.id LIMIT 30");
$st->execute([IA_SECAO_TENTATIVAS, ia_agora(-120), ia_agora(-IA_SECAO_TRAVADA)]);
foreach ($st->fetchAll() as $row) {
    $respostas = json_decode((string)$row['respostas'], true);
    if (!is_array($respostas) || validar_respostas($respostas) !== null) continue;   // matriz de palavras anterior
    foreach (ia_secoes_publico((int)$row['id']) as $s) {
        if ($s['estado'] !== 'pendente') continue;
        if (time() >= $limite || ia_teto_atingido()) break 2;
        $o = ia_secao_processar($row, $s['secao']);
        if (!empty($o['ok'])) $geradas++; else $falhas++;
    }
    try { ia_secoes_finalizar($row); if (ia_secoes_encerradas((int)$row['id'])) $fechadas++; } catch (Throwable $e) { /* tenta de novo na próxima execução */ }
}

/* e-mail "quando a análise ficar pronta" que passou do prazo máximo de
   espera: segue com o que houver, para o funcionário não ficar sem o relatório */
$espera = defined('IA_EMAIL_ESPERA_MIN') ? max(5, (int)IA_EMAIL_ESPERA_MIN) : 30;
try {
    $st = db()->prepare(
        "SELECT r.cliente_id FROM ipa_respostas r
         JOIN ipa_funcionarios f ON f.id = r.funcionario_id
         JOIN ipa_empresas e ON e.id = f.empresa_id
         WHERE e.rel_envio = 'auto_ia' AND r.rel_email_em IS NULL
           AND r.relatorio IS NOT NULL AND r.relatorio <> ''
           AND r.criado_em < NOW() - INTERVAL " . (int)$espera . " MINUTE
           AND r.criado_em > NOW() - INTERVAL 7 DAY" . ativos('r') . " LIMIT 30");
    $st->execute();
    foreach ($st->fetchAll() as $r) {
        $env = entrega_automatica((string)$r['cliente_id'], ['auto_ia']);
        if ($env === 'enviado' || $env === 'simulado') $emails++;
    }
} catch (Throwable $e) { /* banco sem a migração de funcionários: nada a enviar */ }

echo gmdate('Y-m-d H:i:s') . " UTC - secoes geradas: {$geradas}, falhas: {$falhas}, analises fechadas: {$fechadas}, e-mails: {$emails}\n";
