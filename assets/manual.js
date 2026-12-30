/*
 * Nota manual: preencher, revisar e so entao salvar.
 *
 * O servidor recebe os mesmos campos de sempre. Aqui moram a conferencia de
 * cada campo, o rascunho no aparelho, o desfazer e o resumo antes de gravar.
 */
(function (global) {
    'use strict';

    const doc = global.document;
    const $ = (id) => doc.getElementById(id);
    const form = $('form-manual');
    if (!form) return;
    const itens = $('itens');
    const campo = (nome) => form.elements[nome];

    /* ---------------- numeros ---------------- */
    // Mesma leitura do num_br() do servidor: com virgula, o ponto e milhar.
    function num(v) {
        v = String(v || '').replace(/[^\d.,-]/g, '');
        if (v.includes(',')) v = v.replace(/\./g, '').replace(',', '.');
        const f = parseFloat(v);
        return isFinite(f) ? f : 0;
    }
    // Arredonda como o round() do PHP: 1,005 vira 1,01.
    const centavos = (v) => Number(Math.round(Number(v.toFixed(7) + 'e2')) + 'e-2');
    const reais = (v) => 'R$ ' + v.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const decimal = (v, min) => {
        const [i, d = ''] = String(Math.round(v * 1e4) / 1e4).split('.');
        const casas = d.padEnd(min, '0');
        return i + (casas ? ',' + casas : '');
    };
    const so = (v) => String(v || '').replace(/\D/g, '');
    const normal = (v) => String(v || '').toUpperCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/\s+/g, ' ').trim();

    function cnpjValido(v) {
        const d = so(v);
        if (d.length !== 14 || /^(\d)\1+$/.test(d)) return false;
        const digito = (n) => {
            let peso = n - 7;
            let soma = 0;
            for (let i = 0; i < n; i++) { soma += d[i] * peso--; if (peso < 2) peso = 9; }
            return soma % 11 < 2 ? 0 : 11 - soma % 11;
        };
        return digito(12) === Number(d[12]) && digito(13) === Number(d[13]);
    }

    /* ---------------- o que falta em cada campo ---------------- */
    function falta(input, texto) {
        const p = input.closest('.mn-campo').querySelector('.mn-falta');
        p.textContent = texto;
        p.hidden = !texto;
        input.setAttribute('aria-invalid', String(!!texto));
        return !texto;
    }

    const linhas = () => Array.from(itens.children);
    const pega = (l, classe) => l.querySelector('.' + classe);
    const vazia = (l) => ['campo-ean', 'campo-desc', 'vu'].every((c) => pega(l, c).value.trim() === '');
    const subtotal = (l) => centavos(num(pega(l, 'qtd').value) * num(pega(l, 'vu').value));

    /** Confere um campo e escreve embaixo dele o que falta. */
    function conferir(input) {
        const v = input.value.trim();
        const l = input.closest('.item-linha');
        if (input === campo('loja_nome')) return falta(input, v ? '' : 'Diga de quem você comprou.');
        if (input === campo('cnpj')) return falta(input, !v || campo('loja_id').value !== '0' || cnpjValido(v) ? '' : 'Este CNPJ não confere. Corrija ou deixe em branco.');
        if (input === campo('emissao')) {
            return falta(input, !v ? 'Informe a data da compra.' : (new Date(v) > new Date(Date.now() + 6e4) ? 'Esta data ainda não chegou.' : ''));
        }
        if (!l) return true;
        if (input.classList.contains('campo-ean')) {
            return falta(input, !v || !Camera.TIPOS.barras.validar(v) ? '' : 'O código tem 8, 12, 13 ou 14 números. Se for um código interno da loja, deixe em branco.');
        }
        // Linha em branco nao vai para a nota: nao ha o que cobrar.
        if (vazia(l) && linhas().length > 1) return falta(input, '');
        if (input.classList.contains('campo-desc')) return falta(input, v ? '' : 'Escreva o nome do produto.');
        if (input.classList.contains('qtd')) return falta(input, num(v) > 0 ? '' : 'Quantidade maior que zero.');
        if (input.classList.contains('vu')) return falta(input, v !== '' && /\d/.test(v) && num(v) >= 0 ? '' : 'Informe quanto custou.');
        return true;
    }

    /* ---------------- itens ---------------- */
    let n = 0;

    function novaLinha(d, antes) {
        const i = n++;
        const nome = (c) => 'name="itens[' + i + '][' + c + ']" id="it' + i + c + '"';
        const div = doc.createElement('section');
        div.className = 'cartao item-linha';
        div.innerHTML =
            '<div class="mn-item-topo"><h3></h3><button type="button" class="vt-link remover">Remover</button></div>' +
            '<div class="mn-campo"><label for="it' + i + 'ean">Código de barras (opcional)</label><div class="mn-bipe">' +
                '<input type="text" ' + nome('ean') + ' class="campo-ean" inputmode="numeric" maxlength="20" placeholder="7891000315507">' +
                '<button type="button" class="botao botao-alt bipar">Bipar</button></div><p class="mn-falta" hidden></p></div>' +
            '<div class="mn-campo"><label for="it' + i + 'descricao">Descrição *</label>' +
                '<input type="text" ' + nome('descricao') + ' class="campo-desc" maxlength="255" placeholder="Ex.: Arroz 5kg">' +
                '<ul class="sugestoes" hidden></ul><p class="mn-dica dica-nome"></p><p class="mn-falta" hidden></p></div>' +
            '<div class="mn-duas">' +
                '<div class="mn-campo"><label for="it' + i + 'quantidade">Quantidade *</label><input type="text" ' + nome('quantidade') + ' class="qtd" inputmode="decimal" value="1"><p class="mn-falta" hidden></p></div>' +
                '<div class="mn-campo"><label for="it' + i + 'unidade">Unidade</label><input type="text" ' + nome('unidade') + ' class="un" value="UN" maxlength="10" list="mn-unidades" autocapitalize="characters"></div>' +
                '<div class="mn-campo"><label for="it' + i + 'valor_unitario">Custo unitário *</label><div class="mn-reais"><span aria-hidden="true">R$</span>' +
                    '<input type="text" ' + nome('valor_unitario') + ' class="vu" inputmode="decimal" placeholder="0,00"></div><p class="mn-falta" hidden></p></div>' +
                '<p class="mn-subtotal">Subtotal<strong>R$ 0,00</strong></p></div>';
        if (d) {
            pega(div, 'campo-ean').value = d.ean || '';
            pega(div, 'campo-desc').value = d.desc || '';
            pega(div, 'qtd').value = d.qtd == null ? '1' : d.qtd;
            pega(div, 'un').value = d.un == null ? 'UN' : d.un;
            pega(div, 'vu').value = d.vu || '';
        }
        pega(div, 'remover').addEventListener('click', () => remover(div));
        pega(div, 'bipar').addEventListener('click', () => Camera.folha((codigo) => {
            const ean = pega(div, 'campo-ean');
            ean.value = codigo;
            ean.dispatchEvent(new Event('change', { bubbles: true }));
        }));
        ['qtd', 'vu'].forEach((c) => pega(div, c).addEventListener('change', (ev) => {
            if (/\d/.test(ev.target.value)) ev.target.value = decimal(num(ev.target.value), c === 'vu' ? 2 : 0);
        }));
        procurarNome(div);
        sugerirPorNome(div);
        itens.insertBefore(div, antes || null);
        return div;
    }

    function mudou() {
        let total = 0;
        linhas().forEach((l, i) => {
            l.querySelector('h3').textContent = 'Item ' + (i + 1);
            pega(l, 'remover').setAttribute('aria-label', 'Remover item ' + (i + 1));
            const s = subtotal(l);
            l.querySelector('.mn-subtotal strong').textContent = reais(s);
            total += s;
        });
        total = centavos(total);
        $('previa').textContent = reais(total);
        guardar();
        return total;
    }

    // Remover some na hora, mas fica a mao por 10 segundos.
    const barraDesfazer = $('mn-desfazer');
    let relogioDesfazer = null;
    function remover(l) {
        if (vazia(l) && linhas().length === 1) return;
        const depois = l.nextElementSibling;
        const nome = pega(l, 'campo-desc').value.trim() || 'Item';
        const vazio = vazia(l);
        l.remove();
        const reposta = linhas().length ? null : novaLinha();
        mudou();
        clearTimeout(relogioDesfazer);
        barraDesfazer.hidden = vazio;
        if (vazio) return;
        barraDesfazer.querySelector('span').textContent = nome + ' removido.';
        barraDesfazer.querySelector('button').onclick = () => {
            itens.insertBefore(l, depois && depois.parentNode === itens ? depois : null);
            if (reposta && reposta.parentNode && vazia(reposta)) reposta.remove();
            barraDesfazer.hidden = true;
            mudou();
        };
        relogioDesfazer = setTimeout(() => { barraDesfazer.hidden = true; }, 10000);
    }

    /*
     * O nome que vem junto com o codigo de barras, linha a linha. A memoria do
     * aparelho responde primeiro e sem rede; o servidor vem por cima, que e
     * ele quem sabe das notas. O que a pessoa escreveu nunca e atropelado.
     */
    function procurarNome(div) {
        const campoEan = pega(div, 'campo-ean');
        const campoDesc = pega(div, 'campo-desc');
        const dica = pega(div, 'dica-nome');
        let jaProcurado = '';
        let veioPronto = '';
        const intocado = () => campoDesc.value === '' || campoDesc.value === veioPronto;
        const por = (nome) => { campoDesc.value = veioPronto = nome; conferir(campoDesc); guardar(); };

        campoEan.addEventListener('change', async () => {
            const codigo = campoEan.value.trim();
            const k = EanNome.chave(codigo);
            if (!k || k === jaProcurado) return;
            jaProcurado = k;
            const guardado = EanNome.local(codigo);
            if (guardado && intocado()) por(guardado);
            else if (intocado()) dica.textContent = 'Procurando o nome…';
            const d = await EanNome.buscar(codigo);
            if (k !== jaProcurado) return;
            if (d && d.nome && intocado()) por(d.nome);
            const ultimo = Number(d && d.ultimo);
            dica.textContent = ultimo > 0 ? 'Você pagou ' + reais(ultimo) + ' na última nota.' : '';
        });
    }

    /** Lista de sugestoes embaixo de um campo; tocar numa delas escolhe. */
    function lista(ul, achados, escolher) {
        ul.innerHTML = '';
        achados.forEach((s) => {
            const li = doc.createElement('li');
            const b = doc.createElement('button');
            b.type = 'button';
            b.innerHTML = '<span class="sugestao-nome"></span><span class="sugestao-meta"></span>';
            b.firstChild.textContent = s.nome;
            b.lastChild.textContent = s.meta;
            // O blur do campo fecha a lista: segurar o foco ate o toque terminar.
            b.addEventListener('mousedown', (ev) => ev.preventDefault());
            b.addEventListener('click', () => { ul.hidden = true; escolher(s); });
            li.appendChild(b);
            ul.appendChild(li);
        });
        ul.hidden = !achados.length;
    }
    /** Fecha quando o foco sai do campo e da lista. */
    const fecharFora = (input, ul) => {
        input.closest('.mn-campo').addEventListener('focusout', (ev) => {
            if (!ul.contains(ev.relatedTarget) && ev.relatedTarget !== input) ul.hidden = true;
        });
        input.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') ul.hidden = true; });
    };

    /** Digitando o nome, os produtos que ja existem aparecem com o codigo. */
    function sugerirPorNome(div) {
        const campoEan = pega(div, 'campo-ean');
        const campoDesc = pega(div, 'campo-desc');
        const ul = div.querySelector('.sugestoes');
        let relogio = null;
        let pedido = null;
        fecharFora(campoDesc, ul);
        campoDesc.addEventListener('input', () => {
            clearTimeout(relogio);
            if (pedido) pedido.abort();
            const q = campoDesc.value.trim();
            if (q.length < 3) { ul.hidden = true; return; }
            relogio = setTimeout(async () => {
                pedido = new AbortController();
                try {
                    const r = await fetch('/api/produtos/sugerir?q=' + encodeURIComponent(q), { signal: pedido.signal });
                    const d = await Resposta.ler(r);
                    if (q !== campoDesc.value.trim() || doc.activeElement !== campoDesc) return;
                    lista(ul, ((d && d.itens) || []).map((s) => ({
                        nome: s.nome, ean: s.ean, meta: s.ean + (s.ultimo ? ' · ' + reais(Number(s.ultimo)) + ' na última nota' : ' · na loja'),
                    })), (s) => {
                        campoDesc.value = s.nome;
                        campoEan.value = s.ean;
                        campoEan.dispatchEvent(new Event('change', { bubbles: true }));
                        conferir(campoDesc);
                        mudou();
                    });
                } catch (e) { /* abortada ou sem rede: fica sem sugestao */ }
            }, 250);
        });
    }

    /* ---------------- fornecedor ---------------- */
    let fornecedores = [];
    try { fornecedores = JSON.parse($('mn-fornecedores').textContent); } catch (e) { /* sem lista: digita-se o nome */ }
    const forn = campo('loja_nome');
    const listaForn = $('mn-forn-lista');
    fecharFora(forn, listaForn);

    function escolherForn(f) {
        campo('loja_id').value = f ? f.id : 0;
        if (f) forn.value = f.nome;
        // Fornecedor cadastrado ja tem CNPJ e cidade.
        $('mn-novo').hidden = !!f;
        $('mn-forn-dica').textContent = f ? 'Já cadastrado' + (f.onde ? ' · ' + f.onde : '') : (forn.value.trim() ? 'Fornecedor novo: será cadastrado com a nota.' : '');
    }
    function acharForn() {
        const q = normal(forn.value);
        const palavras = q.split(' ');
        lista(listaForn, fornecedores.filter((f) => palavras.every((p) => normal(f.nome).includes(p))).slice(0, 6)
            .map((f) => ({ ...f, meta: f.onde || 'fornecedor já cadastrado' })), (f) => { escolherForn(f); conferir(forn); guardar(); });
    }
    forn.addEventListener('input', () => { escolherForn(null); acharForn(); });
    forn.addEventListener('focus', () => { if (campo('loja_id').value === '0') acharForn(); });
    // Escreveu igual ao de um cadastrado, sem tocar na lista: e ele.
    forn.addEventListener('change', () => {
        const iguais = fornecedores.filter((f) => normal(f.nome) === normal(forn.value));
        if (iguais.length === 1) escolherForn(iguais[0]);
    });
    // O servidor acha o fornecedor pelo CNPJ: mostrar aqui de quem ele e.
    campo('cnpj').addEventListener('change', (ev) => {
        const f = cnpjValido(ev.target.value) && fornecedores.find((x) => so(x.cnpj) === so(ev.target.value));
        if (f) { escolherForn(f); conferir(forn); }
    });
    campo('cnpj').addEventListener('input', (ev) => {
        const d = so(ev.target.value).slice(0, 14);
        ev.target.value = d.replace(/^(\d{2})(\d)/, '$1.$2').replace(/^(\d{2}\.\d{3})(\d)/, '$1.$2')
            .replace(/^(\d{2}\.\d{3}\.\d{3})(\d)/, '$1/$2').replace(/^(\d{2}\.\d{3}\.\d{3}\/\d{4})(\d)/, '$1-$2');
    });

    /* ---------------- rascunho ---------------- */
    const CHAVE = 'mercadinho:nota-manual:' + form.dataset.usuario;
    const aviso = $('mn-rascunho');
    const codigoNovo = () => Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
    const lerRascunho = () => { try { return JSON.parse(global.localStorage.getItem(CHAVE) || 'null'); } catch (e) { return null; } };
    let codigo = codigoNovo();
    let montando = true;
    let saindo = false;

    function guardar() {
        if (montando || saindo) return;
        const cheias = linhas().filter((l) => !vazia(l));
        const tem = cheias.length > 0 || forn.value.trim() !== '';
        const r = {
            codigo, quando: Date.now(), emissao: campo('emissao').value,
            loja: { id: campo('loja_id').value, nome: forn.value, cnpj: campo('cnpj').value, municipio: campo('municipio').value, uf: campo('uf').value },
            itens: cheias.map((l) => ({
                ean: pega(l, 'campo-ean').value, desc: pega(l, 'campo-desc').value, qtd: pega(l, 'qtd').value, un: pega(l, 'un').value, vu: pega(l, 'vu').value,
            })),
        };
        let ok = true;
        try {
            if (tem) global.localStorage.setItem(CHAVE, JSON.stringify(r));
            else global.localStorage.removeItem(CHAVE);
        } catch (e) { ok = false; }
        aviso.hidden = !tem;
        aviso.querySelector('span').textContent = ok
            ? 'Rascunho salvo neste aparelho. Pode sair e continuar depois.'
            : 'Este navegador não guarda rascunho: não saia antes de salvar a nota.';
    }

    function restaurar(r) {
        codigo = r.codigo || codigo;
        campo('emissao').value = r.emissao || campo('emissao').value;
        const l = r.loja || {};
        forn.value = l.nome || '';
        escolherForn(fornecedores.find((f) => String(f.id) === String(l.id)) || null);
        campo('cnpj').value = l.cnpj || '';
        campo('municipio').value = l.municipio || '';
        campo('uf').value = l.uf || '';
        if (l.cnpj || l.municipio || l.uf) $('mn-novo').open = true;
        (r.itens || []).forEach((i) => novaLinha(i));
    }

    const dialogo = $('mn-dialogo');
    $('mn-descartar').addEventListener('click', () => dialogo.showModal());
    dialogo.querySelector('[data-ficar]').addEventListener('click', () => dialogo.close());
    dialogo.querySelector('[data-descartar]').addEventListener('click', () => {
        saindo = true;
        try { global.localStorage.removeItem(CHAVE); } catch (e) { /* modo privado */ }
        location.href = '/manual';
    });

    /* ---------------- revisao ---------------- */
    const revisao = $('mn-revisao');
    const voltar = $('mn-voltar');
    const esc = (t) => { const d = doc.createElement('div'); d.textContent = t; return d.innerHTML; };

    function mostrar(revisando) {
        $('mn-preencher').hidden = revisando;
        revisao.hidden = !revisando;
        $('mn-revisar').hidden = revisando;
        $('mn-salvar').hidden = !revisando;
        aviso.classList.toggle('mn-some', revisando);
        $('mn-sub').hidden = revisando;
        $('mn-titulo').textContent = revisando ? 'Revisar antes de salvar' : 'Lançar nota manual';
        voltar.textContent = revisando ? '← Corrigir' : '← Notas';
        barraDesfazer.hidden = true;
        global.scrollTo(0, 0);
        $('mn-titulo').focus({ preventScroll: true });
    }

    function revisar() {
        const todos = [forn, campo('cnpj'), campo('emissao')]
            .concat(...linhas().map((l) => ['campo-ean', 'campo-desc', 'qtd', 'vu'].map((c) => pega(l, c))));
        const ruins = todos.filter((c) => !conferir(c));
        if (ruins.length) {
            if (ruins[0] === campo('cnpj')) $('mn-novo').open = true;
            ruins[0].scrollIntoView({ block: 'center' });
            ruins[0].focus({ preventScroll: true });
            return;
        }
        const total = mudou();
        const valem = linhas().filter((l) => !vazia(l));
        const data = new Date(campo('emissao').value);
        const dias = Math.round((new Date().setHours(0, 0, 0, 0) - new Date(data).setHours(0, 0, 0, 0)) / 864e5);
        const quando = data.toLocaleDateString('pt-BR') + ' às ' + data.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
        const zerados = valem.filter((l) => num(pega(l, 'vu').value) === 0).length;
        revisao.innerHTML =
            '<section class="cartao mn-confere"><dl><div><dt>Fornecedor</dt><dd>' + esc(forn.value.trim()) + '<small>' + esc($('mn-forn-dica').textContent) + '</small></dd></div>' +
            '<div><dt>Data da compra</dt><dd>' + quando + '<small>' + (dias === 0 ? 'hoje' : (dias === 1 ? 'ontem' : 'há ' + dias + ' dias')) + '</small></dd></div></dl></section>' +
            (zerados ? '<p class="gs-alerta"><span>' + (zerados === 1 ? '1 item está' : zerados + ' itens estão') + ' com custo zero. Confira se foi brinde.</span></p>' : '') +
            '<section class="cartao"><h2>' + valem.length + (valem.length === 1 ? ' item' : ' itens') + '</h2><ul class="pr-mov">' + valem.map((l) =>
                '<li><div><span><b>' + esc(pega(l, 'campo-desc').value.trim()) + '</b></span><b>' + reais(subtotal(l)) + '</b><small>' +
                esc(pega(l, 'qtd').value + ' ' + pega(l, 'un').value) + ' × R$ ' + decimal(num(pega(l, 'vu').value), 2).replace(/\B(?=(\d{3})+(?=,))/, '.') + '</small><small>' +
                esc(pega(l, 'campo-ean').value || 'sem código') + '</small></div></li>').join('') + '</ul></section>' +
            '<section class="cartao nt-total"><span>Total da nota</span><strong>' + reais(total) + '</strong><p>Compare com o papel antes de salvar.</p></section>' +
            '<button type="button" class="botao botao-alt" data-corrigir>Voltar e corrigir</button>';
        history.pushState({ revisao: true }, '');
        mostrar(true);
    }
    $('mn-revisar').addEventListener('click', revisar);
    revisao.addEventListener('click', (ev) => { if (ev.target.closest('[data-corrigir]')) history.back(); });
    voltar.addEventListener('click', (ev) => { if (!revisao.hidden) { ev.preventDefault(); history.back(); } });
    // O voltar do aparelho, na revisao, volta para o formulario.
    global.addEventListener('popstate', () => { if (!revisao.hidden) mostrar(false); });

    form.addEventListener('submit', (ev) => {
        // "Ir" no teclado de um campo tambem envia o formulario: so vale na revisao.
        if (revisao.hidden) { ev.preventDefault(); return; }
        if (saindo) { ev.preventDefault(); return; }
        guardar();
        campo('rascunho').value = codigo;
        saindo = true; // dois toques nao viram duas notas
        $('mn-salvar').disabled = true;
        $('mn-salvar').textContent = 'Salvando…';
    });
    // Voltar para ca depois de salvar traria o formulario ainda preenchido.
    global.addEventListener('pageshow', (ev) => { if (ev.persisted) location.reload(); });

    /* ---------------- comeco ---------------- */
    form.addEventListener('input', (ev) => {
        if (ev.target.getAttribute('aria-invalid') === 'true') conferir(ev.target);
        mudou();
    });
    form.addEventListener('change', (ev) => { if (ev.target.closest('.mn-campo')) conferir(ev.target); mudou(); });
    $('add').addEventListener('click', () => {
        const l = novaLinha();
        mudou();
        l.scrollIntoView({ block: 'center', behavior: 'smooth' });
        pega(l, 'campo-desc').focus({ preventScroll: true });
    });
    global.addEventListener('pagehide', guardar);

    const r = lerRascunho();
    if (r) restaurar(r);
    const bipado = form.dataset.ean;
    let doBipe = null;
    if (bipado && !linhas().some((l) => so(pega(l, 'campo-ean').value) === bipado)) doBipe = novaLinha({ ean: bipado });
    if (!linhas().length) novaLinha();
    montando = false;
    mudou();
    if (r && !aviso.hidden) aviso.querySelector('span').textContent = 'Continuando o lançamento que você deixou em ' + new Date(r.quando).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) + '.';
    if (doBipe) pega(doBipe, 'campo-ean').dispatchEvent(new Event('change', { bubbles: true }));
})(window);
