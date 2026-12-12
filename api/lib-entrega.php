<?php
/* ============================================================
   IPA — entrega por e-mail (convites e relatório completo)
   Incluído pelo api.php e pelo admin.php. O IPA monta os
   destinatários e o conteúdo e entrega ao webhook do n8n, que
   executa o disparo. Configuração no api/config.php:
   N8N_WEBHOOK_URL, N8N_TOKEN (opcional) e BASE_URL (opcional).
   ============================================================ */

/* entrega a lista de destinatários ao webhook do n8n (ou simula em teste);
   devolve o resultado SEM encerrar a resposta */
function n8n_post(string $evento, string $assunto, array $destinatarios, string $tipo, string $filtro): array {
    if (defined('EMAIL_SIMULADO') && EMAIL_SIMULADO) {
        return ['ok' => true, 'enviados' => count($destinatarios), 'falhas' => [], 'simulado' => true];
    }
    if (!defined('N8N_WEBHOOK_URL') || N8N_WEBHOOK_URL === '') {
        return ['ok' => false, 'code' => 'n8n_nao_configurado',
                'dica' => 'Preencha N8N_WEBHOOK_URL no api/config.php para ativar o envio de e-mails.'];
    }
    $payloadN8n = [
        'origem' => 'ipa',
        'evento' => $evento,
        'tipo_envio' => $tipo,
        'filtro' => $filtro,
        'assunto' => $assunto,
        'total' => count($destinatarios),
        'destinatarios' => $destinatarios,
    ];
    $ch = curl_init(N8N_WEBHOOK_URL);
    $headers = ['Content-Type: application/json'];
    if (defined('N8N_TOKEN') && N8N_TOKEN !== '') $headers[] = 'X-Ipa-Token: ' . N8N_TOKEN;
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($payloadN8n, JSON_UNESCAPED_UNICODE),
    ]);
    $resp = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($resp === false || $http < 200 || $http >= 300) {
        return ['ok' => false, 'code' => 'n8n_falhou',
                'dica' => 'O webhook do n8n respondeu HTTP ' . (int)$http . '. Verifique se o fluxo está ativo.'];
    }
    return ['ok' => true, 'enviados' => count($destinatarios), 'falhas' => [], 'via' => 'n8n'];
}
function n8n_disparar(string $evento, string $assunto, array $destinatarios, string $tipo, string $filtro): void {
    out(n8n_post($evento, $assunto, $destinatarios, $tipo, $filtro));
}

/* base pública dos links (BASE_URL do config ou deduzida da requisição) */
function base_publica(): string {
    return (defined('BASE_URL') && BASE_URL !== '')
        ? rtrim(BASE_URL, '/')
        : ((!empty($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
           . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/'));
}

/* e-mail do RELATÓRIO COMPLETO para um funcionário (usado pelo envio manual
   do gestor e pelo envio automático ao concluir o preenchimento) */
function email_relatorio(array $f2, string $token): array {
    $linkVer = base_publica() . '/api/api.php?action=relatorio&token=' . $token;
    $linkPdf = $linkVer . '&pdf=1';
    $nomeH = htmlspecialchars($f2['nome'], ENT_QUOTES, 'UTF-8');
    return [
        'nome' => $f2['nome'],
        'email' => $f2['email'],
        'organizacao' => $f2['organizacao'],
        'area' => $f2['area_atuacao'],
        'segmento' => $f2['segmento'],
        'link' => $linkVer,
        'link_pdf' => $linkPdf,
        'html' => '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#16213a">'
            . '<div style="background:#1e3a8a;color:#fff;border-radius:12px 12px 0 0;padding:18px 24px;font-size:18px;font-weight:bold">IPA — Relatório do Perfil de Atendimento</div>'
            . '<div style="border:1px solid #e4e8ef;border-top:0;border-radius:0 0 12px 12px;padding:24px">'
            . '<p>Olá, <strong>' . $nomeH . '</strong>!</p>'
            . '<p>O seu <strong>relatório completo e personalizado</strong> do IPA está pronto. Ele traz a análise '
            . 'do seu perfil de atendimento e, ao final, o anexo de consulta com a síntese dos 4 estilos da Abordagem ACP.</p>'
            . '<p style="text-align:center;margin:26px 0">'
            . '<a href="' . $linkVer . '" style="background:#2952cc;color:#fff;text-decoration:none;padding:13px 24px;border-radius:10px;font-weight:bold">Abrir o relatório</a>'
            . '&nbsp;&nbsp;<a href="' . $linkPdf . '" style="background:#0e9f6e;color:#fff;text-decoration:none;padding:13px 24px;border-radius:10px;font-weight:bold">Baixar em PDF</a></p>'
            . '<p style="font-size:13px;color:#4b5772">Se os botões não funcionarem, copie e cole este endereço no navegador:<br>' . $linkVer . '</p>'
            . '<p style="font-size:12px;color:#8a94ab">Este link é pessoal. Seus dados são tratados conforme a LGPD.</p>'
            . '</div></div>',
    ];
}

/* e-mail de CONVITE com o link pessoal e exclusivo do funcionário */
function email_convite(array $f2): array {
    $link = base_publica() . '/webapp/index.html?f=' . $f2['codigo'];
    return [
        'nome' => $f2['nome'],
        'email' => $f2['email'],
        'organizacao' => $f2['organizacao'],
        'area' => $f2['area_atuacao'],
        'segmento' => $f2['segmento'],
        'link' => $link,
        'html' => '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;color:#16213a">'
            . '<div style="background:#1e3a8a;color:#fff;border-radius:12px 12px 0 0;padding:18px 24px;font-size:18px;font-weight:bold">IPA — ' . htmlspecialchars(cont_texto('instrumento.nome', 'Indicador da Preferência de Atendimento'), ENT_QUOTES, 'UTF-8') . '</div>'
            . '<div style="border:1px solid #e4e8ef;border-top:0;border-radius:0 0 12px 12px;padding:24px">'
            . '<p>Olá, <strong>' . htmlspecialchars($f2['nome'], ENT_QUOTES, 'UTF-8') . '</strong>!</p>'
            . '<p>Você foi convidado(a) a realizar o seu diagnóstico comportamental <strong>IPA</strong> (Abordagem ACP). '
            . 'Leva cerca de <strong>12 minutos</strong> e gera, na hora, o seu relatório resumido.</p>'
            . '<p>Este é o seu <strong>link pessoal e exclusivo</strong> — não o repasse a outras pessoas:</p>'
            . '<p style="text-align:center;margin:26px 0"><a href="' . $link . '" style="background:#2952cc;color:#fff;text-decoration:none;padding:13px 28px;border-radius:10px;font-weight:bold">Iniciar o meu diagnóstico</a></p>'
            . '<p style="font-size:13px;color:#4b5772">Se o botão não funcionar, copie e cole este endereço no navegador:<br>' . $link . '</p>'
            . '<p style="font-size:12px;color:#8a94ab">Não há respostas certas ou erradas — responda pelo que você realmente pratica. Seus dados são tratados conforme a LGPD.</p>'
            . '</div></div>',
    ];
}

/* forma de entrega do relatório completo definida pela empresa:
   'gestor' (padrão) ou 'auto'. Banco sem a coluna = 'gestor'. */
function empresa_rel_envio(int $empresaId): string {
    if ($empresaId <= 0) return 'gestor';
    try {
        $st = db()->prepare('SELECT rel_envio FROM ipa_empresas WHERE id = ? LIMIT 1');
        $st->execute([$empresaId]);
        return $st->fetchColumn() === 'auto' ? 'auto' : 'gestor';
    } catch (Throwable $e) { return 'gestor'; }
}
