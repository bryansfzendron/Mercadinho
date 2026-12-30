/*
 * A ficha do produto (a lista e o voltar moram em lista.js).
 *
 * Ajustar o preco e o estoque minimo. Nada e gravado sem o botao de
 * salvar, e cada loja vai pelo mesmo endpoint do Repor e das Margens
 * (/api/planograma/salvar), com o valor visto como guarda: se alguem mexeu
 * antes, o servidor recusa em vez de passar por cima.
 */
(function (global) {
    'use strict';

    const doc = global.document;
    const ficha = doc.querySelector('[data-ficha]');
    if (!ficha) return;

    const moeda = (v) => 'R$\u00a0' + v.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const vezes = (v) => v.toFixed(2).replace('.', ',') + '×';
    const centavos = (v) => Math.round(v * 100) / 100;
    function numero(t) {
        t = String(t).trim().replace(/[^0-9,.]/g, '');
        if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
        const n = parseFloat(t);
        return isFinite(n) ? n : null;
    }

    /** Grava um campo numa loja. Devolve null se deu certo, ou o que dizer. */
    async function gravar(alvo, campo, valor, visto) {
        const meta = doc.querySelector('meta[name="csrf"]');
        try {
            const r = await fetch('/api/planograma/salvar', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': meta ? meta.content : '' },
                body: JSON.stringify({
                    pdv: Number(alvo.dataset.pdv),
                    produto_id: Number(alvo.dataset.produto),
                    codigo: alvo.dataset.codigo,
                    descricao: alvo.dataset.descricao,
                    [campo]: valor,
                    visto: { [campo]: visto },
                }),
            });
            const d = await Resposta.ler(r);
            if (r.status === 409 && d.conflito) return 'alguém mexeu antes; nada foi salvo. Recarregue a página';
            return !r.ok || d.ok === false ? (d.erro || 'o TouchPay recusou') : null;
        } catch (e) {
            return (e && e.http && e.message) || 'sem resposta do TouchPay; recarregue para conferir se salvou';
        }
    }

    const ajuste = ficha.querySelector('[data-ajuste]');
    if (ajuste) {
        const custo = Number(ajuste.dataset.custo);
        const abrir = ajuste.querySelector('[data-abrir]');
        const painel = ajuste.querySelector('[data-painel-ajuste]');
        const cFator = painel.querySelector('[data-fator]');
        const cPreco = painel.querySelector('[data-preco]');
        const conta = painel.querySelector('[data-conta]');
        const aviso = painel.querySelector('[data-aviso]');
        const salvar = painel.querySelector('[type="submit"]');
        const lojas = Array.prototype.slice.call(painel.querySelectorAll('[data-loja]'));
        let gravando = false;
        // Abrir nao e pedir mudanca: so vale depois de digitar um fator ou preco.
        let mexeu = false;

        const novo = () => { const p = numero(cPreco.value); return p > 0 ? centavos(p) : null; };
        const mudam = () => lojas.filter((l) => mexeu && l.querySelector('input').checked && novo() !== null && novo() !== Number(l.dataset.atual));

        function desenhar(peloPreco) {
            const p = novo();
            if (p === null) {
                conta.textContent = 'Informe um fator ou um preço maior que zero.';
            } else {
                const lucro = centavos(p - custo);
                conta.textContent = (peloPreco
                    ? moeda(p) + ' ÷ custo ' + moeda(custo) + ' = ' + vezes(p / custo)
                    : 'custo ' + moeda(custo) + ' × ' + cFator.value.trim() + ' = ' + moeda(p))
                    + ' · ' + (lucro >= 0 ? 'lucro' : 'prejuízo') + ' de ' + moeda(Math.abs(lucro)) + ' por unidade';
            }
            lojas.forEach((l) => {
                const de = Number(l.dataset.atual);
                const vai = mexeu && l.querySelector('input').checked && p !== null && p !== de;
                l.querySelector('[data-troca]').textContent = moeda(de) + (vai ? ' → ' + moeda(p) : (mexeu ? ' (não muda)' : ''));
            });
            if (salvar) {
                const n = mudam().length;
                salvar.disabled = gravando || !n;
                salvar.textContent = 'Salvar novo preço' + (n ? ' em ' + n + (n > 1 ? ' lojas' : ' loja') : '');
            }
        }
        function iniciar() {
            mexeu = false;
            const base = lojas.length ? Math.min.apply(null, lojas.map((l) => Number(l.dataset.atual))) : centavos(custo * 2);
            cPreco.value = base.toFixed(2).replace('.', ',');
            cFator.value = (base / custo).toFixed(2).replace('.', ',');
            lojas.forEach((l) => { l.querySelector('input').checked = true; });
            desenhar(true);
        }
        const mostrar = (sim) => { painel.hidden = !sim; abrir.hidden = sim; };

        abrir.addEventListener('click', () => { if (aviso) aviso.textContent = ''; iniciar(); mostrar(true); cFator.focus(); cFator.select(); });
        painel.querySelector('[data-cancelar]').addEventListener('click', () => { mostrar(false); abrir.focus(); });
        cFator.addEventListener('input', () => {
            mexeu = true;
            const f = numero(cFator.value);
            cPreco.value = f > 0 ? centavos(custo * f).toFixed(2).replace('.', ',') : '';
            desenhar(false);
        });
        cPreco.addEventListener('input', () => {
            mexeu = true;
            const p = novo();
            cFator.value = p ? (p / custo).toFixed(2).replace('.', ',') : '';
            desenhar(true);
        });
        lojas.forEach((l) => l.addEventListener('change', () => desenhar(true)));

        painel.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const alvos = mudam();
            const p = novo();
            if (!salvar || gravando || !alvos.length) return;
            gravando = true;
            // O preco que vai e o que esta escrito na hora do toque.
            const campos = Array.prototype.slice.call(painel.querySelectorAll('input, button'));
            campos.forEach((c) => { c.disabled = true; });
            const falhas = [];
            let feitas = 0;
            for (const l of alvos) {
                const nome = l.querySelector('b').textContent;
                aviso.textContent = 'Gravando em ' + nome + '…';
                const erro = await gravar(l, 'preco', p, Number(l.dataset.atual));
                if (erro) { falhas.push(nome + ': ' + erro + '.'); continue; }
                feitas++;
                l.dataset.atual = p.toFixed(2);
            }
            gravando = false;
            campos.forEach((c) => { c.disabled = false; });
            if (!falhas.length) { location.reload(); return; }
            aviso.textContent = (feitas ? 'Salvo em ' + feitas + ' de ' + alvos.length + '. ' : 'Nada foi salvo. ') + falhas.join(' ');
            desenhar(true);
        });
    }

    ficha.querySelectorAll('[data-minimo]').forEach((f) => {
        const campo = f.querySelector('input');
        const caixa = f.querySelector('.pr-minimo-campo');
        const editar = f.querySelector('[data-editar]');
        const aviso = f.querySelector('[data-aviso]');
        const mostrar = (sim) => { caixa.hidden = !sim; editar.hidden = sim; };
        editar.addEventListener('click', () => {
            campo.value = f.dataset.atual.replace('.', ',');
            aviso.textContent = '';
            mostrar(true);
            campo.focus();
            campo.select();
        });
        f.querySelector('[data-desistir]').addEventListener('click', () => { mostrar(false); editar.focus(); });
        f.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const v = numero(campo.value);
            const atual = Number(f.dataset.atual);
            if (v === null) { aviso.textContent = 'Informe um número, de zero para cima.'; return; }
            if (v === atual) { mostrar(false); return; }
            const botoes = f.querySelectorAll('button, input');
            botoes.forEach((b) => { b.disabled = true; });
            aviso.textContent = 'Gravando…';
            const erro = await gravar(f, 'critico', v, atual);
            botoes.forEach((b) => { b.disabled = false; });
            if (erro) { aviso.textContent = 'Não salvou: ' + erro + '.'; return; }
            location.reload();
        });
    });
})(window);
