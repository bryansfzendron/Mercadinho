/*
 * Repor em lote: a fila do navegador.
 *
 * O servidor corta a requisicao em ~30s e o TouchPay so aceita uma chamada
 * por item, entao esta tela manda UMA linha por requisicao, em sequencia:
 *
 *   fase 1 (conferir): le o TouchPay e mostra o que vai mudar. Nao escreve.
 *   fase 2 (gravar):   so depois do clique em "Gravar".
 *
 * Quem decide se uma linha pode rodar de novo e o banco (status da linha), nao
 * esta tela: F5, duas abas ou clique duplo nao somam o estoque duas vezes.
 * As regras da fila moram em funcoes puras, testadas no Node
 * (testes/repor-lote.js).
 */
(function (global) {
    'use strict';

    const ROTULOS = {
        pendente:     'aguardando',
        planograma:   'já estava · atualiza',
        cadastro:     'entra no planograma',
        sem_cadastro: 'não reconhecido',
        pendencia:    'falta preço',
        sem_mudanca:  'nada a mudar',
        gravando:     'gravando…',
        gravada:      'gravada',
        erro:         'erro',
    };

    const SELOS = {
        gravada: 'selo-ok', planograma: 'selo-ok', cadastro: 'selo-ok',
        erro: 'selo-erro', sem_cadastro: 'selo-pendente', pendencia: 'selo-pendente',
        pendente: 'selo-pendente', gravando: 'selo-pendente',
    };

    /** Quais linhas cada fase manda, na ordem da planilha. */
    function fila(linhas, fase, incluirErros) {
        const aceitos = fase === 'gravar'
            ? ['planograma', 'cadastro']
            : ['pendente'];
        if (incluirErros) aceitos.push('erro');
        return linhas.filter(function (l) { return aceitos.indexOf(l.status) >= 0; });
    }

    /** "Reconferir" manda de novo tudo que ainda nao foi gravado. */
    function filaReconferir(linhas) {
        return linhas.filter(function (l) {
            return ['gravada', 'gravando'].indexOf(l.status) < 0;
        });
    }

    function resumo(linhas) {
        const r = { total: linhas.length };
        Object.keys(ROTULOS).forEach(function (s) { r[s] = 0; });
        linhas.forEach(function (l) { r[l.status] = (r[l.status] || 0) + 1; });
        r.aGravar = r.planograma + r.cadastro;
        r.conferidas = r.total - r.pendente;
        return r;
    }

    /** Linhas que tiveram resposta final; a barra anda com elas. */
    function feitas(linhas, fase) {
        return linhas.filter(function (l) {
            return fase === 'gravar'
                ? ['gravada', 'erro', 'sem_mudanca', 'sem_cadastro', 'pendencia'].indexOf(l.status) >= 0
                : l.status !== 'pendente';
        }).length;
    }

    function textoSemCadastro(linhas) {
        const sem = linhas.filter(function (l) { return l.status === 'sem_cadastro'; });
        if (!sem.length) return '';
        return 'Produtos para cadastrar no TouchPay:\n' + sem.map(function (l) {
            return '- ' + l.codigo + (l.descricao ? ' · ' + l.descricao : '');
        }).join('\n');
    }

    function textoProgresso(linhas, fase) {
        const r = resumo(linhas);
        const n = feitas(linhas, fase);
        const partes = [n + ' de ' + r.total + (fase === 'gravar' ? ' gravadas/resolvidas' : ' conferidas')];
        if (r.sem_cadastro) partes.push(r.sem_cadastro + ' sem cadastro');
        if (r.pendencia) partes.push(r.pendencia + ' sem preço');
        if (r.erro) partes.push(r.erro + ' com erro');
        return partes.join(' · ');
    }

    /**
     * Roda a fila UMA por vez. `passo(linha)` devolve a linha atualizada;
     * `aoAtualizar(nova, indice)` redesenha. `parar()` cancela entre linhas.
     * Erro de rede PARA a fila: numa gravacao o servidor pode ter escrito e a
     * resposta se perdeu, entao seguir adiante esconderia o estado incerto.
     */
    async function rodar(itens, passo, aoAtualizar, parar) {
        for (let i = 0; i < itens.length; i++) {
            if (parar && parar()) return { parou: true, motivo: 'cancelado' };
            let nova;
            try {
                nova = await passo(itens[i]);
            } catch (e) {
                return { parou: true, motivo: e && e.message ? e.message : 'sem resposta' };
            }
            aoAtualizar(nova, i);
        }
        return { parou: false };
    }

    /** A previa em uma linha por grupo: o que entra, o que ja estava, o que sobrou. */
    function contagens(linhas) {
        const n = (f) => linhas.filter(f).length;
        return [
            ['gravados', n((l) => l.status === 'gravada')],
            ['entram no planograma', n((l) => l.status === 'cadastro')],
            ['já estavam: só atualiza', n((l) => l.status === 'planograma')],
            ['sem nada a mudar', n((l) => l.status === 'sem_mudanca' && !l.ignorada)],
            ['não reconhecidos', n((l) => l.status === 'sem_cadastro')],
            ['sem preço', n((l) => l.status === 'pendencia')],
            ['com erro', n((l) => l.status === 'erro')],
            ['ignorados por você', n((l) => l.ignorada)],
        ].filter((c) => c[1] > 0);
    }

    const api = { contagens: contagens, ROTULOS: ROTULOS, fila: fila, filaReconferir: filaReconferir, resumo: resumo,
                  feitas: feitas, textoSemCadastro: textoSemCadastro, textoProgresso: textoProgresso,
                  rodar: rodar };

    // ----------------------------------------------------------------- tela
    function esc(s) {
        return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function iniciar() {
        const doc = global.document;
        const raiz = doc.getElementById('lote');
        if (!raiz) return;

        const loteId = raiz.getAttribute('data-lote');
        let linhas = JSON.parse(raiz.getAttribute('data-linhas') || '[]');
        const meta = doc.querySelector('meta[name="csrf"]');
        const csrf = meta ? meta.getAttribute('content') : '';
        let fase = 'conferir';
        let ocupado = false;
        let semNaTela = '';

        const el = function (id) { return doc.getElementById(id); };

        async function chamar(acao, linha, corpo) {
            const r = await global.fetch('/api/planograma/lote/' + loteId + '/' + acao + '/' + linha, {
                method: 'POST',
                headers: { 'X-CSRF-Token': csrf, 'Content-Type': 'application/json' },
                body: JSON.stringify(corpo || {}),
            });
            if (r.status === 401 || r.status === 419) {
                throw new Error('Sua sessão expirou. Recarregue a página e entre de novo.');
            }
            let d = null;
            try { d = await r.json(); } catch (e) { d = null; }
            if (!r.ok || !d || d.erro) {
                throw new Error((d && d.erro) || 'Sem resposta do servidor. Recarregue para ver o estado.');
            }
            return d;
        }

        function desenhar() {
            el('lt-corpo').innerHTML = linhas.map(function (l) {
                const extra = [l.nota, l.pendencia, l.mensagem !== l.pendencia && l.status !== 'gravada' ? l.mensagem : '']
                    .filter(Boolean).map(function (t) { return '<span>' + esc(t) + '</span>'; }).join('');
                return '<li><div><b>' + esc(l.nome || l.descricao || l.codigo) + '</b>'
                    + '<span class="pr-selo rp-st-' + esc(l.status) + '">' + esc(l.ignorada ? 'ignorado' : ROTULOS[l.status] || l.status) + '</span>'
                    + (l.mudancas ? '<span>' + esc(l.mudancas) + (l.entrada ? ' (+' + esc(l.entrada) + ')' : '') + '</span>' : '') + extra
                    + '<small>' + esc(l.codigo) + ' · ' + esc(l.pdv) + '</small></div></li>';
            }).join('');
            el('lt-resumo').innerHTML = contagens(linhas).map(function (c) {
                return '<li><b>' + c[1] + '</b> ' + c[0] + '</li>';
            }).join('');

            const r = resumo(linhas);
            const n = feitas(linhas, fase);
            el('lt-barra').style.width = (r.total ? Math.round(n * 100 / r.total) : 0) + '%';
            el('lt-texto').textContent = textoProgresso(linhas, fase);

            const sem = linhas.filter(function (l) { return l.status === 'sem_cadastro'; });
            el('lt-sem').hidden = sem.length === 0;
            // So redesenha se a lista mudou: senao apagaria o que se digita nela.
            const quais = sem.map(function (l) { return l.linha + ':' + l.codigo; }).join();
            if (quais !== semNaTela) {
                semNaTela = quais;
                el('lt-sem-lista').innerHTML = sem.map(function (l) {
                    const nome = esc(l.nome || l.descricao || l.codigo);
                    return '<li data-linha="' + l.linha + '"><b>' + nome + '</b><small>' + esc(l.codigo) + ' · ' + esc(l.pdv) + '</small>'
                        + '<div class="rp-corrige"><input type="text" placeholder="código certo ou nome" aria-label="Código certo ou nome de ' + nome + '" autocomplete="off">'
                        + '<button type="button" class="botao" data-corrigir>Usar</button></div>'
                        + '<ul class="rp-achados" hidden></ul><p class="rp-falha" role="alert"></p>'
                        + '<button type="button" class="vt-link" data-ignorar>Ignorar este produto</button></li>';
                }).join('');
            }

            const bot = el('lt-gravar');
            bot.disabled = ocupado || r.aGravar === 0;
            bot.textContent = r.aGravar ? 'Gravar ' + r.aGravar + (r.aGravar === 1 ? ' produto' : ' produtos') + ' no TouchPay' : 'Nada para gravar';
            el('lt-repetir').hidden = r.erro === 0 || ocupado;
        }

        function atualizar(nova) {
            const i = linhas.findIndex(function (l) { return l.linha === nova.linha; });
            if (i >= 0) linhas[i] = nova;
            desenhar();
        }

        function aviso(t) { el('lt-aviso').textContent = t; }

        async function executar(nomeFase, itens) {
            if (ocupado) return;
            if (!itens.length) {
                aviso(resumo(linhas).aGravar ? 'Conferido. Veja o que vai mudar e clique em Gravar.' : 'Nada pendente neste lote.');
                return;
            }
            ocupado = true;
            fase = nomeFase;
            desenhar();
            aviso(nomeFase === 'gravar'
                ? 'Gravando no TouchPay, uma linha por vez. Pode demorar; não feche esta aba.'
                : 'Conferindo no TouchPay… nada é gravado nesta etapa.');
            const acao = nomeFase === 'gravar' ? 'gravar' : 'conferir';
            const fim = await rodar(itens, function (l) { return chamar(acao, l.linha); }, atualizar);
            ocupado = false;
            desenhar();
            aviso(fim.parou
                ? 'Parei: ' + fim.motivo
                : (nomeFase === 'gravar'
                    ? 'Pronto. Confira as linhas com erro e o que ficou sem cadastro.'
                    : 'Conferido. Veja o que vai mudar e clique em Gravar.'));
        }

        el('lt-gravar').addEventListener('click', function () {
            const r = resumo(linhas);
            if (!global.confirm((el('lt-repetido') ? 'ATENÇÃO: este lote parece repetido e vai somar a entrada outra vez.\n\n' : '')
                + 'Gravar ' + r.aGravar + (r.aGravar === 1 ? ' produto' : ' produtos') + ' em ' + raiz.getAttribute('data-destinos') + '?'
                + (r.sem_cadastro ? ' ' + r.sem_cadastro + ' não reconhecido(s) ficam de fora.' : '')
                + ' Preço e estoque vão mudar na loja.')) return;
            executar('gravar', fila(linhas, 'gravar', false));
        });
        el('lt-repetir').addEventListener('click', function () {
            executar('gravar', fila(linhas, 'gravar', true).filter(function (l) { return l.status === 'erro'; }));
        });
        el('lt-reconferir').addEventListener('click', function () {
            executar('conferir', filaReconferir(linhas));
        });
        /* ---- codigos nao reconhecidos: corrigir, achar pelo nome, ignorar ---- */
        async function resolver(li, acao, corpo) {
            // A lista pode ser refeita no meio: a mensagem vai no item que esta na tela.
            const dizer = function (t) {
                const vivo = lista.querySelector('li[data-linha="' + li.dataset.linha + '"] .rp-falha');
                if (vivo) vivo.textContent = t;
            };
            if (ocupado) { dizer('Espere terminar a conferência.'); return; }
            dizer('');
            ocupado = true;
            desenhar();
            try {
                const nova = await chamar(acao, li.dataset.linha, corpo);
                ocupado = false;
                atualizar(nova);
                if (nova.status === 'sem_cadastro') dizer('O TouchPay também não tem o código ' + nova.codigo + '.');
            } catch (e) {
                ocupado = false;
                desenhar();
                dizer(e.message);
            }
        }
        const usar = function (li) {
            const v = li.querySelector('input').value.trim();
            if (/^[\d\s.-]{6,}$/.test(v)) resolver(li, 'corrigir', { codigo: v });
            else li.querySelector('.rp-falha').textContent = 'Escolha um produto da lista ou digite o código, com 6 números ou mais.';
        };
        const lista = el('lt-sem-lista');
        lista.addEventListener('click', function (ev) {
            const li = ev.target.closest('li[data-linha]');
            const achado = ev.target.closest('[data-ean]');
            if (achado) resolver(li, 'corrigir', { codigo: achado.dataset.ean });
            else if (ev.target.closest('[data-corrigir]')) usar(li);
            else if (ev.target.closest('[data-ignorar]')) resolver(li, 'ignorar');
        });
        lista.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter' && ev.target.tagName === 'INPUT') { ev.preventDefault(); usar(ev.target.closest('li')); }
        });
        let espera = 0;
        lista.addEventListener('input', function (ev) {
            const campo = ev.target;
            const ul = campo.closest('li').querySelector('.rp-achados');
            clearTimeout(espera);
            const q = campo.value.trim();
            if (q.length < 3 || /^[\d\s.-]+$/.test(q)) { ul.hidden = true; return; }
            espera = setTimeout(async function () {
                try {
                    const d = await (await global.fetch('/api/produtos/sugerir?q=' + encodeURIComponent(q))).json();
                    if (campo.value.trim() !== q) return;
                    ul.innerHTML = (d.itens || []).map(function (s) {
                        return '<li><button type="button" data-ean="' + esc(s.ean) + '">' + esc(s.nome) + '<small>' + esc(s.ean) + '</small></button></li>';
                    }).join('') || '<li>Nenhum produto com este nome.</li>';
                    ul.hidden = false;
                } catch (e) { /* sem rede: fica sem sugestao */ }
            }, 250);
        });

        el('lt-copiar').addEventListener('click', function () {
            const t = textoSemCadastro(linhas);
            if (global.navigator.clipboard) {
                global.navigator.clipboard.writeText(t).then(function () { aviso('Lista copiada.'); });
            } else {
                global.prompt('Copie o texto:', t);
            }
        });

        desenhar();
        // Abriu com linhas por conferir (lote novo, ou a aba foi fechada no meio).
        executar('conferir', fila(linhas, 'conferir', false));
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else if (global.document) {
        if (global.document.readyState === 'loading') {
            global.document.addEventListener('DOMContentLoaded', iniciar);
        } else {
            iniciar();
        }
    }
})(typeof window !== 'undefined' ? window : globalThis);
