<?php
/** Bipar produto: consulta de preco e estoque. Nao lanca nada. */
$de_notas = ($_GET['de'] ?? '') === 'notas';
?>
<div class="pr mn">
<a class="voltar" href="<?= $de_notas ? '/notas' : '/produtos' ?>">← <?= $de_notas ? 'Notas' : 'Produtos' ?></a>
<div class="gs-ola">
    <h1>Bipar produto</h1>
    <p>Aponte para o código de barras para ver preço e estoque na hora.</p>
</div>
<div id="camera"></div>
<div id="resultado" class="pr" aria-live="polite"></div>
<section class="cartao" id="recentes" hidden>
    <h2>Últimas consultas</h2>
    <ul class="bp-recentes"></ul>
</section>
</div>
<script src="/assets/scanner.js?v=4"></script>
<script src="/assets/camera.js?v=1"></script>
<script src="/assets/bipar.js?v=1" defer></script>
