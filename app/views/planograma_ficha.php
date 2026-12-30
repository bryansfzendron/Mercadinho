<?php
/**
 * A ficha do Repor: bipar ou abrir um produto e ajustar no TouchPay.
 *
 * A unica tela do app que ESCREVE na loja de verdade: o preco digitado e o que
 * o cliente paga no caixa. Por isso nada e salvo no primeiro toque — o botao
 * mostra de/para e pede confirmacao, e o servidor rele o valor antes de gravar.
 *
 * O mercadinho e a ultima pergunta: a ficha mostra o que cada um tem hoje,
 * entao a escolha e feita olhando os numeros.
 *
 * @var array   $pdvs
 * @var ?string $erro
 */
?>
<div class="pr mn rp">
<a class="voltar" href="/planograma" data-voltar>← Repor</a>
<div class="gs-ola">
    <h1>Repor na gôndola</h1>
    <p>Nada muda no TouchPay antes de você conferir e confirmar.</p>
</div>
<?php if ($erro): ?><div class="aviso aviso-erro"><strong>TouchPay:</strong> <?= e($erro) ?></div><?php endif; ?>

<?php if (!$pdvs): ?>
    <?php if (!$erro): ?><div class="cartao gs-vazio"><?= icone('caixa') ?><b>Nenhum ponto de venda ainda</b><span>Puxe o espelho da loja em Configurações › Sincronizar.</span></div><?php endif; ?>
<?php else: ?>
<div id="planograma" class="pr"
     data-pdvs="<?= e(json_encode(array_map(static fn ($p) => [
         'id'    => (int) $p['id'],
         'nome'  => pdv_curto((string) $p['nome']),
         'plano' => (int) ($p['planograma_id'] ?? 0),
     ], $pdvs), JSON_UNESCAPED_UNICODE)) ?>">
    <section class="rp-bipar" aria-label="Bipar produto">
        <form id="pg-form">
            <button type="button" class="botao" data-camera><?= icone('camera') ?>Bipar</button>
            <label><input aria-label="Código de barras" id="pg-codigo" type="text" inputmode="numeric" placeholder="ou digite o código" autocomplete="off"></label>
            <button type="submit" class="botao rp-abrir">Abrir</button>
        </form>
    </section>
    <div id="pg-resultado" class="pr"></div>
</div>
<script src="/assets/scanner.js?v=4"></script>
<script src="/assets/camera.js?v=1"></script>
<script src="/assets/lista.js?v=2" defer></script>
<script src="/assets/planograma.js?v=14" defer></script>
<?php endif; ?>
</div>
