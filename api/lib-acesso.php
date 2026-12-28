<?php
/* ============================================================
   IPA — Acesso: "Esqueci a senha", responsáveis com acesso de
   administrador e conferência das sessões abertas.
   Incluído pelo admin.php. Depende de api/migracao-acesso.sql;
   enquanto ela não for importada, o sistema funciona como antes
   e estes recursos ficam desligados.

   Redefinição de senha (recomendações da OWASP):
     - a resposta ao pedido é sempre a mesma, exista ou não o e-mail,
       e é devolvida ANTES de qualquer consulta à conta (o tempo de
       resposta também não revela nada);
     - o link leva um código aleatório de 256 bits; no banco fica só
       o SHA-256 dele, nunca o código;
     - o link vale 30 minutos, serve uma única vez e um pedido novo
       anula os anteriores;
     - limite de pedidos por e-mail e por IP;
     - ao trocar a senha, as sessões abertas daquela conta são
       encerradas e a pessoa recebe um aviso por e-mail;
     - a troca não faz o login: a pessoa entra em seguida com a senha nova.
   ============================================================ */

const SENHA_LINK_MINUTOS  = 30;    // validade do link
const SENHA_PEDIDOS_EMAIL = 3;     // pedidos por e-mail a cada 15 minutos
const SENHA_PEDIDOS_IP    = 10;    // pedidos por IP a cada 15 minutos
const SENHA_MINIMO        = 10;
const SENHA_MAXIMO        = 128;

/* a migracao-acesso.sql já foi aplicada a este banco? */
function migr_acesso(): bool {
    static $ok = null;
    if ($ok === null) {
        try {
            db()->query('SELECT token_hash, usado_em FROM ipa_senha_tokens LIMIT 1');
            db()->query('SELECT acesso_admin, senha_alterada_em FROM ipa_gestores LIMIT 1');
            $ok = true;
        } catch (Throwable $e) { $ok = false; }
    }
    return $ok;
}

/* ---------- regras da senha ---------- */
/* devolve a orientação quando a senha não serve, ou null quando serve */
function senha_recusada(string $senha, string $email = '', string $nome = ''): ?string {
    $n = mb_strlen($senha);
    if ($n < SENHA_MINIMO) return 'Use pelo menos ' . SENHA_MINIMO . ' caracteres.';
    if ($n > SENHA_MAXIMO) return 'Use no máximo ' . SENHA_MAXIMO . ' caracteres.';
    $s = mb_strtolower($senha);
    if (count(array_unique(preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY))) < 4) {
        return 'A senha repete os mesmos caracteres. Escolha outra.';
    }
    $email = mb_strtolower(trim($email));
    $partes = array_filter([$email, strstr($email, '@', true) ?: '', mb_strtolower(trim($nome))],
        function ($p) { return mb_strlen($p) >= 4; });
    foreach ($partes as $p) {
        if ($s === $p || str_replace(' ', '', $s) === str_replace(' ', '', $p)) {
            return 'A senha não pode ser o seu e-mail nem o seu nome.';
        }
    }
    /* sequências e senhas muito usadas (sem acentos, sem espaços, só letras e números) */
    $base = preg_replace('/[^a-z0-9]/', '', $s);
    $comuns = ['1234567890', '0123456789', '12345678910', '0987654321', '9876543210', '1122334455',
               'abcdefghij', 'qwertyuiop', 'qwerty12345', 'qwerty123456', '1q2w3e4r5t', '1q2w3e4r5t6y',
               'password123', 'password1234', 'senha12345', 'senha123456', 'senha1234567', 'mudar12345',
               'admin12345', 'admin123456', 'administrador', 'acpe123456', 'ipa1234567', 'brasil12345'];
    if (in_array($base, $comuns, true)) return 'Essa senha é muito usada e fácil de adivinhar. Escolha outra.';
    return null;
}

/* ---------- conta que um e-mail acessa em cada área ----------
   Administração ('A'): conta de administrador; na falta, responsável com
   acesso de administrador. Área da Empresa ('E'): responsável ativo de
   empresa ativa. Devolve ['tipo' => 'admin'|'gestor', 'id', 'nome', 'email']. */
function conta_por_email(string $email, string $area): ?array {
    if ($email === '') return null;
    if ($area === 'A') {
        try {
            $st = db()->prepare('SELECT id, nome, email FROM ipa_admins WHERE email = ? AND ativo = 1 LIMIT 1');
            $st->execute([$email]);
            if ($a = $st->fetch()) return ['tipo' => 'admin', 'id' => (int)$a['id'], 'nome' => $a['nome'], 'email' => $a['email']];
        } catch (Throwable $e) { /* banco sem a tabela de administradores */ }
        $st = db()->prepare('SELECT g.id, g.nome, g.email FROM ipa_gestores g
                             WHERE g.email = ? AND g.ativo = 1 AND g.acesso_admin = 1' . ativos('g') . ' LIMIT 1');
        $st->execute([$email]);
        $g = $st->fetch();
        return $g ? ['tipo' => 'gestor', 'id' => (int)$g['id'], 'nome' => $g['nome'], 'email' => $g['email']] : null;
    }
    $st = db()->prepare('SELECT g.id, g.nome, g.email FROM ipa_gestores g JOIN ipa_empresas e ON e.id = g.empresa_id
                         WHERE g.email = ? AND g.ativo = 1 AND e.ativo = 1' . ativos('g') . ativos('e') . ' LIMIT 1');
    $st->execute([$email]);
    $g = $st->fetch();
    return $g ? ['tipo' => 'gestor', 'id' => (int)$g['id'], 'nome' => $g['nome'], 'email' => $g['email']] : null;
}

/* conta de um link, conferindo de novo se ela continua podendo entrar naquela área */
function conta_por_id(string $tipo, int $id, string $area): ?array {
    if ($tipo === 'admin') {
        $st = db()->prepare('SELECT id, nome, email FROM ipa_admins WHERE id = ? AND ativo = 1 LIMIT 1');
    } elseif ($area === 'A') {
        $st = db()->prepare('SELECT g.id, g.nome, g.email FROM ipa_gestores g
                             WHERE g.id = ? AND g.ativo = 1 AND g.acesso_admin = 1' . ativos('g') . ' LIMIT 1');
    } else {
        $st = db()->prepare('SELECT g.id, g.nome, g.email FROM ipa_gestores g JOIN ipa_empresas e ON e.id = g.empresa_id
                             WHERE g.id = ? AND g.ativo = 1 AND e.ativo = 1' . ativos('g') . ativos('e') . ' LIMIT 1');
    }
    $st->execute([$id]);
    $c = $st->fetch();
    return $c ? ['tipo' => $tipo, 'id' => (int)$c['id'], 'nome' => $c['nome'], 'email' => $c['email']] : null;
}

function conta_tabela(string $tipo): string { return $tipo === 'admin' ? 'ipa_admins' : 'ipa_gestores'; }

/* grava a senha nova e marca o momento da troca (encerra as sessões abertas da conta) */
function conta_gravar_senha(string $tipo, int $id, string $senha): void {
    $t = conta_tabela($tipo);
    if (tem_coluna($t, 'senha_alterada_em')) {
        db()->prepare("UPDATE {$t} SET senha_hash = ?, senha_alterada_em = ? WHERE id = ?")
            ->execute([hash_senha($senha), gmdate('Y-m-d H:i:s'), $id]);
    } else {
        db()->prepare("UPDATE {$t} SET senha_hash = ? WHERE id = ?")->execute([hash_senha($senha), $id]);
    }
    /* quem trocou a própria senha continua na sessão em que está */
    $c = $_SESSION['conta'] ?? null;
    if (is_array($c) && ($c['t'] ?? '') === $tipo && (int)($c['id'] ?? 0) === $id) $_SESSION['login_em'] = time();
}

/* ---------- sessão × situação da conta ----------
   A cada pedido, a sessão aberta é conferida com a conta: se ela foi
   desativada, excluída, perdeu o acesso de administrador ou teve a senha
   trocada depois da entrada, a sessão é encerrada. A chave mestra e as
   sessões abertas antes desta versão não têm conta associada. */
function sessao_valida(): bool {
    $c = $_SESSION['conta'] ?? null;
    if (!is_array($c) || empty($c['id'])) return true;
    try {
        $tipo = (string)($c['t'] ?? '');
        $t = conta_tabela($tipo);
        $temTroca = tem_coluna($t, 'senha_alterada_em');
        if ($tipo === 'admin') {
            $st = db()->prepare('SELECT ativo' . ($temTroca ? ', senha_alterada_em' : '') . ' FROM ipa_admins WHERE id = ?');
        } else {
            $st = db()->prepare('SELECT ativo' . ($temTroca ? ', senha_alterada_em, acesso_admin' : '')
                . (migr_segmentos() ? ', excluido_em' : '') . ' FROM ipa_gestores WHERE id = ?');
        }
        $st->execute([(int)$c['id']]);
        $l = $st->fetch();
        if (!$l || (int)$l['ativo'] !== 1 || !empty($l['excluido_em'])) return false;
        if ($tipo === 'gestor' && !empty($_SESSION['admin']) && (int)($l['acesso_admin'] ?? 0) !== 1) return false;
        if (!empty($l['senha_alterada_em'])
            && strtotime($l['senha_alterada_em'] . ' UTC') > (int)($_SESSION['login_em'] ?? 0)) return false;
        return true;
    } catch (Throwable $e) { return true; /* falha de leitura não derruba quem está trabalhando */ }
}

/* ---------- limite de pedidos (usa a auditoria de logins, sem contar como falha) ---------- */
function senha_pedidos_recentes(string $coluna, string $valor): int {
    try {
        $desde = gmdate('Y-m-d H:i:s', time() - LOGIN_JANELA_SEG);
        $st = db()->prepare($coluna === 'ip'
            ? "SELECT COUNT(*) FROM ipa_login_log WHERE criado_em > ? AND ip = ? AND email LIKE 'senha:%'"
            : 'SELECT COUNT(*) FROM ipa_login_log WHERE criado_em > ? AND email = ?');
        $st->execute([$desde, $coluna === 'ip' ? $valor : 'senha:' . $valor]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

/* ---------- endereços e e-mails ---------- */
function senha_pagina(string $area): string {
    return base_publica() . ($area === 'A' ? '/admin/index.html' : '/empresa/index.html');
}
function senha_nome_area(string $area): string {
    return $area === 'A' ? 'Administração do IPA' : 'Área da Empresa do IPA';
}

/* e-mail com o link para criar a senha nova */
function email_senha_link(array $conta, string $area, string $token): array {
    $link = senha_pagina($area) . '#redefinir=' . $token;
    return [
        'nome' => $conta['nome'], 'email' => $conta['email'], 'organizacao' => '', 'link' => $link,
        'html' => email_layout([
            'titulo_aba' => 'Redefinição de senha', 'selo' => 'IPA · ' . email_instrumento(),
            'previa' => 'Use o link para criar uma nova senha. Ele vale por ' . SENHA_LINK_MINUTOS . ' minutos.',
            'chapeu' => 'Acesso',
            'titulo' => email_primeiro_nome((string)$conta['nome']) . ', crie a sua nova senha.',
            'corpo' => '<p style="margin:0 0 24px">Recebemos um pedido para redefinir a senha da sua conta na <strong>'
                . email_h(senha_nome_area($area)) . '</strong>. O link abaixo vale por <strong>' . SENHA_LINK_MINUTOS
                . ' minutos</strong> e só pode ser usado uma vez.</p>'
                . '<div style="text-align:center">' . email_botao('Criar nova senha&nbsp;&nbsp;&rarr;', $link) . '</div>'
                . email_link_reserva($link)
                . '<p style="margin:24px 0 0;padding-top:20px;border-top:1px solid #E6E9EE;font-size:14px;line-height:22px;color:#5B6475">'
                . '<strong style="color:#171A21">Não foi você?</strong> Ignore este e-mail: a sua senha continua a mesma e ninguém '
                . 'consegue alterá-la sem este link. Não encaminhe esta mensagem.</p>',
            'rodape' => 'Você recebeu este e-mail porque alguém informou o seu endereço em "Esqueci a senha".<br>'
                . 'Seus dados são tratados conforme a LGPD.',
        ]),
    ];
}

/* aviso de que a senha foi trocada */
function email_senha_alterada(array $conta, string $area): array {
    $link = senha_pagina($area);
    $quando = (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('d/m/Y \à\s H:i');
    return [
        'nome' => $conta['nome'], 'email' => $conta['email'], 'organizacao' => '', 'link' => $link,
        'html' => email_layout([
            'titulo_aba' => 'Sua senha foi alterada', 'selo' => 'IPA · ' . email_instrumento(),
            'previa' => 'A senha da sua conta foi alterada. Se não foi você, avise o administrador.',
            'chapeu' => 'Acesso',
            'titulo' => email_primeiro_nome((string)$conta['nome']) . ', a sua senha foi alterada.',
            'corpo' => '<p style="margin:0 0 24px">A senha da sua conta na <strong>' . email_h(senha_nome_area($area))
                . '</strong> foi alterada em <strong>' . $quando . '</strong> (horário de Brasília). '
                . 'Os acessos que estavam abertos com a senha antiga foram encerrados.</p>'
                . '<div style="text-align:center">' . email_botao('Entrar com a nova senha&nbsp;&nbsp;&rarr;', $link) . '</div>'
                . '<p style="margin:24px 0 0;padding-top:20px;border-top:1px solid #E6E9EE;font-size:14px;line-height:22px;color:#5B6475">'
                . '<strong style="color:#171A21">Não foi você?</strong> Use "Esqueci a senha" na tela de entrada para criar outra senha '
                . 'agora e avise o administrador do sistema: contato@itthrive.com.br.</p>',
            'rodape' => 'Este é um aviso de segurança enviado a cada troca de senha.<br>Seus dados são tratados conforme a LGPD.',
        ]),
    ];
}

/* ---------- pedido do link (roda DEPOIS de a resposta já ter sido enviada) ---------- */
function senha_pedir(string $email, string $area): void {
    $visitante = ['tipo' => 'visitante', 'id' => 0, 'nome' => ativ_curto($email, 190), 'empresa_id' => null];
    $onde = $area === 'A' ? 'Administração' : 'Área da Empresa';
    try {
        if (senha_pedidos_recentes('email', $email) > SENHA_PEDIDOS_EMAIL) {     // o pedido atual já está contado
            ativ_registrar('Acesso', 'Pedido de nova senha não atendido', $email, $onde . ' · excesso de pedidos para este e-mail', null, $visitante);
            return;
        }
        $conta = conta_por_email($email, $area);
        if (!$conta) {
            ativ_registrar('Acesso', 'Pedido de nova senha não atendido', $email, $onde . ' · e-mail sem acesso a esta área', null, $visitante);
            return;
        }
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $agora = gmdate('Y-m-d H:i:s');
        db()->beginTransaction();
        /* um pedido novo anula os links anteriores da mesma conta */
        db()->prepare('UPDATE ipa_senha_tokens SET usado_em = ? WHERE tipo = ? AND conta_id = ? AND usado_em IS NULL')
            ->execute([$agora, $conta['tipo'], $conta['id']]);
        db()->prepare('INSERT INTO ipa_senha_tokens (criado_em, tipo, conta_id, area, token_hash, expira_em, ip) VALUES (?,?,?,?,?,?,?)')
            ->execute([$agora, $conta['tipo'], $conta['id'], $area, hash('sha256', $token),
                       gmdate('Y-m-d H:i:s', time() + SENHA_LINK_MINUTOS * 60),
                       mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
        db()->commit();
        $envio = n8n_post('acesso_ipa', 'Redefinição de senha — IPA', [email_senha_link($conta, $area, $token)], 'individual', 'redefinição de senha');
        $ator = ['tipo' => $conta['tipo'] === 'admin' ? 'admin' : 'gestor', 'id' => $conta['id'], 'nome' => $conta['nome'], 'empresa_id' => null];
        ativ_registrar('Acesso', 'Pediu o link para criar nova senha', $conta['nome'],
            $onde . (empty($envio['ok']) ? ' · o e-mail NÃO foi enviado (' . ($envio['code'] ?? 'falha') . ')'
                                         : (!empty($envio['simulado']) ? ' · envio simulado' : ' · link enviado por e-mail')),
            null, $ator);
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('IPA senha_pedir: ' . $e->getMessage());
    }
}

/* link válido? devolve a linha do link com a conta, ou null */
function senha_link_valido(string $token, string $area): ?array {
    if (!preg_match('/^[A-Za-z0-9_-]{40,64}$/', $token)) return null;
    $st = db()->prepare('SELECT id, tipo, conta_id, area, expira_em FROM ipa_senha_tokens WHERE token_hash = ? AND usado_em IS NULL LIMIT 1');
    $st->execute([hash('sha256', $token)]);
    $l = $st->fetch();
    if (!$l || $l['area'] !== $area || strtotime($l['expira_em'] . ' UTC') < time()) return null;
    $conta = conta_por_id((string)$l['tipo'], (int)$l['conta_id'], $area);
    if (!$conta) return null;
    $l['conta'] = $conta;
    return $l;
}

/* e-mail parcialmente oculto, para a pessoa conferir de qual conta é o link */
function email_oculto(string $email): string {
    [$u, $d] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($u, 0, 1) . str_repeat('•', max(2, min(6, mb_strlen($u) - 1))) . '@' . $d;
}

/* resposta enviada já, trabalho feito depois: quem pede não fica esperando o
   envio do e-mail e o tempo de resposta é o mesmo para qualquer e-mail */
function responder_e_seguir(array $o): void {
    $json = json_encode($o, JSON_UNESCAPED_UNICODE);
    ignore_user_abort(true);
    session_write_close();
    http_response_code(200);
    cabecalhos_json();
    if (!ini_get('zlib.output_compression')) {
        header('Content-Length: ' . strlen($json));
        header('Connection: close');
    }
    echo $json;
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    else { while (ob_get_level() > 0) ob_end_flush(); flush(); }
}
