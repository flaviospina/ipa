<?php
/* ============================================================
   IPA — funções comuns ao api.php e ao admin.php
   • exclusão reversível (coluna excluido_em): o item some das telas
     e de todos os cálculos, mas continua no banco e pode ser restaurado;
   • configurações gerais (tabela ipa_config), como o tempo de espera
     para um funcionário cadastrado preencher o IPA de novo.
   Tudo aqui funciona também ANTES de a migracao-segmentos.sql ser
   importada: nesse caso nada é filtrado e valem os padrões.
   ============================================================ */

/* a migração de segmentos/exclusão já foi aplicada a este banco? */
function migr_segmentos(): bool {
    static $ok = null;
    if ($ok === null) {
        try {
            db()->query('SELECT excluido_em, segmento_id FROM ipa_empresas LIMIT 1');
            db()->query('SELECT excluido_em FROM ipa_respostas LIMIT 1');
            db()->query('SELECT valor FROM ipa_config LIMIT 1');
            $ok = true;
        } catch (Throwable $e) { $ok = false; }
    }
    return $ok;
}

/* a coluna existe neste banco? Usado para os acréscimos mais recentes da
   migracao-segmentos.sql (cargo do funcionário e exclusão de avaliações
   360°): enquanto ela não for importada de novo, o recurso fica desligado. */
function tem_coluna(string $tabela, string $coluna): bool {
    static $visto = [];
    $k = $tabela . '.' . $coluna;
    if (!isset($visto[$k])) {
        if (!preg_match('/^[a-z0-9_]+$/', $tabela . $coluna)) return false;
        try { db()->query("SELECT {$coluna} FROM {$tabela} LIMIT 1"); $visto[$k] = true; }
        catch (Throwable $e) { $visto[$k] = false; }
    }
    return $visto[$k];
}

/* itens da migracao-segmentos.sql que ainda faltam neste banco */
function migr_segmentos_faltas(): array {
    $f = [];
    if (!tem_coluna('ipa_funcionarios', 'cargo')) $f[] = 'cargo do funcionário';
    if (!tem_coluna('ipa_360', 'excluido_em')) $f[] = 'exclusão de avaliações 360°';
    return $f;
}

/* trecho de SQL que deixa de fora os itens excluídos. Ex.: ativos('r')
   devolve " AND r.excluido_em IS NULL" (ou '' antes da migração). */
function ativos(string $alias = ''): string {
    if (!migr_segmentos()) return '';
    return ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'excluido_em IS NULL';
}

/* o mesmo filtro para as avaliações 360° (coluna acrescentada depois) */
function ativos360(string $alias = ''): string {
    if (!tem_coluna('ipa_360', 'excluido_em')) return '';
    return ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'excluido_em IS NULL';
}

function cfg_get(string $chave, string $padrao): string {
    if (!migr_segmentos()) return $padrao;
    try {
        $st = db()->prepare('SELECT valor FROM ipa_config WHERE chave = ? LIMIT 1');
        $st->execute([$chave]);
        $v = $st->fetchColumn();
        return ($v === false || $v === null || $v === '') ? $padrao : (string)$v;
    } catch (Throwable $e) { return $padrao; }
}

function cfg_set(string $chave, string $valor): void {
    $st = db()->prepare('UPDATE ipa_config SET valor = ? WHERE chave = ?');
    $st->execute([$valor, $chave]);
    if (!$st->rowCount()) {
        $n = db()->prepare('SELECT COUNT(*) FROM ipa_config WHERE chave = ?');
        $n->execute([$chave]);
        if (!(int)$n->fetchColumn()) {
            db()->prepare('INSERT INTO ipa_config (chave, valor) VALUES (?, ?)')->execute([$chave, $valor]);
        }
    }
}

/* Tempo de espera para um funcionário cadastrado preencher o IPA de novo,
   definido pelo administrador. Padrão: 6 meses. valor 0 = sem espera. */
const ESPERA_UNIDADES = [
    'dias'    => ['days',   'dia',    'dias'],
    'semanas' => ['weeks',  'semana', 'semanas'],
    'meses'   => ['months', 'mês',    'meses'],
    'anos'    => ['years',  'ano',    'anos'],
];
function espera_config(): array {
    $valor = max(0, min(999, (int)cfg_get('espera_valor', '6')));
    $unidade = cfg_get('espera_unidade', 'meses');
    if (!isset(ESPERA_UNIDADES[$unidade])) $unidade = 'meses';
    [$en, $sing, $plur] = ESPERA_UNIDADES[$unidade];
    return ['valor' => $valor, 'unidade' => $unidade,
            'intervalo' => $valor . ' ' . $en,                       // para o cálculo de datas
            'texto' => $valor . ' ' . ($valor === 1 ? $sing : $plur)]; // para mensagens
}
