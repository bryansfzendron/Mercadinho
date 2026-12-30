/*
 * A fila do Repor: o bipe abre a ficha, e o − / + ajusta a quantidade que o
 * "Repor" leva junto. Nada e gravado aqui.
 */
(function () {
    'use strict';

    const raiz = document.querySelector('.rp[data-lista]');
    if (!raiz) return;

    const bipar = raiz.querySelector('[data-bipar]');
    if (bipar) {
        bipar.querySelector('[data-camera]').addEventListener('click', () => Camera.folha((codigo) => {
            location.href = '/planograma/ficha?codigo=' + encodeURIComponent(codigo);
        }));
    }

    // Na lista inteira: a busca e o "Mostrar mais" trocam os cards.
    raiz.addEventListener('click', (ev) => {
        const b = ev.target.closest('[data-passo]');
        if (!b) return;
        const caixa = b.parentElement;
        const ir = caixa.querySelector('[data-repor]');
        const url = new URL(ir.href);
        const n = Math.max(1, Number(url.searchParams.get('entrada')) + Number(b.dataset.passo));
        url.searchParams.set('entrada', n);
        ir.href = url.pathname + url.search;
        ir.querySelector('b').textContent = n;
        ir.setAttribute('aria-label', ir.getAttribute('aria-label').replace(/^Repor \d+/, 'Repor ' + n));
        caixa.querySelector('[data-passo="-1"]').disabled = n <= 1;
    });

    // Voltou da ficha pelo cache do navegador depois de gravar: a fila daqui
    // ainda mostraria o que acabou de ser reposto.
    window.addEventListener('pageshow', (ev) => {
        let mudou = false;
        try { mudou = sessionStorage.getItem('repor:mudou') === '1'; sessionStorage.removeItem('repor:mudou'); } catch (e) { /* sem storage */ }
        if (ev.persisted && mudou) location.reload();
    });
})();
