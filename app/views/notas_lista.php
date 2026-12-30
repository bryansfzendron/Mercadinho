<?php
/**
 * Minhas notas: quanto gastei, com quem, e o que falta conferir. Tema claro,
 * em assets/gestao.css; o "Mostrar mais" e o voltar estao em assets/lista.js.
 *
 * @var array  $notas        as que estao a vista, com fornecedor e selo
 * @var array  $resumo       gasto, notas, linhas e variacao do periodo
 * @var array  $periodos @var string $p @var array $periodo o escolhido
 * @var string $busca @var bool $conferir @var int $forn @var string $ordem
 * @var array  $fornecedores id => nome, os do periodo
 * @var array  $contagem     filtro => quantas
 * @var array  $achou        quantas a busca e os filtros acharam, e quanto somam
 * @var int    $paradas_fora notas com erro ou processando fora do periodo escolhido
 * @var int    $itens_suspeitos itens que parecem caixa lancada como unidade, em todas as notas
 */
$link = static fn (array $troca): string => '/notas?' . http_build_query(array_filter($troca + [
    'p' => $p === 'mes' ? '' : $p, 'q' => $busca, 'f' => $conferir ? 'conferir' : '', 'forn' => $forn, 'ordem' => $ordem === 'data' ? '' : $ordem,
]));
$n0 = static fn (int $n): string => number_format($n, 0, ',', '.');
$plural = static fn (int $n, string $um, string $varios): string => number_format($n, 0, ',', '.') . ' ' . ($n === 1 ? $um : $varios);
$filtrada = $busca !== '' || $conferir || $forn > 0;
?>
<div class="pr" data-lista>
<div class="gs-ola">
    <h1>Minhas notas</h1>
    <p>Compras lançadas dos seus mercadinhos</p>
</div>

<nav class="nt-entrada" aria-label="Lançar compra">
    <a href="/escanear"><?= icone('qr') ?><b>Escanear</b><span>QR Code do cupom</span></a>
    <a href="/manual"><?= icone('nota') ?><b>Manual</b><span>digitar os itens</span></a>
    <a href="/importar"><?= icone('lista') ?><b>Planilha</b><span>arquivo Excel ou CSV</span></a>
</nav>
<?php // Fora do grupo: bipar consulta, nao lanca nada. ?>
<a class="vt-link nt-consulta" href="/bipar?de=notas"><?= icone('codigo') ?>Bipar produto: ver preço e estoque</a>

<section class="gs-venda" aria-label="Total gasto">
    <nav class="gs-abas" aria-label="Período">
        <?php foreach ($periodos as $chave => $x): ?>
            <a href="<?= e($link(['p' => $chave === 'mes' ? '' : $chave])) ?>" <?= $p === $chave ? 'aria-current="true"' : '' ?>><?= $x['rotulo'] ?></a>
        <?php endforeach; ?>
    </nav>
    <p class="gs-rotulo">Total gasto · <?= e($periodo['titulo']) ?></p>
    <p class="gs-valor"><?= moeda($resumo['total']) ?></p>
    <?php if ($resumo['variacao'] !== null): $sobe = $resumo['variacao'] >= 0; ?>
        <p class="gs-contra <?= $sobe ? 'gs-queda' : 'gs-alta' ?>"><span aria-hidden="true"><?= $sobe ? '▲' : '▼' ?></span>
            <b><?= number_format(abs($resumo['variacao']), 0, ',', '.') ?>%</b> <?= $sobe ? 'a mais' : 'a menos' ?> que <?= e($periodo['contra']) ?></p>
    <?php endif; ?>
    <?php if ($resumo['notas'] > 0): ?>
        <p class="nt-contexto"><?= $plural($resumo['notas'], 'nota', 'notas') ?> · <?= $plural($resumo['linhas'], 'linha', 'linhas') ?> · ticket médio <?= moeda($resumo['total'] / $resumo['notas']) ?></p>
    <?php endif; ?>
</section>

<?php if ($itens_suspeitos > 0): ?>
    <a class="gs-alerta" href="/notas/discrepancias"><?= icone('alerta') ?>
        <span><?= $plural($itens_suspeitos, 'item parece', 'itens parecem') ?> caixa lançada como unidade, e isso distorce o custo das vendas.</span><b>Conferir</b></a>
<?php endif; ?>

<?php if ($paradas_fora > 0): ?>
    <a class="gs-alerta" href="/notas?p=tudo&amp;f=conferir#achar"><?= icone('alerta') ?>
        <span><?= $plural($paradas_fora, 'nota de outro período espera', 'notas de outros períodos esperam') ?> revisão ou não terminaram de importar.</span><b>Conferir</b></a>
<?php endif; ?>

<?php // Buscar e filtrar caem aqui: no celular o resultado ficaria abaixo da dobra. ?>
<div id="achar"></div>
<form method="get" action="/notas#achar" class="pr-busca" role="search">
    <?php foreach (['p' => $p === 'mes' ? '' : $p, 'f' => $conferir ? 'conferir' : '', 'forn' => $forn ?: '', 'ordem' => $ordem === 'data' ? '' : $ordem] as $k => $v): if ($v !== ''): ?>
        <input type="hidden" name="<?= $k ?>" value="<?= e((string) $v) ?>">
    <?php endif; endforeach; ?>
    <label class="vf-busca"><?= icone('busca') ?><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Buscar fornecedor ou número da nota..."
        aria-label="Buscar fornecedor ou número da nota" enterkeyhint="search" autocomplete="off" autocorrect="off" spellcheck="false"></label>
</form>

<nav class="vt-chips pr-chips" aria-label="Filtros">
    <a href="<?= e($link(['f' => ''])) ?>#achar" <?= !$conferir ? 'aria-current="true"' : '' ?>>Todas</a>
    <a href="<?= e($link(['f' => 'conferir'])) ?>#achar" class="<?= $contagem['conferir'] > 0 ? 'nt-atencao' : '' ?>" <?= $conferir ? 'aria-current="true"' : '' ?>>A conferir<?= $contagem['conferir'] > 0 ? ' · ' . $n0($contagem['conferir']) : '' ?></a>
</nav>

<form method="get" action="/notas#achar" class="pr-escolhas">
    <?php foreach (['p' => $p === 'mes' ? '' : $p, 'q' => $busca, 'f' => $conferir ? 'conferir' : ''] as $k => $v): if ($v !== ''): ?>
        <input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>">
    <?php endif; endforeach; ?>
    <?= campo_escolha('loja', 'forn', ['0' => 'Todos os fornecedores'] + $fornecedores, (string) $forn, 'Fornecedor') ?>
    <?= campo_escolha('lista', 'ordem', array_map(static fn (string $r): string => 'Ordenar: ' . $r, notas_ordens()), $ordem, 'Ordenar') ?>
</form>

<?php if (!$notas): ?>
    <div class="cartao gs-vazio"><?= icone('nota') ?>
        <?php if ($conferir && $busca === '' && $forn === 0): ?>
            <b>Nada a conferir</b><span>Nenhuma nota com pendência em <?= e($periodo['titulo']) ?>.</span>
            <a class="botao" href="<?= e($link(['f' => ''])) ?>#achar">Ver todas as notas</a>
        <?php elseif ($filtrada): ?>
            <b>Nenhuma nota encontrada<?= $busca !== '' ? ' para “' . e($busca) . '”' : '' ?></b>
            <span>Procurei em <?= e($periodo['titulo']) ?>.</span>
            <a class="botao" href="<?= e('/notas' . ($p === 'mes' ? '' : '?p=' . $p)) ?>">Limpar <?= $busca === '' ? 'filtro' : ($conferir || $forn > 0 ? 'busca e filtro' : 'busca') ?></a>
            <?php if ($p !== 'tudo'): ?><a class="vt-link" href="<?= e($link(['p' => 'tudo'])) ?>">Procurar em todo o histórico</a><?php endif; ?>
        <?php elseif ($p !== 'tudo'): ?>
            <b>Nenhuma nota em <?= e($periodo['titulo']) ?></b>
            <a class="botao" href="/notas?p=tudo">Ver todo o histórico</a>
        <?php else: ?>
            <b>Nenhuma nota ainda</b><span>Escaneie o QR Code de um cupom para começar.</span>
            <a class="botao" href="/escanear">Escanear nota</a>
        <?php endif; ?>
    </div>
<?php else: ?>
<ul class="pr-lista">
    <?php foreach ($notas as $n): ?>
        <li><a class="pr-card nt-card" href="/notas/<?= (int) $n['id'] ?>">
            <span class="pr-nome"><?= e($n['fornecedor']) ?></span>
            <strong class="nt-valor"><?= $n['valor_total'] !== null ? moeda($n['valor_total']) : '—' ?></strong>
            <span class="pr-compra"><?= e(implode(' · ', array_filter([nota_numero($n), $n['emissao'] ? data_fmt($n['emissao']) : 'lançada em ' . data_fmt($n['quando']), $plural((int) $n['linhas'], 'linha', 'linhas')]))) ?></span>
            <span class="pr-selos"><span class="pr-selo nt-<?= $n['selo']['chave'] ?>"><?= $n['selo']['rotulo'] ?></span>
                <?php if ($n['suspeitos'] > 0): ?><small><?= $plural($n['suspeitos'], 'item parece', 'itens parecem') ?> caixa</small><?php endif; ?></span>
            <?php if ($n['status'] === 'erro' && $n['erro_msg']): ?><span class="nt-erro-msg"><?= e(nota_erro_texto($n['erro_msg'])) ?></span><?php endif; ?>
        </a>
        <?php if ($n['status'] !== 'ok'): ?>
            <form method="post" action="/notas/<?= (int) $n['id'] ?>/excluir" class="nt-remover"
                  onsubmit="return confirm('Remover esta nota? Depois dá para escanear o cupom de novo.');">
                <?= csrf_campo() ?>
                <button type="submit" class="link-perigo">Remover e escanear de novo</button>
            </form>
        <?php endif; ?></li>
    <?php endforeach; ?>
</ul>
<div class="pr-mais" data-mais>
    <p aria-live="polite">Mostrando <?= $n0(count($notas)) ?> de <?= $n0($achou['notas']) ?><?= $filtrada ? ' · ' . moeda($achou['valor']) : '' ?></p>
    <?php if ($achou['notas'] > count($notas)): ?>
        <a class="botao botao-alt" href="<?= e($link(['n' => count($notas) + NOTAS_POR_PAGINA])) ?>">Mostrar mais <?= min(NOTAS_POR_PAGINA, $achou['notas'] - count($notas)) ?></a>
    <?php endif; ?>
</div>
<?php endif; ?>
</div>
<script src="/assets/lista.js?v=2" defer></script>
