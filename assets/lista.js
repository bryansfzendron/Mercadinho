/*
 * As listas de gestao (Produtos, Notas e Catalogo) e o voltar das fichas.
 *
 * "Mostrar mais" acrescenta os proximos e anota no endereco quantos estao a
 * vista, entao voltar da ficha devolve a mesma lista no mesmo lugar.
 */
(function (global) {
    'use strict';

    const doc = global.document;
    // Uma lista guardada por tela: "/produtos", "/notas".
    const chave = (caminho) => 'lista:' + caminho;
    const guardar = (v) => { try { global.sessionStorage.setItem(chave(location.pathname), v); } catch (e) { /* sem storage */ } };
    const guardado = (caminho) => { try { return global.sessionStorage.getItem(chave(caminho)); } catch (e) { return null; } };

    /* ---------------- lista ---------------- */
    const lista = doc.querySelector('[data-lista]');
    if (lista) {
        const anotar = () => guardar(location.pathname + location.search);
        anotar();

        // Ir para o endereco em que ja se esta so rola ate a ancora: a pagina nao
        // recarrega, e o esqueleto ficaria na tela para sempre.
        const carregando = (destino) => { if (destino.split('#')[0] === location.href.split('#')[0]) return; lista.classList.add('pr-carregando'); lista.setAttribute('aria-busy', 'true'); };
        const destino = (f) => f.action.split('#')[0] + '?' + new URLSearchParams(new FormData(f));
        lista.addEventListener('submit', (ev) => { if (ev.target.method === 'get' && !ev.defaultPrevented) carregando(destino(ev.target)); });
        // O campo de escolha envia com form.submit(), que nao dispara "submit".
        lista.addEventListener('change', (ev) => {
            if (ev.target.closest('.vf-escolha') && ev.target.form && ev.target.form.method === 'get') carregando(destino(ev.target.form));
        });
        lista.addEventListener('click', (ev) => {
            const a = ev.target.closest('.pr-chips a, .gs-abas a');
            if (a && !ev.ctrlKey && !ev.metaKey && !ev.shiftKey) carregando(a.href);
        });
        global.addEventListener('pageshow', (ev) => {
            if (ev.persisted && lista.classList.contains('pr-carregando')) location.reload();
        });

        const mostrarAtivo = () => {
            const ativo = lista.querySelector('.pr-chips [aria-current]');
            if (ativo) ativo.parentElement.scrollLeft = ativo.offsetLeft - 16;
        };
        mostrarAtivo();

        /* Busca ao digitar: troca so o [data-resultado] pelo da pagina nova. */
        const vivo = lista.querySelector('form[data-ao-vivo]');
        if (vivo) {
            const campo = vivo.elements.q;
            const limpar = vivo.querySelector('[data-limpar]');
            let espera = 0;
            let pedido = null;
            let feita = campo.value.trim();
            const buscar = async () => {
                clearTimeout(espera);
                const termo = campo.value.trim();
                if (termo === feita) return;
                feita = termo;
                if (pedido) pedido.abort();
                const este = pedido = new AbortController();
                const url = new URL(vivo.action);
                new FormData(vivo).forEach((v, n) => { if (String(v).trim() !== '') url.searchParams.set(n, String(v).trim()); });
                lista.classList.add('pr-carregando');
                lista.setAttribute('aria-busy', 'true');
                try {
                    const r = await fetch(url, { signal: este.signal });
                    const nova = new DOMParser().parseFromString(await r.text(), 'text/html').querySelector('[data-resultado]');
                    if (!r.ok || !nova) throw new Error('HTTP ' + r.status);
                    if (este !== pedido) return;
                    const velha = lista.querySelector('[data-resultado]');
                    velha.replaceWith(doc.adoptNode(nova));
                    history.replaceState(history.state, '', url);
                    anotar();
                    mostrarAtivo();
                    if (nova.getBoundingClientRect().top < 0) nova.scrollIntoView();
                } catch (e) {
                    if (e.name === 'AbortError') return;
                    location.href = url; // sem o miolo novo, a pagina inteira diz o que houve
                    return;
                }
                lista.classList.remove('pr-carregando');
                lista.removeAttribute('aria-busy');
            };
            campo.addEventListener('input', () => {
                limpar.hidden = campo.value === '';
                clearTimeout(espera);
                espera = setTimeout(buscar, 300);
            });
            vivo.addEventListener('submit', (ev) => { ev.preventDefault(); campo.blur(); buscar(); });
            limpar.addEventListener('click', () => { campo.value = ''; limpar.hidden = true; campo.focus(); buscar(); });
        }

        lista.addEventListener('click', async (ev) => {
            const botao = ev.target.closest('[data-mais] a');
            if (!botao || ev.ctrlKey || ev.metaKey || ev.shiftKey) return;
            ev.preventDefault();
            if (botao.dataset.indo) return;
            botao.dataset.indo = '1';
            const texto = botao.textContent;
            botao.textContent = 'Carregando…';
            try {
                const r = await fetch(botao.href);
                if (!r.ok) throw new Error('HTTP ' + r.status);
                const nova = new DOMParser().parseFromString(await r.text(), 'text/html');
                const ul = lista.querySelector('.pr-lista');
                const vindos = nova.querySelectorAll('.pr-lista > li');
                if (!vindos.length) throw new Error('sem lista');
                const tinha = ul.children.length;
                Array.prototype.slice.call(vindos, tinha).forEach((li) => ul.appendChild(doc.adoptNode(li)));
                history.replaceState(history.state, '', botao.href);
                anotar();
                lista.querySelector('[data-mais]').replaceWith(doc.adoptNode(nova.querySelector('[data-mais]')));
                const primeiro = ul.children[tinha];
                const alvo = primeiro && primeiro.querySelector('a, button, summary');
                if (alvo) alvo.focus({ preventScroll: true });
            } catch (e) {
                delete botao.dataset.indo;
                botao.textContent = 'Não deu para carregar. Tentar de novo';
                botao.title = texto;
            }
        });
    }

    /* ---------------- voltar da ficha ---------------- */
    const voltar = doc.querySelector('[data-voltar]');
    if (!voltar) return;
    const base = voltar.getAttribute('href');
    const anterior = guardado(base);
    if (anterior) voltar.href = anterior;
    voltar.addEventListener('click', (ev) => {
        // Veio direto da lista: voltar de verdade devolve tambem a rolagem.
        const veio = doc.referrer ? new URL(doc.referrer) : null;
        if (veio && veio.origin === location.origin && veio.pathname === base && history.length > 1
            && !ev.ctrlKey && !ev.metaKey && !ev.shiftKey) {
            ev.preventDefault();
            history.back();
        }
    });
})(window);
