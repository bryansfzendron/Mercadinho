<?php
/**
 * Todas as alteracoes feitas pelo app no TouchPay.
 *
 * @var array $grupos @var int $linhas @var int $antes @var ?int $proxima @var int $total
 */
$milhar = static fn (int $n): string => number_format($n, 0, ',', '.');
$log = $grupos;
?>
<div class="pr mn rp">
<a class="voltar" href="/planograma">← Repor</a>
<div class="gs-ola">
    <h1>Alterações</h1>
    <p>O que foi mudado no TouchPay por este app. Toque para abrir o produto.</p>
</div>
<?php if (!$log): ?>
    <div class="cartao gs-vazio"><?= icone('relogio') ?><b>Nenhuma alteração registrada</b></div>
<?php else: ?>
<section class="cartao"><?php require __DIR__ . '/planograma_log.php'; ?></section>
<div class="pr-mais">
    <p>Alterações <?= $milhar($antes + 1) ?> a <?= $milhar($antes + $linhas) ?> de <?= $milhar($total) ?> · as do mesmo produto aparecem juntas</p>
    <?php if ($proxima !== null): ?><a class="botao botao-alt" href="/planograma/historico?antes=<?= $proxima ?>">Mais antigas</a><?php endif; ?>
    <?php if ($antes > 0): ?><a href="/planograma/historico">Voltar às mais recentes</a><?php endif; ?>
</div>
<?php endif; ?>
</div>
