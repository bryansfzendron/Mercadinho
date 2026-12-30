/*
 * Sem planograma: uma decisao por produto, gravada em cada mercadinho marcado.
 *
 * O preco sugerido ja vem do servidor. Aqui: fator <-> preco, a previa, o envio
 * (um mercadinho por vez, cada um com a sua resposta) e as saidas da fila.
 * Tudo por delegacao: a busca troca os cards.
 */
(function () {
    'use strict';

    const raiz = document.querySelector('.sp[data-lista]');
    if (!raiz) return;
    const dialogo = document.getElementById('sp-dialogo');

    function numero(v) {
        let t = String(v === null || v === undefined ? '' : v).replace(/[^0-9,.\-]/g, '');
        if (t === '') return null;
        if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
        const n = parseFloat(t);
        return isNaN(n) ? null : n;
    }
    const br = (n) => n.toFixed(2).replace('.', ',');
    const reais = (n) => 'R$ ' + n.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const junta = (l) => (l.length < 2 ? l.join('') : l.slice(0, -1).join(', ') + ' e ' + l[l.length - 1]);
    const pega = (card, nome) => card.querySelector('[data-' + nome + ']');

    async function postar(url, corpo) {
        const meta = document.querySelector('meta[name="csrf"]');
        const r = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': meta ? meta.getAttribute('content') : '' },
            body: JSON.stringify(corpo),
        });
        return { http: r, d: await Resposta.ler(r) };
    }

    function perguntar(titulo, html, sim, aoSim) {
        dialogo.querySelector('h2').textContent = titulo;
        dialogo.querySelector('[data-corpo]').innerHTML = html;
        const b = dialogo.querySelector('[data-sim]');
        b.textContent = sim;
        b.onclick = () => { dialogo.close(); aoSim(); };
        dialogo.showModal();
    }
    dialogo.querySelector('[data-nao]').addEventListener('click', () => dialogo.close());
    dialogo.addEventListener('click', (ev) => { if (ev.target === dialogo) dialogo.close(); });

    /* ---------------- a conta do card ---------------- */
    function ler(card) {
        return {
            custo: Number(card.dataset.custo),
            preco: numero(pega(card, 'preco').value),
            estoque: Math.max(0, Math.round(numero(pega(card, 'estoque').value) || 0)),
            pdvs: Array.from(card.querySelectorAll('.sp-pdvs input:checked:not(:disabled)'), (c) => ({ id: Number(c.value), nome: c.dataset.nome, el: c })),
        };
    }
    function mostrar(card) {
        if (!pega(card, 'incluir') || card.dataset.feito) return;
        const f = ler(card);
        const margem = f.preco > 0 && f.custo > 0 ? f.preco - f.custo : null;
        pega(card, 'margem').textContent = margem === null ? ''
            : ' · ' + (margem < 0 ? 'prejuízo de ' + reais(-margem) : 'margem de ' + reais(margem)) + '/un';
        const alerta = pega(card, 'alerta');
        alerta.hidden = !(f.preco >= Number(card.dataset.alto)) && !(margem !== null && margem < 0);
        alerta.textContent = margem !== null && margem < 0 ? 'O preço está abaixo do custo.'
            : 'Preço alto para mercadinho. Confira se é esta embalagem que vai para a gôndola.';
        const b = pega(card, 'incluir');
        b.disabled = !(f.preco > 0) || !f.pdvs.length || card.dataset.cad === 'nenhum' || !!card.dataset.indo;
        b.textContent = !f.pdvs.length ? 'Marque um mercadinho'
            : 'Incluir no planograma ' + (f.pdvs.length === 1 ? 'em ' + f.pdvs[0].nome : 'nos ' + f.pdvs.length + ' PDVs');
    }

    raiz.addEventListener('input', (ev) => {
        const card = ev.target.closest('.sp-card');
        if (!card || !pega(card, 'incluir')) return;
        const custo = Number(card.dataset.custo);
        const v = numero(ev.target.value);
        if (ev.target.matches('[data-fator]') && v > 0 && custo > 0) pega(card, 'preco').value = br(Math.round(custo * v * 100) / 100);
        if (ev.target.matches('[data-preco]') && v > 0 && custo > 0) pega(card, 'fator').value = br(v / custo);
        mostrar(card);
    });

    /* ---------------- existe no cadastro do TouchPay? ----------------
     * Sem isso a inclusao e recusada. Pergunta so dos cards que chegam a tela,
     * um por vez, e guarda a resposta enquanto a aba viver. */
    const chave = (codigo) => 'sp:cad:' + codigo;
    const vistos = new Set();
    let fila = [];
    let andando = false;

    function situar(card, r) {
        card.dataset.cad = r.onde;
        if (r.nome) card.dataset.nomeTp = r.nome;
        const el = pega(card, 'cadastro');
        el.className = 'sp-cadastro' + (r.onde === 'nenhum' ? ' sp-alerta' : '');
        el.innerHTML = r.onde === 'nenhum'
            ? '<b>Não existe no cadastro do TouchPay.</b> Cadastre no painel deles e confira de novo, ou tire da fila. <button type="button" class="vt-link" data-reconferir>Conferir de novo</button>'
            : '✓ No cadastro do TouchPay' + (r.nome ? ' como ' + esc(r.nome) : '');
        mostrar(card);
    }
    async function andar() {
        if (andando) return;
        andando = true;
        while (fila.length) {
            const card = fila.shift();
            const caixa = card.querySelector('.sp-pdvs input');
            if (!card.isConnected || !caixa) continue;
            pega(card, 'cadastro').textContent = 'Conferindo no cadastro do TouchPay…';
            try {
                const r = await fetch('/api/planograma/buscar?pdv=' + caixa.value + '&codigo=' + encodeURIComponent(card.dataset.codigo));
                const d = await Resposta.ler(r);
                if (!r.ok || d.erro) throw new Error();
                const ficha = d.produto || d.entrada || {};
                const res = { onde: d.onde, nome: ficha.nome || ficha.descricao || '' };
                try { sessionStorage.setItem(chave(card.dataset.codigo), JSON.stringify(res)); } catch (e) { /* sem storage */ }
                situar(card, res);
            } catch (e) {
                pega(card, 'cadastro').textContent = ''; // sem resposta: quem decide e a inclusao
            }
        }
        andando = false;
    }
    const olho = new IntersectionObserver((entradas) => {
        entradas.forEach((x) => {
            if (!x.isIntersecting) return;
            olho.unobserve(x.target);
            let guardado = null;
            try { guardado = JSON.parse(sessionStorage.getItem(chave(x.target.dataset.codigo))); } catch (e) { /* sem storage */ }
            if (guardado) situar(x.target, guardado); else fila.push(x.target);
        });
        andar();
    }, { rootMargin: '200px' });
    function preparar() {
        raiz.querySelectorAll('.sp-card').forEach((card) => {
            if (vistos.has(card) || !pega(card, 'incluir')) return;
            vistos.add(card);
            mostrar(card);
            olho.observe(card);
        });
    }
    preparar();
    new MutationObserver(preparar).observe(raiz, { childList: true });

    /* ---------------- incluir ---------------- */
    function previa(card) {
        const f = ler(card);
        const total = f.estoque * f.pdvs.length;
        const nota = Number(card.dataset.qtd);
        const nomes = junta(f.pdvs.map((p) => p.nome));
        const avisos = [];
        if (total > nota) avisos.push('A última nota trouxe ' + nota + ' un, e assim o estoque vai somar ' + total + '.');
        if (f.estoque > 0 && Number(card.dataset.dias) > 30) avisos.push('A nota é de ' + card.dataset.dias + ' dias atrás.');
        if (f.preco >= Number(card.dataset.alto)) avisos.push('O preço está alto para mercadinho.');
        if (f.custo > 0 && f.preco < f.custo) avisos.push('O preço está abaixo do custo.');
        perguntar('Incluir no planograma?',
            '<p><b>' + esc(card.dataset.nomeTp || card.querySelector('.pr-nome').textContent) + '</b></p><dl class="sp-previa">'
            + '<dt>Onde</dt><dd>' + esc(nomes) + '</dd>'
            + '<dt>Preço</dt><dd>' + reais(f.preco) + '</dd>'
            + '<dt>Estoque</dt><dd>' + (f.estoque ? f.estoque + ' un' + (f.pdvs.length > 1 ? ' em cada, ' + total + ' no total' : '') : 'não mexe') + '</dd></dl>'
            + (avisos.length ? '<p class="sp-alerta">' + avisos.map(esc).join('<br>') + '</p>' : '')
            + '<p>Grava no TouchPay e passa a valer no caixa. Não dá para desfazer por aqui. A quantidade necessária e o crítico entram zerados: ajuste no Repor.</p>',
            'Incluir agora', () => incluir(card, f));
    }

    async function incluir(card, f) {
        const msg = pega(card, 'msg');
        const linhas = [];
        const campos = card.querySelectorAll('.sp-pdvs input, .sp-campos input, [data-ignorar]');
        const travados = Array.from(campos, (c) => c.disabled);
        card.dataset.indo = '1';
        campos.forEach((c) => { c.disabled = true; });
        pega(card, 'incluir').disabled = true;
        const feitos = [];
        const conferir = ' <a href="/planograma/ficha?codigo=' + encodeURIComponent(card.dataset.codigo) + '">Confira no Repor</a> antes de repetir.';
        for (const p of f.pdvs) {
            msg.innerHTML = linhas.concat('Mandando para ' + esc(p.nome) + '…').join('<br>');
            try {
                const { http, d } = await postar('/api/sem-planograma/repor',
                    { pdv: p.id, codigo: card.dataset.codigo, preco: Math.round(f.preco * 100) / 100, entrada: f.estoque });
                if (http.ok && d.ok) { feitos.push(p); linhas.push('✓ ' + esc(p.nome) + ': incluído a ' + reais(f.preco)); }
                else linhas.push('<b>' + esc(p.nome) + ':</b> ' + esc(d.msg || d.erro || 'o TouchPay recusou.') + conferir);
            } catch (e) {
                linhas.push('<b>' + esc(p.nome) + ':</b> sem resposta. Pode ter gravado.' + conferir);
            }
        }
        delete card.dataset.indo;
        campos.forEach((c, i) => { c.disabled = travados[i]; });
        // O que entrou nao pode ser mandado de novo.
        feitos.forEach((p) => { p.el.checked = false; p.el.disabled = true; p.el.parentElement.classList.add('sp-dentro'); });
        const falta = card.querySelectorAll('.sp-pdvs input:not(:disabled)').length;
        if (!falta) {
            card.dataset.feito = '1';
            card.classList.add('sp-feito');
            linhas.push('<a class="vt-link" href="/planograma/ficha?codigo=' + encodeURIComponent(card.dataset.codigo) + '">Ajustar necessária e crítico no Repor</a>');
        }
        msg.innerHTML = linhas.join('<br>');
        mostrar(card);
    }

    /* ---------------- sair da fila, voltar, cadastrar codigo ---------------- */
    async function mudar(card, acao, extra) {
        const { http, d } = await postar('/api/sem-planograma/produto', Object.assign({ produto: Number(card.dataset.produto), acao: acao }, extra));
        if (!http.ok || !d.ok) throw Object.assign(new Error(d.msg || d.erro || 'Não deu para gravar.'), { nota: d.nota });
    }
    const dizer = (card, t) => { const m = pega(card, 'msg'); if (m) m.textContent = t; };

    function trocarPorAviso(card, texto, desfazer) {
        const li = card.parentElement;
        const nota = document.createElement('div');
        nota.className = 'sp-saiu';
        nota.setAttribute('role', 'status');
        nota.innerHTML = '<span>' + esc(texto) + '</span><button type="button" class="vt-link">Desfazer</button>';
        card.replaceWith(nota);
        nota.querySelector('button').addEventListener('click', async (ev) => {
            ev.target.disabled = true;
            try { await mudar(card, desfazer); li.replaceChildren(card); } catch (e) { nota.querySelector('span').textContent = e.message; ev.target.disabled = false; }
        });
        nota.querySelector('button').focus({ preventScroll: true });
    }
    async function sair(card, acao) {
        const nome = card.querySelector('.pr-nome').textContent;
        try {
            await mudar(card, acao);
            trocarPorAviso(card, nome + (acao === 'ignorar' ? ' saiu da fila.' : ' voltou para a fila.'), acao === 'ignorar' ? 'devolver' : 'ignorar');
        } catch (e) { dizer(card, e.message || 'Sem resposta. Tente de novo.'); }
    }
    async function cadastrar(card) {
        const campo = pega(card, 'ean');
        const codigo = campo.value.replace(/\D/g, '');
        if ([8, 12, 13, 14].indexOf(codigo.length) < 0) { dizer(card, 'Código inválido: use 8, 12, 13 ou 14 números.'); campo.focus(); return; }
        dizer(card, 'Cadastrando…');
        try {
            await mudar(card, 'codigo', { ean: codigo });
            dizer(card, 'Código cadastrado. Atualizando a fila…');
            location.reload();
        } catch (e) {
            dizer(card, e.message);
            if (e.nota) pega(card, 'msg').insertAdjacentHTML('beforeend', ' <a href="/notas/' + Number(e.nota) + '">Abrir a nota</a>');
        }
    }

    raiz.addEventListener('click', (ev) => {
        const card = ev.target.closest('.sp-card');
        if (!card) return;
        const em = (nome) => ev.target.closest('[data-' + nome + ']');
        if (em('incluir')) previa(card);
        else if (em('ignorar')) {
            perguntar('Não é de gôndola?', '<p><b>' + esc(card.querySelector('.pr-nome').textContent) + '</b> sai desta fila em todos os mercadinhos. As notas e os custos não mudam, e ele fica guardado em “Fora da gôndola”.</p>',
                'Tirar da fila', () => sair(card, 'ignorar'));
        } else if (em('voltar-fila')) sair(card, 'devolver');
        else if (em('cadastrar')) cadastrar(card);
        else if (em('bipar')) Camera.folha((codigo) => { pega(card, 'ean').value = codigo; cadastrar(card); });
        else if (em('reconferir')) { try { sessionStorage.removeItem(chave(card.dataset.codigo)); } catch (e) { /* sem storage */ } delete card.dataset.cad; fila.push(card); andar(); }
    });
    raiz.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter' && ev.target.matches('[data-ean]')) { ev.preventDefault(); cadastrar(ev.target.closest('.sp-card')); }
    });
})();
