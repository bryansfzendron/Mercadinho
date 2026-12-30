<?php
/**
 * Busca com o botao Bipar ao lado, a camera e o aviso do que foi lido.
 * Quem inclui liga com lojinhaBipe(funcao). @var array $busca id e dica do campo
 */
?>
<div class="lj-achar">
    <input type="search" id="<?= e($busca['id']) ?>" placeholder="<?= e($busca['dica']) ?>" aria-label="Buscar por nome ou código de barras" autocomplete="off" enterkeyhint="search">
    <button type="button" class="botao" id="lj-bipar" aria-expanded="false" aria-controls="lj-camera"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 8V5a1 1 0 0 1 1-1h3M17 4h3a1 1 0 0 1 1 1v3M21 16v3a1 1 0 0 1-1 1h-3M7 20H4a1 1 0 0 1-1-1v-3M7 8.5v7M10.5 8.5v7M13.5 8.5v7M17 8.5v7"/></svg><span>Bipar</span></button>
</div>
<div class="camera-caixa larga oculto" id="lj-camera">
    <video muted playsinline></video>
    <div class="mira mira-larga"><b></b><i></i></div>
</div>
<div class="lj-bipe" id="lj-bipe" hidden><span role="status"></span><button type="button" id="lj-desfazer" hidden>Desfazer</button></div>
<script src="/assets/scanner.js?v=3"></script>
<script src="/assets/lojinha-bipe.js?v=1"></script>
