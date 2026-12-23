<?php
/**
 * /empresa — a tela de quem compra na lojinha (app/lojinha.php).
 * @var string $tela fechada | cadastro | catalogo | pix | conta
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
        <p>Primeira vez por aqui? Diga quem é você. O celular fica lembrado.</p>
        <label>Seu nome
            <input name="nome" required maxlength="120" autocomplete="name" autofocus>
        </label>
        <label>WhatsApp com DDD
            <input name="whatsapp" type="tel" required inputmode="tel" autocomplete="tel" placeholder="(11) 91234-5678">
        </label>
        <button class="botao" type="submit">Entrar</button>
        <p class="ajuda">Já tem cadastro e trocou de celular? Peça o seu link ao dono da lojinha.</p>
    </form>

<?php elseif ($tela === 'catalogo'): ?>
    <h1>Olá, <?= e($primeiro_nome) ?></h1>
    <?php if ($devendo > 0): ?>
        <a class="cartao lj-conta" href="/empresa/conta">
            <span>Sua conta</span><span class="valor"><?= moeda($devendo) ?></span>
        </a>
    <?php endif; ?>
    <?php if (!$cliente['aprovado']): ?>
        <div class="aviso aviso-info">Seu cadastro está esperando aprovação. Até lá, dá para comprar no Pix.</div>
    <?php endif; ?>

    <?php if (!$itens): ?>
        <div class="cartao"><p>Nenhum produto no momento.</p></div>
    <?php else: ?>
    <form method="post" action="/empresa/pedido" id="lj-form">
        <?= csrf_campo() ?>
        <ul class="lista">
            <?php foreach ($itens as $i): ?>
            <li><label class="linha-cartao lj-item">
                <?php if ($i['imagem']): ?><img src="<?= e($i['imagem']) ?>" alt="" loading="lazy"><?php endif; ?>
                <span class="lj-nome"><span class="forte"><?= e($i['descricao']) ?></span>
                    <span class="ajuda"><?= moeda($i['preco']) ?></span></span>
                <input type="number" name="qtd[<?= (int) $i['id'] ?>]" min="0" max="<?= LOJINHA_QTD_MAX ?>"
                       value="0" inputmode="numeric" data-preco="<?= e($i['preco']) ?>" aria-label="Quantidade">
            </label></li>
            <?php endforeach; ?>
        </ul>
        <div class="lj-fim">
            <p class="lj-total">Total <strong id="lj-total">R$ 0,00</strong></p>
            <?php if (lojinha_pix_ok()): ?>
                <button class="botao" type="submit" name="acao" value="pix">Pagar com Pix</button>
            <?php endif; ?>
            <?php if ($cliente['aprovado']): ?>
                <button class="botao botao-alt" type="submit" name="acao" value="conta">Anotar na minha conta</button>
            <?php endif; ?>
        </div>
    </form>
    <script>
    (function () {
        var f = document.getElementById('lj-form'), t = document.getElementById('lj-total');
        f.addEventListener('input', function () {
            var s = 0;
            f.querySelectorAll('input[data-preco]').forEach(function (i) {
                s += (parseInt(i.value, 10) || 0) * parseFloat(i.dataset.preco);
            });
            t.textContent = s.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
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

<?php elseif ($tela === 'conta'): ?>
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
                    <?php if ($p['status'] === 'a_confirmar'): ?><span class="selo">pago, a confirmar</span><?php endif; ?>
                </div>
            </div></li>
            <?php endforeach; ?>
        </ul>
        <?php if ($total > 0): ?>
            <div class="cartao"><div class="linha-topo lj-total"><strong>Em aberto</strong><strong><?= moeda($total) ?></strong></div></div>
            <?php if ($codigo): ?>
                <?php require APP . '/views/_lojinha_pix.php'; ?>
                <form method="post" action="/empresa/conta/pago">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="txid" value="<?= e($txid) ?>">
                    <input type="hidden" name="ate" value="<?= (int) $ate ?>">
                    <button class="botao" type="submit">Já paguei</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
    <p class="acoes"><a href="/empresa">Voltar às compras</a></p>
<?php endif; ?>
