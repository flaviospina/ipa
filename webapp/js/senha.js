/* ============================================================
   IPA — "Esqueci a senha" (Administração e Área da Empresa)

   Uso, na página de entrada:
     Senha.montar({ api, entrar, host, area, botao })
       api    : endereço da API da área (../api/admin.php?area=...)
       entrar : elemento com o formulário de entrada (é ocultado
                enquanto a pessoa pede o link ou cria a senha)
       host   : elemento vazio onde os dois formulários são criados
       area   : nome da área, para as mensagens
       botao  : classes do botão principal da página
     devolve true quando a página foi aberta pelo link do e-mail.

   O código do link chega depois do "#" (não vai para o servidor ao
   abrir a página nem fica no histórico: é retirado do endereço).
   A resposta ao pedido é sempre a mesma, exista ou não o e-mail.
   ============================================================ */
const Senha = (() => {
    let cfg = null, token = '';
    const LINK = /^#redefinir=([A-Za-z0-9_-]{40,64})$/;
    const el = (id) => document.getElementById(id);
    const esc = (s) => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

    async function post(body) {
        try {
            const r = await fetch(cfg.api, { method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'text/plain' }, body: JSON.stringify(body) });
            return await r.json();
        } catch (e) { return null; }
    }

    function css() {
        if (el('senha-css')) return;
        const st = document.createElement('style');
        st.id = 'senha-css';
        st.textContent = `
        .senha-oculto{display:none !important}
        .senha-bloco h2{margin:0 0 4px;font-size:22px}
        .senha-link{background:none;border:0;font:inherit;color:var(--accent,#1e40af);font-weight:700;font-size:13px;cursor:pointer;margin-top:14px;padding:0;display:inline-block}
        .senha-link:hover{text-decoration:underline}
        .senha-campo{display:flex;gap:8px;align-items:stretch}
        .senha-campo input{flex:1;min-width:0}
        .senha-olho{font:inherit;font-size:13px;font-weight:700;border:1.5px solid var(--line,#d5dbe6);background:transparent;color:var(--accent,#1e40af);border-radius:10px;padding:0 12px;cursor:pointer;white-space:nowrap}
        .senha-dica{font-size:13px;line-height:1.5;color:var(--ink-3,#5b6475);margin:10px 0 0}`;
        document.head.appendChild(st);
    }

    function mostrar(qual) {                         // 'entrar' | 'pedir' | 'nova'
        cfg.entrar.classList.toggle('senha-oculto', qual !== 'entrar');
        el('senha-pedir').classList.toggle('senha-oculto', qual !== 'pedir');
        el('senha-nova').classList.toggle('senha-oculto', qual !== 'nova');
        const foco = qual === 'pedir' ? el('senha-email') : (qual === 'nova' ? el('senha-n1') : null);
        if (foco) foco.focus();
    }

    function ocupar(botao, sim, texto) {
        botao.disabled = sim;
        if (sim) { botao.dataset.rotulo = botao.textContent; botao.textContent = texto; }
        else if (botao.dataset.rotulo) botao.textContent = botao.dataset.rotulo;
    }

    /* 1) pede o link */
    async function pedir(ev) {
        ev.preventDefault();
        const email = el('senha-email').value.trim();
        const botao = el('senha-btn-pedir');
        ocupar(botao, true, 'Enviando…');
        const r = await post({ action: 'senha_pedir', email });
        ocupar(botao, false);
        if (!r || !r.ok) {
            const muitas = r && r.code === 'muitas_tentativas';
            return Msg.fire({ icon: 'error', titulo: muitas ? 'Muitos pedidos' : 'Não foi possível enviar',
                html: muitas ? 'Aguarde 15 minutos e tente novamente.'
                    : esc((r && r.dica) || 'Falha de conexão com o servidor. Tente novamente.') });
        }
        await Msg.fire({ icon: 'info', titulo: 'Confira o seu e-mail',
            html: `Se <strong>${esc(email)}</strong> tiver acesso à ${esc(cfg.area)}, você receberá em instantes um link para criar a nova senha.<br><br>` +
                  `O link vale por <strong>${parseInt(r.minutos, 10) || 30} minutos</strong> e só pode ser usado uma vez. Confira também a caixa de spam.`,
            confirmText: 'OK' });
        el('senha-email').value = '';
        mostrar('entrar');
    }

    /* 2) a página foi aberta pelo link do e-mail: confere se ele ainda vale */
    async function conferir() {
        const r = await post({ action: 'senha_link', token });
        if (!r || !r.ok) {
            token = '';
            await Msg.fire({ icon: 'warning', titulo: 'Link inválido ou expirado',
                html: esc((r && r.dica) || 'Não foi possível conferir o link. Peça um novo.'), confirmText: 'Pedir novo link' });
            return mostrar('pedir');
        }
        el('senha-conta').textContent = r.conta || '';
        mostrar('nova');
    }

    /* 3) grava a senha nova */
    async function salvar(ev) {
        ev.preventDefault();
        const s1 = el('senha-n1').value, s2 = el('senha-n2').value;
        if (s1 !== s2) {
            return Msg.fire({ icon: 'warning', titulo: 'As senhas não conferem', html: 'Digite a mesma senha nos dois campos.' });
        }
        const botao = el('senha-btn-nova');
        ocupar(botao, true, 'Salvando…');
        const r = await post({ action: 'senha_nova', token, senha: s1 });
        ocupar(botao, false);
        if (!r || !r.ok) {
            if (r && r.code === 'link_invalido') {
                token = '';
                await Msg.fire({ icon: 'warning', titulo: 'Link inválido ou expirado', html: esc(r.dica || 'Peça um novo link.'), confirmText: 'Pedir novo link' });
                return mostrar('pedir');
            }
            return Msg.fire({ icon: 'error', titulo: r && r.code === 'senha_fraca' ? 'Escolha outra senha' : 'Não foi possível salvar',
                html: esc((r && r.dica) || 'Falha de conexão com o servidor. Tente novamente.') });
        }
        token = '';
        el('senha-n1').value = ''; el('senha-n2').value = '';
        await Msg.fire({ icon: 'success', titulo: 'Senha alterada',
            html: 'A sua senha foi alterada com sucesso.<br>Use a nova senha para entrar.', confirmText: 'OK' });
        location.replace(location.pathname);          // tela de entrada desta área
    }

    function montar(opcoes) {
        cfg = opcoes;
        css();
        const botao = esc(cfg.botao || 'btn');
        cfg.host.innerHTML = `
        <div id="senha-pedir" class="senha-bloco senha-oculto">
            <h2>Esqueci a senha</h2>
            <p class="muted" style="margin:0 0 6px">Informe o e-mail do seu acesso. Enviaremos um link para você criar uma nova senha.</p>
            <form id="senha-form-pedir">
                <label for="senha-email">E-mail</label>
                <input type="email" id="senha-email" autocomplete="username" required maxlength="180" placeholder="voce@empresa.com.br">
                <div style="margin-top:18px"><button class="${botao}" type="submit" id="senha-btn-pedir">Enviar link</button></div>
            </form>
            <button type="button" class="senha-link" data-voltar>← Voltar para a entrada</button>
        </div>
        <div id="senha-nova" class="senha-bloco senha-oculto">
            <h2>Criar nova senha</h2>
            <p class="muted" style="margin:0 0 6px">Conta: <strong id="senha-conta"></strong></p>
            <form id="senha-form-nova">
                <label for="senha-n1">Nova senha</label>
                <div class="senha-campo">
                    <input type="password" id="senha-n1" autocomplete="new-password" required minlength="10" maxlength="128">
                    <button type="button" class="senha-olho" id="senha-olho" aria-pressed="false">Mostrar</button>
                </div>
                <label for="senha-n2">Repita a nova senha</label>
                <input type="password" id="senha-n2" autocomplete="new-password" required minlength="10" maxlength="128">
                <p class="senha-dica">Mínimo de 10 caracteres. Uma frase longa, só sua, protege mais do que símbolos difíceis de lembrar.</p>
                <div style="margin-top:18px"><button class="${botao}" type="submit" id="senha-btn-nova">Salvar nova senha</button></div>
            </form>
            <button type="button" class="senha-link" data-voltar>← Voltar para a entrada</button>
        </div>`;
        el('senha-form-pedir').addEventListener('submit', pedir);
        el('senha-form-nova').addEventListener('submit', salvar);
        cfg.host.querySelectorAll('[data-voltar]').forEach(b => b.addEventListener('click', () => { token = ''; mostrar('entrar'); }));
        el('senha-olho').addEventListener('click', () => {
            const ver = el('senha-n1').type === 'password';
            el('senha-n1').type = el('senha-n2').type = ver ? 'text' : 'password';
            el('senha-olho').textContent = ver ? 'Ocultar' : 'Mostrar';
            el('senha-olho').setAttribute('aria-pressed', ver ? 'true' : 'false');
        });

        /* link colado numa aba que já estava nesta página: o navegador só troca o
           trecho depois do "#", sem recarregar — recarrega para tratar o link */
        window.addEventListener('hashchange', () => { if (LINK.test(location.hash)) location.reload(); });

        const m = LINK.exec(location.hash);
        if (!m) return false;
        token = m[1];
        history.replaceState(null, '', location.pathname + location.search);   // o código sai do endereço
        conferir();
        return true;
    }

    return { montar, pedir: () => mostrar('pedir') };
})();
