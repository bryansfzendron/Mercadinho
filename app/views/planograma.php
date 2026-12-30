<?php
/**
 * Repor: o que esta acabando em cada mercadinho, do mais urgente para o menos.
 * Cada card e um produto em UM mercadinho; "Repor" abre a ficha com o PDV e a
 * quantidade sugerida, e so la alguma coisa e gravada.
 *
 * @var array  $fila      os que estao a vista, de reposicao_fila()
 * @var int    $achou     quantos os filtros acharam @var int $total sem o de urgencia
 * @var array  $contagem  urgencia => quantos
 * @var array  $por_ler   PDVs cuja quantidade necessaria ainda nao foi lida
 * @var array  $pdvs @var int $pdv_id @var string $busca @var string $urg @var ?array $sync
 * @var array  $log       de planograma_log_agrupar()
 */
$milhar = static fn ($n): string => number_format((float) $n, 0, ',', '.');
$atuais = ['q' => $busca, 'pdv' => $pdv_id ?: '', 'u' => $urg];
$link = static fn (array $troca): string => '/planograma?' . http_build_query(array_filter($troca + $atuais, static fn ($v): bool => $v !== ''));
$selos = ['zerado' => 'Zerado', 'critico' => 'Crítico', 'necessario' => 'Abaixo do necessário'];
$un = static fn (float $n): string => qtd_fmt($n) . ' un';
?>
<div class="pr gs ct rp" data-lista>
<div class="ct-topo"><a class="voltar" href="/loja">← Loja</a><?= puxar_linha($sync) ?></div>
<div class="gs-ola">
    <h1>Repor</h1>
    <p>O que está acabando em cada mercadinho</p>
</div>
<?= conta_aviso_loja() ?>

<?php if (!$pdvs): ?>
    <div class="cartao gs-vazio"><?= icone('caixa') ?><b>Nenhum ponto de venda ainda</b><span>Arraste a tela para baixo para buscar preços e estoque.</span></div>
<?php else: ?>
<section class="rp-bipar" aria-label="Repor bipando">
    <div class="rp-bipar-topo">
        <div><h2>Repor bipando</h2><p>Na gôndola, bipe o produto e ajuste preço, entrada, validade e estoque.</p></div>
        <a href="/planograma/importar">Em lote</a>
    </div>
    <form method="get" action="/planograma/ficha" data-bipar>
        <button type="button" class="botao" data-camera><?= icone('camera') ?>Ligar câmera</button>
        <label><input aria-label="Código de barras" name="codigo" inputmode="numeric" placeholder="ou digite o código" autocomplete="off" required></label>
        <button type="submit" class="botao rp-abrir">Abrir</button>
    </form>
</section>

<form method="get" action="/planograma" class="pr-busca" role="search" data-ao-vivo>
    <?php foreach (['pdv' => $pdv_id ?: '', 'u' => $urg] as $k => $v): if ($v !== ''): ?><input type="hidden" name="<?= $k ?>" value="<?= e((string) $v) ?>"><?php endif; endforeach; ?>
    <label class="vf-busca"><?= icone('busca') ?><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Buscar nome ou código..."
        aria-label="Buscar nome ou código" enterkeyhint="search" autocomplete="off" autocorrect="off" spellcheck="false">
        <button type="button" class="ct-limpar" data-limpar aria-label="Limpar busca" <?= $busca === '' ? 'hidden' : '' ?>>×</button></label>
</form>

<div class="pr" data-resultado>
<?php if (count($pdvs) > 1): ?>
<nav class="vt-chips pr-chips" aria-label="Mercadinho">
    <a href="<?= e($link(['pdv' => ''])) ?>" <?= $pdv_id === 0 ? 'aria-current="true"' : '' ?>>Todos</a>
    <?php foreach ($pdvs as $p): ?>
        <a href="<?= e($link(['pdv' => (int) $p['id']])) ?>" <?= $pdv_id === (int) $p['id'] ? 'aria-current="true"' : '' ?>><?= e(pdv_curto((string) $p['nome'])) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
<nav class="vt-chips pr-chips" aria-label="Urgência">
    <a href="<?= e($link(['u' => ''])) ?>" <?= $urg === '' ? 'aria-current="true"' : '' ?>>Tudo · <?= $milhar($total) ?></a>
    <?php foreach (reposicao_urgencias() as $chave => $rotulo): ?>
        <a href="<?= e($link(['u' => $chave])) ?>" class="<?= $chave === 'zerado' && ($contagem[$chave] ?? 0) > 0 ? 'pr-urgente' : '' ?>" <?= $urg === $chave ? 'aria-current="true"' : '' ?>><?= $rotulo ?> · <?= $milhar($contagem[$chave] ?? 0) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($por_ler): ?>
    <p class="aviso aviso-info">A quantidade necessária de <strong><?= e(implode(', ', array_map(static fn (array $p): string => pdv_curto((string) $p['nome']), $por_ler))) ?></strong>
        ainda não foi lida do TouchPay. Arraste a tela para baixo para sincronizar.</p>
<?php endif; ?>

<?php if ($fila): ?>
<p class="gs-sub ct-criterio">Primeiro o zerado, depois quem está no crítico ou abaixo e quem está abaixo do necessário. Em cada grupo, o que mais vendeu em 30 dias e a maior falta. O estoque é o do TouchPay: confira na gôndola.</p>
<ul class="pr-lista">
    <?php foreach ($fila as $f):
        $val = $f['validade'] ? validade_estado($f['validade']) : null;
        $ficha = '/planograma/ficha?' . http_build_query(['codigo' => $f['codigo'], 'pdv' => $f['pdv_id']]);
        $falta = max(1, $f['falta']); ?>
        <li><div class="pr-card rp-card">
            <?= produto_miniatura($f['nome'], $f['imagem']) ?>
            <div class="pr-titulo">
                <span class="pr-selos"><span class="pr-selo rp-<?= $f['urgencia'] ?>"><?= $selos[$f['urgencia']] ?> · <?= e($f['pdv']) ?></span></span>
                <a class="pr-nome" href="<?= e($ficha) ?>"><?= e($f['nome']) ?></a>
            </div>
            <div class="rp-dados">
                <p class="rp-estoque"><b><?= $un($f['estoque']) ?></b> em <?= e($f['pdv']) ?> · necessário <?= qtd_fmt($f['necessaria']) ?> · crítico <?= qtd_fmt($f['critico']) ?></p>
                <?php if ($f['outros']): ?><p><?= e(implode(' · ', array_map(static fn (array $o): string => $o['pdv'] . ' ' . ($o['estoque'] > 0 ? $un($o['estoque']) : 'zerado'), $f['outros']))) ?></p><?php endif; ?>
                <p><?= $f['preco'] !== null ? moeda($f['preco']) : 'sem preço' ?> · <?= $f['vendidos'] > 0 ? 'vendeu ' . qtd_fmt($f['vendidos']) . ' em 30 dias' : 'sem venda em 30 dias' ?><?php if ($val): ?> · <span class="ct-<?= $val['classe'] ?: 'normal' ?>"><?= e($val['texto']) ?></span><?php endif; ?></p>
            </div>
            <div class="rp-acao" data-sugestao="<?= $falta ?>">
                <button type="button" data-passo="-1" aria-label="Menos um" <?= $falta <= 1 ? 'disabled' : '' ?>>−</button>
                <button type="button" data-passo="1" aria-label="Mais um">+</button>
                <a class="botao" data-repor aria-label="Repor <?= $falta ?> de <?= e($f['nome']) ?> em <?= e($f['pdv']) ?>"
                   href="<?= e($ficha . '&' . http_build_query(['entrada' => $falta, 'estoque' => $f['estoque']])) ?>">Repor <b><?= $falta ?></b></a>
            </div>
        </div></li>
    <?php endforeach; ?>
</ul>
<div class="pr-mais" data-mais>
    <p aria-live="polite">Mostrando <?= $milhar(count($fila)) ?> de <?= $milhar($achou) ?> para repor · cada card é um produto em um mercadinho</p>
    <?php if ($achou > count($fila)): ?>
        <a class="botao botao-alt" href="<?= e($link(['n' => count($fila) + PRODUTOS_POR_PAGINA])) ?>">Mostrar mais <?= min(PRODUTOS_POR_PAGINA, $achou - count($fila)) ?></a>
    <?php endif; ?>
</div>
<?php elseif ($busca !== '' || ($urg !== '' && $total > 0)): ?>
    <div class="cartao gs-vazio"><?= icone('busca') ?><b>Nada para repor com estes filtros</b><a class="botao" href="/planograma">Limpar busca e filtros</a></div>
<?php elseif (!$por_ler): ?>
    <div class="cartao gs-vazio"><?= icone('repor') ?><b>Nada para repor agora 🎉</b><span><?= e(ucfirst(sync_ultimo_texto(sync_ultimo()) ?? 'ainda não sincronizado')) ?>.</span></div>
<?php endif; ?>
</div>

<?php if ($log): ?>
<section class="cartao">
    <div class="rp-titulo"><h2>Últimas alterações</h2><a href="/planograma/historico">Ver todas</a></div>
    <?php require __DIR__ . '/planograma_log.php'; ?>
</section>
<?php endif; ?>
<?php endif; ?>
</div>
<script src="/assets/scanner.js?v=4" defer></script>
<script src="/assets/camera.js?v=1" defer></script>
<script src="/assets/lista.js?v=3" defer></script>
<script src="/assets/repor.js?v=1" defer></script>
