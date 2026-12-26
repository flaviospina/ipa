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

/* ---------- visual dos e-mails (marca ACPE) ----------
   Layout em tabelas e estilos embutidos, para abrir igual no Gmail, Outlook,
   Apple Mail e nos aplicativos de celular. A logo é carregada da pasta
   "marca" do sistema; com as imagens bloqueadas, aparece o texto "ACPE". */
function email_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

/* botão que funciona também no Outlook (célula colorida, sem imagem) */
function email_botao(string $rotulo, string $link, bool $principal = true): string {
    $fundo = $principal ? '#1E40AF' : '#FFFFFF';
    $cor = $principal ? '#FFFFFF' : '#171A21';
    $borda = $principal ? '#1E40AF' : '#C9CED8';
    return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="display:inline-table;margin:0 4px 10px"><tr>'
        . '<td align="center" bgcolor="' . $fundo . '" style="background:' . $fundo . ';border:1px solid ' . $borda . ';border-radius:10px">'
        . '<a href="' . email_h($link) . '" target="_blank" style="display:inline-block;padding:14px 26px;font-family:Arial,Helvetica,sans-serif;'
        . 'font-size:16px;line-height:20px;font-weight:bold;color:' . $cor . ';text-decoration:none;border-radius:10px">' . $rotulo . '</a>'
        . '</td></tr></table>';
}

/* três destaques lado a lado, cada um com a cor de um estilo */
function email_destaques(array $itens): string {
    $cores = ['#D4AF00', '#059669', '#EA4E0E'];
    $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 26px"><tr>';
    foreach (array_values($itens) as $i => $it) {
        $h .= ($i ? '<td width="10" style="font-size:0;line-height:0">&nbsp;</td>' : '')
            . '<td width="33%" valign="top" bgcolor="#F6F7F9" style="background:#F6F7F9;border-radius:10px;border-top:3px solid ' . $cores[$i % 3] . ';padding:12px 10px 13px;text-align:center">'
            . '<div style="font-family:Arial,Helvetica,sans-serif;font-size:17px;line-height:22px;font-weight:bold;color:#171A21">' . $it[0] . '</div>'
            . '<div style="font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:16px;color:#5B6475">' . $it[1] . '</div></td>';
    }
    return $h . '</tr></table>';
}

/* moldura: cabeçalho grafite com a logo, faixa das 4 cores, corpo e rodapé */
function email_layout(array $p): string {
    $f = 'font-family:Arial,Helvetica,sans-serif;';
    $logo = email_h(base_publica() . '/marca/logo-acpe-fundo-escuro.png');
    return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="color-scheme" content="light only"><meta name="supported-color-schemes" content="light only">'
        . '<title>' . email_h($p['titulo_aba']) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#EEF0F3">'
        /* texto de prévia que aparece ao lado do assunto na caixa de entrada */
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:#EEF0F3">' . email_h($p['previa']) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#EEF0F3" style="background:#EEF0F3"><tr><td align="center" style="padding:28px 12px">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px">'
        /* cabeçalho */
        . '<tr><td bgcolor="#171A21" style="background:#171A21;border-radius:16px 16px 0 0;padding:26px 32px 24px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
        . '<td valign="middle"><img src="' . $logo . '" width="132" height="36" alt="ACPE" style="display:block;border:0;outline:none;'
        . $f . 'font-size:26px;font-weight:bold;color:#FFFFFF;letter-spacing:1px"></td>'
        . '<td valign="middle" align="right" style="padding-left:18px;' . $f . 'font-size:12px;line-height:16px;color:#AEB4C2;letter-spacing:.4px">' . email_h($p['selo']) . '</td>'
        . '</tr></table></td></tr>'
        /* faixa das quatro cores */
        . '<tr><td style="font-size:0;line-height:0"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
        . '<td width="25%" height="5" bgcolor="#607FE4" style="background:#607FE4;font-size:0;line-height:0">&nbsp;</td>'
        . '<td width="25%" height="5" bgcolor="#D4AF00" style="background:#D4AF00;font-size:0;line-height:0">&nbsp;</td>'
        . '<td width="25%" height="5" bgcolor="#059669" style="background:#059669;font-size:0;line-height:0">&nbsp;</td>'
        . '<td width="25%" height="5" bgcolor="#EA4E0E" style="background:#EA4E0E;font-size:0;line-height:0">&nbsp;</td>'
        . '</tr></table></td></tr>'
        /* corpo */
        . '<tr><td bgcolor="#FFFFFF" style="background:#FFFFFF;border-radius:0 0 16px 16px;padding:34px 32px 30px">'
        . '<div style="' . $f . 'font-size:12px;line-height:16px;font-weight:bold;letter-spacing:1.4px;text-transform:uppercase;color:#1E40AF;margin:0 0 10px">' . email_h($p['chapeu']) . '</div>'
        . '<h1 style="' . $f . 'font-size:26px;line-height:33px;font-weight:bold;color:#171A21;margin:0 0 16px">' . $p['titulo'] . '</h1>'
        . '<div style="' . $f . 'font-size:16px;line-height:25px;color:#333B4A">' . $p['corpo'] . '</div>'
        . '</td></tr>'
        /* rodapé */
        . '<tr><td style="padding:22px 32px 6px;text-align:center;' . $f . 'font-size:12px;line-height:18px;color:#7A8394">'
        . '<strong style="color:#4A5262">ACPE · Método de atendimento</strong><br>O equilíbrio que o cliente sente.<br><br>' . $p['rodape']
        . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function email_link_reserva(string $link): string {
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:16px 0 0"><tr>'
        . '<td bgcolor="#F6F7F9" style="background:#F6F7F9;border-radius:10px;padding:13px 16px;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:19px;color:#5B6475">'
        . 'Se o botão não abrir, copie e cole este endereço no navegador:<br>'
        . '<a href="' . email_h($link) . '" style="color:#1E40AF;word-break:break-all">' . email_h($link) . '</a></td></tr></table>';
}

/* nome do instrumento em uso (o que a Administração definiu, ou o padrão) */
function email_instrumento(): string {
    return cont_texto('instrumento.nome', 'Indicador do Perfil de Atendimento');
}
/* primeiro nome do destinatário, pronto para o HTML */
function email_primeiro_nome(string $nome): string {
    $p = preg_split('/\s+/u', trim($nome));
    return email_h($p[0] !== '' ? $p[0] : $nome);
}

/* e-mail do RELATÓRIO COMPLETO para um funcionário (usado pelo envio manual
   do gestor e pelo envio automático ao concluir o preenchimento) */
function email_relatorio(array $f2, string $token): array {
    $linkVer = base_publica() . '/api/api.php?action=relatorio&token=' . $token;
    $linkPdf = $linkVer . '&pdf=1';
    $org = email_h((string)$f2['organizacao']);
    return [
        'nome' => $f2['nome'],
        'email' => $f2['email'],
        'organizacao' => $f2['organizacao'],
        'area' => $f2['area_atuacao'],
        'segmento' => $f2['segmento'],
        'link' => $linkVer,
        'link_pdf' => $linkPdf,
        'html' => email_layout([
            'titulo_aba' => 'Seu relatório completo do IPA', 'selo' => 'IPA · ' . email_instrumento(),
            'previa' => 'O seu relatório completo e personalizado está pronto para abrir ou baixar em PDF.',
            'chapeu' => 'Relatório completo',
            'titulo' => email_primeiro_nome((string)$f2['nome']) . ', o seu relatório completo está pronto.',
            'corpo' => '<p style="margin:0 0 24px">Ele traz a análise <strong>personalizada</strong> do seu perfil de atendimento e, ao final, '
                . 'o anexo de consulta com a síntese dos 4 estilos.</p>'
                . '<div style="text-align:center">' . email_botao('Abrir o relatório&nbsp;&nbsp;&rarr;', $linkVer) . email_botao('Baixar em PDF', $linkPdf, false) . '</div>'
                . email_link_reserva($linkVer)
                . '<p style="margin:24px 0 0;padding-top:20px;border-top:1px solid #E6E9EE;font-size:14px;line-height:22px;color:#5B6475">'
                . 'Este link é pessoal. Guarde este e-mail para consultar o relatório quando quiser.</p>',
            'rodape' => ($org !== '' ? 'Você recebeu este e-mail porque realizou o IPA a convite de ' . $org . '.<br>' : '')
                . 'Seus dados são tratados conforme a LGPD.',
        ]),
    ];
}

/* e-mail de CONVITE com o link pessoal e exclusivo do funcionário */
function email_convite(array $f2): array {
    $link = base_publica() . '/webapp/index.html?f=' . $f2['codigo'];
    $org = email_h((string)$f2['organizacao']);
    return [
        'nome' => $f2['nome'],
        'email' => $f2['email'],
        'organizacao' => $f2['organizacao'],
        'area' => $f2['area_atuacao'],
        'segmento' => $f2['segmento'],
        'link' => $link,
        'html' => email_layout([
            'titulo_aba' => 'Convite: seu diagnóstico IPA', 'selo' => 'IPA · ' . email_instrumento(),
            'previa' => 'Leva cerca de 12 minutos e o seu relatório resumido sai na hora. Este link é pessoal.',
            'chapeu' => 'Convite',
            'titulo' => 'Olá, ' . email_primeiro_nome((string)$f2['nome']) . '! O seu diagnóstico IPA está esperando por você.',
            'corpo' => '<p style="margin:0 0 22px">'
                . ($org !== '' ? '<strong>' . $org . '</strong> convidou você a realizar o <strong>IPA</strong>, '
                               : 'Você foi convidado(a) a realizar o <strong>IPA</strong>, ')
                . 'o diagnóstico comportamental do método ACPE. Ele mostra como você costuma atender e por onde pode evoluir.</p>'
                . email_destaques([['12 min', 'para responder'], ['Na hora', 'relatório resumido'], ['Pessoal', 'link exclusivo']])
                . '<div style="text-align:center">' . email_botao('Iniciar o meu diagnóstico&nbsp;&nbsp;&rarr;', $link) . '</div>'
                . email_link_reserva($link)
                . '<p style="margin:24px 0 0;padding-top:20px;border-top:1px solid #E6E9EE;font-size:14px;line-height:22px;color:#5B6475">'
                . '<strong style="color:#171A21">Não há respostas certas ou erradas.</strong> Responda pelo que você realmente pratica no dia a dia. '
                . 'Este link é só seu: não o repasse a outras pessoas.</p>',
            'rodape' => ($org !== '' ? 'Você recebeu este e-mail a pedido de ' . $org . '.<br>' : '')
                . 'Seus dados são tratados conforme a LGPD.',
        ]),
    ];
}

/* forma de entrega do relatório completo definida pela empresa:
   'gestor' (padrão: só quando o gestor enviar), 'auto' (ao final do
   preenchimento) ou 'auto_ia' (quando a análise da IA ficar pronta).
   Banco sem a coluna = 'gestor'. */
function empresa_rel_envio(int $empresaId): string {
    if ($empresaId <= 0) return 'gestor';
    try {
        $st = db()->prepare('SELECT rel_envio FROM ipa_empresas WHERE id = ? LIMIT 1');
        $st->execute([$empresaId]);
        $v = (string)$st->fetchColumn();
        return in_array($v, ['auto', 'auto_ia'], true) ? $v : 'gestor';
    } catch (Throwable $e) { return 'gestor'; }
}
