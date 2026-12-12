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
   Os documentos integrais seguem em referencia/ para consulta humana. */
function contexto_ia(string $predKey): string {
    $mapa = ['A' => '01-estilo-atencao.md', 'C' => '02-estilo-comunicacao.md',
             'P' => '03-estilo-procedimento.md', 'E' => '04-estilo-equilibrado.md'];
    $txt = "\n\n===== SÍNTESE DA METODOLOGIA =====\n\n" . (string)@file_get_contents(__DIR__ . '/referencia/00-sintese-metodologia.md');
    $doc = __DIR__ . '/referencia/' . ($mapa[$predKey] ?? $mapa['A']);
    if (is_file($doc)) $txt .= "\n\n===== REVISÃO FINAL DO ESTILO PREDOMINANTE =====\n\n" . file_get_contents($doc);
    $mud = __DIR__ . '/referencia/05-mudanca-comportamental.md';
    if (is_file($mud)) $txt .= "\n\n===== MUDANÇA COMPORTAMENTAL =====\n\n" . file_get_contents($mud);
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

function prompt_ia(array $d): string {
    $fmtItem = function ($x) {
        return '- ' . $x['comportamento'] . ' [' . $x['estilo'] . ' · ' . $x['momento'] . ' · pontuação ' . $x['pontuacao'] . ']';
    };
    return
"Você é um Consultor Sênior de Desenvolvimento Humano, mestre na Abordagem ACP (Atenção, Comunicação e Procedimento — metodologia Zuvela). Os DOCUMENTOS DE REFERÊNCIA abaixo são a sua única fonte conceitual: fundamente TODO o texto neles.\n" .
contexto_ia($d['pred_key'] ?? 'A') . "\n\n" .
"===== REGRAS EDITORIAIS OBRIGATÓRIAS =====\n" .
"1. TOM CONDICIONAL, NUNCA TAXATIVO: jamais defina a pessoa de forma categórica. Use sempre formulações como 'pode ser que você...', 'é possível que...', 'você tende a...', 'os resultados sugerem que...', 'talvez você perceba que...'. A pessoa não pode se sentir rotulada ou ofendida.\n" .
"2. SEMPRE O POSITIVO ANTES DO NEGATIVO: em toda seção, apresente primeiro as forças e aspectos positivos; só depois, com respeito e de forma construtiva, os pontos de desenvolvimento. Seja direto, mas jamais depreciativo — pontos baixos são 'focos de desenvolvimento', nunca falhas ou defeitos.\n" .
"3. NUNCA cite as palavras do instrumento (os vocábulos do questionário) nem notas numéricas individuais de palavras; descreva comportamentos.\n" .
"4. Dirija-se ao profissional como 'você', em português do Brasil, tom técnico, caloroso e encorajador.\n" .
"5. Lógica de desenvolvimento (Campo de Forças de Kurt Lewin, conforme a referência): pontuações altas são forças a preservar cuja intensidade pode ser modulada; pontuações baixas são práticas a fortalecer rumo à faixa de equilíbrio (4 a 6). O caminho nunca é abandonar uma força, mas moderá-la e valorizar, ao mesmo tempo, a variável que o momento pede.\n" .
"6. Use os números fornecidos EXATAMENTE como estão; não calcule nem invente números.\n" .
"7. NOMENCLATURA: o quarto estilo chama-se 'Estilo Centrado no Equilíbrio Dinâmico'. Use sempre este nome, mesmo quando os documentos de referência disserem 'Estilo Equilibrado'.\n\n" .
"===== DADOS DO PROFISSIONAL (calculados pelo sistema) =====\n" .
'Nome: ' . $d['nome'] . ' | Função: ' . $d['funcao'] . ' | Organização: ' . $d['organizacao'] . "\n" .
'Pontuações (total 198): ' . implode('; ', $d['ranking']) . "\n" .
'Estilo predominante: ' . $d['predominante'] . ' | Perfil de flexibilidade: ' . $d['regra'] . "\n" .
"Momentos do atendimento (66 pontos cada): \n" . implode("\n", $d['momentos']) . "\n" .
"Comportamentos mais valorizados (pontuação 9 a 11):\n" . (implode("\n", array_map($fmtItem, $d['altas'])) ?: 'nenhum') . "\n" .
"Comportamentos menos valorizados (pontuação 0 a 2):\n" . (implode("\n", array_map($fmtItem, $d['baixas'])) ?: 'nenhum') . "\n\n" .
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
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '') {
        return ['ok' => false, 'code' => 'ia_sem_chave', 'dica' => 'Preencha GEMINI_API_KEY no api/config.php para ativar a análise personalizada.'];
    }
    set_time_limit(300);
    /* modelo configurado + substitutos automáticos: se o Google
       descontinuar um modelo, a API tenta o próximo da lista sozinha */
    $modelos = array_values(array_unique(array_filter([
        defined('IA_MODELO') ? IA_MODELO : '',
        'gemini-3.8-flash',
        'gemini-flash-latest',
        'gemini-flash-lite-latest',
    ])));
    /* REQUISIÇÃO CURTA: uma tentativa por modelo, sem esperas no servidor —
       quem insiste é a tela (re-tentativa automática com contagem), evitando
       que o proxy da hospedagem derrube chamadas longas. Orçamento ~110s. */
    $inicio = time();
    $resp = false; $http = 0; $j = null; $ultimoErro = ''; $sucesso = false; $foiOcupado = false;
    foreach ($modelos as $modelo) {
        if (time() - $inicio > 150) { $foiOcupado = true; break; }
        for ($t = 0; $t < 1; $t++) {
            $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/' . $modelo . ':generateContent?key=' . GEMINI_API_KEY);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 140,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_POSTFIELDS => json_encode([
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => [
                        'temperature' => 0.7,
                        'maxOutputTokens' => 4096,
                        'responseMimeType' => 'application/json',
                    ],
                ], JSON_UNESCAPED_UNICODE),
            ]);
            $resp = curl_exec($ch);
            $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($resp === false) return ['ok' => false, 'code' => 'ia_sem_conexao'];
            $j = json_decode($resp, true);
            if ($http === 200 && isset($j['candidates'][0]['content']['parts'][0]['text'])) { $sucesso = true; break 2; }
            $ultimoErro = (string)($j['error']['message'] ?? $resp);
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
    $ia = json_decode($j['candidates'][0]['content']['parts'][0]['text'], true);
    if (!is_array($ia)) return ['ok' => false, 'code' => 'ia_json_invalido'];
    $chaves = ['f1_apresentacao','f3_resultados','f4_predominante','f4_secundario','f5_momentos','f5_grafico',
               'f6_talentos','f6_desenvolver','f7_recomendacoes','f8_plano','conclusao'];
    foreach ($chaves as $k) if (empty($ia[$k])) return ['ok' => false, 'code' => 'ia_incompleta', 'dica' => 'faltou ' . $k];
    return ['ok' => true, 'ia' => $ia];
}
