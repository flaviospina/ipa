/* ============================================================
   PdfGen — geração de PDF DIRETO no navegador (sem impressão).
   O relatório é renderizado no MESMO padrão da página web e flui
   de forma contínua pelas páginas A4: as quebras acontecem apenas
   entre parágrafos, tabelas, gráficos e itens — nunca no meio de
   um bloco — e um título nunca fica sozinho no fim da página.
   Requer: js/vendor/jspdf.umd.min.js + js/vendor/html2canvas.min.js
   ============================================================ */
const PdfGen = (() => {
    const MM = { w: 210, h: 297, ml: 13, mr: 13, mt: 12, mb: 15 }; // A4 + margens
    const TOLERANCIA_PX = 10;      // um bloco pode avançar ~2,5 mm na margem inferior em vez de pular de página
    const LARGURA_RELATORIO = 780; // px — proporção da página web, com corpo de texto ~10,5pt no A4
    const LARGURA_PAINEL = 800;    // px — relatório resumido (1 página)

    /* data e hora de geração no formato do Brasil, válida em nome de arquivo:
       "24-11-2026 14h35" (barras e dois-pontos não podem aparecer no nome) */
    function dataBR() {
        const d = new Date(), p = n => String(n).padStart(2, '0');
        return `${p(d.getDate())}-${p(d.getMonth() + 1)}-${d.getFullYear()} ${p(d.getHours())}h${p(d.getMinutes())}`;
    }
    function limpar(s) {
        return String(s || '')
            .normalize('NFD').replace(/[̀-ͯ]/g, '') // remove acentos (nome de arquivo universal)
            .replace(/[\\/:*?"<>|]/g, ' ').replace(/\s+/g, ' ').trim();
    }
    /* nome modelo: partes unidas por hífen, ex.:
       "Organização-Nome do Funcionário-24-11-2026 14h35-Completo.pdf" */
    function nome(partes) {
        return partes.map(limpar).filter(Boolean).join('-') + '.pdf';
    }

    /* troca cada <svg> por uma imagem rasterizada do mesmo tamanho
       (html2canvas não desenha SVG com fidelidade — padrões, curvas) */
    async function svgsParaImagens(raiz) {
        const svgs = Array.from(raiz.querySelectorAll('svg'));
        await Promise.all(svgs.map(svg => new Promise(res => {
            const rect = svg.getBoundingClientRect();
            const w = Math.max(10, Math.round(rect.width)), h = Math.max(10, Math.round(rect.height));
            const clone = svg.cloneNode(true);
            clone.setAttribute('width', w);
            clone.setAttribute('height', h);
            clone.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
            clone.setAttribute('font-family', "'Inter','Segoe UI',Arial,sans-serif");
            const img = new Image();
            img.width = w; img.height = h;
            img.style.cssText = 'display:block;max-width:100%';
            img.onload = img.onerror = () => res();
            img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new XMLSerializer().serializeToString(clone));
            svg.replaceWith(img);
        })));
        await new Promise(r => setTimeout(r, 120)); // decodificação das imagens
    }

    /* Unidades indivisíveis de um bloco (parágrafo, tabela, gráfico, item de
       lista, título…), com topo/base em px relativos ao bloco. Contêineres
       altos são abertos recursivamente para permitir quebras internas. */
    function unidades(bloco, capacidadePx) {
        const base = bloco.getBoundingClientRect().top;
        const lista = [];
        const INTEIROS = '.rp-pie-wrap,.rp-line-wrap,.rp-hero-style,.rp-cover,.rz-page,.chart-row,.rp-quote,.callout';
        /* só abre um contêiner quando TODOS os filhos são blocos: se houver texto
           solto ou elementos em linha, um corte poderia atravessar uma linha */
        const blocoPuro = (el) => !Array.from(el.childNodes).some(n =>
            (n.nodeType === 3 && n.textContent.trim() !== '') ||
            (n.nodeType === 1 && n.getBoundingClientRect().height > 0 &&
             /^inline/.test(getComputedStyle(n).display)));
        const visitar = (el, nivel) => {
            for (const c of el.children) {
                const r = c.getBoundingClientRect();
                if (r.height < 1 || c.tagName === 'STYLE' || c.tagName === 'SCRIPT') continue;
                const tag = c.tagName;
                const titulo = /^H[1-6]$/.test(tag) || tag === 'THEAD' || c.classList.contains('rp-momento-titulo');
                const candidato = !titulo && nivel < 7 && c.children.length > 0 && !c.matches(INTEIROS);
                let abrir = false;
                if (candidato) {
                    if (tag === 'TABLE') abrir = r.height > capacidadePx * 0.5;       // tabela longa: quebra por linhas
                    else if (tag === 'TBODY' || tag === 'OL' || tag === 'UL') abrir = true;
                    else if (tag === 'DIV' || tag === 'SECTION' || tag === 'ARTICLE') abrir = r.height > 110 && blocoPuro(c);
                    else if (tag === 'LI' && r.height > 200) {
                        /* item longo com sub-lista (plano de ação): o cabeçalho do item
                           fica preso ao 1º sub-item e as quebras só ocorrem entre sub-itens */
                        const sub = c.querySelector(':scope > ul, :scope > ol, :scope > div > ul, :scope > div > ol');
                        if (sub && sub.children.length > 1) {
                            const rs = sub.getBoundingClientRect();
                            lista.push({ top: r.top - base, bottom: rs.top - base, titulo: true, id: 'LI-cabeca' });
                            visitar(sub, nivel + 1);
                            if (r.bottom - rs.bottom > 6) lista.push({ top: rs.bottom - base, bottom: r.bottom - base, titulo: false, id: 'LI-fim' });
                            continue;
                        }
                    }
                }
                if (abrir) visitar(c, nivel + 1);
                else lista.push({ top: r.top - base, bottom: r.bottom - base, titulo, id: tag + '.' + (c.className || '') });
            }
        };
        visitar(bloco, 0);
        lista.sort((a, b) => a.top - b.top);
        return lista;
    }

    /* ---------- CAPAS (marca ACPE) ----------
       A capa é a primeira página SOMENTE do arquivo PDF: não existe na tela.
       tipo: 'sintese' (Resumido) | 'analise' (Completo) | 'coletiva' (Visão coletiva).
       Desenho, textos e fonte (Figtree) conforme as capas fornecidas pela marca;
       os arquivos da fonte ficam em marca/fontes/. */
    const BASE_MARCA = (() => {
        try { return new URL('../../marca/', document.currentScript.src).href; } catch (e) { return '../marca/'; }
    })();
    const CAPA_LETRAS = 'M1.6 144 55.92 4.2H90.27L144.59 144H110.64L100.46 117.44H45.73L35.55 144ZM56.12 89.08H89.87L73.1 44.34ZM224.88 146.4Q204.11 146.4 188.23 137.11Q172.36 127.82 163.27 111.55Q154.18 95.27 154.18 74.1Q154.18 52.93 163.27 36.65Q172.36 20.38 188.23 11.09Q204.11 1.8 224.88 1.8Q240.06 1.8 252.74 7.1Q265.42 12.39 274.71 21.97Q284 31.56 288.99 44.14L258.83 54.33Q255.84 47.34 250.74 42.15Q245.65 36.95 239.16 34.16Q232.67 31.36 224.88 31.36Q213.9 31.36 205.31 36.75Q196.72 42.15 191.93 51.83Q187.14 61.52 187.14 74.1Q187.14 86.68 192.03 96.37Q196.92 106.05 205.61 111.55Q214.3 117.04 225.48 117.04Q233.67 117.04 240.06 114.04Q246.45 111.05 251.14 105.65Q255.84 100.26 259.23 93.27L289.39 103.46Q284.6 116.24 275.21 125.93Q265.82 135.61 253.04 141Q240.26 146.4 224.88 146.4ZM308.96 144V4.2H363.89Q379.06 4.2 390.85 10.29Q402.63 16.38 409.32 27.07Q416.01 37.75 416.01 51.93Q416.01 65.71 409.52 76.6Q403.03 87.48 391.45 93.67Q379.86 99.86 364.88 99.86H341.12V144ZM341.12 70.31H364.09Q372.67 70.31 377.87 65.21Q383.06 60.12 383.06 51.93Q383.06 43.74 377.57 38.65Q372.07 33.56 363.09 33.56H341.12Z';
    const CAPA_BARRAS = ['M446.71 4.00H467.01V144.00H446.71a14.70 14.70 0 0 1 -14.70 -14.70V18.70a14.70 14.70 0 0 1 14.70 -14.70z', 'M470.09 4.00H522.59a17.50 17.50 0 0 1 0 35.00H470.09z', 'M470.09 56.50H522.59a17.50 17.50 0 0 1 0 35.00H470.09z', 'M470.09 109.00H522.59a17.50 17.50 0 0 1 0 35.00H470.09z'];
    const CAPA_TIPOS = {
        sintese: { tema: 'claro', titulo: 'Síntese<br>Individual',
            sub: 'Os pontos principais do seu perfil de atendimento, em leitura rápida.',
            campos: [['Colaborador', 'colaborador'], ['Empresa', 'empresa'], ['Emitido em', 'data']] },
        analise: { tema: 'areia', titulo: 'Análise<br>Individual',
            sub: 'A leitura completa de cada dimensão do método, com exemplos e caminhos para desenvolver o seu atendimento.',
            campos: [['Colaborador', 'colaborador'], ['Empresa', 'empresa'], ['Emitido em', 'data']] },
        coletiva: { tema: 'escuro', titulo: 'Relatório Executivo<span>Visão Coletiva</span>',
            sub: 'O perfil de atendimento da equipe reunido em um só documento, para orientar as decisões da gestão.',
            campos: [['Empresa', 'empresa'], ['Equipe ou área', 'equipe'], ['Emitido em', 'data']] },
    };
    const CAPA_CSS = `
.pdfgen-capa{position:relative;width:210mm;height:297mm;overflow:hidden;font-family:Figtree,Arial,sans-serif;padding:22mm 20mm;box-sizing:border-box;line-height:normal;text-align:left}
.pdfgen-capa *{margin:0;box-sizing:border-box}
.pdfgen-capa .logo{width:52mm;height:auto;display:block}
.pdfgen-capa .big{position:absolute;right:-26mm;bottom:-14mm;height:118mm;width:auto}
.pdfgen-capa .tag{margin-top:62mm;font-size:10.5pt;font-weight:600;letter-spacing:.18em;text-transform:uppercase}
.pdfgen-capa h1{margin-top:6mm;font-size:46pt;line-height:1.02;font-weight:800;letter-spacing:-.01em;color:inherit}
.pdfgen-capa h1 span{display:block;font-weight:400;font-size:28pt;margin-top:3mm;letter-spacing:0}
.pdfgen-capa .sub{margin-top:7mm;font-size:13pt;line-height:1.45;max-width:118mm}
.pdfgen-capa .dados{position:absolute;left:20mm;bottom:52mm;width:92mm;font-size:10.5pt;overflow-wrap:anywhere}
.pdfgen-capa .dados div{padding:2.6mm 0;border-top:.3mm solid var(--ln)}
.pdfgen-capa .dados div:last-child{border-bottom:.3mm solid var(--ln)}
.pdfgen-capa .dados b{display:block;font-size:8pt;font-weight:600;letter-spacing:.14em;text-transform:uppercase;margin-bottom:1mm;color:var(--mut)}
.pdfgen-capa .rod{position:absolute;left:20mm;bottom:20mm;font-size:8.5pt;color:var(--mut);max-width:100mm;line-height:1.5}
.pdfgen-capa .conf{font-weight:600}
.pdfgen-capa.claro{background:#FBF6EE;color:#171A21;--ln:#D9CFBF;--mut:#5A5F6B}.pdfgen-capa.claro .tag{color:#1E40AF}
.pdfgen-capa.areia{background:#EDE3D2;color:#171A21;--ln:#CBBFA9;--mut:#545864}.pdfgen-capa.areia .tag{color:#047857}
.pdfgen-capa.escuro{background:#171A21;color:#FBF6EE;--ln:#3A3F4B;--mut:#B4B8C2}.pdfgen-capa.escuro .tag{color:#E2BE1A}.pdfgen-capa.escuro .sub{color:#D7DAE0}`;
    const escCapa = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const svgUri = svg => 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);

    /* carrega a fonte da capa uma única vez; se faltar, a capa sai em Arial */
    let fonteCapa = null;
    function carregarFonteCapa() {
        if (fonteCapa) return fonteCapa;
        const st = document.createElement('style');
        st.textContent = [400, 600, 800].map(p =>
            `@font-face{font-family:Figtree;font-weight:${p};font-style:normal;src:url(${BASE_MARCA}fontes/figtree-latin-${p}-normal.woff) format("woff")}`).join('') + CAPA_CSS;
        document.head.appendChild(st);
        fonteCapa = (document.fonts && document.fonts.load)
            ? Promise.all([400, 600, 800].map(p => document.fonts.load(`${p} 16px Figtree`).catch(() => null)))
            : Promise.resolve();
        return fonteCapa;
    }

    function capaHtml(capa) {
        const t = CAPA_TIPOS[capa.tipo];
        const escuro = t.tema === 'escuro';
        const cores = escuro ? ['#607FE4', '#D4AF00', '#059669', '#EA4E0E'] : ['#1E40AF', '#B09100', '#059669', '#C2410C'];
        const barras = CAPA_BARRAS.map((d, i) => `<path d="${d}" fill="${cores[i]}"/>`).join('');
        const logo = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 544.1 148.0" width="544" height="148"><path d="${CAPA_LETRAS}" fill="${escuro ? '#FFFFFF' : '#171A21'}"/>${barras}</svg>`;
        const big = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="432 4 108 140" width="432" height="560">${barras}</svg>`;
        const d = new Date(), p = n => String(n).padStart(2, '0');
        const v = { colaborador: capa.colaborador, empresa: capa.empresa, equipe: capa.equipe || 'Toda a equipe',
                    data: capa.data || `${p(d.getDate())}/${p(d.getMonth() + 1)}/${d.getFullYear()}` };
        const instrumento = capa.instrumento || (typeof ACP !== 'undefined' && ACP.INSTRUMENTO) || 'Indicador do Perfil de Atendimento';
        const campos = t.campos.filter(c => String(v[c[1]] || '').trim() !== '')
            .map(c => `<div><b>${c[0]}</b>${escCapa(String(v[c[1]]).trim())}</div>`).join('');
        return `<section class="pdfgen-capa ${t.tema}"><img class="big" src="${svgUri(big)}" alt=""><img class="logo" src="${svgUri(logo)}" alt="ACPE">`
            + `<p class="tag">IPA · ${escCapa(instrumento)}</p><h1>${t.titulo}</h1><p class="sub">${t.sub}</p>`
            + `<div class="dados">${campos}</div>`
            + `<p class="rod"><span class="conf">Documento confidencial.</span> Método ACPE: Atenção, Comunicação, Procedimento e Equilibrado.</p></section>`;
    }

    /* desenha a capa na página atual do PDF, ocupando a folha A4 inteira */
    async function desenharCapa(pdf, capa) {
        if (!capa || !CAPA_TIPOS[capa.tipo]) return false;
        await carregarFonteCapa();
        const area = document.createElement('div');
        area.style.cssText = 'position:absolute;left:-12000px;top:0;width:210mm;height:297mm;margin:0;padding:0;';
        area.innerHTML = capaHtml(capa);
        document.body.appendChild(area);
        try {
            await Promise.all(Array.from(area.querySelectorAll('img')).map(im =>
                im.complete ? null : new Promise(r => { im.onload = im.onerror = r; })));
            const alvo = area.firstElementChild;
            /* o fundo da capa também é pintado na folha e na imagem: nenhuma
               borda fica sem cor por arredondamento de milímetro para pixel */
            const fundo = { claro: '#FBF6EE', areia: '#EDE3D2', escuro: '#171A21' }[CAPA_TIPOS[capa.tipo].tema];
            const canvas = await html2canvas(alvo, { scale: 2, backgroundColor: fundo, logging: false, useCORS: true });
            pdf.setFillColor(fundo);
            pdf.rect(0, 0, MM.w, MM.h, 'F');
            pdf.addImage(canvas.toDataURL('image/png'), 'PNG', 0, 0, MM.w, MM.h, undefined, 'FAST');
            return true;
        } finally {
            area.remove();
        }
    }

    let FORMATO = 'JPEG', QUALIDADE = 0.86; // medido: nítido e ~4,5 MB para 14 páginas
    function fatia(canvas, yA, yB) {
        const corte = document.createElement('canvas');
        corte.width = canvas.width; corte.height = Math.max(1, yB - yA);
        const cx = corte.getContext('2d');
        cx.fillStyle = '#ffffff'; cx.fillRect(0, 0, corte.width, corte.height);
        cx.drawImage(canvas, 0, yA, canvas.width, yB - yA, 0, 0, canvas.width, yB - yA);
        return FORMATO === 'PNG' ? corte.toDataURL('image/png') : corte.toDataURL('image/jpeg', QUALIDADE);
    }

    /* gera e baixa o PDF.
       fonte: elemento (usa o innerHTML) ou string HTML.
       opts: { ajustarPagina: true → painel de 1 página (relatório Resumido);
               rodape: texto à esquerda do rodapé; escala (padrão 2);
               capa: { tipo, colaborador, empresa, equipe } → primeira página do
               arquivo com a capa da marca (só no PDF, nunca na tela) } */
    async function baixar(fonte, nomeArquivo, opts = {}) {
        if (!window.jspdf || !window.html2canvas) {
            throw new Error('Bibliotecas de PDF não carregadas (js/vendor).');
        }
        const painel = !!opts.ajustarPagina;
        if (opts.formato) FORMATO = opts.formato;
        if (opts.qualidade) QUALIDADE = opts.qualidade;
        const largura = painel ? LARGURA_PAINEL : LARGURA_RELATORIO;
        const wrap = document.createElement('div');
        // "report-sheet": aplica as MESMAS regras visuais da página web
        wrap.className = painel ? 'pdfgen-area' : 'pdfgen-area report-sheet';
        wrap.style.cssText = `position:absolute;left:-12000px;top:0;width:${largura}px;max-width:none;` +
            'background:#fff;border:0;box-shadow:none;border-radius:0;padding:0;margin:0;';
        wrap.innerHTML = typeof fonte === 'string' ? fonte : fonte.innerHTML;
        wrap.querySelectorAll('.ia-banner, .no-pdf, .no-print, button').forEach(el => el.remove());
        document.body.appendChild(wrap);
        try {
            if (document.fonts && document.fonts.ready) { try { await document.fonts.ready; } catch (e) {} }
            await svgsParaImagens(wrap);

            const { jsPDF } = window.jspdf;
            const pdf = new jsPDF({ unit: 'mm', format: 'a4', compress: true });
            const larguraMm = MM.w - MM.ml - MM.mr;
            const alturaMm = MM.h - MM.mt - MM.mb;
            const pxPorMm = largura / larguraMm;
            const capacidadePx = Math.floor(alturaMm * pxPorMm);
            const escala = opts.escala || (painel ? 2 : 1.6);

            const blocos = Array.from(wrap.children).filter(b =>
                b.tagName !== 'STYLE' && b.tagName !== 'SCRIPT' && b.offsetHeight > 2);

            /* capa: ocupa a primeira página; o conteúdo começa na segunda.
               Se a capa falhar, o PDF sai sem ela (o relatório não se perde). */
            let temCapa = false;
            try { temCapa = await desenharCapa(pdf, opts.capa); }
            catch (e) { temCapa = false; if (window.console) console.warn('Capa do PDF não gerada:', e); }

            if (painel) {
                /* painel: cada bloco ocupa uma página, encolhido se preciso */
                let primeira = !temCapa;
                for (const bloco of blocos) {
                    const canvas = await html2canvas(bloco, { scale: escala, backgroundColor: '#ffffff', logging: false, useCORS: true });
                    if (!primeira) pdf.addPage();
                    primeira = false;
                    let wMm = larguraMm, x = MM.ml;
                    let hMm = (canvas.height / (canvas.width / bloco.offsetWidth)) / pxPorMm;
                    if (hMm > alturaMm) { const f = alturaMm / hMm; hMm = alturaMm; wMm = larguraMm * f; x = MM.ml + (larguraMm - wMm) / 2; }
                    pdf.addImage(canvas.toDataURL('image/jpeg', 0.94), 'JPEG', x, MM.mt, wMm, hMm);
                }
            } else {
                /* relatório: FLUXO CONTÍNUO. O cursor (yMm) percorre a página; cada
                   bloco é fatiado só entre unidades e continua de onde o anterior parou. */
                let yMm = MM.mt, paginaVazia = true;
                const restantePx = () => Math.max(0, (MM.h - MM.mb - yMm) * pxPorMm);
                const novaPagina = () => { pdf.addPage(); yMm = MM.mt; paginaVazia = true; };
                if (temCapa) novaPagina();

                for (const bloco of blocos) {
                    const estilo = getComputedStyle(bloco);
                    const margemAbaixoMm = Math.min(14, (parseFloat(estilo.marginBottom) || 0) / pxPorMm);
                    const canvas = await html2canvas(bloco, { scale: escala, backgroundColor: '#ffffff', logging: false, useCORS: true });
                    const alturaPx = bloco.getBoundingClientRect().height;
                    const fator = canvas.height / alturaPx;
                    const us = unidades(bloco, capacidadePx);
                    const emitir = (a, b) => {
                        if (b - a < 1.5) return;
                        const yA = Math.max(0, Math.floor(a * fator)), yB = Math.min(canvas.height, Math.ceil(b * fator));
                        if (yB - yA < 2) return;
                        const hMm = (b - a) / pxPorMm;
                        pdf.addImage(fatia(canvas, yA, yB), FORMATO, MM.ml, yMm, larguraMm, hMm, undefined, 'FAST');
                        yMm += hMm; paginaVazia = false;
                    };

                    let seg = 0;   // início (px) do trecho ainda não colocado no PDF
                    let ini = 0;   // primeira unidade ainda não colocada
                    let i = 0, guarda = 0;
                    while (i < us.length && guarda++ < 5000) {
                        // título(s) + a unidade seguinte precisam caber juntos
                        let j = i;
                        while (us[j].titulo && j + 1 < us.length) j++;
                        if (us[j].bottom - seg <= restantePx() + TOLERANCIA_PX) { i = j + 1; continue; }

                        if (opts.debug) console.log('QUEBRA pag', pdf.getNumberOfPages(), 'antes de', us[i].id, 'alt', Math.round(us[j].bottom - us[i].top),
                            'grupoAte', us[j].id, 'precisa', Math.round(us[j].bottom - seg), 'resta', Math.round(restantePx()), 'i', i, 'ini', ini);
                        if (i > ini) {
                            // coloca o que já cabe e continua na página seguinte
                            const corte = (us[i - 1].bottom + us[i].top) / 2;
                            emitir(seg, corte);
                            seg = corte; ini = i;
                            novaPagina();
                        } else if (!paginaVazia) {
                            novaPagina();                         // nada coube aqui: começa em página nova
                        } else {
                            // unidade maior que uma página inteira: corte forçado
                            const lim = seg + restantePx();
                            emitir(seg, lim);
                            seg = lim;
                            while (i < us.length && us[i].bottom <= seg) i++;
                            ini = i;
                            novaPagina();
                        }
                    }
                    const fim = Math.min(alturaPx, seg + restantePx() + TOLERANCIA_PX);
                    emitir(seg, fim);
                    yMm += margemAbaixoMm;                          // respiro entre seções, como na web
                }

                /* rodapé discreto com numeração */
                const total = pdf.getNumberOfPages();
                pdf.setFont('helvetica', 'normal');
                pdf.setFontSize(8);
                pdf.setTextColor(138, 148, 171);
                const antes = temCapa ? 1 : 0;                  // a capa não leva rodapé nem entra na contagem
                for (let p = 1 + antes; p <= total; p++) {
                    pdf.setPage(p);
                    if (opts.rodape) pdf.text(String(opts.rodape), MM.ml, MM.h - 7);
                    pdf.text(`Página ${p - antes} de ${total - antes}`, MM.w - MM.mr, MM.h - 7, { align: 'right' });
                }
            }

            // download com o nome modelo (link com atributo download: confiável
            // em todos os navegadores)
            const blob = pdf.output('blob');
            const urlBlob = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = urlBlob; a.download = nomeArquivo;
            document.body.appendChild(a); a.click(); a.remove();
            setTimeout(() => URL.revokeObjectURL(urlBlob), 5000);
            return true;
        } finally {
            wrap.remove();
        }
    }

    /* com aviso visual (bloqueia duplo clique e dá retorno ao usuário) */
    async function baixarComAviso(fonte, nomeArquivo, opts = {}) {
        const aviso = document.createElement('div');
        aviso.className = 'pdfgen-aviso';
        aviso.innerHTML = '<span class="pdfgen-spin"></span> Gerando o PDF — aguarde…';
        document.body.appendChild(aviso);
        try {
            await baixar(fonte, nomeArquivo, opts);
        } catch (e) {
            if (typeof Msg !== 'undefined') Msg.fire({ icon: 'error', titulo: 'Não foi possível gerar o PDF', html: String(e.message || e).replace(/[<>]/g, '') });
            else alert('Não foi possível gerar o PDF: ' + e.message);
        } finally {
            aviso.remove();
        }
    }

    return { baixar, baixarComAviso, nome, dataBR, limpar };
})();
