<?php
/**
 * A entrada da Loja: o que esta urgente, onde esta a pendencia e qual operacao
 * se esta abrindo. Os numeros da Lojinha nunca se somam aos dos mercadinhos.
 *
 * @var bool   $tem_loja ha ponto de venda sincronizado (sem ele, so descricoes)
 * @var ?array $sync     status da ultima coleta de vendas
 * @var ?array $lojinha  lojinha_pendencias() + link; null para quem nao e o dono
 * Com $tem_loja: $vencidos, $itens, $n_pdvs, $baixo, $fora, $fator, $margem, $hoje, $mes, $meta
 */
$n = static fn ($v): string => number_format((float) $v, 0, ',', '.');
$pl = static fn (int $q, string $um, string $varios): string => $n($q) . ' ' . ($q === 1 ? $um : $varios);

// href, icone, titulo, descricao, resumo (null = so a descricao), selo [tipo, texto]
$areas = [
    'catalogo'  => ['/catalogo', 'caixa', 'Catálogo', 'Produtos por mercadinho, com foto e estoque', null, null],
    'promocoes' => ['/promocoes', 'etiqueta', 'Promoções', 'O que está perto de vencer', null, null],
    'repor'     => ['/planograma', 'repor', 'Repor', 'O que está acabando em cada PDV', null, null],
    'fora'      => ['/sem-planograma', 'alerta', 'Sem planograma', 'Comprados que não estão no planograma', null, null],
    'margens'   => ['/margens', 'barras', 'Margens', 'Fator por produto e PDV', null, null],
    'vendas'    => ['/vendas', 'carrinho', 'Vendas', 'Desempenho por mercadinho', null, null],
    'metas'     => ['/metas', 'alvo', 'Metas', 'Progresso do mês por PDV', null, null],
];
$resumir = static function (string $area, string $resumo, ?array $selo = null) use (&$areas): void {
    $areas[$area][4] = $resumo;
    $areas[$area][5] = $selo;
};
if ($tem_loja) {
    $resumir('catalogo', $pl($itens, 'item', 'itens') . ' em ' . $pl($n_pdvs, 'PDV', 'PDVs'));
    if ($baixo > 0) {
        $resumir('repor', $pl($baixo, 'item acabando', 'itens acabando'), ['pede', $n($baixo)]);
    }
    if ($fora) {
        $resumir('fora', $pl($fora, 'produto comprado fora', 'produtos comprados fora') . ' do planograma', ['pede', $n($fora)]);
    }
    if ($margem > 0) {
        $resumir('margens', $pl($margem, 'produto', 'produtos') . ' com fator abaixo de ' . number_format($fator, 2, ',', '.'), ['pede', $n($margem)]);
    }
    if ($mes > 0) {
        $resumir('vendas', 'Hoje ' . moeda($hoje) . ', no mês ' . moeda($mes));
    }
    if ($meta['tem_meta']) {
        $resumir('metas', $n($meta['pct']) . '% da meta de faturamento do mês', meta_selo($meta));
    }
}
?>
<div class="gs lo" data-loja>
<div class="gs-ola">
    <h1>Loja</h1>
    <p>Operação dos mercadinhos (TouchPay)<?= $lojinha ? ' e a lojinha da empresa' : '' ?> · <?= puxar_linha($sync) ?></p>
</div>

<?= conta_aviso_loja() ?>

<?php if ($tem_loja && $vencidos['total'] > 0): ?>
<a class="gs-alerta lo-vencidos" href="/promocoes?pdv=0#pv-cartao">
    <?= icone('alerta') ?>
    <span><strong><?= $pl($vencidos['total'], 'vencido', 'vencidos') ?> na prateleira</strong>
        <?= $vencidos['total'] === 1 ? 'Venceu' : 'O mais antigo venceu' ?> em <?= data_fmt($vencidos['desde']) ?>. Retire da gôndola e zere o estoque.</span>
    <b>Ver</b>
</a>
<?php endif; ?>

<section>
    <h2 class="lo-secao">Mercadinhos · TouchPay</h2>
    <div class="lo-grade">
        <?php foreach ($areas as $id => [$href, $ic, $titulo_area, $descricao, $resumo, $selo]): ?>
            <a class="lo-area" href="<?= $href ?>" data-area="<?= $id ?>">
                <span class="lo-alto"><?= icone($ic) ?><?php if ($selo): ?><span class="lo-selo lo-<?= $selo[0] ?>" <?= $selo[0] === 'pede' ? 'aria-hidden="true"' : '' ?>><?= e($selo[1]) ?></span><?php endif; ?></span>
                <b><?= $titulo_area ?></b>
                <small><?= e($resumo ?? $descricao) ?></small>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($lojinha): ?>
<?php
$linhas = array_filter([
    $lojinha['cartao'] > 0 ? $n($lojinha['cartao']) . ' no cartão a receber' : null,
    $lojinha['pix'] > 0 ? $n($lojinha['pix']) . ' Pix a confirmar' : null,
    $lojinha['contas'] > 0 ? $pl($lojinha['contas'], 'conta em aberto', 'contas em aberto') . ' (' . moeda($lojinha['devendo']) . ')' : null,
]);
?>
<section>
    <h2 class="lo-secao">Operação separada</h2>
    <div class="lo-lojinha">
        <a class="lo-abrir" href="/lojinha"><?= icone('loja') ?><b>Lojinha da empresa</b><span class="lo-selo">À parte</span></a>
        <p>Catálogo e pagamento próprios, sem TouchPay</p>
        <p class="lo-resumo"><?= $pl($lojinha['a_venda'], 'produto à venda', 'produtos à venda') ?><?= $lojinha['esgotados'] > 0 ? ' · ' . $pl($lojinha['esgotados'], 'esgotado', 'esgotados') : '' ?></p>
        <p class="lo-resumo"><?= $linhas ? implode(' · ', $linhas) : 'Nada a receber agora' ?></p>
        <div class="lo-acoes">
            <a class="botao" data-compartilhar="<?= e($lojinha['link']) ?>" target="_blank" rel="noopener"
               href="https://wa.me/?text=<?= rawurlencode('Lojinha da empresa: ' . $lojinha['link']) ?>">Compartilhar link da lojinha</a>
            <button type="button" class="botao botao-alt" data-copiar="<?= e($lojinha['link']) ?>">Copiar link</button>
        </div>
    </div>
</section>
<?php endif; ?>
</div>
<script src="/assets/loja.js?v=1" defer></script>
