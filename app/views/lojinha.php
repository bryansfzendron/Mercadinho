<?php
/**
 * /empresa — a tela de quem compra na lojinha (app/lojinha.php).
 * @var string $tela fechada | cadastro | catalogo | pix | retorno | conta
 */
$primeiro_nome = isset($cliente) ? explode(' ', trim($cliente['nome']))[0] : '';
?>
<?php if ($tela === 'fechada'): ?>
    <h1>Lojinha</h1>
    <div class="cartao"><p>A lojinha ainda não abriu. Volte daqui a pouco.</p></div>

<?php elseif ($tela === 'cadastro'): ?>
    <h1>Lojinha</h1>
    <form method="post" action="/empresa/cadastro" class="cartao">
        <?= csrf_campo() ?>
        <p>Diga quem é você. Depois disso o celular fica lembrado.</p>
        <label>Seu nome
            <input name="nome" required maxlength="120" autocomplete="name" autofocus>
        </label>
        <label>WhatsApp com DDD
            <input name="whatsapp" type="tel" required inputmode="tel" autocomplete="tel" placeholder="(11) 91234-5678">
        </label>
        <?php if (lojinha_ip_ok()): ?>
        <label>E-mail (opcional)
            <input name="email" type="email" maxlength="120" inputmode="email" autocomplete="email">
        </label>
        <?php endif; ?>
        <button class="botao" type="submit">Entrar</button>
        <p class="ajuda">Trocou de celular? É só digitar o mesmo nome e WhatsApp de antes.</p>
    </form>

<?php elseif ($tela === 'catalogo'): ?>
    <header class="vt-topo">
        <a class="vt-marca" href="/empresa"><img src="/assets/logo/simplificado.png" alt="" width="36" height="28"><span>Alpha <b>Market</b></span></a>
        <?php if ($itens): ?>
            <button type="button" class="vt-sacola" id="vt-sacola" aria-label="Carrinho vazio">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2.2l2.3 11.2h10.3L20 7.5H6"/><circle cx="9" cy="19.5" r="1.4"/><circle cx="16.5" cy="19.5" r="1.4"/></svg>
                <span id="vt-selo" aria-hidden="true" hidden></span>
            </button>
        <?php endif; ?>
    </header>
    <div class="vt-ola"><h1>Olá, <?= e($primeiro_nome) ?></h1><p>O que você precisa hoje?</p></div>
    <?php if ($devendo > 0 || $a_passar > 0): ?>
        <a class="cartao lj-conta" href="/empresa/conta">
            <span class="lj-conta-icone"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3l2 1.5L9.5 3 12 4.5 14.5 3 17 4.5 19 3v18l-2-1.5-2.5 1.5-2.5-1.5L9.5 21 7 19.5 5 21z"/><path d="M9 9.5h6M9 13.5h6"/></svg></span>
            <span class="lj-conta-nome">Sua conta<?php if ($a_passar > 0): ?><small>Falta passar no cartão ou voucher: <b><?= moeda($a_passar) ?></b></small><?php endif; ?></span>
            <?php if ($devendo > 0): ?><strong class="lj-conta-valor"><?= moeda($devendo) ?></strong><?php endif; ?>
            <svg class="lj-conta-seta" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>
        </a>
    <?php endif; ?>

    <?php if (!$itens): ?>
        <div class="cartao"><p>Nenhum produto no momento.</p></div>
    <?php else: ?>
    <?php
    $cats = array_map(static fn (array $i): string => lojinha_categoria($i['categoria']), $itens);
    // As conhecidas primeiro, nesta ordem; as outras do TouchPay vem depois.
    $chips = array_values(array_unique(array_filter([...array_intersect(['Bebidas', 'Snacks', 'Doces'], $cats), ...$cats])));
    ?>
    <form method="post" action="/empresa/pedido" id="lj-form">
        <?= csrf_campo() ?>
        <div id="lj-catalogo">
        <?php $busca = ['id' => 'lj-busca', 'dica' => 'Buscar produto...']; require APP . '/views/_lojinha_bipe.php'; ?>
        <?php if (count($chips) > 1): ?>
            <div class="vt-chips" id="vt-chips" role="group" aria-label="Categorias">
                <button type="button" data-cat="" aria-pressed="true">Tudo</button>
                <?php foreach ($chips as $ch): ?><button type="button" data-cat="<?= e($ch) ?>" aria-pressed="false"><?= e($ch) ?></button><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div class="vt-vazio" id="lj-nada" role="status" hidden>
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></svg>
            <p>Não achamos nenhum produto com essa busca.</p>
            <button type="button" class="botao" id="vt-limpar">Limpar busca</button>
        </div>
        <ul class="vt-grade" id="lj-itens-lista">
            <?php foreach ($itens as $k => $i): $nome = lojinha_nome($i['descricao']); $est = (int) $i['estoque']; ?>
            <li class="vt-card<?= $est < 1 ? ' vt-esgotado' : '' ?>" data-eans="<?= e((string) $i['eans']) ?>" data-cat="<?= e($cats[$k]) ?>"
                data-max="<?= max(0, min(LOJINHA_QTD_MAX, $est)) ?>" data-vendidos="<?= (int) $i['vendidos'] ?>">
                <div class="vt-foto">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 8h12l-1 12H7L6 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/></svg>
                    <?php if ($i['imagem']): ?><img src="<?= e($i['imagem']) ?>" alt="" loading="lazy"><?php endif; ?>
                    <?php if ($est < 1): ?><span class="vt-selo vt-selo-fim">ESGOTADO</span><?php elseif ($est <= 2): ?><span class="vt-selo">ÚLTIMAS UNIDADES</span><?php endif; ?>
                </div>
                <span class="forte vt-nome"><?= e($nome) ?></span>
                <div class="vt-pe">
                    <span class="vt-estoque<?= $est === 1 || $est === 2 ? ' vt-pouco' : '' ?>"><?= $est < 1 ? 'Sem estoque' : ($est > 2 ? 'Em estoque' : ($est === 1 ? 'Resta só 1' : 'Restam só 2')) ?></span>
                    <strong class="vt-preco"><?= moeda($i['preco']) ?></strong>
                    <?php if ($est > 0): ?>
                    <span class="lj-qtd lj-zero">
                        <button type="button" class="lj-menos" aria-label="Tirar um <?= e($nome) ?>">−</button>
                        <span class="lj-n">0</span>
                        <button type="button" class="lj-mais" aria-label="Adicionar <?= e($nome) ?>">+</button>
                        <input type="hidden" name="qtd[<?= (int) $i['id'] ?>]" value="0" data-preco="<?= e($i['preco']) ?>">
                    </span>
                    <?php endif; ?>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
        <button type="button" id="lj-ver" hidden><span id="lj-itens"></span> <strong id="lj-ver-total"></strong></button>
        </div>

        <div id="lj-tela" hidden>
            <button type="button" class="vt-link" id="lj-sair">← Continuar comprando</button>
            <h1 id="lj-titulo" tabindex="-1">Seu carrinho</h1>
            <div class="vt-vazio" id="vt-carrinho-vazio" hidden>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2.2l2.3 11.2h10.3L20 7.5H6"/><circle cx="9" cy="19.5" r="1.4"/><circle cx="16.5" cy="19.5" r="1.4"/></svg>
                <p>Seu carrinho está vazio</p>
                <button type="button" class="botao" id="vt-produtos">Ver produtos</button>
            </div>
            <div id="vt-cheio">
                <p class="vt-sub">Confira e escolha como pagar</p>
                <ul class="vt-linhas" id="lj-carrinho"></ul>
                <div class="vt-sugestao" id="vt-sugestao" hidden>
                    <span>Que tal levar também: <strong id="vt-sug-nome"></strong> <span id="vt-sug-preco"></span></span>
                    <button type="button" id="vt-sug-mais">Adicionar</button>
                </div>
                <dl class="vt-resumo">
                    <div><dt>Subtotal</dt><dd id="vt-subtotal"></dd></div>
                    <div><dt>Entrega</dt><dd>Retirada no mercadinho</dd></div>
                    <div class="vt-total"><dt>Total</dt><dd id="lj-total"></dd></div>
                </dl>
                <div class="vt-pagar">
                <?php if (lojinha_ip_ok() && !$cliente['email']): ?>
                    <label class="lj-email">E-mail <input name="email" type="email" maxlength="120" inputmode="email" autocomplete="email" placeholder="só na primeira vez"></label>
                <?php endif; ?>
                <?php if (lojinha_pix_ok() || lojinha_ip_ok()): ?>
                    <button class="botao vt-pix" type="submit" name="acao" value="pix">Pagar com Pix · <span id="vt-pix-total"></span></button>
                <?php endif; ?>
                <button class="botao vt-cartao" type="submit" name="acao" value="presencial">Pagar com cartão ou voucher</button>
                <button class="botao vt-anotar" type="submit" name="acao" value="conta">Anotar na minha conta</button>
                </div>
                <p class="vt-confianca">Pagamento seguro · confirmação na hora</p>
            </div>
        </div>
    </form>
    <script>
    (function () {
        function el(id) { return document.getElementById(id); }
        var f = el('lj-form'), busca = el('lj-busca'), chips = el('vt-chips'), cat = '';
        var cards = Array.from(document.querySelectorAll('#lj-itens-lista > li'));
        var compraveis = cards.filter(function (li) { return li.querySelector('.lj-qtd'); });   // esgotado nao tem contador
        function nomeDe(li) { return li.querySelector('.forte').textContent; }

        // So esconde os cartoes: o que ja esta no carrinho continua valendo.
        function limpo(t) { return t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9 ]+/g, ''); }
        function filtrar() {
            var partes = limpo(busca.value).split(/\s+/).filter(Boolean), achou = 0;
            // So numeros, 3 ou mais: vale tambem qualquer pedaco do codigo de barras.
            var cod = busca.value.replace(/[\s.-]/g, '');
            cod = /^\d{3,}$/.test(cod) ? cod : '';
            cards.forEach(function (li) {
                var nome = limpo(nomeDe(li)).replace(/ /g, '');   // "redbull" acha "RED BULL"
                var bate = partes.every(function (p) { return nome.indexOf(p) >= 0; })
                    || (cod && li.dataset.eans.split(',').some(function (c) { return c && ('00' + c).indexOf(cod) >= 0; }));
                li.hidden = !bate || (cat !== '' && li.dataset.cat !== cat);
                if (!li.hidden) achou++;
            });
            el('lj-nada').hidden = achou > 0;
        }
        function categoria(nova) {
            cat = nova;
            if (chips) chips.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.cat === cat)); });
            filtrar();
        }
        if (chips) chips.addEventListener('click', function (ev) { var b = ev.target.closest('button'); if (b) categoria(b.dataset.cat); });
        el('vt-limpar').addEventListener('click', function () { busca.value = ''; categoria(''); });
        busca.addEventListener('input', filtrar);
        window.addEventListener('pageshow', filtrar);
        // Enter fecha o teclado; sem isto enviaria o carrinho.
        busca.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); busca.blur(); } });

        // Foto: brilho de carregando ate chegar; se falhar, fica o desenho da sacola.
        cards.forEach(function (li) {
            var foto = li.querySelector('.vt-foto'), im = foto.querySelector('img');
            function pronta() { foto.classList.add('vt-pronta'); }
            if (!im || im.complete) { pronta(); }
            if (!im) return;
            im.addEventListener('load', pronta);
            im.addEventListener('error', function () { im.remove(); pronta(); });
        });

        f.addEventListener('click', function (ev) {
            var b = ev.target.closest('.lj-mais, .lj-menos');
            if (!b) return;
            var li = b.closest('li'), inp = li.querySelector('input'), mais = b.classList.contains('lj-mais');
            inp.value = Math.max(0, Math.min(+li.dataset.max, (parseInt(inp.value, 10) || 0) + (mais ? 1 : -1)));
            atualizar();
            if (mais) pulsar();
            bipe.semDesfazer();   // mexeu depois do bipe: desfazer tiraria outra coisa
        });

        var ver = el('lj-ver'), lista = el('lj-carrinho'), sacola = el('vt-sacola'), selo = el('vt-selo');
        var rolagem = 0, total = 0, sugerido = null;
        function reais(v) { return v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); }
        function pulsar() { selo.classList.remove('vt-pulsa'); void selo.offsetWidth; selo.classList.add('vt-pulsa'); }
        function atualizar() {
            var foco = lista.contains(document.activeElement) ? document.activeElement.getAttribute('aria-label') : null, soma = 0;
            var g = {};
            total = 0;
            lista.textContent = '';
            compraveis.forEach(function (li) {
                var inp = li.querySelector('input'), n = parseInt(inp.value, 10) || 0;
                li.querySelector('.lj-n').textContent = n;
                li.querySelector('.lj-qtd').classList.toggle('lj-zero', n === 0);
                li.classList.toggle('vt-no-carrinho', n > 0);
                li.querySelector('.lj-mais').disabled = n >= +li.dataset.max;
                if (!n) return;
                g[inp.name] = n; total += n; soma += n * parseFloat(inp.dataset.preco);
                lista.appendChild(linha(li, n, parseFloat(inp.dataset.preco)));
            });
            try { sessionStorage.setItem('lj-carrinho', JSON.stringify(g)); } catch (e) { /* modo privado */ }
            var texto = total + (total === 1 ? ' item' : ' itens') + ' no carrinho';
            ver.hidden = selo.hidden = el('vt-cheio').hidden = !total;
            el('vt-carrinho-vazio').hidden = total > 0;
            selo.textContent = total;
            sacola.setAttribute('aria-label', total ? 'Ver carrinho, ' + total + (total === 1 ? ' item' : ' itens') : 'Carrinho vazio');
            el('lj-itens').textContent = texto;
            ['lj-total', 'lj-ver-total', 'vt-subtotal', 'vt-pix-total'].forEach(function (id) { if (el(id)) el(id).textContent = reais(soma); });
            sugerir();
            if (foco !== null) {
                var volta = Array.from(lista.querySelectorAll('button')).filter(function (b) { return b.getAttribute('aria-label') === foco; })[0];
                (volta && !volta.disabled ? volta : el('lj-titulo')).focus({ preventScroll: true });
            }
        }
        /** O mais vendido da lojinha que tem em estoque e ainda nao esta no carrinho. */
        function sugerir() {
            sugerido = compraveis.filter(function (li) { return +li.dataset.vendidos > 0 && !li.classList.contains('vt-no-carrinho'); })
                .sort(function (a, b) { return b.dataset.vendidos - a.dataset.vendidos; })[0] || null;
            el('vt-sugestao').hidden = !sugerido;
            if (!sugerido) return;
            el('vt-sug-nome').textContent = nomeDe(sugerido);
            el('vt-sug-preco').textContent = sugerido.querySelector('.vt-preco').textContent;
            el('vt-sug-mais').setAttribute('aria-label', 'Adicionar ' + nomeDe(sugerido));
        }
        el('vt-sug-mais').addEventListener('click', function () { if (sugerido) sugerido.querySelector('.lj-mais').click(); });

        /** A linha do carrinho espelha o cartao do catalogo: o - e o + daqui tocam nos de la. */
        function linha(li, n, preco) {
            function no(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; }
            var l = no('li', 'vt-linha'), meio = no('div', 'vt-linha-meio'), qtd = no('span', 'lj-qtd'), foto = li.querySelector('img'), nome = nomeDe(li);
            meio.append(no('span', 'forte', nome), no('span', 'vt-unidade', reais(preco) + ' a unidade'));
            if (n > 1) meio.append(no('strong', 'vt-linha-sub', reais(n * preco)));
            if (n >= +li.dataset.max) meio.append(no('span', 'vt-unidade', n === 1 ? 'É a última' : 'São as últimas ' + n));
            [['−', '.lj-menos', 'Tirar um '], [n], ['+', '.lj-mais', 'Mais um ']].forEach(function (d) {
                var e = no(d[1] ? 'button' : 'span', d[1] ? 'vt-b' + d[1].slice(3) : 'lj-n', d[0]);
                if (d[1]) {
                    e.type = 'button';
                    e.setAttribute('aria-label', d[2] + nome);
                    e.disabled = d[1] === '.lj-mais' && n >= +li.dataset.max;
                    e.addEventListener('click', function () { li.querySelector(d[1]).click(); });
                }
                qtd.appendChild(e);
            });
            if (foto) { foto = foto.cloneNode(); foto.loading = 'eager'; l.append(foto); } else { l.append(no('span', 'vt-sem-foto')); }
            l.append(meio, qtd);
            return l;
        }

        // O carrinho e uma tela no historico: o voltar do celular cai no catalogo, nao fora da lojinha.
        function naTela() { return !!(history.state && history.state.carrinho); }
        function sair() { history.back(); }
        function abrir() { history.pushState({ carrinho: 1 }, '', '#carrinho'); mostrar(); }
        function mostrar() {
            var sim = naTela(), tela = el('lj-tela');
            if (sim !== tela.hidden) return;
            if (sim) { rolagem = window.scrollY; bipe.fechar(); bipe.dizer(''); }
            tela.hidden = !sim;
            el('lj-catalogo').hidden = sim;
            f.parentNode.classList.toggle('lj-no-carrinho', sim);
            window.scrollTo(0, sim ? 0 : rolagem);
            if (sim) el('lj-titulo').focus({ preventScroll: true });
        }
        ver.addEventListener('click', abrir);
        sacola.addEventListener('click', abrir);
        el('lj-sair').addEventListener('click', sair);
        el('vt-produtos').addEventListener('click', sair);
        window.addEventListener('popstate', mostrar);
        // Voltou da pagina de pagamento ou recarregou: o carrinho continua. Entrada nova (ou pedido
        // feito, que cai aqui de novo) comeca vazia, e o voltar nao ressuscita o que ja foi anotado.
        window.addEventListener('pageshow', function (ev) {
            var nav = performance.getEntriesByType('navigation')[0], g = {};
            if (ev.persisted || (nav && nav.type !== 'navigate')) {
                try { g = JSON.parse(sessionStorage.getItem('lj-carrinho')) || {}; } catch (e) { /* modo privado */ }
            }
            compraveis.forEach(function (li) {
                var i = li.querySelector('input');
                i.value = Math.min(g[i.name] || 0, +li.dataset.max);   // o estoque pode ter baixado nesse meio-tempo
            });
            atualizar();
            mostrar();
        });

        // Bipar: cada codigo lido vale um toque no + daquele produto.
        var porEan = {}, bipe = lojinhaBipe(function (codigo) {
            var li = porEan[bipe.chave(codigo)];
            if (!li) { bipe.dizer('Não achei esse produto. Procure pelo nome.', { erro: true }); return; }
            var nome = nomeDe(li), mais = li.querySelector('.lj-mais');
            if (!mais) { bipe.dizer(nome + ' está esgotado.', { erro: true }); return; }
            if (mais.disabled) { bipe.dizer('Você já pegou todo o estoque de ' + nome + '.', { erro: true }); return; }
            mais.click();
            bipe.leu();
            bipe.dizer('✓ ' + nome + ' · ' + li.querySelector('.lj-n').textContent + ' no carrinho', { desfazer: function () {
                li.querySelector('.lj-menos').click();
                bipe.dizer('Tirei ' + nome + '.');
            } });
        });
        cards.forEach(function (li) {
            li.dataset.eans.split(',').forEach(function (c) { if (bipe.chave(c)) porEan[bipe.chave(c)] = li; });
        });
    })();
    </script>
    <?php endif; ?>

<?php elseif ($tela === 'pix'): ?>
    <h1>Pagar com Pix</h1>
    <div class="cartao">
        <?php foreach ($carrinho['itens'] as $i): ?>
            <div class="linha-topo"><span><?= (int) $i['qtd'] ?>x <?= e($i['descricao']) ?></span>
                <span><?= moeda($i['qtd'] * $i['preco']) ?></span></div>
        <?php endforeach; ?>
        <div class="linha-topo lj-total"><strong>Total</strong><strong><?= moeda($carrinho['total']) ?></strong></div>
    </div>
    <?php require APP . '/views/_lojinha_pix.php'; ?>
    <form method="post" action="/empresa/pago">
        <?= csrf_campo() ?>
        <input type="hidden" name="txid" value="<?= e($txid) ?>">
        <?php foreach ($carrinho['itens'] as $i): ?>
            <input type="hidden" name="qtd[<?= (int) $i['id'] ?>]" value="<?= (int) $i['qtd'] ?>">
        <?php endforeach; ?>
        <button class="botao" type="submit">Já paguei</button>
    </form>
    <p class="acoes"><a href="/empresa">Voltar</a></p>

<?php elseif ($tela === 'retorno' && $cobranca): ?>
    <h1>Pagamento confirmado</h1>
    <div class="cartao">
        <div class="linha-topo lj-total"><strong>Pago</strong><strong><?= moeda($cobranca['centavos'] / 100) ?></strong></div>
        <p class="ajuda"><?= data_fmt($cobranca['pago_em'], true) ?></p>
        <p><?= $cobranca['tipo'] === 'conta' ? 'Sua conta foi quitada. Obrigado!' : 'Tudo certo, pode pegar o seu produto. Obrigado!' ?></p>
    </div>
    <a class="botao" href="/empresa">Voltar à lojinha</a>

<?php elseif ($tela === 'retorno'): ?>
    <h1><?= $de_novo ? 'Confirmando seu pagamento…' : 'Ainda sem confirmação' ?></h1>
    <div class="cartao"><p><?= $de_novo
        ? 'Costuma levar alguns segundos. Pode deixar esta página aberta.'
        : 'Se você já pagou, não pague de novo: a confirmação entra sozinha assim que chegar. Se demorar, fale com o dono da lojinha.' ?></p></div>
    <?php if ($de_novo): ?><script>setTimeout(function () { location.replace(<?= json_encode($de_novo, JSON_HEX_TAG | JSON_HEX_AMP) ?>); }, 5000);</script><?php endif; ?>
    <a class="botao botao-alt" href="/empresa">Voltar à lojinha</a>

<?php elseif ($tela === 'conta'): ?>
    <a class="botao botao-alt lj-voltar" href="/empresa"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>Voltar às compras</a>
    <h1>Minha conta</h1>
    <?php if (!$pedidos): ?>
        <div class="cartao"><p>Nada em aberto. Obrigado!</p></div>
    <?php else: ?>
        <ul class="lista">
            <?php foreach ($pedidos as $p): ?>
            <li><div class="linha-cartao">
                <div class="linha-topo"><span><?= data_fmt($p['criado_em'], true) ?></span>
                    <span class="valor"><?= moeda($p['total']) ?></span></div>
                <div class="linha-baixo"><span><?= e($resumo[(int) $p['id']] ?? '') ?></span>
                    <?php if ($p['status'] === 'a_confirmar' && $p['forma'] === 'presencial'): ?><span class="selo">passar cartão ou voucher</span>
                    <?php elseif ($p['status'] === 'a_confirmar'): ?><span class="selo">pago<?= $p['avisou_em'] ? ' em ' . data_fmt($p['avisou_em'], true) : '' ?>, a confirmar</span><?php endif; ?>
                </div>
            </div></li>
            <?php endforeach; ?>
        </ul>
        <?php if ($total > 0): ?>
            <div class="cartao"><div class="linha-topo lj-total"><strong>Em aberto</strong><strong><?= moeda($total) ?></strong></div></div>
            <?php if ($auto): ?>
                <form method="post" action="/empresa/conta/pagar">
                    <?= csrf_campo() ?>
                    <?php if (!$cliente['email']): ?><label class="lj-email">E-mail <input name="email" type="email" maxlength="120" inputmode="email" autocomplete="email" placeholder="só na primeira vez"></label><?php endif; ?>
                    <button class="botao" type="submit">Pagar com Pix</button>
                    <p class="ajuda">Abre a página da InfinitePay. Depois de pagar, sua conta é zerada sozinha.</p>
                </form>
            <?php elseif ($codigo): ?>
                <?php require APP . '/views/_lojinha_pix.php'; ?>
                <form method="post" action="/empresa/conta/pago">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="txid" value="<?= e($txid) ?>">
                    <input type="hidden" name="ate" value="<?= (int) $ate ?>">
                    <button class="botao" type="submit">Já paguei</button>
                </form>
            <?php endif; ?>
            <form method="post" action="/empresa/conta/presencial">
                <?= csrf_campo() ?>
                <input type="hidden" name="ate" value="<?= (int) $ate ?>">
                <button class="botao botao-alt" type="submit">Pagar com cartão ou voucher</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
    <?php if (count($pedidos) > 4): // lista longa: o botao de cima ja saiu da tela ?>
        <a class="botao botao-alt lj-voltar" href="/empresa"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>Voltar às compras</a>
    <?php endif; ?>
<?php endif; ?>
