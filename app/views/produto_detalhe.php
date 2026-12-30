<?php
/**
 * A ficha de um produto: custo, preco e estoque por PDV, ajuste de preco com
 * confirmacao, e o que entrou e saiu.
 *
 * @var array $produto @var string $nome @var array $historico @var array $stats
 * @var array $loja    uma linha por PDV, de loja_por_ean()
 * @var array $vendas  de produto_vendas() @var ?string $desde a primeira compra
 * @var array $volta   [endereco, nome] da lista de onde se veio
 */

// Maior preco de venda entre os pontos de venda que tem o produto no
// planograma: e com ele que o veredito da margem se faz.
$precos = [];
foreach ($loja as $l) {
    if ($l['preco_venda'] !== null && (float) $l['preco_venda'] > 0) {
        $precos[] = (float) $l['preco_venda'];
    }
}
$venda   = $precos ? max($precos) : null;
$menor   = $precos ? min($precos) : null;
$diverge = $precos && moeda($venda) !== moeda($menor);
$pago    = (float) ($stats['ultimo'] ?? 0);
$estoque = array_sum(array_map('floatval', array_column($loja, 'estoque')));
$imagem  = current(array_filter(array_column($loja, 'imagem'))) ?: null;
$categoria = current(array_filter(array_column($loja, 'categoria'))) ?: null;
$fator   = static fn (float $v): string => fator_fmt($v, $pago) . '×';
$ajustaveis = conta_pode_touchpay()
    ? array_values(array_filter($loja, static fn (array $l): bool => $l['preco_venda'] !== null && (int) $l['externo_produto_id'] > 0))
    : [];

// O outro lado da caixa aberta mais recente: a unidade, para quem bipou a
// caixa, ou a caixa, para quem bipou a unidade. Com os dois precos da compra.
$par = null;
foreach ($historico as $h) {
    if ($h['preco_caixa'] !== null && $h['outro_id'] !== null) {
        $par = $h;
        break;
    }
}
?>
<div class="pr pr-ficha" data-ficha>
<a class="voltar" href="<?= $volta[0] ?>" data-voltar>← <?= $volta[1] ?></a>

<header class="pr-cabeca">
    <?= produto_miniatura($nome, $imagem) ?>
    <div>
        <h1><?= e($nome) ?></h1>
        <p><?= $produto['ean'] ? e($produto['ean']) : 'sem código de barras' ?></p>
        <?php if (normalizar_texto($nome) !== normalizar_texto((string) $produto['descricao'])): ?><p>Na nota: <?= e($produto['descricao']) ?></p><?php endif; ?>
    </div>
</header>

<dl class="pr-resumo">
    <div><dt>Último custo</dt><dd><?= $pago > 0 ? moeda($pago) : '—' ?></dd></div>
    <div><dt>Na loja</dt><dd data-na-loja><?= $venda === null ? 'sem preço' : ($diverge ? '<span><small>de</small> ' . moeda($menor) . '</span> <span><small>a</small> ' . moeda($venda) . '</span>' : moeda($venda)) ?></dd></div>
    <div><dt>Em estoque</dt><dd><?= $loja ? qtd_fmt($estoque) . ' un' : '—' ?></dd></div>
    <div><dt>Valor em estoque a custo</dt><dd><?= $loja && $pago > 0 ? moeda($estoque * $pago) : '—' ?></dd></div>
</dl>

<?php if ($pago > 0): ?>
<section class="cartao" data-ajuste data-custo="<?= e(number_format($pago, 4, '.', '')) ?>">
    <div class="pr-fator">
        <div><h2>Margem</h2>
            <p class="gs-sub"><?= $venda === null ? 'Ainda sem preço na loja' : ($diverge ? 'Do menor ao maior preço' : 'Na loja ÷ último custo') ?></p></div>
        <?php if ($menor !== null): ?>
            <strong class="<?= margem_faixa($menor / $pago, $min = margens_minimos()) !== 'saudavel' ? 'pr-ruim' : 'pr-boa' ?>" data-fator-atual><?= $fator($menor) ?><?= $diverge ? ' a ' . $fator($venda) : '' ?></strong>
        <?php endif; ?>
    </div>
    <?php if ($venda !== null):
        // O fator sozinho engana: 1,13x parece lucro e nao e, depois do que
        // sai de toda venda. O veredito vem dos cortes calculados.
        $diag = custo_diagnostico($menor, $pago, $min);
        $faixa = margem_faixa($diag['fator'], $min);
    ?>
        <p class="gs-sub"><?= $venda >= $pago ? 'Lucro' : 'Prejuízo' ?> de <?= moeda(abs($venda - $pago)) ?> por unidade<?= $diverge ? ' no maior preço' : '' ?>, antes das taxas.</p>
        <?php if ($faixa !== 'saudavel' && $faixa !== 'sem_custo'): ?>
            <p class="aviso aviso-<?= $faixa === 'prejuizo' ? 'erro' : 'info' ?>">
                <strong><?= e(margem_faixas($min)[$faixa][0]) ?>.</strong>
                <?php if ($faixa === 'prejuizo'): ?>
                    Abaixo de <?= number_format($min['prejuizo'], 2, ',', '.') ?>× cada venda
                    tira dinheiro do bolso: perde <?= moeda(abs($diag['sobra'])) ?> por unidade
                    depois da maquininha, do condomínio e da franquia.
                <?php elseif ($faixa === 'alerta'): ?>
                    Paga as taxas e os fixos, mas está abaixo do alerta de <?= number_format($min['alerta'], 2, ',', '.') ?>× que você escolheu nos Avisos.
                <?php else: ?>
                    Cobre o que sai de cada venda, mas não ajuda a pagar os fixos do mês —
                    para isso o fator precisa passar de <?= number_format($min['operacao'], 2, ',', '.') ?>×.
                <?php endif; ?>
                <a href="/margens?filtro=<?= $faixa ?>">Ver todos assim</a>.
            </p>
        <?php endif; ?>
    <?php endif; ?>

    <button type="button" class="botao botao-alt" data-abrir><?= $ajustaveis ? 'Ajustar preço' : 'Simular preço' ?></button>
    <form class="pr-ajuste" data-painel-ajuste hidden>
        <div class="pr-campos">
            <label>Fator<input type="text" inputmode="decimal" autocomplete="off" data-fator></label>
            <label>Preço (R$)<input type="text" inputmode="decimal" autocomplete="off" data-preco></label>
        </div>
        <p class="pr-conta" data-conta aria-live="polite"></p>
        <?php if ($ajustaveis): ?>
            <fieldset><legend>Muda nestas lojas</legend>
                <?php foreach ($ajustaveis as $l): ?>
                    <label class="pr-loja" data-loja data-pdv="<?= (int) $l['pdv_id'] ?>" data-produto="<?= (int) $l['externo_produto_id'] ?>"
                           data-codigo="<?= e($l['ean'] ?? $l['codigo'] ?? '') ?>" data-descricao="<?= e($l['descricao']) ?>" data-atual="<?= e(number_format((float) $l['preco_venda'], 2, '.', '')) ?>">
                        <input type="checkbox" checked>
                        <span><b><?= e(pdv_curto((string) $l['pdv'])) ?></b> <span data-troca></span></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <p class="gs-sub" data-aviso role="status"></p>
            <button type="submit" class="botao" disabled>Salvar novo preço</button>
        <?php else: ?>
            <p class="gs-sub"><?= !conta_pode_touchpay() ? 'Para gravar o preço, conecte a conta TouchPay em Configurações.' : 'É só uma conta: este produto ainda não está nas lojas. Para incluir, use a aba Repor da Loja.' ?></p>
        <?php endif; ?>
        <button type="button" class="botao botao-alt" data-cancelar>Cancelar</button>
    </form>
</section>
<?php endif; ?>

<?php if ($loja): ?>
<section>
    <h2>Nas lojas</h2>
    <ul class="pr-pdvs">
        <?php foreach ($loja as $l): $e = (float) $l['estoque']; $m = (float) ($l['minimo'] ?? 0); $baixo = produto_estoque_baixo($l, $estoque); ?>
            <li class="cartao" data-cartao-pdv="<?= (int) $l['pdv_id'] ?>-<?= (int) $l['externo_produto_id'] ?>">
                <div class="pr-pdv-topo"><b><?= e(nome_exibir((string) $l['pdv'])) ?></b>
                    <strong data-preco-pdv><?= $l['preco_venda'] === null ? '—' : moeda($l['preco_venda']) ?></strong></div>
                <div class="pr-pdv-linha">
                    <span class="pr-estoque <?= $baixo || $e <= 0 ? 'pr-critico' : '' ?>"><?= $e > 0 ? ($baixo ? 'só ' : '') . qtd_fmt($e) . ' em estoque' : 'Sem estoque' ?><?= (float) $l['reservado'] > 0 ? ' · ' . qtd_fmt($l['reservado']) . ' reservado' : '' ?></span>
                    <?php if ($pago > 0 && (float) $l['preco_venda'] > 0): ?><span data-fator-pdv><?= $fator((float) $l['preco_venda']) ?></span><?php endif; ?>
                </div>
                <?php if ($baixo || ($diverge && $l['preco_venda'] !== null)): ?>
                    <p class="pr-selos"><?= $baixo ? '<span class="pr-selo pr-selo-grave">Estoque baixo</span>' : '' ?><?= $diverge && $l['preco_venda'] !== null ? '<span class="pr-selo" data-selo-preco>' . (moeda($l['preco_venda']) === moeda($menor) ? 'Menor preço' : (moeda($l['preco_venda']) === moeda($venda) ? 'Maior preço' : 'Preço divergente')) . '</span>' : '' ?></p>
                <?php endif; ?>
                <?php if (normalizar_texto((string) $l['descricao']) !== normalizar_texto($nome)): ?><p class="gs-sub">Nesta loja: <?= e(nome_exibir((string) $l['descricao'])) ?></p><?php endif; ?>
                <?php if (in_array($l, $ajustaveis, true)): ?>
                    <form class="pr-minimo" data-minimo data-pdv="<?= (int) $l['pdv_id'] ?>" data-produto="<?= (int) $l['externo_produto_id'] ?>"
                          data-codigo="<?= e($l['ean'] ?? $l['codigo'] ?? '') ?>" data-descricao="<?= e($l['descricao']) ?>" data-atual="<?= e((string) $m) ?>">
                        <span>Estoque mínimo: <b data-valor><?= qtd_fmt($m) ?></b></span>
                        <button type="button" class="vt-link" data-editar aria-label="Alterar estoque mínimo em <?= e(pdv_curto((string) $l['pdv'])) ?>">Alterar</button>
                        <span class="pr-minimo-campo" hidden>
                            <input type="text" inputmode="numeric" aria-label="Novo estoque mínimo" autocomplete="off">
                            <button type="submit" class="botao">Salvar</button>
                            <button type="button" class="vt-link" data-desistir>Cancelar</button>
                        </span>
                        <span class="gs-sub" data-aviso role="status"></span>
                    </form>
                <?php elseif ($m > 0): ?><p class="gs-sub">Estoque mínimo: <?= qtd_fmt($m) ?></p><?php endif; ?>
                <?php // No Catalogo a validade leva a promocao, como a lista por vencimento sempre fez.
                $val = validade_estado($volta[0] === '/catalogo' && $e > 0 ? $l['validade'] : null); ?>
                <?php if ($val['texto']): ?><p class="gs-sub"><span class="ct-<?= $val['classe'] ?: 'normal' ?>"><?= e(ucfirst($val['texto'])) ?></span><?php if ($val['dias'] <= 60): ?> · <a href="<?= e((string) promocao_url((int) $l['pdv_id'], (int) $l['externo_produto_id'])) ?>"><?= $val['dias'] < 0 ? 'O que fazer' : 'Ver promoção' ?></a><?php endif; ?></p><?php endif; ?>
                <p class="gs-sub">Atualizado em <?= data_fmt($l['atualizado_em'], true) ?></p>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<?php if (!$historico): ?>
<p class="gs-alerta"><?= icone('nota') ?><span>Nenhuma nota de compra com este produto. Por isso não há custo, margem nem conferência de estoque.</span></p>
<?php else: ?>
<section class="cartao">
    <h2>Entradas e saídas</h2>
    <p class="gs-sub">Desde a primeira compra, em <?= data_fmt($desde) ?></p>
    <?php $entrou = array_sum(array_map('floatval', array_column($historico, 'quantidade'))); $deveria = $entrou - $vendas['total']; ?>
    <dl class="gs-conta pr-saldo">
        <div><dt>Comprado, em <?= count($historico) ?> compra<?= count($historico) === 1 ? '' : 's' ?></dt><dd>+<?= qtd_fmt($entrou) ?></dd></div>
        <div><dt>Vendido</dt><dd><?= $vendas['total'] > 0 ? '−' : '' ?><?= qtd_fmt($vendas['total']) ?></dd></div>
        <div><dt>Deveria ter</dt><dd><?= $deveria < 0 ? '−' : '' ?><?= qtd_fmt(abs($deveria)) ?></dd></div>
        <?php if ($loja): ?><div><dt>Em estoque agora</dt><dd><?= qtd_fmt($estoque) ?></dd></div><?php endif; ?>
    </dl>
    <?php if ($loja && abs($deveria - $estoque) > 0.0009): ?>
        <p class="gs-sub"><?= $estoque > $deveria ? 'Sobram ' : 'Faltam ' ?><?= qtd_fmt(abs($estoque - $deveria)) ?> em relação às notas e vendas. Pode ser compra sem nota, perda, ajuste de estoque ou caixa contada como unidade.</p>
    <?php endif; ?>
</section>

<?php $recolhe = count($historico) > LISTA_A_VISTA; ?>
<section class="cartao<?= $recolhe ? ' recolhivel' : '' ?>">
    <h2>Compras</h2>
    <?php if (($stats['n'] ?? 0) > 1): ?><p class="gs-sub">Menor <?= moeda($stats['min']) ?> · maior <?= moeda($stats['max']) ?> · média <?= moeda($stats['media']) ?></p><?php endif; ?>
    <p class="gs-sub">Custo por <?= e(unidade_exibir($produto['unidade'])) ?>, já com os descontos da nota.</p>
    <ul class="pr-mov">
        <?php foreach ($historico as $k => $h): ?>
            <li class="<?= $recolhe && $k >= LISTA_A_VISTA ? 'extra' : '' ?>"><a href="/notas/<?= (int) $h['nota_id'] ?>">
                <span><b><?= data_fmt($h['emissao']) ?></b> · <?= $h['origem'] === 'manual' ? 'Manual' : 'NFC-e' ?></span>
                <b><?= moeda($h['valor_unitario_liquido']) ?></b>
                <small><?= e(isset($h['loja']) ? fornecedor_exibir($h['loja']) : 'Sem fornecedor') ?></small>
                <small><?= qtd_fmt($h['quantidade']) ?> <?= e(unidade_exibir($h['unidade'])) ?> = <?= moeda($h['valor_total_liquido']) ?></small>
                <?php if ((float) $h['desconto'] > 0): ?><small class="pr-inteira">Com desconto; sem ele seria <?= moeda($h['valor_total']) ?></small><?php endif; ?>
                <?php if ($h['preco_caixa'] !== null): ?>
                    <small class="pr-inteira"><?php if ($h['como_caixa']): ?><?= qtd_fmt($h['por_caixa']) ?> un. por caixa · <?= moeda($h['preco_unidade']) ?> a unidade<?php else: ?>veio em caixa com <?= qtd_fmt($h['por_caixa']) ?> · <?= moeda($h['preco_caixa']) ?> a caixa<?php endif; ?></small>
                <?php endif; ?>
                <?php if ($h['descricao_original'] !== $produto['descricao']): ?><small class="pr-inteira"><?= e($h['descricao_original']) ?></small><?php endif; ?>
            </a></li>
        <?php endforeach; ?>
    </ul>
    <?= $recolhe ? ver_mais_baixo('Ver todas as ' . count($historico) . ' compras') : '' ?>
    <?php if ($par): ?>
        <p class="gs-sub">
            <?php if ($par['como_caixa']): ?>
                Caixa com <?= qtd_fmt($par['por_caixa']) ?>: a unidade sai a
                <strong><?= moeda($par['preco_unidade']) ?></strong> —
                <a href="/produtos/<?= (int) $par['outro_id'] ?>"><?= e(nome_exibir((string) $par['outro_descricao'])) ?></a>.
            <?php else: ?>
                Também comprado em caixa com <?= qtd_fmt($par['por_caixa']) ?>, a
                <strong><?= moeda($par['preco_caixa']) ?></strong> a caixa —
                <a href="/produtos/<?= (int) $par['outro_id'] ?>"><?= e(nome_exibir((string) $par['outro_descricao'])) ?></a>.
            <?php endif; ?>
        </p>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="cartao">
    <h2>Vendas recentes</h2>
    <?php if (!$vendas['linhas']): ?><p class="gs-sub">Nenhuma venda registrada <?= $historico ? 'desde a primeira compra' : 'nos últimos 30 dias' ?>.</p><?php else: ?>
    <ul class="pr-mov">
        <?php foreach ($vendas['linhas'] as $v): ?>
            <li><div><span><b><?= data_fmt($v['data_hora'], true) ?></b></span><b><?= moeda($v['valor_total']) ?></b>
                <small><?= e(nome_exibir((string) ($v['pdv'] ?? 'Sem PDV'))) ?></small><small><?= qtd_fmt($v['quantidade']) ?> un</small></div></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>

<section class="cartao">
    <h2>Cadastro</h2>
    <dl class="gs-conta pr-cadastro">
        <div><dt>Categoria</dt><dd><?= $categoria ? e(nome_exibir((string) $categoria)) : '—' ?></dd></div>
        <div><dt>Último fornecedor</dt><dd><?= e(isset($historico[0]['loja']) ? fornecedor_exibir($historico[0]['loja']) : '—') ?></dd></div>
        <div><dt>Unidade na nota</dt><dd><?= e(unidade_exibir($produto['unidade'])) ?></dd></div>
    </dl>
    <?php if (!$produto['ean']): ?>
        <form method="post" action="/produtos/<?= (int) $produto['id'] ?>/ean" class="linha-form">
            <?= csrf_campo() ?>
            <input type="text" name="ean" inputmode="numeric" placeholder="vincular código de barras" aria-label="Código de barras">
            <button type="submit" class="botao botao-alt">Vincular</button>
        </form>
        <p class="gs-sub">Este produto veio <strong>sem GTIN</strong> na nota. Vincule o código de barras para conseguir bipá-lo na prateleira.</p>
    <?php endif; ?>
</section>
</div>
<script src="/assets/lista.js?v=3" defer></script>
<script src="/assets/produtos.js?v=2" defer></script>
