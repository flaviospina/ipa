<?php
/* ============================================================
   IPA — Registro de atividades (quem fez o quê e quando)

   Cada ação que altera dados na Administração ou na Área da
   Empresa, e cada entrada/saída, gera uma linha em
   ipa_atividades com: data e hora (UTC), quem fez (administrador
   ou responsável + empresa), o que fez, sobre qual item, o que
   mudou e o IP.

   • O registro é só de leitura: não há ação que altere ou apague.
   • Senhas, chaves e códigos de acesso NUNCA são gravados.
   • Os pedidos e as trocas de senha por "Esqueci a senha" são gravados
     pela lib-acesso.php (sem a senha e sem o link).
   • Enquanto a tabela não existir (api/migracao-administracao.sql
     ainda não importada) nada é gravado e nada deixa de funcionar.
   ============================================================ */

/* ação => [categoria, o que fez, tabela do item, coluna com o nome do item]
   Em "o que fez", "A|B" significa: A quando ativa/cria, B quando desativa/altera. */
const ATIVIDADES = [
    'admin_login'        => ['Acesso', 'Entrou na Administração', null, null],
    'gestor_login'       => ['Acesso', 'Entrou na Área da Empresa', null, null],
    'logout'             => ['Acesso', 'Saiu do sistema', null, null],

    'admin_create'       => ['Administradores', 'Criou a conta de administrador', null, null],
    'admin_toggle'       => ['Administradores', 'Ativou a conta de administrador|Desativou a conta de administrador', 'ipa_admins', 'nome'],
    'admin_senha'        => ['Administradores', 'Redefiniu a senha do administrador', 'ipa_admins', 'nome'],

    'empresa_create'     => ['Empresas', 'Cadastrou a empresa', null, null],
    'empresa_update'     => ['Empresas', 'Alterou o cadastro da empresa', 'ipa_empresas', 'nome'],
    'empresa_segmento'   => ['Empresas', 'Alterou o segmento da empresa', 'ipa_empresas', 'nome'],
    'empresa_toggle'     => ['Empresas', 'Ativou a empresa|Desativou a empresa', 'ipa_empresas', 'nome'],
    'empresa_excluir'    => ['Empresas', 'Excluiu a empresa', 'ipa_empresas', 'nome'],
    'empresa_restaurar'  => ['Empresas', 'Restaurou a empresa', 'ipa_empresas', 'nome'],
    'entrega_set'        => ['Empresas', 'Alterou a forma de entrega do relatório', null, null],

    'gestor_create'      => ['Responsáveis', 'Cadastrou o responsável', null, null],
    'gestor_update'      => ['Responsáveis', 'Alterou o cadastro do responsável', 'ipa_gestores', 'nome'],
    'gestor_toggle'      => ['Responsáveis', 'Ativou o responsável|Desativou o responsável', 'ipa_gestores', 'nome'],
    'gestor_senha'       => ['Responsáveis', 'Redefiniu a senha do responsável', 'ipa_gestores', 'nome'],
    'gestor_excluir'     => ['Responsáveis', 'Excluiu o responsável', 'ipa_gestores', 'nome'],
    'gestor_restaurar'   => ['Responsáveis', 'Restaurou o responsável', 'ipa_gestores', 'nome'],
    'gestor_admin_toggle' => ['Administradores', 'Concedeu acesso de administrador ao responsável|Retirou o acesso de administrador do responsável', 'ipa_gestores', 'nome'],

    'func_create'        => ['Funcionários', 'Cadastrou o funcionário', null, null],
    'func_update'        => ['Funcionários', 'Alterou o cadastro do funcionário', 'ipa_funcionarios', 'nome'],
    'func_toggle'        => ['Funcionários', 'Ativou o funcionário|Desativou o funcionário', 'ipa_funcionarios', 'nome'],
    'func_excluir'       => ['Funcionários', 'Excluiu o funcionário', 'ipa_funcionarios', 'nome'],
    'func_restaurar'     => ['Funcionários', 'Restaurou o funcionário', 'ipa_funcionarios', 'nome'],
    'func_convite'       => ['Convites e envios', 'Enviou convite para preencher o IPA', null, null],
    'func_relatorio'     => ['Convites e envios', 'Enviou o relatório completo por e-mail', 'ipa_funcionarios', 'nome'],

    'resposta_update'    => ['Registros de IPA', 'Corrigiu a identificação do registro', 'ipa_respostas', 'nome'],
    'resposta_excluir'   => ['Registros de IPA', 'Excluiu o registro de IPA', 'ipa_respostas', 'nome'],
    'resposta_restaurar' => ['Registros de IPA', 'Restaurou o registro de IPA', 'ipa_respostas', 'nome'],
    'aval360_excluir'    => ['Registros de IPA', 'Excluiu a avaliação 360° de', 'ipa_360', 'avaliado'],
    'aval360_restaurar'  => ['Registros de IPA', 'Restaurou a avaliação 360° de', 'ipa_360', 'avaliado'],

    'segmento_salvar'    => ['Segmentos e funções', 'Criou o segmento|Renomeou o segmento', 'ipa_segmentos', 'nome'],
    'segmento_excluir'   => ['Segmentos e funções', 'Excluiu o segmento', 'ipa_segmentos', 'nome'],
    'segmento_restaurar' => ['Segmentos e funções', 'Restaurou o segmento', 'ipa_segmentos', 'nome'],
    'funcao_salvar'      => ['Segmentos e funções', 'Criou a função|Renomeou a função', 'ipa_segmento_funcoes', 'nome'],
    'funcao_excluir'     => ['Segmentos e funções', 'Excluiu a função', 'ipa_segmento_funcoes', 'nome'],

    'config_set'         => ['Configurações', 'Alterou o tempo de espera para novo preenchimento', null, null],

    'palavra_salvar'     => ['Palavras', 'Cadastrou a palavra|Alterou a palavra', 'ipa_palavras', 'palavra'],
    'palavra_excluir'    => ['Palavras', 'Retirou a palavra', 'ipa_palavras', 'palavra'],
    'palavras_copiar'    => ['Palavras', 'Copiou o conjunto padrão para o segmento', null, null],
    'palavras_padrao'    => ['Palavras', 'Voltou a usar o conjunto padrão no segmento', null, null],
    'palavras_qtd'       => ['Palavras', 'Alterou a quantidade de palavras do Núcleo Duro', null, null],
];

/* campos comparados (antes → depois) nas alterações, com o nome que aparece no registro */
const ATIV_CAMPOS = [
    'nome' => 'nome', 'email' => 'e-mail', 'funcao' => 'função', 'cargo' => 'cargo',
    'area_atuacao' => 'área de atuação', 'segmento' => 'segmento', 'obs' => 'observação',
    'rel_envio' => 'entrega do relatório',
    'palavra' => 'palavra', 'significado' => 'significado', 'risco' => 'risco', 'uso_baixo' => 'pontuação baixa',
    'uso_alto' => 'valorização excessiva', 'frase' => 'frase do relatório', 'moderar' => 'como modular', 'fortalecer' => 'como fortalecer',
];

/* a tabela do registro existe neste banco? */
function ativ_disponivel(): bool {
    static $ok = null;
    if ($ok === null) {
        try { db()->query('SELECT id FROM ipa_atividades LIMIT 1'); $ok = true; }
        catch (Throwable $e) { $ok = false; }
    }
    return $ok;
}

/* quem está fazendo a ação, lido da sessão */
function ativ_ator(): array {
    if (!empty($_SESSION['admin'])) {
        return ['tipo' => 'admin', 'id' => (int)($_SESSION['admin_id'] ?? 0),
                'nome' => (string)($_SESSION['admin_nome'] ?? 'Administrador'), 'empresa_id' => null, 'empresa' => ''];
    }
    if (!empty($_SESSION['gestor_id'])) {
        return ['tipo' => 'gestor', 'id' => (int)$_SESSION['gestor_id'],
                'nome' => (string)($_SESSION['gestor_nome'] ?? ''), 'empresa_id' => (int)($_SESSION['empresa_id'] ?? 0),
                'empresa' => (string)($_SESSION['empresa_nome'] ?? '')];
    }
    return ['tipo' => '', 'id' => 0, 'nome' => '', 'empresa_id' => null, 'empresa' => ''];
}

function ativ_curto(string $v, int $n = 120): string {
    $v = trim(preg_replace('/\s+/u', ' ', $v));
    return mb_strlen($v) > $n ? mb_substr($v, 0, $n - 1) . '…' : $v;
}

function ativ_nome_empresa(?int $id): string {
    if (!$id) return '';
    try {
        $st = db()->prepare('SELECT nome FROM ipa_empresas WHERE id = ?');
        $st->execute([$id]);
        return (string)$st->fetchColumn();
    } catch (Throwable $e) { return ''; }
}

function ativ_linha(?string $tabela, int $id): ?array {
    if (!$tabela || $id <= 0) return null;
    try {
        $st = db()->prepare("SELECT * FROM {$tabela} WHERE id = ?");
        $st->execute([$id]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) { return null; }
}

/* grava uma linha no registro (nunca interrompe a ação que o chamou) */
function ativ_registrar(string $categoria, string $acao, string $alvo = '', string $detalhe = '',
                        ?int $empresaId = null, ?array $ator = null): void {
    if (!ativ_disponivel()) return;
    try {
        $ator = $ator ?: ativ_ator();
        if ($empresaId === null && !empty($ator['empresa_id'])) $empresaId = (int)$ator['empresa_id'];
        $empresa = $empresaId ? ativ_nome_empresa($empresaId) : '';
        $st = db()->prepare('INSERT INTO ipa_atividades
            (criado_em, ator_tipo, ator_id, ator_nome, empresa_id, empresa_nome, categoria, acao, alvo, detalhe, ip)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $st->execute([gmdate('Y-m-d H:i:s'), $ator['tipo'] !== '' ? $ator['tipo'] : 'visitante', (int)$ator['id'],
                      ativ_curto((string)$ator['nome'], 190), $empresaId ?: null, ativ_curto($empresa, 190),
                      $categoria, ativ_curto($acao, 190), ativ_curto($alvo, 250), ativ_curto($detalhe, 1000),
                      /* ação do próprio sistema (envio no prazo): sem IP, para não parecer feita por quem abriu a tela */
                      $ator['tipo'] === 'sistema' ? '' : mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
    } catch (Throwable $e) { /* o registro nunca derruba o fluxo */ }
}

/* chamado ANTES de a ação rodar: guarda quem está fazendo e como o item estava */
function ativ_preparar(string $action, array $data): void {
    $GLOBALS['ativ'] = null;
    if (!isset(ATIVIDADES[$action]) || !ativ_disponivel()) return;
    [, , $tabela] = ATIVIDADES[$action];
    $id = (int)($data['id'] ?? 0);
    $a = ['action' => $action, 'data' => $data, 'ator' => ativ_ator(),
          'antes' => ativ_linha($tabela, $id), 'extra' => ''];
    if ($action === 'logout' && $a['ator']['tipo'] === '') return;          // ninguém estava logado
    /* o responsável só age sobre a própria empresa: item de outra empresa não é alterado nem registrado */
    if ($a['ator']['tipo'] === 'gestor' && $a['antes'] && isset($a['antes']['empresa_id'])
        && (int)$a['antes']['empresa_id'] !== (int)$a['ator']['empresa_id']) return;
    if ($action === 'config_set') { try { $a['extra'] = espera_config()['texto']; } catch (Throwable $e) {} }
    if ($action === 'entrega_set') {
        $emp = $a['ator']['tipo'] === 'admin' ? (int)($data['empresa_id'] ?? 0) : (int)$a['ator']['empresa_id'];
        $a['antes'] = ativ_linha('ipa_empresas', $emp);
    }
    $GLOBALS['ativ'] = $a;
}

/* chamado quando a ação responde: grava o que aconteceu */
function ativ_concluir(array $resposta): void {
    $a = $GLOBALS['ativ'] ?? null;
    $GLOBALS['ativ'] = null;                 // cada pedido gera no máximo uma linha
    if (!$a) return;
    $action = $a['action']; $data = $a['data'];
    [$categoria, $rotulo, $tabela, $colNome] = ATIVIDADES[$action];
    $ok = !empty($resposta['ok']);
    $login = ($action === 'admin_login' || $action === 'gestor_login');
    $rot = explode('|', $rotulo);

    /* entrada recusada também fica registrada (sem a senha) */
    if ($login && !$ok) {
        $quem = trim((string)($data['email'] ?? '')) !== '' ? (string)$data['email'] : 'chave mestra';
        $motivo = ($resposta['code'] ?? '') === 'muitas_tentativas' ? 'bloqueada por excesso de tentativas' : 'credenciais inválidas';
        ativ_registrar('Acesso', 'Entrada recusada na ' . ($action === 'admin_login' ? 'Administração' : 'Área da Empresa'),
                       $quem, $motivo, null, ['tipo' => 'visitante', 'id' => 0, 'nome' => ativ_curto($quem, 190), 'empresa_id' => null]);
        return;
    }
    if (!$ok) return;                         // ação não concluída: nada mudou

    $ator = ($login) ? ativ_ator() : $a['ator'];   // no login, quem fez só existe depois
    $antes = $a['antes'];
    $id = (int)($data['id'] ?? 0);
    $depois = ativ_linha($tabela, (int)($resposta['id'] ?? 0) ?: $id);     // em substituições o item novo tem outro id
    $empresaId = null; $alvo = ''; $detalhe = ''; $acao = $rot[0];

    if ($antes && isset($antes['empresa_id'])) $empresaId = (int)$antes['empresa_id'];
    if ($tabela === 'ipa_empresas') $empresaId = $id;
    if ($empresaId === null && !empty($data['empresa_id']) && $ator['tipo'] === 'admin') $empresaId = (int)$data['empresa_id'];
    if ($antes && $colNome) $alvo = (string)($antes[$colNome] ?? '');

    /* ativar × desativar */
    if (substr($action, -7) === '_toggle') $acao = !empty($data['ativo']) ? $rot[0] : ($rot[1] ?? $rot[0]);
    /* criar × renomear (segmento e função) */
    if ($action === 'segmento_salvar' || $action === 'funcao_salvar') {
        $acao = $id > 0 ? ($rot[1] ?? $rot[0]) : $rot[0];
        if ($id <= 0) $alvo = (string)($data['nome'] ?? '');
        if ($action === 'funcao_salvar' && $id <= 0 && !empty($data['segmento_id'])) {
            $sg = ativ_linha('ipa_segmentos', (int)$data['segmento_id']);
            if ($sg) $detalhe = 'segmento: ' . $sg['nome'];
        }
    }
    /* cadastros novos: o nome vem do que foi enviado */
    if (substr($action, -7) === '_create') {
        $alvo = (string)($data['nome'] ?? '');
        if (!empty($data['email'])) $detalhe = 'e-mail: ' . mb_strtolower(trim((string)$data['email']));
    }
    /* alterações: o que mudou, campo a campo */
    if ($antes && $depois) {
        $mud = [];
        foreach (ATIV_CAMPOS as $campo => $nomeCampo) {
            if (!array_key_exists($campo, $antes) || !array_key_exists($campo, $depois)) continue;
            $x = (string)$antes[$campo]; $y = (string)$depois[$campo];
            if ($x !== $y) $mud[] = $nomeCampo . ': "' . ativ_curto($x, 80) . '" → "' . ativ_curto($y, 80) . '"';
        }
        if (array_key_exists('segmento_id', $antes) && $tabela === 'ipa_empresas'
            && (int)$antes['segmento_id'] !== (int)$depois['segmento_id']) {
            $s1 = ativ_linha('ipa_segmentos', (int)$antes['segmento_id']); $s2 = ativ_linha('ipa_segmentos', (int)$depois['segmento_id']);
            $mud[] = 'segmento: "' . ($s1['nome'] ?? '—') . '" → "' . ($s2['nome'] ?? '—') . '"';
        }
        if ($mud) $detalhe = implode('; ', $mud);
    }

    switch ($action) {
        case 'config_set':
            $detalhe = 'de "' . $a['extra'] . '" para "' . (string)($resposta['texto'] ?? '') . '"';
            break;
        case 'entrega_set':
            $empresaId = $antes ? (int)$antes['id'] : $empresaId;
            $alvo = $antes ? (string)$antes['nome'] : '';
            $nome = function (string $modo, int $dias): string {
                $n = ['auto' => 'automática ao concluir', 'gestor' => 'pelo responsável', 'lider' => 'em reunião com o líder da área',
                      'workshop' => 'em workshop da Equipe ACPE',
                      'prazo' => 'por e-mail, ' . $dias . ($dias === 1 ? ' dia' : ' dias') . ' após a conclusão do IPA'];
                return $n[$modo] ?? '—';
            };
            $detalhe = 'de "' . $nome((string)($antes['rel_envio'] ?? ''), (int)($antes['rel_envio_dias'] ?? 0))
                     . '" para "' . $nome((string)($resposta['rel_envio'] ?? ''), (int)($resposta['rel_envio_dias'] ?? 0)) . '"';
            break;
        case 'func_convite':
            $tipos = ['individual' => 'individual', 'area' => 'por área', 'segmento' => 'por segmento', 'todos' => 'todos os funcionários ativos'];
            $tipo = (string)($data['tipo'] ?? '');
            $alvo = $tipos[$tipo] ?? $tipo;
            if ($tipo === 'individual') { $f = ativ_linha('ipa_funcionarios', $id); if ($f) $alvo = (string)$f['nome']; }
            if (($tipo === 'area' || $tipo === 'segmento') && !empty($data['valor'])) $alvo .= ': ' . (string)$data['valor'];
            $detalhe = (int)($resposta['enviados'] ?? 0) . ' e-mail(s) enviado(s)'
                     . (!empty($resposta['falhas']) ? ', ' . count((array)$resposta['falhas']) . ' falha(s)' : '')
                     . (!empty($resposta['simulado']) ? ' (envio simulado)' : '');
            break;
        case 'func_relatorio':
            if (!empty($resposta['simulado'])) $detalhe = 'envio simulado';
            break;
        case 'palavra_salvar':
        case 'palavra_excluir':
            $l = $depois ?: $antes;
            if (!$antes && $action === 'palavra_salvar') { $acao = $rot[0]; $alvo = $l ? (string)$l['palavra'] : (string)($data['palavra'] ?? ''); }
            elseif ($action === 'palavra_salvar') $acao = !empty($resposta['substituida']) ? 'Substituiu a palavra' : ($rot[1] ?? $rot[0]);
            if ($l) {
                $sg = (int)$l['segmento_id'] > 0 ? ativ_linha('ipa_segmentos', (int)$l['segmento_id']) : null;
                $onde = [1 => 'Início', 2 => 'Durante', 3 => 'Término'][(int)$l['quadro']] . ' · '
                      . ['A' => 'Atenção', 'C' => 'Comunicação', 'P' => 'Procedimento', 'E' => 'Equilíbrio Dinâmico'][$l['estilo']] . ' · '
                      . ($l['grupo'] === 'ND' ? 'Núcleo Duro' : 'Núcleo Específico (' . ($sg ? $sg['nome'] : 'conjunto padrão') . ')');
                $detalhe = $onde . ($detalhe !== '' ? ' — ' . $detalhe : '');
            }
            break;
        case 'palavras_copiar':
        case 'palavras_padrao':
            $sg = ativ_linha('ipa_segmentos', (int)($data['segmento_id'] ?? 0));
            $alvo = $sg ? (string)$sg['nome'] : '';
            $detalhe = isset($resposta['copiadas']) ? $resposta['copiadas'] . ' palavra(s) copiada(s)' : (int)($resposta['retiradas'] ?? 0) . ' palavra(s) retirada(s)';
            break;
        case 'palavras_qtd':
            $detalhe = 'por estilo em cada momento: de ' . (int)($resposta['antes'] ?? 0) . ' para ' . (int)($resposta['nd_por_estilo'] ?? 0)
                     . ' (Núcleo Duro: ' . 12 * (int)($resposta['nd_por_estilo'] ?? 0) . '; Núcleo Específico: ' . 12 * (3 - (int)($resposta['nd_por_estilo'] ?? 0)) . '; total 36)';
            break;
        case 'gestor_create':
        case 'func_create':
            if ($empresaId === null && $ator['tipo'] === 'gestor') $empresaId = (int)$ator['empresa_id'];
            break;
        case 'admin_login':
        case 'gestor_login':
        case 'logout':
            $alvo = ''; $detalhe = '';
            break;
    }
    ativ_registrar($categoria, $acao, $alvo, $detalhe, $empresaId, $ator);
}
