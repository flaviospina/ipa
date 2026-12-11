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
require __DIR__ . '/lib-entrega.php';   // n8n + e-mails de convite e de relatório

const SESSAO_MINUTOS = 30;
const LOGIN_MAX_FALHAS = 5;
const LOGIN_JANELA_SEG = 900; // 15 minutos

/* chave do admin: ADMIN_KEY no config.php (recomendado); na falta, PANEL_KEY */
function admin_key(): string {
    if (defined('ADMIN_KEY') && ADMIN_KEY !== '' && strpos(ADMIN_KEY, 'TROQUE') !== 0) return ADMIN_KEY;
    if (defined('PANEL_KEY') && PANEL_KEY !== '' && strpos(PANEL_KEY, 'TROQUE') !== 0) return PANEL_KEY;
    return '';
}

function out(array $o, int $http = 200): void {
    http_response_code($http);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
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
session_name('IPASESS_' . $instalacao);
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

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function exigir_csrf(array $data): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($data['csrf'] ?? ''))) {
        out(['ok' => false, 'code' => 'csrf_invalido'], 403);
    }
}
function e_admin(): bool { return !empty($_SESSION['admin']); }
function gestor_id(): int { return (int)($_SESSION['gestor_id'] ?? 0); }
function empresa_sessao(): int { return (int)($_SESSION['empresa_id'] ?? 0); }
function exigir_admin(): void { if (!e_admin()) out(['ok' => false, 'code' => 'nao_autorizado'], 401); }
function exigir_login(): void { if (!e_admin() && !gestor_id()) out(['ok' => false, 'code' => 'nao_autorizado'], 401); }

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
       Dois caminhos: conta de administrador (e-mail + senha, tabela
       ipa_admins) ou a CHAVE MESTRA (ADMIN_KEY do config.php), que serve
       para criar a primeira conta e como recuperação de emergência. */
    if ($action === 'admin_login') {
        $email = mb_strtolower(trim((string)($data['email'] ?? '')));
        $chaveInformada = (string)($data['key'] ?? '');
        $idRate = $email !== '' ? $email : 'admin';
        if (falhas_recentes($ip, $idRate) >= LOGIN_MAX_FALHAS) {
            out(['ok' => false, 'code' => 'muitas_tentativas'], 429);
        }
        $okLogin = false; $nomeAdmin = 'Administrador'; $adminId = 0;
        if ($email !== '') {
            $senha = (string)($data['senha'] ?? '');
            try {
                $st = db()->prepare('SELECT id, nome, senha_hash FROM ipa_admins WHERE email = ? AND ativo = 1 LIMIT 1');
                $st->execute([$email]);
                $adm = $st->fetch();
                $okLogin = $adm && $senha !== '' && password_verify($senha, $adm['senha_hash']);
                if ($okLogin) { $nomeAdmin = $adm['nome']; $adminId = (int)$adm['id']; }
            } catch (Throwable $e) { $okLogin = false; /* tabela ausente: entre pela chave mestra */ }
        } else {
            $chave = admin_key();
            $okLogin = $chave !== '' && hash_equals($chave, $chaveInformada);
            if ($okLogin) $nomeAdmin = 'Chave mestra';
        }
        registrar_login($ip, $idRate, $okLogin);
        if (!$okLogin) out(['ok' => false, 'code' => 'credenciais_invalidas'], 401);
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $_SESSION['admin_id'] = $adminId;        // 0 = chave mestra
        $_SESSION['admin_nome'] = $nomeAdmin;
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
                 WHERE g.email = ? AND g.ativo = 1 LIMIT 1');
            $st->execute([$email]);
            $g = $st->fetch();
            $okLogin = $g && (int)$g['empresa_ativa'] === 1 && password_verify($senha, $g['senha_hash']);
        }
        registrar_login($ip, $email, $okLogin);
        if (!$okLogin) out(['ok' => false, 'code' => 'credenciais_invalidas'], 401);
        session_regenerate_id(true);
        unset($_SESSION['admin'], $_SESSION['csrf']);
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
        $st = db()->prepare('UPDATE ipa_admins SET senha_hash = ? WHERE id = ?');
        $st->execute([hash_senha($senha), (int)($data['id'] ?? 0)]);
        out(['ok' => true]);
    }

    /* ===== administração (somente ADMIN) ===== */
    if ($action === 'empresa_create') {
        exigir_admin(); exigir_csrf($data);
        $nome = limpar($data['nome'] ?? '');
        if (mb_strlen($nome) < 2) out(['ok' => false, 'code' => 'nome_invalido']);
        $st = db()->prepare('INSERT INTO ipa_empresas (nome, codigo) VALUES (?, ?)');
        $st->execute([$nome, codigo_opaco()]);
        out(['ok' => true, 'id' => (int)db()->lastInsertId()]);
    }

    if ($action === 'empresa_list') {
        exigir_admin();
        $rows = db()->query(
            'SELECT e.id, e.nome, e.codigo, e.ativo, e.criado_em,
                    (SELECT COUNT(*) FROM ipa_gestores g WHERE g.empresa_id = e.id AND g.ativo = 1) AS gestores,
                    (SELECT COUNT(*) FROM ipa_respostas r WHERE r.empresa_id = e.id) AS respondentes,
                    (SELECT COUNT(*) FROM ipa_360 a WHERE a.empresa_id = e.id) AS avaliacoes360
             FROM ipa_empresas e ORDER BY e.nome')->fetchAll();
        foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['ativo'] = (int)$r['ativo']; }
        out(['ok' => true, 'rows' => $rows]);
    }

    if ($action === 'empresa_toggle') {
        exigir_admin(); exigir_csrf($data);
        $st = db()->prepare('UPDATE ipa_empresas SET ativo = ? WHERE id = ?');
        $st->execute([(int)!empty($data['ativo']), (int)($data['id'] ?? 0)]);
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
        $rows = db()->query(
            'SELECT g.id, g.nome, g.email, g.ativo, g.criado_em, e.nome AS empresa
             FROM ipa_gestores g JOIN ipa_empresas e ON e.id = g.empresa_id
             ORDER BY e.nome, g.nome')->fetchAll();
        foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['ativo'] = (int)$r['ativo']; }
        out(['ok' => true, 'rows' => $rows]);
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
        $st = db()->prepare('UPDATE ipa_gestores SET senha_hash = ? WHERE id = ?');
        $st->execute([hash_senha($senha), (int)($data['id'] ?? 0)]);
        out(['ok' => true]);
    }

    /* ===== painel da empresa (GESTOR; admin pode informar empresa_id) ===== */
    if ($action === 'dash') {
        exigir_login();
        $empresaId = e_admin() ? (int)($data['empresa_id'] ?? 0) : empresa_sessao();
        if ($empresaId <= 0) out(['ok' => false, 'code' => 'empresa_invalida']);

        $st = db()->prepare('SELECT id, nome, codigo, ativo FROM ipa_empresas WHERE id = ? LIMIT 1');
        $st->execute([$empresaId]);
        $empresa = $st->fetch();
        if (!$empresa) out(['ok' => false, 'code' => 'empresa_invalida']);

        $st = db()->prepare(
            "SELECT criado_em AS data, nome, funcao, predominante, regra,
                    score_a AS A, score_c AS C, score_p AS P, score_e AS E,
                    token, (relatorio IS NOT NULL AND relatorio <> '') AS tem_rel
             FROM ipa_respostas WHERE empresa_id = ? ORDER BY nome, criado_em");
        $st->execute([$empresaId]);
        $funcionarios = $st->fetchAll();
        foreach ($funcionarios as &$f) {
            $f['A'] = (int)$f['A']; $f['C'] = (int)$f['C']; $f['P'] = (int)$f['P']; $f['E'] = (int)$f['E'];
            $f['link'] = $f['tem_rel'] ? ('../api/api.php?action=relatorio&token=' . $f['token']) : '';
            unset($f['token'], $f['tem_rel']);
        }
        unset($f);

        $st = db()->prepare('SELECT avaliado, COUNT(*) AS n FROM ipa_360 WHERE empresa_id = ? GROUP BY avaliado');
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
                 WHERE r.empresa_id = ?
                 GROUP BY p.quadro, p.estilo');
            $st->execute([$empresaId]);
            foreach ($st->fetchAll() as $m) $momentos[(int)$m['quadro']][$m['estilo']] = (int)$m['n'];
        } catch (Throwable $e) { /* sem detalhe por palavra: o estudo omite a parte por momento */ }

        out(['ok' => true,
             'empresa' => ['id' => (int)$empresa['id'], 'nome' => $empresa['nome'],
                           'codigo' => e_admin() ? $empresa['codigo'] : null],
             'funcionarios' => $funcionarios,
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
        $empresaId = e_admin() ? (int)($data['empresa_id'] ?? 0) : empresa_sessao();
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
             FROM ipa_respostas WHERE empresa_id = ? AND nome = ?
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
             FROM ipa_360 WHERE empresa_id = ? AND avaliado = ? ORDER BY criado_em");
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
        $empresaId = e_admin() ? (int)($data['empresa_id'] ?? 0) : empresa_sessao();
        if ($empresaId <= 0) out(['ok' => false, 'code' => 'empresa_invalida']);
        $dir = __DIR__ . '/arquivos/empresa-' . $empresaId;
        $rows = [];
        if (is_dir($dir)) {
            foreach (scandir($dir, SCANDIR_SORT_DESCENDING) as $f) {
                if (!preg_match('/^[A-Za-z0-9._-]+\.html$/', $f)) continue;
                $rows[] = ['nome' => $f,
                           'tamanho_kb' => (int)round(filesize($dir . '/' . $f) / 1024),
                           'data' => gmdate('Y-m-d H:i', filemtime($dir . '/' . $f))];
            }
        }
        out(['ok' => true, 'rows' => $rows]);
    }

    if ($action === 'arquivo') {
        exigir_login();
        $empresaId = e_admin() ? (int)($data['empresa_id'] ?? 0) : empresa_sessao();
        $nome = basename((string)($data['nome'] ?? ''));
        if ($empresaId <= 0 || !preg_match('/^[A-Za-z0-9._-]+\.html$/', $nome)) {
            out(['ok' => false, 'code' => 'arquivo_invalido']);
        }
        $caminho = __DIR__ . '/arquivos/empresa-' . $empresaId . '/' . $nome;
        if (!is_file($caminho)) out(['ok' => false, 'code' => 'not_found'], 404);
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
        $empresaId = e_admin() ? (int)($data['empresa_id'] ?? 0) : empresa_sessao();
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
                    "SELECT f.id, f.criado_em, f.nome, f.email, f.funcao, f.area_atuacao, f.segmento, f.obs, f.codigo, f.ativo,
                            (SELECT r.criado_em FROM ipa_respostas r WHERE r.funcionario_id = f.id ORDER BY r.criado_em DESC LIMIT 1) AS respondido_em,
                            (SELECT r.token FROM ipa_respostas r WHERE r.funcionario_id = f.id AND r.relatorio IS NOT NULL AND r.relatorio <> ''
                              ORDER BY r.criado_em DESC LIMIT 1) AS token_rel,
                            (SELECT r.rel_email_em FROM ipa_respostas r WHERE r.funcionario_id = f.id ORDER BY r.criado_em DESC LIMIT 1) AS rel_email_em
                     FROM ipa_funcionarios f WHERE f.empresa_id = ? ORDER BY f.nome");
                $st->execute([$empresaId]);
                $rows = $st->fetchAll();
                $st = db()->prepare('SELECT rel_envio FROM ipa_empresas WHERE id = ?');
                $st->execute([$empresaId]);
                $relEnvio = $st->fetchColumn() === 'auto' ? 'auto' : 'gestor';
            } catch (Throwable $e) { out($migracao); }
            foreach ($rows as &$r2) {
                $r2['id'] = (int)$r2['id']; $r2['ativo'] = (int)$r2['ativo'];
                $r2['link_rel'] = $r2['token_rel'] ? ('../api/api.php?action=relatorio&token=' . $r2['token_rel']) : '';
                unset($r2['token_rel']);
            }
            unset($r2);
            out(['ok' => true, 'empresa' => $emp['nome'], 'rel_envio' => $relEnvio, 'rows' => $rows]);
        }

        exigir_csrf($data);

        if ($action === 'func_create') {
            $nome = limpar($data['nome'] ?? '');
            $email = mb_strtolower(trim((string)($data['email'] ?? '')));
            $funcao = limpar($data['funcao'] ?? '');
            $area = limpar($data['area'] ?? '');
            $segmento = limpar($data['segmento'] ?? '');
            $obs = mb_substr(trim((string)($data['obs'] ?? '')), 0, 500);
            if (mb_strlen($nome) < 2 || $funcao === '' || $area === '' || $segmento === '') {
                out(['ok' => false, 'code' => 'dados_invalidos', 'dica' => 'Preencha nome, cargo/função, área de atuação e segmento.']);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) out(['ok' => false, 'code' => 'email_invalido', 'dica' => 'E-mail inválido.']);
            $codigo = codigo_opaco();
            try {
                $st = db()->prepare('INSERT INTO ipa_funcionarios (empresa_id, nome, email, funcao, area_atuacao, segmento, obs, codigo) VALUES (?,?,?,?,?,?,?,?)');
                $st->execute([$empresaId, $nome, $email, $funcao, $area, $segmento, $obs, $codigo]);
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') out(['ok' => false, 'code' => 'email_repetido', 'dica' => 'Já existe um funcionário com este e-mail nesta empresa.']);
                out($migracao);
            }
            out(['ok' => true, 'id' => (int)db()->lastInsertId(), 'codigo' => $codigo]);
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
                     WHERE f.empresa_id = ? AND f.ativo = 1";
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
                        (SELECT r.token FROM ipa_respostas r WHERE r.funcionario_id = f.id AND r.relatorio IS NOT NULL AND r.relatorio <> ''
                          ORDER BY r.criado_em DESC LIMIT 1) AS token_rel
                 FROM ipa_funcionarios f JOIN ipa_empresas e ON e.id = f.empresa_id
                 WHERE f.id = ? AND f.empresa_id = ? LIMIT 1");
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
        if ($action === 'entrega_set') {
            $v = (string)($data['rel_envio'] ?? '');
            if (!in_array($v, ['auto', 'gestor'], true)) out(['ok' => false, 'code' => 'valor_invalido']);
            try {
                $st = db()->prepare('UPDATE ipa_empresas SET rel_envio = ? WHERE id = ?');
                $st->execute([$v, $empresaId]);
            } catch (Throwable $e) { out($migracao); }
            out(['ok' => true, 'rel_envio' => $v]);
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
