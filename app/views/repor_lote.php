<?php
/**
 * Repor em lote: conferir e gravar, uma linha por vez.
 *
 * O servidor corta a requisicao em ~30s e o TouchPay so aceita uma chamada
 * por item, entao quem conduz e o navegador (assets/repor-lote.js): confere
 * cada linha (le o TouchPay, nao escreve), mostra o de/para e so grava depois
 * do clique. O estado de cada linha mora no banco, entao fechar a aba ou
 * apertar F5 nao repete nem perde nada.
 *
 * @var array   $lote
 * @var array   $linhas  repor_linha_tela()
 * @var ?string $erro
 * @var array   $parecidos repor_lotes_parecidos()
 */
$destinos = array_values(array_unique(array_column($linhas, 'pdv')));
?>
<div class="pr mn rp">
<?php if (!empty($lote['nota_id'])): ?>
    <a class="voltar" href="/notas/<?= (int) $lote['nota_id'] ?>">← Nota</a>
<?php else: ?>
    <a class="voltar" href="/planograma/importar">← Repor em lote</a>
<?php endif; ?>
<div class="gs-ola">
    <h1>Conferir lote <?= (int) $lote['id'] ?></h1>
    <p><?= e($lote['arquivo'] ?: '') ?> · <?= e(data_fmt($lote['criado_em'], true)) ?></p>
</div>
<p class="rp-destino"><?= icone('pdv') ?><span>Vai repor em <b><?= e(implode(', ', $destinos)) ?></b></span></p>
<?php if ($erro): ?>
    <div class="aviso aviso-erro"><strong>TouchPay:</strong> <?= e($erro) ?></div>
<?php endif; ?>
<?php if ($parecidos): ?>
    <div class="aviso aviso-erro" id="lt-repetido" role="alert">
        <strong>Este lote parece repetido.</strong> Gravar vai somar a entrada outra vez.
        <ul>
            <?php foreach ($parecidos as $o): ?>
                <li><a href="/planograma/lote/<?= (int) $o['id'] ?>"><?= e($o['arquivo'] ?: 'Lote ' . $o['id']) ?></a>, <?= e(data_fmt($o['criado_em'], true)) ?>: já somou entrada em <?= (int) $o['entradas'] ?> dos mesmos produtos em <?= e(pdv_curto((string) $o['pdv'])) ?>.</li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div id="lote" class="pr" data-lote="<?= (int) $lote['id'] ?>" data-destinos="<?= e(implode(', ', $destinos)) ?>"
     data-linhas="<?= e(json_encode($linhas, JSON_UNESCAPED_UNICODE)) ?>">
    <section class="cartao">
        <div class="progresso" id="lt-progresso">
            <div class="progresso-barra"><span id="lt-barra"></span></div>
            <p class="gs-sub progresso-texto" id="lt-texto"></p>
        </div>
        <ul class="rp-conta-lote" id="lt-resumo"></ul>
        <p id="lt-aviso" aria-live="polite">Conferindo no TouchPay… nada é gravado nesta etapa.</p>
        <button id="lt-gravar" class="botao" type="button" disabled>Gravar</button>
        <button id="lt-repetir" class="botao botao-alt" type="button" hidden>Tentar de novo as que falharam</button>
        <?php if (!empty($lote['nota_id'])): ?>
            <a class="botao botao-alt" href="/notas/<?= (int) $lote['nota_id'] ?>/repor">Repor o resto da nota em outro PDV</a>
        <?php endif; ?>
    </section>

    <section class="cartao" id="lt-sem" hidden>
        <h2>Códigos não reconhecidos</h2>
        <p class="gs-sub">O TouchPay não tem estes códigos. Corrija o código, busque pelo nome ou ignore. Eles não entram na gravação.</p>
        <ul class="rp-sem" id="lt-sem-lista"></ul>
        <p class="gs-sub">O produto não existe lá? Peça o cadastro com a lista e depois confira de novo.</p>
        <div class="rp-dois">
            <a class="botao botao-alt" href="/planograma/lote/<?= (int) $lote['id'] ?>/sem-cadastro.csv">Baixar lista (CSV)</a>
            <button id="lt-copiar" class="botao botao-alt" type="button">Copiar texto</button>
        </div>
        <button id="lt-reconferir" class="botao botao-alt" type="button">Conferir de novo</button>
    </section>

    <section class="cartao">
        <h2>Produtos do lote</h2>
        <ul class="rp-log" id="lt-corpo"></ul>
    </section>
</div>
</div>
<script src="/assets/repor-lote.js?v=2"></script>
