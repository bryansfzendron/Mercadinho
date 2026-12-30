/*
 * Bipar produto: consulta de preco e estoque pelo codigo de barras. Nao grava
 * nada. A camera e do camera.js; as contas de margem sao as da tela Margens.
 */
(function () {
    'use strict';

    const alvo = document.getElementById('resultado');
    const recentes = document.getElementById('recentes');

    /** O que o dedo digita vem com virgula; e as vezes com "R$" junto. */
    function numero(v) {
        const limpo = String(v || '').replace(/[^0-9,.]/g, '').replace(/\./g, '').replace(',', '.');
        const n = parseFloat(limpo);
        return isFinite(n) ? n : 0;
    }

    function moeda(v) {
        return 'R$ ' + Number(v).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function qtd(v) {
        const n = Number(v);
        return Number.isInteger(n) ? String(n) : n.toFixed(3).replace('.', ',');
    }

    function esc(t) {
        const d = document.createElement('div');
        d.textContent = t == null ? '' : String(t);
        return d.innerHTML;
    }

    /** Preco e estoque em cada ponto de venda, com a cor sempre acompanhada do texto. */
    function blocoLoja(loja) {
        if (!loja || !loja.length) return '<p class="gs-sub">Fora das lojas: sem preço nem estoque no TouchPay.</p>';
        return '<ul class="bp-pdvs">' + loja.map((l) => {
            const tem = l.estoque > 0;
            const v = l.validade || {};
            return '<li><span class="ct-pdv ' + (!tem ? 'ct-zero' : (l.baixo ? 'ct-baixo' : 'ct-tem')) + '">' + esc(l.curto || l.pdv) +
                ' <b>' + (tem ? (l.baixo ? 'só ' : '') + qtd(l.estoque) + ' un' : 'sem estoque') + '</b></span>' +
                '<strong>' + (l.preco == null ? 'sem preço' : moeda(l.preco)) + '</strong>' +
                '<small>' + [l.reservado > 0 ? qtd(l.reservado) + ' reservado' : '', l.atualizado && l.atualizado !== '-' ? 'atualizado ' + esc(l.atualizado) : ''].filter(Boolean).join(' · ') + '</small>' +
                (v.texto ? '<small class="ct-' + (v.classe || 'normal') + '">' + esc(v.texto) + '</small>' : '') + '</li>';
        }).join('') + '</ul>';
    }

    /**
     * Qual custo usar: o das unidades que estao na prateleira, quando da para
     * saber, e so entao o da ultima nota.
     *
     * Sao perguntas diferentes. "Quanto custou da ultima vez" nao e "quanto
     * vale o que eu tenho": quem comprou 12 a R$ 1,00 depois de 6 a R$ 0,80 e
     * tem 15 na prateleira nao tem 15 a R$ 1,00.
     */
    function custoDaPrateleira(d) {
        const ce = d.custo_estoque;
        if (ce && ce.custo > 0) {
            return {
                valor: Number(ce.custo),
                fonte: 'estoque',
                unidades: Number(ce.coberto || 0),
                completo: ce.completo !== false,
            };
        }
        const ultimo = d.stats && Number(d.stats.ultimo);
        return ultimo > 0 ? { valor: ultimo, fonte: 'ultima', unidades: 0, completo: true } : null;
    }

    /** A conta que interessa: vendo por X, o que esta na prateleira custou Y. */
    function blocoMargem(loja, stats, min, base) {
        if (!loja || !loja.length || !base) return '';
        const comPreco = loja.filter(l => l.preco != null);
        if (!comPreco.length) return '';
        const venda = Math.max(...comPreco.map(l => l.preco));
        const custo = base.valor;
        if (!(custo > 0)) return '';
        const margem = venda - custo;
        const sinal = margem >= 0 ? '+' : '−';
        const perc = Math.abs(margem / custo) * 100;
        const fator = (venda / custo).toFixed(2).replace('.', ',');
        return '<div class="margem ' + (margem >= 0 ? 'margem-boa' : 'margem-ruim') + '">' +
            '<strong class="margem-fator">' + fator + '<span>x</span></strong>' +
            '<div class="margem-conta">' +
            '<span class="margem-lucro">' + sinal + moeda(Math.abs(margem)) +
            ' <span class="margem-perc">' + sinal + perc.toFixed(0) + '%</span></span>' +
            '<span class="margem-linha">vende ' + moeda(venda) + ' · ' +
            (base.fonte === 'estoque'
                ? ('custo do estoque ' + moeda(custo) +
                   (base.completo ? '' : ' (parte sem nota)'))
                : ('pagou ' + moeda(custo) + ' na última nota')) + '</span>' +
            '</div></div>' +
            avisoDeFator(venda / custo, min);
    }

    /**
     * O fator sozinho engana: 1,13x parece lucro e nao e, depois do que sai de
     * toda venda. Os cortes vem calculados do servidor.
     */
    function avisoDeFator(fator, min) {
        if (!min || !min.prejuizo) return '';
        const num = (v) => v.toFixed(2).replace('.', ',');

        if (fator < min.prejuizo) {
            return '<p class="aviso aviso-erro"><strong>Prejuízo.</strong> Abaixo de ' +
                num(min.prejuizo) + 'x cada venda tira dinheiro do bolso, depois da ' +
                'maquininha, do condomínio e da franquia. <a href="/margens">Ver todos assim</a>.</p>';
        }
        if (min.operacao && fator < min.operacao) {
            return '<p class="aviso aviso-info"><strong>Não paga a operação.</strong> Cobre o ' +
                'que sai de cada venda, mas não ajuda a pagar os fixos do mês — para isso o ' +
                'fator precisa passar de ' + num(min.operacao) + 'x. ' +
                '<a href="/margens">Ver todos assim</a>.</p>';
        }
        return '';
    }


    /** O maior preco de venda entre os PDVs, que e o que a conta usa. */
    function precoDeVenda(loja) {
        const comPreco = (loja || []).filter(l => l.preco != null);
        return comPreco.length ? Math.max(...comPreco.map(l => l.preco)) : null;
    }

    /**
     * Vale a pena comprar por esse preco?
     *
     * Desconta do preco de venda o que acompanha o faturamento (maquininha,
     * condominio, franquia e imposto) antes de comparar com o custo. Sem
     * isso a conta mente para cima: um produto com fator 1,2x ja da
     * prejuizo depois do que sai de toda venda.
     *
     * Custo fixo (energia, sistema) fica de fora de proposito: ele nao muda
     * com a decisao de comprar mais uma unidade deste produto.
     */
    function valeAPena(custo, venda, min, ultimoPago) {
        if (!(custo > 0) || !(venda > 0)) return null;

        const pctVariavel = (min && min.pct_variavel) || 0;
        // pct_fixo e null quando nao ha faturamento para saber quanto energia e
        // sistema pesam. Sem ele so da para julgar a primeira camada.
        const pctFixo = min && min.pct_fixo != null ? min.pct_fixo : null;

        const taxas = venda * pctVariavel / 100;
        const sobra = venda - custo - taxas;
        const operacao = pctFixo === null ? null : venda * pctFixo / 100;
        const sobraApos = operacao === null ? null : sobra - operacao;

        // Mesmos tres degraus da aba Margens, senao o mesmo produto recebe
        // vereditos diferentes nas duas telas.
        let veredito = 'vale';
        if (sobra <= 0.005) {
            veredito = 'nao';
        } else if (sobraApos !== null && sobraApos < -0.005) {
            veredito = 'aperto';
        }

        return {
            custo, venda, taxas, operacao, sobra, sobraApos, veredito,
            fator: venda / custo,
            margem: (sobraApos === null ? sobra : sobraApos) / venda * 100,
            // Comparacao com o que ele costuma pagar, quando ha historico.
            versusUltimo: ultimoPago > 0 ? (custo - ultimoPago) / ultimoPago * 100 : null,
        };
    }

    /** O bloco de "quanto estao cobrando?" com a resposta embaixo. */
    function blocoVale(d) {
        const venda = precoDeVenda(d.loja);
        if (venda == null) {
            return '<div class="cartao"><h2 class="sem-topo">Vale a pena?</h2>' +
                '<p class="ajuda">Este produto não tem preço de venda no planograma, ' +
                'então não dá para dizer se compensa. Defina o preço no TouchPay e ' +
                'sincronize.</p></div>';
        }
        const custos = d.custos || {};
        const min = d.minimos || {};
        const num = (v) => (v || 0).toFixed(2).replace('.', ',');

        let conta = 'Você vende por <strong>' + moeda(venda) + '</strong>. A conta tira ' +
            num(min.pct_variavel || custos.pct) + '% de maquininha, condomínio, franquia e imposto';
        if (min.pct_fixo != null) {
            conta += ', e mais ' + num(min.pct_fixo) + '% dos fixos do mês — que é o ' +
                'peso deles sobre o seu faturamento';
        }
        conta += '.';
        if (custos.tem_mix === false) {
            conta += ' Ainda sem a taxa da maquininha, por falta de venda no período.';
        }

        return '<div class="cartao">' +
            '<h2 class="sem-topo">Vale a pena?</h2>' +
            '<p class="ajuda">Quanto estão cobrando por uma unidade agora?</p>' +
            '<div class="linha-form">' +
              '<input id="custo-agora" type="text" inputmode="decimal" placeholder="ex.: 3,89" ' +
                     'autocomplete="off" autocorrect="off" spellcheck="false">' +
              '<button type="button" id="btn-vale" class="botao">Calcular</button>' +
            '</div>' +
            '<div id="vale-resposta"></div>' +
            '<p class="ajuda">' + conta + '</p>' +
            '</div>';
    }

    /** Liga o campo de "vale a pena" que o blocoVale acabou de desenhar. */
    function ligarVale(d) {
        const campo = document.getElementById('custo-agora');
        const botao = document.getElementById('btn-vale');
        const alvoR = document.getElementById('vale-resposta');
        if (!campo || !botao || !alvoR) return;

        const venda = precoDeVenda(d.loja);
        // Os cortes vem calculados do servidor: mix de pagamento real dos
        // ultimos 90 dias e peso do custo fixo sobre o faturamento do mes.
        const min = d.minimos || { pct_variavel: (d.custos && d.custos.pct) || 0, pct_fixo: null };
        // A comparacao "vs. o que voce pagou" usa a mesma base do cartao acima,
        // senao a tela mostra dois custos diferentes para o mesmo produto.
        const base = custoDaPrateleira(d);
        const ultimo = base ? base.valor : 0;
        const comoChamar = base && base.fonte === 'estoque' ? 'o estoque custou' : 'você pagou';

        function responder() {
            const v = valeAPena(numero(campo.value), venda, min, ultimo);
            if (!v) { alvoR.innerHTML = ''; return; }

            const classe = v.veredito === 'vale' ? 'margem-boa'
                        : (v.veredito === 'aperto' ? 'margem-aperto' : 'margem-ruim');
            const titulo = v.veredito === 'vale' ? 'Vale a pena'
                        : (v.veredito === 'aperto' ? 'Não paga a operação' : 'Não vale');

            // Prejuizo se diz "perde", nao "sobra R$ -0,09".
            const diz = (valor) => (valor >= 0 ? 'sobra ' : 'perde ') + moeda(Math.abs(valor));
            let linhas = diz(v.sobra) + ' depois das taxas';
            if (v.sobraApos !== null) {
                linhas += ', ' + diz(v.sobraApos) + ' depois da operação';
            }
            linhas += ' · vende ' + moeda(v.venda);
            if (v.versusUltimo != null) {
                const sinal = v.versusUltimo >= 0 ? '+' : '−';
                linhas += ' · ' + sinal + Math.abs(v.versusUltimo).toFixed(0) +
                          '% vs. os ' + moeda(ultimo) + ' que ' + comoChamar;
            }

            alvoR.innerHTML =
                '<div class="margem ' + classe + '">' +
                '<strong class="margem-fator">' + v.fator.toFixed(2).replace('.', ',') + '<span>x</span></strong>' +
                '<div class="margem-conta">' +
                '<span class="margem-lucro">' + titulo +
                ' <span class="margem-perc">' + v.margem.toFixed(0) + '% do preço</span></span>' +
                '<span class="margem-linha">' + linhas + '</span>' +
                '</div></div>';
        }

        botao.addEventListener('click', responder);
        campo.addEventListener('input', responder);
    }

    /* ---------------- resultado ---------------- */
    let pedido = 0;
    let naTela = '';

    function cartao(d, nome, miniatura, embaixo) {
        const precos = (d.loja || []).filter((l) => l.preco != null).map((l) => l.preco);
        const menor = Math.min(...precos);
        const maior = Math.max(...precos);
        return '<section class="cartao bp-produto"><div class="bp-topo">' + (miniatura || '') +
            '<div><h2>' + esc(nome) + '</h2><p class="mono">' + esc(d.ean) + '</p></div></div>' +
            (precos.length ? '<p class="bp-preco">' + (menor === maior ? moeda(maior) : '<small>de</small> ' + moeda(menor) + ' <small>a</small> ' + moeda(maior)) + '</p>' : '') +
            blocoLoja(d.loja) + embaixo + '</section>';
    }

    const acoes = (primeira) => '<div class="bp-acoes">' + primeira +
        '<button type="button" class="botao botao-alt" data-outro>Bipar outro</button></div>';

    async function buscar(ean) {
        const este = ++pedido;
        naTela = ean;
        alvo.setAttribute('aria-busy', 'true');
        alvo.innerHTML = '<p class="cartao gs-sub">Buscando ' + esc(ean) + '…</p>';
        let d;
        try {
            const r = await fetch('/api/produto?ean=' + encodeURIComponent(ean));
            d = await Resposta.ler(r);
            if (!r.ok) throw new Error('HTTP ' + r.status);
        } catch (e) {
            if (este !== pedido) return;
            naTela = '';
            alvo.removeAttribute('aria-busy');
            alvo.innerHTML = '<div class="cm-erro" role="alert"><b>Não consegui consultar</b><p>Confira a internet e tente de novo.</p>' +
                '<button type="button" class="botao" data-repetir="' + esc(ean) + '">Tentar de novo</button></div>';
            return;
        }
        if (este !== pedido) return; // ja biparam outro
        alvo.removeAttribute('aria-busy');
        d.ean = d.ean || ean;
        const naLoja = d.loja && d.loja[0];
        const compra = '/manual?ean=' + encodeURIComponent(d.ean);
        if (d.encontrado) {
            alvo.innerHTML = cartao(d, d.nome || d.descricao, d.miniatura,
                    blocoMargem(d.loja, d.stats, d.minimos, custoDaPrateleira(d)) +
                    acoes('<a class="botao" href="' + esc(d.url) + '">Abrir o produto</a>')) +
                blocoVale(d) +
                '<section class="cartao"><h2>Você pagou</h2><p class="gs-sub">Último ' + moeda(d.stats.ultimo) + ' · menor ' + moeda(d.stats.min) +
                ' · maior ' + moeda(d.stats.max) + ' · ' + d.stats.n + (d.stats.n === 1 ? ' compra' : ' compras') + '</p><ul class="pr-mov">' +
                d.ultimas.map((u) => '<li><div><span><b>' + esc(u.data) + '</b></span><b>' + moeda(u.unitario) + '</b><small>' + esc(u.loja) + '</small><small>' +
                    esc(u.outro || '') + '</small></div></li>').join('') + '</ul></section>';
        } else if (naLoja) {
            alvo.innerHTML = cartao(d, naLoja.nome || naLoja.descricao, naLoja.miniatura,
                    '<p class="gs-sub">Você ainda não tem nota de compra deste produto. <a href="' + compra + '">Lançar compra</a></p>' +
                    acoes(naLoja.externo ? '<a class="botao" href="/catalogo/' + Number(naLoja.externo) + '">Abrir o produto</a>' : '')) +
                blocoVale(d);
        } else {
            alvo.innerHTML = '<section class="cartao gs-vazio"><b>Produto não encontrado</b><p class="mono">' + esc(d.ean) + '</p>' +
                '<span>Este código não está nas lojas nem nas suas notas.</span>' +
                '<div class="bp-acoes"><a class="botao" href="/catalogo">Buscar pelo nome</a><a class="botao botao-alt" href="' + compra + '">Lançar compra</a>' +
                '<button type="button" class="vt-link" data-outro>Bipar outro</button></div></section>';
        }
        ligarVale(d);
        lembrar(ean, d.encontrado ? (d.nome || d.descricao) : (naLoja ? (naLoja.nome || naLoja.descricao) : 'Não encontrado'), precoDeVenda(d.loja));
        alvo.firstElementChild.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    /* ---------------- ultimas consultas, so enquanto o app esta aberto ---------------- */
    const CHAVE = 'mercadinho:bipados';
    const lidos = () => { try { return JSON.parse(sessionStorage.getItem(CHAVE) || '[]'); } catch (e) { return []; } };

    function lembrar(ean, nome, preco) {
        const lista = [{ ean, nome, preco }].concat(lidos().filter((x) => x.ean !== ean)).slice(0, 6);
        try { sessionStorage.setItem(CHAVE, JSON.stringify(lista)); } catch (e) { /* modo privado */ }
        desenhar();
    }

    function desenhar() {
        const lista = lidos().filter((x) => x.ean !== naTela);
        recentes.hidden = !lista.length;
        recentes.querySelector('ul').innerHTML = lista.map((x) => '<li><button type="button" data-repetir="' + esc(x.ean) + '"><span>' + esc(x.nome) +
            '</span><b>' + (x.preco == null ? '—' : moeda(x.preco)) + '</b></button></li>').join('');
    }
    desenhar();

    const camera = Camera.montar(document.getElementById('camera'), {
        tipo: 'barras',
        automatica: true,
        aoLer(codigo, falta) {
            // O produto parado na frente da camera nao recarrega a tela.
            if (falta || codigo === naTela) return;
            buscar(codigo);
        },
    });

    document.querySelector('.mn').addEventListener('click', (ev) => {
        const repetir = ev.target.closest('[data-repetir]');
        if (repetir) { buscar(repetir.dataset.repetir); return; }
        if (!ev.target.closest('[data-outro]')) return;
        pedido++;
        naTela = '';
        alvo.innerHTML = '';
        camera.limparCampo();
        desenhar();
        window.scrollTo({ top: 0, behavior: 'smooth' });
        camera.ligar();
    });
})();
