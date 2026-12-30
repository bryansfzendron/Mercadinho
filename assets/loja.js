/*
 * A entrada da Loja: o resumo de Promocoes, que depende do TouchPay e chega
 * depois da tela, e o link da lojinha para mandar ou copiar.
 */
(function () {
    'use strict';
    const tela = document.querySelector('[data-loja]');
    if (!tela) return;

    const area = tela.querySelector('[data-area="promocoes"]');
    fetch('/api/loja/promocoes')
        .then((r) => { if (!r.ok) throw new Error(); return r.json(); })
        .then((d) => {
            const partes = [];
            if (d.pedem > 0) partes.push(d.pedem + (d.pedem === 1 ? ' pede promoção' : ' pedem promoção'));
            if (d.no_ar > 0) partes.push(d.no_ar + ' no ar');
            if (partes.length) area.querySelector('small').textContent = partes.join(', ');
            if (d.pedem > 0) {
                const selo = document.createElement('span');
                selo.className = 'lo-selo lo-pede';
                selo.setAttribute('aria-hidden', 'true');
                selo.textContent = d.pedem;
                area.querySelector('.lo-alto').append(selo);
            }
        })
        .catch(() => {}); // sem resposta fica a descricao

    // Sem compartilhamento nativo, o proprio link abre o WhatsApp.
    const mandar = tela.querySelector('[data-compartilhar]');
    if (mandar && navigator.share) mandar.addEventListener('click', (ev) => {
        ev.preventDefault();
        navigator.share({ title: 'Lojinha da empresa', url: mandar.dataset.compartilhar }).catch(() => {});
    });
    const copiar = tela.querySelector('[data-copiar]');
    if (copiar) copiar.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(copiar.dataset.copiar); copiar.textContent = 'Link copiado'; }
        catch (e) { copiar.textContent = copiar.dataset.copiar; }
        setTimeout(() => { copiar.textContent = 'Copiar link'; }, 2500);
    });
})();
