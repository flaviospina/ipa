/* ============================================================
   IPA — Motor de cálculo e geração do relatório (8 fases)
   ============================================================ */

const Engine = {};

/* ---------- Cálculo ----------
   answers: { [quadroId]: [wordId em ordem: [0]=peso 11, [1]=peso 0, [2..11]=pesos 10..1] } */
Engine.pesoDaPosicao = (i) => (i === 0 ? 11 : i === 1 ? 0 : 12 - i);

Engine.calcular = function (answers) {
    const porPalavra = [];             // { id, w, st, quadro, momento, peso, sig, risco }
    const totais = { A: 0, C: 0, P: 0, E: 0 };
    const porMomento = {};             // { [quadroId]: {A,C,P,E} }

    ACP.QUADROS.forEach(q => {
        const ordem = answers[q.id];
        if (!ordem || ordem.length !== 12) throw new Error(`Quadro ${q.id} incompleto`);
        porMomento[q.id] = { A: 0, C: 0, P: 0, E: 0 };
        ordem.forEach((wordId, i) => {
            const peso = Engine.pesoDaPosicao(i);
            const p = q.palavras.find(x => x.id === wordId);
            if (!p) throw new Error(`Palavra desconhecida: ${wordId}`);
            porPalavra.push({ ...p, quadro: q.id, momento: q.momento, peso });
            totais[p.st] += peso;
            porMomento[q.id][p.st] += peso;
        });
    });

    const total = totais.A + totais.C + totais.P + totais.E; // 198
    const ranking = ['A', 'C', 'P', 'E']
        .map(k => ({ key: k, ...ACP.STYLES[k], pontos: totais[k], pct: (totais[k] / total) * 100 }))
        .sort((a, b) => b.pontos - a.pontos || a.curto.localeCompare(b.curto));

    const difs = [
        ranking[0].pontos - ranking[1].pontos,
        ranking[1].pontos - ranking[2].pontos,
        ranking[2].pontos - ranking[3].pontos
    ];

    // Diagnóstico de flexibilidade (critérios qualificadores)
    let regra, diagnostico;
    if (ranking[0].key === 'E') {
        regra = 'EQUILIBRADO_MODELO';
        diagnostico = ACP.CRITERIOS.equilibradoModelo;
    } else if (difs.every(d => d < ACP.CRITERIOS.LIMIAR)) {
        regra = 'EQUILIBRADO_NATURAL';
        diagnostico = ACP.CRITERIOS.equilibradoNatural;
    } else if (difs[0] >= ACP.CRITERIOS.LIMIAR) {
        regra = 'FORTE_APEGO';
        diagnostico = ACP.CRITERIOS.forteApego(difs[0]);
    } else {
        regra = 'FLEXIVEL';
        diagnostico = ACP.CRITERIOS.flexivel(difs[0]);
    }

    const talentos = porPalavra.filter(p => p.peso >= 9).sort((a, b) => b.peso - a.peso);
    const desenvolver = porPalavra.filter(p => p.peso <= 2).sort((a, b) => a.peso - b.peso);

    return { totais, total, ranking, difs, regra, diagnostico, porPalavra, porMomento, talentos, desenvolver };
};

/* ---------- Helpers de render ---------- */
const esc = (s) => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

/* Gráfico de pizza (rosca) em SVG — fatias em ordem decrescente, separador
   branco entre fatias, rótulo de % dentro das fatias maiores e legenda com
   nome + pontos + % (a identidade nunca depende só da cor). */
function pieChart(ranking, total) {
    const cx = 110, cy = 110, r1 = 92, r0 = 52;
    const rad = (deg) => (deg - 90) * Math.PI / 180;
    const pt = (r, deg) => `${(cx + r * Math.cos(rad(deg))).toFixed(2)},${(cy + r * Math.sin(rad(deg))).toFixed(2)}`;
    let ang = 0, paths = '', labels = '';
    ranking.forEach(s => {
        const sweep = (s.pontos / total) * 360;
        const a0 = ang, a1 = ang + sweep;
        ang = a1;
        const large = sweep > 180 ? 1 : 0;
        paths += `<path d="M${pt(r1, a0)} A${r1},${r1} 0 ${large} 1 ${pt(r1, a1)} L${pt(r0, a1)} A${r0},${r0} 0 ${large} 0 ${pt(r0, a0)} Z"
            fill="${s.cor}" stroke="#ffffff" stroke-width="2"><title>${esc(s.curto)}: ${s.pontos} pts (${s.pct.toFixed(1)}%)</title></path>`;
        if (s.pct >= 8) {
            const mid = (a0 + a1) / 2, rm = (r1 + r0) / 2;
            labels += `<text x="${(cx + rm * Math.cos(rad(mid))).toFixed(1)}" y="${(cy + rm * Math.sin(rad(mid))).toFixed(1)}"
                text-anchor="middle" dominant-baseline="central" font-size="11" font-weight="700" fill="#ffffff">${s.pct.toFixed(1)}%</text>`;
        }
    });
    const legenda = ranking.map(s => `
        <div class="pie-leg-row">
            <span class="chart-swatch" style="background:${s.cor}"></span>
            <span class="pie-leg-name">${esc(s.curto)}</span>
            <span class="pie-leg-val">${s.pontos} pts · ${s.pct.toFixed(1)}%</span>
        </div>`).join('');
    return `<div class="rp-pie-wrap">
        <svg viewBox="0 0 220 220" width="220" height="220" role="img" aria-label="Distribuição dos estilos">
            ${paths}${labels}
            <text x="${cx}" y="${cy - 7}" text-anchor="middle" font-size="20" font-weight="800" fill="#16213a">${total}</text>
            <text x="${cx}" y="${cy + 13}" text-anchor="middle" font-size="10" font-weight="600" fill="#8a94ab">PONTOS</text>
        </svg>
        <div class="pie-legend">${legenda}</div>
    </div>`;
}

function barRow(label, cor, valor, max, sufixo) {
    const pctW = max > 0 ? (valor / max) * 100 : 0;
    return `<div class="chart-row">
        <span class="chart-label"><span class="chart-swatch" style="background:${cor}"></span>${esc(label)}</span>
        <div class="chart-track"><div class="chart-bar" style="width:${pctW.toFixed(1)}%;background:${cor}"></div></div>
        <span class="chart-value">${sufixo}</span>
    </div>`;
}

/* Desvio padrão (populacional) dos 4 estilos em um momento.
   Cada momento distribui 66 pontos — a média por estilo é sempre 16,5. */
const MEDIA_MOMENTO = 16.5;
function desvioMomento(m) {
    const vals = ['A', 'C', 'P', 'E'].map(k => m[k]);
    return Math.sqrt(vals.reduce((s, v) => s + (v - MEDIA_MOMENTO) ** 2, 0) / 4);
}

/* Curva suave por interpolação cúbica monótona (Fritsch–Carlson): passa
   exatamente pelos 3 pontos e nunca ultrapassa os valores medidos —
   diferente da Catmull-Rom, que "estoura" além dos dados. */
function tangentesMonotonas(p) {
    const d0 = (p[1].y - p[0].y) / (p[1].x - p[0].x);
    const d1 = (p[2].y - p[1].y) / (p[2].x - p[1].x);
    return [d0, d0 * d1 <= 0 ? 0 : 2 * d0 * d1 / (d0 + d1), d1];
}
function controlesSegmento(a, b, ma, mb) {
    const dx = (b.x - a.x) / 3;
    return [{ x: a.x + dx, y: a.y + ma * dx }, { x: b.x - dx, y: b.y - mb * dx }];
}
const fx = n => n.toFixed(1);
function caminhoSuave(p) {
    const m = tangentesMonotonas(p);
    const [c1, c2] = controlesSegmento(p[0], p[1], m[0], m[1]);
    const [c3, c4] = controlesSegmento(p[1], p[2], m[1], m[2]);
    return `M${fx(p[0].x)},${fx(p[0].y)} C${fx(c1.x)},${fx(c1.y)} ${fx(c2.x)},${fx(c2.y)} ${fx(p[1].x)},${fx(p[1].y)} C${fx(c3.x)},${fx(c3.y)} ${fx(c4.x)},${fx(c4.y)} ${fx(p[2].x)},${fx(p[2].y)}`;
}
function caminhoSuaveReverso(p) { // mesmo trecho, percorrido da direita para a esquerda
    const m = tangentesMonotonas(p);
    const [c1, c2] = controlesSegmento(p[0], p[1], m[0], m[1]);
    const [c3, c4] = controlesSegmento(p[1], p[2], m[1], m[2]);
    return `L${fx(p[2].x)},${fx(p[2].y)} C${fx(c4.x)},${fx(c4.y)} ${fx(c3.x)},${fx(c3.y)} ${fx(p[1].x)},${fx(p[1].y)} C${fx(c2.x)},${fx(c2.y)} ${fx(c1.x)},${fx(c1.y)} ${fx(p[0].x)},${fx(p[0].y)}`;
}

/* Gráfico dos momentos (Q1 → Q3): uma curva suave por estilo, marcadores com
   anel branco, rótulos diretos no fim de cada curva e banda hachurada de
   média ± 1 desvio padrão por momento, com bordas também suavizadas. */
function lineChartMomentos(porMomento) {
    const W = 640, H = 340, L = 44, R = 132, T = 30, B = 48;
    const plotW = W - L - R, plotH = H - T - B;
    const xs = [1, 2, 3].map(i => L + plotW * (i - 1) / 2);
    const y = v => T + plotH * (1 - v / 30);
    const sds = [1, 2, 3].map(q => desvioMomento(porMomento[q]));

    // grade recessiva: linhas de 10 em 10, eixo apenas na base
    let grid = '';
    for (let v = 0; v <= 30; v += 10) {
        grid += `<line x1="${L}" y1="${y(v)}" x2="${W - R}" y2="${y(v)}" stroke="${v === 0 ? '#d4dae6' : '#edf0f6'}" stroke-width="1"/>
            <text x="${L - 9}" y="${y(v)}" text-anchor="end" dominant-baseline="central" font-size="10" fill="#9aa3b8">${v}</text>`;
    }

    // banda hachurada (média ± desvio padrão), com contorno curvo
    const topoPts = xs.map((x, i) => ({ x, y: y(Math.min(30, MEDIA_MOMENTO + sds[i])) }));
    const basePts = xs.map((x, i) => ({ x, y: y(Math.max(0, MEDIA_MOMENTO - sds[i])) }));
    const banda = `<path d="${caminhoSuave(topoPts)} ${caminhoSuaveReverso(basePts)} Z" fill="url(#ipa-hachura)" stroke="#c3cad9" stroke-width="1"/>
        <line x1="${L}" y1="${y(MEDIA_MOMENTO)}" x2="${W - R}" y2="${y(MEDIA_MOMENTO)}" stroke="#a7b0c3" stroke-width="1.2" stroke-dasharray="5 5"/>
        <text x="${L + 6}" y="${y(MEDIA_MOMENTO) - 7}" font-size="9.5" font-weight="600" fill="#8a94ab">média 16,5</text>`;

    // rótulos diretos ao fim das curvas, com ajuste anticolisão
    const ordem = ['A', 'C', 'P', 'E'];
    const fins = ordem.map(k => ({ k, yl: y(porMomento[3][k]) })).sort((a, b) => a.yl - b.yl);
    for (let i = 1; i < fins.length; i++) if (fins[i].yl - fins[i - 1].yl < 15) fins[i].yl = fins[i - 1].yl + 15;
    const posFim = {};
    fins.forEach(f => { posFim[f.k] = f.yl; });

    let linhas = '';
    ordem.forEach(k => {
        const st = ACP.STYLES[k];
        const pts = xs.map((x, i) => ({ x, y: y(porMomento[i + 1][k]) }));
        const d = caminhoSuave(pts);
        // halo branco sob a curva: mantém a leitura sobre a hachura e nos cruzamentos
        linhas += `<path d="${d}" fill="none" stroke="#ffffff" stroke-width="6" stroke-opacity="0.75" stroke-linejoin="round" stroke-linecap="round"/>
            <path d="${d}" fill="none" stroke="${st.cor}" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>`;
        xs.forEach((x, i) => {
            const v = porMomento[i + 1][k];
            linhas += `<circle cx="${x}" cy="${fx(y(v))}" r="4.5" fill="${st.cor}" stroke="#ffffff" stroke-width="2"><title>${esc(st.curto)} — Q${i + 1}: ${v} pontos</title></circle>`;
        });
        linhas += `<text x="${W - R + 12}" y="${fx(posFim[k])}" font-size="11.5" font-weight="700" fill="${st.cor}" dominant-baseline="central">${esc(st.curto)} · ${porMomento[3][k]}</text>`;
    });

    const eixoX = ['Q1 · Início', 'Q2 · Durante', 'Q3 · Término'].map((t, i) =>
        `<text x="${xs[i]}" y="${H - B + 24}" text-anchor="middle" font-size="11" font-weight="700" fill="#5b647a" letter-spacing=".02em">${t}</text>`).join('');

    const legenda = ordem.map(k => `
        <div class="pie-leg-row"><span class="chart-swatch" style="background:${ACP.STYLES[k].cor}"></span><span class="pie-leg-name">${esc(ACP.STYLES[k].curto)}</span></div>`).join('')
        + `<div class="pie-leg-row"><span class="chart-swatch swatch-hachura"></span><span class="pie-leg-name">Média (16,5) ± 1 desvio padrão</span></div>`;

    return `<div class="rp-line-wrap">
        <svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Evolução da pontuação de cada estilo nos três momentos do atendimento">
            <defs><pattern id="ipa-hachura" patternUnits="userSpaceOnUse" width="7" height="7" patternTransform="rotate(45)">
                <rect width="7" height="7" fill="#f4f6fa"/>
                <line x1="0" y1="0" x2="0" y2="7" stroke="#b7c1d4" stroke-width="1.4"/>
            </pattern></defs>
            ${grid}${banda}${linhas}${eixoX}
        </svg>
        <div class="pie-legend line-legend">${legenda}</div>
    </div>`;
}

/* Bloco de análise personalizada por IA (texto puro -> parágrafos) */
function iaBlock(texto, titulo) {
    if (!texto) return '';
    const paras = String(texto).split(/\n{2,}|\r\n\r\n/).map(p => `<p>${esc(p.trim())}</p>`).join('');
    return `<div class="rp-ia"><h4>✦ ${esc(titulo || 'Análise personalizada')}</h4>${paras}</div>`;
}

/* ---------- Relatório (8 fases) ----------
   ia (opcional): { interpretacao, momentos, talentos, desenvolvimento,
   recomendacoes, conclusao } — gerado pelo backend via Gemini. */
Engine.renderRelatorio = function (dados, r, ia) {
    ia = ia || {};
    const pred = r.ranking[0], sec = r.ranking[1], terc = r.ranking[2], quart = r.ranking[3];
    const perfilPred = ACP.PERFIS[pred.key];
    const perfilSec = ACP.PERFIS[sec.key];
    const dataFmt = new Date().toLocaleDateString('pt-BR', { day: '2-digit', month: 'long', year: 'numeric' });

    /* Fase 3 — tabela + gráfico geral */
    const tabela = r.ranking.map((s, i) => {
        const gap = i === 0 ? '—' : `−${r.difs[i - 1]}`;
        const classif = ['Predominante (1ª preferência)', 'Secundário (2ª preferência)', '3º estilo', '4º estilo'][i];
        return `<tr class="${i === 0 ? 'hl' : ''}">
            <td><span class="chart-label"><span class="chart-swatch" style="background:${s.cor}"></span>${esc(s.curto)}</span></td>
            <td class="num">${s.pontos}</td>
            <td class="num">${s.pct.toFixed(1)}%</td>
            <td class="num">${gap}</td>
            <td>${classif}</td>
        </tr>`;
    }).join('');

    const graficoGeral = pieChart(r.ranking, r.total);

    /* Fase 5 — matriz única estilos × momentos + implicações de desenvolvimento */
    const matrizLinhas = ['A', 'C', 'P', 'E'].map(k => {
        const vals = [1, 2, 3].map(q => r.porMomento[q][k]);
        return `<tr>
            <td><span class="chart-label"><span class="chart-swatch" style="background:${ACP.STYLES[k].cor}"></span>${ACP.STYLES[k].nome}</span></td>
            ${vals.map((v, i) => `<td class="num${v === Math.max(...['A','C','P','E'].map(x => r.porMomento[i+1][x])) ? ' hl-cell' : ''}">${v}</td>`).join('')}
            <td class="num tot-col">${r.totais[k]}</td>
        </tr>`;
    }).join('');
    const matriz = `<table class="rp-table rp-table-sm rp-matrix">
        <thead><tr><th>Estilos / Momentos</th><th class="num">Q1 · Início</th><th class="num">Q2 · Durante</th><th class="num">Q3 · Término</th><th class="num">Total do estilo</th></tr></thead>
        <tbody>${matrizLinhas}
        <tr class="tot"><td>Total</td><td class="num">66</td><td class="num">66</td><td class="num">66</td><td class="num tot-col">${r.total}</td></tr></tbody>
    </table>`;

    const implicacoes = ACP.QUADROS.map(q => {
        const m = r.porMomento[q.id];
        const lider = ['A', 'C', 'P', 'E'].reduce((a, b) => m[a] >= m[b] ? a : b);
        const esperado = q.enfase;
        const alinhado = lider === esperado || m[lider] - m[esperado] <= 3;
        if (alinhado) {
            return `<p><strong>Q${q.id} — ${esc(q.momento)}:</strong> sua maior ênfase (${ACP.STYLES[lider].curto}, ${m[lider]} pontos) está alinhada ao que este momento tipicamente pede. <em>Implicação:</em> este é um ponto forte a preservar — a necessidade de <strong>${ACP.STYLES[esperado].necessidade.toLowerCase()}</strong> do cliente tende a ser bem atendida aqui.</p>`;
        }
        return `<p><strong>Q${q.id} — ${esc(q.momento)}:</strong> sua maior ênfase foi <strong>${ACP.STYLES[lider].curto}</strong> (${m[lider]} pontos), enquanto este momento tipicamente pede destaque em <strong>${ACP.STYLES[esperado].curto}</strong> (você atribuiu ${m[esperado]} pontos). <em>Implicação para o desenvolvimento:</em> quando a variável ${ACP.STYLES[esperado].curto} fica em segundo plano neste momento, a necessidade de <strong>${ACP.STYLES[esperado].necessidade.toLowerCase()}</strong> do cliente pode ficar descoberta. O caminho não é abandonar sua força em ${ACP.STYLES[lider].curto}, mas moderá-la e valorizar, ao mesmo tempo, as forças de ${ACP.STYLES[esperado].curto}.</p>`;
    }).join('');

    const analiseMomentos = ACP.QUADROS.map(q => {
        const m = r.porMomento[q.id];
        const lider = ['A', 'C', 'P', 'E'].reduce((a, b) => m[a] >= m[b] ? a : b);
        return `<p><strong>Q${q.id} — ${esc(q.momento)}:</strong> o objetivo deste momento é ${q.objetivo}. ${q.enfaseTexto}
        Nas suas escolhas, a variável mais valorizada aqui foi <strong>${ACP.STYLES[lider].curto}</strong> (${m[lider]} pontos).</p>`;
    }).join('');

    /* Gráfico de linhas dos momentos + leitura gerada a partir dos números */
    const graficoMomentos = lineChartMomentos(r.porMomento);
    const seriesM = ['A', 'C', 'P', 'E'].map(k => {
        const vals = [1, 2, 3].map(q => r.porMomento[q][k]);
        return { k, curto: ACP.STYLES[k].curto, vals, amp: Math.max(...vals) - Math.min(...vals) };
    });
    const verboVar = d => Math.abs(d) <= 2 ? 'se mantém praticamente estável' : (d > 0 ? `sobe ${d} pontos` : `cai ${-d} pontos`);
    const trajetorias = seriesM.map(s => {
        const [v1, v2, v3] = s.vals;
        return `<li><strong>${esc(s.curto)}</strong> parte de ${v1} pontos no início, ${verboVar(v2 - v1)} durante o atendimento (${v2}) e ${verboVar(v3 - v2)} no término (${v3}).</li>`;
    }).join('');
    let pico = { v: -1 }, vale = { v: 99 };
    seriesM.forEach(s => s.vals.forEach((v, i) => {
        if (v > pico.v) pico = { v, s, q: i + 1 };
        if (v < vale.v) vale = { v, s, q: i + 1 };
    }));
    const maisVolatil = [...seriesM].sort((a, b) => b.amp - a.amp)[0];
    const maisEstavel = [...seriesM].sort((a, b) => a.amp - b.amp)[0];
    const sdsM = [1, 2, 3].map(q => desvioMomento(r.porMomento[q]));
    const fmt1 = n => n.toFixed(1).replace('.', ',');
    const nomesQ = { 1: 'no início do atendimento', 2: 'durante o atendimento', 3: 'no término do atendimento' };
    const qMaisSd = sdsM.indexOf(Math.max(...sdsM)) + 1;
    const qMenosSd = sdsM.indexOf(Math.min(...sdsM)) + 1;
    const leituraGrafico = `
        <p>O gráfico acima traça a trajetória de cada estilo ao longo dos três momentos do atendimento. A linha
        tracejada marca a média teórica de <strong>16,5 pontos</strong> (66 pontos distribuídos entre os quatro
        estilos) e a <strong>faixa hachurada</strong> representa um desvio padrão para cima e para baixo dessa média,
        calculado momento a momento: pontos acima da faixa indicam estilos que se destacam de forma estatisticamente
        relevante naquele momento; pontos abaixo dela, estilos que ficam em segundo plano.</p>
        <ul>${trajetorias}</ul>
        ${leituraPercurso(r)}
        <p>${Math.max(...sdsM) - Math.min(...sdsM) < 0.05
            ? `Quanto ao desvio padrão: ele é praticamente o mesmo nos três momentos (${fmt1(sdsM[0])} pontos), ou
        seja, o grau de concentração das suas preferências em um estilo dominante se mantém constante do início ao
        término do atendimento.`
            : `Quanto ao desvio padrão: ele é maior ${nomesQ[qMaisSd]} (${fmt1(sdsM[qMaisSd - 1])} pontos) — o momento em
        que as suas preferências mais se concentram em um estilo dominante — e menor ${nomesQ[qMenosSd]}
        (${fmt1(sdsM[qMenosSd - 1])} pontos), o momento em que você distribui as variáveis de forma mais homogênea,
        mais próxima do Estilo Equilibrado, referência de desenvolvimento do modelo.`}
        Essa leitura, somada à matriz acima, contribui diretamente para as recomendações de desenvolvimento das
        Fases 6 e 7.</p>`;

    /* Fase 6 — um quadro por momento do atendimento (formato Zuvela 28/set/26):
       Descrição comportamental · Nota · Estilo/variável, sem a palavra do instrumento */
    const cabecaMomento = `<thead><tr><th>Descrição comportamental</th><th class="num">Nota</th><th>Estilo / variável</th></tr></thead>`;
    const quadrosPorMomento = (lista) => ACP.QUADROS.map(q => {
        const itens = lista.filter(p => p.quadro === q.id);
        if (!itens.length) return '';
        const linhas = itens.map(p => `<tr>
            <td class="sig">${esc(p.sig)}</td>
            <td class="num"><span class="w-pill" style="background:${ACP.STYLES[p.st].cor}">${p.peso}</span></td>
            <td><span class="chart-label"><span class="chart-swatch" style="background:${ACP.STYLES[p.st].cor}"></span>${ACP.STYLES[p.st].curto}</span></td>
        </tr>`).join('');
        return `<h4 class="rp-momento-titulo">Momento ${esc(q.momento.split(' ')[0])} — Q${q.id}</h4>
        <div class="tbl-scroll"><table class="rp-table rp-table-sm rp-words-tbl">${cabecaMomento}<tbody>${linhas}</tbody></table></div>`;
    }).join('');
    const talentosHtml = r.talentos.length
        ? quadrosPorMomento(r.talentos)
        : '<p class="rp-prose">Nenhum comportamento recebeu pontuação 9 ou superior de forma destacada.</p>';
    const desenvolverHtml = r.desenvolver.length
        ? quadrosPorMomento(r.desenvolver)
        : '<p class="rp-prose">Nenhum comportamento ficou com pontuação crítica (0 a 2).</p>';

    /* Fase 7 — moderar as práticas supervalorizadas e fortalecer as
       negligenciadas até a faixa de equilíbrio (4 a 6). Cada item usa a
       descrição comportamental (sem a palavra do instrumento e sem a nota)
       e uma ação específica daquela prática (ACP.ACAO) — nunca repetida. */
    const cap1 = s => s ? s.charAt(0).toUpperCase() + s.slice(1) : '';
    const moderar = r.talentos.filter(p => p.peso >= 10).slice(0, 4).map(p => {
        const det = ACP.DETALHE[p.id] || {};
        const acao = (ACP.ACAO[p.id] || {}).moderar || '';
        return `<li><div><strong>${esc(ACP.FRASE[p.id] || p.sig)}</strong> <span class="rp-item-meta">(${ACP.STYLES[p.st].curto} · ${esc(p.momento)})</span> — força a preservar, intensidade a calibrar. ${esc(cap1(det.alto || ''))} <em>Como modular:</em> ${esc(acao)}</div></li>`;
    }).join('');
    const fortalecer = r.desenvolver.slice(0, 4).map(p => {
        const det = ACP.DETALHE[p.id] || {};
        const acao = (ACP.ACAO[p.id] || {}).fortalecer || '';
        return `<li><div><strong>${esc(ACP.FRASE[p.id] || p.sig)}</strong> <span class="rp-item-meta">(${ACP.STYLES[p.st].curto} · ${esc(p.momento)})</span>. ${esc(cap1(det.baixo || p.risco))} <em>Como fortalecer:</em> ${esc(acao)}</div></li>`;
    }).join('');

    /* Fase 8 — plano de ação com o "como fazer" */
    const alvos = r.desenvolver.slice(0, 2).map(p => `<strong>${esc(ACP.FRASE[p.id] || p.w)}</strong> (Q${p.quadro} · ${esc(p.momento.split(' ')[0])})`).join(' e ');
    const comoFazer = (perfilPred.comoFazer || []).map(x => `<li>${esc(x)}</li>`).join('');
    const plano = `
        <li><div><strong>Compromisso de versatilidade — como fazer, na prática:</strong>
            <ul class="rp-sublist">
                <li><em>Antes do atendimento (30 segundos):</em> observe o cliente e pergunte-se: o que esta pessoa, nesta situação, precisa agora — Atenção, Comunicação ou Procedimento?</li>
                <li><em>No início:</em> acolha antes de registrar — cumprimente, olhe nos olhos e só então conduza os trâmites.</li>
                <li><em>Durante:</em> a cada etapa técnica, faça um "checkpoint" consciente: o cliente está acompanhando? Como ele está reagindo?</li>
                <li><em>No término:</em> informe o resultado com clareza, confirme se ficou alguma dúvida e encerre com polidez — o final define a memória da experiência.</li>
            </ul></div></li>
        <li><div><strong>Autopoliciamento do seu estilo predominante (${esc(perfilPred.titulo)}).</strong> ${esc(perfilPred.autopoliciamento)} Na prática:
            <ul class="rp-sublist">${comoFazer}</ul></div></li>
        <li><div><strong>Prática dos pontos a desenvolver.</strong> Suas metas de prática semanal são ${alvos || 'as palavras de menor pontuação identificadas na Fase 6'}: um atendimento por dia exercitando conscientemente cada uma, no momento correspondente, buscando a faixa de equilíbrio (4 a 6) — nem negligência, nem excesso.</div></li>
        <li><div><strong>Feedback contínuo — como pedir:</strong> ao final da semana, pergunte a um colega ou gestor: "nesta semana, em que momento do atendimento você me viu mais rígido(a) no meu jeito habitual? E em que momento me viu me adaptar bem ao cliente?" Registre as respostas — o Estilo Equilibrado, nas pesquisas da Abordagem ACP, é quase sempre fruto de aprendizado a partir de feedbacks reais.</div></li>`;

    return `
    <!-- CAPA -->
    <div class="rp-cover">
        <div class="rp-logo">IPA</div>
        <h1>Relatório do Perfil de Atendimento</h1>
        <div class="rp-sub">Abordagem ACP · Atenção, Comunicação e Procedimento</div>
        <p class="rp-nome">${esc(dados.nome)}</p>
        <p class="rp-meta">${esc(dados.org)}</p>
        <p class="rp-date">${dataFmt}</p>
    </div>

    <!-- FASE 1 -->
    <section class="rp-section">
        <h2>1 · Apresentação</h2>
        <div class="rp-prose">
            ${ACP.FASE1.map(p => `<p>${p}</p>`).join('')}
        </div>
    </section>

    <!-- FASE 2 -->
    <section class="rp-section">
        <h2>2 · Objetivos</h2>
        <div class="rp-prose"><p>Este relatório tem por objetivo:</p>
        <ul>${ACP.FASE2.map(o => `<li>${o}</li>`).join('')}</ul></div>
    </section>

    <!-- FASE 3 -->
    <section class="rp-section">
        <h2>3 · Resultados da Pesquisa</h2>
        <div class="rp-hero-style" style="background:${pred.cor}">
            <div class="h-label">Seu estilo predominante</div>
            <div class="h-name">${esc(perfilPred.titulo)}</div>
            <div class="h-pts">${pred.pontos} pontos · ${pred.pct.toFixed(1)}% do total de ${r.total}</div>
        </div>
        <table class="rp-table rp-table-sm">
            <thead><tr><th>Estilo</th><th class="num">Pontos</th><th class="num">%</th><th class="num">Diferença</th><th>Classificação</th></tr></thead>
            <tbody>${tabela}</tbody>
        </table>
        ${graficoGeral}
        <p class="chart-note">Participação de cada estilo no total de ${r.total} pontos, em ordem decrescente.</p>
    </section>

    <!-- FASE 4 -->
    <section class="rp-section">
        <h2>4 · Interpretação do Perfil</h2>
        <h3>Diagnóstico de flexibilidade</h3>
        <div class="rp-diag"><h4>A premissa do modelo</h4><p>${ACP.CRITERIOS.premissa}</p></div>
        <div class="rp-diag"><h4>O seu resultado</h4><p>${r.diagnostico}</p></div>
        <h3>Estilo predominante — ${esc(perfilPred.titulo)}</h3>
        <div class="rp-prose">${perfilPred.descricao.map(p => `<p>${esc(p)}</p>`).join('')}</div>
        <div class="rp-diag"><h4>Quando o estilo funciona bem</h4><p>${esc(perfilPred.adequado)}</p></div>
        <div class="rp-diag"><h4>Pontos de vigilância</h4><p>${esc(perfilPred.inadequado)}</p></div>
        <h3>Estilo secundário — ${esc(perfilSec.titulo)}</h3>
        <div class="rp-prose"><p>Com ${sec.pontos} pontos (${sec.pct.toFixed(1)}%), o estilo ${esc(sec.curto)} ${esc(perfilSec.comoSecundario)}</p></div>
        ${iaBlock(ia.interpretacao, 'Análise personalizada do seu perfil')}
        <h3>Terceiro e quarto estilos</h3>
        <div class="rp-prose"><p>Os estilos <strong>${esc(terc.curto)}</strong> (${terc.pontos} pontos) e <strong>${esc(quart.curto)}</strong> (${quart.pontos} pontos) foram os menos valorizados nas suas escolhas.
        A menor prevalência dessas condutas indica que os comportamentos a elas associados tendem a aparecer menos espontaneamente no seu atendimento — vale observar os momentos em que a situação os exige.</p></div>
    </section>

    <!-- FASE 5 -->
    <section class="rp-section">
        <h2>5 · Os Momentos do Atendimento</h2>
        <div class="rp-prose">${analiseMomentos}</div>
        <h3>Sua pontuação por estilo em cada momento</h3>
        ${matriz}
        <p class="chart-note">Cada momento distribui 66 pontos entre os quatro estilos (máximo de 30 por estilo). A célula destacada indica a maior ênfase do momento.</p>
        <h3>A trajetória dos estilos ao longo do atendimento</h3>
        ${graficoMomentos}
        <p class="chart-note">Evolução da pontuação de cada estilo nos três momentos. A faixa hachurada representa a média (16,5) ± um desvio padrão, calculado em cada momento.</p>
        <h3>Leitura do gráfico</h3>
        <div class="rp-prose">${leituraGrafico}</div>
        <h3>O que isso significa para o seu desenvolvimento</h3>
        <div class="rp-prose">${implicacoes}</div>
        ${iaBlock(ia.momentos, 'Como isso tende a aparecer nos seus atendimentos')}
    </section>

    <!-- FASE 6 -->
    <section class="rp-section">
        <h2>6 · Talentos e Pontos a Desenvolver</h2>
        <h3>Talentos comportamentais (pontuações 9 a 11)</h3>
        <div class="rp-prose"><p>Nos quadros a seguir estão as práticas que você mais valoriza — suas forças visíveis, que brilham quando praticadas no momento certo:</p></div>
        <div class="rp-words">${talentosHtml}</div>
        <div class="rp-prose">
            <p>Os quadros retratam as práticas comportamentais mais valorizadas e, muito provavelmente, mais usadas por você em cada um dos momentos. Elas explicam as suas ações, dando vida aos números apresentados no gráfico dos momentos (Fase 5) e trazendo maior consciência sobre os seus comportamentos.</p>
            <p>O grande cuidado está na alta intensidade: a valorização excessiva leva, na maioria das vezes, a um impacto negativo na percepção do cliente. Somente em casos e situações muito especiais ela pode ter resultados benéficos.</p>
        </div>
        ${iaBlock(ia.talentos, 'Suas forças em ação')}
        <h3>Pontos a desenvolver (pontuações 0 a 2)</h3>
        <div class="rp-prose"><p>As pontuações baixas não são falhas de caráter — são <strong>focos primários de capacitação</strong>. Elas revelam comportamentos pouco espontâneos e raramente utilizados por você:</p></div>
        <div class="rp-words">${desenvolverHtml}</div>
        <div class="rp-prose">
            <p>Os quadros acima retratam as práticas comportamentais menos valorizadas e, muito provavelmente, pouco ou quase nunca usadas por você em cada um dos momentos. Da mesma forma, explicam as ações que dão vida aos números apresentados no gráfico dos momentos (Fase 5), permitindo que você tome consciência desses comportamentos quase nunca praticados.</p>
            <p>O grande cuidado está na baixa valorização desses comportamentos quando requeridos pelos clientes: muito provavelmente, quando a situação os exigir, você terá dificuldade de adotá-los, visto não fazerem parte do seu repertório. Esses comportamentos são os "gargalos" para a adoção fluida do processo recomendado de atendimento.</p>
        </div>
        ${iaBlock(ia.desenvolvimento, 'O que priorizar na sua capacitação')}
    </section>

    <!-- FASE 7 -->
    <section class="rp-section">
        <h2>7 · Recomendações para o Desenvolvimento</h2>
        <div class="rp-prose">${ACP.FASE7.padrao.map(p => `<p>${esc(p)}</p>`).join('')}</div>
        ${moderar ? `<h3>Práticas a modular — forças que não podem virar excesso</h3><ol class="rp-plan">${moderar}</ol>` : ''}
        ${fortalecer ? `<h3>Práticas a fortalecer — rumo à faixa de equilíbrio</h3><ol class="rp-plan">${fortalecer}</ol>` : ''}
        ${iaBlock(ia.recomendacoes, 'Recomendações personalizadas para você')}
    </section>

    <!-- FASE 8 -->
    <section class="rp-section">
        <h2>8 · Plano de Ação Individual</h2>
        <ol class="rp-plan">${plano}</ol>
        ${iaBlock(ia.conclusao, 'Síntese do consultor IA')}
        <p class="rp-quote">O autoconhecimento é o primeiro passo para a maestria no atendimento humano. A busca pelo equilíbrio é uma jornada constante — e ela começa no seu próximo atendimento.</p>
    </section>`;
};

/* ---------- Relatório autônomo (arquivado no banco, pronto para download) ---------- */
Engine.relatorioStandalone = async function (reportInnerHtml, dados) {
    let css = '';
    try {
        // inline do CSS quando servido via http(s); em file:// segue sem estilo externo
        const res = await fetch('css/app.css?v=7');
        if (res.ok) css = await res.text();
    } catch (e) { /* segue sem css */ }
    return `<!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="UTF-8">
<title>Relatório IPA — ${esc(dados.nome)}</title>
<style>${css}
body { background:#fff; } .report-sheet { border:0; box-shadow:none; max-width:800px; padding:24px; }</style>
</head><body><div class="report-sheet">${reportInnerHtml}</div></body></html>`;
};

/* ---------- Payload para o backend ---------- */
Engine.montarPayload = function (dados, answers, r, consent, id) {
    const respostas = {};
    ACP.QUADROS.forEach(q => {
        answers[q.id].forEach((wordId, i) => { respostas[wordId] = Engine.pesoDaPosicao(i); });
    });
    return {
        schema: IPA_CONFIG.SCHEMA_VERSION,
        organizacao: dados.org,
        nome: dados.nome,
        funcao: dados.funcao,
        consentimento: consent,       // ISO timestamp do aceite LGPD
        respostas,                    // { wordId: peso }
        scores: { A: r.totais.A, C: r.totais.C, P: r.totais.P, E: r.totais.E },
        total: r.total,
        predominante: r.ranking[0].curto,
        regra: r.regra,
        id: id,                       // identifica a linha p/ o arquivamento posterior
        enviadoEm: new Date().toISOString(),
        website: ''                   // honeypot — deve chegar vazio
    };
};

/* ============================================================
   HOMOLOGAÇÃO — relatório com textos escritos pela IA.
   Os números, tabelas e gráficos são calculados pelo sistema;
   toda a prosa vem do JSON gerado pela IA (regras editoriais:
   tom condicional e positivo antes do negativo).
   ============================================================ */
/* prosa de um campo escrito pela IA; sem texto ainda, renderiza um
   placeholder marcado com data-ia para ser preenchido depois
   (relatório instantâneo: estrutura e gráficos primeiro, textos em seguida) */
Engine.prosaIA = function (t, campo) {
    if (t == null && campo) {
        return `<div class="rp-prose rp-ia-pend" data-ia="${campo}">
            <p><em>✍️ A IA está escrevendo este texto…</em></p></div>`;
    }
    return `<div class="rp-prose"${campo ? ` data-ia="${campo}"` : ''}>` +
        String(t || '(texto não gerado)').split(/\n{2,}/).map(p => `<p>${esc(p.trim())}</p>`).join('') + '</div>';
};

/* itens do plano de ação (Fase 8) escritos pela IA */
Engine.planoIA = function (lista) {
    const itens = (Array.isArray(lista) ? lista : []).slice(0, 6).map(x =>
        `<li><div><strong>${esc(x.titulo || 'Ação')}.</strong> ${esc(x.como || '')}</div></li>`).join('');
    return itens || '<li><div><em>✍️ A IA está escrevendo o seu plano de ação…</em></div></li>';
};

/* troca os placeholders pelos textos reais assim que a IA responde */
Engine.preencherProsaIA = function (ia) {
    document.querySelectorAll('[data-ia]').forEach(el => {
        const campo = el.getAttribute('data-ia');
        if (campo === 'f8_plano') {
            el.innerHTML = Engine.planoIA(ia.f8_plano);
            el.classList.remove('rp-ia-pend');
        } else {
            const novo = document.createElement('template');
            novo.innerHTML = Engine.prosaIA(ia[campo], campo);
            el.replaceWith(novo.content.firstElementChild);
        }
    });
};

Engine.renderRelatorioIA = function (dados, r, ia) {
    const pred = r.ranking[0], sec = r.ranking[1];
    const dataFmt = new Date().toLocaleDateString('pt-BR', { day: '2-digit', month: 'long', year: 'numeric' });
    ia = ia || {};
    const prosa = (campo) => Engine.prosaIA(ia[campo] ?? null, campo);

    /* tabela e gráfico gerais (Fase 3) — calculados pelo sistema */
    const tabela = r.ranking.map((s, i) => {
        const gap = i === 0 ? '—' : `−${r.difs[i - 1]}`;
        const classif = ['Predominante (1ª preferência)', 'Secundário (2ª preferência)', '3º estilo', '4º estilo'][i];
        return `<tr class="${i === 0 ? 'hl' : ''}">
            <td><span class="chart-label"><span class="chart-swatch" style="background:${s.cor}"></span>${esc(s.curto)}</span></td>
            <td class="num">${s.pontos}</td><td class="num">${s.pct.toFixed(1)}%</td>
            <td class="num">${gap}</td><td>${classif}</td></tr>`;
    }).join('');

    /* matriz + gráfico de curvas dos momentos (Fase 5) */
    const matrizLinhas = ['A', 'C', 'P', 'E'].map(k => {
        const vals = [1, 2, 3].map(q => r.porMomento[q][k]);
        return `<tr><td><span class="chart-label"><span class="chart-swatch" style="background:${ACP.STYLES[k].cor}"></span>${ACP.STYLES[k].nome}</span></td>
            ${vals.map((v, i) => `<td class="num${v === Math.max(...['A','C','P','E'].map(x => r.porMomento[i+1][x])) ? ' hl-cell' : ''}">${v}</td>`).join('')}
            <td class="num tot-col">${r.totais[k]}</td></tr>`;
    }).join('');
    const matriz = `<table class="rp-table rp-table-sm rp-matrix">
        <thead><tr><th>Estilos / Momentos</th><th class="num">Q1 · Início</th><th class="num">Q2 · Durante</th><th class="num">Q3 · Término</th><th class="num">Total do estilo</th></tr></thead>
        <tbody>${matrizLinhas}<tr class="tot"><td>Total</td><td class="num">66</td><td class="num">66</td><td class="num">66</td><td class="num tot-col">${r.total}</td></tr></tbody></table>`;

    /* quadros por momento (Fase 6) — dados do sistema */
    const cabecaMomento = `<thead><tr><th>Descrição comportamental</th><th class="num">Nota</th><th>Estilo / variável</th></tr></thead>`;
    const quadrosPorMomento = (lista) => ACP.QUADROS.map(q => {
        const itens = lista.filter(p => p.quadro === q.id);
        if (!itens.length) return '';
        const linhas = itens.map(p => `<tr><td class="sig">${esc(p.sig)}</td>
            <td class="num"><span class="w-pill" style="background:${ACP.STYLES[p.st].cor}">${p.peso}</span></td>
            <td><span class="chart-label"><span class="chart-swatch" style="background:${ACP.STYLES[p.st].cor}"></span>${ACP.STYLES[p.st].curto}</span></td></tr>`).join('');
        return `<h4 class="rp-momento-titulo">Momento ${esc(q.momento.split(' ')[0])} — Q${q.id}</h4>
        <div class="tbl-scroll"><table class="rp-table rp-table-sm rp-words-tbl">${cabecaMomento}<tbody>${linhas}</tbody></table></div>`;
    }).join('');


    return `
    <div class="rp-cover">
        <div class="rp-logo">IPA</div>
        <h1>Relatório do Perfil de Atendimento</h1>
        <div class="rp-sub">Abordagem ACP · Relatório personalizado por IA · Homologação</div>
        <p class="rp-nome">${esc(dados.nome)}</p>
        <p class="rp-meta">${esc(dados.org)}</p>
        <p class="rp-date">${dataFmt}</p>
    </div>
    <section class="rp-section"><h2>1 · Apresentação</h2>${prosa('f1_apresentacao')}</section>
    <section class="rp-section"><h2>2 · Resultados da Pesquisa</h2>
        <div class="rp-hero-style" style="background:${pred.cor}">
            <div class="h-label">Seu estilo predominante</div>
            <div class="h-name">${esc(ACP.PERFIS[pred.key].titulo)}</div>
            <div class="h-pts">${pred.pontos} pontos · ${pred.pct.toFixed(1)}% do total de ${r.total}</div>
        </div>
        <table class="rp-table rp-table-sm">
            <thead><tr><th>Estilo</th><th class="num">Pontos</th><th class="num">%</th><th class="num">Diferença</th><th>Classificação</th></tr></thead>
            <tbody>${tabela}</tbody></table>
        ${pieChart(r.ranking, r.total)}
        ${prosa('f3_resultados')}</section>
    <section class="rp-section"><h2>3 · Interpretação do Perfil</h2>
        <h3>Estilo predominante — ${esc(ACP.PERFIS[pred.key].titulo)}</h3>${prosa('f4_predominante')}
        <h3>Estilo secundário — ${esc(ACP.PERFIS[sec.key].titulo)}</h3>${prosa('f4_secundario')}</section>
    <section class="rp-section"><h2>4 · Os Momentos do Atendimento</h2>
        ${prosa('f5_momentos')}
        <h3>Sua pontuação por estilo em cada momento</h3>${matriz}
        <h3>A trajetória dos estilos ao longo do atendimento</h3>
        ${lineChartMomentos(r.porMomento)}
        <h3>Leitura do gráfico</h3>${prosa('f5_grafico')}</section>
    <section class="rp-section"><h2>5 · Talentos e Pontos a Desenvolver</h2>
        <h3>Talentos comportamentais (pontuações 9 a 11)</h3>${prosa('f6_talentos')}
        <div class="rp-words">${r.talentos.length ? quadrosPorMomento(r.talentos) : '<p class="rp-prose">Nenhuma pontuação 9 ou superior destacada.</p>'}</div>
        <h3>Pontos a desenvolver (pontuações 0 a 2)</h3>${prosa('f6_desenvolver')}
        <div class="rp-words">${r.desenvolver.length ? quadrosPorMomento(r.desenvolver) : '<p class="rp-prose">Nenhuma pontuação crítica (0 a 2).</p>'}</div></section>
    <section class="rp-section"><h2>6 · Recomendações para o Desenvolvimento</h2>${prosa('f7_recomendacoes')}</section>
    <section class="rp-section"><h2>7 · Plano de Ação Individual</h2>
        <ol class="rp-plan" data-ia="f8_plano">${Engine.planoIA(ia.f8_plano)}</ol>
        ${prosa('conclusao')}</section>
    ${Engine.anexoEstilos()}`;
};

/* ============================================================
   SÍNTESES DESCRITIVAS DOS 4 ESTILOS (Zuvela, 23/mar/26) —
   anexo de consulta ao final do relatório Completo.
   ============================================================ */
const SINTESES_ESTILOS = {
    A: {
        titulo: 'Estilo Centrado na Atenção',
        intro: 'O Estilo Atenção é caracterizado por focar nas posturas e gestos que demonstram um comportamento atencioso para com o cliente.',
        blocos: [
            ['Foco na Relação', 'A atenção se exprime através de comportamentos não verbais, como a maneira de olhar, a postura de ouvir, os gestos de acolhimento e a postura corporal geral. É o ato consciente que determina a disposição de "voltar-se para" o cliente.'],
            ['Conexão Emocional', 'Esta variável tem conexão direta com as necessidades de autoestima do cliente e com os aspectos mais sutis do comportamento — as simpatias e antipatias. O profissional utiliza o afeto, o carinho e a simpatia para criar um acolhimento empático e manter o cliente calmo e interessado.'],
            ['Comportamento Evidente', 'Os gestos e falas são os comportamentos mais evidentes, indicadores da atenção despendida. O profissional demonstra uma propensão a ser Atencioso, Acolhedor e Cuidadoso, o que desperta um sentimento de simpatia no cliente e favorece a aproximação e o relacionamento.']
        ],
        excesso: 'Embora a Atenção seja vital, o excesso ou exagero em ser agradável indica uma preocupação em controlar ou eliminar todas as angústias do cliente. Uma alta preferência, quando desacompanhada das outras variáveis, pode levar a um atendimento que é caloroso, mas inseguro ou até mesmo ineficaz.',
        falta: 'Da mesma forma, a falta ou ausência de atenção gera um impacto muito negativo no cliente, uma vez que afeta diretamente a sua autoestima. Essa indiferença pode ocasionar reações de indignação e até mesmo de confronto verbal acalorado.'
    },
    C: {
        titulo: 'Estilo Centrado na Comunicação',
        intro: 'O Estilo Centrado na Comunicação é caracterizado por priorizar o diálogo como instrumento essencial para construir entendimento entre profissional e cliente.',
        blocos: [
            ['Foco no Diálogo', 'A comunicação é compreendida como o processo que torna conscientes dúvidas, necessidades, orientações e expectativas. Falar, ouvir e se fazer entender são ações centrais que permitem ao profissional conduzir o atendimento de forma clara, objetiva e segura. O diálogo funciona como o eixo que organiza a interação e orienta as decisões.'],
            ['Escuta Ativa como Base da Relação', 'O "ato de ouvir" é considerado mais determinante que o ato de falar. A escuta ativa permite captar nuances, interpretar corretamente as demandas e responder de maneira adequada. Esse comportamento favorece relações mais humanizadas e fortalece a confiança do cliente no processo de atendimento.'],
            ['Clareza e Troca de Informações', 'O profissional que adota esse estilo busca eliminar ruídos e interferências, garantindo que a troca de informações seja fluida. Estar atento ao ambiente, ao uso de dispositivos e à expressão verbal do cliente são elementos fundamentais. A clareza e a veracidade das informações passadas ao cliente são outros elementos-chave. A comunicação é utilizada como lente para interpretar o cliente e ajustar o atendimento às suas necessidades.']
        ],
        excesso: 'O excesso de comunicação pode transformar o atendimento em algo prolixo, disperso ou cansativo. Falar demais, explicar em excesso ou insistir em detalhes irrelevantes pode gerar confusão, perda de foco e até impaciência no cliente. Quando não equilibrado com outros estilos, o atendimento pode se tornar verborrágico e pouco efetivo.',
        falta: 'A falta de comunicação compromete diretamente o entendimento e a segurança do cliente. Silêncios prolongados, respostas vagas ou ausência de explicações podem gerar insegurança, interpretações equivocadas e retrabalho. A insuficiência de diálogo tende a criar distanciamento e prejudicar a qualidade da relação.'
    },
    P: {
        titulo: 'Estilo Centrado no Procedimento',
        intro: 'O Estilo Centrado no Procedimento é caracterizado pela valorização do cumprimento rigoroso de protocolos técnicos e administrativos como base para garantir qualidade, segurança e padronização no atendimento.',
        blocos: [
            ['Foco no Método e na Execução Correta', 'O procedimento é entendido como o modo adequado de agir, seguindo técnicas, métodos e trâmites estabelecidos pelas normas da profissão e da própria empresa prestadora dos serviços. O profissional acredita que dominar processos, regras e padrões é essencial para assegurar um atendimento consistente e confiável.'],
            ['Validação Técnica e Organizacional', 'Os procedimentos técnicos são estruturados e validados por critérios científico-profissionais, enquanto os administrativos refletem diretrizes estratégicas das organizações. Ambos orientam a prática e garantem que o serviço seja entregue de forma uniforme, seja no atendimento presencial ou digital.'],
            ['Padronização como Referência para Decisões', 'O profissional que adota esse estilo utiliza e segue os protocolos padrões estabelecidos como principal referência para interpretar situações e tomar decisões.']
        ],
        excesso: 'O excesso de foco no procedimento pode tornar o atendimento rígido, inflexível ou distante. A preocupação exagerada com normas pode levar à perda de sensibilidade diante das necessidades individuais do cliente, gerando sensação de frieza, burocracia ou falta de acolhimento.',
        falta: 'A ausência de preparação com os procedimentos compromete a qualidade e a segurança do atendimento. Sem seguir métodos claros, o profissional pode cometer erros, gerar inconsistências, descumprir normas institucionais e transmitir insegurança ao cliente. A falta de padronização tende a prejudicar a confiabilidade do serviço.'
    },
    E: {
        titulo: 'Estilo Equilibrado',
        intro: 'O Estilo Equilibrado caracteriza-se pela capacidade de integrar, de forma simultânea e dinâmica, as três variáveis essenciais do atendimento: Atenção, Comunicação e Procedimento. Esse equilíbrio é resultado de um processo contínuo de aprendizado, construído pela experiência, pela formação técnica e pela reflexão sobre as experiências com o atendimento de clientes e os feedbacks recebidos.',
        blocos: [
            ['Integração Harmônica das Três Dimensões', 'O profissional ajusta sua postura conforme as necessidades do cliente, combinando acolhimento, clareza comunicativa e execução técnica adequada. Atenção, Comunicação e Procedimento não competem entre si; ao contrário, são utilizadas de maneira complementar para garantir um atendimento completo e humanizado.'],
            ['Sensibilidade às Necessidades Individuais', 'Esse estilo se destaca pela capacidade de perceber as reações emocionais do cliente e adaptar o atendimento em tempo real. Uma de suas características é a flexibilidade. O profissional reduz ansiedades, transmite segurança e oferece informações acessíveis, sem perder de vista a importância de seguir corretamente os protocolos.'],
            ['Foco na Qualidade Percebida pelo Cliente', 'O atendimento equilibrado reconhece que o cliente avalia o serviço não apenas pelo resultado técnico, mas pela forma como suas necessidades são compreendidas e atendidas. O profissional mantém o aspecto humano da interação enquanto cumpre os trâmites técnicos e administrativos necessários com precisão e eficiência.']
        ],
        excesso: 'Quando o equilíbrio é buscado de forma artificial ou mecânica, o atendimento pode se tornar indeciso ou pouco autêntico. O esforço exagerado para "agradar em todas as frentes" pode gerar perda de foco, inconsistência nas decisões ou dificuldade em priorizar o que é mais importante em cada situação.',
        falta: 'A ausência de equilíbrio leva à predominância excessiva de uma das variáveis, comprometendo a experiência do cliente. Sem integrar Atenção, Comunicação e Procedimento, o atendimento pode se tornar frio, confuso ou tecnicamente falho. A falta de harmonia entre as dimensões reduz a qualidade percebida e enfraquece a relação com o cliente.'
    }
};

/* Anexo de consulta: síntese descritiva de cada um dos 4 estilos */
Engine.anexoEstilos = function () {
    const corpo = ['A', 'C', 'P', 'E'].map(k => {
        const s = SINTESES_ESTILOS[k], cor = ACP.STYLES[k].cor;
        return `<div class="rp-anexo-estilo">
            <h3 style="color:${cor}"><span class="chart-swatch" style="background:${cor}"></span> ${esc(s.titulo)}</h3>
            <div class="rp-prose"><p>${esc(s.intro)}</p></div>
            ${s.blocos.map(([t, p]) => `<div class="rp-prose"><p><strong>${esc(t)}:</strong> ${esc(p)}</p></div>`).join('')}
            <div class="rp-prose"><p><strong>⚠ Risco do excesso:</strong> ${esc(s.excesso)}</p>
            <p><strong>⚠ Risco da falta:</strong> ${esc(s.falta)}</p></div>
        </div>`;
    }).join('');
    return `<section class="rp-section"><h2>Anexo · Síntese dos 4 Estilos — para consulta</h2>
        <div class="rp-prose"><p>Guarde este anexo como referência: ele descreve a essência de cada estilo da
        Abordagem ACP, as características predominantes e os alertas de excesso e de falta de cada variável.</p></div>
        ${corpo}</section>`;
};

/* Leitura do percurso dos estilos nos três momentos, calculada com os pontos
   da pessoa: ponto mais alto, mais baixo, estilo que mais varia e o mais
   constante. Usada no relatório completo e no resumido. */
function leituraPercurso(r) {
    const nomesQ = { 1: 'no início do atendimento', 2: 'durante o atendimento', 3: 'no término do atendimento' };
    const series = ['A', 'C', 'P', 'E'].map(k => {
        const vals = [1, 2, 3].map(q => r.porMomento[q][k]);
        return { curto: ACP.STYLES[k].curto, vals, amp: Math.max(...vals) - Math.min(...vals) };
    });
    let pico = { v: -1 }, vale = { v: 999 };
    series.forEach(s => s.vals.forEach((v, i) => {
        if (v > pico.v) pico = { v, s, q: i + 1 };
        if (v < vale.v) vale = { v, s, q: i + 1 };
    }));
    const maisVolatil = [...series].sort((a, b) => b.amp - a.amp)[0];
    const maisEstavel = [...series].sort((a, b) => a.amp - b.amp)[0];
    const extremos = `O ponto mais alto de todo o percurso é <strong>${esc(pico.s.curto)}</strong> ${nomesQ[pico.q]}, com
        ${pico.v} pontos; o mais baixo é <strong>${esc(vale.s.curto)}</strong> ${nomesQ[vale.q]}, com ${vale.v} pontos.`;
    // perfil sem variação relevante entre os momentos: não há "estilo que mais muda"
    if (maisVolatil.amp <= 2) {
        return `<p>${extremos} As intensidades praticamente não variam entre os momentos (amplitude máxima de
        ${maisVolatil.amp} ${maisVolatil.amp === 1 ? 'ponto' : 'pontos'}) — o uso dos estilos tende a ser constante do início ao fim.</p>`;
    }
    return `<p>${extremos}
        O estilo que mais muda de intensidade entre os momentos é <strong>${esc(maisVolatil.curto)}</strong>
        (amplitude de ${maisVolatil.amp} pontos) — sinal de que o seu uso depende fortemente da etapa do atendimento.
        O mais constante é <strong>${esc(maisEstavel.curto)}</strong> (amplitude de ${maisEstavel.amp} ${maisEstavel.amp === 1 ? 'ponto' : 'pontos'}),
        presente de forma parecida do início ao fim.</p>`;
}

/* Textos PADRONIZADOS do relatório resumido (Zuvela/Milreu, 28/nov/26), por
   estilo predominante: "def" abre o relatório ao lado do cartão do estilo;
   "compl" vem logo após a tabela de pontuação e o gráfico de rosca. */
const RESUMO_ESTILOS = {
    A: {
        def: 'O Estilo Centrado na Atenção valoriza os comportamentos não verbais que demonstram acolhimento, cuidado e presença do cliente, mediante o olhar, a postura, os gestos e a forma de falar.',
        compl: 'A atenção envolve tanto ações conscientes quanto aspectos sutis, como simpatias e antipatias, que influenciam emoções e são percebidas mesmo sem intenção. Esses elementos são comuns nas relações interpessoais e afetam a qualidade das interações. No atendimento, a atenção é essencial para despertar interesse, criar conexão e estabelecer o rapport, facilitando um relacionamento produtivo.'
    },
    C: {
        def: 'O Estilo Centrado na Comunicação valoriza a importância do diálogo como meio fundamental para gerar entendimento entre profissional e cliente.',
        compl: 'A comunicação é vista como o processo que torna consciente dúvidas, necessidades, orientações e expectativas, permitindo que o atendimento ocorra de forma clara e segura. No atendimento, a escuta ativa torna-se diferencial de qualidade e favorece as relações interpessoais mais humanizadas. O profissional prioriza o diálogo como eixo central do atendimento.'
    },
    P: {
        def: 'O Estilo Centrado no Procedimento valoriza a execução correta dos protocolos técnicos e administrativos como elemento central do atendimento.',
        compl: 'O profissional acredita que precisa dominar conhecimentos, métodos e habilidades definidos pelas normas e padrões para garantir qualidade e segurança. Procedimento é entendido como o modo adequado de agir, seguindo técnicas, métodos e trâmites estabelecidos. O profissional prioriza seguir rigorosamente os protocolos como referência principal para suas decisões.'
    },
    E: {
        def: 'O Estilo Equilibrado valoriza a capacidade de integrar, de forma dinâmica e simultânea, as três variáveis essenciais do atendimento: Atenção, Comunicação e Procedimento.',
        compl: 'Esse equilíbrio resulta de um processo contínuo de aprendizado. No dia a dia, o profissional que adota esse estilo demonstra sensibilidade às necessidades individuais de cada cliente, ajustando sua postura para oferecer acolhimento, informações claras e execução técnica adequada. Esse estilo favorece a construção de relacionamentos positivos, abertos e equilibrados.'
    }
};

/* ============================================================
   RELATÓRIO RESUMIDO (1 página, estilo dashboard) — gerado logo
   após o preenchimento. Só as informações mais importantes e os
   gráficos; inclui Flexível / Não flexível; NADA de desenvolvimento.
   ============================================================ */
Engine.renderResumo = function (dados, r, opts) {
    const pred = r.ranking[0];
    const agora = new Date();
    const dataFmt = agora.toLocaleDateString('pt-BR') + ' ' +
        agora.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    const flexivel = r.regra !== 'FORTE_APEGO';
    const nomeRegra = { FORTE_APEGO: 'Forte apego ao estilo predominante', FLEXIVEL: 'Perfil flexível',
                        EQUILIBRADO_NATURAL: 'Equilíbrio natural', EQUILIBRADO_MODELO: 'Equilibrado modelo' }[r.regra] || '';

    /* tabela "Pontuação por estilo" (ordem decrescente — o ranking) */
    const tabela = r.ranking.map((s, i2) => `<tr class="${i2 === 0 ? 'hl' : ''}">
        <td><span class="chart-label"><span class="chart-swatch" style="background:${s.cor}"></span>${esc(s.curto)}</span></td>
        <td class="num">${s.pontos}</td><td class="num">${s.pct.toFixed(1)}%</td>
        <td class="num">${i2 === 0 ? '—' : '−' + r.difs[i2 - 1]}</td></tr>`).join('');

    /* "Estilos em cada momento" — MESMA ORDEM da tabela de pontuação */
    const matrizLinhas = r.ranking.map(s => {
        const k = s.key;
        const vals = [1, 2, 3].map(q => r.porMomento[q][k]);
        return `<tr><td><span class="chart-label"><span class="chart-swatch" style="background:${s.cor}"></span>${esc(s.curto)}</span></td>
            ${vals.map((v, i2) => `<td class="num${v === Math.max(...['A','C','P','E'].map(x => r.porMomento[i2+1][x])) ? ' hl-cell' : ''}">${v}</td>`).join('')}
            <td class="num tot-col">${r.totais[k]}</td></tr>`;
    }).join('');

    /* rodapé conforme a orientação do gestor (cartão "Entrega do relatório completo") */
    const entregaTxt = (opts && opts.entrega === 'auto')
        ? 'será enviado automaticamente para o seu e-mail em instantes.'
        : 'será enviado pelo gestor, por e-mail, no momento definido por ele.';

    /* descrições do sistema: estilo predominante + flexibilidade */
    const textoEstilo = RESUMO_ESTILOS[pred.key] || { def: '', compl: '' };
    const descEstilo = textoEstilo.def;

    return `<div class="rz-page">
        <div class="rz-top">
            <div class="rz-top-c">
                <h2>Relatório Resumido · Perfil de Atendimento</h2>
                <div class="rz-head-sub">Abordagem ACP · Indicador do Perfil de Atendimento</div>
                <div class="rz-empresa">${esc(dados.org)}</div>
            </div>
            <div class="rz-data">${dataFmt}</div>
        </div>
        <div class="rz-ident">
            <div>${esc(dados.nome)}</div>
            <div>${esc(dados.funcao || '')}</div>
        </div>
        <!-- três linhas alinhadas, como no modelo: texto/tabela à esquerda, destaque à direita -->
        <div class="rz-row">
            <p class="rz-desc rz-desc-estilo">${esc(descEstilo)}</p>
            <div class="rz-hero" style="background:${pred.cor}">
                <div class="h-label">Estilo predominante</div>
                <div class="h-name">${esc(ACP.PERFIS[pred.key].titulo)}</div>
                <div class="h-pts">${pred.pontos} pontos · ${pred.pct.toFixed(1)}% de ${r.total}</div>
            </div>
        </div>
        <div class="rz-row">
            <div>
                <h4>Pontuação por estilo</h4>
                <table class="rp-table rp-table-sm">
                    <thead><tr><th>Estilo</th><th class="num">Pontos</th><th class="num">%</th><th class="num">Dif.</th></tr></thead>
                    <tbody>${tabela}</tbody></table>
            </div>
            <div class="rz-pie">${pieChart(r.ranking, r.total)}</div>
        </div>
        <p class="rz-texto">${esc(textoEstilo.compl)}</p>
        <div class="rz-row">
            <p class="rz-desc">${r.diagnostico}</p>
            <div class="rz-flex ${flexivel ? 'rz-flex-sim' : 'rz-flex-nao'}">
                <div class="rz-flex-badge">${flexivel ? 'FLEXÍVEL' : 'NÃO FLEXÍVEL'}</div>
                <div class="rz-flex-nome">${esc(nomeRegra)}</div>
                <div class="rz-flex-det">Diferença 1º → 2º estilo: <strong>${r.difs[0]} pontos</strong> (critério: 15)</div>
            </div>
        </div>
        <h3 class="rz-mid">Distribuição das suas preferências em cada momento do atendimento</h3>
        <div class="rz-grid">
            <div class="rz-col">
                <h4 class="rz-tit-centro">Estilos em cada momento</h4>
                <table class="rp-table rp-table-sm rp-matrix">
                    <thead><tr><th>Estilo</th><th class="num">Q1</th><th class="num">Q2</th><th class="num">Q3</th><th class="num">Total</th></tr></thead>
                    <tbody>${matrizLinhas}</tbody></table>
            </div>
            <div class="rz-col">
                <h4 class="rz-tit-centro">Trajetória nos momentos</h4>
                <div class="rz-line">${lineChartMomentos(r.porMomento)}</div>
            </div>
        </div>
        <div class="rz-texto rz-percurso">${leituraPercurso(r)}</div>
        <p class="rz-nota">Este é o resumo do seu IPA. O <strong>relatório completo e personalizado</strong>,
        com a análise detalhada do seu perfil e o anexo de consulta dos 4 estilos, ${entregaTxt}</p>
    </div>`;
};
