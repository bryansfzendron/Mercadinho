<?php
/**
 * O topo das duas telas de Vendas: voltar, recorte por extenso, abas, um
 * periodo aceso por vez e os filtros. Tudo vive no endereco (vendas_url).
 *
 * @var string $tela '/vendas' ou '/vendas/transacoes' @var array $f vendas_filtros_da_url()
 * @var array $pdvs id => nome @var array $formas @var array $categorias @var ?array $sync @var string $titulo
 */
$inicio_ = $f['origem'] === 'inicio';
$limpo   = ['pdv_id' => 0, 'forma' => '', 'categoria' => ''];
$ativos  = array_filter([
    'pdv_id'    => $f['pdv_id'] ? pdv_curto((string) ($pdvs[$f['pdv_id']] ?? 'PDV')) : '',
    'forma'     => $f['forma'] !== '' ? (string) ($formas[$f['forma']] ?? $f['forma']) : '',
    'categoria' => $f['categoria'],
]);
$ocultos_v = static function (string ...$menos) use ($f): string {
    parse_str((string) parse_url(vendas_url('/', $f), PHP_URL_QUERY), $q);
    $html = '';
    foreach (array_diff_key($q, array_flip($menos)) as $k => $v) {
        $html .= '<input type="hidden" name="' . e((string) $k) . '" value="' . e((string) $v) . '">';
    }
    return $html;
};
$gaveta = count(array_diff_key($ativos, ['pdv_id' => 1]));
?>
<div class="ct-topo"><a class="voltar" href="<?= $inicio_ ? '/' : '/loja' ?>">← <?= $inicio_ ? 'Início' : 'Loja' ?></a><span class="vd-fresco"><?= puxar_linha($sync, true) ?></span></div>
<div class="gs-ola">
    <h1><?= e($titulo) ?></h1>
    <p><?= e(periodo_extenso($f['de'], $f['ate'])) ?> · <?= $f['pdv_id'] ? e($pdvs[$f['pdv_id']] ?? '') : 'todos os mercadinhos' ?></p>
</div>
<?= conta_aviso_loja() ?>
<nav class="vd-abas" aria-label="Vendas">
    <?php foreach (['/vendas' => 'Resumo', '/vendas/transacoes' => 'Transações'] as $r_ => $nome_): ?><a href="<?= e(vendas_url($r_, $f)) ?>" <?= $r_ === $tela ? 'aria-current="page"' : '' ?>><?= $nome_ ?></a><?php endforeach; ?>
</nav>
<nav class="vt-chips pr-chips" aria-label="Período">
    <?php foreach (vendas_periodos_tela() as $k_ => [$rot_]): ?><a href="<?= e(vendas_url($tela, $f, ['periodo' => $k_])) ?>" <?= $f['periodo'] === $k_ ? 'aria-current="true"' : '' ?>><?= $rot_ ?></a><?php endforeach; ?>
    <?php if ($f['periodo'] === 'datas'): ?><a href="<?= e(vendas_url($tela, $f)) ?>" aria-current="true"><?= e(periodo_texto($f['de'], $f['ate'])) ?></a><?php endif; ?>
</nav>
<div class="vd-filtros">
    <?php if (count($pdvs) > 1): ?>
    <form method="get" action="<?= $tela ?>" class="pr-escolhas"><?= $ocultos_v('pdv_id') ?><?= campo_escolha('pdv', 'pdv_id', ['0' => 'Todos os PDVs'] + $pdvs, (string) $f['pdv_id'], 'Ponto de venda') ?></form>
    <?php endif; ?>
    <details class="vd-gaveta"><summary><?= icone('filtros') ?>Filtros<?= $gaveta ? ' · ' . $gaveta : '' ?></summary>
        <form method="get" action="<?= $tela ?>">
            <?= $ocultos_v('forma', 'categoria', 'periodo', 'de', 'ate') ?>
            <input type="hidden" name="periodo" value="<?= e($f['periodo']) ?>" data-periodo>
            <label>De<input type="date" name="de" value="<?= e($f['de']) ?>" max="<?= date('Y-m-d') ?>" data-data></label>
            <label>Até<input type="date" name="ate" value="<?= e($f['ate']) ?>" max="<?= date('Y-m-d') ?>" data-data></label>
            <label>Forma de pagamento<select name="forma"><option value="">Todas</option><?php foreach ($formas as $k_ => $n_): ?><option value="<?= e((string) $k_) ?>" <?= $f['forma'] === (string) $k_ ? 'selected' : '' ?>><?= e($n_) ?></option><?php endforeach; ?></select></label>
            <label>Categoria<select name="categoria"><option value="">Todas</option><?php foreach ($categorias as $n_): ?><option <?= $f['categoria'] === $n_ ? 'selected' : '' ?>><?= e($n_) ?></option><?php endforeach; ?></select></label>
            <button class="botao" type="submit">Aplicar</button>
        </form>
    </details>
</div>
<?php if ($ativos): ?>
<p class="vd-ativos"><?php foreach ($ativos as $k_ => $n_): ?><a href="<?= e(vendas_url($tela, $f, [$k_ => $limpo[$k_]])) ?>" aria-label="Tirar o filtro <?= e($n_) ?>"><?= e($n_) ?> <span aria-hidden="true">×</span></a><?php endforeach; ?><?php if (count($ativos) > 1): ?><a class="vt-link" href="<?= e(vendas_url($tela, $f, $limpo)) ?>">Limpar</a><?php endif; ?></p>
<?php endif; ?>
