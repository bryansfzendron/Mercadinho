/* A gestao da lojinha: confirmar antes de gravar, copiar, revelar telefone e a lista de produtos. */
(function () {
    'use strict';
    const $ = (s, r) => (r || document).querySelector(s);
    const copiar = async (botao, texto) => {
        const antes = botao.dataset.antes || (botao.dataset.antes = botao.textContent);
        try { await navigator.clipboard.writeText(texto); botao.textContent = 'Copiado'; } catch (e) { botao.textContent = 'Não deu para copiar'; }
        setTimeout(() => { botao.textContent = antes; }, 2000);
    };

    document.addEventListener('submit', (ev) => {
        const b = ev.submitter;
        const pergunta = (b && b.dataset.confirma) || ev.target.dataset.confirma;
        if (pergunta && !confirm(pergunta)) { ev.preventDefault(); return; }
        if (b && b.dataset.para) ev.target.elements.para.value = b.dataset.para;
    });

    document.addEventListener('click', (ev) => {
        const b = ev.target.closest('[data-copiar], [data-compartilhar], [data-fone]');
        if (!b) return;
        if (b.dataset.copiar) copiar(b, b.dataset.copiar);
        if (b.dataset.compartilhar && navigator.share) {
            ev.preventDefault();
            navigator.share({ title: 'Lojinha da empresa', url: b.dataset.compartilhar }).catch(() => { /* fechou sem escolher */ });
        }
        if (b.dataset.fone) {
            const alvo = b.previousElementSibling;
            const visivel = b.textContent === 'Esconder';
            if (!visivel) b.dataset.mascara = alvo.textContent;
            alvo.textContent = visivel ? b.dataset.mascara : b.dataset.fone;
            b.textContent = visivel ? 'Mostrar' : 'Esconder';
        }
    });

    /* Pagamentos: o codigo de teste sai do que esta escrito, sem salvar. */
    const pix = $('#lg-pix');
    if (pix) {
        const caixa = $('#lg-teste');
        let codigo = '';
        $('#lg-testar').addEventListener('click', async () => {
            const dados = new FormData(pix);
            dados.set('acao', 'pix_testar');
            caixa.hidden = false;
            caixa.lastElementChild.hidden = true;
            try {
                const r = await (await fetch('/lojinha', { method: 'POST', body: dados })).json();
                codigo = r.codigo || '';
                caixa.firstElementChild.textContent = r.erro || 'Código de R$ 1,00 pronto. Cole no app do banco em Pix Copia e Cola e confira o valor e o recebedor. Não precisa confirmar.';
                caixa.lastElementChild.hidden = !codigo;
            } catch (e) { caixa.firstElementChild.textContent = 'Não deu para gerar agora. Tente de novo.'; }
        });
        caixa.lastElementChild.addEventListener('click', () => copiar(caixa.lastElementChild, codigo));
        // Mexeu nos campos: o codigo de antes nao vale mais.
        pix.addEventListener('input', () => { caixa.hidden = true; codigo = ''; });
    }

    /* Produtos: filtrar so esconde a linha; o que foi alterado continua indo no Salvar. */
    const form = $('#lg-itens');
    if (!form) return;
    const linhas = Array.from(form.querySelectorAll('.lg-produtos > li'));
    const campo = $('#lg-q');
    const chips = Array.from(document.querySelectorAll('#lg-filtros a'));
    const nada = $('#lg-nada');
    const barra = $('#lg-salvar');
    let situacao = '';
    const limpo = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().replace(/[^A-Z0-9 ]+/g, ' ').trim();
    const filtrar = () => {
        const partes = limpo(campo.value).split(/\s+/).filter(Boolean);
        let n = 0;
        linhas.forEach((li) => {
            const ok = (!situacao || (situacao === 'repetido' ? 'repetido' in li.dataset : li.dataset.situacao === situacao)) && partes.every((p) => li.dataset.busca.includes(p));
            li.hidden = !ok;
            n += ok ? 1 : 0;
        });
        chips.forEach((a) => (a.dataset.situacao === situacao ? a.setAttribute('aria-current', 'true') : a.removeAttribute('aria-current')));
        nada.hidden = n > 0;
        linhas[0].parentElement.hidden = n === 0;
    };
    const ir = (s) => { situacao = s; filtrar(); };
    campo.addEventListener('input', filtrar);
    campo.addEventListener('keydown', (ev) => { if (ev.key === 'Enter') { ev.preventDefault(); campo.blur(); } });
    chips.forEach((a) => a.addEventListener('click', (ev) => { ev.preventDefault(); ir(a.dataset.situacao); }));
    document.querySelectorAll('[data-ir]').forEach((b) => b.addEventListener('click', () => { campo.value = ''; ir(b.dataset.ir); }));
    nada.querySelector('button').addEventListener('click', () => { campo.value = ''; ir(''); });

    const mudou = (li) => Array.from(li.querySelectorAll('input')).some((i) => (i.type === 'checkbox' ? i.checked !== i.defaultChecked
        : (i.type === 'file' ? i.files.length > 0 : i.type !== 'hidden' && i.value !== i.defaultValue)));
    const contar = () => {
        const n = linhas.filter((li) => { const m = mudou(li); li.querySelector('.lg-mudou').hidden = !m; return m; }).length;
        barra.hidden = !n;
        barra.firstElementChild.textContent = n === 1 ? '1 produto alterado' : n + ' produtos alterados';
        return n;
    };
    let salvando = false;
    form.addEventListener('input', contar);
    form.addEventListener('change', (ev) => {
        contar();
        const f = ev.target.type === 'file' && ev.target.files[0];
        if (!f) return;
        const caixa = ev.target.closest('li').querySelector('.pr-foto');
        const im = caixa.querySelector('img') || caixa.appendChild(document.createElement('img'));
        im.alt = '';
        im.src = URL.createObjectURL(f);
    });
    // So vai o que mudou: o resto nao pode sobrescrever o que outra tela gravou.
    form.addEventListener('submit', () => {
        salvando = true;
        linhas.forEach((li) => { if (!mudou(li)) li.querySelectorAll('input').forEach((i) => { i.disabled = true; }); });
    });
    window.addEventListener('pageshow', () => { salvando = false; linhas.forEach((li) => li.querySelectorAll('input').forEach((i) => { i.disabled = false; })); contar(); });
    window.addEventListener('beforeunload', (ev) => { if (!salvando && contar()) ev.preventDefault(); });
})();
