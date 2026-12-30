/*
 * Configuracoes. Nada salva no escuro: todo formulario mostra antes o que
 * muda (antes -> depois) e, em Taxas, o efeito no lucro do mes, que quem
 * calcula e o servidor pela mesma conta da aba Vendas.
 *
 *  - [data-revisar]   formulario de ajustes: lista o que mudou e pede o ok;
 *  - [data-perguntar] acao unica (apagar, desconectar): so pede o ok;
 *  - campos com mascara, heranca do padrao e o "Sincronizar agora".
 */
(function (global) {
    'use strict';

    const doc = global.document;
    const area = doc.querySelector('[data-config]');
    if (!area) return;

    const todos = (sel, em) => Array.prototype.slice.call((em || area).querySelectorAll(sel));
    const el = (tag, texto, classe) => {
        const n = doc.createElement(tag);
        if (texto) n.textContent = texto;
        if (classe) n.className = classe;
        return n;
    };
    const moeda = (v) => (v < 0 ? '−' : '') + 'R$\u00a0' + Math.abs(v).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const data = (iso) => iso.split('-').reverse().join('/');

    /* ---------------- a pergunta ---------------- */

    /** Abre a janela de confirmacao. Resolve true so no botao de confirmar. */
    function perguntar(titulo, corpo, ok, perigo) {
        return new Promise((resolver) => {
            const d = el('dialog', '', 'cf-dialogo');
            const h = el('h2', titulo);
            h.id = 'cf-titulo';
            d.setAttribute('aria-labelledby', h.id);
            const sim = el('button', ok, 'botao' + (perigo ? ' botao-perigo' : ''));
            const nao = el('button', 'Cancelar', 'botao botao-alt');
            sim.type = nao.type = 'button';
            d.append(h, ...corpo, sim, nao);
            let resposta = false;
            sim.addEventListener('click', () => { resposta = true; d.close(); });
            nao.addEventListener('click', () => d.close());
            d.addEventListener('close', () => { d.remove(); resolver(resposta); });
            doc.body.append(d);
            d.showModal();
        });
    }

    /** O efeito no lucro do mes, preenchido quando o servidor responder. */
    function impacto(form) {
        const p = el('p', 'Calculando o efeito no lucro…', 'cf-impacto');
        const corpo = new FormData(form);
        corpo.set('previa', '1');
        fetch(form.getAttribute('action'), { method: 'POST', body: corpo })
            .then((r) => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
            .then((d) => {
                p.textContent = form.dataset.previa + ': ';
                p.append(el('b', d.antes === d.depois ? 'não muda (' + moeda(d.antes) + ')' : moeda(d.antes) + ' → ' + moeda(d.depois)));
                if (d.antes !== d.depois) p.append(' (' + (d.depois > d.antes ? '+' : '') + moeda(d.depois - d.antes) + ')');
            })
            .catch(() => { p.textContent = 'Não deu para calcular o efeito no lucro agora.'; });
        return p;
    }

    /* ---------------- campos ---------------- */

    /** Dinheiro e percentual: os digitos entram pela direita, "1234" vira "12,34". */
    todos('[data-mascara]').forEach((c) => c.addEventListener('input', (ev) => {
        let d = c.value.replace(/\D/g, '').replace(/^0+(?=\d{3})/, '').slice(0, 11);
        // Apagando, zero vira vazio: sem isto o campo parava em 0,00, que e outro valor.
        if (/^delete/.test(ev.inputType || '') && Number(d) === 0) d = '';
        c.value = d === '' ? '' : (Number(d) / 100).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        c.setSelectionRange(c.value.length, c.value.length);
    }));

    /** No PDV, campo vazio segue o padrao: fica travado ate alguem pedir valor proprio. */
    todos('.cf-heranca').forEach((caixa) => {
        const c = caixa.querySelector('input');
        const b = caixa.querySelector('[data-herdar]');
        const selo = caixa.querySelector('.cf-selo');
        const nome = c.dataset.campo;
        const pintar = () => {
            const herda = c.value === '';
            c.readOnly = herda;
            selo.textContent = herda ? 'padrão da empresa' : 'próprio';
            selo.classList.toggle('cf-proprio', !herda);
            b.textContent = herda ? 'Definir valor próprio' : 'Voltar ao padrão';
            b.setAttribute('aria-label', b.textContent + ': ' + nome);
        };
        b.hidden = false;
        b.addEventListener('click', () => {
            const herda = c.value === '';
            c.value = herda ? caixa.dataset.padrao : '';
            pintar();
            if (herda) c.focus();
            c.dispatchEvent(new Event('input', { bubbles: true }));
            pintar();
        });
        c.addEventListener('blur', pintar);
        pintar();
    });

    /** "Corrigir" ou "a partir de uma data": a data so existe na segunda. */
    const desde = area.querySelector('[name="desde"]');
    if (desde) {
        const linha = desde.closest('[data-desde]');
        const ver = () => {
            const comData = area.querySelector('[name="quando"]:checked').value === 'data';
            linha.hidden = !comData;
            desde.required = comData;
            if (!comData) desde.value = '';
        };
        todos('[name="quando"]').forEach((r) => r.addEventListener('change', ver));
        ver();
    }

    /* ---------------- revisar antes de salvar ---------------- */

    const mostrar = (c, v) => {
        if (c.type === 'checkbox') return v ? c.dataset.sim : c.dataset.nao;
        if (v === '') return c.dataset.vazio || 'em branco';
        if (c.type === 'date') return data(v);
        const un = c.dataset.un;
        return un === 'R$' ? 'R$\u00a0' + v : v + (un === 'dias' ? ' dias' : un || '');
    };
    const antes = (c) => c.type === 'checkbox' ? c.defaultChecked : c.defaultValue;
    const agora = (c) => c.type === 'checkbox' ? c.checked : c.value.trim();
    const mudou = (form) => todos('[data-campo]', form).filter((c) => antes(c) !== agora(c));
    let livre = false; // ja confirmou: pode sair sem perguntar

    const revisar = todos('form[data-revisar]');
    revisar.forEach((form) => {
        const salvar = form.querySelector('[type="submit"]');
        const ver = () => { salvar.disabled = mudou(form).length === 0; };
        form.addEventListener('input', ver);
        form.addEventListener('change', ver);
        // O voltar do navegador devolve o que estava digitado depois do load.
        global.addEventListener('pageshow', ver);
        ver();

        form.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const campos = mudou(form);
            if (!campos.length) return;
            const lista = el('ul', '', 'cf-mudou');
            campos.forEach((c) => {
                const li = el('li');
                li.append(el('span', c.dataset.campo), el('s', mostrar(c, antes(c))), ' → ', el('b', mostrar(c, agora(c))));
                lista.append(li);
            });
            const corpo = [lista];
            if (form.dataset.previa) {
                const dia = desde.value;
                const comData = campos.filter((c) => !c.hasAttribute('data-sem-data'));
                const semData = campos.filter((c) => c.hasAttribute('data-sem-data'));
                const hoje = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
                if (comData.length) {
                    corpo.push(el('p', !dia ? 'Corrige o valor em uso: meses passados que usavam esse valor também mudam.'
                        : dia > hoje ? 'Programada: começa a valer em ' + data(dia) + '.'
                        : 'Vale desde ' + data(dia) + ': o lucro desse dia em diante é recalculado.'));
                }
                // Voltar ao padrao nao tem data: apaga a excecao com o historico dela.
                if (comData.some((c) => agora(c) === '' && form.elements.pdv_id)) {
                    corpo.push(el('p', 'Voltar ao padrão vale para todas as datas e apaga as mudanças com data dessa taxa neste PDV.'));
                }
                if (dia && semData.length) {
                    corpo.push(el('p', semData.map((c) => c.dataset.campo).join(', ') + ' não tem data: muda já.'));
                }
                corpo.push(impacto(form));
            }
            if (await perguntar(form.dataset.revisar, corpo, 'Salvar')) { livre = true; form.submit(); }
        });
    });

    todos('form[data-perguntar]').forEach((form) => form.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const corpo = [el('p', form.dataset.texto)];
        if (form.dataset.previa) corpo.push(impacto(form));
        if (await perguntar(form.dataset.perguntar, corpo, form.dataset.ok, true)) { livre = true; form.submit(); }
    }));

    /* ---------------- sair sem salvar ---------------- */
    const pendente = () => !livre && revisar.some((f) => mudou(f).length > 0);
    doc.addEventListener('click', async (ev) => {
        const a = ev.target.closest('a[href]');
        if (!a || ev.defaultPrevented || ev.ctrlKey || ev.metaKey || ev.shiftKey || !pendente()) return;
        ev.preventDefault();
        if (await perguntar('Descartar as alterações?', [el('p', 'O que você mudou nesta tela ainda não foi salvo.')], 'Descartar', true)) {
            livre = true;
            location.href = a.href;
        }
    });
    global.addEventListener('beforeunload', (ev) => { if (pendente()) ev.preventDefault(); });

    /* ---------------- unificar: digitar o nome ---------------- */
    const digitar = area.querySelector('[data-digitar]');
    if (digitar) {
        const botao = digitar.form.querySelector('[type="submit"]');
        const normal = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
        const ver = () => { botao.disabled = normal(digitar.value) !== normal(digitar.dataset.digitar); };
        digitar.addEventListener('input', ver);
        ver();
    }

    /* ---------------- conectar: so com e-mail e senha ---------------- */
    const conectar = area.querySelector('[data-exige-tudo]:not([data-travado])');
    if (conectar) {
        const ver = () => { conectar.disabled = !conectar.form.checkValidity(); };
        conectar.form.addEventListener('input', ver);
        global.addEventListener('pageshow', ver);
        ver();
    }

    /* ---------------- copiar ---------------- */
    area.addEventListener('click', async (ev) => {
        const b = ev.target.closest('[data-copiar]');
        if (!b) return;
        const texto = b.textContent;
        try { await navigator.clipboard.writeText(b.dataset.copiar); b.textContent = 'Copiado'; }
        catch (e) { b.textContent = 'Não copiou'; }
        setTimeout(() => { b.textContent = texto; }, 2000);
    });

    /* ---------------- sincronizar agora ---------------- */

    /** Troca o estado da tela pelo do servidor: o resultado nunca contradiz o cartao de baixo. */
    async function renovar() {
        const r = await fetch(location.href);
        const nova = new DOMParser().parseFromString(await r.text(), 'text/html');
        todos('[data-renovar]').forEach((velho) => {
            const novo = nova.querySelector('[data-renovar="' + velho.dataset.renovar + '"]');
            if (novo) velho.replaceWith(novo);
        });
    }

    const sinc = area.querySelector('[data-sincronizar]');
    if (sinc) sinc.addEventListener('click', async () => {
        const andando = area.querySelector('[data-sync-andando]');
        const fim = area.querySelector('[data-sync-resultado]');
        sinc.disabled = true;
        sinc.textContent = 'Sincronizando…';
        andando.hidden = false;
        fim.textContent = 'Buscando preços, estoque e vendas no TouchPay.';
        fim.className = 'cf-resultado';
        try {
            let d;
            // O servidor trabalha em pedacos de alguns segundos e diz se sobrou.
            for (let volta = 0; volta < 12; volta++) {
                const r = await fetch('/api/sincronizar', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': doc.querySelector('meta[name="csrf"]').content },
                    body: '{}',
                });
                d = await global.Resposta.ler(r);
                if (!d.fontes) throw Object.assign(new Error(d.erro || ''), { http: r.status });
                if (!d.parcial) break;
            }
            const erros = ['loja', 'vendas'].filter((f) => !d.fontes[f].ok);
            if (erros.length) {
                fim.textContent = erros.map((f) => (f === 'loja' ? 'Preços e estoque' : 'Vendas') + ' não atualizaram: ' + (d.fontes[f].erro || 'sem detalhe') + '.').join(' ');
                fim.classList.add('cf-falhou');
            } else {
                const e = await global.Resposta.ler(await fetch('/api/sync/estado'));
                const n = (v) => Number(v || 0).toLocaleString('pt-BR');
                fim.textContent = d.parcial ? 'Boa parte já chegou. Toque de novo para buscar o resto.'
                    : 'Pronto: ' + n(e.loja && e.loja.itens) + ' itens de preço e estoque e ' + n(e.vendas && e.vendas.itens) + ' vendas conferidos.';
                fim.classList.add('cf-deu');
            }
            await renovar().catch(() => {}); // sem o estado novo, o resultado acima ja basta
        } catch (e) {
            fim.textContent = e && (e.http === 401 || e.http === 419) ? 'Sua sessão terminou. Recarregue a página e entre de novo.'
                : e && e.http ? 'O servidor não respondeu direito. Tente de novo em um minuto.' : 'Sem conexão. Confira a internet e tente de novo.';
            fim.classList.add('cf-falhou');
        }
        andando.hidden = true;
        sinc.disabled = false;
        sinc.textContent = 'Sincronizar agora';
    });
})(window);
