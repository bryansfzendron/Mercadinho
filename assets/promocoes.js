/*
 * Promocoes: filtro e ordem da fila, ativacao e baixa de vencidos (um ou varios).
 *
 * Nada vai embora no primeiro toque: a previa lista item por item, e so o
 * segundo manda. O envio e um por vez, nos mesmos enderecos da ficha e do Repor;
 * sem resposta nao se repete sozinho, porque pode ter gravado.
 */
(function () {
    'use strict';
    const raiz = document.querySelector('[data-promocoes]');
    if (!raiz) return;
    const $ = (s, em) => (em || raiz).querySelector(s);
    const $$ = (s, em) => Array.from((em || raiz).querySelectorAll(s));
    const dialogo = document.getElementById('pm-dialogo');
    const reais = (n) => 'R$ ' + Number(n).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const dm = (iso) => iso.slice(8, 10) + '/' + iso.slice(5, 7);
    const conta = (n, um, mais) => n + ' ' + (n === 1 ? um : mais);

    async function postar(url, corpo) {
        const meta = document.querySelector('meta[name="csrf"]');
        const r = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': meta ? meta.getAttribute('content') : '' },
            body: JSON.stringify(corpo),
        });
        const d = await Resposta.ler(r);
        if (!r.ok || !d.ok) throw Object.assign(new Error(d.erro || (d.conflito ? 'mudou no TouchPay desde que a tela abriu. Atualize a página.' : 'o TouchPay recusou.')), { respondeu: true });
        return d;
    }

    /* ---------------- a previa e o envio ---------------- */
    const sim = $('[data-sim]', dialogo);
    const nao = $('[data-nao]', dialogo);
    const corpo = $('[data-corpo]', dialogo);
    let enviando = false;
    let mudou = false;

    function perguntar(titulo, html, texto, aoSim) {
        $('h2', dialogo).textContent = titulo;
        corpo.innerHTML = html;
        sim.hidden = false;
        sim.textContent = texto;
        nao.textContent = 'Voltar';
        nao.disabled = false;
        sim.onclick = aoSim;
        dialogo.showModal();
    }
    const fechar = () => {
        if (enviando) return;
        dialogo.close();
        if (mudou) location.reload(); // o que gravou muda de secao
    };
    nao.addEventListener('click', fechar);
    dialogo.addEventListener('click', (ev) => { if (ev.target === dialogo) fechar(); });
    dialogo.addEventListener('cancel', (ev) => { ev.preventDefault(); fechar(); });

    /** Manda um por vez e escreve o resultado na propria linha da previa. */
    async function mandar(itens, url, montar, feito, onde) {
        enviando = true;
        sim.hidden = true;
        nao.disabled = true;
        const linhas = $$('.mg-previa li', dialogo);
        const placar = corpo.querySelector('[data-placar]');
        let bons = 0;
        for (let i = 0; i < itens.length; i++) {
            const alvo = linhas[i].appendChild(document.createElement('span'));
            placar.textContent = 'Enviando ' + (i + 1) + ' de ' + itens.length + '…';
            linhas[i].scrollIntoView({ block: 'nearest' });
            try {
                await postar(url, montar(itens[i]));
                bons++;
                mudou = true;
                alvo.innerHTML = '<b class="pr-boa">✓ ' + feito + '</b>';
            } catch (e) {
                linhas[i].classList.add('mg-nao');
                if (!e.respondeu) mudou = true;
                alvo.textContent = e.respondeu ? 'Não foi: ' + e.message : 'Sem resposta. Pode ter gravado: confira em ' + onde + ' antes de repetir.';
            }
        }
        enviando = false;
        $('h2', dialogo).textContent = bons === itens.length ? 'Tudo certo' : 'Confira o resultado';
        placar.innerHTML = '<b>' + bons + ' de ' + itens.length + '</b> ' + (itens.length === 1 ? 'item gravado' : 'itens gravados') + ' no TouchPay.';
        nao.disabled = false;
        nao.textContent = 'Fechar';
        nao.focus();
    }
    const previa = (itens, linha) => '<ul class="mg-previa">' + itens.map((i) => '<li><b>' + esc(i.nome) + '</b>' + linha(i) + '</li>').join('') + '</ul>';

    /* ---------------- sugestoes ---------------- */
    const cards = $$('[data-card]');
    const lista = $('[data-lista-fila]');
    const conferir = $('[data-conferir]');
    const busca = $('[data-filtrar]');
    const ordem = $('[data-ordem]');
    const PASSO = 10;
    const GUARDA = 'mercadinho:promocoes';
    let limite = PASSO;
    let pdv = 0;
    const norma = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    const visiveis = (card) => $$('[data-linha]', card).filter((l) => !l.hidden);
    const escolhidas = (card) => visiveis(card).filter((l) => { const c = $('[data-usar]', l); return c && c.checked; });

    function filtrar() {
        if (!lista) return;
        const palavras = norma(busca.value).split(/\s+/).filter(Boolean);
        const passa = (card) => {
            $$('[data-linha]', card).forEach((l) => { l.hidden = pdv > 0 && Number(l.dataset.pdv) !== pdv; });
            const texto = norma(card.dataset.busca);
            return visiveis(card).length > 0 && palavras.every((p) => texto.includes(p));
        };
        const max = (card, campo) => Math.max(...visiveis(card).map((l) => Number(l.dataset[campo] || 0)));
        const chave = {
            urgencia: (c) => Math.min(...visiveis(c).map((l) => Number(l.dataset.dias))),
            estoque: (c) => -max(c, 'estoque'),
            desconto: (c) => -max(c, 'pct'),
        }[ordem.value];
        const daFila = cards.filter((c) => !conferir || !conferir.contains(c));
        const vivos = daFila.filter(passa).map((c) => [chave(c), c]).sort((a, b) => a[0] - b[0]).map((x) => x[1]);
        daFila.forEach((c) => { c.hidden = true; });
        vivos.forEach((c, i) => { c.hidden = i >= limite; lista.appendChild(c); });

        let zerados = 0;
        if (conferir) {
            cards.filter((c) => conferir.contains(c)).forEach((c) => { c.hidden = !passa(c); zerados += c.hidden ? 0 : 1; });
            conferir.hidden = !zerados;
            $('[data-n-conferir]').textContent = zerados;
            if (palavras.length && !vivos.length && zerados) conferir.open = true;
        }
        const mostra = Math.min(limite, vivos.length);
        $('[data-posicao]').textContent = vivos.length
            ? (mostra < vivos.length ? mostra + ' de ' : '') + conta(vivos.length, 'produto', 'produtos') : '';
        const mais = $('[data-mais-fila]');
        mais.hidden = mostra >= vivos.length;
        mais.textContent = 'Mostrar mais ' + Math.min(PASSO, vivos.length - mostra);
        $('[data-sem-resultado]').hidden = vivos.length + zerados > 0;
        $$('[data-pdv-filtro]').forEach((b) => b.setAttribute('aria-pressed', String(Number(b.dataset.pdvFiltro) === pdv)));
        cards.forEach(rotular);
        try { sessionStorage.setItem(GUARDA, JSON.stringify({ pdv: pdv, ordem: ordem.value, busca: busca.value, limite: limite })); } catch (e) { /* sem storage */ }
        barra();
    }
    function rotular(card) {
        const b = $('[data-ativar]', card);
        if (!b) return;
        const l = escolhidas(card);
        const pode = visiveis(card).some((x) => x.dataset.pct);
        b.hidden = !pode;
        $('.mg-marca', card).hidden = !pode;
        b.disabled = !l.length;
        b.textContent = !l.length ? 'Marque um mercadinho' : l.length === 1 ? 'Ativar no TouchPay' : 'Ativar nos ' + l.length + ' mercadinhos';
    }
    const dados = (card) => escolhidas(card).map((l) => ({
        nome: card.dataset.nome, pdv: Number(l.dataset.pdv), onde: l.dataset.pdvNome, produto: Number(l.dataset.produto),
        pct: Number(l.dataset.pct), preco: Number(l.dataset.preco), por: Number(l.dataset.por), custo: Number(l.dataset.custo),
        fim: l.dataset.fim, estoque: Number(l.dataset.estoque),
    }));

    function ativar(itens) {
        const zero = itens.filter((i) => i.estoque <= 0).length;
        const ruim = itens.filter((i) => i.por < i.custo).length;
        perguntar(itens.length === 1 ? 'Ativar esta promoção?' : 'Ativar ' + itens.length + ' promoções?',
            '<p data-placar>O preço normal volta sozinho quando cada uma termina. Depois de ativada, só dá para encerrar no painel do TouchPay.</p>'
            + (ruim ? '<p class="sp-alerta">' + conta(ruim, 'fica', 'ficam') + ' abaixo do custo.</p>' : '')
            + (zero ? '<p class="sp-alerta">' + conta(zero, 'está', 'estão') + ' com estoque zero no app. Confira a prateleira.</p>' : '')
            + previa(itens, (i) => '<span>' + esc(i.onde) + ' · −' + i.pct + '% · <s>' + reais(i.preco) + '</s> <b>' + reais(i.por) + '</b></span>'
                + '<span>' + (i.fim === raiz.dataset.hoje ? 'Só hoje, ' + dm(i.fim) : 'De ' + dm(raiz.dataset.hoje) + ' a ' + dm(i.fim) + ', a validade')
                + ' · ' + Math.round((i.por - i.custo) * 100 / i.custo) + '% sobre o custo</span>'),
            itens.length === 1 ? 'Ativar no TouchPay' : 'Ativar as ' + itens.length,
            () => mandar(itens, '/api/promocao/criar',
                (i) => ({ pdv: i.pdv, produto: i.produto, percentual: i.pct, inicio: raiz.dataset.hoje, fim: i.fim, visto_preco: i.preco }), 'Ativada', '“No ar”'));
    }

    function descartar(card) {
        const itens = visiveis(card).map((l) => ({ pdv: Number(l.dataset.pdv), produto: Number(l.dataset.produto) }));
        const onde = visiveis(card).map((l) => l.dataset.pdvNome).join(' · ');
        perguntar('Descartar a sugestão?', '<p><b>' + esc(card.dataset.nome) + '</b><br>' + esc(onde) + '</p><p>Sai da fila por ' + raiz.dataset.pausa + ' dias e volta em ' + raiz.dataset.volta
            + '. Se a validade mudar, volta antes; se vencer, aparece em vencidos. O preço não muda.</p>', 'Descartar', async () => {
            sim.disabled = true;
            try {
                await postar('/api/promocao/descartar', { itens: itens });
                dialogo.close();
                const nota = document.createElement('div');
                nota.className = 'sp-saiu';
                nota.setAttribute('role', 'status');
                nota.innerHTML = '<span>' + esc(card.dataset.nome) + ' volta em ' + raiz.dataset.volta + '.</span><button type="button" class="vt-link">Desfazer</button>';
                const artigo = card.firstElementChild;
                const marca = $('[data-marcar]', card);
                if (marca) marca.checked = false;
                artigo.replaceWith(nota);
                barra();
                nota.lastChild.focus({ preventScroll: true });
                nota.lastChild.addEventListener('click', async (ev) => {
                    ev.target.disabled = true;
                    try { await postar('/api/promocao/descartar', { itens: itens, devolver: true }); nota.replaceWith(artigo); } catch (e) { ev.target.disabled = false; nota.firstChild.textContent = 'Não deu para desfazer. Tente de novo.'; }
                });
            } catch (e) { corpo.insertAdjacentHTML('beforeend', '<p class="sp-alerta">' + esc(e.respondeu ? e.message : 'Sem resposta. Tente de novo.') + '</p>'); }
            sim.disabled = false;
        });
    }

    /* ---------------- vencidos ---------------- */
    const painel = document.getElementById('pm-vencidos');
    const abrir = $('[data-abrir-vencidos]');
    function mostrarVencidos(sim) {
        if (!painel) return;
        painel.hidden = !sim;
        abrir.setAttribute('aria-expanded', String(sim));
        abrir.textContent = sim ? 'Fechar' : 'Retirar';
        if (!sim) $$('[data-retirar]').forEach((c) => { c.checked = false; });
        barra();
    }
    const vencidos = () => $$('[data-vencido]').filter((l) => $('[data-retirar]', l).checked).map((l) => ({
        nome: l.closest('[data-nome]').dataset.nome, pdv: Number(l.dataset.pdv), onde: l.dataset.pdvNome, produto: Number(l.dataset.produto),
        codigo: l.dataset.codigo, qtd: Number(l.dataset.qtd), valor: l.dataset.valor === '' ? null : Number(l.dataset.valor),
    }));
    const soma = (itens) => itens.reduce((t, i) => t + (i.valor || 0), 0);

    function retirar(itens) {
        const sem = itens.filter((i) => i.valor === null).length;
        const un = itens.reduce((t, i) => t + i.qtd, 0);
        perguntar('Zerar o estoque?',
            '<dl class="sp-previa"><dt>Itens</dt><dd>' + itens.length + '</dd><dt>Unidades</dt><dd>' + String(un).replace('.', ',') + '</dd><dt>Perda, a custo</dt><dd>' + reais(soma(itens))
            + (sem ? ' + ' + sem + ' sem custo' : '') + '</dd></dl><p data-placar>O estoque vai a zero no TouchPay. Não há desfazer por aqui: para voltar atrás, ajuste no Repor.</p>'
            + previa(itens, (i) => '<span>' + esc(i.onde) + ' · ' + String(i.qtd).replace('.', ',') + ' un → 0' + (i.valor === null ? '' : ' · ' + reais(i.valor)) + '</span>'),
            'Já retirei, zerar', () => mandar(itens, '/api/planograma/salvar',
                (i) => ({ pdv: i.pdv, produto_id: i.produto, codigo: i.codigo, estoque: 0, visto: { estoque: i.qtd } }), 'Zerado', 'Repor'));
    }

    /* ---------------- a barra do lote ---------------- */
    const lote = $('[data-lote]');
    const marcados = () => cards.filter((c) => !c.hidden && $('[data-marcar]', c) && $('[data-marcar]', c).checked).flatMap(dados);
    function barra() {
        const v = vencidos();
        const m = v.length ? [] : marcados();
        lote.hidden = !v.length && !m.length;
        raiz.classList.toggle('mg-com-lote', !lote.hidden);
        if (lote.hidden) return;
        $('[data-lote-n]').textContent = v.length ? conta(v.length, 'item', 'itens') + ' · ' + reais(soma(v)) : conta(m.length, 'promoção', 'promoções');
        $('[data-lote-ir]').textContent = v.length ? 'Zerar estoque' : 'Revisar';
    }

    raiz.addEventListener('change', (ev) => {
        const card = ev.target.closest('[data-card]');
        if (ev.target.matches('[data-usar]')) rotular(card);
        if (ev.target.matches('[data-ordem]')) { limite = PASSO; filtrar(); }
        barra();
    });
    if (busca) busca.addEventListener('input', () => { limite = PASSO; filtrar(); });
    raiz.addEventListener('click', async (ev) => {
        const em = (nome) => ev.target.closest('[data-' + nome + ']');
        const card = em('card');
        if (em('ativar')) ativar(dados(card));
        else if (em('descartar')) descartar(card);
        else if (em('abrir-vencidos')) mostrarVencidos(painel.hidden);
        else if (em('marcar-pdv')) {
            // Data estranha nao entra no "todos": ali o certo e corrigir a validade.
            const id = Number(em('marcar-pdv').dataset.marcarPdv);
            const alvo = $$('[data-vencido]').filter((l) => (!id || Number(l.dataset.pdv) === id) && !('estranha' in l.dataset)).map((l) => $('[data-retirar]', l));
            const ligar = alvo.some((c) => !c.checked);
            alvo.forEach((c) => { c.checked = ligar; });
            barra();
        } else if (em('pdv-filtro')) { pdv = Number(em('pdv-filtro').dataset.pdvFiltro); limite = PASSO; filtrar(); }
        else if (em('mais-fila')) { limite += PASSO; filtrar(); }
        else if (em('limpar-fila')) { pdv = 0; busca.value = ''; limite = PASSO; filtrar(); }
        else if (em('lote-limpar')) { $$('[data-retirar], [data-marcar]').forEach((c) => { c.checked = false; }); barra(); }
        else if (em('lote-ir')) { const v = vencidos(); if (v.length) retirar(v); else ativar(marcados()); }
        else if (em('devolver')) {
            const li = em('pausada');
            ev.target.disabled = true;
            try { await postar('/api/promocao/descartar', { itens: [{ pdv: Number(li.dataset.pdv), produto: Number(li.dataset.produto) }], devolver: true }); location.reload(); } catch (e) { ev.target.disabled = false; ev.target.textContent = 'Tentar de novo'; }
        }
    });

    /* Voltar da ficha encontra a fila como estava. */
    if (lista) {
        try {
            const g = JSON.parse(sessionStorage.getItem(GUARDA)) || {};
            pdv = $('[data-pdv-filtro="' + Number(g.pdv) + '"]') ? Number(g.pdv) : 0;
            ordem.value = g.ordem || 'urgencia';
            busca.value = g.busca || '';
            limite = g.limite || PASSO;
        } catch (e) { /* sem storage */ }
        filtrar();
    }
    const peloHash = () => { if (location.hash === '#pv-cartao') mostrarVencidos(true); };
    peloHash();
    window.addEventListener('hashchange', peloHash);
})();
