/*
 * Repor a gondola: a tela que escreve no TouchPay.
 *
 * Todas as outras telas do app leem. Esta grava, e o que ela grava vira o
 * preco que o cliente paga no caixa — entao o desenho inteiro e feito em
 * cima de uma ideia so: NADA vai embora no primeiro toque. "Salvar" abre um
 * resumo de/para, e so o segundo toque manda. Quem esta de pe no corredor
 * com o celular numa mao erra o alvo; errar o alvo aqui nao pode custar o
 * preco de um produto.
 *
 * A conta e a montagem do resumo moram em funcoes puras, testadas no Node
 * (testes/planograma.js): sao elas que decidem o que muda e o que fica.
 *
 * Os numeros aqui sao float e nao centavos, ao contrario do Mercado. La a
 * lista e somada item a item e o erro de float aparece; aqui cada valor vai
 * sozinho para o TouchPay, sem soma nenhuma no meio.
 *
 * Dos seis campos da ficha, dois — custo e taxa — nao existem do lado de la:
 * sao a conta que produz o preco, e param nesta tela.
 */
(function (global) {
    'use strict';

    /** Os quatro campos que esta tela mexe, na ordem em que aparecem. */
    const CAMPOS = ['preco', 'estoque', 'necessaria', 'critico'];

    const ROTULOS = {
        preco:      'Preço',
        estoque:    'Estoque',
        necessaria: 'Necessária',
        critico:    'Crítico',
    };

    /**
     * Uma folga de um milesimo na comparacao.
     *
     * 9.1 que voltou do JSON e 9.1 que o dedo digitou nao sao o mesmo bit.
     * Sem folga, abrir a ficha e salvar sem tocar em nada acusaria alteracao
     * em todo campo com casa decimal. Mesmo numero do lado do PHP.
     */
    const FOLGA = 0.0009;

    /**
     * O que o dedo digitou, em numero.
     *
     * Aceita "9,50", "9.50" e "R$ 9,50". Campo vazio devolve null, e null
     * quer dizer "nao mexi neste campo" — diferente de zero, que e um valor
     * de verdade (estoque zerado existe).
     */
    function numero(v) {
        if (v === null || v === undefined || String(v).trim() === '') {
            return null;
        }
        let limpo = String(v).replace(/[^0-9,.\-]/g, '');
        if (limpo.indexOf(',') >= 0) {
            limpo = limpo.replace(/\./g, '').replace(',', '.');
        }
        const n = parseFloat(limpo);
        return isNaN(n) ? null : n;
    }

    /** "R$ 9,50". */
    function moeda(n) {
        return 'R$ ' + (Number(n) || 0).toFixed(2).replace('.', ',');
    }

    /** Quantidade do jeito que se le: 3, ou 0,756 para o que vai na balanca. */
    function qtdTexto(n) {
        const v = Number(n) || 0;
        return Number.isInteger(v) ? String(v) : v.toFixed(3).replace(/0+$/, '').replace('.', ',');
    }

    /** Como este campo se escreve numa frase. */
    function valorTexto(campo, n) {
        return campo === 'preco' ? moeda(n) : qtdTexto(n);
    }

    /**
     * O preco da etiqueta: o que se pagou no mercado, vezes a taxa.
     *
     * Custo e taxa sao os dois unicos campos desta tela que NAO vao para o
     * TouchPay — o painel deles so conhece o preco final. Eles existem aqui
     * porque e no corredor, com a nota do atacado na mao, que se sabe por
     * quanto o produto entrou; fazer essa conta na calculadora e digitar o
     * resultado e um passo a mais para errar.
     *
     * Faltando qualquer um dos dois, devolve null — "nao mexe no preco" — e
     * nao zero. Zero aqui seria o produto saindo de graca no caixa, que e
     * exatamente o erro que esta tela inteira existe para nao cometer. Custo
     * zero e taxa zero caem na mesma regra: sao digitacao pela metade, nunca
     * uma etiqueta de R$ 0,00 de verdade.
     *
     * O arredondamento e no centavo, porque centavo e o que a etiqueta tem.
     */
    function precoSugerido(custo, taxa) {
        const c = Number(custo);
        const t = Number(taxa);
        if (!(c > 0) || !(t > 0)) return null;
        return Math.round(c * t * 100) / 100;
    }

    /**
     * Uma data em AAAA-MM-DD, venha de onde vier. Funcao pura.
     *
     * O <input type="date"> ja manda assim, mas onde ele nao existe o campo
     * vira texto e o dedo digita "14/02/2027". Vazio e null, e null quer
     * dizer "nao encostei nesta validade" — nunca "apague a validade".
     */
    function dataIso(v) {
        const t = String(v === null || v === undefined ? '' : v).trim();
        if (t === '') return null;
        let a, m, d;
        let r = /^(\d{4})-(\d{2})-(\d{2})/.exec(t);
        if (r) { a = r[1]; m = r[2]; d = r[3]; }
        else {
            r = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(t);
            if (!r) return null;
            a = r[3]; m = r[2]; d = r[1];
        }
        // 2027-02-31 passa na regex e nao existe: o Date devolve marco.
        const dt = new Date(Number(a), Number(m) - 1, Number(d));
        if (dt.getFullYear() !== Number(a) || dt.getMonth() !== Number(m) - 1
            || dt.getDate() !== Number(d)) {
            return null;
        }
        return a + '-' + m + '-' + d;
    }

    /** "2027-02-14" -> "14/02/2027". Funcao pura. */
    function dataBr(iso) {
        return iso ? iso.slice(8, 10) + '/' + iso.slice(5, 7) + '/' + iso.slice(0, 4) : '—';
    }

    /**
     * Data que gente digita? Funcao pura. Mesma janela do lado do PHP.
     *
     * Existe por causa de um item real no inventario deles com validade em
     * 5027: alguem trocou o 2 por 5 e o sistema aceitou. E o mesmo erro do
     * preco que vira R$ 950,00 sem a virgula, so que mil anos adiante.
     */
    function validadePlausivel(iso, hoje) {
        if (!iso) return false;
        const dias = (Date.parse(iso + 'T00:00:00')
                    - Date.parse((hoje || new Date().toISOString().slice(0, 10)) + 'T00:00:00'))
                    / 86400000;
        return dias >= -730 && dias <= 3650;
    }

    /**
     * Manter a validade do estoque ou gravar a que esta entrando? Funcao pura.
     *
     * O TouchPay guarda UMA data por item, mas a gondola tem mistura. A que
     * vale e a que vence PRIMEIRO, porque e ela que manda na hora de tirar o
     * produto da prateleira: repor com lote novo nao pode empurrar a data
     * para a frente e esconder o pacote velho que ficou la atras.
     *
     * Devolve a recomendacao, nao a decisao — quem esta no corredor e quem
     * enxerga se o lote antigo ainda existe.
     */
    function validadeDecidir(atual, nova) {
        if (!nova) {
            return { acao: 'nada', data: null, recomendado: 'nada', motivo: '' };
        }
        if (!atual) {
            return { acao: 'gravar', data: nova, recomendado: 'gravar',
                     motivo: 'Não havia validade cadastrada.' };
        }
        if (atual === nova) {
            return { acao: 'nada', data: atual, recomendado: 'nada',
                     motivo: 'A validade cadastrada já é essa.' };
        }
        if (nova < atual) {
            return { acao: 'gravar', data: nova, recomendado: 'gravar',
                     motivo: 'A que você está repondo vence antes.' };
        }
        return { acao: 'manter', data: atual, recomendado: 'manter',
                 motivo: 'A do estoque vence antes.' };
    }

    /** "Validade 14/02/2027 → 30/06/2027". Funcao pura. */
    function fraseValidade(de, para) {
        return 'Validade ' + dataBr(de) + ' → ' + dataBr(para);
    }

    /**
     * O que mudou, campo a campo. Funcao pura.
     *
     * Campo vazio (null em `agora`) nao e alteracao: e campo que a pessoa nao
     * encostou. Sem essa regra, apagar o preco sem querer viraria "preco = 0"
     * e o produto passaria a sair de graca.
     *
     * @return {Array<{campo:string, de:number, para:number}>}
     */
    function mudancas(antes, agora) {
        const saida = [];
        CAMPOS.forEach((campo) => {
            const para = agora ? agora[campo] : null;
            if (para === null || para === undefined) return;
            const de = Number((antes && antes[campo]) || 0);
            if (Math.abs(de - Number(para)) > FOLGA) {
                saida.push({ campo: campo, de: de, para: Number(para) });
            }
        });
        return saida;
    }

    /**
     * Os campos lidos agora sao os mesmos de quando o resumo foi montado?
     * Funcao pura.
     *
     * Serve para o resumo nao poder mentir. Campo vazio (null) e diferente de
     * zero aqui tambem: quem apagou o preco depois de pedir o resumo mudou de
     * ideia, e isso tem de reabrir a conferencia em vez de mandar o valor
     * antigo que ninguem esta mais vendo.
     */
    function mesmosCampos(a, b) {
        return CAMPOS.every((campo) => {
            const x = (a ? a[campo] : null) ?? null;
            const y = (b ? b[campo] : null) ?? null;
            if (x === null || y === null) {
                return x === y;
            }
            return Math.abs(Number(x) - Number(y)) <= FOLGA;
        });
    }

    /** "Preço R$ 9,00 → R$ 9,50". Funcao pura, e o que o resumo mostra. */
    function frase(m) {
        return ROTULOS[m.campo] + ' ' + valorTexto(m.campo, m.de) + ' → ' + valorTexto(m.campo, m.para);
    }


    // ---------------------------------------------------------------
    // Varios mercadinhos de uma vez
    // ---------------------------------------------------------------
    //
    // O mercadinho e a ULTIMA pergunta da ficha: bipa, mexe e so entao marca
    // onde vai — um, alguns ou todos. Por isso a ficha nao pode vir
    // preenchida com os numeros de um deles: o preco da Italia mandado para o
    // Mirante igualaria, calado, um preco que ninguem pediu para mudar. Campo
    // em branco e "nao mexe", e cada mercadinho fica com o que tem.

    /**
     * O maior preco entre os mercadinhos que ja vendem o produto. Funcao pura.
     *
     * E o preco com que ele entra onde ainda nao esta no planograma, quando
     * a pessoa nao digitou outro — a mesma regra da tela Sem planograma:
     * igualar sem perder margem.
     *
     * @return {?{preco:number, pdv:string}}
     */
    function precoReferencia(leituras) {
        let ref = null;
        (leituras || []).forEach((l) => {
            const p = l && l.onde === 'planograma' && l.entrada ? Number(l.entrada.preco) : 0;
            if (p > 0 && (ref === null || p > ref.preco)) {
                ref = { preco: p, pdv: l.pdv ? l.pdv.nome : '' };
            }
        });
        return ref;
    }

    /**
     * O valor do campo quando todo mercadinho que tem o produto concorda.
     * Funcao pura. Nenhum tem: null. Cada um com o seu: 'varia'.
     */
    function valorComum(leituras, campo) {
        const vals = (leituras || [])
            .filter((l) => l && l.onde === 'planograma' && l.entrada)
            .map((l) => Number(l.entrada[campo]) || 0);
        if (!vals.length) return null;
        return vals.every((v) => Math.abs(v - vals[0]) <= FOLGA) ? vals[0] : 'varia';
    }

    /**
     * O que vai acontecer num mercadinho. Funcao pura.
     *
     * `f` e a ficha lida: preco, entrada, estoque (so no modo exato), exato,
     * necessaria, critico, validade (AAAA-MM-DD) e validadeAcao ('auto' ou
     * 'gravar'). Vazio (null) e "nao mexe" em todos.
     *
     * A entrada soma ao estoque de cada um. O numero do resumo e o que a
     * tela viu; quem soma de verdade e o servidor, no estoque relido na hora
     * de gravar — a maquina vende entre o bipe e o Confirmar.
     *
     * @return {{pdv:object, erro?:string, novo?:boolean, nada?:boolean,
     *           linhas?:string[], precoDe?:?string, corpo?:object}}
     */
    function planoPdv(l, f, ref) {
        const pdv = l.pdv;
        if (l.erro) return { pdv: pdv, erro: l.erro };
        if (l.onde !== 'planograma' && l.onde !== 'cadastro') {
            return { pdv: pdv, erro: 'Não está cadastrado no TouchPay.' };
        }
        const novo  = l.onde === 'cadastro';
        const ficha = novo ? l.produto : l.entrada;
        const atual = novo
            ? { preco: null, estoque: 0, necessaria: 0, critico: 0, validade: null }
            : l.entrada;

        let preco = f.preco;
        let precoDe = null;
        if (preco === null && novo && ref) {
            preco = ref.preco;
            precoDe = ref.pdv;
        }
        if (novo && !(preco > 0)) {
            return { pdv: pdv, erro: 'Ainda não está no planograma daqui: digite o preço.' };
        }

        const entrada = !f.exato && f.entrada > 0 ? f.entrada : null;
        const estoque = f.exato
            ? f.estoque
            : (entrada !== null ? (Number(atual.estoque) || 0) + entrada : null);
        const lista = mudancas(atual, {
            preco: preco, estoque: estoque, necessaria: f.necessaria, critico: f.critico,
        });

        const valAtual = atual.validade || null;
        let val = { acao: 'nada', data: null };
        if (f.validade) {
            const dec = validadeDecidir(valAtual, f.validade);
            val = { acao: f.validadeAcao === 'gravar' ? 'gravar' : dec.acao, data: f.validade };
        }
        const trocaValidade = val.acao === 'gravar' && val.data !== valAtual;

        const linhas = lista.map((m) => (m.campo === 'estoque' && entrada !== null
            ? frase(m) + ' (+' + qtdTexto(entrada) + ')'
            : frase(m)));
        if (trocaValidade) linhas.push(fraseValidade(valAtual, val.data));
        if (val.acao === 'manter') linhas.push('Validade fica ' + dataBr(valAtual) + ', que vence antes');

        return {
            pdv: pdv,
            novo: novo,
            nada: !novo && !lista.length && !trocaValidade,
            linhas: linhas,
            precoDe: precoDe,
            corpo: {
                pdv:        pdv.id,
                produto_id: ficha.produto_id,
                codigo:     ficha.ean || ficha.codigo || l.codigo,
                descricao:  ficha.descricao,
                preco:      preco,
                // Um ou outro: o exato define, a entrada soma no servidor.
                estoque:    f.exato ? f.estoque : null,
                entrada:    entrada,
                necessaria: f.necessaria,
                critico:    f.critico,
                validade:      val.data,
                validade_acao: val.acao,
                // O que ESTA tela viu, deste mercadinho. O servidor compara
                // com o de agora e para, em vez de desfazer o trabalho de
                // alguem que mexeu no meio tempo.
                visto: novo ? null : {
                    preco: atual.preco, estoque: atual.estoque,
                    necessaria: atual.necessaria, critico: atual.critico,
                    validade: valAtual,
                },
            },
        };
    }

    const ROTULO_URGENCIA = { zerado: 'Zerado', critico: 'Crítico', necessario: 'Abaixo do necessário' };

    /** A mesma regra da fila (reposicao_fila, no servidor). null = nao falta. */
    function urgencia(e) {
        const estoque = Number(e.estoque) || 0;
        if (estoque >= (Number(e.necessaria) || 0)) return null;
        return estoque <= 0 ? 'zerado' : (estoque <= (Number(e.critico) || 0) ? 'critico' : 'necessario');
    }

    const api = { urgencia, numero, moeda, qtdTexto, valorTexto, precoSugerido, mudancas, frase,
                  dataIso, dataBr, validadePlausivel, validadeDecidir, fraseValidade,
                  mesmosCampos, precoReferencia, valorComum, planoPdv,
                  CAMPOS, ROTULOS, FOLGA };

    // ---------------------------------------------------------------
    // A tela
    // ---------------------------------------------------------------

    function iniciar() {
        const doc = global.document;
        const tela = doc.getElementById('planograma');
        if (!tela) return;

        const campo    = doc.getElementById('pg-codigo');
        const form     = doc.getElementById('pg-form');
        const alvo     = doc.getElementById('pg-resultado');

        // A taxa e a mesma o dia inteiro: quem repoe trabalha com uma margem
        // so. O custo muda a cada produto e por isso nao se guarda; a taxa,
        // se nao voltasse sozinha, seria digitada trinta vezes seguidas.
        const LEMBRAR_TAXA = 'mercadinho:planograma-taxa';

        const AJUDA_CONTA = 'Preencha custo e taxa: custo × taxa vira o preço.';

        let pdvs = [];
        try {
            pdvs = JSON.parse(tela.dataset.pdvs || '[]') || [];
        } catch (e) { /* atributo torto: sem PDV a ficha avisa */ }
        // So os que tem planograma: nos outros nao ha onde repor.
        const repoe = pdvs.filter((p) => p.plano > 0);

        // Os mercadinhos marcados valem para os bipes seguintes DESTA tela:
        // quem repoe o Mirante bipa trinta produtos seguidos para ele. Abrir a
        // tela de novo comeca sem nenhum — trazer o da ultima vez era o que
        // fazia repor no container errado sem perceber.
        const marcados = new Set();
        // Um mercadinho so: nao ha o que perguntar.
        if (repoe.length === 1) marcados.add(repoe[0].id);

        function esc(t) {
            const d = doc.createElement('div');
            d.textContent = t === null || t === undefined ? '' : String(t);
            return d.innerHTML.replace(/"/g, '&quot;'); // vai tambem em atributo
        }

        function aviso(classe, html) {
            alvo.innerHTML = '<div class="aviso aviso-' + classe + '">' + html + '</div>';
        }

        // ---- procurar ----

        let sujo = false;
        const podeSair = () => {
            if (sujo && !global.confirm('Sair sem salvar? O que você digitou nesta ficha será perdido.')) return false;
            sujo = false;
            return true;
        };

        let procurando = false;
        // Custo e taxa que chegaram no link, esperando a ficha abrir.
        let preencher = null;

        /**
         * Um mercadinho por vez, e nao os tres juntos: as chamadas dividem a
         * sessao e o token do TouchPay, e em paralelo uma esperaria a outra
         * do mesmo jeito — so que disputando a renovacao do token.
         */
        async function procurar(codigo) {
            if (procurando || !podeSair()) return;
            if (!repoe.length) {
                aviso('erro', 'Nenhum mercadinho com planograma ativo no TouchPay.');
                return;
            }

            procurando = true;
            const leituras = [];
            let compras = null;
            try {
                for (let i = 0; i < repoe.length; i++) {
                    const p = repoe[i];
                    alvo.innerHTML = '<p class="ajuda">Procurando ' + esc(codigo) + ' em '
                        + esc(p.nome) + (repoe.length > 1 ? ' (' + (i + 1) + ' de ' + repoe.length + ')' : '')
                        + '...</p>';
                    try {
                        const r = await fetch('/api/planograma/buscar?pdv=' + p.id
                            + '&codigo=' + encodeURIComponent(codigo));
                        const d = await Resposta.ler(r);
                        if (!r.ok || d.erro) {
                            leituras.push({ pdv: p, erro: d.erro || 'Não consegui falar com o TouchPay.' });
                            continue;
                        }
                        if (!compras && d.compras) compras = d.compras;
                        leituras.push({ pdv: p, onde: d.onde, codigo: d.codigo,
                                        entrada: d.entrada || null, produto: d.produto || null });
                    } catch (e) {
                        leituras.push({ pdv: p, erro: 'Sem resposta — confira o sinal.' });
                    }
                }
                desenhar(codigo, leituras, compras);
            } finally {
                procurando = false;
                preencher = null;
            }
        }

        // ---- desenho da ficha ----

        function nomes(lista) {
            const n = lista.map((l) => l.pdv.nome);
            return n.length <= 1 ? n.join('') : n.slice(0, -1).join(', ') + ' e ' + n[n.length - 1];
        }

        function desenhar(codigo, leituras, compras) {
            const achadas = leituras.filter((l) => !l.erro && (l.onde === 'planograma' || l.onde === 'cadastro'));
            if (!achadas.length) {
                const erros = leituras.filter((l) => l.erro);
                if (erros.length === leituras.length) {
                    aviso('erro', erros.map((l) => '<strong>' + esc(l.pdv.nome) + ':</strong> ' + esc(l.erro))
                        .join('<br>'));
                    return;
                }
                // Terceiro degrau: fim da linha de proposito. Cadastrar produto
                // pede foto, categoria, unidade e tributacao — nada que se
                // preencha de pe no corredor, e errar ali sai caro depois.
                aviso('info',
                    '<strong>' + esc(codigo) + ' não está cadastrado.</strong> '
                    + 'Não está no planograma nem no cadastro de produtos. '
                    + 'Esse tem que ser feito na mão, no painel do TouchPay.');
                return;
            }

            const base  = achadas.filter((l) => l.onde === 'planograma')[0] || achadas[0];
            const ficha = base.onde === 'planograma' ? base.entrada : base.produto;
            const noPlano = leituras.filter((l) => l.onde === 'planograma');
            const soCadastro = leituras.filter((l) => l.onde === 'cadastro');
            const ref = precoReferencia(leituras);

            let onde = '';
            if (noPlano.length) onde += 'No planograma de <strong>' + esc(nomes(noPlano)) + '</strong>. ';
            if (soCadastro.length) {
                onde += (noPlano.length ? 'Fora do planograma de ' : 'Está no cadastro, mas fora do planograma de ')
                    + '<strong>' + esc(nomes(soCadastro)) + '</strong>: marcando, ele entra.';
            }

            const hoje = (campo, dinheiro) => {
                const v = valorComum(leituras, campo);
                if (v === null) return '';
                const t = (n) => (dinheiro ? moeda(n) : qtdTexto(n));
                return v !== 'varia' ? 'hoje: ' + t(v)
                    : 'hoje: ' + noPlano.map((l) => l.pdv.nome + ' ' + t(l.entrada[campo])).join(' · ');
            };
            const ultima = ((compras && compras.linhas) || [])[0];
            const pagou = ultima ? Number(ultima.unitario) : 0;
            const precoHoje = valorComum(leituras, 'preco');
            const selos = noPlano.map((l) => ({ l: l, u: urgencia(l.entrada) })).filter((x) => x.u)
                .map((x) => '<span class="pr-selo rp-' + x.u + '">' + ROTULO_URGENCIA[x.u] + ' · ' + esc(x.l.pdv.nome) + '</span>').join('');

            alvo.innerHTML =
                '<div class="pr" id="pg-ficha">' +
                  '<header class="pr-cabeca">' +
                    '<span class="pr-foto pr-cor-1" aria-hidden="true">' + esc((ficha.descricao || '?').slice(0, 2).toUpperCase()) +
                      (ficha.imagem ? '<img src="' + esc(ficha.imagem) + '" alt="">' : '') + '</span>' +
                    '<div><h2 tabindex="-1" id="pg-nome">' + esc(ficha.nome || ficha.descricao || ('produto ' + ficha.produto_id)) + '</h2>' +
                      '<p class="gs-sub">' + esc(ficha.ean || ficha.codigo) + '</p>' +
                      (selos ? '<p class="pr-selos">' + selos + '</p>' : '') + '</div>' +
                  '</header>' +
                  '<p class="gs-sub">' + onde + '</p>' +

                  '<section class="cartao" id="pg-estoque">' +
                    '<h3>Quanto você colocou</h3>' +
                    '<div id="pg-sugestao"></div>' +
                    '<label class="rp-rotulo" for="pg-entrada" data-rotulo="entrada">Entrada (soma ao estoque)</label>' +
                    '<div class="rp-passos">' +
                      '<button type="button" data-soma="-1" aria-label="Menos um">−</button>' +
                      '<input type="text" inputmode="decimal" id="pg-entrada" data-campo="entrada" value="" placeholder="0" aria-describedby="pg-ajuda-estoque" autocomplete="off">' +
                      '<button type="button" data-soma="1" aria-label="Mais um">+</button>' +
                    '</div>' +
                    '<p class="gs-sub" id="pg-ajuda-estoque"></p>' +
                    '<label class="pg-escolha pg-exato"><input type="checkbox" id="pg-exato">' +
                      '<span>Contei a gôndola: definir o estoque exato</span></label>' +
                  '</section>' +

                  '<section class="cartao">' +
                    '<h3>Preço</h3>' +
                    blocoCompras(compras) +
                    '<div class="pg-campos">' +
                      linhaAux('custo', 'Custo (R$)', '', '0,00', pagou > 0 ? 'última compra: ' + moeda(pagou) : 'sem compra registrada') +
                      linhaAux('taxa', 'Taxa (×)', taxaLembrada(), '1,90',
                          pagou > 0 && typeof precoHoje === 'number' && precoHoje > 0
                              ? 'hoje: ' + (precoHoje / pagou).toFixed(2).replace('.', ',') + '× a última compra' : '') +
                    '</div>' +
                    '<p class="rp-conta" id="pg-conta" aria-live="polite"></p>' +
                    linhaCampo('preco', 'Preço na loja (R$)', hoje('preco', true)) +
                    '<p class="gs-sub">Só o preço vai para o TouchPay. Custo e taxa servem para a conta e ficam aqui.</p>' +
                  '</section>' +

                  '<section class="cartao"><h3>Validade</h3>' + blocoValidade(leituras) + '</section>' +

                  '<section class="cartao">' +
                    '<h3>Quanto deve ter na gôndola</h3>' +
                    '<div class="pg-campos">' +
                      linhaCampo('necessaria', 'Necessária', hoje('necessaria', false)) +
                      linhaCampo('critico', 'Crítico', hoje('critico', false)) +
                    '</div>' +
                    '<p class="gs-sub">Campo em branco não muda nada: cada mercadinho fica com o que tem.</p>' +
                  '</section>' +

                  '<section class="cartao">' + blocoOnde(leituras, ref) + '</section>' +
                  '<div id="pg-acao" class="cartao">' +
                    '<button type="button" class="botao" id="pg-salvar">Conferir e salvar</button>' +
                  '</div>' +
                '</div>';

            const ctx = { codigo: codigo, leituras: leituras, ref: ref };
            ligarCompras();
            ligarConta();
            // So a primeira ficha, que e a do produto que veio no link: o bipe
            // seguinte e outro produto, com outro custo. (procurar() limpa no
            // fim, entao uma busca que falhou tambem nao deixa sobra.)
            if (preencher) {
                aplicarPreenchimento(preencher, ctx);
                preencher = null;
            }
            ligarEstoque();
            ligarValidade(leituras);
            ligarOnde();
            ligarPrevia(ctx);
            sujo = false;
            doc.getElementById('pg-nome').focus({ preventScroll: true });
            alvo.scrollIntoView({ block: 'start' });
            doc.getElementById('pg-salvar').addEventListener('click', () => resumir(ctx));
        }

        /**
         * Campo que vai para o TouchPay. Sempre em branco, com o valor de hoje
         * so de dica: em branco e "nao mexe", e e isso que deixa a mesma ficha
         * valer para mercadinhos com precos diferentes.
         */
        function linhaCampo(nome, rotulo, hoje) {
            return '<label><span data-rotulo="' + nome + '">' + rotulo + '</span>' +
                '<input type="text" inputmode="decimal" data-campo="' + nome + '" ' +
                       'value="" placeholder="não mudar" ' +
                       'autocomplete="off" autocorrect="off" spellcheck="false">' +
                '<small>' + esc(hoje) + '</small></label>';
        }

        /**
         * Campo que morre nesta tela.
         *
         * Vai com `data-aux` e nao com `data-campo` de proposito: `lidos()`
         * procura por `data-campo`, entao o que nasce aqui nunca entra no
         * corpo do POST nem no resumo de/para.
         */
        function linhaAux(nome, rotulo, valor, dica, hoje) {
            return '<label>' + rotulo +
                '<input type="text" inputmode="decimal" data-aux="' + nome + '" ' +
                       'value="' + esc(valor) + '" placeholder="' + esc(dica) + '" ' +
                       'autocomplete="off" autocorrect="off" spellcheck="false">' +
                '<small>' + esc(hoje) + '</small></label>';
        }

        /**
         * Por quanto e quando o produto foi comprado.
         *
         * Fica logo acima do custo porque e para ele que serve: quem repoe
         * olha a ultima compra e faz custo x taxa. Cada linha e um botao —
         * tocar poe aquele unitario no campo de custo.
         */
        function blocoCompras(c) {
            const linhas = (c && c.linhas) || [];
            if (!linhas.length) {
                return '<p class="ajuda pg-compras-vazio">Nenhuma compra registrada deste produto.</p>';
            }
            const itens = linhas.map((l) =>
                '<li><button type="button" class="pg-compra" aria-pressed="false" data-custo="' + esc(l.unitario) + '" data-de="' + esc(l.loja + ', ' + l.quando) + '">' +
                  '<span class="pg-compra-quando">' + esc(l.quando) +
                    '<small>' + esc(l.loja) + (l.outro ? ' · ' + esc(l.outro) : '') + '</small>' +
                  '</span>' +
                  '<span class="pg-compra-preco">' + esc(moeda(l.unitario)) +
                    '<small>' + esc(qtdTexto(l.qtd)) + (l.unidade ? ' ' + esc(l.unidade) : '') + '</small>' +
                  '</span>' +
                '</button></li>'
            ).join('');
            const mais = c.total > linhas.length && c.url
                ? '<a href="' + esc(c.url) + '">Ver as ' + c.total + ' compras</a>'
                : '';
            return '<div class="pg-compras">' +
                     '<p class="pg-compras-titulo"><span>Compras</span>' + mais + '</p>' +
                     '<ul class="pg-compras-lista">' + itens + '</ul>' +
                     '<p class="gs-sub" id="pg-compra-usada" aria-live="polite">Toque numa compra para usar o preço como custo.</p>' +
                   '</div>';
        }

        function ligarCompras() {
            const elCusto = alvo.querySelector('[data-aux="custo"]');
            const elPreco = alvo.querySelector('[data-campo="preco"]');
            const dito = doc.getElementById('pg-compra-usada');
            if (!elCusto || !dito) return;
            const botoes = alvo.querySelectorAll('.pg-compra');
            const convite = dito.textContent;
            let antes = null; // custo e preco de antes da compra aplicada
            const soltar = () => {
                botoes.forEach((b) => b.setAttribute('aria-pressed', 'false'));
                dito.textContent = convite;
                antes = null;
            };
            const por = (v) => {
                elCusto.value = v;
                // O evento e o que refaz a conta do preco — e o que derruba
                // um resumo aberto, igual a digitar no campo.
                elCusto.dispatchEvent(new Event('input', { bubbles: true }));
            };
            botoes.forEach((b) => {
                b.addEventListener('click', () => {
                    const v = Number(b.dataset.custo);
                    if (!(v > 0)) return;
                    sujo = true;
                    const era = antes || { custo: elCusto.value, preco: elPreco.value };
                    por(v.toFixed(2).replace('.', ','));
                    soltar();
                    antes = era;
                    b.setAttribute('aria-pressed', 'true');
                    dito.innerHTML = 'Custo de ' + esc(moeda(v)) + ' aplicado: ' + esc(b.dataset.de)
                        + '. <button type="button" class="vt-link">Desfazer</button>';
                    dito.querySelector('button').addEventListener('click', () => {
                        por(era.custo);
                        elPreco.value = era.preco;
                        elPreco.dispatchEvent(new Event('input', { bubbles: true }));
                        soltar();
                    });
                });
            });
            // Digitou outro custo: ja nao e o daquela compra.
            elCusto.addEventListener('input', (ev) => { if (ev.isTrusted) soltar(); });
        }

        function taxaLembrada() {
            try { return global.localStorage.getItem(LEMBRAR_TAXA) || ''; } catch (e) { return ''; }
        }

        /**
         * Custo x taxa -> preco, a cada tecla.
         *
         * A linha de baixo repete a conta por extenso, e nao so o resultado,
         * porque e nela que se ve o custo que entrou como R$ 950,00 em vez de
         * R$ 9,50. O preco calculado continua sendo um campo comum.
         */
        function ligarConta() {
            const elCusto = alvo.querySelector('[data-aux="custo"]');
            const elTaxa  = alvo.querySelector('[data-aux="taxa"]');
            const elPreco = alvo.querySelector('[data-campo="preco"]');
            const elConta = doc.getElementById('pg-conta');
            if (!elCusto || !elTaxa || !elPreco || !elConta) return;

            function refazer() {
                const custo = numero(elCusto.value);
                const taxa  = numero(elTaxa.value);

                const p = precoSugerido(custo, taxa);
                if (p === null) {
                    // Falta um dos dois: o preco que ja esta no campo fica
                    // onde esta. Apagar o custo nao pode apagar o preco.
                    elConta.textContent = AJUDA_CONTA;
                    return;
                }
                elPreco.value = p.toFixed(2).replace('.', ',');
                elConta.textContent = 'custo ' + moeda(custo) + ' × ' + taxa.toFixed(2).replace('.', ',') + ' = ' + moeda(p);
            }

            elCusto.addEventListener('input', refazer);
            elTaxa.addEventListener('input', () => {
                // So o que o dedo digita na taxa fica lembrado. A taxa que
                // chega da sugestao de promocao (1,6 de um produto vencendo)
                // nao pode virar a taxa de todo dia dos proximos trinta bipes.
                const taxa = numero(elTaxa.value);
                if (taxa !== null) {
                    try { global.localStorage.setItem(LEMBRAR_TAXA, qtdTexto(taxa)); } catch (e) { /* modo privado */ }
                }
                refazer();
            });
            refazer();
        }

        /** Custo e taxa vindos da sugestao de promocao. */
        function aplicarPreenchimento(p, ctx) {
            const elCusto = alvo.querySelector('[data-aux="custo"]');
            const elTaxa  = alvo.querySelector('[data-aux="taxa"]');
            const elEnt = alvo.querySelector('[data-campo="entrada"]');
            if (elEnt && numero(p.entrada) > 0) {
                const l = ctx.leituras.filter((x) => x.pdv.id === p.pdv && x.onde === 'planograma')[0];
                const mudou = l && p.estoque !== '' && Number(p.estoque) !== Number(l.entrada.estoque);
                elEnt.value = qtdTexto(numero(p.entrada));
                doc.getElementById('pg-sugestao').innerHTML = '<p class="rp-sugestao"><b>Sugestão: ' + esc(elEnt.value) + '</b> '
                    + (l ? 'para ' + esc(l.pdv.nome) + ', que tem ' + esc(qtdTexto(l.entrada.estoque)) + ' e precisa de '
                        + esc(qtdTexto(l.entrada.necessaria)) + '. ' : '')
                    + 'Mude se colocou outra quantidade.'
                    + (mudou ? '<br><b>O estoque mudou:</b> a lista mostrava ' + esc(qtdTexto(Number(p.estoque)))
                        + ' e agora são ' + esc(qtdTexto(l.entrada.estoque)) + '.' : '') + '</p>';
            }
            if (!elCusto || !elTaxa) return;
            if (p.custo) elCusto.value = p.custo;
            if (p.taxa) elTaxa.value = p.taxa;
            elCusto.dispatchEvent(new Event('input', { bubbles: true }));
            if (p.promo) {
                const ficha = doc.getElementById('pg-ficha');
                if (ficha) {
                    ficha.insertAdjacentHTML('afterbegin',
                        '<p class="aviso aviso-info">Promoção sugerida: taxa <strong>'
                        + esc(p.taxa) + '</strong>. Confira o preço e salve.</p>');
                }
            }
        }

        /**
         * Entrada ou estoque exato. O padrao e a entrada, que soma ao estoque
         * de cada mercadinho marcado; o exato e para quem contou a gondola, e
         * so faz sentido num mercadinho por vez.
         */
        function ligarEstoque() {
            const exato = doc.getElementById('pg-exato');
            const el    = alvo.querySelector('[data-campo="entrada"]');
            const rot   = alvo.querySelector('[data-rotulo="entrada"]');
            const ajuda = doc.getElementById('pg-ajuda-estoque');
            const bloco = doc.getElementById('pg-estoque');
            bloco.querySelectorAll('[data-soma]').forEach((b) => b.addEventListener('click', () => {
                el.value = qtdTexto(Math.max(0, (numero(el.value) || 0) + Number(b.dataset.soma)));
                sujo = true;
                el.dispatchEvent(new Event('input', { bubbles: true }));
            }));
            function refazer() {
                bloco.classList.toggle('rp-exato', exato.checked);
                if (exato.checked) {
                    // A quantidade colocada nao e a contagem: comeca em branco.
                    el.value = '';
                    doc.getElementById('pg-sugestao').innerHTML = '';
                    rot.textContent = 'Estoque exato (substitui)';
                    ajuda.innerHTML = '<strong>Não soma.</strong> O TouchPay passa a ter exatamente o número digitado. '
                        + 'Só vale com um mercadinho marcado.';
                } else {
                    rot.textContent = 'Entrada (soma ao estoque)';
                    ajuda.innerHTML = 'Soma ao estoque de cada mercadinho marcado lá embaixo. Em branco não mexe.';
                }
            }
            exato.addEventListener('change', () => {
                if (!exato.checked) el.value = '';
                refazer();
                el.dispatchEvent(new Event('input', { bubbles: true }));
            });
            refazer();
        }

        /**
         * A validade. Um campo, e uma escolha que so aparece quando precisa.
         *
         * Mostrar a data que ja esta no estoque de cada mercadinho e o que
         * torna a decisao possivel: repor com lote novo nao pode empurrar a
         * data para a frente e esconder o pacote velho que ficou la atras.
         */
        function blocoValidade(leituras) {
            const hoje = leituras.filter((l) => l.onde === 'planograma')
                .map((l) => esc(l.pdv.nome) + ' <strong>' + (l.entrada.validade ? esc(dataBr(l.entrada.validade)) : 'sem validade cadastrada') + '</strong>');
            return '<div class="pg-validade">' +
                     '<label>Validade do que estou repondo' +
                       '<input type="text" data-data="validade" inputmode="numeric" ' +
                              'placeholder="dd/mm/aaaa" maxlength="10" ' +
                              'autocomplete="off" spellcheck="false">' +
                     '</label>' +
                     '<p class="ajuda">' +
                       (hoje.length ? 'No estoque hoje: ' + hoje.join(' · ') : 'Nenhuma validade cadastrada.') +
                     '</p>' +
                     '<div id="pg-val-escolha"></div>' +
                   '</div>';
        }

        function ligarValidade(leituras) {
            const el = alvo.querySelector('[data-data="validade"]');
            const cx = doc.getElementById('pg-val-escolha');
            if (!el || !cx) return;

            function refazer() {
                const nova = dataIso(el.value);
                if (!nova) { cx.innerHTML = ''; return; }

                if (!validadePlausivel(nova)) {
                    cx.innerHTML = '<p class="aviso aviso-erro">' + esc(dataBr(nova))
                        + ' está fora do razoável. Confira o ano.</p>';
                    return;
                }

                // Onde a do estoque vence antes, a recomendacao e mante-la. A
                // escolha e de quem olha a gondola, entao aparece — marcada,
                // nunca imposta.
                const antes = leituras.filter((l) => l.onde === 'planograma'
                    && validadeDecidir(l.entrada.validade || null, nova).acao === 'manter');
                if (!antes.length) {
                    cx.innerHTML = '<p class="ajuda">Vai gravar <strong>' + esc(dataBr(nova))
                        + '</strong> onde ela vence antes da que está lá (ou onde não há nenhuma).</p>';
                    return;
                }
                cx.innerHTML =
                    '<p class="ajuda">Em ' + esc(nomes(antes)) + ' a do estoque vence antes.</p>' +
                    '<label class="pg-escolha">' +
                      '<input type="radio" name="pg-val" value="auto" checked>' +
                      '<span>Manter a do estoque onde ela vence antes</span>' +
                    '</label>' +
                    '<label class="pg-escolha">' +
                      '<input type="radio" name="pg-val" value="gravar">' +
                      '<span>Gravar ' + esc(dataBr(nova)) + ' em todos</span>' +
                    '</label>';
            }

            // Digitando so os numeros, as barras entram sozinhas: 14022027 -> 14/02/2027.
            el.addEventListener('input', () => {
                const n = el.value.replace(/\D/g, '').slice(0, 8);
                let t = n.slice(0, 2);
                if (n.length > 2) t += '/' + n.slice(2, 4);
                if (n.length > 4) t += '/' + n.slice(4);
                if (t !== el.value) el.value = t;
            });
            el.addEventListener('input', refazer);
            el.addEventListener('change', refazer);
        }

        /**
         * A pergunta, no fim: em quais mercadinhos. Cada opcao traz o que
         * aquele mercadinho tem hoje, para a escolha ser feita olhando.
         */
        function blocoOnde(leituras, ref) {
            const precoComum = valorComum(leituras, 'preco');
            const itens = leituras.map((l) => {
                let txt;
                let pode = true;
                if (l.erro) {
                    txt = l.erro;
                    pode = false;
                } else if (l.onde === 'planograma') {
                    const e = l.entrada;
                    txt = moeda(e.preco) + ' · estoque ' + qtdTexto(e.estoque)
                        + ' · nec. ' + qtdTexto(e.necessaria) + ' · crít. ' + qtdTexto(e.critico);
                } else if (l.onde === 'cadastro') {
                    txt = ref
                        ? 'Fora do planograma: entra com ' + moeda(ref.preco) + ' (preço de ' + ref.pdv + ') se você não digitar outro'
                        : 'Fora do planograma: entra com o preço que você digitar';
                } else {
                    txt = 'Não está cadastrado no TouchPay';
                    pode = false;
                }
                const marcado = pode && marcados.has(l.pdv.id);
                return '<label class="pg-escolha">' +
                         '<input type="checkbox" data-onde="' + l.pdv.id + '"' +
                           (marcado ? ' checked' : '') + (pode ? '' : ' disabled') + '>' +
                         '<span class="pg-onde-txt"><span class="forte">' + esc(l.pdv.nome) + '</span>' +
                           '<small>' + esc(txt) + '</small>' +
                           (precoComum === 'varia' && l.onde === 'planograma' ? '<small class="rp-diverge">Preço diferente entre os mercadinhos</small>' : '') +
                           '<span class="rp-previa" data-previa="' + l.pdv.id + '"></span></span>' +
                       '</label>';
            }).join('');
            const varios = leituras.filter((l) => !l.erro && (l.onde === 'planograma' || l.onde === 'cadastro')).length > 1;
            return '<div class="pg-onde">' +
                     '<div class="pg-onde-cabeca">' +
                       '<h3>Em qual mercadinho vai repor?</h3>' +
                       (varios ? '<button type="button" class="botao botao-alt" id="pg-todos">Todos</button>' : '') +
                     '</div>' +
                     itens +
                   '</div>';
        }

        /** O que vai acontecer em cada mercadinho marcado, a cada tecla. */
        function ligarPrevia(ctx) {
            const refazer = () => {
                const f = ficha();
                ctx.leituras.forEach((l) => {
                    const el = alvo.querySelector('[data-previa="' + l.pdv.id + '"]');
                    if (!el) return;
                    if (f.onde.indexOf(l.pdv.id) < 0) { el.innerHTML = ''; return; }
                    if (f.exato && f.onde.length > 1) { el.innerHTML = '<b class="rp-falha">Estoque exato: marque só um mercadinho.</b>'; return; }
                    const p = planoPdv(l, f, ctx.ref);
                    el.innerHTML = p.erro ? '<b class="rp-falha">' + esc(p.erro) + '</b>'
                        : (p.nada ? 'Nada muda aqui ainda.'
                            : (p.novo ? '<b>Entra no planograma</b>' : '') + p.linhas.map((x) => '<b>' + esc(x) + '</b>').join(''));
                });
            };
            alvo.querySelector('#pg-ficha').addEventListener('input', refazer);
            alvo.querySelector('#pg-ficha').addEventListener('change', refazer);
            refazer();
        }

        function ligarOnde() {
            const caixas = alvo.querySelectorAll('[data-onde]');
            caixas.forEach((c) => {
                c.addEventListener('change', () => {
                    const id = Number(c.dataset.onde);
                    if (c.checked) marcados.add(id); else marcados.delete(id);
                });
            });
            const todos = doc.getElementById('pg-todos');
            if (todos) {
                todos.addEventListener('click', () => {
                    caixas.forEach((c) => {
                        if (c.disabled || c.checked) return;
                        c.checked = true;
                        c.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                });
            }
        }

        // ---- ler a ficha ----

        function ficha() {
            const v = (nome) => {
                const el = alvo.querySelector('[data-campo="' + nome + '"]');
                return el ? numero(el.value) : null;
            };
            const exato = !!(doc.getElementById('pg-exato') || {}).checked;
            const elVal = alvo.querySelector('[data-data="validade"]');
            const marcadoVal = alvo.querySelector('input[name="pg-val"]:checked');
            const qtd = v('entrada');
            return {
                preco:      v('preco'),
                entrada:    exato ? null : qtd,
                estoque:    exato ? qtd : null,
                exato:      exato,
                necessaria: v('necessaria'),
                critico:    v('critico'),
                validade:   elVal ? dataIso(elVal.value) : null,
                validadeAcao: marcadoVal ? marcadoVal.value : 'auto',
                onde:       Array.prototype.map.call(alvo.querySelectorAll('[data-onde]:checked'),
                                (c) => Number(c.dataset.onde)),
            };
        }

        /** Mesma ficha? Serve para o resumo nao poder mentir. */
        function mesmaFicha(a, b) {
            return mesmosCampos(a, b)
                && a.entrada === b.entrada && a.exato === b.exato
                && a.validade === b.validade && a.validadeAcao === b.validadeAcao
                && a.onde.join(',') === b.onde.join(',');
        }

        // ---- confirmar ----

        /** Todo campo que a pessoa consegue mexer na ficha. */
        function camposDaFicha() {
            return alvo.querySelectorAll(
                '[data-campo], [data-aux], [data-data], input[name="pg-val"], [data-onde], #pg-exato');
        }

        /** De volta ao botao de Salvar, com o resumo descartado. */
        function voltarAoSalvar(ctx) {
            const acao = doc.getElementById('pg-acao');
            if (!acao) return;
            acao.innerHTML = '<button type="button" class="botao" id="pg-salvar">Conferir e salvar</button>';
            doc.getElementById('pg-salvar').addEventListener('click', () => resumir(ctx));
        }

        function recusar(ctx, html) {
            voltarAoSalvar(ctx);
            doc.getElementById('pg-acao').insertAdjacentHTML('afterbegin', html);
        }

        /**
         * O segundo toque. Entre o "Salvar" e o envio entra este resumo, um
         * bloco por mercadinho — a unica chance de ver que o preco foi de 9,50
         * para 950 porque a virgula nao entrou, ou que o Mirante ficou de fora.
         */
        function resumir(ctx) {
            const f = ficha();
            if (!f.onde.length) {
                recusar(ctx, '<p class="aviso aviso-erro">Marque em qual mercadinho vai repor.</p>');
                return;
            }
            if (f.exato && f.onde.length > 1) {
                recusar(ctx, '<p class="aviso aviso-erro">Estoque exato é a contagem de uma gôndola só: '
                    + 'marque um mercadinho, ou desligue “definir o estoque exato” para somar a entrada.</p>');
                return;
            }
            const elVal = alvo.querySelector('[data-data="validade"]');
            if (elVal && elVal.value.trim() !== '' && (!f.validade || !validadePlausivel(f.validade))) {
                recusar(ctx, '<p class="aviso aviso-erro">Confira a validade (dd/mm/aaaa).</p>');
                return;
            }
            if (f.entrada !== null && f.entrada < 0) {
                recusar(ctx, '<p class="aviso aviso-erro">A entrada não pode ser negativa.</p>');
                return;
            }

            const planos = ctx.leituras
                .filter((l) => f.onde.indexOf(l.pdv.id) >= 0)
                .map((l) => planoPdv(l, f, ctx.ref));

            const erros = planos.filter((p) => p.erro);
            if (erros.length) {
                recusar(ctx, '<p class="aviso aviso-erro">' + erros.map((p) =>
                    '<strong>' + esc(p.pdv.nome) + ':</strong> ' + esc(p.erro)).join('<br>') + '</p>');
                return;
            }
            if (planos.every((p) => p.nada)) {
                recusar(ctx, '<p class="ajuda">Nada mudou.</p>');
                return;
            }

            const blocos = planos.map((p) =>
                '<strong>' + esc(p.pdv.nome) + '</strong>' +
                (p.novo ? ' — entra no planograma' + (p.precoDe ? ' com o preço de ' + esc(p.precoDe) : '') : '') +
                '<br>' + (p.nada ? 'Nada muda aqui.' : p.linhas.map(esc).join('<br>'))
            );

            const acao = doc.getElementById('pg-acao');
            acao.innerHTML =
                '<h3>Confira antes de gravar</h3>' +
                '<div class="rp-resumo">' + blocos.map((b) => '<p>' + b + '</p>').join('') + '</div>' +
                '<div class="duas">' +
                  '<button type="button" class="botao" id="pg-confirmar">Gravar no TouchPay</button>' +
                  '<button type="button" class="botao botao-alt" id="pg-cancelar">Voltar</button>' +
                '</div>';

            doc.getElementById('pg-cancelar').addEventListener('click', () => voltarAoSalvar(ctx));

            // Os campos continuam editaveis com o resumo na tela: quem viu o
            // de/para e reparou que digitou errado corrige ali mesmo. So que
            // dai o resumo passa a descrever um estado que nao existe mais —
            // entao mexer em qualquer campo (ou num mercadinho) o derruba.
            let vivo = true;
            const derrubar = () => {
                if (!vivo) return;
                vivo = false;
                voltarAoSalvar(ctx);
            };
            camposDaFicha().forEach((el) => {
                el.addEventListener('input', derrubar);
                el.addEventListener('change', derrubar);
            });

            doc.getElementById('pg-confirmar').addEventListener('click', () => {
                // Cinto e suspensorio: campo que mudou por um caminho que nao
                // disparou os eventos acima reabre o resumo em vez de mandar
                // numero que ninguem conferiu.
                if (!mesmaFicha(f, ficha())) {
                    resumir(ctx);
                    return;
                }
                vivo = false;
                enviar(planos.filter((p) => !p.nada));
            });
        }

        /**
         * Um mercadinho por vez, e cada um responde por si: "Italia salvo,
         * Mirante falhou" e mais util que um erro so para os tres. Nada e
         * mandado de novo sozinho — a entrada soma, e repetir num mercadinho
         * que ja gravou poria a mercadoria duas vezes no estoque.
         */
        async function enviar(planos) {
            const acao = doc.getElementById('pg-acao');
            const meta = doc.querySelector('meta[name="csrf"]');
            const res = [];

            for (let i = 0; i < planos.length; i++) {
                const p = planos[i];
                acao.innerHTML = '<p class="ajuda">Mandando para o TouchPay: ' + esc(p.pdv.nome)
                    + (planos.length > 1 ? ' (' + (i + 1) + ' de ' + planos.length + ')' : '') + '...</p>';
                try {
                    const r = await fetch('/api/planograma/salvar', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': meta ? meta.getAttribute('content') : '',
                        },
                        body: JSON.stringify(p.corpo),
                    });
                    const d = await Resposta.ler(r);
                    if (r.status === 409 && d.conflito) {
                        res.push({ p: p, ok: false, txt: 'Alguém mexeu neste produto enquanto a tela estava aberta. Nada foi salvo aqui.' });
                    } else if (!r.ok || d.ok === false) {
                        res.push({ p: p, ok: false, txt: d.erro || 'O TouchPay recusou a alteração.' });
                    } else {
                        res.push({ p: p, ok: true, txt: p.linhas.length ? p.linhas.join(' · ') : 'Entrou no planograma.' });
                    }
                } catch (e) {
                    // Sem resposta nao quer dizer que nao gravou: pode ter ido e
                    // a volta e que se perdeu. Com a entrada somando, mandar de
                    // novo no escuro poria a mercadoria duas vezes.
                    res.push({ p: p, ok: false, txt: 'Sem resposta do TouchPay: pode ter salvo ou não.' });
                }
            }

            sujo = false;
            if (res.some((r) => r.ok)) {
                try { global.sessionStorage.setItem('repor:mudou', '1'); } catch (e) { /* sem storage */ }
            }
            const falhas = res.filter((r) => !r.ok);
            const linhas = res.map((r) => '<strong>' + esc(r.p.pdv.nome) + ':</strong> '
                + (r.ok ? 'salvo. ' : '') + esc(r.txt));
            if (!falhas.length) {
                aviso('ok', '<strong>Salvo no TouchPay.</strong><br>' + linhas.join('<br>'));
                alvo.insertAdjacentHTML('beforeend', '<div class="duas"><button type="button" class="botao" id="pg-proximo">Bipar o próximo</button>'
                    + '<button type="button" class="botao botao-alt" id="pg-fila">Voltar para a lista</button></div>');
                doc.getElementById('pg-proximo').addEventListener('click', bipar);
                doc.getElementById('pg-fila').addEventListener('click', () => doc.querySelector('[data-voltar]').click());
                campo.value = '';
                return;
            }
            aviso('erro', linhas.join('<br>') + '<br><br>'
                + 'Bipe o produto de novo e confira os números antes de salvar outra vez'
                + (res.some((r) => r.ok) ? ' — e desmarque os que já deram certo' : '') + '.');
        }

        // ---- entradas ----

        form.addEventListener('submit', (ev) => {
            ev.preventDefault();
            const codigo = campo.value.trim();
            if (codigo) procurar(codigo);
        });

        const bipar = () => global.Camera.folha((codigo) => {
            campo.value = codigo;
            procurar(codigo);
        });
        form.querySelector('[data-camera]').addEventListener('click', bipar);

        // Mexeu e nao gravou: sair da ficha pergunta antes. O link e tratado a
        // parte porque o iPhone nao mostra a pergunta do beforeunload.
        alvo.addEventListener('input', (ev) => { if (ev.isTrusted) sujo = true; });
        alvo.addEventListener('change', (ev) => { if (ev.isTrusted) sujo = true; });
        doc.addEventListener('click', (ev) => {
            const a = ev.target.closest('a[href]');
            if (!a || !sujo || a.target === '_blank' || ev.ctrlKey || ev.metaKey || ev.shiftKey) return;
            if (!podeSair()) { ev.preventDefault(); ev.stopPropagation(); }
        }, true);
        global.addEventListener('beforeunload', (ev) => { if (sujo) ev.preventDefault(); });

        // Chegou de um link (a sugestao de promocao, a tela Sem planograma):
        // ja abre a ficha, com custo e taxa esperando no lugar. O PDV do link
        // vem marcado no fim — a promocao e de um mercadinho so.
        try {
            const q = new URLSearchParams(global.location.search);
            const pdvLink = Number(q.get('pdv')) || 0;
            if (pdvLink && repoe.some((p) => p.id === pdvLink)) marcados.add(pdvLink);
            const codigo = (q.get('codigo') || '').trim();
            if (codigo) {
                preencher = {
                    codigo: codigo,
                    custo: q.get('custo') || '',
                    taxa: q.get('taxa') || '',
                    promo: q.get('promo') === '1',
                    entrada: q.get('entrada') || '',
                    estoque: q.get('estoque') || '',
                    pdv: pdvLink,
                };
                campo.value = codigo;
                procurar(codigo);
            }
            // Recarregar a pagina nao pode reabrir a mesma ficha por cima do
            // que ja foi feito nela, nem marcar de novo o mercadinho do link.
            if ((codigo || pdvLink) && global.history && global.history.replaceState) {
                global.history.replaceState(null, '', global.location.pathname);
            }
        } catch (e) { /* navegador sem URLSearchParams: a tela segue normal */ }
    }

    api.iniciar = iniciar;
    global.Planograma = api;

    // Em Node (teste da conta) nao ha document nem tela para montar.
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
