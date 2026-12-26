/* ============================================================
   IPA — Fluxo da aplicação (telas, questionário, envio)
   ============================================================ */

const App = {
    state: {
        screen: 'welcome',
        consent: null,                 // ISO timestamp do aceite
        dados: { org: '', nome: '', funcao: '' },
        quadroAtual: 1,
        selecoes: { 1: [], 2: [], 3: [] },  // ids em ordem de escolha
        inicioEm: null
    },

    SCREENS: ['welcome', 'consent', 'cadastro', 'instrucoes', 'survey', 'sending', 'report'],
    PROGRESS: { welcome: 0, consent: 8, cadastro: 16, instrucoes: 24, survey: 30, sending: 92, report: 100 },

    /* ---------- Navegação ---------- */
    goTo(screen) {
        if (this.bloqueado) return;
        this.state.screen = screen;
        document.querySelectorAll('.screen').forEach(s => s.classList.remove('active'));
        document.getElementById('screen-' + screen).classList.add('active');
        this.updateProgress();
        window.scrollTo({ top: 0 });
    },

    updateProgress() {
        let pct = this.PROGRESS[this.state.screen] ?? 0;
        if (this.state.screen === 'survey') {
            const done = (this.state.quadroAtual - 1) * 12 + this.state.selecoes[this.state.quadroAtual].length;
            pct = 30 + (done / 36) * 60;
        }
        document.getElementById('progress-bar').style.width = pct + '%';
    },

    /* ---------- Consentimento ---------- */
    acceptConsent() {
        this.state.consent = new Date().toISOString();
        this.persist();
        this.goTo('cadastro');
    },

    /* ---------- Cadastro ---------- */
    submitCadastro(ev) {
        ev.preventDefault();
        // honeypot: se preenchido, é bot — não avança
        if (document.getElementById('f-site').value.trim() !== '') return;
        this.state.dados = {
            org: document.getElementById('f-org').value.trim(),
            nome: document.getElementById('f-nome').value.trim(),
            funcao: document.getElementById('f-funcao').value.trim()
        };
        this.persist();
        this.goTo('instrucoes');
    },

    /* ---------- Questionário ---------- */
    startSurvey() {
        if (!this.state.inicioEm) this.state.inicioEm = new Date().toISOString();
        this.renderQuadro(this.state.quadroAtual);
        this.goTo('survey');
    },

    quadro() { return ACP.QUADROS[this.state.quadroAtual - 1]; },
    sel() { return this.state.selecoes[this.state.quadroAtual]; },

    renderQuadro(n) {
        this.state.quadroAtual = n;
        const q = this.quadro();
        document.getElementById('survey-step-badge').textContent = `Quadro ${n} de 3`;
        document.getElementById('survey-title').textContent = q.momento;

        const grid = document.getElementById('word-grid');
        grid.innerHTML = '';
        this.embaralhar(q.palavras, n).forEach((p, i) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'word-card';
            b.style.setProperty('--i', i);
            b.dataset.id = p.id;
            b.textContent = p.w;
            b.draggable = true;
            b.onclick = () => this.pickWord(p.id);
            b.addEventListener('dragstart', e => e.dataTransfer.setData('text/plain', p.id));
            grid.appendChild(b);
        });

        this.renderRank();
    },

    /* As palavras de cada quadro aparecem em POSIÇÕES ALEATÓRIAS, sorteadas de
       novo a cada exibição: quem estiver ao lado não consegue associar uma
       posição da tela a uma palavra, e a ordem nunca repete a anterior nem a
       ordem interna do instrumento (agrupada por estilo). */
    embaralhar(palavras, quadro) {
        const sorteio = (max) => crypto.getRandomValues(new Uint32Array(1))[0] % max;
        const original = palavras.map(p => p.id).join('|');
        this.ordemAnterior = this.ordemAnterior || {};
        let lista, chave, tentativas = 0;
        do {
            lista = palavras.slice();
            for (let i = lista.length - 1; i > 0; i--) {
                const j = sorteio(i + 1);
                [lista[i], lista[j]] = [lista[j], lista[i]];
            }
            chave = lista.map(p => p.id).join('|');
        } while ((chave === original || chave === this.ordemAnterior[quadro]) && ++tentativas < 20);
        this.ordemAnterior[quadro] = chave;
        return lista;
    },

    pickWord(id) {
        const s = this.sel();
        if (s.includes(id) || s.length >= 12) return;
        s.push(id);
        this.persist();
        this.renderRank();
    },

    /* insere via drag & drop na posição do peso alvo */
    dropWord(id, weight) {
        const s = this.sel();
        if (s.includes(id)) return;
        const idx = this.weightToIndex(weight);
        if (idx <= s.length) s.splice(idx, 0, id); else s.push(id);
        if (s.length > 12) s.length = 12;
        this.persist();
        this.renderRank();
    },

    weightToIndex(w) { return w === 11 ? 0 : (w === 0 ? 1 : 12 - w); },

    move(weight, dir) {
        const s = this.sel();
        const target = weight + dir;
        if (target > 10 || target < 1 || weight > 10 || weight < 1) return;
        const i = this.weightToIndex(weight), j = this.weightToIndex(target);
        if (s[i] !== undefined && s[j] !== undefined) {
            [s[i], s[j]] = [s[j], s[i]];
            this.persist(); this.renderRank();
        }
    },

    removeAt(weight) {
        const s = this.sel();
        const i = this.weightToIndex(weight);
        if (s[i] !== undefined) { s.splice(i, 1); this.persist(); this.renderRank(); }
    },

    async resetQuadro() {
        if (this.sel().length > 0 &&
            !(await Msg.confirma('Limpar este quadro?', 'As palavras já ordenadas neste quadro serão desmarcadas.', 'Limpar', 'Manter'))) return;
        this.state.selecoes[this.state.quadroAtual] = [];
        this.persist();
        this.renderRank();
    },

    renderRank() {
        const q = this.quadro(), s = this.sel();
        const byId = Object.fromEntries(q.palavras.map(p => [p.id, p]));
        const list = document.getElementById('rank-list');
        list.innerHTML = '';

        const pesos = [11, 10, 9, 8, 7, 6, 5, 4, 3, 2, 1, 0];
        pesos.forEach(w => {
            const idx = this.weightToIndex(w);
            const wordId = s[idx];
            const li = document.createElement('li');
            li.className = 'rank-item' + (w === 11 ? ' slot-max' : w === 0 ? ' slot-min' : '') + (wordId ? '' : ' empty');
            const placeholder = w === 11 ? 'a que MAIS se aproxima' : w === 0 ? 'a que MENOS se aproxima' : '—';
            li.innerHTML = `
                <span class="rank-weight">${w}</span>
                <span class="rank-word">${wordId ? byId[wordId].w : placeholder}</span>
                <span class="rank-ctrl">
                    ${wordId && w >= 1 && w <= 10 ? `
                        <button type="button" title="Subir" onclick="App.move(${w},1)"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><polyline points="18 15 12 9 6 15"/></svg></button>
                        <button type="button" title="Descer" onclick="App.move(${w},-1)"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg></button>` : ''}
                    ${wordId ? `<button type="button" class="rm" title="Remover" onclick="App.removeAt(${w})"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>` : ''}
                </span>`;
            li.addEventListener('dragover', e => { e.preventDefault(); li.classList.add('droptarget'); });
            li.addEventListener('dragleave', () => li.classList.remove('droptarget'));
            li.addEventListener('drop', e => {
                e.preventDefault(); li.classList.remove('droptarget');
                this.dropWord(e.dataTransfer.getData('text/plain'), w);
            });
            list.appendChild(li);
        });

        // estado das palavras usadas
        document.querySelectorAll('.word-card').forEach(c => c.classList.toggle('used', s.includes(c.dataset.id)));

        // contador + guia
        document.getElementById('survey-counter').textContent = `${s.length} / 12`;
        const guide = document.getElementById('survey-guide');
        if (s.length === 0) guide.innerHTML = 'Leia todas as palavras. Depois, escolha a que <strong>MAIS</strong> se aproxima da sua prática.';
        else if (s.length === 1) guide.innerHTML = 'Agora escolha a palavra que <strong>MENOS</strong> se aproxima da sua prática.';
        else if (s.length < 12) guide.innerHTML = 'Ordene as demais em <strong>escala decrescente</strong> — cada clique preenche a próxima posição. Use as setas ou arraste para ajustar.';
        else guide.innerHTML = 'Quadro completo. Revise a escala e <strong>confirme</strong>.';

        const btn = document.getElementById('btn-quadro-next');
        btn.disabled = s.length !== 12;
        btn.textContent = this.state.quadroAtual < 3 ? 'Confirmar quadro' : 'Concluir e gerar relatório';
        this.updateProgress();
    },

    confirmQuadro() {
        if (this.sel().length !== 12) return;
        if (this.state.quadroAtual < 3) {
            this.renderQuadro(this.state.quadroAtual + 1);
            window.scrollTo({ top: 0 });
        } else {
            this.finish();
        }
    },

    /* ---------- Conclusão: cálculo, relatório, IA e envio ---------- */
    async finish() {
        this.goTo('sending');
        let r;
        try {
            r = Engine.calcular(this.state.selecoes);
        } catch (e) {
            Msg.erro('Respostas incompletas', 'Há um problema nas respostas: ' + e.message);
            this.goTo('survey');
            return;
        }

        document.getElementById('report').innerHTML = this.telaProgresso('Registrando as suas respostas…');
        this.goTo('report');
        localStorage.removeItem(IPA_CONFIG.STORAGE_KEY);
        this.sync(r);
    },

    async sync(r) {
        const ind = document.getElementById('sync-indicator');
        const id = 'ipa-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 8);
        const payload = Engine.montarPayload(this.state.dados, this.state.selecoes, r, this.state.consent, id);
        if (this.empresaCodigo) payload.empresa = this.empresaCodigo;
        if (this.funcionarioCodigo) payload.funcionario = this.funcionarioCodigo;

        ind.className = 'sync-indicator pending';
        ind.textContent = 'Registrando respostas…';

        const out = await this.send(payload);
        if (out && out.code === 'preenchimento_recente') {
            ind.className = 'sync-indicator err';
            ind.textContent = 'Preenchimento não registrado — ainda dentro do tempo de espera.';
            document.getElementById('report').innerHTML = `<div class="card card-narrow center" style="margin:40px auto">
                <div style="font-size:46px">🗓️</div><h2>Preenchimento recente</h2>
                <p class="muted">${(out.dica || '').replace(/[<>]/g, '')}</p></div>`;
            Msg.fire({ icon: 'warning', titulo: 'Preenchimento recente',
                html: (out.dica || 'Um novo preenchimento ainda não está liberado para o seu cadastro.').replace(/[<>]/g, ''),
                confirmText: 'Entendi' });
            return;
        }
        if (!out || (out.ok !== true && out.code !== 'duplicate_ignored')) {
            // Sem confirmação do servidor: o resultado é mostrado mesmo assim (o
            // cálculo é feito aqui) e o envio fica na fila, reenviado sozinho.
            this.enqueue(payload);
            const motivo = this.explicarFalha(out);
            ind.className = 'sync-indicator err';
            ind.textContent = motivo + ' Suas respostas ficaram salvas neste navegador e serão reenviadas automaticamente.';
            this.ultimoId = id;
            this.ultimoR = r;
            this.entrega = 'gestor';
            this.iaTextos = null;
            this.montarCompleto();
            this.mostrarRelatorioParcial(r);
            Msg.fire({ icon: 'warning', titulo: 'Envio pendente',
                html: motivo + '<br><br><strong>Suas respostas não se perderam:</strong> ficaram salvas neste navegador e serão reenviadas automaticamente. O seu relatório resumido já está na tela.',
                confirmText: '📄 Resumido (PDF)', cancelText: 'Ver no site' })
                .then(e => { if (e === 'confirm') this.baixarResumido(); });
            return;
        }
        // Tudo NA HORA: o resumido aparece na tela e o relatório completo
        // (mesmo modelo da produção + anexo dos 4 estilos) já é montado e
        // arquivado. A IA acrescenta a análise personalizada em segundo plano.
        this.ultimoId = id;
        this.ultimoR = r;
        this.entrega = (out && (out.entrega === 'auto' || out.entrega === 'auto_ia')) ? out.entrega : 'gestor';
        this.iaTextos = null;
        /* análise por seções (servidor com IA_POR_SECOES): cada seção chega e
           aparece sozinha; o relatório é arquivado uma vez, com marcadores */
        this.iaSecoes = !!(out && out.ia_secoes);
        this.secoes = {};
        this.montarCompleto();
        this.mostrarRelatorioParcial(r);
        this.arquivarCompleto(id, true); // notificar=1: e-mail automático, se o gestor configurou
        this.dialogoFinal(r, false);
        if (this.iaSecoes) this.gerarSecoes(id);
        else this.gerarIA(id, r);
    },

    /* COMPLETO = modelo do relatório individual da produção + anexo dos 4
       estilos. Quando a IA responde, os blocos de análise personalizada
       entram no mesmo modelo. */
    montarCompleto() {
        if (this.iaSecoes) return this.montarCompletoSecoes();
        const ia = this.iaTextos || {};
        const junta = (...t) => t.filter(Boolean).join('\n\n');
        const mapa = {
            interpretacao: junta(ia.f4_predominante, ia.f4_secundario),
            momentos: junta(ia.f5_momentos, ia.f5_grafico),
            talentos: ia.f6_talentos || '',
            desenvolvimento: ia.f6_desenvolver || '',
            recomendacoes: ia.f7_recomendacoes || '',
            conclusao: ia.conclusao || ''
        };
        this.completoHtml = Engine.renderRelatorio(this.state.dados, this.ultimoR, mapa) + Engine.anexoEstilos();
        if (this.vista === 'completo') {
            const area = document.getElementById('rel-area');
            if (area) area.innerHTML = this.completoHtml;
        }
    },

    /* análise por seções: três montagens do mesmo relatório —
       completoHtml    com os textos já prontos (é o que vai para o PDF);
       completoTela    com um espaço por seção e a situação de cada uma;
       completoArquivo com marcadores (o servidor preenche na entrega). */
    montarCompletoSecoes() {
        const prontos = {}, estados = {};
        Engine.IA_SECOES.forEach(([k]) => {
            const s = (this.secoes || {})[k] || {};
            estados[k] = s.estado || 'pendente';
            if (s.estado === 'pronta') prontos[k] = k === 'plano' ? s.acoes : s.texto;
        });
        const anexo = Engine.anexoEstilos();
        this.completoHtml = Engine.renderRelatorio(this.state.dados, this.ultimoR, prontos) + anexo;
        this.completoTela = Engine.renderRelatorio(this.state.dados, this.ultimoR, prontos, { modo: 'tela', estados }) + anexo;
        this.completoArquivo = Engine.renderRelatorio(this.state.dados, this.ultimoR, {}, { modo: 'marcadores' }) + anexo;
        if (this.vista === 'completo') {
            const area = document.getElementById('rel-area');
            if (area) area.innerHTML = this.completoTela;
        }
    },

    /* arquiva o completo no servidor (o link do gestor/e-mail sempre serve a
       versão mais recente). notificar=true: o servidor dispara o e-mail
       automático ao funcionário, se o gestor tiver configurado assim. */
    async arquivarCompleto(id, notificar) {
        const ind = document.getElementById('sync-indicator');
        const standalone = await Engine.relatorioStandalone((this.iaSecoes && this.completoArquivo) || this.completoHtml, this.state.dados);
        const arch = { schema: IPA_CONFIG.SCHEMA_VERSION, action: 'relatorio', id,
                       nome: this.state.dados.nome, relatorio: standalone,
                       notificar: notificar ? 1 : 0, website: '' };
        const out2 = await this.send(arch);
        if (out2 && out2.ok === true) {
            ind.className = 'sync-indicator ok';
            ind.textContent = out2.email_auto === 'enviado'
                ? '✓ Relatório arquivado · completo enviado por e-mail'
                : '✓ Relatório pronto e arquivado';
        } else {
            this.enqueue(arch);
            ind.className = 'sync-indicator ok';
            ind.textContent = '✓ Relatório pronto (o arquivamento será reenviado automaticamente)';
        }
        return out2;
    },

    /* renderiza o RELATÓRIO RESUMIDO (1 página) na hora + banner de progresso
       do relatório completo, que a IA escreve em segundo plano */
    mostrarRelatorioParcial(r) {
        const rep = document.getElementById('report');
        rep.innerHTML = `<div id="ia-banner" class="ia-banner">${this.bannerEscrevendo()}</div>` +
            `<div id="rel-area">${Engine.renderResumo(this.state.dados, r, { entrega: this.entrega })}</div>`;
        this.vista = 'resumo';
        window.scrollTo({ top: 0 });
    },

    /* o funcionário só acessa o COMPLETO na tela quando o gestor configurou a
       entrega automática; em "somente quando eu enviar" ele vê apenas o
       resumido (o completo é montado e arquivado em silêncio para o gestor) */
    podeCompleto() { return this.entrega === 'auto' || this.entrega === 'auto_ia'; },

    bannerEscrevendo() {
        if (!this.podeCompleto()) {
            return `<div class="ia-banner-in">
                <div class="ia-banner-txt" id="ia-banner-status">
                    <strong>✅ Seu relatório resumido está pronto!</strong>
                    <span class="muted">O relatório completo será enviado pelo gestor, por e-mail, no momento definido por ele.</span>
                </div>
                <button class="btn btn-primary btn-sm" onclick="App.baixarResumido()">📄 Resumido (PDF)</button>
            </div>`;
        }
        return `<div class="ia-banner-in">
            <div class="ia-banner-txt" id="ia-banner-status" role="status">
                <strong>✅ Relatório pronto! O resumido está abaixo e o completo será enviado para o seu e-mail.</strong>
                <span class="muted">Você também pode baixar o completo aqui. A IA está acrescentando a análise personalizada — ela entra sozinha, sem você precisar fazer nada.</span>
            </div>
            <button class="btn btn-ghost btn-sm" onclick="App.baixarResumido()">📄 Resumido (PDF)</button>
            <button class="btn btn-primary btn-sm" onclick="App.baixarCompleto()">📄 Completo (PDF)</button>
            <button class="btn btn-ghost btn-sm" id="btn-vista" onclick="App.alternarVista()">Ver completo</button>
        </div>`;
    },

    bannerStatus(html) {
        if (!this.podeCompleto()) return; // sem menção ao completo/IA na tela do funcionário
        const el = document.getElementById('ia-banner-status');
        if (el) el.innerHTML = html;
    },

    bannerSet(html) {
        let b = document.getElementById('ia-banner');
        if (!b) {
            if (this.ultimoR) { this.mostrarRelatorioParcial(this.ultimoR); b = document.getElementById('ia-banner'); }
            else return;
        }
        b.innerHTML = html;
    },

    telaProgresso(msg) {
        return `<div class="card card-narrow center" style="margin:40px auto">
            <div class="spinner" aria-hidden="true"></div>
            <h2>Escrevendo o seu relatório…</h2>
            <p class="muted" id="ia-status">${msg}</p>
            <p style="font-size:26px;font-weight:800;font-variant-numeric:tabular-nums;margin:8px 0" id="ia-cronometro">00:00</p>
            <p class="muted" id="ia-etapa" style="min-height:20px">Preparando…</p>
            <p class="muted" style="font-size:12.5px">A IA está redigindo um relatório <strong>único e personalizado</strong> para você,
            com base na metodologia ACP. O processo costuma levar de 1 a 3 minutos —
            <strong>não feche esta página</strong>: suas respostas já estão salvas e o relatório chega sozinho.</p></div>`;
    },

    /* cronômetro + etapas rotativas enquanto a IA escreve */
    iniciarCronometro() {
        this.pararCronometro();
        const t0 = Date.now();
        const etapas = [
            '📖 A IA está lendo a metodologia ACP e as suas pontuações…',
            '🧭 Interpretando o seu estilo predominante…',
            '⏱️ Analisando os três momentos do atendimento…',
            '💪 Descrevendo os seus talentos comportamentais…',
            '🌱 Elaborando os focos de desenvolvimento…',
            '📝 Escrevendo as recomendações e o plano de ação…',
            '🔎 Revisando o texto final do relatório…'
        ];
        this.cronometroIA = setInterval(() => {
            const s = Math.floor((Date.now() - t0) / 1000);
            const mm = String(Math.floor(s / 60)).padStart(2, '0');
            const ss = String(s % 60).padStart(2, '0');
            const elC = document.getElementById('ia-cronometro');
            if (elC) elC.textContent = mm + ':' + ss;
            const elE = document.getElementById('ia-etapa');
            if (elE) elE.textContent = etapas[Math.min(Math.floor(s / 18), etapas.length - 1)];
        }, 1000);
    },
    pararCronometro() {
        if (this.cronometroIA) { clearInterval(this.cronometroIA); this.cronometroIA = null; }
    },

    telaErro(titulo, texto) {
        return `<div class="card card-narrow center" style="margin:40px auto">
            <div style="font-size:46px">⚠️</div>
            <h2>${titulo}</h2>
            <p class="muted">${texto}</p>
            <button class="btn btn-primary" onclick="App.tentarIA()">Tentar novamente</button></div>`;
    },

    /* enriquecimento pela IA (análise personalizada no modelo da produção).
       O relatório completo já existe — aqui só acrescentamos os blocos. */
    async gerarIA(id, r) {
        this.ultimoId = id;
        this.ultimoR = r;
        const out = await this.send({ schema: IPA_CONFIG.SCHEMA_VERSION, action: 'ia', id, website: '' });
        if (!out || out.ok !== true || !out.ia) {
            const reTentavel = !out || out.code === 'ia_ocupada' || out.code === 'ia_sem_conexao';
            if (reTentavel && (this.autoTentativas = (this.autoTentativas || 0) + 1) <= 6) {
                const segundos = (!out || out.code === 'ia_sem_conexao') ? 15 : 20 + 10 * this.autoTentativas;
                this.bannerStatus(`<strong>✅ Relatório pronto! O resumido está abaixo e o completo já pode ser baixado.</strong>
                    <span class="muted">A análise personalizada da IA será acrescentada em instantes (nova tentativa em <strong id="ia-contagem">${segundos}</strong> s)…</span>`);
                let restante = segundos;
                this.contagemIA = setInterval(() => {
                    restante--;
                    const el = document.getElementById('ia-contagem');
                    if (el) el.textContent = restante;
                    if (restante <= 0) { clearInterval(this.contagemIA); this.tentarIA(); }
                }, 1000);
                return;
            }
            this.bannerStatus(`<strong>✅ Relatório completo disponível.</strong>
                <span class="muted">A análise personalizada da IA não pôde ser incluída agora — o relatório já está completo mesmo assim, e o gestor poderá reenviá-lo depois.</span>`);
            return;
        }
        this.autoTentativas = 0;
        this.iaTextos = out.ia;
        this.montarCompleto();
        this.arquivarCompleto(id, false); // re-arquiva a versão enriquecida (sem novo e-mail)
        this.bannerStatus(`<strong>✦ Análise personalizada da IA incluída no relatório completo!</strong>
            <span class="muted">Baixe o PDF novamente ou toque em "Ver completo" para ler a análise.</span>`);
    },

    /* ---------- Análise por seções ----------
       O servidor guarda cada seção. A tela consulta a situação, pede as que
       faltam (duas por vez) e mostra cada uma ao chegar. Fechar a página não
       perde nada: o pedido em andamento termina e o restante é concluído
       pelo servidor. */
    async gerarSecoes(id) {
        this.ultimoId = id;
        if (this.geracaoAtiva) { this.repetirRodada = true; return; }   // já há uma rodada: ela é refeita ao terminar
        this.geracaoAtiva = true;
        this.repetirRodada = false;
        try {
            let est = await this.send({ schema: IPA_CONFIG.SCHEMA_VERSION, action: 'ia_estado', id, website: '' }, 30000);
            if (est && est.code === 'ia_secoes_desligado') {     // servidor voltou ao pedido único
                this.iaSecoes = false;
                this.montarCompleto();
                this.geracaoAtiva = false;
                return this.gerarIA(id, this.ultimoR);
            }
            if (!est || est.ok !== true) {
                this.statusSecoes(true);
                return;
            }
            this.aplicarEstado(est.secoes);
            const fila = Engine.IA_SECOES.map(s => s[0])
                .filter(k => ['pendente', 'falhou'].includes((this.secoes[k] || {}).estado));
            /* o plano fica no fim do relatório: é pedido por último */
            fila.sort((a, b) => (a === 'plano') - (b === 'plano'));
            const tentativas = {};
            const proxima = async () => {
                while (fila.length) {
                    const k = fila.shift();
                    this.marcarSecao(k, { estado: 'gerando' });
                    const o = await this.send({ schema: IPA_CONFIG.SCHEMA_VERSION, action: 'ia_secao', id, secao: k, website: '' }, 120000);
                    if (o && o.ok === true && o.estado === 'pronta') { this.marcarSecao(k, o); continue; }
                    const code = (o && o.code) || 'sem_conexao';
                    if (code === 'ia_em_andamento') { this.marcarSecao(k, { estado: 'gerando' }); continue; }   // outra aba ou o servidor já está escrevendo
                    if (code === 'ia_esgotada' || code === 'ia_teto' || code === 'matriz_anterior') { this.marcarSecao(k, { estado: 'indisponivel' }); continue; }
                    tentativas[k] = (tentativas[k] || 0) + 1;
                    if (tentativas[k] <= 2) {
                        this.marcarSecao(k, { estado: 'pendente' });
                        await new Promise(r => setTimeout(r, 4000 * tentativas[k]));
                        fila.push(k);
                    } else {
                        this.marcarSecao(k, { estado: 'falhou' });
                    }
                }
            };
            await Promise.all([proxima(), proxima()]);
            /* seções que outro pedido estava escrevendo: acompanha até terminarem */
            for (let i = 0; i < 12 && Object.values(this.secoes).some(s => s.estado === 'gerando'); i++) {
                await new Promise(r => setTimeout(r, 8000));
                est = await this.send({ schema: IPA_CONFIG.SCHEMA_VERSION, action: 'ia_estado', id, website: '' }, 30000);
                if (est && est.ok === true) this.aplicarEstado(est.secoes);
            }
            this.statusSecoes(false);
        } finally {
            this.geracaoAtiva = false;
            if (this.repetirRodada) { this.repetirRodada = false; this.gerarSecoes(id); }
        }
    },

    /* situação vinda do servidor: 'esgotada' vira 'indisponivel' na tela */
    aplicarEstado(lista) {
        (lista || []).forEach(s => {
            const atual = this.secoes[s.secao] || {};
            if (atual.estado === 'pronta') return;
            const estado = s.estado === 'esgotada' ? 'indisponivel' : s.estado;
            this.secoes[s.secao] = { estado, texto: s.texto, acoes: s.acoes };
        });
        this.montarCompleto();
        this.statusSecoes(false);
    },

    /* atualiza uma seção: guarda, troca só o espaço dela na tela e o PDF */
    marcarSecao(k, o) {
        this.secoes[k] = { estado: o.estado, texto: o.texto, acoes: o.acoes };
        const vista = this.vista; this.vista = null;      // remonta as três versões sem redesenhar a tela inteira
        this.montarCompleto();
        this.vista = vista;
        const slot = document.querySelector('#rel-area .rp-ia-slot[data-ia="' + k + '"]');
        if (slot) {
            const s = this.secoes[k];
            slot.innerHTML = (s.estado === 'pronta' && Engine.iaConteudo(k, k === 'plano' ? s.acoes : s.texto))
                || Engine.iaPendente(k, s.estado);
        }
        this.statusSecoes(false);
    },

    tentarSecao(k) {
        if (!this.ultimoId || !this.secoes[k]) return;
        this.secoes[k].estado = 'pendente';
        this.marcarSecao(k, { estado: 'pendente' });
        this.gerarSecoes(this.ultimoId);
    },

    /* linha de andamento da análise (só aparece para quem vê o completo) */
    statusSecoes(semResposta) {
        const total = Engine.IA_SECOES.length;
        const lista = Object.values(this.secoes || {});
        const prontas = lista.filter(s => s.estado === 'pronta').length;
        const andando = lista.some(s => s.estado === 'gerando' || s.estado === 'pendente');
        if (semResposta) {
            this.bannerStatus(`<strong>✅ Relatório pronto! O resumido está abaixo e o completo já pode ser baixado.</strong>
                <span class="muted">Não foi possível consultar a análise personalizada agora. Ela continua sendo preparada e chega com o relatório completo.
                <button type="button" class="btn btn-ghost btn-sm" onclick="App.tentarIA()">Tentar agora</button></span>`);
            return;
        }
        if (prontas === total) {
            this.bannerStatus(`<strong>✦ Análise personalizada concluída.</strong>
                <span class="muted">Toque em "Ver completo" para ler, ou baixe o PDF completo.</span>`);
            return;
        }
        if (andando) {
            this.bannerStatus(`<strong>Escrevendo a análise personalizada · ${prontas} de ${total}</strong>
                <span class="ia-prog" aria-hidden="true"><span style="width:${Math.round(prontas / total * 100)}%"></span></span>
                <span class="muted">Você já pode ler o que está pronto em "Ver completo". Se fechar esta página, a análise continua e chega com o relatório completo.</span>`);
            return;
        }
        this.bannerStatus(`<strong>✅ Relatório completo disponível · ${prontas} de ${total} partes da análise personalizada.</strong>
            <span class="muted">Uma parte da análise não pôde ser escrita agora. O relatório já está completo mesmo assim, e o gestor poderá gerar essa parte depois.
            <button type="button" class="btn btn-ghost btn-sm" onclick="App.tentarIA()">Tentar agora</button></span>`);
    },

    /* ---------- PDF direto (nome modelo) e alternância resumo/completo ---------- */
    nomePDF(tipo) {
        return PdfGen.nome([this.state.dados.org, this.state.dados.nome, PdfGen.dataBR(), tipo]);
    },
    baixarResumido() {
        if (!this.ultimoR) return;
        PdfGen.baixarComAviso(Engine.renderResumo(this.state.dados, this.ultimoR, { entrega: this.entrega }),
            this.nomePDF('Resumido'), { ajustarPagina: true,
              capa: { tipo: 'sintese', colaborador: this.state.dados.nome, empresa: this.state.dados.org } });
    },
    baixarCompleto() {
        if (!this.completoHtml || !this.podeCompleto()) return;
        PdfGen.baixarComAviso(this.completoHtml, this.nomePDF('Completo'),
            { rodape: 'Relatório IPA - ' + this.state.dados.nome,
              capa: { tipo: 'analise', colaborador: this.state.dados.nome, empresa: this.state.dados.org } });
    },
    baixarPDFAtual() {
        if (!this.ultimoR) return window.print();
        if (this.vista === 'completo' && this.completoHtml && this.podeCompleto()) this.baixarCompleto();
        else this.baixarResumido();
    },
    alternarVista() {
        const area = document.getElementById('rel-area');
        if (!area || !this.ultimoR || !this.podeCompleto()) return;
        if (this.vista !== 'completo' && this.completoHtml) {
            area.innerHTML = (this.iaSecoes && this.completoTela) || this.completoHtml;
            this.vista = 'completo';
        } else {
            area.innerHTML = Engine.renderResumo(this.state.dados, this.ultimoR, { entrega: this.entrega });
            this.vista = 'resumo';
        }
        const b = document.getElementById('btn-vista');
        if (b) b.textContent = this.vista === 'completo' ? 'Ver resumido' : 'Ver completo';
        window.scrollTo({ top: 0 });
    },

    tentarIA() {
        if (this.iaSecoes) { if (this.ultimoId) this.gerarSecoes(this.ultimoId); return; }
        if (this.contagemIA) { clearInterval(this.contagemIA); this.contagemIA = null; }
        if (!this.ultimoId || !this.ultimoR) { location.reload(); return; }
        this.bannerStatus(`<strong>✅ Relatório pronto!</strong>
            <span class="muted">Consultando a IA para a análise personalizada…</span>`);
        this.gerarIA(this.ultimoId, this.ultimoR);
    },

    /* Impressão segura do relatório: espera o modal fechar por completo e
       remove qualquer resíduo do SweetAlert no <body> (classes/estilos que
       travam a altura da página e fazem o navegador imprimir SÓ a capa). */
    imprimirRelatorio() {
        const limpar = () => {
            document.querySelectorAll('.swal2-container, .msgv-overlay').forEach(el => el.remove());
            document.body.classList.remove('swal2-shown', 'swal2-height-auto', 'swal2-no-backdrop', 'swal2-toast-shown');
            ['overflow', 'overflow-y', 'padding-right', 'height'].forEach(p => {
                document.body.style.removeProperty(p);
                document.documentElement.style.removeProperty(p);
            });
        };
        setTimeout(() => {
            limpar();
            requestAnimationFrame(() => setTimeout(() => window.print(), 60));
        }, 350);
    },

    /* janela de conclusão: o que é oferecido segue a orientação do gestor */
    async dialogoFinal(r, comIA) {
        const pred = r.ranking[0];
        const base = `Suas respostas foram registradas com sucesso.<br>
                   Seu estilo predominante é
                   <strong style="color:${pred.cor}">${pred.nome}</strong>
                   (${pred.pontos} pontos · ${pred.pct.toFixed(1)}%).`;
        if (!this.podeCompleto()) {
            const e = await Msg.fire({
                icon: 'success',
                titulo: 'Diagnóstico concluído!',
                html: base + '<br>O seu relatório resumido já está na tela. O relatório completo será enviado pelo gestor, por e-mail, no momento definido por ele.',
                confirmText: '📄 Resumido (PDF)',
                cancelText: 'Ver no site'
            });
            if (e === 'confirm') this.baixarResumido();
            return;
        }
        const escolha = await Msg.fire({
            icon: 'success',
            titulo: 'Diagnóstico concluído!',
            html: base + '<br>O relatório completo será enviado para o seu e-mail e também já pode ser baixado aqui.',
            confirmText: '📄 Resumido (PDF)',
            denyText: '📄 Completo (PDF)',
            cancelText: 'Ver no site'
        });
        if (escolha === 'confirm') this.baixarResumido();
        else if (escolha === 'deny') this.baixarCompleto();
    },

    /* limiteMs (opcional): desiste do pedido depois desse tempo e devolve
       'tempo_esgotado' — usado nas seções da IA, que são pedidos curtos */
    async send(payload, limiteMs) {
        if (!IPA_CONFIG.ENDPOINT || IPA_CONFIG.ENDPOINT.startsWith('COLE_AQUI')) return { ok: false, code: 'endpoint_nao_configurado' };
        const ctl = (limiteMs && typeof AbortController !== 'undefined') ? new AbortController() : null;
        const relogio = ctl ? setTimeout(() => ctl.abort(), limiteMs) : null;
        try {
            // Content-Type text/plain = requisição simples (sem preflight),
            // aceita pela API na mesma origem sem cabeçalhos extras.
            const res = await fetch(IPA_CONFIG.ENDPOINT, {
                method: 'POST',
                headers: { 'Content-Type': 'text/plain;charset=utf-8' },
                body: JSON.stringify(payload),
                signal: ctl ? ctl.signal : undefined
            });
            const texto = await res.text();
            try { return JSON.parse(texto); }
            catch (e) { return { ok: false, code: 'resposta_nao_json_http_' + res.status }; }
        } catch (e) {
            return { ok: false, code: (ctl && ctl.signal.aborted) ? 'tempo_esgotado' : 'sem_conexao' };
        } finally {
            if (relogio) clearTimeout(relogio);
        }
    },

    /* traduz o código de falha em orientação prática */
    explicarFalha(out) {
        const code = out ? out.code : 'sem_conexao';
        if (code === 'sem_conexao') return 'Sem conexão com o servidor.';
        if (code === 'endpoint_nao_configurado') return 'A URL da API não foi configurada (js/config.js).';
        if (code === 'config_ausente') return 'O arquivo api/config.php não existe no servidor — renomeie o config.example.php para config.php e preencha os dados do banco.';
        if (code === 'db_error') return 'A API não conseguiu acessar o banco de dados — confira usuário, senha e nome do banco no api/config.php (e importe o schema.sql no phpMyAdmin).';
        if (code === 'erro_fatal_php') return 'Erro interno na API (PHP): ' + (out.detalhe || '') + ' — verifique se a versão do PHP é 7.4 ou superior (cPanel → MultiPHP Manager).';
        if (String(code).includes('http_404')) return 'A API não foi encontrada (HTTP 404) — confira se a pasta api/ com o api.php foi enviada ao servidor.';
        if (String(code).startsWith('resposta_nao_json')) return 'A API retornou um erro interno do servidor (' + code + '). Abra api/api.php?action=status no navegador para ver o diagnóstico — as causas comuns são api/config.php ausente ou versão do PHP inferior a 7.4 (cPanel → MultiPHP Manager).';
        return 'O servidor recusou o envio (código: ' + code + ').';
    },

    /* fila de reenvio */
    enqueue(payload) {
        const q = JSON.parse(localStorage.getItem(IPA_CONFIG.QUEUE_KEY) || '[]');
        q.push(payload);
        localStorage.setItem(IPA_CONFIG.QUEUE_KEY, JSON.stringify(q));
    },

    async flushQueue() {
        const q = JSON.parse(localStorage.getItem(IPA_CONFIG.QUEUE_KEY) || '[]');
        if (!q.length) return;
        const rest = [];
        for (const p of q) {
            const out = await this.send(p);
            if (!out || out.ok !== true) rest.push(p);
        }
        localStorage.setItem(IPA_CONFIG.QUEUE_KEY, JSON.stringify(rest));
    },

    /* ---------- Persistência local (retomada) ---------- */
    persist() {
        try {
            localStorage.setItem(IPA_CONFIG.STORAGE_KEY, JSON.stringify(this.state));
            const el = document.getElementById('save-status');
            el.hidden = false;
            clearTimeout(this._saveT);
            this._saveT = setTimeout(() => { el.hidden = true; }, 1500);
        } catch (e) { /* armazenamento indisponível */ }
    },

    async restore() {
        try {
            const raw = localStorage.getItem(IPA_CONFIG.STORAGE_KEY);
            if (!raw) return false;
            const saved = JSON.parse(raw);
            if (!saved || !saved.consent) return false;
            const respostas = Object.values(saved.selecoes || {}).reduce((a, b) => a + b.length, 0);
            if (respostas === 0 && !saved.dados.nome) return false;
            if (!(await Msg.confirma('Continuar de onde parou?',
                    'Encontramos um diagnóstico em andamento neste navegador.', 'Continuar', 'Começar de novo'))) {
                localStorage.removeItem(IPA_CONFIG.STORAGE_KEY);
                return false;
            }
            this.state = saved;
            if (saved.dados.nome) {
                document.getElementById('f-org').value = saved.dados.org;
                document.getElementById('f-nome').value = saved.dados.nome;
                document.getElementById('f-funcao').value = saved.dados.funcao;
            }
            this.conferirMatriz();
            if (respostas > 0 || saved.screen === 'survey') { this.startSurvey(); }
            else this.goTo(saved.screen === 'welcome' ? 'consent' : saved.screen);
            return true;
        } catch (e) { return false; }
    },

    async restart() {
        if (!(await Msg.confirma('Iniciar um novo diagnóstico?',
                'O relatório atual deixará de ser exibido nesta tela (ele continua arquivado no sistema).', 'Novo diagnóstico', 'Voltar'))) return;
        localStorage.removeItem(IPA_CONFIG.STORAGE_KEY);
        location.reload();
    },

    /* ACESSO AO IPA — duas chaves convivem:
       • ?f=CODIGO  link PESSOAL do funcionário cadastrado pela empresa: a
         identificação vem pronta e travada, e a empresa é a do cadastro;
       • ?e=CODIGO  link ABERTO da empresa: a pessoa informa nome e função.
       Sem nenhuma chave válida o sistema fica bloqueado. */
    async carregarAcesso() {
        const q = new URLSearchParams(location.search);
        const codF = (q.get('f') || '').trim();
        if (codF && codF.length >= 16) return this.carregarFuncionario(codF);
        return this.carregarEmpresa();
    },

    async carregarFuncionario(cod) {
        try {
            const r = await fetch(IPA_CONFIG.ENDPOINT + '?action=funcionario&c=' + encodeURIComponent(cod));
            const j = await r.json();
            if (!j || j.ok !== true) { this.avisoSemEmpresa(true, true); return; }
            this.funcionarioCodigo = cod;
            this.aplicarMatriz(j.matriz);
            this.aplicarTextos(j.textos);
            const campos = { 'f-nome': j.nome, 'f-funcao': j.funcao, 'f-org': j.organizacao };
            Object.keys(campos).forEach(idc => {
                const el = document.getElementById(idc);
                el.value = campos[idc];
                el.readOnly = true;
                el.setAttribute('aria-readonly', 'true');
                el.style.background = 'var(--surface)';
            });
            const f = document.getElementById('f-org');
            const dica = document.createElement('p');
            dica.className = 'muted';
            dica.style.cssText = 'font-size:12.5px;margin:-6px 0 10px';
            dica.textContent = '👤 Identificação preenchida pelo cadastro da sua empresa — basta avançar.';
            f.parentElement.appendChild(dica);
        } catch (e) { this.avisoSemEmpresa(true, true); /* sem confirmação do servidor, o acesso não é liberado */ }
    },

    /* Link da empresa (?e=CODIGO): busca o nome pelo código opaco, preenche e
       TRAVA o campo Organização — o funcionário só digita nome e função.
       Sem código (ou com código inválido), emite o aviso orientando a usar o
       link da empresa ou procurar o administrador do sistema. */
    async carregarEmpresa() {
        const cod = (new URLSearchParams(location.search).get('e') || '').trim();
        if (!cod || cod.length < 16) { this.avisoSemEmpresa(false); return; }
        try {
            const r = await fetch(IPA_CONFIG.ENDPOINT + '?action=empresa&c=' + encodeURIComponent(cod));
            const j = await r.json();
            if (!j || j.ok !== true || !j.nome) { this.avisoSemEmpresa(true); return; }
            this.empresaCodigo = cod;
            this.aplicarMatriz(j.matriz);
            this.aplicarTextos(j.textos);
            const f = document.getElementById('f-org');
            f.value = j.nome;
            f.readOnly = true;
            f.setAttribute('aria-readonly', 'true');
            f.style.background = 'var(--surface)';
            f.title = 'Organização definida pelo link da sua empresa';
            const dica = document.createElement('p');
            dica.className = 'muted';
            dica.style.cssText = 'font-size:12.5px;margin:-6px 0 10px';
            dica.textContent = '🏢 Diagnóstico vinculado à sua empresa — preencha apenas o seu nome e a sua função.';
            f.parentElement.appendChild(dica);
        } catch (e) { this.avisoSemEmpresa(true); /* sem confirmação do servidor, o acesso não é liberado */ }
    },

    /* Textos fixos alterados pela Administração (nome do instrumento, estilos,
       classificações e momentos): chegam com a confirmação do acesso. */
    aplicarTextos(t) {
        ACP.aplicarTextos(t);
        document.querySelectorAll('[data-instrumento]').forEach(el => { el.textContent = ACP.INSTRUMENTO; });
        document.title = 'IPA — ' + ACP.INSTRUMENTO + ' | ACPE';
    },

    /* Palavras do segmento da empresa, cadastradas pela Administração: chegam
       com a confirmação do acesso e substituem as embutidas no sistema. */
    aplicarMatriz(m) {
        if (!m || !ACP.aplicarMatriz(m)) return;
        this.conferirMatriz();
        if (this.state.screen === 'survey') this.renderQuadro(this.state.quadroAtual);
    },

    /* As palavras podem ter mudado desde que este diagnóstico foi começado neste
       navegador: se alguma escolha guardada não existe mais, a ordenação recomeça
       do primeiro quadro (a identificação e o aceite são mantidos). */
    conferirMatriz() {
        const validos = new Set();
        ACP.QUADROS.forEach(q => q.palavras.forEach(p => validos.add(p.id)));
        const sel = this.state.selecoes || {};
        if ([1, 2, 3].every(n => (sel[n] || []).every(id => validos.has(id)))) return;
        this.state.selecoes = { 1: [], 2: [], 3: [] };
        this.state.quadroAtual = 1;
        this.persist();
        if (this.state.screen === 'survey') {
            this.renderQuadro(1);
            this.updateProgress();
            Msg.toast('As palavras do diagnóstico foram atualizadas: recomece a ordenação pelo primeiro quadro.');
        }
    },

    avisoSemEmpresa(codigoInvalido, linkPessoal) {
        if (linkPessoal) {
            Msg.fire({ icon: 'warning', titulo: 'Link pessoal inválido',
                html: 'O link utilizado <strong>não foi reconhecido</strong> — ele pode ter sido copiado incompleto ou o seu cadastro pode estar inativo.<br><br>Solicite um novo link ao responsável da sua empresa.',
                confirmText: 'Entendi' }).then(() => this.bloquearSistema());
            return;
        }
        Msg.fire({
            icon: 'warning',
            titulo: codigoInvalido ? 'Código da empresa inválido' : 'Acesso sem o código da empresa',
            html: codigoInvalido
                ? 'O link utilizado contém um código que <strong>não foi reconhecido</strong> — ele pode ter sido copiado incompleto ou a empresa pode estar inativa.<br><br>Solicite o link correto ao responsável da sua empresa ou entre em contato com o administrador do sistema:<br><strong>contato@itthrive.com.br</strong>'
                : 'O IPA só pode ser acessado pelo <strong>link exclusivo da sua empresa</strong> (com o código de acesso).<br><br>Solicite o link ao responsável da sua empresa ou entre em contato com o administrador do sistema:<br><strong>contato@itthrive.com.br</strong>',
            confirmText: 'Entendi'
        }).then(() => this.bloquearSistema());
    },

    /* Sem código válido, o sistema fica TOTALMENTE desabilitado:
       todas as telas saem do ar e só resta a tela de acesso restrito. */
    bloquearSistema() {
        this.bloqueado = true;
        document.querySelectorAll('.screen').forEach(s => s.classList.remove('active'));
        let b = document.getElementById('screen-bloqueado');
        if (!b) {
            b = document.createElement('section');
            b.id = 'screen-bloqueado';
            b.className = 'screen';
            b.innerHTML = `<div class="card card-narrow center" style="margin-top:56px">
                <div style="font-size:52px;margin-bottom:10px">🔒</div>
                <h2>Acesso restrito</h2>
                <p class="muted">Este diagnóstico está disponível apenas pelo <strong>link exclusivo da sua
                   empresa</strong>, que contém o código de acesso.</p>
                <p class="muted">Solicite o link ao responsável da sua empresa ou entre em contato com o
                   administrador do sistema.</p>
                <a class="btn btn-primary" href="mailto:contato@itthrive.com.br?subject=Acesso%20ao%20IPA">Falar com o administrador</a>
            </div>`;
            document.getElementById('app').appendChild(b);
        }
        b.classList.add('active');
        const pb = document.getElementById('progress-bar');
        if (pb) pb.style.width = '0%';
    },

    init() {
        document.getElementById('consent-check').addEventListener('change', e => {
            document.getElementById('btn-consent').disabled = !e.target.checked;
        });
        this.flushQueue();
        this.restore();
        this.updateProgress();
        this.carregarAcesso();
    }
};

window.addEventListener('DOMContentLoaded', () => App.init());
