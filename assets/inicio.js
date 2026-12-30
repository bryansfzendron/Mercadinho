/*
 * A tela Inicio. Nenhum numero e calculado nem formatado aqui: o PHP manda
 * tudo pronto e este arquivo so escolhe o que aparece.
 *
 *  - o menu do avatar (em todas as telas do tema claro);
 *  - Hoje / Semana / Mes no cartao de vendas;
 *  - tocar numa barra dos sete dias mostra o valor dela;
 *  - tocar no total do mes mostra o valor inteiro;
 *  - trocar de ponto de venda esmaece os numeros ate a pagina nova chegar.
 */
(function (global) {
    'use strict';

    const doc = global.document;
    // Botao e div, e nao <details>: o movimento.js anima a altura de todo
    // <details>, e aqui o menu flutua fora do cabecalho.
    const avatar = doc.getElementById('gs-avatar');
    const menu = doc.getElementById('gs-menu');
    if (avatar && menu) {
        const abrir = (sim) => { menu.hidden = !sim; avatar.setAttribute('aria-expanded', sim ? 'true' : 'false'); };
        avatar.addEventListener('click', () => abrir(menu.hidden));
        doc.addEventListener('click', (ev) => {
            if (!menu.hidden && !menu.contains(ev.target) && !avatar.contains(ev.target)) abrir(false);
        });
        doc.addEventListener('keydown', (ev) => {
            if (ev.key === 'Escape' && !menu.hidden) { abrir(false); avatar.focus(); }
        });
    }

    const tela = doc.querySelector('[data-gestao]');
    if (!tela) return;

    const todos = (sel) => Array.prototype.slice.call(tela.querySelectorAll(sel));
    const marcar = (botoes, qual) => botoes.forEach((b) => b.setAttribute('aria-pressed', b === qual ? 'true' : 'false'));

    const abas = todos('[data-aba]');
    abas.forEach((aba) => aba.addEventListener('click', () => {
        marcar(abas, aba);
        todos('[data-corpo]').forEach((c) => { c.hidden = c.dataset.corpo !== aba.dataset.aba; });
    }));

    const barras = todos('.gs-barras button');
    const escolhido = tela.querySelector('[data-dia-escolhido]');
    barras.forEach((barra) => barra.addEventListener('click', () => {
        marcar(barras, barra);
        escolhido.querySelector('span').textContent = barra.dataset.dia;
        escolhido.querySelector('b').textContent = barra.dataset.moeda;
    }));

    todos('[data-inteiro]').forEach((b) => b.addEventListener('click', () => b.classList.toggle('gs-inteiro')));

    // O campo envia o formulario com form.submit(), que nao dispara "submit":
    // quem avisa e o change do select.
    const filtro = tela.querySelector('[data-trocar-pdv]');
    const carregando = (sim) => { tela.classList.toggle('gs-carregando', sim); tela.setAttribute('aria-busy', sim ? 'true' : 'false'); };
    if (filtro) {
        filtro.addEventListener('change', () => {
            const s = filtro.querySelector('select');
            filtro.querySelector('.vf-texto').textContent = s.options[s.selectedIndex].text;
            carregando(true);
        });
        // Voltar pelo navegador devolve a pagina guardada, ainda esmaecida e
        // com o PDV trocado no campo: busca de novo.
        global.addEventListener('pageshow', (ev) => {
            if (ev.persisted && tela.classList.contains('gs-carregando')) global.location.reload();
        });
    }
})(window);
