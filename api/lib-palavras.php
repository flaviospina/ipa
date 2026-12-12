<?php
/* ============================================================
   IPA — Palavras do instrumento (tabela ipa_palavras)

   As 36 palavras do questionário ficam no banco e são cadastradas
   pela Administração:
     • Núcleo Duro (ND)       — comum a todos os segmentos;
     • Núcleo Específico (NE) — um conjunto por segmento. O conjunto
       PADRÃO (segmento_id = 0, Vendas Consultivas B2B) vale para os
       segmentos que ainda não têm palavras próprias completas.

   Estrutura fixa (a regra de cálculo não muda): 3 palavras por
   estilo em cada momento = 12 por momento, 36 no total. O que a
   Administração escolhe é quantas dessas 3 são do Núcleo Duro
   (configuração palavras_nd, de 0 a 3); as demais são do Núcleo
   Específico.

   Enquanto api/migracao-administracao.sql não for importada, vale
   a matriz embutida no sistema (webapp/js/data.js e EXPECTED).
   ============================================================ */

const PAL_ESTILOS = ['A', 'C', 'P', 'E'];
const PAL_NOMES_ESTILO = ['A' => 'Atenção', 'C' => 'Comunicação', 'P' => 'Procedimento', 'E' => 'Equilíbrio Dinâmico'];
const PAL_MOMENTOS = [1 => 'Início', 2 => 'Durante', 3 => 'Término'];
/* textos de cada palavra: campo => [nome na tela, tamanho máximo] */
const PAL_TEXTOS = [
    'palavra'     => ['palavra', 40],
    'significado' => ['significado', 500],
    'risco'       => ['risco para o cliente quando falta', 500],
    'uso_baixo'   => ['leitura da pontuação baixa', 500],
    'uso_alto'    => ['leitura da valorização excessiva', 500],
    'frase'       => ['frase do relatório', 100],
    'moderar'     => ['como modular', 500],
    'fortalecer'  => ['como fortalecer', 500],
];

/* a tabela existe e tem palavras? */
function pal_disponivel(): bool {
    static $ok = null;
    if ($ok === null) {
        try { $ok = (int)db()->query('SELECT COUNT(*) FROM ipa_palavras')->fetchColumn() > 0; }
        catch (Throwable $e) { $ok = false; }
    }
    return $ok;
}

/* quantas palavras do Núcleo Duro por estilo em cada momento (0 a 3) */
function pal_nd(): int {
    $k = (int)cfg_get('palavras_nd', '1');
    return max(0, min(3, $k));
}

/* todas as palavras em uso (não substituídas), na ordem da matriz */
function pal_linhas(bool $recarregar = false): array {
    static $linhas = null;
    if ($linhas === null || $recarregar) {
        $linhas = db()->query('SELECT * FROM ipa_palavras WHERE excluido_em IS NULL ORDER BY quadro, estilo, grupo, ordem, id')->fetchAll();
        foreach ($linhas as &$l) {
            foreach (['id', 'segmento_id', 'quadro', 'ordem'] as $c) $l[$c] = (int)$l[$c];
        }
        unset($l);
    }
    return $linhas;
}

/* posições (quadro, estilo, ordem) que um grupo precisa ter preenchidas, dado k */
function pal_posicoes(string $grupo, int $k): array {
    $n = $grupo === 'ND' ? $k : 3 - $k;
    $pos = [];
    foreach ([1, 2, 3] as $q) foreach (PAL_ESTILOS as $st) for ($o = 1; $o <= $n; $o++) $pos[] = [$q, $st, $o];
    return $pos;
}

/* palavras de um grupo/segmento indexadas pela posição "q|st|ordem" */
function pal_do_grupo(string $grupo, int $seg): array {
    $r = [];
    foreach (pal_linhas() as $l) {
        if ($l['grupo'] === $grupo && $l['segmento_id'] === ($grupo === 'ND' ? 0 : $seg)) {
            $r[$l['quadro'] . '|' . $l['estilo'] . '|' . $l['ordem']] = $l;
        }
    }
    return $r;
}

/* posições que faltam (texto legível) para o grupo ficar completo */
function pal_faltas(string $grupo, int $seg, ?int $k = null): array {
    $k = $k ?? pal_nd();
    $tem = pal_do_grupo($grupo, $seg);
    $f = [];
    foreach (pal_posicoes($grupo, $k) as [$q, $st, $o]) {
        if (!isset($tem["$q|$st|$o"])) $f[] = PAL_MOMENTOS[$q] . ' · ' . PAL_NOMES_ESTILO[$st] . ' · ' . $o . 'ª palavra';
    }
    return $f;
}

/* o segmento tem Núcleo Específico próprio e completo? */
function pal_segmento_proprio(int $seg, ?int $k = null): bool {
    if ($seg <= 0) return false;
    $k = $k ?? pal_nd();
    if ($k === 3) return false;                       // não há Núcleo Específico em uso
    return !pal_faltas('NE', $seg, $k);
}

/* as 36 palavras que valem para um segmento, agrupadas por quadro.
   Devolve null se o conjunto padrão estiver incompleto (não deve acontecer:
   a tela não deixa) — aí vale a matriz embutida. */
function pal_conjunto(int $seg): ?array {
    if (!pal_disponivel()) return null;
    $k = pal_nd();
    $nd = pal_do_grupo('ND', 0);
    $ne = pal_do_grupo('NE', pal_segmento_proprio($seg, $k) ? $seg : 0);
    $m = [1 => [], 2 => [], 3 => []];
    foreach ([1, 2, 3] as $q) {
        foreach (PAL_ESTILOS as $st) {
            for ($o = 1; $o <= $k; $o++)      { if (!isset($nd["$q|$st|$o"])) return null; $m[$q][] = $nd["$q|$st|$o"]; }
            for ($o = 1; $o <= 3 - $k; $o++)  { if (!isset($ne["$q|$st|$o"])) return null; $m[$q][] = $ne["$q|$st|$o"]; }
        }
    }
    return $m;
}

/* matriz no formato que o questionário usa (substitui a embutida no navegador) */
function pal_matriz(int $seg): ?array {
    try {
        $c = pal_conjunto($seg);
        if (!$c) return null;
        $out = [];
        foreach ($c as $q => $linhas) {
            $ps = [];
            foreach ($linhas as $l) {
                $ps[] = ['id' => $l['codigo'], 'w' => $l['palavra'], 'st' => $l['estilo'], 'nd' => $l['grupo'] === 'ND',
                         'sig' => $l['significado'], 'risco' => $l['risco'], 'baixo' => $l['uso_baixo'], 'alto' => $l['uso_alto'],
                         'frase' => $l['frase'], 'moderar' => $l['moderar'], 'fortalecer' => $l['fortalecer']];
            }
            $out[] = ['id' => $q, 'palavras' => $ps];
        }
        return $out;
    } catch (Throwable $e) { return null; }
}

/* segmento de uma empresa (0 = sem segmento) */
function pal_segmento_empresa(int $empresaId): int {
    if ($empresaId <= 0 || !migr_segmentos()) return 0;
    try {
        $st = db()->prepare('SELECT segmento_id FROM ipa_empresas WHERE id = ?');
        $st->execute([$empresaId]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

/* catálogo de TODAS as palavras já cadastradas (em uso ou substituídas):
   código => [quadro, estilo, significado]. Serve para conferir e pontuar as
   respostas e para a IA. Junta a matriz embutida ($embutida: quadro => códigos
   na ordem A,A,A,C,C,C,P,P,P,E,E,E), que continua valendo como reserva. */
function pal_catalogo(array $embutida = []): array {
    static $cat = null;
    if ($cat !== null) return $cat;
    $cat = [];
    foreach ($embutida as $q => $ids) {
        foreach ($ids as $i => $id) $cat[$id] = ['q' => (int)$q, 'st' => PAL_ESTILOS[intdiv($i, 3)], 'sig' => ''];
    }
    try {
        foreach (db()->query('SELECT codigo, quadro, estilo, significado FROM ipa_palavras')->fetchAll() as $l) {
            $cat[$l['codigo']] = ['q' => (int)$l['quadro'], 'st' => $l['estilo'], 'sig' => (string)$l['significado']];
        }
    } catch (Throwable $e) { /* tabela ausente: só a matriz embutida */ }
    return $cat;
}

/* código novo e único para uma palavra: Q<quadro>_<PALAVRA SEM ACENTOS> */
function pal_novo_codigo(int $quadro, string $palavra): string {
    $s = strtr(mb_strtoupper($palavra), ['Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A','Ä'=>'A','É'=>'E','È'=>'E','Ê'=>'E','Ë'=>'E',
        'Í'=>'I','Ì'=>'I','Î'=>'I','Ï'=>'I','Ó'=>'O','Ò'=>'O','Ô'=>'O','Õ'=>'O','Ö'=>'O','Ú'=>'U','Ù'=>'U','Û'=>'U','Ü'=>'U','Ç'=>'C','Ñ'=>'N']);
    $s = preg_replace('/[^A-Z0-9]+/', '_', $s);
    $s = trim($s, '_');
    if ($s === '') $s = 'PALAVRA';
    $base = 'Q' . $quadro . '_' . substr($s, 0, 40);
    $st = db()->prepare('SELECT COUNT(*) FROM ipa_palavras WHERE codigo = ?');
    for ($n = 1; $n < 500; $n++) {
        $cod = $n === 1 ? $base : $base . '_' . $n;
        $st->execute([$cod]);
        if ((int)$st->fetchColumn() === 0) return $cod;
    }
    return $base . '_' . bin2hex(random_bytes(3));
}
