/* Vendas: ler o grafico com o dedo ou as setas, e as datas da gaveta de filtros. */
(function () {
    'use strict';

    const grafico = document.querySelector('[data-barras]');
    if (grafico) {
        const barras = Array.from(grafico.children);
        const leitura = document.querySelector('[data-leitura]');
        let atual = barras.length - 1;
        const ler = (i) => {
            atual = Math.max(0, Math.min(barras.length - 1, i));
            barras.forEach((b, n) => b.classList.toggle('vd-lida', n === atual));
            const valor = document.createElement('b');
            valor.textContent = barras[atual].dataset.v;
            leitura.replaceChildren(barras[atual].dataset.t + ': ', valor);
        };
        const ponto = (ev) => {
            const r = grafico.getBoundingClientRect();
            ler(Math.floor((ev.clientX - r.left) / r.width * barras.length));
        };
        grafico.addEventListener('pointerdown', ponto);
        grafico.addEventListener('pointermove', ponto);
        grafico.addEventListener('keydown', (ev) => {
            const passo = { ArrowLeft: -1, ArrowRight: 1 }[ev.key];
            if (passo) { ev.preventDefault(); ler(atual + passo); }
        });
    }

    // A busca filtra sem recarregar: abas, periodos e filtros levam o que esta escrito agora.
    const busca = document.querySelector('.vd [name=q]');
    if (busca) {
        document.querySelectorAll('.vd a[href^="/vendas"]').forEach((a) => {
            if (a.closest('[data-resultado]')) { return; }
            a.addEventListener('click', () => {
                const u = new URL(a.href);
                if (busca.value.trim()) { u.searchParams.set('q', busca.value.trim()); } else { u.searchParams.delete('q'); }
                a.href = u;
            });
        });
        document.querySelectorAll('.vd form').forEach((f) => f.addEventListener('formdata', (ev) => ev.formData.set('q', busca.value.trim())));
    }

    // Mexeu nas datas: vale o que foi digitado, e nao mais o atalho.
    document.querySelectorAll('[data-data]').forEach((c) => c.addEventListener('change', () => { c.form.querySelector('[data-periodo]').value = 'datas'; }));
})();
