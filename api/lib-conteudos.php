<?php
/* ============================================================
   IPA — Textos e documentos (tabela ipa_conteudos)

   Dois tipos de conteúdo que a Administração pode atualizar sem
   mexer em arquivos do servidor:

     • doc   — documentos de referência da IA (a síntese da
               metodologia, um por estilo e o da mudança
               comportamental). O original fica em api/referencia/;
               uma versão publicada passa a valer no lugar dele.
     • texto — textos fixos do relatório (descrições dos estilos,
               nomes das classificações, objetivo e ênfase de cada
               momento e o nome do instrumento). O original fica em
               webapp/js/data.js; aqui só ficam as alterações.

   Cada publicação é uma versão. Só uma fica em uso por chave
   (ativo = 1); as demais ficam no histórico e podem voltar.
   Sem versão em uso — ou sem a tabela — vale o original.
   ============================================================ */

/* chave => [nome na tela, arquivo original, quando a IA usa] */
const CONT_DOCS = [
    'sintese'  => ['Síntese da metodologia',              '00-sintese-metodologia.md',   'Em todas as análises'],
    'estilo_A' => ['Estilo Centrado na Atenção',          '01-estilo-atencao.md',        'Quando o estilo predominante é Atenção'],
    'estilo_C' => ['Estilo Centrado na Comunicação',      '02-estilo-comunicacao.md',    'Quando o estilo predominante é Comunicação'],
    'estilo_P' => ['Estilo Centrado no Procedimento',     '03-estilo-procedimento.md',   'Quando o estilo predominante é Procedimento'],
    'estilo_E' => ['Estilo Centrado no Equilíbrio Dinâmico', '04-estilo-equilibrado.md', 'Quando o estilo predominante é Equilíbrio Dinâmico'],
    'mudanca'  => ['Mudança comportamental',              '05-mudanca-comportamental.md', 'Em todas as análises'],
    /* Resumos por estilo (análise por seções): não têm original no sistema.
       Enquanto um resumo não é publicado, a IA consulta o documento inteiro do
       estilo — a análise funciona, só fica mais lenta. */
    'resumo_A' => ['Resumo do estilo Atenção',             '', 'Análise por seções, no lugar do documento inteiro do estilo'],
    'resumo_C' => ['Resumo do estilo Comunicação',         '', 'Análise por seções, no lugar do documento inteiro do estilo'],
    'resumo_P' => ['Resumo do estilo Procedimento',        '', 'Análise por seções, no lugar do documento inteiro do estilo'],
    'resumo_E' => ['Resumo do estilo Equilíbrio Dinâmico', '', 'Análise por seções, no lugar do documento inteiro do estilo'],
];
const CONT_DOC_MIN = 300;          // menos que isso não é um documento de referência
const CONT_DOC_MAX = 200000;       // caracteres (o maior original tem cerca de 66 mil)
const CONT_ARQ_MAX = 4000000;      // bytes do arquivo enviado

/* textos fixos: sufixo da chave => [nome na tela, tamanho máximo, aceita várias linhas] */
const CONT_TEXTOS = [
    'descricao'        => ['descrição do estilo', 3500, true],
    'adequado'         => ['quando o estilo funciona bem', 900, false],
    'inadequado'       => ['pontos de vigilância', 900, false],
    'autopoliciamento' => ['autopoliciamento', 500, false],
    'comoFazer'        => ['autopoliciamento na prática', 900, true],
    'comoSecundario'   => ['papel como estilo secundário', 500, false],
    'objetivo'         => ['objetivo do momento', 300, false],
    'enfase'           => ['ênfase do momento', 500, false],
];
const CONT_NOMES_ESTILO = ['A' => 'Atenção', 'C' => 'Comunicação', 'P' => 'Procedimento', 'E' => 'Equilíbrio Dinâmico'];
const CONT_NOMES_MOMENTO = [1 => 'Início', 2 => 'Durante', 3 => 'Término'];
const CONT_NOMES_REGRA = ['FORTE_APEGO' => 'forte apego', 'FLEXIVEL' => 'perfil flexível',
                          'EQUILIBRADO_NATURAL' => 'equilíbrio natural', 'EQUILIBRADO_MODELO' => 'equilibrado modelo'];

function cont_disponivel(): bool {
    static $ok = null;
    if ($ok === null) {
        try { db()->query('SELECT 1 FROM ipa_conteudos LIMIT 1'); $ok = true; }
        catch (Throwable $e) { $ok = false; }
    }
    return $ok;
}

/* regra de um texto fixo: [nome completo na tela, tamanho máximo, várias linhas] — ou null se a chave não existe */
function cont_texto_regra(string $chave): ?array {
    if ($chave === 'instrumento.nome') return ['Nome do instrumento', 80, false];
    if (preg_match('/^classificacao\.([A-Z_]+)$/', $chave, $m) && isset(CONT_NOMES_REGRA[$m[1]])) {
        return ['Nome da classificação "' . CONT_NOMES_REGRA[$m[1]] . '"', 60, false];
    }
    if (preg_match('/^momento\.([123])\.(objetivo|enfase)$/', $chave, $m)) {
        $r = CONT_TEXTOS[$m[2]];
        return [ucfirst($r[0]) . ' — ' . CONT_NOMES_MOMENTO[(int)$m[1]], $r[1], $r[2]];
    }
    if (preg_match('/^estilo\.([ACPE])\.([A-Za-z]+)$/', $chave, $m) && isset(CONT_TEXTOS[$m[2]])
        && $m[2] !== 'objetivo' && $m[2] !== 'enfase') {
        $r = CONT_TEXTOS[$m[2]];
        return [ucfirst($r[0]) . ' — ' . CONT_NOMES_ESTILO[$m[1]], $r[1], $r[2]];
    }
    return null;
}

/* texto simples: sem marcação, sem caracteres de controle, espaços e quebras arrumados */
function cont_limpar(string $s, bool $linhas): string {
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    $s = strip_tags($s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    $s = preg_replace('/[ \t\x{00A0}]+/u', ' ', $s) ?? '';
    if ($linhas) {
        $s = preg_replace('/ ?\n ?/u', "\n", $s) ?? '';
        $s = preg_replace('/\n{3,}/u', "\n\n", $s) ?? '';
    } else {
        $s = preg_replace('/\s+/u', ' ', $s) ?? '';
    }
    return trim($s);
}

/* versões em uso de um tipo: chave => linha */
function cont_ativos(string $tipo): array {
    static $cache = [];
    if (!isset($cache[$tipo])) {
        $cache[$tipo] = [];
        if (cont_disponivel()) {
            try {
                $st = db()->prepare('SELECT id, criado_em, chave, conteudo, arquivo, autor FROM ipa_conteudos
                                     WHERE tipo = ? AND ativo = 1 ORDER BY id');
                $st->execute([$tipo]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $l) $cache[$tipo][$l['chave']] = $l;   // a mais nova vence
            } catch (Throwable $e) { $cache[$tipo] = []; }
        }
    }
    return $cache[$tipo];
}

/* textos fixos alterados: chave => valor (é isso que vai para o questionário e o relatório) */
function cont_textos(): array {
    $t = [];
    foreach (cont_ativos('texto') as $chave => $l) {
        if (cont_texto_regra($chave) && trim((string)$l['conteudo']) !== '') $t[$chave] = (string)$l['conteudo'];
    }
    return $t;
}
function cont_texto(string $chave, string $padrao): string {
    $t = cont_textos();
    return $t[$chave] ?? $padrao;
}

/* documento de referência: o original do sistema e o que está em uso */
function cont_doc_original(string $chave): string {
    if (!isset(CONT_DOCS[$chave]) || CONT_DOCS[$chave][1] === '') return '';   // os resumos não têm original
    return (string)@file_get_contents(__DIR__ . '/referencia/' . CONT_DOCS[$chave][1]);
}
function cont_doc(string $chave): string {
    $a = cont_ativos('doc');
    if (isset($a[$chave]) && trim((string)$a[$chave]['conteudo']) !== '') return (string)$a[$chave]['conteudo'];
    return cont_doc_original($chave);
}

/* publica uma versão (passa a ser a que vale) e devolve o id dela */
function cont_publicar(string $tipo, string $chave, string $conteudo, ?string $arquivo, string $autor): int {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE ipa_conteudos SET ativo = 0 WHERE tipo = ? AND chave = ? AND ativo = 1')->execute([$tipo, $chave]);
        $pdo->prepare('INSERT INTO ipa_conteudos (criado_em, tipo, chave, conteudo, arquivo, autor, ativo) VALUES (?,?,?,?,?,?,1)')
            ->execute([gmdate('Y-m-d H:i:s'), $tipo, $chave, $conteudo, $arquivo !== null ? mb_substr($arquivo, 0, 190) : null,
                       mb_substr($autor, 0, 190)]);
        $id = (int)$pdo->lastInsertId();
        $pdo->commit();
        return $id;
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}
/* volta a valer o original do sistema (as versões continuam no histórico) */
function cont_voltar_original(string $tipo, string $chave): int {
    $st = db()->prepare('UPDATE ipa_conteudos SET ativo = 0 WHERE tipo = ? AND chave = ? AND ativo = 1');
    $st->execute([$tipo, $chave]);
    return $st->rowCount();
}

/* ---------- leitura do arquivo enviado ---------- */

/* Word (.docx) => texto no mesmo formato dos documentos originais:
   parágrafos separados por linha em branco, títulos com #, negrito com ** e listas com "- ". */
function cont_docx_texto(string $bin): ?string {
    if (!class_exists('ZipArchive')) return null;
    $tmp = tempnam(sys_get_temp_dir(), 'ipa');
    if ($tmp === false) return null;
    file_put_contents($tmp, $bin);
    $zip = new ZipArchive();
    $xml = false;
    if ($zip->open($tmp) === true) {
        $info = $zip->statName('word/document.xml');           // confere o tamanho antes de abrir (arquivo compactado malicioso)
        if ($info && (int)$info['size'] > 0 && (int)$info['size'] <= 20000000) $xml = $zip->getFromName('word/document.xml');
        $zip->close();
    }
    @unlink($tmp);
    if ($xml === false || $xml === '') return null;

    $dom = new DOMDocument();
    if (!@$dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) return null;
    $xp = new DOMXPath($dom);
    $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

    $paragrafo = function (DOMNode $p) use ($xp): string {
        $partes = [];                                        // [texto, negrito]
        foreach ($xp->query('.//w:r', $p) as $r) {
            $neg = false;
            foreach ($xp->query('./w:rPr/w:b', $r) as $b) {
                $v = $b->attributes->getNamedItem('val');
                $neg = !$v || !in_array($v->nodeValue, ['0', 'false'], true);
            }
            $t = '';
            foreach ($r->childNodes as $n) {
                if ($n->localName === 't') $t .= $n->textContent;
                elseif ($n->localName === 'tab') $t .= ' ';
                elseif ($n->localName === 'br' || $n->localName === 'cr') $t .= "\n";
            }
            if ($t === '') continue;
            $u = count($partes) - 1;
            if ($u >= 0 && $partes[$u][1] === $neg) $partes[$u][0] .= $t; else $partes[] = [$t, $neg];
        }
        $txt = '';
        foreach ($partes as [$t, $neg]) {
            if ($neg && trim($t) !== '') {
                preg_match('/^(\s*)(.*?)(\s*)$/su', $t, $m);
                $txt .= $m[1] . '**' . $m[2] . '**' . $m[3];
            } else $txt .= $t;
        }
        $txt = trim(preg_replace('/[ \t]+/u', ' ', $txt) ?? '');
        if ($txt === '') return '';
        $estilo = '';
        foreach ($xp->query('./w:pPr/w:pStyle', $p) as $e) { $v = $e->attributes->getNamedItem('val'); $estilo = $v ? $v->nodeValue : ''; }
        if (preg_match('/^(?:Heading|Ttulo|Titulo|T[ií]tulo)\s?([1-6])$/iu', $estilo, $m)) {
            return str_repeat('#', (int)$m[1]) . ' ' . str_replace('**', '', $txt);
        }
        if (preg_match('/^(?:Title|Ttulo|Titulo|T[ií]tulo)$/iu', $estilo)) return '# ' . str_replace('**', '', $txt);
        if ($xp->query('./w:pPr/w:numPr', $p)->length > 0) return '- ' . $txt;
        return $txt;
    };

    $saida = [];
    $corpo = $xp->query('/w:document/w:body')->item(0);
    if (!$corpo) return null;
    foreach ($corpo->childNodes as $no) {
        if ($no->localName === 'p') {
            $t = $paragrafo($no);
            if ($t !== '') $saida[] = $t;
        } elseif ($no->localName === 'tbl') {
            foreach ($xp->query('./w:tr', $no) as $tr) {
                $cels = [];
                foreach ($xp->query('./w:tc', $tr) as $tc) {
                    $ps = [];
                    foreach ($xp->query('.//w:p', $tc) as $p) { $t = $paragrafo($p); if ($t !== '') $ps[] = $t; }
                    $cels[] = implode(' ', $ps);
                }
                if (trim(implode('', $cels)) !== '') $saida[] = implode(' | ', $cels);
            }
        }
    }
    /* itens de lista seguidos ficam em linhas consecutivas; o resto, separado por linha em branco */
    $txt = '';
    foreach ($saida as $i => $linha) {
        $lista = strpos($linha, '- ') === 0;
        $antLista = $i > 0 && strpos($saida[$i - 1], '- ') === 0;
        $txt .= ($i === 0 ? '' : (($lista && $antLista) ? "\n" : "\n\n")) . $linha;
    }
    return $txt;
}

/* lê o arquivo enviado (.docx, .md ou .txt) e devolve [texto, erro] */
function cont_ler_arquivo(string $nome, string $bin): array {
    $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
    if ($bin === '') return ['', 'O arquivo está vazio.'];
    if (strlen($bin) > CONT_ARQ_MAX) return ['', 'O arquivo é grande demais (limite de 4 MB). Envie só o texto, sem imagens.'];
    if ($ext === 'docx') {
        $t = cont_docx_texto($bin);
        if ($t === null) return ['', 'Não foi possível ler este arquivo do Word. Abra-o no Word, use "Salvar como" → "Texto sem formatação (.txt)" e envie o .txt.'];
    } elseif ($ext === 'md' || $ext === 'txt') {
        $t = $bin;
        if (substr($t, 0, 3) === "\xEF\xBB\xBF") $t = substr($t, 3);
        if (!mb_check_encoding($t, 'UTF-8')) $t = mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
    } elseif ($ext === 'doc') {
        return ['', 'Arquivos .doc (Word antigo) não são aceitos. Abra o arquivo no Word e salve como .docx.'];
    } elseif ($ext === 'pdf') {
        return ['', 'PDF não é aceito, porque o texto extraído costuma vir com quebras erradas. Envie o original em Word (.docx) ou em texto (.txt).'];
    } else {
        return ['', 'Envie um arquivo do Word (.docx) ou de texto (.txt ou .md).'];
    }
    return [cont_normalizar_doc($t), ''];
}

/* documento de referência: mantém a marcação simples (#, **, listas), tira o que não é texto */
function cont_normalizar_doc(string $t): string {
    $t = str_replace(["\r\n", "\r"], "\n", $t);
    $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t) ?? '';
    $t = preg_replace('/[ \t]+\n/u', "\n", $t) ?? '';
    $t = preg_replace('/\n{3,}/u', "\n\n", $t) ?? '';
    return trim($t);
}

/* Trechos que merecem conferência antes de publicar: o documento vai inteiro para a IA,
   então não pode levar informação interna (clientes, valores, condições comerciais). */
function cont_alertas(string $texto): array {
    $termos = [
        'valor em reais'      => '/R\$\s?\d/u',
        'nome de cliente'     => '/\bEXEC\b/u',
        'precificação'        => '/precifica|tabela de (?:pre[çc]os|valores)/iu',
        'honorários'          => '/honor[áa]rio/iu',
        'comissão'            => '/comiss(?:ão|ões|ao|oes)/iu',
        'parceria'            => '/parceri/iu',
        'proposta comercial'  => '/proposta comercial/iu',
        'desconto'            => '/\bdescontos?\b/iu',
        'faturamento'         => '/faturamento/iu',
        'CNPJ'                => '/\bCNPJ\b/iu',
        'material interno'    => '/confidencial|uso interno|n[ãa]o divulgar/iu',
    ];
    $alertas = [];
    foreach ($termos as $nome => $re) {
        if (preg_match_all($re, $texto, $m, PREG_OFFSET_CAPTURE)) {
            $pos = $m[0][0][1];                                  // posição em bytes da primeira ocorrência
            $ini = max(0, $pos - 50);
            $trecho = mb_strcut($texto, $ini, 140, 'UTF-8');
            $trecho = trim(preg_replace('/\s+/u', ' ', $trecho) ?? '');
            $alertas[] = ['termo' => $nome, 'vezes' => count($m[0]), 'trecho' => ($ini > 0 ? '…' : '') . $trecho . '…'];
        }
    }
    return $alertas;
}
