<?php
/**
 * Cada venda do recorte, agrupada por dia. O subtotal do dia vem do recorte
 * inteiro (vendas_transacoes_dias), nao do que coube na pagina.
 *
 * @var array $f @var array $pdvs @var array $formas (de _vendas_topo.php) @var string $primeira
 * @var array $linhas uma venda por linha @var array $itens venda_id => itens @var array $pag vendas_paginacao() @var array $dias
 */
$tela  = '/vendas/transacoes';
$n     = static fn (int $v): string => number_format($v, 0, ',', '.');
$pl    = static fn (int $v, string $um, string $mais): string => $n($v) . ' ' . ($v === 1 ? $um : $mais);
$soma  = array_sum(array_column($dias, 'total'));
$por_dia = $f['por'] === '';
$busca = $f['busca'];
?>
<div class="pr gs ct vd" data-lista>
<?php require __DIR__ . '/_vendas_topo.php'; ?>
<form method="get" action="<?= $tela ?>" class="pr-busca" role="search" data-ao-vivo>
    <?= $ocultos_v('q') ?>
    <label class="vf-busca"><?= icone('busca') ?><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Produto ou código da venda" aria-label="Buscar produto ou código da venda" enterkeyhint="search" autocomplete="off" autocorrect="off" spellcheck="false">
        <button type="button" class="ct-limpar" data-limpar aria-label="Limpar busca" <?= $busca === '' ? 'hidden' : '' ?>>×</button></label>
</form>
<div class="pr" data-resultado>
<?php if (!$linhas): ?>
    <div class="cartao gs-vazio"><?= icone('carrinho') ?>
        <?php if ($primeira === '' || $f['ate'] < $primeira): ?><b>Período ainda não baixado do TouchPay</b><span><?= $primeira === '' ? 'Nenhuma venda sincronizada até agora.' : 'As vendas sincronizadas começam em ' . data_fmt($primeira) . '.' ?></span>
        <?php else: ?><b>Nenhuma venda neste recorte</b><?php if ($busca !== ''): ?><span>Busca: “<?= e($busca) ?>”.</span><?php elseif ($f['ate'] >= date('Y-m-d')): ?><span><?= e(ucfirst(sync_ultimo_texto(sync_ultimo()) ?? 'ainda não sincronizado')) ?>.</span><?php endif; ?><?php endif; ?>
        <?php if ($busca !== '' || $ativos): ?><a class="botao" href="<?= e(vendas_url($tela, $f, $limpo + ['q' => ''])) ?>">Limpar <?= $busca === '' ? 'filtros' : ($ativos ? 'busca e filtros' : 'busca') ?></a><?php endif; ?></div>
<?php else: ?>
<div class="sp-linha vd-conta">
    <p aria-live="polite"><b><?= $pl($pag['total'], 'venda', 'vendas') ?></b> · <b><?= moeda($soma) ?></b><?php if ($busca !== '' || $f['categoria'] !== ''): ?><small>Vendas inteiras que levaram <?= $busca !== '' ? '“' . e($busca) . '”' : e($f['categoria']) ?>, com o que foi junto</small><?php endif; ?></p>
    <form method="get" action="<?= $tela ?>" class="pr-escolhas"><?= $ocultos_v('por') ?><?= campo_escolha('lista', 'por', ['' => 'Mais recentes', 'valor' => 'Maior valor'], $f['por'], 'Ordenar') ?></form>
</div>
<ul class="vd-vendas">
    <?php $dia_ = '';
    foreach ($linhas as $k_ => $v): $lista = $itens[(int) $v['id']] ?? []; $d_ = substr((string) $v['data_hora'], 0, 10);
        if ($por_dia && $d_ !== $dia_): $dia_ = $d_; ?>
            <li class="vd-dia"><h2><?= $d_ === date('Y-m-d') ? 'Hoje' : e(ucfirst(dia_semana_longo($d_))) ?>, <?= date(substr($d_, 0, 4) === date('Y') ? 'd/m' : 'd/m/Y', strtotime($d_)) ?></h2><span><?= $pl($dias[$d_]['n'] ?? 0, 'venda', 'vendas') ?> · <b><?= moeda($dias[$d_]['total'] ?? 0) ?></b></span></li>
        <?php endif; ?>
        <li><details class="cartao vd-venda"><summary>
            <b class="vd-hora"><?= $por_dia ? date('H:i', strtotime((string) $v['data_hora'])) : date('d/m H:i', strtotime((string) $v['data_hora'])) ?></b>
            <span class="vd-quem"><?= e(implode(', ', array_map(static fn (array $i): string => nome_exibir((string) $i['descricao']), array_slice($lista, 0, 2)))) ?: 'Sem itens gravados' ?><?= count($lista) > 2 ? ' e mais ' . (count($lista) - 2) : '' ?>
                <small><?= e(pdv_curto((string) $v['pdv'])) ?> · <?= e($formas[$v['forma_pagamento']] ?? $v['forma_pagamento'] ?? 'sem forma') ?><?= !empty($v['bandeira']) ? ' ' . e($v['bandeira']) : '' ?></small></span>
            <b class="vd-valor"><?= moeda($v['valor_pago']) ?></b></summary>
            <?php if ($lista): ?><ul class="itens-compra">
                <?php foreach ($lista as $i): $q_ = num_br($i['quantidade']); ?>
                    <li><span class="item-nome"><?php if ((int) $i['produto_id'] > 0): ?><a href="/produtos/<?= (int) $i['produto_id'] ?>"><?= e(nome_exibir((string) $i['descricao'])) ?></a><?php else: ?><?= e(nome_exibir((string) $i['descricao'])) ?><?php endif; ?>
                        <small><?= qtd_fmt($i['quantidade']) ?> × <?= moeda($q_ > 0 ? num_br($i['valor_total']) / $q_ : num_br($i['valor_unitario'])) ?><?= (int) $i['produto_id'] > 0 ? '' : ' · sem ficha: nunca veio em nota' ?></small></span>
                        <span class="item-valor"><?= moeda($i['valor_total']) ?></span></li>
                <?php endforeach; ?></ul><?php endif; ?>
            <p class="gs-sub"><?= data_fmt($v['data_hora'], true) ?><?= !empty($v['codigo']) ? ' · código no TouchPay ' . e($v['codigo']) : '' ?></p>
        </details></li>
    <?php endforeach; ?>
</ul>
<div class="pr-mais">
    <p><?= $n($pag['de']) ?> a <?= $n($pag['ate']) ?> de <?= $n($pag['total']) ?></p>
    <?php if ($pag['paginas'] > 1): ?>
    <form method="get" action="<?= $tela ?>" class="vd-paginas"><?= $ocultos_v('p') ?>
        <?php if ($pag['pagina'] > 1): ?><a class="botao botao-alt" href="<?= e(vendas_url($tela, $f, ['p' => $pag['pagina'] - 1])) ?>" rel="prev">‹ Voltar</a><?php endif; ?>
        <?php $op_ = []; for ($i = 1; $i <= $pag['paginas']; $i++) { $op_[$i] = 'Página ' . $i . ' de ' . $pag['paginas']; } echo campo_escolha('lista', 'p', $op_, (string) $pag['pagina'], 'Ir para a página'); ?>
        <?php if ($pag['pagina'] < $pag['paginas']): ?><a class="botao botao-alt" href="<?= e(vendas_url($tela, $f, ['p' => $pag['pagina'] + 1])) ?>" rel="next">Avançar ›</a><?php endif; ?>
    </form>
    <?php endif; ?>
</div>
<?php endif; ?>
</div>
</div>
<script src="/assets/lista.js?v=3" defer></script>
<script src="/assets/vendas.js?v=1" defer></script>
