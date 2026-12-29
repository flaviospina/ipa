/* ============================================================
   IPA — Visão coletiva (estudo da equipe)
   Usado pela Administração e pela Área da Empresa: as duas telas
   mostram exatamente o mesmo estudo, calculado no navegador a
   partir da consulta 'dash' (somente leitura; nada é gravado).

   EstudoColetivo.html(r) devolve o HTML do estudo. "r" é a
   resposta da consulta: { empresa, funcionarios[], momentos }.
   ============================================================ */
const EstudoColetivo = (function () {
    const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

    /* estilos do estudo, iguais nas duas telas */
    const CSS = `
        .est-bar-row { display:grid; grid-template-columns:165px 1fr 110px; gap:10px; align-items:center; margin:6px 0; font-size:13.5px; }
        .est-lbl { font-weight:700; display:flex; align-items:center; gap:7px; }
        .est-track { background:var(--surface); border-radius:6px; height:14px; overflow:hidden; }
        .est-bar { height:100%; border-radius:6px; }
        .est-val { font-variant-numeric:tabular-nums; font-size:12.5px; color:var(--ink-2); }
        .sw { display:inline-block; width:10px; height:10px; border-radius:3px; }
        .delta-pos { color:var(--ok); font-weight:700; }
        .delta-neg { color:var(--danger); font-weight:700; }
        .delta-zero { color:var(--ink-3); }
        .est-prose { font-size:14px; color:var(--ink-2); line-height:1.6; }
        .est-prose p { margin:8px 0; }
        h3.est { font-size:15px; margin:22px 0 10px; }
        @media print { .est-bar-row { break-inside:avoid; } h3.est { break-after:avoid; } }
        .pdfgen-aviso { position:fixed; left:50%; bottom:26px; transform:translateX(-50%); z-index:99999;
            background:#16213a; color:#fff; font-weight:700; font-size:14px; padding:13px 22px; border-radius:999px;
            display:flex; align-items:center; gap:10px; box-shadow:0 14px 34px -12px rgba(22,33,58,.6); }
        .pdfgen-spin { width:17px; height:17px; border:2.5px solid rgba(255,255,255,.35); border-top-color:#fff;
            border-radius:50%; animation:pdfspin .8s linear infinite; display:inline-block; }
        @keyframes pdfspin { to { transform:rotate(360deg); } }
        .pdfgen-area .no-print { display:none !important; }`;
    (function () {
        if (typeof document === 'undefined' || document.getElementById('estudo-coletivo-css')) return;
        const st = document.createElement('style');
        st.id = 'estudo-coletivo-css'; st.textContent = CSS;
        document.head.appendChild(st);
    })();

    function html(r) {
        const f = r.funcionarios || [];
        if (!f.length) return '';

        const K = ['A', 'C', 'P', 'E'];
        const NOMES_BD = { A: 'Atenção', C: 'Comunicação', P: 'Procedimento', E: 'Equilibrado' };   // como está gravado no banco
        const NOMES = { A: 'Atenção', C: 'Comunicação', P: 'Procedimento', E: 'Equilíbrio Dinâmico' };
        const CORES = { A: '#d9a400', C: '#e8401a', P: '#2952cc', E: '#0e9f6e' };
        const PERFIS = { FORTE_APEGO: 'Forte apego ao estilo', FLEXIVEL: 'Perfil flexível',
                         EQUILIBRADO_NATURAL: 'Equilíbrio natural', EQUILIBRADO_MODELO: 'Equilibrado (modelo)' };
        /* nomes alterados na Administração (aba "Textos e documentos") valem no lugar dos originais */
        Object.keys(PERFIS).forEach(k => {
            const v = (EstudoColetivo.textos || {})['classificacao.' + k];
            PERFIS[k] = esc(typeof v === 'string' && v.trim() ? v.trim() : PERFIS[k]);
        });
        const n = f.length;
        const fmt = x => (Math.round(x * 10) / 10).toLocaleString('pt-BR');
        const pct = x => (Math.round(x / n * 1000) / 10).toLocaleString('pt-BR') + '%';

        /* 1 · distribuição dos estilos predominantes */
        const dist = {}; K.forEach(k => { dist[k] = f.filter(x => x.predominante === NOMES_BD[k]).length; });
        const distHtml = K.map(k => `<div class="est-bar-row">
            <span class="est-lbl"><span class="sw" style="background:${CORES[k]}"></span>${NOMES[k]}</span>
            <div class="est-track"><div class="est-bar" style="width:${n ? (dist[k] / n * 100).toFixed(1) : 0}%;background:${CORES[k]}"></div></div>
            <span class="est-val">${dist[k]} pessoa(s) · ${pct(dist[k])}</span>
        </div>`).join('');

        /* 2 · média do grupo por variável — em ORDEM DECRESCENTE (Zuvela 08/nov),
           mantendo as barras (máximo teórico: 90 por estilo) */
        const media = {}; K.forEach(k => { media[k] = f.reduce((s, x) => s + x[k], 0) / n; });
        const rankMedia = [...K].sort((a, b) => media[b] - media[a]);
        const mediaHtml = rankMedia.map((k, i) => `<div class="est-bar-row">
            <span class="est-lbl"><span class="sw" style="background:${CORES[k]}"></span>${i + 1} - ${NOMES[k]}</span>
            <div class="est-track"><div class="est-bar" style="width:${(media[k] / 90 * 100).toFixed(1)}%;background:${CORES[k]}"></div></div>
            <span class="est-val">média ${fmt(media[k])} pts</span>
        </div>`).join('');

        /* 3 · cada pessoa × média do grupo */
        const delta = d => d > 0 ? `<span class="delta-pos">+${fmt(d)}</span>` : d < 0 ? `<span class="delta-neg">−${fmt(-d)}</span>` : '<span class="delta-zero">0</span>';
        const pessoas = f.map(x => {
            const soma = K.reduce((s, k) => s + Math.abs(x[k] - media[k]), 0);
            return { x, soma };
        });
        const maisSingular = pessoas.reduce((a, b) => a.soma >= b.soma ? a : b).x;
        /* na tela: uma linha por pessoa com nome, estilo predominante e perfil; o "+" abre a
           pontuação por estilo. No PDF a tabela sai inteira, e a coluna "Predominante"
           (classe no-pdf) fica só na tela — o documento continua como sempre foi. */
        const kPred = x => K.find(k => NOMES_BD[k] === x.predominante);
        const pessoaHtml = `<div class="tbl-scroll"><table data-exp="estudo">
            <thead><tr><th data-p>Profissional</th><th data-p="l" class="no-pdf">Predominante</th>${K.map(k => `<th class="center" data-r="${NOMES[k]} (pts · Δ média)">${NOMES[k]}<br><span style="font-weight:600;color:var(--ink-3)">pts · Δ média</span></th>`).join('')}<th data-p>Perfil</th></tr></thead>
            <tbody>${f.map(x => `<tr>
                <td><strong>${esc(x.nome)}</strong></td>
                <td class="no-pdf">${kPred(x) ? `<span class="sw" style="background:${CORES[kPred(x)]};margin-right:7px"></span>${NOMES[kPred(x)]}` : esc(x.predominante || '—')}</td>
                ${K.map(k => `<td class="center">${x[k]} · ${delta(x[k] - media[k])}</td>`).join('')}
                <td>${PERFIS[x.regra] || esc(x.regra)}</td>
            </tr>`).join('')}</tbody></table></div>`;

        /* 4 · análise de flexibilidade */
        const porRegra = {}; f.forEach(x => { porRegra[x.regra] = (porRegra[x.regra] || 0) + 1; });
        const flexHtml = Object.keys(PERFIS).map(k => `<div class="est-bar-row">
            <span class="est-lbl" style="font-size:12.5px">${PERFIS[k]}</span>
            <div class="est-track"><div class="est-bar" style="width:${n ? ((porRegra[k] || 0) / n * 100).toFixed(1) : 0}%;background:var(--brand)"></div></div>
            <span class="est-val">${porRegra[k] || 0} pessoa(s) · ${pct(porRegra[k] || 0)}</span>
        </div>`).join('');

        /* leitura automática (estrutura e textos conforme Zuvela 08/nov/26) */
        const NOMES_LONGO = { A: 'Centrado na Atenção', C: 'Centrado na Comunicação', P: 'Centrado no Procedimento', E: 'Centrado no Equilíbrio Dinâmico' };
        const rank = [...K].sort((a, b) => dist[b] - dist[a] || media[b] - media[a]);
        const k1 = rank[0];
        const k2med = rankMedia[0] === k1 ? rankMedia[1] : rankMedia.filter(k => k !== k1)[0];
        const kMedTop = rankMedia[0];
        const kMedBaixa = rankMedia[rankMedia.length - 1];
        const nApego = porRegra.FORTE_APEGO || 0;
        const nFlex = porRegra.FLEXIVEL || 0;
        const nEquil = (porRegra.EQUILIBRADO_NATURAL || 0) + (porRegra.EQUILIBRADO_MODELO || 0);

        /* por momento: líder coletivo × o que o momento tipicamente pede */
        const M = r.momentos || null;
        const ESPERADO = { 1: 'A', 2: 'P', 3: 'C' };
        const NOMES_Q = { 1: 'No Início do Atendimento', 2: 'Durante o Atendimento', 3: 'Ao Término do Atendimento' };
        const NOMES_Q_CURTO = { 1: 'Início', 2: 'Durante', 3: 'Término' };
        const NECESS = { A: 'autoestima', C: 'segurança', P: 'tratamento justo', E: 'integração das três variáveis' };
        const temMomentos = M && [1, 2, 3].some(q => K.some(k => (M[q] || {})[k] > 0));
        const lideresQ = {};
        let momentosHtml = '';
        if (temMomentos) {
            momentosHtml = [1, 2, 3].map(q => {
                const lq = K.reduce((a, b) => M[q][a] >= M[q][b] ? a : b);
                lideresQ[q] = lq;
                const alinhado = lq === ESPERADO[q];
                return `<p><strong>${NOMES_Q[q]}:</strong><br>A ${NOMES[lq]} se mostra com a maior valorização
                    (média de ${fmt(M[q][lq] / n)} pts por pessoa). ${alinhado
                    ? 'Ela está alinhada ao que este momento tipicamente pede.'
                    : `Ela não está alinhada a este momento, que tipicamente pede destaque em ${NOMES[ESPERADO[q]]}.`}</p>`;
            }).join('');
        }

        /* recomendações comuns — textos do Zuvela: o atendimento é sempre
           individual; a liderança conduz o reforço em equipe */
        const recs = [];
        if (temMomentos) [1, 2, 3].forEach(q => {
            if (lideresQ[q] !== ESPERADO[q]) {
                recs.push(`<strong>No momento ${NOMES_Q_CURTO[q]}:</strong> a ênfase do grupo está em
                    <em>${NOMES[lideresQ[q]]}</em>, mas esse momento tipicamente pede <em>${NOMES[ESPERADO[q]]}</em>
                    (atendimento à necessidade de ${NECESS[ESPERADO[q]]} do cliente).
                    <em>Recomendação comum:</em> cada integrante, nos próprios atendimentos, deve moderar a força atual
                    e valorizar, nesse momento e ao mesmo tempo, comportamentos relacionados a ${NOMES[ESPERADO[q]]}.
                    Em equipe, a liderança deve acompanhar os relatos na reunião periódica de gestão.`);
            }
        });
        recs.push(`<strong>Fortalecer a variável ${NOMES[kMedBaixa]}:</strong> é a variável menos valorizada do grupo
            (${fmt(media[kMedBaixa])} pts).
            <em>Recomendação comum:</em> vale realizar uma análise mais profunda com a equipe para verificar as práticas
            atuais no uso dos comportamentos de ${NOMES[kMedBaixa]} relacionados às necessidades dos clientes,
            identificar o que é comum (faz parte dos padrões definidos), o que requer diferenciação e o que pode ser
            incorporado como inovação.`);
        recs.push(`<strong>Moderar a variável ${NOMES[kMedTop]}:</strong> é a grande força do grupo
            (${fmt(media[kMedTop])} pts) e, como todo atendimento é individual, o excesso aparece um a um: cada
            profissional tende a aplicá-la além do que a situação possa estar pedindo.
            <em>Recomendação comum:</em> a liderança deve trazer o assunto para ser analisado com a equipe e solicitar
            que cada integrante observe, nos próprios atendimentos, os sinais de excesso de ${NOMES[kMedTop]} na reação
            do cliente e calibre a intensidade. Posteriormente, em reuniões com a equipe, analisar como foram essas
            práticas e seus impactos na satisfação dos clientes e como incorporá-las nos novos atendimentos.`);
        if (n > 0 && nApego / n >= 0.3) {
            recs.push(`<strong>Incrementar a versatilidade:</strong> ${pct(nApego)} da equipe tem forte apego ao próprio
                estilo. <em>Recomendação comum:</em> em situações de treinamento, realizar simulações de atendimento
                (fora do atendimento real) com estilos trocados, acompanhadas de feedback da equipe e do facilitador —
                cada um leva o aprendizado para os próprios atendimentos.`);
        }
        recs.push(`<strong>Feedback contínuo:</strong> incorporado às práticas de gestão das lideranças (por exemplo,
            fazendo parte da rotina quinzenal da equipe).
            <em>Recomendação comum:</em> troca de experiências entre os participantes da equipe sobre as experiências
            com os clientes.`);

        const leituraFlex = `
            <p><strong>Leitura:</strong> o primeiro estilo mais predominante é o
            <strong>${NOMES_LONGO[k1]}</strong> — ${dist[k1]} profissional(is) (${pct(dist[k1])} da amostra estudada),
            com média de ${fmt(media[k1])} pontos na equipe. O segundo estilo valorizado nesta equipe (pela média) é o
            <strong>${NOMES_LONGO[k2med]}</strong>, com ${fmt(media[k2med])} pontos.</p>`;

        const resumo = `
            <p>Considerando os ${n} profissionais avaliados, o <strong><em>estilo predominante</em></strong> comum é o
            <strong>${NOMES_LONGO[k1]}</strong> — ${dist[k1]} pessoa(s), ${pct(dist[k1])} da amostra. Na média das
            pontuações, a variável mais valorizada pelo grupo é <strong>${NOMES[kMedTop]}</strong>
            (${fmt(media[kMedTop])} pontos) e a menos valorizada é <strong>${NOMES[kMedBaixa]}</strong>
            (${fmt(media[kMedBaixa])} pontos).</p>
            <p><em>Recomendação: quando uma variável fica em segundo plano no coletivo, vale observar se a necessidade
            dos clientes associada a ela está sendo coberta pela equipe.</em></p>
            <p>Considerando <strong><em>a flexibilidade</em></strong> no uso dos estilos, temos ${nApego} pessoa(s)
            (${pct(nApego)} da amostra) que apresenta(m) forte apego ao próprio estilo e ${nFlex} pessoa(s) que
            transita(m) entre os diferentes estilos conforme as características do cliente e da situação${nEquil > 0
                ? `, além de ${nEquil} pessoa(s) que já demonstra(m) equilíbrio entre as variáveis` : ''}.</p>
            ${nApego > 0 ? `<p><em>Recomendação: esta condição indica prioridade natural para o desenvolvimento de
            versatilidade no uso dos estilos, buscando o equilíbrio no uso das variáveis.</em></p>` : ''}`;

        const destaque = `
            <p>O perfil mais singular é o de <strong>${esc(maisSingular.nome)}</strong> — é quem mais se distancia
            da média do grupo (somando as diferenças nas quatro variáveis).</p>
            <p><em>O que isso significa:</em> é a pessoa cujo jeito de atender menos se parece com o padrão coletivo —
            não é um defeito, e sim um indicador de diversidade: perfis assim enxergam o atendimento por outra lente e
            tendem a cobrir necessidades do cliente que o padrão dominante da equipe pode deixar descobertas. Vale ler
            o relatório individual com atenção e aproveitá-lo(a) como aprendizado comum com a equipe de colegas de
            perfil típico.</p>`;

        return `
            <h3 class="est">1 · Distribuição dos estilos predominantes</h3>${distHtml}
            <h3 class="est">2 · Média do grupo por variável <span style="font-weight:600;color:var(--ink-3)">(ordem decrescente)</span></h3>${mediaHtml}
            <div class="est-prose" style="margin-top:10px">
                <p><strong>Comentário:</strong> a média é a linha de referência para as análises da valorização das
                variáveis pela equipe. No quadro seguinte, a pontuação de cada pessoa é comparada a estas médias — o
                <strong>Δ</strong> mostra quantos pontos cada um está <span class="delta-pos">acima (+)</span> ou
                <span class="delta-neg">abaixo (−)</span> da média da equipe em cada variável, revelando quem possa
                estar influenciando a equipe mediante o seu comportamento, na medida em que a variável esteja sendo
                usada como a predominante em cada um dos estilos individuais.</p>
                <p>O quadro 3 indica como esta média é usada pelas pessoas em relação à média do grupo:</p>
            </div>
            <h3 class="est">3 · Cada pessoa em relação à média do grupo</h3>${pessoaHtml}
            <h3 class="est">4 · Análise de flexibilidade</h3>${flexHtml}
            <div class="est-prose">${leituraFlex}</div>
            ${temMomentos ? `<h3 class="est">5 · Variáveis predominantes por momento do atendimento</h3>
            <div class="est-prose">${momentosHtml}</div>` : ''}
            <h3 class="est">${temMomentos ? '6' : '5'} · Resumo descritivo do perfil da equipe</h3>
            <div class="est-prose">${resumo}</div>
            <h3 class="est">Destaque</h3>
            <div class="est-prose">${destaque}</div>
            <h3 class="est">Recomendações comuns a todos os integrantes</h3>
            <div class="est-prose"><p>Como todo atendimento é <strong>individual</strong>, cada prática é aplicada por
            cada profissional nos próprios atendimentos; a equipe entra no processo de desenvolvimento como um reforço
            e referência coletiva para o aprendizado — através de reuniões de planejamento, de referências operacionais
            e recomendações da liderança e de feedback coletivo de desempenhos, entre outras práticas de gestão.</p></div>
            <ol style="padding-left:20px;display:grid;gap:10px" class="est-prose">${recs.map(x => `<li>${x}</li>`).join('')}</ol>
            <p class="muted" style="font-size:12px">Estudo gerado automaticamente a partir dos diagnósticos registrados
            (${n} IPA). Médias sobre o máximo teórico de 90 pontos por variável (30 por momento). Uso recomendado:
            desenvolvimento de equipe — não decisões punitivas. Consulta somente leitura.</p>`;
    }

    /* PDF direto: "Organização-análise da equipe-dd-mm-aaaa HHhMM.pdf" */
    function baixarPDF(corpo, empresa) {
        if (!corpo || !corpo.innerHTML.trim()) return;
        /* registros abertos pelo "+" são fechados para a cópia do PDF levar a tabela inteira */
        const reabrir = (typeof Tabela !== 'undefined') ? Tabela.inteira(corpo) : null;
        if (reabrir) setTimeout(reabrir, 0);          // a cópia é feita já na chamada abaixo
        PdfGen.baixarComAviso(corpo, PdfGen.nome([empresa || 'IPA', 'análise da equipe', PdfGen.dataBR()]),
            { fluxo: true, capa: { tipo: 'coletiva', empresa: empresa || '', equipe: 'Toda a equipe',
                                   instrumento: (EstudoColetivo.textos || {})['instrumento.nome'] } });
    }

    return { html, baixarPDF };
})();
