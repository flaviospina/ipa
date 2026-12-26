<?php
/* ============================================================
   IPA — análise da IA por seções: guarda, entrega e e-mail
   (Fase 2: relatório rápido). Incluído pelo api.php.

   • cada seção de cada relatório é uma linha de ipa_ia_secoes;
   • antes de gerar, a seção é reservada (estado = gerando): dois
     pedidos simultâneos geram uma vez só;
   • o texto pronto fica guardado e é reaproveitado;
   • o relatório arquivado traz marcadores <!--IA:secao--> no lugar
     dos textos; o servidor os preenche na hora de entregar;
   • quando a análise termina, o servidor regrava a cópia em disco e,
     se a empresa escolheu "quando a análise ficar pronta", envia o
     e-mail do relatório completo.

   Tudo fica desligado enquanto IA_POR_SECOES não for true no
   config.php ou a migracao-ia-secoes.sql não tiver sido importada:
   nesse caso vale o fluxo anterior (pedido único, ação "ia").
   ============================================================ */

function ia_secoes_ativo(): bool {
    static $ok = null;
    if ($ok === null) {
        $ok = false;
        if (defined('IA_POR_SECOES') && IA_POR_SECOES) {
            try { db()->query('SELECT 1 FROM ipa_ia_secoes LIMIT 1'); $ok = true; }
            catch (Throwable $e) { $ok = false; }
        }
    }
    return $ok;
}

function ia_agora(int $deslocamento = 0): string { return gmdate('Y-m-d H:i:s', time() + $deslocamento); }

/* cria as linhas das seções de um relatório (não faz nada se já existem) */
function ia_secoes_criar(int $respostaId): void {
    $st = db()->prepare('INSERT IGNORE INTO ipa_ia_secoes (resposta_id, secao, estado, criado_em) VALUES (?, ?, ?, ?)');
    foreach (array_keys(IA_SECOES) as $secao) $st->execute([$respostaId, $secao, 'pendente', ia_agora()]);
}

/* linhas de um relatório: secao => linha */
function ia_secoes_linhas(int $respostaId): array {
    $st = db()->prepare('SELECT secao, estado, texto, tentativas, iniciado_em FROM ipa_ia_secoes WHERE resposta_id = ?');
    $st->execute([$respostaId]);
    $l = [];
    foreach ($st->fetchAll() as $r) $l[$r['secao']] = $r;
    return $l;
}

/* situação de uma linha para quem está de fora:
   pronta | gerando | pendente (pode ser pedida) | esgotada (tentativas no limite) */
function ia_secao_situacao(?array $linha): string {
    if (!$linha) return 'pendente';
    if ($linha['estado'] === 'pronta') return 'pronta';
    $travada = $linha['estado'] === 'gerando' && (string)$linha['iniciado_em'] < ia_agora(-IA_SECAO_TRAVADA);
    if ($linha['estado'] === 'gerando' && !$travada) return 'gerando';
    return (int)$linha['tentativas'] >= IA_SECAO_TENTATIVAS ? 'esgotada' : 'pendente';
}

/* o que a tela recebe: uma entrada por seção, na ordem do relatório */
function ia_secoes_publico(int $respostaId): array {
    $linhas = ia_secoes_linhas($respostaId);
    $lista = [];
    foreach (IA_SECOES as $secao => $def) {
        $sit = ia_secao_situacao($linhas[$secao] ?? null);
        $item = ['secao' => $secao, 'titulo' => $def['titulo'], 'estado' => $sit];
        if ($sit === 'pronta') {
            if ($secao === 'plano') $item['acoes'] = json_decode((string)$linhas[$secao]['texto'], true) ?: [];
            else $item['texto'] = (string)$linhas[$secao]['texto'];
        }
        $lista[] = $item;
    }
    return $lista;
}

/* nada mais a fazer: toda seção está pronta ou esgotou as tentativas */
function ia_secoes_encerradas(int $respostaId): bool {
    $linhas = ia_secoes_linhas($respostaId);
    foreach (array_keys(IA_SECOES) as $secao) {
        if (!in_array(ia_secao_situacao($linhas[$secao] ?? null), ['pronta', 'esgotada'], true)) return false;
    }
    return true;
}

/* teto diário (config.php): análises por dia, contadas pelas chamadas feitas */
function ia_teto_atingido(): bool {
    $teto = defined('IA_TETO_DIARIO') ? (int)IA_TETO_DIARIO : 0;
    if ($teto <= 0) return false;
    try {
        $st = db()->prepare('SELECT COALESCE(SUM(tentativas), 0) FROM ipa_ia_secoes WHERE iniciado_em >= ?');
        $st->execute([gmdate('Y-m-d 00:00:00')]);
        return (int)$st->fetchColumn() >= $teto * count(IA_SECOES);
    } catch (Throwable $e) { return false; }
}

/* reserva a seção para este pedido. Só um pedido consegue: os demais
   recebem false e devem apenas consultar a situação depois. */
function ia_secao_reservar(int $respostaId, string $secao): bool {
    $st = db()->prepare(
        "UPDATE ipa_ia_secoes SET estado = 'gerando', iniciado_em = ?, tentativas = tentativas + 1, erro = NULL
         WHERE resposta_id = ? AND secao = ? AND tentativas < ?
           AND (estado IN ('pendente', 'falhou') OR (estado = 'gerando' AND iniciado_em < ?))");
    $st->execute([ia_agora(), $respostaId, $secao, IA_SECAO_TENTATIVAS, ia_agora(-IA_SECAO_TRAVADA)]);
    return $st->rowCount() === 1;
}

/* gera (ou devolve) uma seção. $row = linha de ipa_respostas com id, nome,
   funcao, organizacao e respostas. Devolve a entrada pública da seção mais
   'ok' e, em falha, 'code' (ia_ocupada, ia_sem_conexao, ia_incompleta...). */
function ia_secao_processar(array $row, string $secao): array {
    $rid = (int)$row['id'];
    $def = IA_SECOES[$secao];
    $pronta = function () use ($rid, $secao, $def) {
        $l = ia_secoes_linhas($rid)[$secao] ?? null;
        $sit = ia_secao_situacao($l);
        $o = ['ok' => $sit === 'pronta', 'secao' => $secao, 'titulo' => $def['titulo'], 'estado' => $sit];
        if ($sit === 'pronta') {
            if ($secao === 'plano') $o['acoes'] = json_decode((string)$l['texto'], true) ?: [];
            else $o['texto'] = (string)$l['texto'];
        }
        return $o;
    };
    ia_secoes_criar($rid);
    if (!ia_secao_reservar($rid, $secao)) {
        $o = $pronta();
        if (!$o['ok']) $o['code'] = $o['estado'] === 'gerando' ? 'ia_em_andamento' : 'ia_esgotada';
        return $o;
    }
    $respostas = json_decode((string)$row['respostas'], true);
    $t0 = microtime(true);
    try {
        $r = gerar_secao(dados_do_respondente($row, is_array($respostas) ? $respostas : []), $secao);
    } catch (Throwable $e) {
        $r = ['ok' => false, 'code' => 'ia_erro_interno'];
    }
    $ms = (int)round((microtime(true) - $t0) * 1000);
    if (!empty($r['ok'])) {
        db()->prepare("UPDATE ipa_ia_secoes SET estado = 'pronta', texto = ?, concluido_em = ?, duracao_ms = ?, modelo = ?, erro = NULL
                       WHERE resposta_id = ? AND secao = ?")
            ->execute([(string)$r['texto'], ia_agora(), $ms, mb_substr((string)($r['modelo'] ?? ''), 0, 60), $rid, $secao]);
        return $pronta();
    }
    $code = (string)($r['code'] ?? 'ia_erro');
    db()->prepare("UPDATE ipa_ia_secoes SET estado = 'falhou', duracao_ms = ?, erro = ? WHERE resposta_id = ? AND secao = ?")
        ->execute([$ms, mb_substr($code . (isset($r['dica']) ? ': ' . $r['dica'] : ''), 0, 200), $rid, $secao]);
    $o = $pronta();
    $o['code'] = $code;
    return $o;
}

/* ---------- textos da IA no relatório arquivado ---------- */

function ia_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/* mesmo bloco que o relatório monta na tela (engine.js, iaBlock) */
function ia_bloco_html(string $titulo, string $texto): string {
    $paras = '';
    foreach (preg_split('/\n{2,}|\r\n\r\n/', $texto) as $p) {
        if (trim($p) !== '') $paras .= '<p>' . ia_h(trim($p)) . '</p>';
    }
    return $paras === '' ? '' : '<div class="rp-ia"><h4>✦ ' . ia_h($titulo) . '</h4>' . $paras . '</div>';
}

/* plano de ação personalizado (engine.js, iaPlano) */
function ia_plano_html(string $titulo, array $acoes): string {
    $itens = '';
    foreach ($acoes as $a) {
        $t = trim((string)($a['titulo'] ?? '')); $c = trim((string)($a['como'] ?? ''));
        if ($t !== '' && $c !== '') $itens .= '<li><div><strong>' . ia_h($t) . '.</strong> ' . ia_h($c) . '</div></li>';
    }
    return $itens === '' ? '' : '<div class="rp-ia rp-ia-plano"><h4>✦ ' . ia_h($titulo) . '</h4><ol class="rp-plan">' . $itens . '</ol></div>';
}

/* troca os marcadores <!--IA:secao--> pelos textos prontos. Relatórios
   arquivados antes desta fase não têm marcadores e saem como estão. */
function ia_preencher_relatorio(string $html, int $respostaId): string {
    if (strpos($html, '<!--IA:') === false) return $html;
    $linhas = [];
    try { $linhas = ia_secoes_linhas($respostaId); } catch (Throwable $e) { $linhas = []; }
    return preg_replace_callback('/<!--IA:([a-z]+)-->/', function ($m) use ($linhas) {
        $secao = $m[1];
        $l = $linhas[$secao] ?? null;
        if (!$l || $l['estado'] !== 'pronta' || !isset(IA_SECOES[$secao])) return '';
        if ($secao === 'plano') return ia_plano_html(IA_SECOES[$secao]['titulo'], json_decode((string)$l['texto'], true) ?: []);
        return ia_bloco_html(IA_SECOES[$secao]['titulo'], (string)$l['texto']);
    }, $html) ?? $html;
}

/* ---------- e-mail automático do relatório completo ---------- */

/* envia o relatório completo ao funcionário cadastrado, uma única vez, se a
   forma de entrega da empresa estiver em $modos. Devolve '' (nada a fazer),
   'enviado', 'simulado' ou 'falhou'. */
function entrega_automatica(string $cid, array $modos): string {
    $st = db()->prepare(
        "SELECT r.token, r.rel_email_em, f.nome, f.email, f.area_atuacao, f.segmento,
                f.empresa_id, e.nome AS organizacao
         FROM ipa_respostas r
         JOIN ipa_funcionarios f ON f.id = r.funcionario_id
         JOIN ipa_empresas e ON e.id = f.empresa_id
         WHERE r.cliente_id = ? AND r.relatorio IS NOT NULL AND r.relatorio <> '' LIMIT 1");
    $st->execute([$cid]);
    $rf = $st->fetch();
    if (!$rf || !empty($rf['rel_email_em']) || !in_array(empresa_rel_envio((int)$rf['empresa_id']), $modos, true)) return '';
    $envio = n8n_post('relatorio_ipa', 'Seu Relatório IPA completo — Perfil de Atendimento',
        [email_relatorio($rf, $rf['token'])], 'automatico', '');
    if (empty($envio['ok'])) return 'falhou';
    db()->prepare('UPDATE ipa_respostas SET rel_email_em = ? WHERE cliente_id = ?')->execute([gmdate('Y-m-d H:i:s'), $cid]);
    return !empty($envio['simulado']) ? 'simulado' : 'enviado';
}

/* chamada depois de cada seção: quando não há mais nada a gerar, fecha a
   análise — coluna ia_json (compatibilidade com telas antigas), cópia em
   disco com os textos e e-mail "quando a análise ficar pronta". */
function ia_secoes_finalizar(array $row): void {
    $rid = (int)$row['id'];
    if (!ia_secoes_encerradas($rid)) return;
    $l = ia_secoes_linhas($rid);
    $t = function (string $s) use ($l) { return ($l[$s]['estado'] ?? '') === 'pronta' ? (string)$l[$s]['texto'] : ''; };
    try {
        $compat = ['f4_predominante' => $t('interpretacao'), 'f4_secundario' => '', 'f5_momentos' => $t('momentos'), 'f5_grafico' => '',
                   'f6_talentos' => $t('talentos'), 'f6_desenvolver' => $t('desenvolvimento'),
                   'f7_recomendacoes' => $t('recomendacoes'), 'conclusao' => $t('conclusao'),
                   'f8_plano' => json_decode($t('plano'), true) ?: []];
        db()->prepare('UPDATE ipa_respostas SET ia_json = ? WHERE id = ?')
            ->execute([json_encode($compat, JSON_UNESCAPED_UNICODE), $rid]);
    } catch (Throwable $e) { /* a coluna é só compatibilidade */ }
    $cid = (string)($row['cliente_id'] ?? '');
    if ($cid === '') return;
    try {
        $st = db()->prepare('SELECT relatorio FROM ipa_respostas WHERE id = ? LIMIT 1');
        $st->execute([$rid]);
        $html = (string)$st->fetchColumn();
        if ($html !== '') arquivar_em_disco($cid, ia_preencher_relatorio($html, $rid));
    } catch (Throwable $e) { /* a cópia em disco é um extra */ }
    try { entrega_automatica($cid, ['auto_ia']); } catch (Throwable $e) { /* o gestor ainda pode enviar pela lista */ }
}

/* ---------- situação da análise para as telas de gestão ---------- */

/* $ids = ids de ipa_respostas. Devolve id => ['prontas' => n, 'total' => n,
   'situacao' => pronta | preparando | incompleta | sem_analise] */
function ia_secoes_resumo(array $ids): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $total = count(IA_SECOES);
    $out = [];
    if (!$ids) return $out;
    $linhas = [];
    try {
        $st = db()->query('SELECT resposta_id, secao, estado, tentativas, iniciado_em, texto FROM ipa_ia_secoes
                           WHERE resposta_id IN (' . implode(',', $ids) . ')');
        foreach ($st->fetchAll() as $r) $linhas[(int)$r['resposta_id']][$r['secao']] = $r;
    } catch (Throwable $e) { return $out; }
    foreach ($ids as $id) {
        if (empty($linhas[$id])) { $out[$id] = ['prontas' => 0, 'total' => $total, 'situacao' => 'sem_analise']; continue; }
        $prontas = 0; $abertas = 0;
        foreach (array_keys(IA_SECOES) as $secao) {
            $sit = ia_secao_situacao($linhas[$id][$secao] ?? null);
            if ($sit === 'pronta') $prontas++;
            elseif ($sit !== 'esgotada') $abertas++;
        }
        $out[$id] = ['prontas' => $prontas, 'total' => $total,
                     'situacao' => $prontas === $total ? 'pronta' : ($abertas > 0 ? 'preparando' : 'incompleta')];
    }
    return $out;
}

/* "Gerar de novo": volta as seções pedidas (ou todas) para a fila */
function ia_secoes_refazer(int $respostaId, bool $somenteFaltantes): int {
    ia_secoes_criar($respostaId);
    $sql = "UPDATE ipa_ia_secoes SET estado = 'pendente', tentativas = 0, erro = NULL, iniciado_em = NULL"
         . ($somenteFaltantes ? '' : ', texto = NULL, concluido_em = NULL')
         . ' WHERE resposta_id = ?' . ($somenteFaltantes ? " AND estado <> 'pronta'" : '');
    $st = db()->prepare($sql);
    $st->execute([$respostaId]);
    $n = $st->rowCount();
    db()->prepare('UPDATE ipa_respostas SET ia_json = NULL WHERE id = ?')->execute([$respostaId]);
    return $n;
}
