<?php
/* ============================================================
   IPA — TAREFA AGENDADA: entrega do relatório completo no prazo

   Envia, uma única vez, o relatório completo dos funcionários das
   empresas que escolheram "por e-mail, N dias após a conclusão do
   IPA" (cartão "Entrega do relatório completo" da Área da Empresa).

   Como agendar (cPanel > Tarefas Cron / Cron Jobs), uma vez por dia:
       Minuto 0 · Hora 8 · Dia * · Mês * · Dia da semana *
       Comando:
       /usr/local/bin/php -q /home/USUARIO/public_html/vipedia/homologacao/api/cron-entrega.php
   (troque USUARIO pelo usuário do cPanel e confira o caminho da pasta
   no Gerenciador de Arquivos).

   Este arquivo só roda como tarefa agendada: aberto pelo navegador,
   não faz nada. Se a tarefa falhar em algum dia, o envio sai no
   próximo acesso à Administração ou à Área da Empresa.
   ============================================================ */

if (PHP_SAPI !== 'cli' && (!empty($_SERVER['REQUEST_METHOD']) || !empty($_SERVER['REMOTE_ADDR']))) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Não encontrado.\n");
}

require __DIR__ . '/config.php';
require __DIR__ . '/lib-comum.php';
require __DIR__ . '/lib-conteudos.php';
require __DIR__ . '/lib-entrega.php';
require __DIR__ . '/lib-atividade.php';

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = defined('DB_DSN') ? DB_DSN : ('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4');
        $pdo = new PDO($dsn, DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    }
    return $pdo;
}

$quando = gmdate('Y-m-d H:i') . ' UTC';
try {
    if (!migr_entrega()) {
        exit("IPA entrega no prazo [$quando]: não ativada neste banco - importe api/migracao-entrega.sql no phpMyAdmin.\n");
    }
    if (migr_segmentos()) cfg_set('entrega_cron_em', gmdate('Y-m-d H:i:s'));     // aparece em api.php?action=status
    if (!entrega_ha_vencidos()) exit("IPA entrega no prazo [$quando]: nenhum relatório com o prazo cumprido.\n");

    /* os links do e-mail precisam do endereço do sistema: BASE_URL do config.php
       ou o endereço guardado quando o responsável escolheu a entrega no prazo */
    $base = base_publica();
    if (!preg_match('~^https?://[^/]+~', $base) || strpos($base, '://localhost') !== false) {
        fwrite(STDERR, "IPA entrega no prazo [$quando]: endereço do sistema não definido - preencha BASE_URL no api/config.php. Nada foi enviado.\n");
        exit(1);
    }
    $r = entrega_enviar_vencidos(null, 200);
    echo "IPA entrega no prazo [$quando]: {$r['enviados']} relatório(s) enviado(s), {$r['falhas']} não enviado(s)"
       . ($r['detalhe'] ? ' - ' . implode('; ', $r['detalhe']) : '') . ".\n";
    exit($r['falhas'] ? 1 : 0);
} catch (Throwable $e) {
    fwrite(STDERR, "IPA entrega no prazo [$quando]: erro - " . $e->getMessage() . "\n");
    exit(1);
}
