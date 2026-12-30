/*
 * Margens: ajustar o preco (um produto ou varios de uma vez) e resolver a fila
 * "sem custo". Todo preco passa por: escolher, conferir antes -> depois, gravar
 * um mercadinho por vez com a resposta de cada um, e desfazer o que gravou.
 * Salva pelo mesmo endpoint do Repor, com o preco visto como guarda.
 * Tudo por delegacao: a busca troca os cards.
 */
(function () {
    'use strict';

    const raiz = document.querySelector('.mg[data-lista]');
    if (!raiz) return;
    const regua = JSON.parse(raiz.dataset.regua);
    const dialogo = document.getElementById('mg-dialogo');
    const corpo = dialogo.querySelector('[data-corpo]');
    const marcados = new Map(); // chave => produto: sobrevive a busca e ao "mostrar mais"
    let gravou = false;
    let gravando = false;

    function numero(v) {
        let t = String(v === null || v === undefined ? '' : v).replace(/[^0-9,.\-]/g, '');
        if (t === '') return null;
        if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
        const n = parseFloat(t);
        return isNaN(n) ? null : n;
    }
    const cent = (n) => Math.round(n * 100) / 100;
    const br = (n) => n.toFixed(2).replace('.', ',');
    const reais = (n) => (n < 0 ? '-' : '') + 'R$ ' + br(Math.abs(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const vezes = (n) => br(n) + '×';
    const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const no = (s) => corpo.querySelector(s);
    const produto = (el) => JSON.parse(el.closest('.mg-card').dataset.mg);

    function faixa(fator) {
        for (const f of ['prejuizo', 'aperto', 'alerta']) if (regua.faixas[f] !== null && fator < regua.faixas[f]) return f;
        return 'saudavel';
    }
    const selo = (fator) => { const f = faixa(fator); return '<span class="mg-selo mg-' + f + '">' + (f === 'saudavel' ? '✓ ' : '! ') + esc(regua.nomes[f] || f) + '</span>'; };

    async function postar(url, dados) {
        const meta = document.querySelector('meta[name="csrf"]');
        const r = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': meta ? meta.getAttribute('content') : '' },
            body: JSON.stringify(dados),
        });
        return { http: r, d: await Resposta.ler(r) };
    }

    function abrir(titulo, html) {
        dialogo.querySelector('h2').textContent = titulo;
        corpo.innerHTML = html;
        if (!dialogo.open) dialogo.showModal();
    }
    dialogo.addEventListener('click', (ev) => { if ((ev.target === dialogo || ev.target.closest('[data-fechar]')) && !gravando) dialogo.close(); });
    dialogo.addEventListener('cancel', (ev) => { if (gravando) ev.preventDefault(); });
    // Gravou: os cards da tela ficaram com o preco antigo.
    dialogo.addEventListener('close', () => { if (gravou) location.reload(); });

    /* ---------------- escolher o preco ---------------- */
    const caixas = (pdvs, detalhe) => '<fieldset class="sp-pdvs"><legend class="sp-rotulo">Mudar em</legend>' + pdvs.map((p) =>
        '<label><input type="checkbox" value="' + p.id + '" checked><span>' + esc(p.nome) + (detalhe ? ' · ' + reais(p.venda) : '') + '</span></label>').join('') + '</fieldset>';
    const escolhidos = () => Array.from(corpo.querySelectorAll('.sp-pdvs input:checked'), (c) => Number(c.value));

    function ajustarUm(p) {
        const venda = Math.min.apply(null, p.pdvs.map((l) => l.venda));
        const baixo = venda / p.custo < regua.alerta;
        const alvo = regua.alerta + 0.2;
        abrir('Ajustar preço', '<p><b>' + esc(p.nome) + '</b><br>Custou ' + reais(p.custo) + '. Hoje: ' + p.pdvs.map((l) => esc(l.nome) + ' ' + reais(l.venda) + ' (' + vezes(l.venda / p.custo) + ')').join(' · ') + '.</p>'
            + '<div class="sp-campos mg-campos"><label>Fator (×)<input inputmode="decimal" autocomplete="off" data-fator value="' + br(venda / p.custo) + '"></label>'
            + '<label>Preço novo (R$)<input inputmode="decimal" autocomplete="off" data-preco value="' + br(venda) + '"></label></div>'
            + (baixo ? '<button type="button" class="vt-link" data-sugestao>Usar a sugestão: fator ' + vezes(alvo) + ' (' + reais(cent(p.custo * alvo)) + '), 0,20 acima do alerta</button>' : '')
            + '<p class="cf-impacto" data-conta aria-live="polite"></p>' + caixas(p.pdvs, true)
            + '<button type="button" class="botao" data-conferir disabled>Conferir</button><button type="button" class="botao botao-alt" data-fechar>Cancelar</button>');
        const fator = no('[data-fator]');
        const preco = no('[data-preco]');
        const trocas = () => p.pdvs.filter((l) => escolhidos().includes(l.id) && Math.abs(l.venda - cent(numero(preco.value) || 0)) >= 0.005)
            .map((l) => ({ p: p, l: l, de: l.venda, para: cent(numero(preco.value)) }));
        function contar() {
            const v = numero(preco.value);
            no('[data-conferir]').disabled = !(v > 0) || !trocas().length;
            if (!(v > 0)) { no('[data-conta]').textContent = 'Digite o preço novo.'; return; }
            const sobra = v - p.custo - v * regua.variavel / 100;
            no('[data-conta]').innerHTML = selo(v / p.custo) + ' ' + (sobra < 0 ? 'Perde <b>' : 'Sobram <b>') + reais(Math.abs(sobra)) + '</b> por unidade depois das taxas'
                + (regua.fixo === null ? '' : ' e <b>' + reais(sobra - v * regua.fixo / 100) + '</b> depois dos fixos') + '. Margem de ' + Math.round((v - p.custo) / v * 100) + '%.';
        }
        fator.addEventListener('input', () => { const f = numero(fator.value); if (f > 0) preco.value = br(cent(p.custo * f)); contar(); });
        preco.addEventListener('input', () => { const v = numero(preco.value); if (v > 0) fator.value = br(v / p.custo); contar(); });
        no('.sp-pdvs').addEventListener('change', contar);
        if (baixo) no('[data-sugestao]').addEventListener('click', () => { fator.value = br(alvo); fator.dispatchEvent(new Event('input')); });
        no('[data-conferir]').addEventListener('click', () => conferir(trocas(), () => ajustarUm(p)));
        contar();
    }

    function ajustarVarios(lista) {
        const pdvs = [];
        lista.forEach((p) => p.pdvs.forEach((l) => { if (!pdvs.some((x) => x.id === l.id)) pdvs.push(l); }));
        abrir('Ajustar ' + lista.length + (lista.length === 1 ? ' produto' : ' produtos'), '<p>Todos passam a valer custo × fator.</p>'
            + '<div class="sp-campos mg-campos"><label>Fator (×)<input inputmode="decimal" autocomplete="off" data-fator placeholder="ex.: 1,60"></label></div>'
            + '<label class="mg-marca"><input type="checkbox" data-so-sobe checked><span>Não baixar o preço de ninguém</span></label>'
            + '<p class="cf-impacto" data-conta aria-live="polite"></p>' + caixas(pdvs, false)
            + '<button type="button" class="botao" data-conferir disabled>Conferir</button><button type="button" class="botao botao-alt" data-fechar>Cancelar</button>');
        const trocas = () => {
            const f = numero(no('[data-fator]').value);
            const onde = escolhidos();
            const r = [];
            if (f > 0) lista.forEach((p) => p.pdvs.forEach((l) => {
                const para = cent(p.custo * f);
                if (onde.includes(l.id) && Math.abs(para - l.venda) >= 0.005 && (para > l.venda || !no('[data-so-sobe]').checked)) r.push({ p: p, l: l, de: l.venda, para: para });
            }));
            return r;
        };
        function contar() {
            const f = numero(no('[data-fator]').value);
            const n = trocas().length;
            no('[data-conferir]').disabled = !n;
            no('[data-conta]').innerHTML = !(f > 0) ? 'Digite o fator que todos devem ter.' : selo(f) + ' ' + (n ? '<b>' + n + (n === 1 ? ' preço muda' : ' preços mudam') + '</b>.' : 'Nenhum preço muda com este fator.');
        }
        corpo.oninput = contar;
        no('[data-conferir]').addEventListener('click', () => { corpo.oninput = null; conferir(trocas(), () => ajustarVarios(lista)); });
        contar();
    }

    /* ---------------- conferir, gravar, desfazer ---------------- */
    const linha = (t) => '<li><b>' + esc(t.p.nome) + '</b><span>' + esc(t.l.nome) + ': ' + reais(t.de) + ' → <b>' + reais(t.para) + '</b> (' + vezes(t.para / t.p.custo) + ')</span></li>';

    function conferir(trocas, voltar) {
        const cai = trocas.filter((t) => t.para < t.de).length;
        const ruim = trocas.filter((t) => t.para / t.p.custo < regua.alerta).length;
        abrir('Conferir antes de gravar', '<ul class="mg-previa">' + trocas.map(linha).join('') + '</ul>'
            + (cai ? '<p class="sp-alerta">' + cai + (cai === 1 ? ' preço vai baixar.' : ' preços vão baixar.') + '</p>' : '')
            + (ruim ? '<p class="sp-alerta">' + ruim + (ruim === 1 ? ' preço fica' : ' preços ficam') + ' abaixo do alerta de ' + vezes(regua.alerta) + '.</p>' : '')
            + '<p>Grava no TouchPay e passa a valer no caixa.</p>'
            + '<button type="button" class="botao" data-gravar>Gravar ' + trocas.length + (trocas.length === 1 ? ' preço' : ' preços') + '</button><button type="button" class="botao botao-alt" data-voltar-ajuste>Voltar</button>');
        no('[data-voltar-ajuste]').addEventListener('click', voltar);
        no('[data-gravar]').addEventListener('click', () => gravar(trocas, false));
    }

    async function gravar(trocas, desfazendo) {
        const feitas = [];
        const linhas = [];
        gravando = true;
        for (const t of trocas) {
            abrir(desfazendo ? 'Desfazendo' : 'Gravando', '<p role="status">' + (linhas.length + 1) + ' de ' + trocas.length + ': ' + esc(t.p.nome) + ' em ' + esc(t.l.nome) + '…</p>');
            const onde = '<b>' + esc(t.p.nome) + '</b><span>' + esc(t.l.nome) + ': ';
            try {
                const { http, d } = await postar('/api/planograma/salvar', { pdv: t.l.id, produto_id: t.l.ext, codigo: t.l.cod, descricao: t.l.desc, preco: t.para, visto: { preco: t.de } });
                if (http.status === 409 && d.conflito) linhas.push('<li class="mg-nao">' + onde + 'outra pessoa mexeu neste preço. Nada foi gravado.</span></li>');
                else if (!http.ok || d.ok === false) linhas.push('<li class="mg-nao">' + onde + esc(d.erro || d.msg || 'o TouchPay recusou.') + '</span></li>');
                else { feitas.push(t); linhas.push('<li>' + onde + '✓ ' + reais(t.para) + '</span></li>'); }
            } catch (e) {
                gravou = true; // pode ter gravado: a tela precisa reler
                linhas.push('<li class="mg-nao">' + onde + 'sem resposta. Pode ter gravado: confira antes de repetir.</span></li>');
            }
        }
        gravando = false;
        if (feitas.length) { gravou = true; feitas.forEach((t) => marcados.delete(t.p.k)); }
        const falhas = trocas.length - feitas.length;
        const frase = (feitas.length === 1 ? '1 preço ' : feitas.length + ' preços ') + (desfazendo ? (feitas.length === 1 ? 'voltou' : 'voltaram') : (feitas.length === 1 ? 'gravado' : 'gravados'));
        abrir(!feitas.length ? 'Nada foi gravado' : (falhas ? frase + ', ' + falhas + ' não' : '✓ ' + frase), '<ul class="mg-previa" role="status">' + linhas.join('') + '</ul>'
            + '<button type="button" class="botao" data-fechar>Pronto</button>'
            + (feitas.length && !desfazendo ? '<button type="button" class="botao botao-alt" data-desfazer>Desfazer</button>' : ''));
        const b = no('[data-desfazer]');
        if (b) b.addEventListener('click', () => gravar(feitas.map((t) => ({ p: t.p, l: t.l, de: t.para, para: t.de })), true));
    }

    /* ---------------- selecao em lote ---------------- */
    const barra = raiz.querySelector('[data-lote]');
    function pintar() {
        raiz.querySelectorAll('[data-marcar]').forEach((c) => { c.checked = marcados.has(produto(c).k); });
        if (!barra) return;
        barra.hidden = !marcados.size;
        raiz.classList.toggle('mg-com-lote', !!marcados.size);
        barra.querySelector('[data-lote-n]').textContent = marcados.size + (marcados.size === 1 ? ' selecionado' : ' selecionados');
    }
    raiz.addEventListener('change', (ev) => {
        if (!ev.target.matches('[data-marcar]')) return;
        const p = produto(ev.target);
        if (ev.target.checked) marcados.set(p.k, p); else marcados.delete(p.k);
        pintar();
    });
    new MutationObserver(pintar).observe(raiz, { childList: true });
    pintar();

    /* ---------------- fila sem custo ---------------- */
    async function mudar(card, acao, extra) {
        const { http, d } = await postar('/api/margens/produto', Object.assign({ chave: produto(card).k, acao: acao }, extra));
        if (!http.ok || !d.ok) throw new Error(d.msg || d.erro || 'Não deu para gravar.');
    }
    async function sair(card, acao) {
        const nome = produto(card).nome;
        try { await mudar(card, acao); } catch (e) { card.querySelector('[data-msg]').textContent = e.message || 'Sem resposta. Tente de novo.'; return; }
        const nota = document.createElement('div');
        nota.className = 'sp-saiu';
        nota.setAttribute('role', 'status');
        nota.innerHTML = '<span>' + esc(nome) + (acao === 'ignorar' ? ' saiu da fila.' : ' voltou para a fila.') + '</span><button type="button" class="vt-link">Desfazer</button>';
        card.replaceWith(nota);
        nota.querySelector('button').addEventListener('click', async (ev) => {
            ev.target.disabled = true;
            try { await mudar(card, acao === 'ignorar' ? 'devolver' : 'ignorar'); nota.replaceWith(card); } catch (e) { nota.querySelector('span').textContent = e.message; ev.target.disabled = false; }
        });
        nota.querySelector('button').focus({ preventScroll: true });
    }

    function procurar(card) {
        const p = produto(card);
        abrir('De qual nota vem?', '<p><b>' + esc(p.nome) + '</b></p><form data-form><label class="sp-rotulo">Nome na nota<input type="search" data-q autocomplete="off" enterkeyhint="search" value="' + esc(p.nome.split(' ').slice(0, 2).join(' ')) + '"></label></form>'
            + '<ul class="mg-previa" data-achados aria-live="polite"></ul><button type="button" class="botao botao-alt" data-fechar>Fechar</button>');
        const lista = no('[data-achados]');
        let espera = 0;
        let vez = 0;
        async function buscar() {
            const minha = ++vez;
            lista.innerHTML = '<li>Procurando…</li>';
            let itens;
            try {
                const r = await fetch('/api/margens/notas?q=' + encodeURIComponent(no('[data-q]').value));
                const d = await Resposta.ler(r);
                if (!r.ok) throw new Error();
                itens = d.itens;
            } catch (e) { if (minha === vez) lista.innerHTML = '<li class="mg-nao">Sem resposta. Tente de novo.</li>'; return; }
            if (minha !== vez) return;
            lista.innerHTML = itens.length ? itens.map((i) => '<li><b>' + esc(i.nome) + '</b><span>' + reais(i.custo) + ' na nota de ' + esc(i.data) + (i.ean ? ' · código ' + esc(i.ean) : ' · sem código') + '</span>'
                + (i.ean ? '<a class="vt-link" href="/notas/' + i.nota + '">É este: corrigir o código na nota</a>' : '<button type="button" class="vt-link" data-ligar="' + i.id + '">É este: usar o custo dele</button>') + '</li>').join('')
                : '<li>Nenhum item de nota com esse nome. Tente uma palavra só, ou escaneie a nota.</li>';
        }
        no('[data-q]').addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(buscar, 300); });
        no('[data-form]').addEventListener('submit', (ev) => { ev.preventDefault(); clearTimeout(espera); buscar(); });
        lista.addEventListener('click', async (ev) => {
            const b = ev.target.closest('[data-ligar]');
            if (!b) return;
            // Dois toques: ligar o produto errado nao se desfaz por aqui.
            if (!b.dataset.certeza) { b.dataset.certeza = '1'; b.textContent = 'Confirmar: não dá para desfazer por aqui'; return; }
            b.disabled = true;
            try { await mudar(card, 'ligar', { produto: Number(b.dataset.ligar) }); gravou = true; dialogo.close(); }
            catch (e) { b.disabled = false; b.textContent = e.message || 'Sem resposta. Tente de novo.'; }
        });
        buscar();
    }

    raiz.addEventListener('click', (ev) => {
        const em = (nome) => ev.target.closest('[data-' + nome + ']');
        const card = ev.target.closest('.mg-card');
        if (em('lote-limpar')) { marcados.clear(); pintar(); }
        else if (em('lote-ajustar')) ajustarVarios(Array.from(marcados.values()));
        else if (!card) return;
        else if (em('ajustar')) ajustarUm(produto(card));
        else if (em('procurar')) procurar(card);
        else if (em('ignorar')) sair(card, 'ignorar');
        else if (em('devolver')) sair(card, 'devolver');
    });
})();
