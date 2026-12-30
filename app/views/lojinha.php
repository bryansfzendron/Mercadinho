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
    <h1>Olá, <?= e($primeiro_nome) ?></h1>
    <?php if ($devendo > 0): ?>
        <a class="cartao lj-conta" href="/empresa/conta">
            <span class="lj-conta-icone"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3l2 1.5L9.5 3 12 4.5 14.5 3 17 4.5 19 3v18l-2-1.5-2.5 1.5-2.5-1.5L9.5 21 7 19.5 5 21z"/><path d="M9 9.5h6M9 13.5h6"/></svg></span>
            <span class="lj-conta-nome">Sua conta</span>
            <strong class="lj-conta-valor"><?= moeda($devendo) ?></strong>
            <svg class="lj-conta-seta" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>
        </a>
    <?php endif; ?>

    <?php if (!$itens): ?>
        <div class="cartao"><p>Nenhum produto no momento.</p></div>
    <?php else: ?>
    <form method="post" action="/empresa/pedido" id="lj-form">
        <?= csrf_campo() ?>
        <div id="lj-catalogo">
        <div class="lj-achar">
            <input type="search" id="lj-busca" placeholder="Nome ou código" aria-label="Buscar por nome ou código de barras" autocomplete="off" enterkeyhint="search">
            <button type="button" class="botao" id="lj-bipar" aria-expanded="false" aria-controls="lj-camera"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 8V5a1 1 0 0 1 1-1h3M17 4h3a1 1 0 0 1 1 1v3M21 16v3a1 1 0 0 1-1 1h-3M7 20H4a1 1 0 0 1-1-1v-3M7 8.5v7M10.5 8.5v7M13.5 8.5v7M17 8.5v7"/></svg><span>Bipar</span></button>
        </div>
        <div class="camera-caixa larga oculto" id="lj-camera">
            <video muted playsinline></video>
            <div class="mira mira-larga"><b></b><i></i></div>
        </div>
        <div class="lj-bipe" id="lj-bipe" hidden><span role="status"></span><button type="button" id="lj-desfazer" hidden>Desfazer</button></div>
        <p class="ajuda" id="lj-nada" role="status" hidden>Nenhum produto encontrado.</p>
        <ul class="lista" id="lj-itens-lista">
            <?php foreach ($itens as $i): ?>
            <li data-eans="<?= e((string) $i['eans']) ?>"><div class="linha-cartao lj-item">
                <?php if ($i['imagem']): ?><img src="<?= e($i['imagem']) ?>" alt="" loading="lazy"><?php endif; ?>
                <span class="lj-nome"><span class="forte"><?= e($i['descricao']) ?></span>
                    <span class="ajuda"><?= moeda($i['preco']) ?></span></span>
                <span class="lj-qtd lj-zero">
                    <button type="button" class="lj-menos" aria-label="Tirar um">−</button>
                    <span class="lj-n">0</span>
                    <button type="button" class="lj-mais" aria-label="Adicionar <?= e($i['descricao']) ?>">+</button>
                    <input type="hidden" name="qtd[<?= (int) $i['id'] ?>]" value="0" data-preco="<?= e($i['preco']) ?>">
                </span>
            </div></li>
            <?php endforeach; ?>
        </ul>
        <button type="button" class="botao" id="lj-ver" hidden>
            <span>Ver carrinho</span> <span id="lj-itens"></span> <strong id="lj-ver-total"></strong>
        </button>
        </div>
        <div id="lj-tela" hidden>
            <button type="button" class="botao botao-alt lj-voltar" id="lj-sair"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>Voltar às compras</button>
            <h1 id="lj-titulo" tabindex="-1">Carrinho</h1>
            <ul class="lista" id="lj-carrinho"></ul>
            <div class="cartao lj-total"><strong>Total</strong> <strong id="lj-total"></strong></div>
            <div class="lj-pagar">
            <?php if (lojinha_ip_ok() && !$cliente['email']): ?>
                <label class="lj-email">E-mail <input name="email" type="email" maxlength="120" inputmode="email" autocomplete="email" placeholder="só na primeira vez"></label>
            <?php endif; ?>
            <?php if (lojinha_pix_ok() || lojinha_ip_ok()): ?>
                <button class="botao" type="submit" name="acao" value="pix">Pagar com Pix</button>
            <?php endif; ?>
            <button class="botao botao-alt" type="submit" name="acao" value="presencial">Pagar com cartão ou voucher</button>
            <button class="botao botao-alt" type="submit" name="acao" value="conta">Anotar na minha conta</button>
            </div>
        </div>
    </form>
    <script src="/assets/scanner.js?v=3"></script>
    <script>
    (function () {
        var f = document.getElementById('lj-form'), busca = document.getElementById('lj-busca');
        // So esconde as linhas: o que ja esta no carrinho continua valendo.
        function limpo(t) { return t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9 ]+/g, ''); }
        function filtrar() {
            var partes = limpo(busca.value).split(/\s+/).filter(Boolean), achou = 0;
            // So numeros, 3 ou mais: vale tambem qualquer pedaco do codigo de barras.
            var cod = busca.value.replace(/[\s.-]/g, '');
            cod = /^\d{3,}$/.test(cod) ? cod : '';
            document.querySelectorAll('#lj-itens-lista > li').forEach(function (li) {
                var nome = limpo(li.querySelector('.forte').textContent).replace(/ /g, '');   // "redbull" acha "RED BULL"
                li.hidden = !partes.every(function (p) { return nome.indexOf(p) >= 0; })
                    && !(cod && li.dataset.eans.split(',').some(function (c) { return c && ('00' + c).indexOf(cod) >= 0; }));
                if (!li.hidden) achou++;
            });
            document.getElementById('lj-nada').hidden = achou > 0;
        }
        busca.addEventListener('input', filtrar);
        window.addEventListener('pageshow', filtrar);
        // Enter fecha o teclado; sem isto enviaria o carrinho.
        busca.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); busca.blur(); } });
        f.addEventListener('click', function (ev) {
            var b = ev.target.closest('.lj-mais, .lj-menos');
            if (!b) return;
            var q = b.closest('.lj-qtd'), inp = q.querySelector('input');
            var n = Math.max(0, Math.min(<?= LOJINHA_QTD_MAX ?>, (parseInt(inp.value, 10) || 0) + (b.classList.contains('lj-mais') ? 1 : -1)));
            inp.value = n;
            atualizar();
            if (!total && naTela()) sair();
            desfazer.hidden = true;   // mexeu depois do bipe: desfazer tiraria outra coisa
        });

        var ver = document.getElementById('lj-ver'), lista = document.getElementById('lj-carrinho'), desfazer = document.getElementById('lj-desfazer');
        var rolagem = 0, total = 0;
        function reais(v) { return v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); }
        function atualizar() {
            var foco = lista.contains(document.activeElement) ? document.activeElement.getAttribute('aria-label') : null, soma = 0;
            var g = {};
            total = 0;
            lista.textContent = '';
            document.querySelectorAll('#lj-itens-lista > li').forEach(function (li) {
                var inp = li.querySelector('input'), n = parseInt(inp.value, 10) || 0;
                li.querySelector('.lj-n').textContent = n;
                li.querySelector('.lj-qtd').classList.toggle('lj-zero', n === 0);
                if (!n) return;
                g[inp.name] = n; total += n; soma += n * parseFloat(inp.dataset.preco);
                lista.appendChild(linha(li, n, n * parseFloat(inp.dataset.preco)));
            });
            try { sessionStorage.setItem('lj-carrinho', JSON.stringify(g)); } catch (e) { /* modo privado */ }
            ver.hidden = !total;
            document.getElementById('lj-itens').textContent = total + (total === 1 ? ' item' : ' itens');
            document.getElementById('lj-total').textContent = document.getElementById('lj-ver-total').textContent = reais(soma);
            if (foco) lista.querySelectorAll('button').forEach(function (b) { if (b.getAttribute('aria-label') === foco) b.focus(); });
        }
        /** A linha do carrinho espelha a do catalogo: o - e o + daqui tocam nos de la. */
        function linha(li, n, subtotal) {
            var fora = document.createElement('li'), l = document.createElement('div'), qtd = document.createElement('span');
            var foto = li.querySelector('img'), nome = li.querySelector('.lj-nome').cloneNode(true), texto = li.querySelector('.forte').textContent;
            l.className = 'linha-cartao lj-item'; qtd.className = 'lj-qtd';
            nome.querySelector('.ajuda').textContent = reais(subtotal);
            [['−', '.lj-menos', 'Tirar um '], [n], ['+', '.lj-mais', 'Mais um ']].forEach(function (d) {
                var e = document.createElement(d[1] ? 'button' : 'span');
                e.textContent = d[0];
                if (d[1]) {
                    e.type = 'button';
                    e.setAttribute('aria-label', d[2] + texto);
                    e.addEventListener('click', function () { li.querySelector(d[1]).click(); });
                } else { e.className = 'lj-n'; }
                qtd.appendChild(e);
            });
            if (foto) l.appendChild(foto.cloneNode());
            l.append(nome, qtd);
            fora.appendChild(l);
            return fora;
        }

        // O carrinho e uma tela no historico: o voltar do celular cai no catalogo, nao fora da lojinha.
        function naTela() { return !!(history.state && history.state.carrinho); }
        function sair() { history.back(); }
        function mostrar() {
            var sim = naTela() && total > 0, tela = document.getElementById('lj-tela');
            if (naTela() && !sim) history.replaceState(null, '', '/empresa');   // recarregou: o carrinho zerou
            if (sim !== tela.hidden) return;
            if (sim) { rolagem = window.scrollY; fechar(); dizer(''); }
            tela.hidden = !sim;
            document.getElementById('lj-catalogo').hidden = sim;
            f.parentNode.classList.toggle('lj-no-carrinho', sim);
            window.scrollTo(0, sim ? 0 : rolagem);
            if (sim) document.getElementById('lj-titulo').focus({ preventScroll: true });
        }
        ver.addEventListener('click', function () { history.pushState({ carrinho: 1 }, '', '#carrinho'); mostrar(); });
        document.getElementById('lj-sair').addEventListener('click', sair);
        window.addEventListener('popstate', mostrar);
        // Voltou da pagina de pagamento ou recarregou: o carrinho continua. Entrada nova (ou pedido
        // feito, que cai aqui de novo) comeca vazia, e o voltar nao ressuscita o que ja foi anotado.
        window.addEventListener('pageshow', function (ev) {
            var nav = performance.getEntriesByType('navigation')[0], g = {};
            if (ev.persisted || (nav && nav.type !== 'navigate')) {
                try { g = JSON.parse(sessionStorage.getItem('lj-carrinho')) || {}; } catch (e) { /* modo privado */ }
            }
            f.querySelectorAll('input[data-preco]').forEach(function (i) { i.value = g[i.name] || 0; });
            atualizar();
            mostrar();
        });

        // Bipar: a camera fica aberta e cada codigo lido vale um toque no + daquele produto.
        var btn = document.getElementById('lj-bipar'), caixa = document.getElementById('lj-camera'), msg = document.getElementById('lj-bipe');
        var leitor = null, vez = 0, ultimo = '', quando = 0, porEan = {};
        // Cada leitor devolve o codigo americano com ou sem zero na frente.
        function chave(c) { return String(c).replace(/\D/g, '').replace(/^0+/, ''); }
        document.querySelectorAll('#lj-itens-lista > li').forEach(function (li) {
            li.dataset.eans.split(',').forEach(function (c) { if (chave(c)) porEan[chave(c)] = li; });
        });
        function dizer(texto, erro) { msg.firstElementChild.textContent = texto; desfazer.hidden = true; msg.hidden = !texto; msg.classList.toggle('lj-bipe-erro', !!erro); }
        function aoBipar(codigo) {
            // Produto parado na mira e lido sem parar: so conta de novo depois de sair dela.
            var agora = Date.now(), repetido = codigo === ultimo && agora - quando < 4000;
            ultimo = codigo; quando = agora;
            if (repetido) return;
            var li = porEan[chave(codigo)];
            if (!li) { dizer('Não achei esse produto. Procure pelo nome.', true); return; }
            li.querySelector('.lj-mais').click();
            if (navigator.vibrate) navigator.vibrate(60);
            caixa.classList.add('leu');
            setTimeout(function () { caixa.classList.remove('leu'); }, 500);
            dizer('✓ ' + li.querySelector('.forte').textContent + ' · ' + li.querySelector('.lj-n').textContent + ' no carrinho');
            desfazer.hidden = false;
            desfazer.onclick = function () {
                li.querySelector('.lj-menos').click();
                dizer('Tirei ' + li.querySelector('.forte').textContent + '.');
            };
        }
        function fechar() {
            vez++;
            if (leitor) leitor.parar();
            leitor = null;
            caixa.classList.add('oculto');
            caixa.classList.remove('ligada');
            btn.querySelector('span').textContent = 'Bipar';
            btn.setAttribute('aria-expanded', 'false');
        }
        async function abrir() {
            var minha = ++vez;
            ultimo = '';
            caixa.classList.remove('oculto');
            btn.querySelector('span').textContent = 'Fechar';
            btn.setAttribute('aria-expanded', 'true');
            dizer('Abrindo a câmera…');
            try {
                var l = await Scanner.iniciar(caixa.querySelector('video'), Scanner.BARRAS, function (c) { if (minha === vez) aoBipar(c); });
                if (minha !== vez) { l.parar({ liberar: btn.getAttribute('aria-expanded') !== 'true' }); return; }   // fechou enquanto abria
                leitor = l;
                caixa.classList.add('ligada');
                if (!ultimo) dizer('Aponte para o código de barras.');
            } catch (e) {
                if (minha !== vez) return;
                fechar();
                dizer(e.semPermissao ? 'Sem permissão para usar a câmera. Libere nas configurações do navegador.' : e.message, true);
            }
        }
        btn.addEventListener('click', function () {
            if (btn.getAttribute('aria-expanded') === 'true') { fechar(); dizer(''); } else { abrir(); }
        });
        window.addEventListener('pagehide', fechar);
        document.addEventListener('visibilitychange', function () { if (document.hidden && leitor) { fechar(); dizer(''); } });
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
