/* ============================================================
   IPA — tabelas com linha única e botão "+" / "−"
   (Administração e Área da Empresa)

   Cada registro ocupa UMA linha, sem quebra: aparecem as colunas
   principais e, quando há mais dados, um botão "+" que abre o
   restante logo abaixo da linha ("−" volta a ocultar). O botão do
   cabeçalho abre ou fecha todos os registros de uma vez.

   Uso, só no HTML da tabela — nada muda em quem monta as linhas:
     <table data-exp="nome">          liga o recurso (o nome guarda
                                      quais registros estão abertos
                                      quando a lista é recarregada)
     <th data-p>      coluna principal em qualquer tela
     <th data-p="l">  principal só em tela larga (no celular vai
                      para os dados abertos pelo "+")
     <th data-a>      coluna de botões ou links de ação: fica na
                      linha em tela larga e vai para o "+" no celular
                      (cabeçalho vazio também é tratado assim)
     demais <th>      dados que só aparecem ao abrir o "+"
     <th data-r="x">  nome do dado no quadro aberto, quando o texto do
                      cabeçalho não serve (ex.: cabeçalho em duas linhas)

   PDF e impressão recebem a tabela INTEIRA, com todas as colunas e
   sem os botões: vale para a cópia que o gerador de PDF faz
   (.pdfgen-area) e para a impressão do navegador. Antes de copiar a
   tela para um PDF, chame Tabela.inteira(elemento) — fecha os registros
   abertos e devolve a função que os reabre.

   No celular a linha não passa da largura da tela: o texto que não
   couber termina em "…" e aparece inteiro ao abrir o registro.

   Linhas com célula mesclada (colspan), como os avisos "Nenhum
   registro", não ganham botão. As células ocultas não são copiadas:
   o conteúdo é movido para o quadro aberto e devolvido ao fechar,
   então botões, links e campos continuam funcionando.
   ============================================================ */
const Tabela = (() => {
    const ESTREITA = window.matchMedia('(max-width: 760px)');
    const abertos = new Map();              // nome da tabela -> Set com as chaves dos registros abertos
    let agendado = false;

    function css() {
        if (document.getElementById('tx-css')) return;
        const st = document.createElement('style');
        st.id = 'tx-css';
        st.textContent = `
        table[data-exp] > thead > tr > th,
        table[data-exp] > tbody > tr:not(.tx-det) > td { white-space:nowrap; }
        table[data-exp] > tbody > tr > td[colspan] { white-space:normal; }
        table[data-exp] .tx-oc { display:none; }
        table[data-exp] .tx-b { width:1%; padding-left:4px; padding-right:2px; }
        .tx-btn { width:26px; height:26px; padding:0; border-radius:7px; border:1.5px solid var(--line,#e4e8ef); background:#fff;
                  color:var(--accent,#2952cc); font:inherit; font-size:17px; font-weight:800; line-height:1; cursor:pointer;
                  display:inline-grid; place-items:center; }
        .tx-btn:hover, .tx-btn:focus-visible { border-color:var(--accent,#2952cc); outline:none; }
        .tx-btn[aria-expanded="true"] { background:var(--accent,#2952cc); border-color:var(--accent,#2952cc); color:#fff; }
        tr.tx-aberta > td { border-bottom-color:transparent; }
        tr.tx-det > td { background:var(--surface,#f6f7f9); padding:12px 14px 14px 44px; white-space:normal; }
        .tx-painel { display:grid; grid-template-columns:repeat(auto-fill,minmax(210px,1fr)); gap:12px 22px; }
        .tx-item { min-width:0; }
        .tx-item.tx-largo { grid-column:1 / -1; }
        .tx-rot { display:block; font-size:10.5px; font-weight:800; text-transform:uppercase; letter-spacing:.07em;
                  color:var(--ink-3,#8a94ab); margin-bottom:3px; }
        .tx-val { overflow-wrap:anywhere; }
        .tx-val .btn { margin:2px 4px 2px 0; }
        /* celular: a linha nunca passa da largura da tela — o que não couber termina em "…"
           e aparece inteiro quando o registro é aberto pelo "+" */
        @media (max-width:760px) {
            tr.tx-det > td { padding-left:14px; }
            table[data-exp].tx-tem { table-layout:fixed; }
            table[data-exp].tx-tem .tx-b { width:38px; }
            table[data-exp].tx-tem > thead > tr > th,
            table[data-exp].tx-tem > tbody > tr:not(.tx-det) > td { overflow:hidden; text-overflow:ellipsis; }
            table[data-exp].tx-tem > tbody > tr.tx-aberta > td { white-space:normal; overflow-wrap:anywhere; }
            table[data-exp]:not(.tx-tem) > tbody > tr > td { white-space:normal; }
        }
        /* documento (PDF ou impressão): todas as colunas, sem botões, com quebra normal */
        .pdfgen-area table[data-exp] .tx-oc, .tx-doc table[data-exp] .tx-oc { display:table-cell; }
        .pdfgen-area table[data-exp] .tx-b, .tx-doc table[data-exp] .tx-b,
        .pdfgen-area table[data-exp] tr.tx-det, .tx-doc table[data-exp] tr.tx-det { display:none; }
        .pdfgen-area table[data-exp], .tx-doc table[data-exp] { table-layout:auto !important; }
        .pdfgen-area table[data-exp] th, .pdfgen-area table[data-exp] td,
        .tx-doc table[data-exp] th, .tx-doc table[data-exp] td { white-space:normal !important; overflow:visible !important; }
        @media print {
            table[data-exp] .tx-oc { display:table-cell; }
            table[data-exp] .tx-b, table[data-exp] tr.tx-det { display:none; }
            table[data-exp] { table-layout:auto !important; }
            table[data-exp] th, table[data-exp] td { white-space:normal !important; overflow:visible !important; }
        }`;
        document.head.appendChild(st);
    }

    /* quais colunas ficam na linha, conforme o cabeçalho e a largura da tela */
    function plano(tab) {
        const ths = Array.from(tab.querySelectorAll(':scope > thead > tr > th')).filter(th => !th.classList.contains('tx-b'));
        const estreita = ESTREITA.matches;
        const cols = ths.map(th => {
            const acao = th.hasAttribute('data-a') || th.textContent.trim() === '';
            const p = th.getAttribute('data-p');
            const visivel = acao ? !estreita : (p !== null && (p !== 'l' || !estreita));
            return { th, acao, visivel, rotulo: th.getAttribute('data-r') || th.textContent.trim() || 'Ações' };
        });
        /* sem nenhuma coluna marcada, a tabela fica como está */
        if (!cols.some(c => !c.acao && c.visivel)) cols.forEach(c => { c.visivel = true; });
        /* se o único item oculto são as ações, elas continuam na linha */
        const ocultas = cols.filter(c => !c.visivel);
        if (ocultas.length && ocultas.every(c => c.acao) && !estreita) ocultas.forEach(c => { c.visivel = true; });
        return { cols, tem: cols.some(c => !c.visivel), visiveis: cols.filter(c => c.visivel).length };
    }

    const nome = (tab) => tab.getAttribute('data-exp') || '';
    function conjunto(tab) {
        const n = nome(tab);
        if (!n) return null;
        if (!abertos.has(n)) abertos.set(n, new Set());
        return abertos.get(n);
    }

    /* troca o sinal e o rótulo do botão só quando mudam: regravar o mesmo texto
       também avisaria o observador da página, que chamaria esta rotina sem parar */
    function sinal(b, aberto, rotulo) {
        const s = aberto ? '−' : '+';
        if (b.textContent !== s) b.textContent = s;
        if (b.getAttribute('aria-expanded') !== String(aberto)) b.setAttribute('aria-expanded', String(aberto));
        if (b.title !== rotulo) { b.title = rotulo; b.setAttribute('aria-label', rotulo); }
    }

    function botao(rotulo) {
        const b = document.createElement('button');
        b.type = 'button'; b.className = 'tx-btn';
        b.textContent = '+';
        b.setAttribute('aria-expanded', 'false');
        b.title = rotulo; b.setAttribute('aria-label', rotulo);
        return b;
    }

    function abrir(tr, pl) {
        if (tr.classList.contains('tx-aberta')) return;
        const det = document.createElement('tr');
        det.className = 'tx-det';
        const td = document.createElement('td');
        td.colSpan = pl.visiveis + 1;
        const painel = document.createElement('div');
        painel.className = 'tx-painel';
        const cels = Array.from(tr.children).filter(c => !c.classList.contains('tx-b'));
        pl.cols.forEach((c, i) => {
            if (c.visivel || !cels[i]) return;
            const item = document.createElement('div');
            item.className = 'tx-item' + (c.acao || cels[i].textContent.trim().length > 70 ? ' tx-largo' : '');
            const rot = document.createElement('span'); rot.className = 'tx-rot'; rot.textContent = c.rotulo;
            const val = document.createElement('div');
            /* leva junto as classes da célula (ex.: os estilos dos links), menos as de posição */
            val.className = ['tx-val'].concat(Array.from(cels[i].classList).filter(x => x !== 'tx-oc' && x !== 'center')).join(' ');
            while (cels[i].firstChild) val.appendChild(cels[i].firstChild);
            if (!val.textContent.trim() && !val.querySelector('button, a, input, select, img')) {
                const vazio = document.createElement('span'); vazio.className = 'tx-vazio muted'; vazio.textContent = '—';
                val.appendChild(vazio);
            }
            val._origem = cels[i];
            item.appendChild(rot); item.appendChild(val); painel.appendChild(item);
        });
        td.appendChild(painel); det.appendChild(td);
        tr.after(det);
        tr.classList.add('tx-aberta');
        const b = tr.querySelector(':scope > .tx-b > .tx-btn');
        if (b) sinal(b, true, 'Ocultar os dados deste registro');
    }

    function fechar(tr) {
        if (!tr.classList.contains('tx-aberta')) return;
        const det = tr.nextElementSibling;
        if (det && det.classList.contains('tx-det')) {
            det.querySelectorAll('.tx-val').forEach(val => {
                if (!val._origem) return;
                val.querySelectorAll(':scope > .tx-vazio').forEach(x => x.remove());
                while (val.firstChild) val._origem.appendChild(val.firstChild);
            });
            det.remove();
        }
        tr.classList.remove('tx-aberta');
        const b = tr.querySelector(':scope > .tx-b > .tx-btn');
        if (b) sinal(b, false, 'Mostrar todos os dados deste registro');
    }

    function chave(tr, pl) {
        if (tr.dataset.k) return tr.dataset.k;
        const cels = Array.from(tr.children).filter(c => !c.classList.contains('tx-b'));
        const i = pl.cols.findIndex(c => c.visivel && !c.acao);
        const c = cels[i];
        if (!c) return '';
        /* texto da primeira coluna principal, sem as opções de um campo de escolha */
        const copia = c.cloneNode(true);
        copia.querySelectorAll('select, button').forEach(x => x.remove());
        return copia.textContent.replace(/\s+/g, ' ').trim();
    }

    function linhasDe(tab) {
        return Array.from(tab.tBodies).reduce((l, tb) => l.concat(Array.from(tb.rows)), []).filter(tr => !tr.classList.contains('tx-det'));
    }

    function cabecalho(tab, pl) {
        const tr = tab.querySelector(':scope > thead > tr');
        if (!tr) return;
        let th = tr.querySelector(':scope > th.tx-b');
        if (pl.tem && !th) {
            th = document.createElement('th'); th.className = 'tx-b';
            const b = botao('Mostrar os dados de todos os registros');
            b.addEventListener('click', () => {
                const linhas = linhasDe(tab).filter(x => x.dataset.tx === 'reg');
                const abrirTodos = linhas.some(x => !x.classList.contains('tx-aberta'));
                const set = conjunto(tab), p = plano(tab);
                linhas.forEach(x => {
                    if (abrirTodos) { abrir(x, p); if (set) set.add(chave(x, p)); }
                    else { fechar(x); if (set) set.delete(chave(x, p)); }
                });
                geral(tab);
            });
            th.appendChild(b); tr.insertBefore(th, tr.firstChild);
        }
        if (!pl.tem && th) th.remove();
        tab.classList.toggle('tx-tem', pl.tem);
        pl.cols.forEach(c => c.th.classList.toggle('tx-oc', !c.visivel));
    }

    /* o botão do cabeçalho mostra "−" quando todos os registros estão abertos */
    function geral(tab) {
        const b = tab.querySelector(':scope > thead > tr > th.tx-b > .tx-btn');
        if (!b) return;
        const linhas = linhasDe(tab).filter(x => x.dataset.tx === 'reg');
        const todos = linhas.length > 0 && linhas.every(x => x.classList.contains('tx-aberta'));
        sinal(b, todos, todos ? 'Ocultar os dados de todos os registros' : 'Mostrar os dados de todos os registros');
        b.style.visibility = linhas.length ? '' : 'hidden';
    }

    function linha(tr, tab, pl) {
        if (tr.dataset.tx) return;
        const cels = Array.from(tr.children);
        const mesclada = cels.some(c => c.colSpan > 1) || cels.length !== pl.cols.length;
        if (mesclada) {
            tr.dataset.tx = 'livre';
            /* a célula mesclada passa a cobrir só as colunas que continuam na tela */
            let pos = 0;
            cels.forEach(c => {
                const span = c.colSpan || 1;
                if (!c.dataset.span) c.dataset.span = String(span);
                if (span > 1) {
                    const faixa = pl.cols.slice(pos, pos + span);
                    const n = faixa.length ? faixa.filter(x => x.visivel || x.acao).length : span;
                    c.colSpan = Math.max(1, n) + (cels.length === 1 && pl.tem ? 1 : 0);
                }
                pos += span;
            });
            if (pl.tem && cels.length > 1) {
                const v = document.createElement('td'); v.className = 'tx-b';
                tr.insertBefore(v, tr.firstChild);
            }
            return;
        }
        tr.dataset.tx = 'reg';
        cels.forEach((c, i) => c.classList.toggle('tx-oc', !pl.cols[i].visivel));
        if (!pl.tem) return;
        const td = document.createElement('td'); td.className = 'tx-b';
        const b = botao('Mostrar todos os dados deste registro');
        b.addEventListener('click', () => {
            const p = plano(tab), set = conjunto(tab), k = chave(tr, p);
            if (tr.classList.contains('tx-aberta')) { fechar(tr); if (set) set.delete(k); }
            else { abrir(tr, p); if (set) set.add(k); }
            geral(tab);
        });
        td.appendChild(b); tr.insertBefore(td, tr.firstChild);
        const set = conjunto(tab);
        if (set && set.size && set.has(chave(tr, pl))) abrir(tr, pl);
    }

    function tabela(tab) {
        const pl = plano(tab);
        cabecalho(tab, pl);
        linhasDe(tab).forEach(tr => linha(tr, tab, pl));
        geral(tab);
    }

    /* volta a tabela ao estado original (usado quando a largura da tela muda de faixa) */
    function desfazer(tab) {
        linhasDe(tab).forEach(tr => {
            fechar(tr);
            const b = tr.querySelector(':scope > .tx-b'); if (b) b.remove();
            Array.from(tr.children).forEach(c => {
                c.classList.remove('tx-oc');
                if (c.dataset.span) c.colSpan = parseInt(c.dataset.span, 10);
            });
            delete tr.dataset.tx;
        });
        const th = tab.querySelector(':scope > thead > tr > th.tx-b'); if (th) th.remove();
    }

    /* fecha os registros abertos dentro de um elemento (para copiar a tabela inteira
       para um PDF ou imprimir) e devolve a função que os reabre */
    function inteira(raiz) {
        const fechados = [];
        (raiz || document).querySelectorAll('table[data-exp] tr.tx-aberta').forEach(tr => {
            fechados.push([tr, tr.closest('table')]);
            fechar(tr);
        });
        return () => fechados.forEach(([tr, tab]) => { if (tr.isConnected && tab) { abrir(tr, plano(tab)); geral(tab); } });
    }

    function tudo() {
        agendado = false;
        document.querySelectorAll('table[data-exp]').forEach(tabela);
    }
    function agendar() {
        if (agendado) return;
        agendado = true;
        (window.requestAnimationFrame || setTimeout)(tudo);
    }

    function iniciar() {
        css();
        tudo();
        new MutationObserver(agendar).observe(document.body, { childList: true, subtree: true });
        const mudou = () => { document.querySelectorAll('table[data-exp]').forEach(desfazer); tudo(); };
        if (ESTREITA.addEventListener) ESTREITA.addEventListener('change', mudou); else if (ESTREITA.addListener) ESTREITA.addListener(mudou);
        /* impressão do navegador (ex.: Relatório 360° em PDF): a tabela sai inteira */
        let reabrir = null;
        window.addEventListener('beforeprint', () => { if (!reabrir) reabrir = inteira(document); document.body.classList.add('tx-doc'); });
        window.addEventListener('afterprint', () => { document.body.classList.remove('tx-doc'); if (reabrir) reabrir(); reabrir = null; });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar); else iniciar();

    return { atualizar: tudo, inteira };
})();
