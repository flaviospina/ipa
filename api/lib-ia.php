<?php
/* ============================================================
   IPA — análise personalizada por IA (Google Gemini)
   Incluído pelo api.php. A IA nunca calcula: recebe os números
   prontos do sistema e escreve somente os textos, fundamentada
   nos documentos de api/referencia/ e nas regras editoriais
   (tom condicional; o positivo sempre antes do negativo).
   A IA é um complemento: se falhar ou não estiver configurada,
   o relatório completo continua íntegro.
   ============================================================ */

const IA_NOMES_ESTILO = ['A' => 'Centrado na Atenção', 'C' => 'Centrado na Comunicação',
                         'P' => 'Centrado no Procedimento', 'E' => 'Centrado no Equilíbrio Dinâmico'];
const IA_MOMENTOS = [1 => 'Início', 2 => 'Durante', 3 => 'Término'];
const IA_ESPERADO = [1 => 'A', 2 => 'P', 3 => 'C'];

/* Contexto ENXUTO para a IA (velocidade): síntese operacional completa +
   Revisão Final apenas do estilo predominante + mudança comportamental.
   Os originais ficam em referencia/; a Administração pode publicar versões
   novas pela aba "Textos e documentos" (lib-conteudos.php). */
function contexto_ia(string $predKey): string {
    /* cada documento é o original de referencia/ ou a versão publicada na Administração (cont_doc) */
    $estilo = in_array($predKey, ['A', 'C', 'P', 'E'], true) ? $predKey : 'A';
    $txt = "\n\n===== SÍNTESE DA METODOLOGIA =====\n\n" . cont_doc('sintese');
    $doc = cont_doc('estilo_' . $estilo);
    if ($doc !== '') $txt .= "\n\n===== REVISÃO FINAL DO ESTILO PREDOMINANTE =====\n\n" . $doc;
    $mud = cont_doc('mudanca');
    if ($mud !== '') $txt .= "\n\n===== MUDANÇA COMPORTAMENTAL =====\n\n" . $mud;
    return $txt;
}

/* dados comportamentais p/ o prompt (significados, nunca as palavras do instrumento) */
function dados_do_respondente(array $row, array $respostas): array {
    $sig = require __DIR__ . '/significados.php';   // id => significado (matriz embutida)
    $cat = catalogo();                              // palavras cadastradas pela Administração
    $s = calcular_scores($respostas);
    [$pred, $regra] = classificar($s);
    $porMomento = [1 => ['A'=>0,'C'=>0,'P'=>0,'E'=>0], 2 => ['A'=>0,'C'=>0,'P'=>0,'E'=>0], 3 => ['A'=>0,'C'=>0,'P'=>0,'E'=>0]];
    $altas = []; $baixas = [];
    foreach (palavras_da_resposta($respostas) as [$q, $st, $id, $n]) {
        $porMomento[$q][$st] += $n;
        /* o significado cadastrado vale mais que o embutido; a palavra em si nunca vai para a IA */
        $comportamento = ($cat[$id]['sig'] ?? '') !== '' ? $cat[$id]['sig'] : ($sig[$id] ?? 'comportamento sem descrição cadastrada');
        $item = ['comportamento' => $comportamento, 'estilo' => IA_NOMES_ESTILO[$st], 'momento' => IA_MOMENTOS[$q], 'pontuacao' => $n];
        if ($n >= 9) $altas[] = $item;
        if ($n <= 2) $baixas[] = $item;
    }
    arsort($s);
    $predKey = (string)array_key_first($s);
    $rank = [];
    foreach ($s as $k => $v) $rank[] = IA_NOMES_ESTILO[$k] . ' = ' . $v . ' pontos (' . round($v / 198 * 100, 1) . '%)';
    $momentos = [];
    foreach ([1, 2, 3] as $q) {
        $m = $porMomento[$q];
        arsort($m);
        $lider = array_key_first($m);
        $momentos[] = IA_MOMENTOS[$q] . ': líder ' . IA_NOMES_ESTILO[$lider] . ' (' . $m[$lider] . ' pts; o momento tipicamente pede ' . IA_NOMES_ESTILO[IA_ESPERADO[$q]] . '; A=' . $porMomento[$q]['A'] . ', C=' . $porMomento[$q]['C'] . ', P=' . $porMomento[$q]['P'] . ', E=' . $porMomento[$q]['E'] . ')';
    }
    return [
        'nome' => $row['nome'], 'funcao' => $row['funcao'], 'organizacao' => $row['organizacao'],
        'ranking' => $rank, 'predominante' => $pred, 'pred_key' => $predKey, 'regra' => $regra,
        'momentos' => $momentos, 'altas' => $altas, 'baixas' => $baixas,
    ];
}

/* As partes do pedido são funções para que o pedido único (prompt_ia) e os
   pedidos por seção (prompt_secao) usem exatamente as mesmas regras. */
function ia_abertura(): string {
    return
"Você é um Consultor Sênior de Desenvolvimento Humano, mestre na Abordagem ACP (Atenção, Comunicação e Procedimento — metodologia Zuvela). Os DOCUMENTOS DE REFERÊNCIA abaixo são a sua única fonte conceitual: fundamente TODO o texto neles.\n";
}

function ia_regras(): string {
    return
"===== REGRAS EDITORIAIS OBRIGATÓRIAS =====\n" .
"1. TOM CONDICIONAL, NUNCA TAXATIVO: jamais defina a pessoa de forma categórica. Use sempre formulações como 'pode ser que você...', 'é possível que...', 'você tende a...', 'os resultados sugerem que...', 'talvez você perceba que...'. A pessoa não pode se sentir rotulada ou ofendida.\n" .
"2. SEMPRE O POSITIVO ANTES DO NEGATIVO: em toda seção, apresente primeiro as forças e aspectos positivos; só depois, com respeito e de forma construtiva, os pontos de desenvolvimento. Seja direto, mas jamais depreciativo — pontos baixos são 'focos de desenvolvimento', nunca falhas ou defeitos.\n" .
"3. NUNCA cite as palavras do instrumento (os vocábulos do questionário) nem notas numéricas individuais de palavras; descreva comportamentos.\n" .
"4. Dirija-se ao profissional como 'você', em português do Brasil, tom técnico, caloroso e encorajador.\n" .
"5. Lógica de desenvolvimento (Campo de Forças de Kurt Lewin, conforme a referência): pontuações altas são forças a preservar cuja intensidade pode ser modulada; pontuações baixas são práticas a fortalecer rumo à faixa de equilíbrio (4 a 6). O caminho nunca é abandonar uma força, mas moderá-la e valorizar, ao mesmo tempo, a variável que o momento pede.\n" .
"6. Use os números fornecidos EXATAMENTE como estão; não calcule nem invente números.\n" .
"7. NOMENCLATURA: o quarto estilo chama-se 'Estilo Centrado no Equilíbrio Dinâmico'. Use sempre este nome, mesmo quando os documentos de referência disserem 'Estilo Equilibrado'.\n\n";
}

function ia_fmt_item(array $x): string {
    return '- ' . $x['comportamento'] . ' [' . $x['estilo'] . ' · ' . $x['momento'] . ' · pontuação ' . $x['pontuacao'] . ']';
}

/* pontuações e comportamentos do respondente (sem a identificação) */
function ia_dados_txt(array $d): string {
    $fmtItem = 'ia_fmt_item';
    return
'Pontuações (total 198): ' . implode('; ', $d['ranking']) . "\n" .
'Estilo predominante: ' . $d['predominante'] . ' | Perfil de flexibilidade: ' . $d['regra'] . "\n" .
"Momentos do atendimento (66 pontos cada): \n" . implode("\n", $d['momentos']) . "\n" .
"Comportamentos mais valorizados (pontuação 9 a 11):\n" . (implode("\n", array_map($fmtItem, $d['altas'])) ?: 'nenhum') . "\n" .
"Comportamentos menos valorizados (pontuação 0 a 2):\n" . (implode("\n", array_map($fmtItem, $d['baixas'])) ?: 'nenhum') . "\n\n";
}

function prompt_ia(array $d): string {
    return
ia_abertura() .
contexto_ia($d['pred_key'] ?? 'A') . "\n\n" .
ia_regras() .
"===== DADOS DO PROFISSIONAL (calculados pelo sistema) =====\n" .
'Nome: ' . $d['nome'] . ' | Função: ' . $d['funcao'] . ' | Organização: ' . $d['organizacao'] . "\n" .
ia_dados_txt($d) .
"===== TAREFA =====\n" .
"Escreva os textos do relatório individual, personalizado e único deste profissional. Responda APENAS com um JSON válido com EXATAMENTE estas chaves (strings com parágrafos separados por \\n\\n, sem markdown, sem títulos dentro do texto):\n" .
'{"f1_apresentacao": "1 parágrafo apresentando a Abordagem ACP e o propósito do relatório, personalizado ao contexto do profissional",' .
'"f3_resultados": "1 parágrafo lendo o ranking de pontuações e o que o estilo predominante sugere",' .
'"f4_predominante": "2 parágrafos interpretando o estilo predominante deste profissional, com base na Revisão Final do estilo (forças primeiro, depois vigilâncias, em tom condicional)",' .
'"f4_secundario": "1 a 2 parágrafos sobre o papel do estilo secundário",' .
'"f5_momentos": "1 a 2 parágrafos analisando a distribuição nos 3 momentos, comparando com o que cada momento tipicamente pede",' .
'"f5_grafico": "1 parágrafo de leitura da trajetória (como as ênfases variam do Início ao Término)",' .
'"f6_talentos": "1 a 2 parágrafos sobre as forças comportamentais reveladas (sem citar palavras do instrumento)",' .
'"f6_desenvolver": "1 a 2 parágrafos sobre os focos de desenvolvimento, construtivos e condicionais",' .
'"f7_recomendacoes": "2 parágrafos de recomendações de desenvolvimento, aplicando a lógica de Lewin e a mudança comportamental da referência",' .
'"f8_plano": [{"titulo": "título curto da ação", "como": "como fazer na prática, 2 a 3 frases"} — EXATAMENTE 4 itens, ordenados do fortalecimento de forças para os focos de desenvolvimento],' .
'"conclusao": "1 parágrafo final encorajador"}';
}

/* ------------------------------------------------------------
   Chamada ao Gemini, comum ao pedido único e aos pedidos por seção.
   Uma tentativa por modelo, sem esperas no servidor: quem insiste é a
   tela (ou a tarefa agendada). A chave vai em cabeçalho, nunca no
   endereço, para não ficar em registros de acesso.
   $schema (opcional): formato da resposta declarado ao modelo. Se o
   modelo recusar o formato declarado, a chamada é refeita sem ele.
   Devolve ['ok' => true, 'dados' => array, 'modelo' => string] ou
   ['ok' => false, 'code' => ..., 'dica' => ...].
   ------------------------------------------------------------ */
function ia_gemini(string $prompt, int $maxTokens, ?array $schema, int $timeout, int $orcamento): array {
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') {
        return ['ok' => false, 'code' => 'ia_sem_chave', 'dica' => 'Preencha GEMINI_API_KEY no api/config.php para ativar a análise personalizada.'];
    }
    /* modelo configurado + substitutos automáticos: se o Google
       descontinuar um modelo, a API tenta o próximo da lista sozinha */
    $modelos = array_values(array_unique(array_filter([
        defined('IA_MODELO') ? IA_MODELO : '',
        'gemini-3.8-flash',
        'gemini-flash-latest',
        'gemini-flash-lite-latest',
    ])));
    /* endereço do serviço: só muda em testes (servidor de mentira local) */
    $base = defined('IA_ENDPOINT_BASE') && IA_ENDPOINT_BASE !== ''
        ? rtrim(IA_ENDPOINT_BASE, '/') : 'https://generativelanguage.googleapis.com/v1beta/models';
    $inicio = time();
    $http = 0; $j = null; $ultimoErro = ''; $sucesso = false; $foiOcupado = false; $modeloOk = '';
    foreach ($modelos as $modelo) {
        if (time() - $inicio > $orcamento) { $foiOcupado = true; break; }
        $comSchema = $schema !== null;
        for ($t = 0; $t < 2; $t++) {
            $config = ['temperature' => 0.7, 'maxOutputTokens' => $maxTokens, 'responseMimeType' => 'application/json'];
            if ($comSchema) $config['responseSchema'] = $schema;
            /* ajuste opcional de raciocínio do modelo (config.php): só é enviado se definido */
            if (defined('IA_RACIOCINIO') && is_array(IA_RACIOCINIO) && IA_RACIOCINIO) $config['thinkingConfig'] = IA_RACIOCINIO;
            $ch = curl_init($base . '/' . $modelo . ':generateContent');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . GEMINI_API_KEY],
                CURLOPT_POSTFIELDS => json_encode([
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => $config,
                ], JSON_UNESCAPED_UNICODE),
            ]);
            $resp = curl_exec($ch);
            $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($resp === false) return ['ok' => false, 'code' => 'ia_sem_conexao'];
            $j = json_decode($resp, true);
            if ($http === 200 && isset($j['candidates'][0]['content']['parts'][0]['text'])) { $sucesso = true; $modeloOk = $modelo; break 2; }
            $ultimoErro = (string)($j['error']['message'] ?? $resp);
            /* formato declarado recusado por este modelo: repete uma vez sem ele */
            if ($comSchema && $http === 400) {
                $comSchema = false;
                continue;
            }
            $ocupado = in_array($http, [429, 500, 503], true)
                || stripos($ultimoErro, 'high demand') !== false
                || stripos($ultimoErro, 'overloaded') !== false
                || stripos($ultimoErro, 'try again later') !== false
                || stripos($ultimoErro, 'RESOURCE_EXHAUSTED') !== false
                || stripos($ultimoErro, 'UNAVAILABLE') !== false;
            $indisponivel = $http === 404
                || stripos($ultimoErro, 'no longer available') !== false
                || stripos($ultimoErro, 'not found') !== false
                || stripos($ultimoErro, 'not supported') !== false;
            if ($ocupado) { $foiOcupado = true; break; }   /* próximo modelo, sem esperar */
            if ($indisponivel) break;      /* próximo modelo */
            break 2;                       /* erro definitivo (ex.: chave inválida) */
        }
    }
    if (!$sucesso) {
        if ($foiOcupado) {
            return ['ok' => false, 'code' => 'ia_ocupada',
                    'dica' => 'O serviço de IA está com alta demanda neste momento (pico temporário do Google). Uma nova tentativa automática será feita em instantes — suas respostas estão seguras.',
                    'detalhe' => mb_substr($ultimoErro, 0, 200)];
        }
        return ['ok' => false, 'code' => 'ia_http_' . $http,
                'dica' => mb_substr($ultimoErro, 0, 200)];
    }
    $texto = (string)$j['candidates'][0]['content']['parts'][0]['text'];
    $dados = json_decode($texto, true);
    if (!is_array($dados)) {
        /* alguns modelos cercam o JSON com marcas de código ou uma frase: aproveita o objeto */
        $ini = strpos($texto, '{'); $fim = strrpos($texto, '}');
        if ($ini !== false && $fim !== false && $fim > $ini) $dados = json_decode(substr($texto, $ini, $fim - $ini + 1), true);
    }
    if (!is_array($dados)) return ['ok' => false, 'code' => 'ia_json_invalido'];
    return ['ok' => true, 'dados' => $dados, 'modelo' => $modeloOk];
}

/* pedido único (fluxo anterior, usado enquanto IA_POR_SECOES estiver desligado) */
function chamar_ia(string $prompt): array {
    if (defined('IA_SIMULADA') && IA_SIMULADA) {
        $p = '[TEXTO SIMULADO — teste local, sem chamada real à IA] Pode ser que você reconheça neste relatório vários dos seus comportamentos; é possível que alguns pontos surpreendam — e tudo bem.';
        $sim = ['f1_apresentacao' => $p, 'f3_resultados' => $p, 'f4_predominante' => $p, 'f4_secundario' => $p,
                'f5_momentos' => $p, 'f5_grafico' => $p, 'f6_talentos' => $p, 'f6_desenvolver' => $p,
                'f7_recomendacoes' => $p, 'conclusao' => $p,
                'f8_plano' => [['titulo' => 'Ação simulada 1', 'como' => $p], ['titulo' => 'Ação simulada 2', 'como' => $p],
                               ['titulo' => 'Ação simulada 3', 'como' => $p], ['titulo' => 'Ação simulada 4', 'como' => $p]]];
        return ['ok' => true, 'ia' => $sim];
    }
    set_time_limit(300);
    $r = ia_gemini($prompt, 4096, null, 140, 150);
    if (!$r['ok']) return $r;
    $ia = $r['dados'];
    $chaves = ['f1_apresentacao','f3_resultados','f4_predominante','f4_secundario','f5_momentos','f5_grafico',
               'f6_talentos','f6_desenvolver','f7_recomendacoes','f8_plano','conclusao'];
    foreach ($chaves as $k) if (empty($ia[$k])) return ['ok' => false, 'code' => 'ia_incompleta', 'dica' => 'faltou ' . $k];
    return ['ok' => true, 'ia' => $ia];
}

/* ============================================================
   ANÁLISE POR SEÇÕES (Fase 2: relatório rápido)
   O relatório completo tem seis pontos onde entra texto da IA, mais o
   plano de ação personalizado. Cada um vira um pedido curto, guardado
   ao terminar: o primeiro texto aparece cedo e uma falha custa só a
   seção que falhou.

   Cada seção: titulo (o mesmo do relatório), refs (documentos além da
   síntese: 'estilo' e/ou 'mudanca'), campos (chave do JSON => o que
   escrever) e cobre (resumo do assunto, dito às outras seções para
   que não repitam). A seção 'plano' devolve uma lista de 4 ações.
   ============================================================ */
const IA_SECOES = [
    'interpretacao' => [
        'titulo' => 'Análise personalizada do seu perfil',
        'refs'   => ['estilo'],
        'cobre'  => 'a interpretação do estilo predominante e o papel do estilo secundário',
        'campos' => [
            'predominante' => '2 parágrafos interpretando o estilo predominante deste profissional, com base na referência do estilo (forças primeiro, depois vigilâncias, em tom condicional)',
            'secundario'   => '1 a 2 parágrafos sobre o papel do estilo secundário',
        ],
    ],
    'momentos' => [
        'titulo' => 'Como isso tende a aparecer nos seus atendimentos',
        'refs'   => [],
        'cobre'  => 'a distribuição das pontuações nos três momentos do atendimento e a trajetória entre eles',
        'campos' => [
            'momentos'   => '1 a 2 parágrafos analisando a distribuição nos 3 momentos, comparando com o que cada momento tipicamente pede',
            'trajetoria' => '1 parágrafo de leitura da trajetória (como as ênfases variam do Início ao Término)',
        ],
    ],
    'talentos' => [
        'titulo' => 'Suas forças em ação',
        'refs'   => ['estilo'],
        'cobre'  => 'as forças comportamentais reveladas pelas pontuações mais altas',
        'campos' => [
            'texto' => '1 a 2 parágrafos sobre as forças comportamentais reveladas (sem citar palavras do instrumento)',
        ],
    ],
    'desenvolvimento' => [
        'titulo' => 'O que priorizar na sua capacitação',
        'refs'   => ['estilo'],
        'cobre'  => 'os focos de desenvolvimento ligados às pontuações mais baixas',
        'campos' => [
            'texto' => '1 a 2 parágrafos sobre os focos de desenvolvimento, construtivos e condicionais',
        ],
    ],
    'recomendacoes' => [
        'titulo' => 'Recomendações personalizadas para você',
        'refs'   => ['mudanca'],
        'cobre'  => 'as recomendações de desenvolvimento, pela lógica de Lewin e pela mudança comportamental',
        'campos' => [
            'texto' => '2 parágrafos de recomendações de desenvolvimento, aplicando a lógica de Lewin e a mudança comportamental da referência',
        ],
    ],
    'conclusao' => [
        'titulo' => 'Síntese do consultor IA',
        'refs'   => [],
        'cobre'  => 'o parágrafo final de encerramento',
        'campos' => [
            'texto' => '1 parágrafo final encorajador',
        ],
    ],
    'plano' => [
        'titulo' => 'Plano de ação personalizado',
        'refs'   => ['estilo', 'mudanca'],
        'cobre'  => 'um plano de quatro ações práticas',
        'campos' => [],   // formato próprio: lista de ações
    ],
];
const IA_SECAO_TOKENS = 2048;       // limite de saída de cada seção (com folga para o raciocínio do modelo)
const IA_SECAO_TIMEOUT = 75;        // segundos por modelo
const IA_SECAO_ORCAMENTO = 80;      // segundos no total, entre todos os modelos
const IA_SECAO_TENTATIVAS = 5;      // tentativas por seção de um mesmo relatório
const IA_SECAO_TRAVADA = 180;       // segundos até uma seção "gerando" ser considerada abandonada

/* documentos de uma seção: a síntese sempre; o estilo (resumo publicado ou,
   na falta dele, o documento inteiro) e a mudança comportamental só quando
   a seção precisa */
function contexto_secao(string $secao, string $predKey): string {
    $estilo = in_array($predKey, ['A', 'C', 'P', 'E'], true) ? $predKey : 'A';
    $refs = IA_SECOES[$secao]['refs'] ?? [];
    $txt = "\n\n===== SÍNTESE DA METODOLOGIA =====\n\n" . cont_doc('sintese');
    if (in_array('estilo', $refs, true)) {
        $doc = cont_doc('resumo_' . $estilo);
        if (trim($doc) === '') $doc = cont_doc('estilo_' . $estilo);
        if ($doc !== '') $txt .= "\n\n===== REFERÊNCIA DO ESTILO PREDOMINANTE =====\n\n" . $doc;
    }
    if (in_array('mudanca', $refs, true)) {
        $mud = cont_doc('mudanca');
        if ($mud !== '') $txt .= "\n\n===== MUDANÇA COMPORTAMENTAL =====\n\n" . $mud;
    }
    return $txt;
}

/* pedido de uma seção. Mesmas regras editoriais do pedido único; o nome e a
   organização do respondente não são enviados (não são necessários ao texto) */
function prompt_secao(array $d, string $secao): string {
    $s = IA_SECOES[$secao];
    $outras = [];
    foreach (IA_SECOES as $k => $o) if ($k !== $secao) $outras[] = $o['cobre'];
    if ($secao === 'plano') {
        $formato = '{"acoes": [{"titulo": "título curto da ação", "como": "como fazer na prática, 2 a 3 frases"} — EXATAMENTE 4 itens, ordenados do fortalecimento de forças para os focos de desenvolvimento]}';
    } else {
        $partes = [];
        foreach ($s['campos'] as $k => $descr) $partes[] = '"' . $k . '": "' . $descr . '"';
        $formato = '{' . implode(',', $partes) . '}';
    }
    return
ia_abertura() .
contexto_secao($secao, $d['pred_key'] ?? 'A') . "\n\n" .
ia_regras() .
"8. ESTE TEXTO É UMA SEÇÃO de um relatório maior, lida junto com as demais. As outras seções tratam de: " . implode('; ', $outras) . ". Não repita o que cabe a elas e não escreva saudação nem apresentação do relatório.\n\n" .
"===== DADOS DO PROFISSIONAL (calculados pelo sistema) =====\n" .
'Função: ' . $d['funcao'] . "\n" .
ia_dados_txt($d) .
"===== TAREFA =====\n" .
'Escreva somente a seção "' . $s['titulo'] . '" (' . $s['cobre'] . ') do relatório individual, personalizado e único deste profissional. Responda APENAS com um JSON válido com EXATAMENTE estas chaves (strings com parágrafos separados por \\n\\n, sem markdown, sem títulos dentro do texto):' . "\n" .
$formato;
}

/* formato da resposta declarado ao modelo, para reduzir respostas inválidas */
function schema_secao(string $secao): array {
    if ($secao === 'plano') {
        return ['type' => 'OBJECT', 'required' => ['acoes'], 'properties' => ['acoes' => [
            'type' => 'ARRAY', 'minItems' => 4, 'maxItems' => 4,
            'items' => ['type' => 'OBJECT', 'required' => ['titulo', 'como'],
                        'properties' => ['titulo' => ['type' => 'STRING'], 'como' => ['type' => 'STRING']]],
        ]]];
    }
    $props = [];
    foreach (IA_SECOES[$secao]['campos'] as $k => $descr) $props[$k] = ['type' => 'STRING'];
    return ['type' => 'OBJECT', 'required' => array_keys($props), 'properties' => $props];
}

/* gera uma seção. Devolve ['ok' => true, 'texto' => string, 'modelo' => string]
   (no plano, 'texto' é o JSON da lista de ações) ou o erro da chamada. */
function gerar_secao(array $d, string $secao): array {
    if (!isset(IA_SECOES[$secao])) return ['ok' => false, 'code' => 'secao_invalida'];
    if (defined('IA_SIMULADA') && IA_SIMULADA) {
        /* testes: atraso e falha por seção, definidos no config.php */
        if (defined('IA_SIMULADA_ATRASO') && IA_SIMULADA_ATRASO > 0) usleep((int)(IA_SIMULADA_ATRASO * 1000000));
        if (defined('IA_SIMULADA_FALHA') && in_array($secao, array_map('trim', explode(',', (string)IA_SIMULADA_FALHA)), true)) {
            return ['ok' => false, 'code' => 'ia_ocupada', 'dica' => 'Falha simulada para teste.'];
        }
        $p = '[TEXTO SIMULADO — seção "' . IA_SECOES[$secao]['titulo'] . '", sem chamada real à IA] Pode ser que você reconheça neste relatório vários dos seus comportamentos; é possível que alguns pontos surpreendam — e tudo bem.';
        if ($secao === 'plano') {
            $acoes = [];
            for ($i = 1; $i <= 4; $i++) $acoes[] = ['titulo' => 'Ação simulada ' . $i, 'como' => $p];
            return ['ok' => true, 'texto' => json_encode($acoes, JSON_UNESCAPED_UNICODE), 'modelo' => 'simulado'];
        }
        return ['ok' => true, 'texto' => $p . "\n\n" . $p, 'modelo' => 'simulado'];
    }
    $r = ia_gemini(prompt_secao($d, $secao), IA_SECAO_TOKENS, schema_secao($secao), IA_SECAO_TIMEOUT, IA_SECAO_ORCAMENTO);
    if (!$r['ok']) return $r;
    $dados = $r['dados'];
    if ($secao === 'plano') {
        $acoes = [];
        foreach ((array)($dados['acoes'] ?? []) as $a) {
            $titulo = trim((string)($a['titulo'] ?? '')); $como = trim((string)($a['como'] ?? ''));
            if ($titulo !== '' && $como !== '') $acoes[] = ['titulo' => $titulo, 'como' => $como];
        }
        if (count($acoes) < 3) return ['ok' => false, 'code' => 'ia_incompleta', 'dica' => 'o plano veio com menos de 3 ações'];
        return ['ok' => true, 'texto' => json_encode(array_slice($acoes, 0, 4), JSON_UNESCAPED_UNICODE), 'modelo' => $r['modelo']];
    }
    $partes = [];
    foreach (IA_SECOES[$secao]['campos'] as $k => $descr) {
        $v = trim((string)($dados[$k] ?? ''));
        if ($v === '') return ['ok' => false, 'code' => 'ia_incompleta', 'dica' => 'faltou ' . $k];
        $partes[] = $v;
    }
    return ['ok' => true, 'texto' => implode("\n\n", $partes), 'modelo' => $r['modelo']];
}
