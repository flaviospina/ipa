<?php
/* ============================================================
   IPA — API MySQL (backend único do sistema)
   Hospedar na MESMA hospedagem do site (ex.: /vipedia/.../api/),
   assim não há CORS nem URL externa. Requer PHP 7.4+.

   POST (JSON):
     (sem action)        -> registra um diagnóstico IPA
     action=relatorio    -> arquiva o HTML do relatório (por cliente_id)
     action=ia           -> gera (ou devolve do cache) a análise personalizada da IA
     action=360          -> registra uma avaliação externa IPA 360°
   GET:
     action=funcionario&c= -> identificação do funcionário pelo link pessoal
     action=list&key=      -> lista diagnósticos (Painel)
     action=list360&key=   -> lista avaliações 360° (Painel)
     action=relatorio&token= -> devolve o HTML do relatório arquivado
     action=status           -> autodiagnóstico (PHP, banco, tabelas)
     (sem action)          -> {"ok":false,"code":"method_not_allowed","v":4}
   ============================================================ */
declare(strict_types=1);

/* Qualquer falha — inclusive fatal — deve sair como JSON, nunca
   como página de erro do servidor (o site depende disso). */
error_reporting(E_ALL);
ini_set('display_errors', '0');
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'code' => 'erro_fatal_php',
                          'detalhe' => mb_substr($e['message'], 0, 300)], JSON_UNESCAPED_UNICODE);
    }
});

if (!is_file(__DIR__ . '/config.php')) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'code' => 'config_ausente',
                      'dica' => 'Renomeie api/config.example.php para config.php e preencha os dados do banco.'], JSON_UNESCAPED_UNICODE);
    exit;
}
require __DIR__ . '/config.php';
require __DIR__ . '/lib-comum.php';     // exclusão reversível + configurações gerais
require __DIR__ . '/lib-conteudos.php'; // textos fixos e documentos de referência atualizados pela Administração
require __DIR__ . '/lib-entrega.php';   // n8n + e-mails de convite e de relatório
require __DIR__ . '/lib-palavras.php';  // palavras do instrumento cadastradas pela Administração
require __DIR__ . '/lib-ia.php';        // análise personalizada (Gemini)
require __DIR__ . '/lib-ia-secoes.php'; // análise por seções: guarda, entrega e e-mail

const VERSAO = 5;
const RATE_LIMIT_PER_MIN = 10;
const MAX_RELATORIO_BYTES = 900000;

const EXPECTED = [
    1 => ['Q1_RECEPTIVO','Q1_ACOLHEDOR','Q1_PROXIMO','Q1_CLARO','Q1_CONCISO','Q1_ARTICULADO','Q1_ORGANIZADO','Q1_PREPARADO','Q1_ANALITICO','Q1_PROATIVO','Q1_ESTRATEGICO','Q1_SINTONIZADO'],
    2 => ['Q2_ATENCIOSO','Q2_EMPATICO','Q2_DEDICADO','Q2_EXPLICATIVO','Q2_INVESTIGATIVO','Q2_TRANSPARENTE','Q2_CRITERIOSO','Q2_ESTRUTURADO','Q2_DISCIPLINADO','Q2_ADAPTAVEL','Q2_PONDERADO','Q2_CONSULTIVO'],
    3 => ['Q3_CORDIAL','Q3_AUTENTICO','Q3_DISPONIVEL','Q3_ORIENTADOR','Q3_DIDATICO','Q3_ALINHADO','Q3_EFICAZ','Q3_RESOLUTIVO','Q3_PONTUAL','Q3_COERENTE','Q3_CONSISTENTE','Q3_INTEGRADOR'],
];

function out(array $o): void {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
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

/* catálogo de palavras: código => [q (quadro), st (estilo), sig]. Reúne as
   palavras cadastradas pela Administração (em uso ou já substituídas) e a
   matriz embutida acima, que vale como reserva. */
function catalogo(): array { return pal_catalogo(EXPECTED); }

/* Confere uma resposta: cada quadro precisa ter 12 palavras conhecidas, 3 de
   cada estilo, com os pesos formando a permutação completa 0..11 (soma 66).
   A estrutura é fixa — 3 por estilo em cada momento — e é ela que sustenta o
   cálculo; quais são as palavras depende do segmento. */
function validar_respostas($respostas): ?string {
    if (!is_array($respostas)) return 'invalid_payload';
    $cat = catalogo();
    $porQuadro = [1 => [], 2 => [], 3 => []];
    foreach ($respostas as $id => $peso) {
        if (!isset($cat[$id])) continue;                    // palavra desconhecida: o quadro dela fica incompleto
        $porQuadro[$cat[$id]['q']][$id] = $peso;
    }
    foreach ($porQuadro as $q => $itens) {
        if (count($itens) !== 12) return 'invalid_weights_q' . $q;
        $pesos = []; $estilos = ['A' => 0, 'C' => 0, 'P' => 0, 'E' => 0];
        foreach ($itens as $id => $peso) {
            if (!is_numeric($peso)) return 'invalid_weights_q' . $q;
            $p = (int)$peso;
            if ($p < 0 || $p > 11) return 'invalid_weights_q' . $q;
            $pesos[] = $p;
            $estilos[$cat[$id]['st']]++;
        }
        if (array_values($estilos) !== [3, 3, 3, 3]) return 'invalid_weights_q' . $q;
        if (count(array_unique($pesos)) !== 12) return 'repeated_weights_q' . $q;
        if (array_sum($pesos) !== 66) return 'bad_sum_q' . $q;
    }
    if (count($respostas) !== 36) return 'invalid_payload';
    return null;
}

/* as 36 palavras de uma resposta já conferida, na ordem quadro → estilo:
   [[quadro, estilo, código, peso], ...] */
function palavras_da_resposta(array $respostas): array {
    $cat = catalogo();
    $ord = ['A' => 0, 'C' => 1, 'P' => 2, 'E' => 3];
    $l = [];
    foreach ($respostas as $id => $peso) {
        if (isset($cat[$id])) $l[] = [$cat[$id]['q'], $cat[$id]['st'], (string)$id, (int)$peso];
    }
    usort($l, function ($a, $b) use ($ord) { return [$a[0], $ord[$a[1]]] <=> [$b[0], $ord[$b[1]]]; });
    return $l;
}

/* grava o detalhe normalizado (36 linhas, uma por palavra) */
function gravar_palavras(string $tabela, string $fkCol, int $fkId, array $respostas): void {
    $st = db()->prepare("INSERT INTO {$tabela} ({$fkCol}, quadro, palavra_id, estilo, peso) VALUES (?,?,?,?,?)");
    foreach (palavras_da_resposta($respostas) as [$q, $estilo, $id, $peso]) {
        $st->execute([$fkId, $q, $id, $estilo, $peso]);
    }
}

function calcular_scores(array $respostas): array {
    $s = ['A' => 0, 'C' => 0, 'P' => 0, 'E' => 0];
    foreach (palavras_da_resposta($respostas) as [, $estilo, , $peso]) $s[$estilo] += $peso;
    return $s;
}

/* resolve o código opaco da empresa (?e= da URL, campo "empresa" do payload):
   devolve [id, nome] ou null. Com código válido, a organização gravada é
   SEMPRE o nome cadastrado — o cliente não consegue falsificá-la. */
function resolver_empresa($codigo): ?array {
    $cod = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$codigo);
    if (strlen($cod) < 16) return null;
    try {
        $st = db()->prepare('SELECT id, nome FROM ipa_empresas WHERE codigo = ? AND ativo = 1' . ativos() . ' LIMIT 1');
        $st->execute([$cod]);
        $e = $st->fetch();
        return $e ? [(int)$e['id'], (string)$e['nome']] : null;
    } catch (Throwable $x) { return null; }
}

/* Cópia do relatório em disco, separada por empresa:
   api/arquivos/empresa-<id>/IPA-<nome>-<data>-<token8>.html
   (registros sem empresa vão para api/arquivos/avulsos/). A pasta é
   bloqueada contra acesso direto via web (.htaccess) — o download sai
   somente pelo endpoint autenticado do admin.php. */
function arquivar_em_disco(string $cid, string $html): void {
    $st = db()->prepare('SELECT nome, token, empresa_id FROM ipa_respostas WHERE cliente_id = ? LIMIT 1');
    $st->execute([$cid]);
    $r = $st->fetch();
    if (!$r) return;
    $base = __DIR__ . '/arquivos';
    if (!is_dir($base)) mkdir($base, 0755, true);
    foreach (["{$base}/.htaccess" => "Require all denied\nDeny from all\n",
              "{$base}/index.html" => ''] as $arq => $conteudo) {
        if (!is_file($arq)) @file_put_contents($arq, $conteudo);
    }
    $dir = $base . '/' . (!empty($r['empresa_id']) ? 'empresa-' . (int)$r['empresa_id'] : 'avulsos');
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-',
        iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)$r['nome']) ?: 'relatorio'), '-'));
    if ($slug === '') $slug = 'relatorio';
    $nomeArq = 'IPA-' . mb_substr($slug, 0, 60) . '-' . date('Y-m-d') . '-' . substr((string)$r['token'], 0, 8) . '.html';
    file_put_contents($dir . '/' . $nomeArq, $html);
}

function classificar(array $s): array {
    arsort($s);
    $ordem = array_keys($s);
    $vals = array_values($s);
    $difs = [$vals[0] - $vals[1], $vals[1] - $vals[2], $vals[2] - $vals[3]];
    $nomes = ['A' => 'Atenção', 'C' => 'Comunicação', 'P' => 'Procedimento', 'E' => 'Equilibrado'];
    if ($ordem[0] === 'E') $regra = 'EQUILIBRADO_MODELO';
    elseif ($difs[0] < 15 && $difs[1] < 15 && $difs[2] < 15) $regra = 'EQUILIBRADO_NATURAL';
    elseif ($difs[0] >= 15) $regra = 'FORTE_APEGO';
    else $regra = 'FLEXIVEL';
    return [$nomes[$ordem[0]], $regra];
}

function rate_limited(string $ip): bool {
    try {
        $st = db()->prepare(
            'SELECT (SELECT COUNT(*) FROM ipa_respostas WHERE ip = ? AND criado_em > NOW() - INTERVAL 1 MINUTE)
                  + (SELECT COUNT(*) FROM ipa_360 WHERE ip = ? AND criado_em > NOW() - INTERVAL 1 MINUTE) AS n');
        $st->execute([$ip, $ip]);
        return ((int)$st->fetchColumn()) >= RATE_LIMIT_PER_MIN;
    } catch (Throwable $e) {
        return false; // se o banco não suportar a consulta, não bloqueia o envio
    }
}

/* resolve o código exclusivo do funcionário (?f= da URL, campo "funcionario"
   do payload): devolve o cadastro com a empresa, ou null. Só vale para
   funcionário ativo de empresa ativa. */
function resolver_funcionario($codigo): ?array {
    $cod = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$codigo);
    if (strlen($cod) < 16) return null;
    try {
        $st = db()->prepare(
            'SELECT f.id, f.nome, f.funcao, f.empresa_id, e.nome AS organizacao
             FROM ipa_funcionarios f JOIN ipa_empresas e ON e.id = f.empresa_id
             WHERE f.codigo = ? AND f.ativo = 1 AND e.ativo = 1' . ativos('f') . ativos('e') . ' LIMIT 1');
        $st->execute([$cod]);
        $f = $st->fetch();
        return $f ?: null;
    } catch (Throwable $x) { return null; }
}

/* a tarefa agendada (cron-ia.php) inclui este arquivo só pelas funções */
if (defined('IPA_SOMENTE_FUNCOES')) return;

/* ============================ ROTEAMENTO ============================ */
try {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $action = $_GET['action'] ?? '';

        /* autodiagnóstico: abra api.php?action=status no navegador */
        if ($action === 'status') {
            $comChave = ($_GET['key'] ?? '') === PANEL_KEY && PANEL_KEY !== '';
            $st = ['ok' => true, 'code' => 'status', 'v' => VERSAO, 'php' => PHP_VERSION,
                   'config' => true, 'banco' => false, 'tabelas' => []];
            try {
                db();
                $st['banco'] = true;
                foreach (['ipa_respostas', 'ipa_respostas_palavras', 'ipa_360', 'ipa_360_palavras', 'ipa_empresas', 'ipa_gestores', 'ipa_admins', 'ipa_login_log', 'ipa_funcionarios'] as $t) {
                    try {
                        $n = (int)db()->query("SELECT COUNT(*) FROM {$t}")->fetchColumn();
                        $st['tabelas'][$t] = $comChave ? $n : 'ok';
                    } catch (Throwable $e) {
                        $st['tabelas'][$t] = $t === 'ipa_funcionarios'
                            ? 'AUSENTE - importe api/migracao-funcionarios.sql no phpMyAdmin'
                            : 'AUSENTE - importe o schema.sql no phpMyAdmin';
                    }
                }
                /* colunas acrescentadas pela migração de funcionários */
                try { db()->query('SELECT funcionario_id, ia_json, rel_email_em FROM ipa_respostas LIMIT 1'); db()->query('SELECT rel_envio FROM ipa_empresas LIMIT 1'); $st['migracao_funcionarios'] = 'ok'; }
                catch (Throwable $e) { $st['migracao_funcionarios'] = 'PENDENTE - importe api/migracao-funcionarios.sql'; }
            } catch (Throwable $e) {
                $st['dica'] = 'Sem conexão com o banco — confira DB_NAME, DB_USER e DB_PASS no config.php e se o usuário foi associado ao banco no cPanel.';
            }
            $st['ia'] = (defined('IA_SIMULADA') && IA_SIMULADA) ? 'SIMULADA'
                      : ((defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '') ? (defined('IA_MODELO') ? IA_MODELO : 'gemini-3.8-flash') : 'SEM CHAVE (relatório sai sem a análise personalizada)');
            $temTabelaIa = true;
            try { db()->query('SELECT 1 FROM ipa_ia_secoes LIMIT 1'); } catch (Throwable $e) { $temTabelaIa = false; }
            $st['ia_por_secoes'] = ia_secoes_ativo() ? 'ligada'
                : (!$temTabelaIa ? 'DESLIGADA - importe api/migracao-ia-secoes.sql e defina IA_POR_SECOES = true no config.php'
                                 : 'DESLIGADA - defina IA_POR_SECOES = true no config.php (a tabela já existe)');
            $faltas = migr_segmentos() ? migr_segmentos_faltas() : [];
            $st['migracao_segmentos'] = !migr_segmentos() ? 'PENDENTE - importe api/migracao-segmentos.sql'
                : ($faltas ? 'INCOMPLETA - importe de novo api/migracao-segmentos.sql (falta: ' . implode('; ', $faltas) . ')' : 'ok');
            $faltaAdm = [];
            if (!tem_coluna('ipa_atividades', 'id')) $faltaAdm[] = 'registro de atividades';
            if (!pal_disponivel()) $faltaAdm[] = 'palavras do instrumento';
            if (!cont_disponivel()) $faltaAdm[] = 'textos e documentos';
            $st['migracao_administracao'] = !$faltaAdm ? 'ok'
                : ((count($faltaAdm) === 3 ? 'PENDENTE - importe' : 'INCOMPLETA - importe de novo') . ' api/migracao-administracao.sql (falta: ' . implode('; ', $faltaAdm) . ')');
            $st['palavras'] = pal_disponivel() ? ('no banco - Núcleo Duro: ' . (pal_nd() * 12) . ', Núcleo Específico: ' . ((3 - pal_nd()) * 12) . ', total 36')
                                               : 'matriz embutida no sistema (36 palavras)';
            $st['tempo_de_espera'] = espera_config()['texto'];
            /* documentos que a IA consulta: síntese + 4 estilos + mudança comportamental */
            $refs = glob(__DIR__ . '/referencia/*.md') ?: [];
            $st['ia_referencias'] = count($refs) === 6 ? '6 documentos' : (count($refs) . ' de 6 documentos - reenvie a pasta api/referencia/');
            $pubDocs = count(cont_ativos('doc')); $pubTextos = count(cont_textos());
            if ($pubDocs)   $st['ia_referencias'] .= ' (' . $pubDocs . ' atualizado(s) pela Administração)';
            if ($pubTextos) $st['textos_do_relatorio'] = $pubTextos . ' texto(s) alterado(s) pela Administração';
            $st['email'] = (defined('EMAIL_SIMULADO') && EMAIL_SIMULADO) ? 'SIMULADO'
                         : ((defined('N8N_WEBHOOK_URL') && N8N_WEBHOOK_URL !== '') ? 'n8n configurado' : 'NAO CONFIGURADO (N8N_WEBHOOK_URL)');
            out($st);
        }

        if ($action === 'relatorio') {
            $token = preg_replace('/[^a-f0-9]/', '', (string)($_GET['token'] ?? ''));
            if (strlen($token) !== 32) out(['ok' => false, 'code' => 'bad_token']);
            $st = db()->prepare('SELECT id, nome, relatorio FROM ipa_respostas WHERE token = ?' . ativos() . ' LIMIT 1');
            $st->execute([$token]);
            $row = $st->fetch();
            if (!$row || !$row['relatorio']) out(['ok' => false, 'code' => 'not_found']);
            /* análise por seções: os textos da IA entram aqui, na entrega */
            $html = ia_preencher_relatorio((string)$row['relatorio'], (int)$row['id']);
            /* injeta o gerador de PDF direto (cores e gráficos preservados):
               botão flutuante "Baixar PDF" + download automático com &pdf=1 */
            $auto = !empty($_GET['pdf']) ? 'true' : 'false';
            /* nome do instrumento para a capa do PDF (texto pronto para o script) */
            $instrumento = json_encode(cont_texto('instrumento.nome', 'Indicador do Perfil de Atendimento'),
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
            $inj = '<link rel="stylesheet" href="../webapp/css/app.css?v=17">'
                 . '<script src="../webapp/js/vendor/jspdf.umd.min.js"></script>'
                 . '<script src="../webapp/js/vendor/html2canvas.min.js"></script>'
                 . '<script src="../webapp/js/pdf.js?v=19"></script>'
                 . '<button class="no-pdf" id="btn-pdf-dl" style="position:fixed;right:22px;bottom:22px;z-index:9999;'
                 . 'font:700 14px Inter,system-ui,sans-serif;background:#1e3a8a;color:#fff;border:0;border-radius:999px;'
                 . 'padding:13px 22px;cursor:pointer;box-shadow:0 14px 34px -12px rgba(22,33,58,.6)">⬇️ Baixar PDF</button>'
                 . '<script>(function(){'
                 . 'function nomeRel(){var org=(document.querySelector(".rp-meta")||{}).textContent||"";'
                 . 'var nome=(document.querySelector(".rp-nome")||{}).textContent||"";'
                 . 'return PdfGen.nome([org,nome,PdfGen.dataBR(),"Completo"]);}'
                 . 'function baixar(){var capa=document.querySelector(".rp-cover");'
                 . 'var alvo=capa?capa.parentElement:document.body;'
                 . 'var txt=function(s){return ((document.querySelector(s)||{}).textContent||"").trim();};'
                 . 'PdfGen.baixarComAviso(alvo,nomeRel(),{rodape:"Relatório IPA - "+txt(".rp-nome"),'
                 . 'capa:{tipo:"analise",colaborador:txt(".rp-nome"),empresa:txt(".rp-meta"),instrumento:' . $instrumento . '}});}'
                 . 'document.getElementById("btn-pdf-dl").addEventListener("click",baixar);'
                 . 'if(' . $auto . '){window.addEventListener("load",function(){setTimeout(baixar,600);});}'
                 . '})();</script>';
            $html = str_replace('</body>', $inj . '</body>', $html);
            /* &print=1 (compatibilidade): diálogo de impressão do navegador */
            if (!empty($_GET['print'])) {
                $html = str_replace('</body>',
                    '<script>window.addEventListener("load",function(){setTimeout(function(){window.print();},500);});</script></body>',
                    $html);
            }
            header('Content-Type: text/html; charset=utf-8');
            header('X-Robots-Tag: noindex, nofollow');
            echo $html;
            exit;
        }

        /* empresa pelo código opaco da URL (?e=): devolve apenas o nome */
        if ($action === 'empresa') {
            $cod = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_GET['c'] ?? ''));
            if (strlen($cod) < 16) out(['ok' => false, 'code' => 'bad_code']);
            $st = db()->prepare('SELECT id, nome FROM ipa_empresas WHERE codigo = ? AND ativo = 1' . ativos() . ' LIMIT 1');
            $st->execute([$cod]);
            $emp = $st->fetch();
            if (!$emp) out(['ok' => false, 'code' => 'not_found']);
            /* matriz = as 36 palavras que valem para o segmento desta empresa
               (null enquanto as palavras não estiverem no banco: vale a embutida) */
            out(['ok' => true, 'nome' => $emp['nome'], 'matriz' => pal_matriz(pal_segmento_empresa((int)$emp['id'])), 'textos' => (object)cont_textos()]);
        }

        /* funcionário pelo código exclusivo do link pessoal (?f=): devolve a
           identificação cadastrada pelo responsável da empresa */
        if ($action === 'funcionario') {
            $f = resolver_funcionario($_GET['c'] ?? '');
            if (!$f) out(['ok' => false, 'code' => 'not_found']);
            out(['ok' => true, 'nome' => $f['nome'], 'funcao' => $f['funcao'], 'organizacao' => $f['organizacao'],
                 'matriz' => pal_matriz(pal_segmento_empresa((int)$f['empresa_id'])), 'textos' => (object)cont_textos()]);
        }

        /* nomes da equipe para o seletor do IPA 360° — protegido pelo código
           opaco da empresa (somente nomes; nenhum dado de resultado) */
        if ($action === 'equipe360') {
            $cod = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_GET['c'] ?? ''));
            if (strlen($cod) < 16) out(['ok' => false, 'code' => 'bad_code']);
            $st = db()->prepare('SELECT id, nome FROM ipa_empresas WHERE codigo = ? AND ativo = 1' . ativos() . ' LIMIT 1');
            $st->execute([$cod]);
            $emp = $st->fetch();
            if (!$emp) out(['ok' => false, 'code' => 'not_found']);
            $st = db()->prepare('SELECT DISTINCT nome FROM ipa_respostas WHERE empresa_id = ?' . ativos() . ' ORDER BY nome');
            $st->execute([(int)$emp['id']]);
            out(['ok' => true, 'empresa' => $emp['nome'], 'nomes' => array_column($st->fetchAll(), 'nome'),
                 'matriz' => pal_matriz(pal_segmento_empresa((int)$emp['id'])), 'textos' => (object)cont_textos()]);
        }

        if ($action === 'list' || $action === 'list360') {
            if (($_GET['key'] ?? '') !== PANEL_KEY || PANEL_KEY === '' || strpos(PANEL_KEY, 'TROQUE') === 0) {
                out(['ok' => false, 'code' => 'method_not_allowed', 'v' => VERSAO]);
            }
            if ($action === 'list') {
                $rows = db()->query(
                    "SELECT criado_em AS data, organizacao AS org, nome, funcao,
                            score_a AS A, score_c AS C, score_p AS P, score_e AS E,
                            token, (relatorio IS NOT NULL AND relatorio <> '') AS tem_rel
                     FROM ipa_respostas WHERE 1 = 1" . ativos() . " ORDER BY criado_em")->fetchAll();
                foreach ($rows as &$r) {
                    $r['link'] = $r['tem_rel'] ? ('../api/api.php?action=relatorio&token=' . $r['token']) : '';
                    unset($r['token'], $r['tem_rel']);
                }
                unset($r);
            } else {
                $rows = db()->query(
                    "SELECT criado_em AS data, avaliado, organizacao AS org, relacao,
                            score_a AS A, score_c AS C, score_p AS P, score_e AS E
                     FROM ipa_360 WHERE 1 = 1" . ativos360() . " ORDER BY criado_em")->fetchAll();
            }
            foreach ($rows as &$r) { $r['A'] = (int)$r['A']; $r['C'] = (int)$r['C']; $r['P'] = (int)$r['P']; $r['E'] = (int)$r['E']; }
            out(['ok' => true, 'rows' => $rows]);
        }

        out(['ok' => false, 'code' => 'method_not_allowed', 'v' => VERSAO]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['ok' => false, 'code' => 'method_not_allowed', 'v' => VERSAO]);

    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) out(['ok' => false, 'code' => 'invalid_json']);
    if (!empty($data['website'])) out(['ok' => false, 'code' => 'rejected']);          // honeypot
    if ((int)($data['schema'] ?? 0) !== 2) out(['ok' => false, 'code' => 'bad_schema']);

    $action = (string)($data['action'] ?? '');

    /* ----- arquivamento do relatório (passo 2 do fluxo) ----- */
    if ($action === 'relatorio') {
        $cid = limpar($data['id'] ?? '');
        $html = (string)($data['relatorio'] ?? '');
        if ($cid === '' || $html === '') out(['ok' => false, 'code' => 'missing_fields']);
        if (strlen($html) > MAX_RELATORIO_BYTES) out(['ok' => false, 'code' => 'too_large']);
        $st = db()->prepare('UPDATE ipa_respostas SET relatorio = ? WHERE cliente_id = ? LIMIT 1');
        $st->execute([$html, $cid]);
        $okArch = $st->rowCount() > 0;
        if ($okArch) {
            try {
                $rid = 0;
                if (strpos($html, '<!--IA:') !== false) {
                    $sr = db()->prepare('SELECT id FROM ipa_respostas WHERE cliente_id = ? LIMIT 1');
                    $sr->execute([$cid]);
                    $rid = (int)$sr->fetchColumn();
                }
                arquivar_em_disco($cid, $rid ? ia_preencher_relatorio($html, $rid) : $html);
                /* tela antiga (em cache) arquiva o relatório já com os textos e sem
                   marcadores: as seções que entraram na fila no envio não têm onde
                   aparecer — saem da fila para a tarefa agendada não gerá-las à toa */
                if (!$rid && ia_secoes_ativo()) {
                    db()->prepare("DELETE s FROM ipa_ia_secoes s JOIN ipa_respostas r ON r.id = s.resposta_id
                                   WHERE r.cliente_id = ? AND s.estado = 'pendente' AND s.tentativas = 0")->execute([$cid]);
                }
            } catch (Throwable $e) { /* o arquivo em disco é um extra: nunca derruba o arquivamento no banco */ }
        }
        $resposta = ['ok' => $okArch, 'code' => $okArch ? 'archived' : 'not_found'];

        /* envio AUTOMÁTICO do relatório completo ao funcionário cadastrado, se a
           empresa dele escolheu essa forma de entrega. Dispara uma única vez.
           'auto' = já, ao final do preenchimento; 'auto_ia' = quando a análise
           da IA ficar pronta (aqui só se ela já terminou, ou se a análise por
           seções está desligada — o envio normal é feito ao fim da análise). */
        if ($okArch && !empty($data['notificar'])) {
            try {
                $modos = ['auto'];
                if (!ia_secoes_ativo()) $modos[] = 'auto_ia';
                else {
                    $sr = db()->prepare('SELECT r.id FROM ipa_respostas r JOIN ipa_ia_secoes s ON s.resposta_id = r.id WHERE r.cliente_id = ? LIMIT 1');
                    $sr->execute([$cid]);
                    $ridIa = (int)$sr->fetchColumn();
                    if ($ridIa && ia_secoes_encerradas($ridIa)) $modos[] = 'auto_ia';
                }
                $env = entrega_automatica($cid, $modos);
                if ($env !== '') $resposta['email_auto'] = $env;
            } catch (Throwable $e) { $resposta['email_auto'] = 'indisponivel'; }
        }
        out($resposta);
    }

    /* ----- análise personalizada da IA (complemento do relatório completo) -----
       Chamada separada do envio das respostas: o diagnóstico nunca espera a IA.
       O texto gerado fica em cache no banco e nunca é gerado duas vezes. */
    /* ----- análise por seções (Fase 2): situação de todas as seções ----- */
    if ($action === 'ia_estado' || $action === 'ia_secao') {
        if (!ia_secoes_ativo()) out(['ok' => false, 'code' => 'ia_secoes_desligado']);
        $cid = limpar($data['id'] ?? '');
        if ($cid === '') out(['ok' => false, 'code' => 'missing_fields']);
        $st = db()->prepare('SELECT id, cliente_id, nome, funcao, organizacao, respostas FROM ipa_respostas WHERE cliente_id = ? LIMIT 1');
        $st->execute([$cid]);
        $row = $st->fetch();
        if (!$row) out(['ok' => false, 'code' => 'not_found']);
        $respostas = json_decode((string)$row['respostas'], true);
        if (!is_array($respostas)) out(['ok' => false, 'code' => 'respostas_corrompidas']);
        if (validar_respostas($respostas) !== null) out(['ok' => false, 'code' => 'matriz_anterior']);
        ia_secoes_criar((int)$row['id']);

        if ($action === 'ia_estado') {
            out(['ok' => true, 'code' => 'ia_estado', 'secoes' => ia_secoes_publico((int)$row['id']),
                 'encerrada' => ia_secoes_encerradas((int)$row['id'])]);
        }

        /* gera UMA seção. O pedido termina mesmo se a aba for fechada, e a
           seção fica guardada para a próxima consulta. */
        $secao = (string)($data['secao'] ?? '');
        if (!isset(IA_SECOES[$secao])) out(['ok' => false, 'code' => 'secao_invalida']);
        if (ia_teto_atingido()) out(['ok' => false, 'code' => 'ia_teto', 'secao' => $secao]);
        ignore_user_abort(true);
        set_time_limit(IA_SECAO_ORCAMENTO + 60);
        $o = ia_secao_processar($row, $secao);
        try { ia_secoes_finalizar($row); } catch (Throwable $e) { /* o fechamento é refeito na próxima seção ou pela tarefa agendada */ }
        $o['encerrada'] = ia_secoes_encerradas((int)$row['id']);
        out($o);
    }

    if ($action === 'ia') {
        $cid = limpar($data['id'] ?? '');
        if ($cid === '') out(['ok' => false, 'code' => 'missing_fields']);
        $st = db()->prepare('SELECT id, nome, funcao, organizacao, respostas, ia_json FROM ipa_respostas WHERE cliente_id = ? LIMIT 1');
        $st->execute([$cid]);
        $row = $st->fetch();
        if (!$row) out(['ok' => false, 'code' => 'not_found']);
        if (!empty($row['ia_json'])) {
            $pronto = json_decode($row['ia_json'], true);
            if (is_array($pronto)) out(['ok' => true, 'code' => 'ia_cache', 'ia' => $pronto]);
        }
        $respostas = json_decode((string)$row['respostas'], true);
        if (!is_array($respostas)) out(['ok' => false, 'code' => 'respostas_corrompidas']);
        /* registro respondido com a matriz de palavras anterior: os códigos não
           são os atuais, então a análise não pode ser gerada a partir dele */
        if (validar_respostas($respostas) !== null) out(['ok' => false, 'code' => 'matriz_anterior']);
        $r = chamar_ia(prompt_ia(dados_do_respondente($row, $respostas)));
        if (!$r['ok']) out($r);
        $up = db()->prepare('UPDATE ipa_respostas SET ia_json = ? WHERE id = ?');
        $up->execute([json_encode($r['ia'], JSON_UNESCAPED_UNICODE), (int)$row['id']]);
        out(['ok' => true, 'code' => 'ia_gerada', 'ia' => $r['ia']]);
    }

    if (rate_limited($ip)) out(['ok' => false, 'code' => 'rate_limited']);

    /* ----- avaliação externa IPA 360° (anônima) ----- */
    if ($action === '360') {
        $avaliado = limpar($data['avaliado'] ?? '');
        $org = limpar($data['organizacao'] ?? '');
        $relacao = limpar($data['relacao'] ?? '');
        $empresa = resolver_empresa($data['empresa'] ?? '');
        if ($empresa) $org = $empresa[1];
        if ($avaliado === '' || $org === '' || $relacao === '') out(['ok' => false, 'code' => 'missing_fields']);
        $erro = validar_respostas($data['respostas'] ?? null);
        if ($erro) out(['ok' => false, 'code' => $erro]);
        $s = calcular_scores($data['respostas']);
        db()->beginTransaction();
        if ($empresa) {
            $st = db()->prepare(
                'INSERT INTO ipa_360 (avaliado, organizacao, relacao, respostas, score_a, score_c, score_p, score_e, total, ip, empresa_id)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            $st->execute([$avaliado, $org, $relacao, json_encode($data['respostas']),
                          $s['A'], $s['C'], $s['P'], $s['E'], array_sum($s), $ip, $empresa[0]]);
        } else {
            $st = db()->prepare(
                'INSERT INTO ipa_360 (avaliado, organizacao, relacao, respostas, score_a, score_c, score_p, score_e, total, ip)
                 VALUES (?,?,?,?,?,?,?,?,?,?)');
            $st->execute([$avaliado, $org, $relacao, json_encode($data['respostas']),
                          $s['A'], $s['C'], $s['P'], $s['E'], array_sum($s), $ip]);
        }
        gravar_palavras('ipa_360_palavras', 'avaliacao_id', (int)db()->lastInsertId(), $data['respostas']);
        db()->commit();
        out(['ok' => true, 'code' => 'saved_360']);
    }

    /* ----- diagnóstico IPA (autoavaliação) ----- */
    $nome = limpar($data['nome'] ?? '');
    $org = limpar($data['organizacao'] ?? '');
    $funcao = limpar($data['funcao'] ?? '');
    $cid = limpar($data['id'] ?? '');
    $empresa = resolver_empresa($data['empresa'] ?? '');
    if ($empresa) $org = $empresa[1];

    /* link pessoal (?f=): a identificação e a empresa vêm do cadastro feito
       pelo responsável — o respondente não consegue alterá-las */
    $funcionarioId = null;
    if (!empty($data['funcionario'])) {
        $f = resolver_funcionario($data['funcionario']);
        if (!$f) out(['ok' => false, 'code' => 'funcionario_invalido']);
        $funcionarioId = (int)$f['id'];
        $nome = $f['nome']; $funcao = $f['funcao']; $org = $f['organizacao'];
        $empresa = [(int)$f['empresa_id'], (string)$f['organizacao']];
    }

    if ($nome === '' || $org === '' || $funcao === '' || $cid === '') out(['ok' => false, 'code' => 'missing_fields']);
    if (empty($data['consentimento'])) out(['ok' => false, 'code' => 'missing_consent']);
    $erro = validar_respostas($data['respostas'] ?? null);
    if ($erro) out(['ok' => false, 'code' => $erro]);

    /* Tempo de espera para um novo preenchimento (definido pelo administrador;
       padrão de 6 meses) — aplicado SOMENTE ao funcionário cadastrado que acessa
       pelo código exclusivo (quem entra pelo link aberto da empresa não é
       bloqueado). Registros excluídos e o reenvio da mesma resposta (fila do
       navegador) não contam como preenchimento anterior. */
    $espera = espera_config();
    if ($funcionarioId && $espera['valor'] > 0) {
        $limite = gmdate('Y-m-d H:i:s', strtotime('-' . $espera['intervalo']));
        $st = db()->prepare('SELECT criado_em FROM ipa_respostas WHERE funcionario_id = ? AND criado_em > ? AND cliente_id <> ?' . ativos() . ' ORDER BY criado_em DESC LIMIT 1');
        $st->execute([$funcionarioId, $limite, $cid]);
        $recente = $st->fetchColumn();
        if ($recente) {
            $proxima = gmdate('d/m/Y', strtotime((string)$recente . ' +' . $espera['intervalo']));
            out(['ok' => false, 'code' => 'preenchimento_recente',
                 'dica' => 'Você já preencheu o IPA em ' . gmdate('d/m/Y', strtotime((string)$recente)) .
                           '. Um novo preenchimento será possível a partir de ' . $proxima .
                           ' — o intervalo de ' . $espera['texto'] . ' permite verificar a mudança comportamental com base nas recomendações do seu relatório. Casos especiais: fale com o responsável da sua empresa.']);
        }
    }

    $s = calcular_scores($data['respostas']);
    [$predominante, $regra] = classificar($s);
    $token = bin2hex(random_bytes(16));

    $colunas = ['cliente_id', 'token', 'organizacao', 'nome', 'funcao', 'consentimento', 'respostas',
                'score_a', 'score_c', 'score_p', 'score_e', 'total', 'predominante', 'regra', 'ip'];
    $valores = [$cid, $token, $org, $nome, $funcao, limpar($data['consentimento']),
                json_encode($data['respostas']), $s['A'], $s['C'], $s['P'], $s['E'],
                array_sum($s), $predominante, $regra, $ip];
    if ($empresa) { $colunas[] = 'empresa_id'; $valores[] = $empresa[0]; }
    if ($funcionarioId) { $colunas[] = 'funcionario_id'; $valores[] = $funcionarioId; }

    db()->beginTransaction();
    $st = db()->prepare('INSERT INTO ipa_respostas (' . implode(', ', $colunas) . ') VALUES (' .
                        implode(',', array_fill(0, count($colunas), '?')) . ')');
    $st->execute($valores);
    $novoId = (int)db()->lastInsertId();
    gravar_palavras('ipa_respostas_palavras', 'resposta_id', $novoId, $data['respostas']);
    db()->commit();
    /* análise por seções: as seções já entram na fila, para a tarefa agendada
       concluir mesmo que a página seja fechada logo em seguida */
    if (ia_secoes_ativo()) { try { ia_secoes_criar($novoId); } catch (Throwable $e) { /* a tela cria ao consultar */ } }

    /* forma de entrega do relatório completo: 'auto' só vale para funcionário
       cadastrado (é dele o e-mail de destino) de empresa que escolheu assim */
    $modo = $funcionarioId ? empresa_rel_envio($empresa[0]) : 'gestor';
    $entrega = in_array($modo, ['auto', 'auto_ia'], true) ? $modo : 'gestor';
    out(['ok' => true, 'code' => 'saved', 'entrega' => $entrega, 'ia_secoes' => ia_secoes_ativo()]);

} catch (PDOException $e) {
    try { if (db()->inTransaction()) db()->rollBack(); } catch (Throwable $x) {}
    /* 23000 = violação de chave única (reenvio da fila com o mesmo cliente_id) */
    if ($e->getCode() === '23000') out(['ok' => true, 'code' => 'duplicate_ignored']);
    out(['ok' => false, 'code' => 'db_error']);
} catch (Throwable $e) {
    try { if (db()->inTransaction()) db()->rollBack(); } catch (Throwable $x) {}
    out(['ok' => false, 'code' => 'error']);
}
