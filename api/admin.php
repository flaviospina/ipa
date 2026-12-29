<?php
/* ============================================================
   IPA — API Administrativa (empresas, gestores e indicadores)
   Acesso em dois níveis, sempre via sessão:
     ADMIN  : consultor (chave ADMIN_KEY do config.php) — cria
              empresas e gestores, vê tudo.
     GESTOR : responsável da empresa (e-mail + senha) — vê somente
              os dados da própria empresa.

   Segurança aplicada:
     - senhas com password_hash (Argon2id quando disponível; senão bcrypt)
     - bloqueio de força bruta: 5 falhas/15 min por IP e por e-mail
     - sessão com cookie HttpOnly + SameSite=Strict (+ Secure em HTTPS),
       ID regenerado no login e expiração por inatividade (30 min)
     - token CSRF obrigatório em toda ação que altera dados
     - mensagens de erro genéricas (não revelam se o e-mail existe)
     - consultas sempre preparadas (PDO) e escopadas pela empresa da sessão
     - cabeçalhos: nosniff, DENY frame, referrer mínimo, sem cache
     - auditoria de tentativas de login em ipa_login_log
     - "Esqueci a senha" com link de uso único (ver lib-acesso.php)
     - sessão encerrada quando a conta é desativada ou troca de senha
   ============================================================ */
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'code' => 'erro_fatal_php'], JSON_UNESCAPED_UNICODE);
    }
});

if (!is_file(__DIR__ . '/config.php')) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'code' => 'config_ausente'], JSON_UNESCAPED_UNICODE);
    exit;
}
require __DIR__ . '/config.php';
require __DIR__ . '/lib-comum.php';     // exclusão reversível + configurações gerais
require __DIR__ . '/lib-conteudos.php'; // textos fixos e documentos de referência atualizados pela Administração
require __DIR__ . '/lib-entrega.php';   // n8n + e-mails de convite e de relatório
require __DIR__ . '/lib-atividade.php'; // registro de atividades (quem fez o quê e quando)
require __DIR__ . '/lib-palavras.php';  // palavras do instrumento (Núcleo Duro e Núcleo Específico)
require __DIR__ . '/lib-acesso.php';    // "Esqueci a senha", responsáveis com acesso de administrador e sessões

const SESSAO_MINUTOS = 30;
const LOGIN_MAX_FALHAS = 5;
const LOGIN_JANELA_SEG = 900; // 15 minutos

/* chave do admin: ADMIN_KEY no config.php (recomendado); na falta, PANEL_KEY */
function admin_key(): string {
    if (defined('ADMIN_KEY') && ADMIN_KEY !== '' && strpos(ADMIN_KEY, 'TROQUE') !== 0) return ADMIN_KEY;
    if (defined('PANEL_KEY') && PANEL_KEY !== '' && strpos(PANEL_KEY, 'TROQUE') !== 0) return PANEL_KEY;
    return '';
}

function cabecalhos_json(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
}
function out(array $o, int $http = 200): void {
    ativ_concluir($o);                      // registro de atividades da ação que está respondendo
    http_response_code($http);
    cabecalhos_json();
    echo json_encode($o, JSON_UNESCAPED_UNICODE);
    exit;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = defined('DB_DSN') ? DB_DSN : ('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4');
        $pdo = new PDO($dsn, DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    }
    return $pdo;
}

function limpar($v): string {
    $v = preg_replace('/[=+@\t\r\n]/u', ' ', (string)$v);
    return mb_substr(trim($v), 0, 200);
}

/* ---------- sessão endurecida ---------- */
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
      || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
/* Cada instalação (pasta do sistema) tem o seu próprio cookie e a sua própria
   sessão: produção e homologação no mesmo domínio NÃO compartilham login. */
$instalacao = substr(hash('sha256', __DIR__), 0, 10);
/* A Administração e a Área da Empresa também têm sessões separadas: abrir as
   duas no mesmo navegador não faz um acesso substituir o outro. Cada página
   informa a sua área no endereço (?area=admin | ?area=empresa). */
$area = (($_GET['area'] ?? '') === 'admin') ? 'A' : 'E';
session_name('IPASESS_' . $instalacao . $area);
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'httponly' => true,
    'secure' => $https, 'samesite' => 'Strict',
]);
session_start();
/* uma sessão aberta em outra instalação nunca vale nesta: é ignorada (sem
   ser alterada nem destruída) e esta instalação começa uma sessão nova */
if (($_SESSION['inst'] ?? $instalacao) !== $instalacao) {
    session_abort();
    session_id(session_create_id());
    session_start();
    $_SESSION = [];
}
$_SESSION['inst'] = $instalacao;

/* expiração por inatividade */
if (isset($_SESSION['ult']) && time() - (int)$_SESSION['ult'] > SESSAO_MINUTOS * 60) {
    session_unset();
    session_destroy();
    session_start();
}
$_SESSION['ult'] = time();
/* conta desativada, excluída ou com a senha trocada depois da entrada: a sessão termina */
if ((!empty($_SESSION['admin']) || !empty($_SESSION['gestor_id'])) && !sessao_valida()) {
    session_unset();
    session_destroy();
    session_start();
    $_SESSION['inst'] = $instalacao;
    $_SESSION['ult'] = time();
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function exigir_csrf(array $data): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($data['csrf'] ?? ''))) {
        out(['ok' => false, 'code' => 'csrf_invalido'], 403);
    }
}
/* arquivos em disco de registros excluídos (o nome do arquivo termina com os
   8 primeiros caracteres do token do registro) */
function arquivos_ocultos(int $empresaId): array {
    if (!migr_segmentos()) return [];
    $st = db()->prepare('SELECT SUBSTR(token, 1, 8) AS t FROM ipa_respostas WHERE empresa_id = ? AND excluido_em IS NOT NULL');
    $st->execute([$empresaId]);
    return array_flip(array_column($st->fetchAll(), 't'));
}
/* catálogo de segmentos com as funções de cada um (ativos ou excluídos) */
function catalogo_segmentos(bool $excluidos): array {
    $segs = db()->query('SELECT id, nome, excluido_em FROM ipa_segmentos WHERE excluido_em IS ' . ($excluidos ? 'NOT NULL' : 'NULL') . ' ORDER BY nome')->fetchAll();
    $fun = db()->query('SELECT id, segmento_id, nome FROM ipa_segmento_funcoes WHERE excluido_em IS NULL ORDER BY nome')->fetchAll();
    foreach ($segs as &$sg) {
        $sg['id'] = (int)$sg['id'];
        $sg['funcoes'] = [];
        foreach ($fun as $f) if ((int)$f['segmento_id'] === $sg['id']) $sg['funcoes'][] = ['id' => (int)$f['id'], 'nome' => $f['nome']];
    }
    unset($sg);
    return $segs;
}
function e_admin(): bool { return !empty($_SESSION['admin']); }
function gestor_id(): int { return (int)($_SESSION['gestor_id'] ?? 0); }
function empresa_sessao(): int { return (int)($_SESSION['empresa_id'] ?? 0); }
function exigir_admin(): void { if (!e_admin()) out(['ok' => false, 'code' => 'nao_autorizado'], 401); }
function exigir_login(): void { if (!e_admin() && !gestor_id()) out(['ok' => false, 'code' => 'nao_autorizado'], 401); }
/* Empresa de uma consulta: o administrador informa qual; o responsável só
   enxerga a sua. Um pedido que cita OUTRA empresa sem sessão de administrador
   é recusado — nunca respondido com os dados da empresa da sessão. */
function empresa_da_consulta(array $data): int {
    $pedida = (int)($data['empresa_id'] ?? 0);
    if (e_admin()) return $pedida;
    if ($pedida > 0 && $pedida !== empresa_sessao()) out(['ok' => false, 'code' => 'nao_autorizado'], 401);
    return empresa_sessao();
}

/* RESERVA da tarefa agendada (api/cron-entrega.php): ao abrir a lista de
   empresas ou de funcionários, se houver relatório com o prazo de entrega
   cumprido e ainda não enviado, a tela é respondida primeiro e o envio é
   feito em seguida. No máximo uma verificação a cada 10 minutos, para um
   n8n fora do ar não ocupar o servidor a cada clique. */
function entrega_no_acesso(array $resposta): void {
    try {
        if (!migr_entrega() || !migr_segmentos()) return;
        if (time() - (int)cfg_get('entrega_verificado_em', '0') < 600) return;
        if (!entrega_ha_vencidos()) return;
        cfg_set('entrega_verificado_em', (string)time());
    } catch (Throwable $e) { return; }
    ativ_concluir($resposta);
    responder_e_seguir($resposta);
    try { entrega_enviar_vencidos(null, 50); } catch (Throwable $e) {}
    exit;
}

/* ---------- proteção contra força bruta ---------- */
function falhas_recentes(string $ip, string $email): int {
    try {
        $desde = gmdate('Y-m-d H:i:s', time() - LOGIN_JANELA_SEG);
        $st = db()->prepare('SELECT COUNT(*) FROM ipa_login_log WHERE ok = 0 AND criado_em > ? AND (ip = ? OR (email <> \'\' AND email = ?))');
        $st->execute([$desde, $ip, $email]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) { return 0; }
}
function registrar_login(string $ip, string $email, bool $ok): void {
    try {
        $st = db()->prepare('INSERT INTO ipa_login_log (email, ip, ok, criado_em) VALUES (?,?,?,?)');
        $st->execute([mb_substr($email, 0, 190), $ip, $ok ? 1 : 0, gmdate('Y-m-d H:i:s')]);
    } catch (Throwable $e) { /* auditoria nunca derruba o fluxo */ }
}

/* ---------- utilidades ---------- */
function codigo_opaco(): string {
    return rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');  // 22 chars URL-safe
}
function hash_senha(string $s): string {
    return password_hash($s, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
}

try {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        out(['ok' => false, 'code' => 'method_not_allowed']);
    }
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) out(['ok' => false, 'code' => 'invalid_json']);
    $action = (string)($data['action'] ?? '');
    ativ_preparar($action, $data);

    /* ===== estado da sessão (para as páginas restaurarem o contexto) ===== */
    if ($action === 'ping') {
        $resp = ['ok' => true, 'admin' => e_admin(), 'admin_nome' => e_admin() ? (string)($_SESSION['admin_nome'] ?? 'Administrador') : null,
                 'gestor' => null, 'csrf' => csrf_token()];
        if (gestor_id()) {
            $resp['gestor'] = ['nome' => (string)($_SESSION['gestor_nome'] ?? ''),
                               'empresa' => (string)($_SESSION['empresa_nome'] ?? '')];
        }
        out($resp);
    }

    /* ===== login do administrador =====
       Três caminhos: conta de administrador (e-mail + senha, tabela
       ipa_admins); conta de RESPONSÁVEL que recebeu acesso de administrador
       (mesmo e-mail e mesma senha da Área da Empresa); ou a CHAVE MESTRA
       (ADMIN_KEY do config.php), que serve para criar a primeira conta e
       como recuperação de emergência. */
    if ($action === 'admin_login') {
        $email = mb_strtolower(trim((string)($data['email'] ?? '')));
        $chaveInformada = (string)($data['key'] ?? '');
        $idRate = $email !== '' ? $email : 'admin';
        if (falhas_recentes($ip, $idRate) >= LOGIN_MAX_FALHAS) {
            out(['ok' => false, 'code' => 'muitas_tentativas'], 429);
        }
        $okLogin = false; $nomeAdmin = 'Administrador'; $adminId = 0; $conta = null;
        if ($email !== '') {
            $senha = (string)($data['senha'] ?? '');
            $conferidas = 0;                                     // quantas senhas guardadas foram comparadas
            try {
                $st = db()->prepare('SELECT id, nome, senha_hash FROM ipa_admins WHERE email = ? AND ativo = 1 LIMIT 1');
                $st->execute([$email]);
                $adm = $st->fetch();
                if ($adm && $senha !== '') { $conferidas++; $okLogin = password_verify($senha, $adm['senha_hash']); }
                if ($okLogin) { $nomeAdmin = $adm['nome']; $adminId = (int)$adm['id']; $conta = ['t' => 'admin', 'id' => $adminId]; }
            } catch (Throwable $e) { $okLogin = false; /* tabela ausente: entre pela chave mestra */ }
            /* responsável que recebeu acesso de administrador: entra com a conta da Área da Empresa */
            if (!$okLogin && $senha !== '' && migr_acesso()) {
                try {
                    $st = db()->prepare('SELECT g.id, g.nome, g.senha_hash FROM ipa_gestores g
                                         WHERE g.email = ? AND g.ativo = 1 AND g.acesso_admin = 1' . ativos('g') . ' LIMIT 1');
                    $st->execute([$email]);
                    $g = $st->fetch();
                    if ($g) { $conferidas++; $okLogin = password_verify($senha, $g['senha_hash']); }
                    if ($okLogin) { $nomeAdmin = $g['nome']; $conta = ['t' => 'gestor', 'id' => (int)$g['id']]; }
                } catch (Throwable $e) { $okLogin = false; }
            }
            /* e-mail sem conta: gasta o mesmo tempo, para a demora não revelar se o e-mail existe */
            if (!$conferidas && $senha !== '') hash_senha($senha);
        } else {
            $chave = admin_key();
            $okLogin = $chave !== '' && hash_equals($chave, $chaveInformada);
            if ($okLogin) $nomeAdmin = 'Chave mestra';
        }
        registrar_login($ip, $idRate, $okLogin);
        if (!$okLogin) out(['ok' => false, 'code' => 'credenciais_invalidas'], 401);
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $_SESSION['admin_id'] = $adminId;        // 0 = chave mestra ou responsável com acesso de administrador
        $_SESSION['admin_nome'] = $nomeAdmin;
        $_SESSION['conta'] = $conta;             // null = chave mestra
        $_SESSION['login_em'] = time();
        unset($_SESSION['gestor_id'], $_SESSION['empresa_id'], $_SESSION['gestor_nome'], $_SESSION['empresa_nome'], $_SESSION['csrf']);
        out(['ok' => true, 'csrf' => csrf_token(), 'nome' => $nomeAdmin]);
    }

    /* ===== login do gestor da empresa ===== */
    if ($action === 'gestor_login') {
        $email = mb_strtolower(trim((string)($data['email'] ?? '')));
        $senha = (string)($data['senha'] ?? '');
        if (falhas_recentes($ip, $email) >= LOGIN_MAX_FALHAS) {
            out(['ok' => false, 'code' => 'muitas_tentativas'], 429);
        }
        $okLogin = false; $g = null;
        if ($email !== '' && $senha !== '') {
            $st = db()->prepare(
                'SELECT g.id, g.nome, g.senha_hash, g.empresa_id, e.nome AS empresa, e.ativo AS empresa_ativa
                 FROM ipa_gestores g JOIN ipa_empresas e ON e.id = g.empresa_id
                 WHERE g.email = ? AND g.ativo = 1' . ativos('g') . ativos('e') . ' LIMIT 1');
            $st->execute([$email]);
            $g = $st->fetch();
            if ($g) $okLogin = password_verify($senha, $g['senha_hash']) && (int)$g['empresa_ativa'] === 1;
            else hash_senha($senha);                 // e-mail sem conta: mesmo tempo de resposta
        }
        registrar_login($ip, $email, $okLogin);
        if (!$okLogin) out(['ok' => false, 'code' => 'credenciais_invalidas'], 401);
        session_regenerate_id(true);
        unset($_SESSION['admin'], $_SESSION['admin_id'], $_SESSION['admin_nome'], $_SESSION['csrf']);
        $_SESSION['conta'] = ['t' => 'gestor', 'id' => (int)$g['id']];
        $_SESSION['login_em'] = time();
        $_SESSION['gestor_id'] = (int)$g['id'];
        $_SESSION['empresa_id'] = (int)$g['empresa_id'];
        $_SESSION['gestor_nome'] = $g['nome'];
        $_SESSION['empresa_nome'] = $g['empresa'];
        out(['ok' => true, 'csrf' => csrf_token(),
             'gestor' => ['nome' => $g['nome'], 'empresa' => $g['empresa']]]);
    }

    if ($action === 'logout') {
        session_unset();
        session_destroy();
        out(['ok' => true]);
    }

    /* ===== "Esqueci a senha" (Administração e Área da Empresa) =====
       A área vem do endereço da página (?area=admin | ?area=empresa). */
    if ($action === 'senha_pedir' || $action === 'senha_link' || $action === 'senha_nova') {
        if (!migr_acesso()) out(['ok' => false, 'code' => 'migracao_pendente',
            'dica' => 'A redefinição de senha ainda não foi ativada neste ambiente. Fale com o administrador do sistema.']);

        /* 1) pedido do link: a resposta é sempre a mesma e sai antes de qualquer consulta à conta */
        if ($action === 'senha_pedir') {
            $email = mb_strtolower(trim((string)($data['email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180) {
                out(['ok' => false, 'code' => 'email_invalido', 'dica' => 'Confira o e-mail informado.']);
            }
            if (senha_pedidos_recentes('ip', $ip) >= SENHA_PEDIDOS_IP) out(['ok' => false, 'code' => 'muitas_tentativas'], 429);
            registrar_login($ip, 'senha:' . $email, true);
            responder_e_seguir(['ok' => true, 'minutos' => SENHA_LINK_MINUTOS]);
            senha_pedir($email, $area);
            exit;
        }

        $token = (string)($data['token'] ?? '');
        $link = senha_link_valido($token, $area);
        if (!$link) out(['ok' => false, 'code' => 'link_invalido',
            'dica' => 'Este link não vale mais: ele expira em ' . SENHA_LINK_MINUTOS . ' minutos e só pode ser usado uma vez. Peça um novo.']);
        $conta = $link['conta'];

        /* 2) a página confere o link antes de mostrar o formulário */
        if ($action === 'senha_link') out(['ok' => true, 'conta' => email_oculto($conta['email']), 'minimo' => SENHA_MINIMO]);

        /* 3) grava a senha nova */
        $senha = (string)($data['senha'] ?? '');
        $recusa = senha_recusada($senha, $conta['email'], $conta['nome']);
        if ($recusa !== null) out(['ok' => false, 'code' => 'senha_fraca', 'dica' => $recusa]);
        $agora = gmdate('Y-m-d H:i:s');
        db()->beginTransaction();
        /* o link só vale se ainda estiver sem uso neste instante (dois envios ao mesmo tempo: só um passa) */
        $st = db()->prepare('UPDATE ipa_senha_tokens SET usado_em = ? WHERE id = ? AND usado_em IS NULL');
        $st->execute([$agora, (int)$link['id']]);
        if ($st->rowCount() !== 1) { db()->rollBack(); out(['ok' => false, 'code' => 'link_invalido', 'dica' => 'Este link já foi usado. Peça um novo.']); }
        db()->prepare('UPDATE ipa_senha_tokens SET usado_em = ? WHERE tipo = ? AND conta_id = ? AND usado_em IS NULL')
            ->execute([$agora, $conta['tipo'], $conta['id']]);
        conta_gravar_senha($conta['tipo'], $conta['id'], $senha);
        db()->commit();
        /* quem estava logado neste navegador sai: a entrada é feita de novo, com a senha nova */
        session_unset();
        session_destroy();
        ativ_registrar('Acesso', 'Criou nova senha pelo link do e-mail', $conta['nome'],
            $area === 'A' ? 'Administração' : 'Área da Empresa', null,
            ['tipo' => $conta['tipo'] === 'admin' ? 'admin' : 'gestor', 'id' => $conta['id'], 'nome' => $conta['nome'], 'empresa_id' => null]);
        responder_e_seguir(['ok' => true]);
        n8n_post('acesso_ipa', 'Sua senha foi alterada — IPA', [email_senha_alterada($conta, $area)], 'individual', 'aviso de troca de senha');
        exit;
    }

    /* ===== contas de administrador (somente ADMIN logado) ===== */
    if ($action === 'admin_create') {
        exigir_admin(); exigir_csrf($data);
        $nome = limpar($data['nome'] ?? '');
        $email = mb_strtolower(trim((string)($data['email'] ?? '')));
        $senha = (string)($data['senha'] ?? '');
        if (mb_strlen($nome) < 2) out(['ok' => false, 'code' => 'dados_invalidos']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) out(['ok' => false, 'code' => 'email_invalido']);
        if (mb_strlen($senha) < 10) out(['ok' => false, 'code' => 'senha_curta', 'dica' => 'Use pelo menos 10 caracteres.']);
        $st = db()->prepare('INSERT INTO ipa_admins (nome, email, senha_hash) VALUES (?,?,?)');
        $st->execute([$nome, $email, hash_senha($senha)]);
        out(['ok' => true, 'id' => (int)db()->lastInsertId()]);
    }

    if ($action === 'admin_list') {
        exigir_admin();
        $rows = db()->query('SELECT id, nome, email, ativo, criado_em FROM ipa_admins ORDER BY nome')->fetchAll();
        foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['ativo'] = (int)$r['ativo']; }
        out(['ok' => true, 'rows' => $rows, 'eu' => (int)($_SESSION['admin_id'] ?? 0)]);
    }

    if ($action === 'admin_toggle') {
        exigir_admin(); exigir_csrf($data);
        $id = (int)($data['id'] ?? 0);
        if ($id > 0 && $id === (int)($_SESSION['admin_id'] ?? 0) && empty($data['ativo'])) {
            out(['ok' => false, 'code' => 'auto_bloqueio', 'dica' => 'Você não pode desativar a própria conta em uso.']);
        }
        $st = db()->prepare('UPDATE ipa_admins SET ativo = ? WHERE id = ?');
        $st->execute([(int)!empty($data['ativo']), $id]);
        out(['ok' => true]);
    }

    if ($action === 'admin_senha') {
        exigir_admin(); exigir_csrf($data);
        $senha = (string)($data['senha'] ?? '');
        if (mb_strlen($senha) < 10) out(['ok' => false, 'code' => 'senha_curta']);
        conta_gravar_senha('admin', (int)($data['id'] ?? 0), $senha);     // encerra as sessões abertas dessa conta
        out(['ok' => true]);
    }

    /* ===== administração (somente ADMIN) ===== */
    /* exclusão reversível, feita só pelo administrador: marca o item (e o que
       depende dele) com a mesma data/hora; restaurar desfaz exatamente o que
       aquela exclusão marcou. Nada é apagado do banco. */
    $exigirMigr = function (): void {
        if (!migr_segmentos()) out(['ok' => false, 'code' => 'migracao_pendente',
            'dica' => 'Importe o arquivo api/migracao-segmentos.sql no phpMyAdmin para ativar este recurso.']);
    };
    $segmentoValido = function ($id): ?int {
        $id = (int)$id;
        if ($id <= 0) return null;
        $st = db()->prepare('SELECT id FROM ipa_segmentos WHERE id = ? AND excluido_em IS NULL');
        $st->execute([$id]);
        return $st->fetchColumn() ? $id : null;
    };

    if ($action === 'empresa_create') {
        exigir_admin(); exigir_csrf($data);
        $nome = limpar($data['nome'] ?? '');
        if (mb_strlen($nome) < 2) out(['ok' => false, 'code' => 'nome_invalido', 'dica' => 'Informe o nome da empresa.']);
        /* nome já cadastrado: devolve a empresa que existe, para a tela oferecer a gravação do segmento nela */
        $m = migr_segmentos();
        $st = db()->prepare('SELECT e.id, e.nome, e.ativo' . ($m ? ', e.segmento_id, e.excluido_em,
                    (SELECT s.nome FROM ipa_segmentos s WHERE s.id = e.segmento_id AND s.excluido_em IS NULL) AS segmento' : '') . '
             FROM ipa_empresas e WHERE e.nome = ?');
        $st->execute([$nome]);
        if ($ja = $st->fetch()) {
            out(['ok' => false, 'code' => 'empresa_existe', 'id' => (int)$ja['id'], 'nome' => $ja['nome'],
                 'ativo' => (bool)$ja['ativo'], 'excluida' => !empty($ja['excluido_em']),
                 'segmento_id' => (int)($ja['segmento_id'] ?? 0), 'segmento' => (string)($ja['segmento'] ?? ''),
                 'dica' => 'Já existe uma empresa com este nome.']);
        }
        $st = db()->prepare('INSERT INTO ipa_empresas (nome, codigo) VALUES (?, ?)');
        $st->execute([$nome, codigo_opaco()]);
        $id = (int)db()->lastInsertId();
        if (migr_segmentos() && !empty($data['segmento_id'])) {
            db()->prepare('UPDATE ipa_empresas SET segmento_id = ? WHERE id = ?')->execute([$segmentoValido($data['segmento_id']), $id]);
        }
        out(['ok' => true, 'id' => $id]);
    }

    if ($action === 'empresa_list') {
        exigir_admin();
        $m = migr_segmentos();
        $rows = db()->query(
            'SELECT e.id, e.nome, e.codigo, e.ativo, e.criado_em' .
            ($m ? ', e.segmento_id, e.excluido_em, (SELECT s.nome FROM ipa_segmentos s WHERE s.id = e.segmento_id) AS segmento' : '') . ',
                    (SELECT COUNT(*) FROM ipa_gestores g WHERE g.empresa_id = e.id AND g.ativo = 1' . ativos('g') . ') AS gestores,
                    (SELECT COUNT(*) FROM ipa_respostas r WHERE r.empresa_id = e.id' . ativos('r') . ') AS respondentes,
                    (SELECT COUNT(*) FROM ipa_360 a WHERE a.empresa_id = e.id' . ativos360('a') . ') AS avaliacoes360
             FROM ipa_empresas e ORDER BY e.nome')->fetchAll();
        $ativas = []; $excluidas = [];
        foreach ($rows as $r) {
            $r['id'] = (int)$r['id']; $r['ativo'] = (int)$r['ativo'];
            $r['segmento_id'] = isset($r['segmento_id']) ? (int)$r['segmento_id'] : 0;
            if (!empty($r['excluido_em'])) $excluidas[] = $r; else $ativas[] = $r;
        }
        $resp = ['ok' => true, 'rows' => $ativas, 'excluidas' => $excluidas, 'migracao_segmentos' => $m];
        entrega_no_acesso($resp);
        out($resp);
    }

    if ($action === 'empresa_toggle') {
        exigir_admin(); exigir_csrf($data);
        $st = db()->prepare('UPDATE ipa_empresas SET ativo = ? WHERE id = ?');
        $st->execute([(int)!empty($data['ativo']), (int)($data['id'] ?? 0)]);
        out(['ok' => true]);
    }

    if ($action === 'empresa_update') {
        exigir_admin(); exigir_csrf($data); $exigirMigr();
        $nome = limpar($data['nome'] ?? '');
        if (mb_strlen($nome) < 2) out(['ok' => false, 'code' => 'nome_invalido', 'dica' => 'Informe o nome da empresa.']);
        $st = db()->prepare('UPDATE ipa_empresas SET nome = ?, segmento_id = ? WHERE id = ?');
        $st->execute([$nome, $segmentoValido($data['segmento_id'] ?? 0), (int)($data['id'] ?? 0)]);
        out(['ok' => true]);
    }

    /* só o segmento: usado pela lista de empresas e por "Nova empresa" quando o nome já existe */
    if ($action === 'empresa_segmento') {
        exigir_admin(); exigir_csrf($data); $exigirMigr();
        $id = (int)($data['id'] ?? 0);
        $st = db()->prepare('SELECT id FROM ipa_empresas WHERE id = ? AND excluido_em IS NULL');
        $st->execute([$id]);
        if (!$st->fetchColumn()) out(['ok' => false, 'code' => 'nao_encontrado', 'dica' => 'Empresa não encontrada.']);
        $pedido = (int)($data['segmento_id'] ?? 0);
        $seg = $segmentoValido($pedido);
        if ($pedido > 0 && $seg === null) out(['ok' => false, 'code' => 'segmento_invalido',
            'dica' => 'Este segmento não existe mais. Atualize a página e escolha outro.']);
        db()->prepare('UPDATE ipa_empresas SET segmento_id = ? WHERE id = ?')->execute([$seg, $id]);
        $nomeSeg = '';
        if ($seg !== null) {
            $st = db()->prepare('SELECT nome FROM ipa_segmentos WHERE id = ?');
            $st->execute([$seg]);
            $nomeSeg = (string)$st->fetchColumn();
        }
        out(['ok' => true, 'segmento_id' => (int)$seg, 'segmento' => $nomeSeg]);
    }

    if ($action === 'empresa_excluir' || $action === 'empresa_restaurar') {
        exigir_admin(); exigir_csrf($data); $exigirMigr();
        $id = (int)($data['id'] ?? 0);
        $st = db()->prepare('SELECT excluido_em FROM ipa_empresas WHERE id = ?');
        $st->execute([$id]);
        $atual = $st->fetch();
        if (!$atual) out(['ok' => false, 'code' => 'nao_encontrado']);
        /* o que acompanha a empresa: responsáveis, funcionários, registros e avaliações 360° */
        $filhas = ['ipa_gestores', 'ipa_funcionarios', 'ipa_respostas'];
        if (tem_coluna('ipa_360', 'excluido_em')) $filhas[] = 'ipa_360';
        db()->beginTransaction();
        if ($action === 'empresa_excluir' && empty($atual['excluido_em'])) {
            $agora = gmdate('Y-m-d H:i:s');
            db()->prepare('UPDATE ipa_empresas SET excluido_em = ? WHERE id = ?')->execute([$agora, $id]);
            foreach ($filhas as $t) {
                db()->prepare("UPDATE {$t} SET excluido_em = ? WHERE empresa_id = ? AND excluido_em IS NULL")->execute([$agora, $id]);
            }
        } elseif ($action === 'empresa_restaurar' && !empty($atual['excluido_em'])) {
            foreach ($filhas as $t) {
                db()->prepare("UPDATE {$t} SET excluido_em = NULL WHERE empresa_id = ? AND excluido_em = ?")->execute([$id, $atual['excluido_em']]);
            }
            db()->prepare('UPDATE ipa_empresas SET excluido_em = NULL WHERE id = ?')->execute([$id]);
        }
        db()->commit();
        out(['ok' => true]);
    }

    if ($action === 'gestor_create') {
        exigir_admin(); exigir_csrf($data);
        $empresaId = (int)($data['empresa_id'] ?? 0);
        $nome = limpar($data['nome'] ?? '');
        $email = mb_strtolower(trim((string)($data['email'] ?? '')));
        $senha = (string)($data['senha'] ?? '');
        if ($empresaId <= 0 || mb_strlen($nome) < 2) out(['ok' => false, 'code' => 'dados_invalidos']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) out(['ok' => false, 'code' => 'email_invalido']);
        if (mb_strlen($senha) < 10) out(['ok' => false, 'code' => 'senha_curta', 'dica' => 'Use pelo menos 10 caracteres.']);
        $st = db()->prepare('INSERT INTO ipa_gestores (empresa_id, nome, email, senha_hash) VALUES (?,?,?,?)');
        $st->execute([$empresaId, $nome, $email, hash_senha($senha)]);
        out(['ok' => true, 'id' => (int)db()->lastInsertId()]);
    }

    if ($action === 'gestor_list') {
        exigir_admin();
        $m = migr_segmentos();
        $rows = db()->query(
            'SELECT g.id, g.nome, g.email, g.ativo, g.criado_em, e.nome AS empresa' . ($m ? ', g.excluido_em, e.excluido_em AS empresa_excluida' : '')
            . (migr_acesso() ? ', g.acesso_admin' : '') . '
             FROM ipa_gestores g JOIN ipa_empresas e ON e.id = g.empresa_id
             ORDER BY e.nome, g.nome')->fetchAll();
        $ativos = []; $excluidos = [];
        foreach ($rows as $r) {
            $r['id'] = (int)$r['id']; $r['ativo'] = (int)$r['ativo'];
            $r['acesso_admin'] = (int)($r['acesso_admin'] ?? 0);
            if (!empty($r['excluido_em'])) { if (empty($r['empresa_excluida'])) $excluidos[] = $r; }
            else $ativos[] = $r;
        }
        $c = $_SESSION['conta'] ?? null;
        out(['ok' => true, 'rows' => $ativos, 'excluidos' => $excluidos, 'acesso_admin' => migr_acesso(),
             'eu' => (is_array($c) && ($c['t'] ?? '') === 'gestor') ? (int)$c['id'] : 0]);
    }

    if ($action === 'gestor_update') {
        exigir_admin(); exigir_csrf($data);
        $nome = limpar($data['nome'] ?? '');
        $email = mb_strtolower(trim((string)($data['email'] ?? '')));
        if (mb_strlen($nome) < 2) out(['ok' => false, 'code' => 'dados_invalidos', 'dica' => 'Informe o nome.']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) out(['ok' => false, 'code' => 'email_invalido', 'dica' => 'E-mail inválido.']);
        try {
            $st = db()->prepare('UPDATE ipa_gestores SET nome = ?, email = ? WHERE id = ?');
            $st->execute([$nome, $email, (int)($data['id'] ?? 0)]);
        } catch (PDOException $e) {
            out(['ok' => false, 'code' => 'email_repetido', 'dica' => 'Já existe um responsável com este e-mail.']);
        }
        out(['ok' => true]);
    }

    if ($action === 'gestor_excluir' || $action === 'gestor_restaurar') {
        exigir_admin(); exigir_csrf($data); $exigirMigr();
        $st = db()->prepare('UPDATE ipa_gestores SET excluido_em = ? WHERE id = ?');
        $st->execute([$action === 'gestor_excluir' ? gmdate('Y-m-d H:i:s') : null, (int)($data['id'] ?? 0)]);
        out(['ok' => true]);
    }

    if ($action === 'gestor_toggle') {
        exigir_admin(); exigir_csrf($data);
        $st = db()->prepare('UPDATE ipa_gestores SET ativo = ? WHERE id = ?');
        $st->execute([(int)!empty($data['ativo']), (int)($data['id'] ?? 0)]);
        out(['ok' => true]);
    }

    if ($action === 'gestor_senha') {
        exigir_admin(); exigir_csrf($data);
        $senha = (string)($data['senha'] ?? '');
        if (mb_strlen($senha) < 10) out(['ok' => false, 'code' => 'senha_curta']);
        conta_gravar_senha('gestor', (int)($data['id'] ?? 0), $senha);    // encerra as sessões abertas dessa conta
        out(['ok' => true]);
    }

    /* concede ou retira o acesso de administrador de um responsável: com ele, a
       pessoa entra na Administração com o mesmo e-mail e a mesma senha da Área da Empresa */
    if ($action === 'gestor_admin_toggle') {
        exigir_admin(); exigir_csrf($data);
        if (!migr_acesso()) out(['ok' => false, 'code' => 'migracao_pendente',
            'dica' => 'Importe o arquivo api/migracao-acesso.sql no phpMyAdmin para ativar este recurso.']);
        $id = (int)($data['id'] ?? 0);
        $ativo = (int)!empty($data['ativo']);
        $c = $_SESSION['conta'] ?? null;
        if (!$ativo && is_array($c) && ($c['t'] ?? '') === 'gestor' && (int)($c['id'] ?? 0) === $id) {
            out(['ok' => false, 'code' => 'auto_bloqueio', 'dica' => 'Você não pode retirar o próprio acesso em uso.']);
        }
        $st = db()->prepare('UPDATE ipa_gestores SET acesso_admin = ? WHERE id = ?' . ativos());
        $st->execute([$ativo, $id]);
        out(['ok' => true]);
    }

    /* ===== painel da empresa (GESTOR; admin pode informar empresa_id) ===== */
    if ($action === 'dash') {
        exigir_login();
        $empresaId = empresa_da_consulta($data);
        if ($empresaId <= 0) out(['ok' => false, 'code' => 'empresa_invalida']);

        $st = db()->prepare('SELECT id, nome, codigo, ativo FROM ipa_empresas WHERE id = ? LIMIT 1');
        $st->execute([$empresaId]);
        $empresa = $st->fetch();
        if (!$empresa) out(['ok' => false, 'code' => 'empresa_invalida']);

        $st = db()->prepare(
            "SELECT id, criado_em AS data, nome, funcao, predominante, regra,
                    score_a AS A, score_c AS C, score_p AS P, score_e AS E,
                    token, (relatorio IS NOT NULL AND relatorio <> '') AS tem_rel
             FROM ipa_respostas WHERE empresa_id = ?" . ativos() . " ORDER BY nome, criado_em");
        $st->execute([$empresaId]);
        $funcionarios = $st->fetchAll();
        foreach ($funcionarios as &$f) {
            $f['A'] = (int)$f['A']; $f['C'] = (int)$f['C']; $f['P'] = (int)$f['P']; $f['E'] = (int)$f['E'];
            $f['link'] = $f['tem_rel'] ? ('../api/api.php?action=relatorio&token=' . $f['token']) : '';
            if (e_admin()) $f['id'] = (int)$f['id']; else unset($f['id']);   // o id só serve às ações do administrador
            unset($f['token'], $f['tem_rel']);
        }
        unset($f);

        /* registros excluídos desta empresa: só o administrador vê, para poder restaurar */
        $excluidos = [];
        if (e_admin() && migr_segmentos()) {
            $st = db()->prepare('SELECT id, criado_em AS data, nome, funcao, predominante, excluido_em FROM ipa_respostas
                                 WHERE empresa_id = ? AND excluido_em IS NOT NULL ORDER BY excluido_em DESC');
            $st->execute([$empresaId]);
            $excluidos = $st->fetchAll();
            foreach ($excluidos as &$x) { $x['id'] = (int)$x['id']; }
            unset($x);
        }

        $st = db()->prepare('SELECT avaliado, COUNT(*) AS n FROM ipa_360 WHERE empresa_id = ?' . ativos360() . ' GROUP BY avaliado');
        $st->execute([$empresaId]);
        $av360 = $st->fetchAll();
        foreach ($av360 as &$a) { $a['n'] = (int)$a['n']; }

        /* soma coletiva por momento × estilo (para a leitura por momento do
           estudo da Visão Coletiva) — consulta somente leitura */
        $momentos = [1 => ['A'=>0,'C'=>0,'P'=>0,'E'=>0], 2 => ['A'=>0,'C'=>0,'P'=>0,'E'=>0], 3 => ['A'=>0,'C'=>0,'P'=>0,'E'=>0]];
        try {
            $st = db()->prepare(
                'SELECT p.quadro, p.estilo, SUM(p.peso) AS n
                 FROM ipa_respostas_palavras p
                 JOIN ipa_respostas r ON r.id = p.resposta_id
                 WHERE r.empresa_id = ?' . ativos('r') . '
                 GROUP BY p.quadro, p.estilo');
            $st->execute([$empresaId]);
            foreach ($st->fetchAll() as $m) $momentos[(int)$m['quadro']][$m['estilo']] = (int)$m['n'];
        } catch (Throwable $e) { /* sem detalhe por palavra: o estudo omite a parte por momento */ }

        out(['ok' => true,
             'empresa' => ['id' => (int)$empresa['id'], 'nome' => $empresa['nome'],
                           'codigo' => e_admin() ? $empresa['codigo'] : null],
             'funcionarios' => $funcionarios,
             'excluidos' => $excluidos,
             'avaliacoes360' => $av360,
             'momentos' => $momentos,
             'csrf' => csrf_token()]);
    }

    /* ===== relatório 360° de um profissional (GESTOR; admin informa empresa_id)
       Devolve a autoavaliação, cada avaliação individual (anônima: só a
       relação e a data) com pontuações por estilo e por momento, prontas
       para o relatório consolidado (gap auto × percepção). ===== */
    if ($action === 'rel360') {
        exigir_login();
        $empresaId = empresa_da_consulta($data);
        $nome = limpar($data['nome'] ?? '');
        if ($empresaId <= 0 || $nome === '') out(['ok' => false, 'code' => 'dados_invalidos']);

        $momentos = function (string $tabela, string $fkCol, int $id): array {
            $m = [1 => ['A'=>0,'C'=>0,'P'=>0,'E'=>0], 2 => ['A'=>0,'C'=>0,'P'=>0,'E'=>0], 3 => ['A'=>0,'C'=>0,'P'=>0,'E'=>0]];
            $st = db()->prepare("SELECT quadro, estilo, SUM(peso) AS n FROM {$tabela} WHERE {$fkCol} = ? GROUP BY quadro, estilo");
            $st->execute([$id]);
            foreach ($st->fetchAll() as $r) $m[(int)$r['quadro']][$r['estilo']] = (int)$r['n'];
            return $m;
        };

        $st = db()->prepare(
            "SELECT id, criado_em, funcao, predominante, regra,
                    score_a AS A, score_c AS C, score_p AS P, score_e AS E
             FROM ipa_respostas WHERE empresa_id = ? AND nome = ?" . ativos() . "
             ORDER BY criado_em DESC LIMIT 1");
        $st->execute([$empresaId, $nome]);
        $auto = $st->fetch();
        if ($auto) {
            foreach (['A','C','P','E'] as $k) $auto[$k] = (int)$auto[$k];
            $auto['momentos'] = $momentos('ipa_respostas_palavras', 'resposta_id', (int)$auto['id']);
            unset($auto['id']);
        }

        $st = db()->prepare(
            "SELECT id, criado_em, relacao,
                    score_a AS A, score_c AS C, score_p AS P, score_e AS E
             FROM ipa_360 WHERE empresa_id = ? AND avaliado = ?" . ativos360() . " ORDER BY criado_em");
        $st->execute([$empresaId, $nome]);
        $avaliacoes = $st->fetchAll();
        foreach ($avaliacoes as &$a) {
            foreach (['A','C','P','E'] as $k) $a[$k] = (int)$a[$k];
            $a['momentos'] = $momentos('ipa_360_palavras', 'avaliacao_id', (int)$a['id']);
            unset($a['id']);   // nenhum identificador do avaliador sai da API
        }
        unset($a);

        out(['ok' => true, 'nome' => $nome, 'auto' => $auto ?: null, 'avaliacoes' => $avaliacoes]);
    }

    /* ===== arquivos de relatórios no servidor, separados por empresa =====
       Listagem e download exigem sessão; o gestor só alcança a pasta da
       própria empresa (o admin indica empresa_id). Nomes de arquivo são
       validados contra path traversal e o download sai como anexo. */
    if ($action === 'arquivos_list') {
        exigir_login();
        $empresaId = empresa_da_consulta($data);
        if ($empresaId <= 0) out(['ok' => false, 'code' => 'empresa_invalida']);
        $dir = __DIR__ . '/arquivos/empresa-' . $empresaId;
        $ocultos = arquivos_ocultos($empresaId);
        $rows = [];
        if (is_dir($dir)) {
            foreach (scandir($dir, SCANDIR_SORT_DESCENDING) as $f) {
                if (!preg_match('/^[A-Za-z0-9._-]+\.html$/', $f)) continue;
                if (preg_match('/-([a-f0-9]{8})\.html$/', $f, $mm) && isset($ocultos[$mm[1]])) continue;
                $rows[] = ['nome' => $f,
                           'tamanho_kb' => (int)round(filesize($dir . '/' . $f) / 1024),
                           'data' => gmdate('Y-m-d H:i', filemtime($dir . '/' . $f))];
            }
        }
        out(['ok' => true, 'rows' => $rows]);
    }

    if ($action === 'arquivo') {
        exigir_login();
        $empresaId = empresa_da_consulta($data);
        $nome = basename((string)($data['nome'] ?? ''));
        if ($empresaId <= 0 || !preg_match('/^[A-Za-z0-9._-]+\.html$/', $nome)) {
            out(['ok' => false, 'code' => 'arquivo_invalido']);
        }
        $caminho = __DIR__ . '/arquivos/empresa-' . $empresaId . '/' . $nome;
        if (!is_file($caminho)) out(['ok' => false, 'code' => 'not_found'], 404);
        if (preg_match('/-([a-f0-9]{8})\.html$/', $nome, $mm) && isset(arquivos_ocultos($empresaId)[$mm[1]])) {
            out(['ok' => false, 'code' => 'not_found'], 404);
        }
        ativ_registrar('Registros de IPA', 'Baixou o relatório arquivado', $nome, '', $empresaId);
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nome . '"');
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
        readfile($caminho);
        exit;
    }

    /* =====================================================================
       FUNCIONÁRIOS DA EMPRESA — cadastro com código exclusivo (link pessoal
       ?f=), convites e relatório completo por e-mail (via n8n) e forma de
       entrega do relatório. O responsável só enxerga a própria empresa; o
       administrador informa empresa_id.
       ===================================================================== */
    if (strpos($action, 'func_') === 0 || strpos($action, 'entrega_') === 0) {
        exigir_login();
        $empresaId = empresa_da_consulta($data);
        if ($empresaId <= 0) out(['ok' => false, 'code' => 'empresa_invalida']);
        $st = db()->prepare('SELECT id, nome FROM ipa_empresas WHERE id = ? LIMIT 1');
        $st->execute([$empresaId]);
        $emp = $st->fetch();
        if (!$emp) out(['ok' => false, 'code' => 'empresa_invalida']);
        $migracao = ['ok' => false, 'code' => 'migracao_pendente',
                     'dica' => 'Importe o arquivo api/migracao-funcionarios.sql no phpMyAdmin para ativar o cadastro de funcionários.'];

        if ($action === 'func_list') {
            try {
                $st = db()->prepare(
                    "SELECT f.id, f.criado_em, f.nome, f.email, f.funcao, f.area_atuacao, f.segmento, f.obs, f.codigo, f.ativo," . (migr_segmentos() ? ' f.segmento_id,' : '') . (tem_coluna('ipa_funcionarios', 'cargo') ? ' f.cargo,' : '') . "
                            (SELECT r.criado_em FROM ipa_respostas r WHERE r.funcionario_id = f.id" . ativos('r') . " ORDER BY r.criado_em DESC LIMIT 1) AS respondido_em,
                            (SELECT r.token FROM ipa_respostas r WHERE r.funcionario_id = f.id AND r.relatorio IS NOT NULL AND r.relatorio <> ''" . ativos('r') . "
                              ORDER BY r.criado_em DESC LIMIT 1) AS token_rel,
                            (SELECT r.rel_email_em FROM ipa_respostas r WHERE r.funcionario_id = f.id" . ativos('r') . " ORDER BY r.criado_em DESC LIMIT 1) AS rel_email_em
                     FROM ipa_funcionarios f WHERE f.empresa_id = ?" . ativos('f') . " ORDER BY f.nome");
                $st->execute([$empresaId]);
                $rows = $st->fetchAll();
                db()->query('SELECT rel_envio FROM ipa_empresas LIMIT 1');
                $entrega = empresa_entrega($empresaId);
                $relEnvio = $entrega['modo'];
            } catch (Throwable $e) { out($migracao); }
            foreach ($rows as &$r2) {
                $r2['id'] = (int)$r2['id']; $r2['ativo'] = (int)$r2['ativo'];
                $r2['segmento_id'] = (int)($r2['segmento_id'] ?? 0);
                $r2['cargo'] = (string)($r2['cargo'] ?? '');
                $r2['link_rel'] = $r2['token_rel'] ? ('../api/api.php?action=relatorio&token=' . $r2['token_rel']) : '';
                unset($r2['token_rel']);
                /* entrega no prazo: dia previsto do envio de quem já concluiu e ainda não recebeu */
                $r2['rel_previsto'] = ($relEnvio === 'prazo' && (int)$r2['ativo'] === 1 && $r2['link_rel'] !== ''
                                       && !empty($r2['respondido_em']) && empty($r2['rel_email_em']))
                    ? entrega_data_prevista((string)$r2['respondido_em'], $entrega['dias']) : '';
            }
            unset($r2);
            /* catálogo definido pelo administrador + segmento da empresa (pré-seleção do cadastro) */
            $segmentos = []; $segEmpresa = 0; $excluidos = [];
            if (migr_segmentos()) {
                $segmentos = catalogo_segmentos(false);
                $st = db()->prepare('SELECT segmento_id FROM ipa_empresas WHERE id = ?');
                $st->execute([$empresaId]);
                $segEmpresa = (int)$st->fetchColumn();
                if (e_admin()) {
                    $st = db()->prepare('SELECT id, nome, email, funcao, excluido_em FROM ipa_funcionarios WHERE empresa_id = ? AND excluido_em IS NOT NULL ORDER BY excluido_em DESC');
                    $st->execute([$empresaId]);
                    $excluidos = $st->fetchAll();
                    foreach ($excluidos as &$x) { $x['id'] = (int)$x['id']; }
                    unset($x);
                }
            }
            $resp = ['ok' => true, 'empresa' => $emp['nome'], 'rel_envio' => $relEnvio, 'rel_envio_dias' => $entrega['dias'],
                     'entrega_prazo' => migr_entrega(), 'rows' => $rows,
                     'segmentos' => $segmentos, 'segmento_empresa' => $segEmpresa, 'excluidos' => $excluidos,
                     'tem_cargo' => tem_coluna('ipa_funcionarios', 'cargo')];
            entrega_no_acesso($resp);
            out($resp);
        }

        exigir_csrf($data);

        if ($action === 'func_create') {
            $nome = limpar($data['nome'] ?? '');
            $email = mb_strtolower(trim((string)($data['email'] ?? '')));
            $funcao = limpar($data['funcao'] ?? '');
            $cargo = limpar($data['cargo'] ?? '');
            $temCargo = tem_coluna('ipa_funcionarios', 'cargo');
            $area = limpar($data['area'] ?? '');
            $segmento = limpar($data['segmento'] ?? '');
            $obs = mb_substr(trim((string)($data['obs'] ?? '')), 0, 500);
            /* segmento vindo da lista do administrador: grava o vínculo e o nome */
            $segId = null;
            if (migr_segmentos() && !empty($data['segmento_id'])) {
                $st = db()->prepare('SELECT id, nome FROM ipa_segmentos WHERE id = ? AND excluido_em IS NULL');
                $st->execute([(int)$data['segmento_id']]);
                if ($sg = $st->fetch()) { $segId = (int)$sg['id']; $segmento = (string)$sg['nome']; }
            }
            if (mb_strlen($nome) < 2 || $funcao === '' || $area === '' || $segmento === '' || ($temCargo && $cargo === '')) {
                out(['ok' => false, 'code' => 'dados_invalidos', 'dica' => 'Preencha nome, segmento, função, cargo e área de atuação.']);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) out(['ok' => false, 'code' => 'email_invalido', 'dica' => 'E-mail inválido.']);
            $codigo = codigo_opaco();
            try {
                $st = db()->prepare('INSERT INTO ipa_funcionarios (empresa_id, nome, email, funcao, area_atuacao, segmento, obs, codigo) VALUES (?,?,?,?,?,?,?,?)');
                $st->execute([$empresaId, $nome, $email, $funcao, $area, $segmento, $obs, $codigo]);
                if ($segId) db()->prepare('UPDATE ipa_funcionarios SET segmento_id = ? WHERE codigo = ?')->execute([$segId, $codigo]);
                if ($temCargo) db()->prepare('UPDATE ipa_funcionarios SET cargo = ? WHERE codigo = ?')->execute([$cargo, $codigo]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') out(['ok' => false, 'code' => 'email_repetido', 'dica' => 'Já existe um funcionário com este e-mail nesta empresa.']);
                out($migracao);
            }
            out(['ok' => true, 'id' => (int)db()->lastInsertId(), 'codigo' => $codigo]);
        }

        if ($action === 'func_update') {
            exigir_admin();
            $nome = limpar($data['nome'] ?? '');
            $email = mb_strtolower(trim((string)($data['email'] ?? '')));
            $funcao = limpar($data['funcao'] ?? '');
            $cargo = limpar($data['cargo'] ?? '');
            $temCargo = tem_coluna('ipa_funcionarios', 'cargo');
            $area = limpar($data['area'] ?? '');
            $segmento = limpar($data['segmento'] ?? '');
            $obs = mb_substr(trim((string)($data['obs'] ?? '')), 0, 500);
            $segId = null;
            if (migr_segmentos() && !empty($data['segmento_id'])) {
                $st = db()->prepare('SELECT id, nome FROM ipa_segmentos WHERE id = ? AND excluido_em IS NULL');
                $st->execute([(int)$data['segmento_id']]);
                if ($sg = $st->fetch()) { $segId = (int)$sg['id']; $segmento = (string)$sg['nome']; }
            }
            if (mb_strlen($nome) < 2 || $funcao === '' || $area === '' || $segmento === '') {
                out(['ok' => false, 'code' => 'dados_invalidos', 'dica' => 'Preencha nome, segmento, função e área de atuação.']);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) out(['ok' => false, 'code' => 'email_invalido', 'dica' => 'E-mail inválido.']);
            try {
                $st = db()->prepare('UPDATE ipa_funcionarios SET nome = ?, email = ?, funcao = ?, area_atuacao = ?, segmento = ?, obs = ?' .
                                    (migr_segmentos() ? ', segmento_id = ?' : '') . ($temCargo ? ', cargo = ?' : '') . ' WHERE id = ? AND empresa_id = ?');
                $p = [$nome, $email, $funcao, $area, $segmento, $obs];
                if (migr_segmentos()) $p[] = $segId;
                if ($temCargo) $p[] = $cargo;
                $p[] = (int)($data['id'] ?? 0); $p[] = $empresaId;
                $st->execute($p);
            } catch (PDOException $e) {
                out(['ok' => false, 'code' => 'email_repetido', 'dica' => 'Já existe um funcionário com este e-mail nesta empresa.']);
            }
            out(['ok' => true]);
        }

        /* excluir/restaurar funcionário: os registros de IPA dele acompanham */
        if ($action === 'func_excluir' || $action === 'func_restaurar') {
            exigir_admin(); $exigirMigr();
            $id = (int)($data['id'] ?? 0);
            $st = db()->prepare('SELECT excluido_em FROM ipa_funcionarios WHERE id = ? AND empresa_id = ?');
            $st->execute([$id, $empresaId]);
            $atual = $st->fetch();
            if (!$atual) out(['ok' => false, 'code' => 'nao_encontrado']);
            db()->beginTransaction();
            if ($action === 'func_excluir' && empty($atual['excluido_em'])) {
                $agora = gmdate('Y-m-d H:i:s');
                db()->prepare('UPDATE ipa_funcionarios SET excluido_em = ? WHERE id = ?')->execute([$agora, $id]);
                db()->prepare('UPDATE ipa_respostas SET excluido_em = ? WHERE funcionario_id = ? AND excluido_em IS NULL')->execute([$agora, $id]);
            } elseif ($action === 'func_restaurar' && !empty($atual['excluido_em'])) {
                db()->prepare('UPDATE ipa_respostas SET excluido_em = NULL WHERE funcionario_id = ? AND excluido_em = ?')->execute([$id, $atual['excluido_em']]);
                db()->prepare('UPDATE ipa_funcionarios SET excluido_em = NULL WHERE id = ?')->execute([$id]);
            }
            db()->commit();
            out(['ok' => true]);
        }

        if ($action === 'func_toggle') {
            $st = db()->prepare('UPDATE ipa_funcionarios SET ativo = ? WHERE id = ? AND empresa_id = ?');
            $st->execute([(int)!empty($data['ativo']), (int)($data['id'] ?? 0), $empresaId]);
            out(['ok' => true]);
        }

        /* convites com o link pessoal: individual, por área, por segmento ou todos */
        if ($action === 'func_convite') {
            $tipo = (string)($data['tipo'] ?? '');
            $base = "SELECT f.nome, f.email, f.codigo, f.area_atuacao, f.segmento, e.nome AS organizacao
                     FROM ipa_funcionarios f JOIN ipa_empresas e ON e.id = f.empresa_id
                     WHERE f.empresa_id = ? AND f.ativo = 1" . ativos('f');
            $params = [$empresaId];
            if ($tipo === 'individual') { $base .= ' AND f.id = ?'; $params[] = (int)($data['id'] ?? 0); }
            elseif ($tipo === 'area') { $base .= ' AND f.area_atuacao = ?'; $params[] = limpar($data['valor'] ?? ''); }
            elseif ($tipo === 'segmento') { $base .= ' AND f.segmento = ?'; $params[] = limpar($data['valor'] ?? ''); }
            elseif ($tipo !== 'todos') out(['ok' => false, 'code' => 'tipo_invalido']);
            $st = db()->prepare($base);
            $st->execute($params);
            $destinos = $st->fetchAll();
            if (!$destinos) out(['ok' => false, 'code' => 'sem_destinatarios', 'dica' => 'Nenhum funcionário ativo encontrado para esse filtro.']);
            n8n_disparar('convite_ipa', 'Convite: seu diagnóstico IPA — Perfil de Atendimento',
                array_map('email_convite', $destinos), $tipo, limpar($data['valor'] ?? ''));
        }

        /* relatório completo por e-mail, enviado pelo responsável quando decidir */
        if ($action === 'func_relatorio') {
            $st = db()->prepare(
                "SELECT f.nome, f.email, f.area_atuacao, f.segmento, e.nome AS organizacao,
                        (SELECT r.token FROM ipa_respostas r WHERE r.funcionario_id = f.id AND r.relatorio IS NOT NULL AND r.relatorio <> ''" . ativos('r') . "
                          ORDER BY r.criado_em DESC LIMIT 1) AS token_rel
                 FROM ipa_funcionarios f JOIN ipa_empresas e ON e.id = f.empresa_id
                 WHERE f.id = ? AND f.empresa_id = ?" . ativos('f') . " LIMIT 1");
            $st->execute([(int)($data['id'] ?? 0), $empresaId]);
            $f2 = $st->fetch();
            if (!$f2) out(['ok' => false, 'code' => 'nao_encontrado']);
            if (empty($f2['token_rel'])) out(['ok' => false, 'code' => 'sem_relatorio',
                'dica' => 'O relatório completo deste funcionário ainda não foi arquivado — ele precisa concluir o preenchimento do IPA.']);
            $envio = n8n_post('relatorio_ipa', 'Seu Relatório IPA completo — Perfil de Atendimento',
                [email_relatorio($f2, $f2['token_rel'])], 'individual', '');
            if (!empty($envio['ok'])) {
                db()->prepare('UPDATE ipa_respostas SET rel_email_em = ? WHERE token = ?')
                    ->execute([gmdate('Y-m-d H:i:s'), $f2['token_rel']]);
            }
            out($envio);
        }

        /* forma de entrega do relatório completo desta empresa */
        $migracaoPrazo = ['ok' => false, 'code' => 'migracao_pendente',
                          'dica' => 'A entrega no prazo ainda não foi ativada neste ambiente. Fale com o administrador do sistema.'];
        $diasPedidos = function () use ($data): int {
            $d = (string)($data['dias'] ?? '');
            if (!preg_match('/^\d{1,3}$/', $d) || (int)$d < 1 || (int)$d > ENTREGA_DIAS_MAX) {
                out(['ok' => false, 'code' => 'dias_invalidos',
                     'dica' => 'Informe o prazo em dias: um número inteiro de 1 a ' . ENTREGA_DIAS_MAX . '.']);
            }
            return (int)$d;
        };

        /* antes de gravar a entrega no prazo: quantos relatórios já concluídos
           passariam do prazo e seriam enviados na próxima verificação */
        if ($action === 'entrega_previa') {
            if (!migr_entrega()) out($migracaoPrazo);
            $dias = $diasPedidos();
            $v = entrega_vencidos($empresaId, $dias);
            out(['ok' => true, 'dias' => $dias, 'vencidos' => count($v),
                 'nomes' => array_slice(array_map(function ($l) { return (string)$l['nome']; }, $v), 0, 10)]);
        }

        if ($action === 'entrega_set') {
            $v = (string)($data['rel_envio'] ?? '');
            if (!in_array($v, ENTREGA_MODOS, true)) out(['ok' => false, 'code' => 'valor_invalido']);
            $dias = 0;
            if ($v === 'prazo') {
                if (!migr_entrega()) out($migracaoPrazo);
                $dias = $diasPedidos();
            }
            try {
                if ($v === 'prazo') {
                    $st = db()->prepare('UPDATE ipa_empresas SET rel_envio = ?, rel_envio_dias = ? WHERE id = ?');
                    $st->execute([$v, $dias, $empresaId]);
                    base_publica_guardar();           // endereço do sistema para os e-mails da tarefa agendada
                } else {
                    $st = db()->prepare('UPDATE ipa_empresas SET rel_envio = ? WHERE id = ?');
                    $st->execute([$v, $empresaId]);
                }
            } catch (Throwable $e) { out($migracao); }
            $resp = ['ok' => true, 'rel_envio' => $v, 'rel_envio_dias' => $dias];
            if ($v === 'prazo') {
                /* os que já cumpriram o prazo saem agora, depois de a tela ser respondida */
                $resp['vencidos'] = count(entrega_vencidos($empresaId, $dias));
                if ($resp['vencidos'] > 0) {
                    ativ_concluir($resp);
                    responder_e_seguir($resp);
                    try { entrega_enviar_vencidos($empresaId, 200); } catch (Throwable $e) {}
                    exit;
                }
            }
            out($resp);
        }
    }

    /* ===== REGISTROS DE IPA: o administrador pode corrigir a identificação
       (nome e função) e excluir/restaurar. As respostas e as pontuações nunca
       são alteradas. ===== */
    if ($action === 'resposta_update') {
        exigir_admin(); exigir_csrf($data);
        $nome = limpar($data['nome'] ?? '');
        $funcao = limpar($data['funcao'] ?? '');
        if (mb_strlen($nome) < 2 || $funcao === '') out(['ok' => false, 'code' => 'dados_invalidos', 'dica' => 'Informe o nome e a função.']);
        $st = db()->prepare('UPDATE ipa_respostas SET nome = ?, funcao = ? WHERE id = ?');
        $st->execute([$nome, $funcao, (int)($data['id'] ?? 0)]);
        out(['ok' => true]);
    }
    if ($action === 'resposta_excluir' || $action === 'resposta_restaurar') {
        exigir_admin(); exigir_csrf($data); $exigirMigr();
        $st = db()->prepare('UPDATE ipa_respostas SET excluido_em = ? WHERE id = ?');
        $st->execute([$action === 'resposta_excluir' ? gmdate('Y-m-d H:i:s') : null, (int)($data['id'] ?? 0)]);
        out(['ok' => true]);
    }

    /* ===== AVALIAÇÕES 360° (somente administrador) =====
       Lista as avaliações de uma empresa e permite excluir/restaurar. A
       avaliação é anônima: nenhum dado de quem avaliou é guardado ou exibido. */
    if ($action === 'aval360_list') {
        exigir_admin();
        $empresaId = (int)($data['empresa_id'] ?? 0);
        $tem = tem_coluna('ipa_360', 'excluido_em');
        $st = db()->prepare('SELECT id, criado_em AS data, avaliado, relacao, score_a AS A, score_c AS C, score_p AS P, score_e AS E' .
                            ($tem ? ', excluido_em' : '') . ' FROM ipa_360 WHERE empresa_id = ? ORDER BY avaliado, criado_em');
        $st->execute([$empresaId]);
        $rows = []; $excluidas = [];
        foreach ($st->fetchAll() as $a) {
            $a['id'] = (int)$a['id'];
            foreach (['A', 'C', 'P', 'E'] as $k) $a[$k] = (int)$a[$k];
            if ($tem && !empty($a['excluido_em'])) $excluidas[] = $a; else $rows[] = $a;
        }
        out(['ok' => true, 'rows' => $rows, 'excluidas' => $excluidas, 'pode_excluir' => $tem]);
    }
    if ($action === 'aval360_excluir' || $action === 'aval360_restaurar') {
        exigir_admin(); exigir_csrf($data);
        if (!tem_coluna('ipa_360', 'excluido_em')) {
            out(['ok' => false, 'code' => 'migracao_pendente', 'dica' => 'Importe de novo o arquivo api/migracao-segmentos.sql no phpMyAdmin para ativar a exclusão de avaliações 360°.']);
        }
        $st = db()->prepare('UPDATE ipa_360 SET excluido_em = ? WHERE id = ?');
        $st->execute([$action === 'aval360_excluir' ? gmdate('Y-m-d H:i:s') : null, (int)($data['id'] ?? 0)]);
        out(['ok' => true]);
    }

    /* ===== SEGMENTOS E FUNÇÕES (catálogo do administrador) ===== */
    if ($action === 'segmento_list') {
        exigir_admin(); $exigirMigr();
        out(['ok' => true, 'rows' => catalogo_segmentos(false), 'excluidos' => catalogo_segmentos(true)]);
    }
    if ($action === 'segmento_salvar') {            // cria (sem id) ou renomeia (com id)
        exigir_admin(); exigir_csrf($data); $exigirMigr();
        $nome = limpar($data['nome'] ?? '');
        $id = (int)($data['id'] ?? 0);
        if (mb_strlen($nome) < 2) out(['ok' => false, 'code' => 'nome_invalido', 'dica' => 'Informe o nome do segmento.']);
        try {
            if ($id > 0) {
                db()->prepare('UPDATE ipa_segmentos SET nome = ? WHERE id = ?')->execute([$nome, $id]);
                /* o nome também fica gravado no cadastro dos funcionários: acompanha a troca */
                db()->prepare('UPDATE ipa_funcionarios SET segmento = ? WHERE segmento_id = ?')->execute([$nome, $id]);
            } else {
                db()->prepare('INSERT INTO ipa_segmentos (nome) VALUES (?)')->execute([$nome]);
                $id = (int)db()->lastInsertId();
            }
        } catch (PDOException $e) {
            out(['ok' => false, 'code' => 'nome_repetido', 'dica' => 'Já existe um segmento com este nome (confira também os excluídos).']);
        }
        out(['ok' => true, 'id' => $id]);
    }
    if ($action === 'segmento_excluir' || $action === 'segmento_restaurar') {
        exigir_admin(); exigir_csrf($data); $exigirMigr();
        $st = db()->prepare('UPDATE ipa_segmentos SET excluido_em = ? WHERE id = ?');
        $st->execute([$action === 'segmento_excluir' ? gmdate('Y-m-d H:i:s') : null, (int)($data['id'] ?? 0)]);
        out(['ok' => true]);
    }
    if ($action === 'funcao_salvar') {              // cria (sem id) ou renomeia (com id)
        exigir_admin(); exigir_csrf($data); $exigirMigr();
        $nome = limpar($data['nome'] ?? '');
        $id = (int)($data['id'] ?? 0);
        $segId = $segmentoValido($data['segmento_id'] ?? 0);
        if (mb_strlen($nome) < 2) out(['ok' => false, 'code' => 'nome_invalido', 'dica' => 'Informe o nome da função.']);
        try {
            if ($id > 0) {
                db()->prepare('UPDATE ipa_segmento_funcoes SET nome = ? WHERE id = ?')->execute([$nome, $id]);
            } else {
                if (!$segId) out(['ok' => false, 'code' => 'segmento_invalido']);
                $st = db()->prepare('SELECT id FROM ipa_segmento_funcoes WHERE segmento_id = ? AND nome = ?');
                $st->execute([$segId, $nome]);
                if ($jaTem = $st->fetchColumn()) {       // já existia (talvez excluída): volta a valer
                    db()->prepare('UPDATE ipa_segmento_funcoes SET excluido_em = NULL WHERE id = ?')->execute([(int)$jaTem]);
                } else {
                    db()->prepare('INSERT INTO ipa_segmento_funcoes (segmento_id, nome) VALUES (?, ?)')->execute([$segId, $nome]);
                }
            }
        } catch (PDOException $e) {
            out(['ok' => false, 'code' => 'nome_repetido', 'dica' => 'Já existe uma função com este nome neste segmento.']);
        }
        out(['ok' => true]);
    }
    if ($action === 'funcao_excluir') {
        exigir_admin(); exigir_csrf($data); $exigirMigr();
        db()->prepare('UPDATE ipa_segmento_funcoes SET excluido_em = ? WHERE id = ?')->execute([gmdate('Y-m-d H:i:s'), (int)($data['id'] ?? 0)]);
        out(['ok' => true]);
    }

    /* ===== CONFIGURAÇÕES GERAIS: tempo de espera para um novo preenchimento ===== */
    if ($action === 'config_get') {
        exigir_admin();
        $e = espera_config();
        out(['ok' => true, 'espera_valor' => $e['valor'], 'espera_unidade' => $e['unidade'], 'migracao_segmentos' => migr_segmentos()]);
    }
    if ($action === 'config_set') {
        exigir_admin(); exigir_csrf($data); $exigirMigr();
        $valor = (int)($data['espera_valor'] ?? -1);
        $unidade = (string)($data['espera_unidade'] ?? '');
        if ($valor < 0 || $valor > 999 || !isset(ESPERA_UNIDADES[$unidade])) {
            out(['ok' => false, 'code' => 'valor_invalido', 'dica' => 'Informe um número de 0 a 999 e a unidade (dias, semanas, meses ou anos).']);
        }
        cfg_set('espera_valor', (string)$valor);
        cfg_set('espera_unidade', $unidade);
        out(['ok' => true, 'texto' => espera_config()['texto']]);
    }

    /* =====================================================================
       PALAVRAS DO INSTRUMENTO (somente administrador)
       Núcleo Duro (comum) e Núcleo Específico por segmento. A estrutura é
       fixa — 3 palavras por estilo em cada momento, 36 no total — e por isso
       o cálculo não muda; o que se define é quantas das 3 são do Núcleo Duro.
       ===================================================================== */
    if (strpos($action, 'palavra') === 0) {
        exigir_admin();
        if (!pal_disponivel()) out(['ok' => false, 'code' => 'migracao_pendente',
            'dica' => 'Importe o arquivo api/migracao-administracao.sql no phpMyAdmin para ativar o cadastro de palavras.']);
        $k = pal_nd();
        $agora = gmdate('Y-m-d H:i:s');
        $linhaPublica = function (array $l): array {
            return ['id' => $l['id'], 'codigo' => $l['codigo'], 'grupo' => $l['grupo'], 'segmento_id' => $l['segmento_id'],
                    'quadro' => $l['quadro'], 'estilo' => $l['estilo'], 'ordem' => $l['ordem'], 'palavra' => $l['palavra'],
                    'significado' => $l['significado'], 'risco' => $l['risco'], 'uso_baixo' => $l['uso_baixo'], 'uso_alto' => $l['uso_alto'],
                    'frase' => $l['frase'], 'moderar' => $l['moderar'], 'fortalecer' => $l['fortalecer']];
        };
        $segValido = function ($id): int {                   // 0 = conjunto padrão
            $id = (int)$id;
            if ($id <= 0) return 0;
            $st = db()->prepare('SELECT id FROM ipa_segmentos WHERE id = ? AND excluido_em IS NULL');
            $st->execute([$id]);
            if (!$st->fetchColumn()) out(['ok' => false, 'code' => 'segmento_invalido', 'dica' => 'Segmento não encontrado.']);
            return $id;
        };

        if ($action === 'palavra_list') {
            $seg = migr_segmentos() ? $segValido($data['segmento_id'] ?? 0) : 0;
            $nd = []; $ne = [];
            foreach (pal_linhas() as $l) {
                if ($l['grupo'] === 'ND') $nd[] = $linhaPublica($l);
                elseif ($l['segmento_id'] === $seg) $ne[] = $linhaPublica($l);
            }
            $segs = [];
            if (migr_segmentos()) {
                foreach (catalogo_segmentos(false) as $sg) {
                    $segs[] = ['id' => $sg['id'], 'nome' => $sg['nome'], 'palavras' => count(pal_do_grupo('NE', $sg['id'])),
                               'proprio' => pal_segmento_proprio($sg['id'], $k)];
                }
            }
            out(['ok' => true, 'nd_por_estilo' => $k, 'totais' => ['nd' => 12 * $k, 'ne' => 12 * (3 - $k), 'total' => 36],
                 'segmento_id' => $seg, 'segmentos' => $segs, 'nd' => $nd, 'ne' => $ne,
                 'faltas' => $seg > 0 ? pal_faltas('NE', $seg, $k) : [],
                 'proprio' => $seg > 0 ? pal_segmento_proprio($seg, $k) : true]);
        }

        exigir_csrf($data);

        /* quantas palavras do Núcleo Duro por estilo em cada momento (0 a 3) */
        if ($action === 'palavras_qtd') {
            $novo = (int)($data['nd'] ?? -1);
            if ($novo < 0 || $novo > 3) out(['ok' => false, 'code' => 'valor_invalido', 'dica' => 'Escolha de 0 a 3 palavras do Núcleo Duro por estilo.']);
            $faltas = array_merge(
                array_map(function ($f) { return 'Núcleo Duro — ' . $f; }, pal_faltas('ND', 0, $novo)),
                array_map(function ($f) { return 'Núcleo Específico (conjunto padrão) — ' . $f; }, pal_faltas('NE', 0, $novo)));
            if ($faltas) out(['ok' => false, 'code' => 'faltam_palavras', 'faltas' => $faltas,
                'dica' => 'Antes de mudar a quantidade, cadastre as palavras que passarão a ser usadas (' . count($faltas) . ' em falta).']);
            cfg_set('palavras_nd', (string)$novo);
            out(['ok' => true, 'nd_por_estilo' => $novo, 'antes' => $k]);
        }

        /* começa o Núcleo Específico de um segmento a partir do conjunto padrão */
        if ($action === 'palavras_copiar') {
            $seg = $segValido($data['segmento_id'] ?? 0);
            if ($seg <= 0) out(['ok' => false, 'code' => 'segmento_invalido', 'dica' => 'Escolha um segmento.']);
            if (pal_do_grupo('NE', $seg)) out(['ok' => false, 'code' => 'ja_tem_palavras', 'dica' => 'Este segmento já tem palavras cadastradas.']);
            $ins = db()->prepare('INSERT INTO ipa_palavras (criado_em, codigo, grupo, segmento_id, quadro, estilo, ordem, palavra, significado, risco, uso_baixo, uso_alto, frase, moderar, fortalecer)
                                  VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            db()->beginTransaction();
            $n = 0;
            foreach (pal_do_grupo('NE', 0) as $l) {
                $ins->execute([$agora, pal_novo_codigo($l['quadro'], $l['palavra']), 'NE', $seg, $l['quadro'], $l['estilo'], $l['ordem'], $l['palavra'],
                               $l['significado'], $l['risco'], $l['uso_baixo'], $l['uso_alto'], $l['frase'], $l['moderar'], $l['fortalecer']]);
                $n++;
            }
            db()->commit();
            out(['ok' => true, 'copiadas' => $n]);
        }

        /* o segmento volta a usar o conjunto padrão: as palavras próprias são retiradas (ficam no histórico) */
        if ($action === 'palavras_padrao') {
            $seg = $segValido($data['segmento_id'] ?? 0);
            if ($seg <= 0) out(['ok' => false, 'code' => 'segmento_invalido', 'dica' => 'Escolha um segmento.']);
            $st = db()->prepare("UPDATE ipa_palavras SET excluido_em = ? WHERE grupo = 'NE' AND segmento_id = ? AND excluido_em IS NULL");
            $st->execute([$agora, $seg]);
            out(['ok' => true, 'retiradas' => $st->rowCount()]);
        }

        if ($action === 'palavra_salvar') {
            $id = (int)($data['id'] ?? 0);
            $atual = null;
            if ($id > 0) {
                $st = db()->prepare('SELECT * FROM ipa_palavras WHERE id = ? AND excluido_em IS NULL');
                $st->execute([$id]);
                $atual = $st->fetch();
                if (!$atual) out(['ok' => false, 'code' => 'nao_encontrado', 'dica' => 'Esta palavra já foi substituída. Atualize a página.']);
                $grupo = $atual['grupo']; $seg = (int)$atual['segmento_id'];
                $quadro = (int)$atual['quadro']; $estilo = $atual['estilo']; $ordem = (int)$atual['ordem'];
            } else {
                $grupo = (string)($data['grupo'] ?? '');
                $quadro = (int)($data['quadro'] ?? 0); $estilo = (string)($data['estilo'] ?? ''); $ordem = (int)($data['ordem'] ?? 0);
                if (!in_array($grupo, ['ND', 'NE'], true) || !isset(PAL_MOMENTOS[$quadro]) || !in_array($estilo, PAL_ESTILOS, true) || $ordem < 1 || $ordem > 3) {
                    out(['ok' => false, 'code' => 'posicao_invalida']);
                }
                $seg = $grupo === 'NE' ? $segValido($data['segmento_id'] ?? 0) : 0;
                if (isset(pal_do_grupo($grupo, $seg)["$quadro|$estilo|$ordem"])) {
                    out(['ok' => false, 'code' => 'posicao_ocupada', 'dica' => 'Já existe uma palavra nesta posição. Atualize a página.']);
                }
            }
            /* textos: todos obrigatórios, porque todos aparecem no relatório */
            $t = [];
            foreach (PAL_TEXTOS as $campo => [$nomeCampo, $max]) {
                $v = trim(preg_replace('/\s+/u', ' ', (string)($data[$campo] ?? '')));
                if ($v === '') out(['ok' => false, 'code' => 'dados_invalidos', 'dica' => 'Preencha o campo "' . $nomeCampo . '". Todos os textos aparecem no relatório.']);
                if (mb_strlen($v) > $max) out(['ok' => false, 'code' => 'dados_invalidos', 'dica' => 'O campo "' . $nomeCampo . '" aceita até ' . $max . ' caracteres.']);
                $t[$campo] = $v;
            }
            $t['palavra'] = mb_strtoupper($t['palavra']);
            /* a mesma palavra não pode aparecer duas vezes no mesmo momento do questionário */
            foreach (pal_linhas() as $l) {
                if ($l['quadro'] !== $quadro || $l['id'] === $id || mb_strtoupper($l['palavra']) !== $t['palavra']) continue;
                $junto = $grupo === 'ND' || $l['grupo'] === 'ND' || $l['segmento_id'] === $seg;      // podem cair no mesmo questionário?
                if ($junto) out(['ok' => false, 'code' => 'palavra_repetida',
                    'dica' => 'A palavra "' . $t['palavra'] . '" já está neste momento do atendimento (' . PAL_NOMES_ESTILO[$l['estilo']] . ', ' . ($l['grupo'] === 'ND' ? 'Núcleo Duro' : 'Núcleo Específico') . ').']);
            }
            $substituida = false;
            if ($atual && mb_strtoupper($atual['palavra']) === $t['palavra']) {
                /* mesma palavra: só os textos mudam; o código continua o mesmo */
                $st = db()->prepare('UPDATE ipa_palavras SET atualizado_em = ?, significado = ?, risco = ?, uso_baixo = ?, uso_alto = ?, frase = ?, moderar = ?, fortalecer = ? WHERE id = ?');
                $st->execute([$agora, $t['significado'], $t['risco'], $t['uso_baixo'], $t['uso_alto'], $t['frase'], $t['moderar'], $t['fortalecer'], $id]);
                $novoId = $id; $codigo = $atual['codigo'];
            } else {
                /* palavra nova na posição: a anterior é retirada (fica no histórico das
                   respostas já dadas) e a nova entra com um código próprio */
                db()->beginTransaction();
                if ($atual) { db()->prepare('UPDATE ipa_palavras SET excluido_em = ? WHERE id = ?')->execute([$agora, $id]); $substituida = true; }
                $codigo = pal_novo_codigo($quadro, $t['palavra']);
                $st = db()->prepare('INSERT INTO ipa_palavras (criado_em, codigo, grupo, segmento_id, quadro, estilo, ordem, palavra, significado, risco, uso_baixo, uso_alto, frase, moderar, fortalecer)
                                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $st->execute([$agora, $codigo, $grupo, $seg, $quadro, $estilo, $ordem, $t['palavra'], $t['significado'], $t['risco'],
                              $t['uso_baixo'], $t['uso_alto'], $t['frase'], $t['moderar'], $t['fortalecer']]);
                $novoId = (int)db()->lastInsertId();
                db()->commit();
            }
            out(['ok' => true, 'id' => $novoId, 'codigo' => $codigo, 'substituida' => $substituida]);
        }

        /* retirar uma palavra: só as do Núcleo Específico de um segmento (que então
           volta ao conjunto padrão) e as de reserva; as da matriz em uso só podem
           ser alteradas ou substituídas */
        if ($action === 'palavra_excluir') {
            $st = db()->prepare('SELECT * FROM ipa_palavras WHERE id = ? AND excluido_em IS NULL');
            $st->execute([(int)($data['id'] ?? 0)]);
            $l = $st->fetch();
            if (!$l) out(['ok' => false, 'code' => 'nao_encontrado']);
            $emUso = (int)$l['ordem'] <= ($l['grupo'] === 'ND' ? $k : 3 - $k);
            if ($emUso && (int)$l['segmento_id'] === 0) out(['ok' => false, 'code' => 'posicao_obrigatoria',
                'dica' => 'Esta palavra faz parte da matriz em uso: ela pode ser alterada ou substituída, mas não retirada.']);
            db()->prepare('UPDATE ipa_palavras SET excluido_em = ? WHERE id = ?')->execute([$agora, (int)$l['id']]);
            out(['ok' => true]);
        }
    }

    /* ===== REGISTRO DE ATIVIDADES (somente administrador; só leitura) =====
       Filtros: período (datas no horário de Brasília), quem fez, categoria,
       empresa e texto livre. Não existe ação que altere ou apague o registro. */
    if ($action === 'atividade_list') {
        exigir_admin();
        if (!ativ_disponivel()) out(['ok' => false, 'code' => 'migracao_pendente',
            'dica' => 'Importe o arquivo api/migracao-administracao.sql no phpMyAdmin para ativar o registro de atividades.']);
        $br = new DateTimeZone('America/Sao_Paulo'); $utc = new DateTimeZone('UTC');
        $where = []; $p = [];
        foreach (['de' => ['>=', '00:00:00'], 'ate' => ['<=', '23:59:59']] as $k => [$op, $hora]) {
            $d = (string)($data[$k] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                $dt = new DateTime($d . ' ' . $hora, $br);
                $where[] = "criado_em {$op} ?"; $p[] = $dt->setTimezone($utc)->format('Y-m-d H:i:s');
            }
        }
        $quem = limpar($data['quem'] ?? '');
        if ($quem !== '') { $where[] = 'ator_nome LIKE ?'; $p[] = '%' . $quem . '%'; }
        $cat = limpar($data['categoria'] ?? '');
        if ($cat !== '') { $where[] = 'categoria = ?'; $p[] = $cat; }
        $emp = (int)($data['empresa_id'] ?? 0);
        if ($emp > 0) { $where[] = 'empresa_id = ?'; $p[] = $emp; }
        $txt = limpar($data['texto'] ?? '');
        if ($txt !== '') { $where[] = '(acao LIKE ? OR alvo LIKE ? OR detalhe LIKE ?)'; array_push($p, "%{$txt}%", "%{$txt}%", "%{$txt}%"); }
        $w = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

        $st = db()->prepare('SELECT COUNT(*) FROM ipa_atividades' . $w);
        $st->execute($p);
        $total = (int)$st->fetchColumn();
        $porPagina = !empty($data['exportar']) ? 5000 : 100;
        $pagina = max(1, (int)($data['pagina'] ?? 1));
        $st = db()->prepare('SELECT id, criado_em, ator_tipo, ator_nome, empresa_nome, categoria, acao, alvo, detalhe, ip
                             FROM ipa_atividades' . $w . ' ORDER BY id DESC LIMIT ' . $porPagina . ' OFFSET ' . (($pagina - 1) * $porPagina));
        $st->execute($p);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['quando'] = (new DateTime($r['criado_em'], $utc))->setTimezone($br)->format('d/m/Y H:i:s');
            unset($r['criado_em']);
        }
        unset($r);
        $cats = array_values(array_unique(array_merge(array_map(function ($x) { return $x[0]; }, ATIVIDADES), ['Textos e documentos'])));
        sort($cats);
        out(['ok' => true, 'rows' => $rows, 'total' => $total, 'pagina' => $pagina, 'por_pagina' => $porPagina, 'categorias' => $cats]);
    }

    /* ===== TEXTOS FIXOS ALTERADOS: leitura para as telas (administrador ou responsável logado) ===== */
    if ($action === 'textos') {
        if (!e_admin() && empty($_SESSION['gestor_id'])) out(['ok' => false, 'code' => 'nao_autorizado'], 401);
        out(['ok' => true, 'textos' => (object)cont_textos()]);
    }

    /* =====================================================================
       TEXTOS E DOCUMENTOS (somente administrador)
       doc_*   — documentos de referência que a IA consulta (síntese, um por
                 estilo e mudança comportamental): ver, enviar novo, histórico
                 e volta ao original.
       texto_* — textos fixos do relatório (descrições dos estilos, nomes das
                 classificações, momentos e nome do instrumento).
       Cada publicação é uma versão guardada; nada é apagado. O cálculo e as
       regras editoriais da IA (tom condicional, positivo antes do negativo)
       não passam por aqui.
       ===================================================================== */
    if (strpos($action, 'doc_') === 0 || strpos($action, 'texto_') === 0) {
        exigir_admin();
        if (!cont_disponivel()) out(['ok' => false, 'code' => 'migracao_pendente',
            'dica' => 'Importe de novo o arquivo api/migracao-administracao.sql no phpMyAdmin para ativar os textos e documentos.']);
        $autor = (string)(ativ_ator()['nome'] ?? '');
        $quando = function (?string $utc): string {
            if (!$utc) return '';
            return (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i');
        };
        $mil = function (int $n): string { return number_format($n, 0, ',', '.') . ' caracteres'; };
        $versao = function (string $tipo, string $chave, int $id): ?array {
            $st = db()->prepare('SELECT id, criado_em, conteudo, arquivo, autor, ativo FROM ipa_conteudos WHERE id = ? AND tipo = ? AND chave = ?');
            $st->execute([$id, $tipo, $chave]);
            return $st->fetch(PDO::FETCH_ASSOC) ?: null;
        };
        $historico = function (string $tipo, string $chave, bool $comConteudo) use ($quando): array {
            $st = db()->prepare('SELECT id, criado_em, conteudo, arquivo, autor, ativo FROM ipa_conteudos
                                 WHERE tipo = ? AND chave = ? ORDER BY id DESC LIMIT 40');
            $st->execute([$tipo, $chave]);
            $v = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $l) {
                $item = ['id' => (int)$l['id'], 'quando' => $quando($l['criado_em']), 'autor' => (string)$l['autor'],
                         'arquivo' => (string)($l['arquivo'] ?? ''), 'caracteres' => mb_strlen((string)$l['conteudo']), 'em_uso' => (int)$l['ativo'] === 1];
                if ($comConteudo) $item['conteudo'] = (string)$l['conteudo'];
                $v[] = $item;
            }
            return $v;
        };

        /* ---------- documentos de referência da IA ---------- */
        if (strpos($action, 'doc_') === 0) {
            $chave = (string)($data['chave'] ?? '');
            if ($action !== 'doc_list' && !isset(CONT_DOCS[$chave])) out(['ok' => false, 'code' => 'documento_invalido', 'dica' => 'Documento não encontrado.']);

            if ($action === 'doc_list') {
                $ativos = cont_ativos('doc');
                $docs = [];
                foreach (CONT_DOCS as $k => [$nome, , $uso]) {
                    $a = $ativos[$k] ?? null;
                    $docs[] = ['chave' => $k, 'nome' => $nome, 'uso' => $uso, 'publicado' => (bool)$a,
                               'quando' => $a ? $quando($a['criado_em']) : '', 'autor' => $a ? (string)$a['autor'] : '',
                               'arquivo' => $a ? (string)($a['arquivo'] ?? '') : '',
                               'caracteres' => mb_strlen(cont_doc($k)), 'caracteres_original' => mb_strlen(cont_doc_original($k))];
                }
                out(['ok' => true, 'docs' => $docs, 'leitor_word' => class_exists('ZipArchive')]);
            }
            if ($action === 'doc_ver') {
                $id = isset($data['id']) ? (int)$data['id'] : -1;          // -1 = em uso; 0 = original; >0 = versão do histórico
                if ($id > 0) {
                    $v = $versao('doc', $chave, $id);
                    if (!$v) out(['ok' => false, 'code' => 'versao_invalida', 'dica' => 'Versão não encontrada.']);
                    out(['ok' => true, 'nome' => CONT_DOCS[$chave][0], 'conteudo' => (string)$v['conteudo'],
                         'origem' => 'Versão de ' . $quando($v['criado_em']) . ($v['autor'] !== '' ? ' — ' . $v['autor'] : '')]);
                }
                $a = $id === 0 ? null : (cont_ativos('doc')[$chave] ?? null);
                out(['ok' => true, 'nome' => CONT_DOCS[$chave][0], 'conteudo' => $a ? (string)$a['conteudo'] : cont_doc_original($chave),
                     'origem' => $a ? 'Em uso — publicado em ' . $quando($a['criado_em']) . ($a['autor'] !== '' ? ' por ' . $a['autor'] : '')
                                    : ($id === 0 ? 'Original do sistema' : 'Em uso — original do sistema')]);
            }
            if ($action === 'doc_historico') {
                out(['ok' => true, 'nome' => CONT_DOCS[$chave][0], 'versoes' => $historico('doc', $chave, false),
                     'original_em_uso' => !isset(cont_ativos('doc')[$chave]), 'caracteres_original' => mb_strlen(cont_doc_original($chave))]);
            }
            if ($action === 'doc_ler') {                                   // só lê o arquivo e devolve o texto: nada é gravado
                exigir_csrf($data);
                $nome = mb_substr(basename(str_replace('\\', '/', (string)($data['nome'] ?? ''))), 0, 190);
                $bin = base64_decode((string)($data['base64'] ?? ''), true);
                if ($bin === false) out(['ok' => false, 'code' => 'arquivo_invalido', 'dica' => 'Não foi possível receber o arquivo. Tente de novo.']);
                [$texto, $erro] = cont_ler_arquivo($nome, $bin);
                if ($erro !== '') out(['ok' => false, 'code' => 'arquivo_invalido', 'dica' => $erro]);
                if (mb_strlen($texto) < CONT_DOC_MIN) out(['ok' => false, 'code' => 'documento_curto',
                    'dica' => 'O arquivo tem pouco texto (' . mb_strlen($texto) . ' caracteres). Confira se é o documento certo.']);
                out(['ok' => true, 'nome' => CONT_DOCS[$chave][0], 'arquivo' => $nome, 'texto' => $texto, 'caracteres' => mb_strlen($texto),
                     'caracteres_em_uso' => mb_strlen(cont_doc($chave)), 'limite' => CONT_DOC_MAX, 'alertas' => cont_alertas($texto)]);
            }
            if ($action === 'doc_publicar') {
                exigir_csrf($data);
                $texto = cont_normalizar_doc((string)($data['conteudo'] ?? ''));
                $n = mb_strlen($texto);
                if ($n < CONT_DOC_MIN) out(['ok' => false, 'code' => 'documento_curto', 'dica' => 'O texto está curto demais para um documento de referência (' . $n . ' caracteres).']);
                if ($n > CONT_DOC_MAX) out(['ok' => false, 'code' => 'documento_longo',
                    'dica' => 'O texto tem ' . $mil($n) . '; o limite é de ' . $mil(CONT_DOC_MAX) . '. Documentos muito longos deixam a análise lenta: envie só o que a IA precisa consultar.']);
                $alertas = cont_alertas($texto);
                if ($alertas && empty($data['ciente'])) out(['ok' => false, 'code' => 'conferir', 'alertas' => $alertas,
                    'dica' => 'O texto tem trechos que parecem informação interna. Confira e confirme antes de publicar.']);
                $antes = cont_doc($chave);
                if ($antes === $texto) out(['ok' => false, 'code' => 'sem_mudanca', 'dica' => 'Este texto é igual ao que já está em uso.']);
                $arquivo = mb_substr(basename(str_replace('\\', '/', (string)($data['arquivo'] ?? ''))), 0, 190);
                $id = cont_publicar('doc', $chave, $texto, $arquivo !== '' ? $arquivo : null, $autor);
                ativ_registrar('Textos e documentos', 'Publicou documento de referência da IA', CONT_DOCS[$chave][0],
                    ($arquivo !== '' ? 'arquivo: ' . $arquivo . '; ' : '') . $mil($n) . ' (antes: ' . $mil(mb_strlen($antes)) . ')'
                    . ($alertas ? '; publicado com aviso de conferência: ' . implode(', ', array_column($alertas, 'termo')) : ''));
                out(['ok' => true, 'id' => $id, 'caracteres' => $n]);
            }
            if ($action === 'doc_restaurar') {
                exigir_csrf($data);
                $id = (int)($data['id'] ?? 0);
                if ($id === 0) {
                    if (!cont_voltar_original('doc', $chave)) out(['ok' => false, 'code' => 'sem_mudanca', 'dica' => 'O original do sistema já é o documento em uso.']);
                    ativ_registrar('Textos e documentos', 'Voltou ao documento original da IA', CONT_DOCS[$chave][0], $mil(mb_strlen(cont_doc_original($chave))));
                    out(['ok' => true]);
                }
                $v = $versao('doc', $chave, $id);
                if (!$v) out(['ok' => false, 'code' => 'versao_invalida', 'dica' => 'Versão não encontrada.']);
                if ((int)$v['ativo'] === 1) out(['ok' => false, 'code' => 'sem_mudanca', 'dica' => 'Esta versão já é a que está em uso.']);
                $novo = cont_publicar('doc', $chave, (string)$v['conteudo'], $v['arquivo'] !== null ? (string)$v['arquivo'] : null, $autor);
                ativ_registrar('Textos e documentos', 'Voltou a usar uma versão anterior do documento da IA', CONT_DOCS[$chave][0],
                    'versão de ' . $quando($v['criado_em']) . ($v['autor'] !== '' ? ' (' . $v['autor'] . ')' : '') . '; ' . $mil(mb_strlen((string)$v['conteudo'])));
                out(['ok' => true, 'id' => $novo]);
            }
        }

        /* ---------- textos fixos do relatório ---------- */
        if ($action === 'texto_list') {
            $info = [];
            foreach (cont_ativos('texto') as $k => $l) {
                if (cont_texto_regra($k)) $info[$k] = ['quando' => $quando($l['criado_em']), 'autor' => (string)$l['autor']];
            }
            out(['ok' => true, 'textos' => (object)cont_textos(), 'info' => (object)$info]);
        }
        if ($action === 'texto_salvar') {
            exigir_csrf($data);
            $itens = is_array($data['itens'] ?? null) ? $data['itens'] : [];
            if (!$itens || count($itens) > 60) out(['ok' => false, 'code' => 'dados_invalidos']);
            $emUso = cont_textos();
            $mudancas = [];                                          // primeiro confere tudo; só depois grava
            foreach ($itens as $chave => $valor) {
                $chave = (string)$chave;
                $regra = cont_texto_regra($chave);
                if (!$regra || !is_string($valor)) out(['ok' => false, 'code' => 'texto_invalido', 'dica' => 'Texto não reconhecido: ' . mb_substr($chave, 0, 60)]);
                [$nome, $max, $linhas] = $regra;
                $v = cont_limpar($valor, $linhas);
                if (mb_strlen($v) > $max) out(['ok' => false, 'code' => 'texto_longo', 'campo' => $chave,
                    'dica' => $nome . ': o texto tem ' . mb_strlen($v) . ' caracteres; o limite é ' . $max . '.']);
                $atual = $emUso[$chave] ?? '';                      // '' = original do sistema
                if ($v !== $atual) $mudancas[$chave] = [$nome, $atual, $v];
            }
            foreach ($mudancas as $chave => [$nome, $atual, $v]) {
                if ($v === '') {
                    cont_voltar_original('texto', $chave);
                    ativ_registrar('Textos e documentos', 'Voltou ao texto original do relatório', $nome, 'antes: "' . ativ_curto($atual, 160) . '"');
                } else {
                    cont_publicar('texto', $chave, $v, null, $autor);
                    ativ_registrar('Textos e documentos', 'Alterou texto fixo do relatório', $nome,
                        '"' . ($atual !== '' ? ativ_curto($atual, 160) : '(texto original)') . '" → "' . ativ_curto($v, 160) . '"');
                }
            }
            out(['ok' => true, 'alterados' => count($mudancas)]);
        }
        if ($action === 'texto_historico' || $action === 'texto_restaurar') {
            $chave = (string)($data['chave'] ?? '');
            $regra = cont_texto_regra($chave);
            if (!$regra) out(['ok' => false, 'code' => 'texto_invalido', 'dica' => 'Texto não reconhecido.']);
            if ($action === 'texto_historico') {
                out(['ok' => true, 'nome' => $regra[0], 'versoes' => $historico('texto', $chave, true),
                     'original_em_uso' => !isset(cont_textos()[$chave])]);
            }
            exigir_csrf($data);
            $v = $versao('texto', $chave, (int)($data['id'] ?? 0));
            if (!$v) out(['ok' => false, 'code' => 'versao_invalida', 'dica' => 'Versão não encontrada.']);
            if ((int)$v['ativo'] === 1) out(['ok' => false, 'code' => 'sem_mudanca', 'dica' => 'Esta versão já é a que está em uso.']);
            cont_publicar('texto', $chave, (string)$v['conteudo'], null, $autor);
            ativ_registrar('Textos e documentos', 'Voltou a usar uma versão anterior de texto do relatório', $regra[0],
                'versão de ' . $quando($v['criado_em']) . ': "' . ativ_curto((string)$v['conteudo'], 160) . '"');
            out(['ok' => true]);
        }
    }

    out(['ok' => false, 'code' => 'acao_desconhecida']);

} catch (PDOException $e) {
    if ($e->getCode() === '23000') out(['ok' => false, 'code' => 'duplicado',
        'dica' => 'Já existe um registro com esse nome/e-mail.']);
    out(['ok' => false, 'code' => 'db_error']);
} catch (Throwable $e) {
    out(['ok' => false, 'code' => 'error']);
}
