<?php
/**
 * O codigo Pix copia e cola com o botao de copiar. Sem QR: quem paga esta
 * no mesmo celular, e nao da para ler o QR da propria tela.
 * @var string $codigo
 */
?>
<div class="cartao">
    <p>Copie o código, abra o app do banco e escolha <strong>Pix Copia e Cola</strong>. O valor já vem preenchido.</p>
    <textarea class="lj-codigo" readonly rows="4" onclick="this.select()"><?= e($codigo) ?></textarea>
    <button class="botao botao-alt" type="button" onclick="
        var b = this, t = b.previousElementSibling;
        (navigator.clipboard ? navigator.clipboard.writeText(t.value) : Promise.reject())
            .catch(function () { t.select(); document.execCommand('copy'); })
            .finally(function () { b.textContent = 'Copiado!'; });">Copiar código Pix</button>
    <p class="ajuda">Depois de pagar, volte aqui e toque em “Já paguei”.</p>
</div>
