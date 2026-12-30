<?php
/**
 * O detalhamento do periodo: resultado, custos, por mercadinho, evolucao, como
 * pagaram e o que vendeu. Os numeros vem de vendas_relatorio(); aqui so se exibe.
 *
 * @var array $f @var array $pdvs @var array $formas @var ?array $sync (de _vendas_topo.php)
 * @var array $r vendas_relatorio() @var array $linhas as do "O que vendeu", ja cortadas @var int $achou antes do corte
 * @var array $por_pdv id => resultado @var ?array $antes n, total, nome @var ?array $evolucao @var int $n_vendas @var string $primeira
 */
$tela = '/vendas';
$res  = $r['resultado'];
$n    = static fn (int $v): string => number_format($v, 0, ',', '.');
$pl   = static fn (int $v, string $um, string $mais): string => $n($v) . ' ' . ($v === 1 ? $um : $mais);
$pct  = static fn (float $v, int $c = 1): string => number_format($v, $c, ',', '.') . '%';
$parcial = $f['categoria'] !== '';
if ($parcial) {
    $receita = array_sum(array_column($r['linhas'], 'receita'));
    $sobra   = array_sum(array_column($r['linhas'], 'contribuicao'));
    $custo   = array_sum(array_column($r['linhas'], 'custo'));
} else {
    [$receita, $sobra, $custo] = [$res['receita'], $res['lucro'], $res['cmv']];
}
$taxas  = $res['taxa'] + $res['condominio'] + $res['franquia'] + $res['imposto'];
$corre  = $f['ate'] >= date('Y-m-d');
$var    = $antes ? vendas_variacao((float) $receita, $antes['total']) : null;
$junto  = static fn (mixed $v): string => str_replace(' ', "\u{a0}", moeda($v)); // sem quebrar entre o R$ e o numero
$sinal  = static fn (float $v): string => ($v < 0 ? '−' : '') . moeda(abs($v));
$sem_dado = ($primeira === '' || $f['ate'] < $primeira);
?>
<div class="pr gs ct vd" data-lista>
<?php require __DIR__ . '/_vendas_topo.php'; ?>

<?php if (!$n_vendas): ?>
    <div class="cartao gs-vazio"><?= icone('carrinho') ?>
        <?php if ($sem_dado): ?><b>Período ainda não baixado do TouchPay</b><span><?= $primeira === '' ? 'Nenhuma venda sincronizada até agora.' : 'As vendas sincronizadas começam em ' . data_fmt($primeira) . '.' ?></span>
        <?php else: ?><b>Nenhuma venda neste recorte</b><?php if ($corre): ?><span><?= e(ucfirst(sync_ultimo_texto(sync_ultimo()) ?? 'ainda não sincronizado')) ?>.</span><?php endif; ?><?php endif; ?>
        <?php if ($ativos): ?><a class="botao" href="<?= e(vendas_url($tela, $f, $limpo)) ?>">Limpar filtros</a><?php endif; ?></div>
<?php else: ?>
<div class="gs-colunas">
<div class="vd-coluna">
<section class="gs-venda" aria-label="Resultado">
    <p class="gs-rotulo">Faturamento<?= $parcial ? ' da categoria' : '' ?></p>
    <p class="gs-valor"><?= moeda($receita) ?></p>
    <p class="ct-linhas"><?= $pl($n_vendas, 'venda', 'vendas') ?><?= $parcial ? ' com a categoria' : ' · ticket médio ' . moeda($receita / $n_vendas) ?></p>
    <p class="vd-sobra"><?= $sobra < 0 ? 'Prejuízo' : 'Sobra' ?> <b><?= moeda(abs($sobra)) ?></b> <span><?= $pct($receita > 0 ? $sobra / $receita * 100 : 0) ?></span></p>
    <p class="ct-linhas"><?= $parcial ? 'Antes dos custos fixos, que não se dividem por categoria' : 'Depois de mercadoria, taxas e custos fixos' ?></p>
    <?php if ($var !== null): ?>
        <p class="gs-contra <?= $var > 0 ? 'gs-alta' : ($var < 0 ? 'gs-queda' : '') ?>"><?php if ($var): ?><span aria-hidden="true"><?= $var > 0 ? '▲' : '▼' ?></span><span class="gs-so-leitor"><?= $var > 0 ? 'Alta de' : 'Queda de' ?></span> <?php endif; ?><b><?= abs($var) ?>%</b> no faturamento. <?= e(ucfirst($antes['nome'])) ?>: <?= $junto($antes['total']) ?>, <?= $pl($antes['n'], 'venda', 'vendas') ?></p>
    <?php elseif ($antes): ?><p class="gs-contra">Sem venda em <?= e($antes['nome']) ?> para comparar.</p><?php endif; ?>
</section>

<section class="cartao">
    <h2>Para onde foi</h2>
    <?php
    $partes = $parcial
        ? [['Mercadoria', $custo, 'cmv', []], ['Taxas', $receita - $custo - $sobra, 'taxa', []]]
        : [['Mercadoria', $custo, 'cmv', []],
           ['Taxas', $taxas, 'taxa', ['Maquininha' => $res['taxa'], 'Condomínio' => $res['condominio'], 'Franquia' => $res['franquia'], 'Imposto (Simples Nacional)' => $res['imposto']]],
           ['Custos fixos', $res['fixos'], 'fixo', []]];
    $partes[] = [$sobra < 0 ? 'Prejuízo' : 'Sobra', $sobra, 'saldo', []];
    ?>
    <?php if ($sobra >= 0 && $receita > 0): ?><div class="vd-composicao" aria-hidden="true"><?php foreach ($partes as [, $v_, $cl_]): ?><span class="vd-<?= $cl_ ?>" style="width:<?= round($v_ / $receita * 100, 2) ?>%"></span><?php endforeach; ?></div><?php endif; ?>
    <dl class="vd-partes">
        <?php foreach ($partes as [$nome_, $v_, $cl_, $dentro]): ?>
            <div class="vd-l-<?= $cl_ ?>"><dt><?= $nome_ ?></dt><dd><?= $pct($receita > 0 ? $v_ / $receita * 100 : 0) ?></dd><dd><b><?= $sinal($v_) ?></b></dd></div>
            <?php foreach ($dentro as $k_ => $x_): ?><div class="vd-dentro"><dt><?= $k_ ?></dt><dd><?= $k_[0] === 'I' && $x_ == 0 ? '' : $pct($x_ / $receita * 100, 2) ?></dd><dd><?= $k_[0] === 'I' && $x_ == 0 ? '<b class="vd-desligado">desligado</b>' : moeda($x_) ?></dd></div><?php endforeach; ?>
        <?php endforeach; ?>
    </dl>
    <?php if (!$parcial && $res['imposto'] == 0): ?><p class="sp-alerta">O imposto está zerado porque o cálculo do Simples está desligado. A sobra real é menor. <a href="/config/taxas">Ligar em Taxas</a></p><?php endif; ?>
    <p class="gs-sub">As taxas são <?= $pct($r['pct_variavel'], 2) ?> do que vendeu neste período. Margens usa a média de 90 dias, por isso lá pode ser um pouco diferente.<?= $parcial ? '' : ' O custo fixo do mês entra dividido pelos dias.' ?></p>
    <?php if ($r['cobertura'] < 99.5): ?><p class="vd-qualidade"><b><?= $pct($r['cobertura'], 0) ?></b> do faturamento tem custo vindo de nota. O resto usa o padrão de <?= $pct((float) $r['parametros']['cmv_padrao_pct'], 0) ?> da venda e aparece como “custo estimado”. <a href="/margens?filtro=sem_custo">Ver produtos sem custo</a></p><?php endif; ?>
    <a class="vt-link vd-ajustar" href="/config/taxas">Ajustar custos e taxas</a>
</section>
</div>

<div class="vd-coluna">
<?php if (count($por_pdv) > 1): $soma = array_sum(array_column($por_pdv, 'receita')) ?: 1; ?>
<section class="cartao">
    <h2>Por mercadinho</h2>
    <ul class="vd-pdvs">
        <?php foreach ($por_pdv as $id_ => $p_): $este = $f['pdv_id'] === $id_; ?>
            <li class="<?= $este ? 'vd-este' : ($f['pdv_id'] ? 'vd-outro' : '') ?>"><a href="<?= e(vendas_url($tela, $f, ['pdv_id' => $este ? 0 : $id_])) ?>" <?= $este ? 'aria-current="true"' : '' ?>>
                <span class="vd-pdv-nome"><b><?= e($p_['nome']) ?></b><small><?= $este ? 'Mostrando só este. Tocar mostra todos' : $pct($p_['receita'] / $soma * 100, 0) . ' do faturamento' ?></small></span>
                <span class="vd-pdv-valor"><b><?= moeda($p_['receita']) ?></b><small class="<?= $p_['lucro'] < 0 ? 'pr-ruim' : 'pr-boa' ?>"><?= $p_['lucro'] < 0 ? 'prejuízo ' : 'sobra ' ?><?= moeda(abs($p_['lucro'])) ?></small></span>
                <span class="vd-trilho" aria-hidden="true"><i style="width:<?= round($p_['receita'] / $soma * 100, 1) ?>%"></i></span>
                <small class="vd-pdv-pe"><?= $pl((int) $p_['vendas'], 'venda', 'vendas') ?><?= $p_['vendas'] ? ' · ticket ' . moeda($p_['receita'] / $p_['vendas']) . ' · margem ' . $pct($p_['margem']) : '' ?></small>
            </a></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<?php if ($evolucao && count($evolucao['barras']) > 1): $max_ = max(array_column($evolucao['barras'], 'valor')) ?: 1; $total_b = count($evolucao['barras']); $pico = array_search($max_, array_column($evolucao['barras'], 'valor'), true); $cada = max(1, (int) ceil($total_b / 7)); ?>
<section class="cartao vd-grafico">
    <div class="gs-cabeca"><h2>Por <?= $evolucao['unidade'] ?></h2><p data-leitura aria-live="polite">Pico <?= e($evolucao['barras'][$pico]['nome']) ?>: <b><?= moeda($max_) ?></b></p></div>
    <div class="vd-barras" data-barras role="img" tabindex="0" aria-label="Faturamento por <?= $evolucao['unidade'] ?>, <?= e(periodo_extenso($f['de'], $f['ate'])) ?>. Use as setas para ler cada barra.">
        <?php foreach ($evolucao['barras'] as $i_ => $b_): ?><span class="<?= $corre && $i_ === $total_b - 1 ? 'vd-agora' : '' ?>" data-t="<?= e($b_['nome']) ?>" data-v="<?= moeda($b_['valor']) ?>"><i style="height:<?= round($b_['valor'] / $max_ * 100, 1) ?>%"></i><small><?= ($total_b - 1 - $i_) % $cada === 0 ? e($b_['rotulo']) : '' ?></small></span><?php endforeach; ?>
    </div>
    <?php if ($corre): ?><p class="gs-sub">A última barra é <?= ['hora' => 'a hora de agora', 'dia' => 'hoje', 'mês' => 'o mês de agora'][$evolucao['unidade']] ?>, ainda em andamento.</p><?php endif; ?>
</section>
<?php endif; ?>

<?php if (!$parcial && $r['por_forma']): ?>
<section class="cartao">
    <h2>Como pagaram</h2>
    <ul class="vd-formas">
        <?php foreach ($r['por_forma'] as $pf): $parte = $res['receita'] > 0 ? $pf['total'] / $res['receita'] * 100 : 0; ?>
            <li><span><b><?= e($formas[$pf['forma']] ?? $pf['forma']) ?></b> <b><?= $pct($parte, 0) ?></b> <span><?= moeda($pf['total']) ?></span></span>
                <span class="vd-trilho" aria-hidden="true"><i style="width:<?= round($parte, 1) ?>%"></i></span>
                <small><?= $pl((int) $pf['n'], 'venda', 'vendas') ?> · <?= e(vendas_taxa_texto($pf)) ?><?= !empty($pf['taxa_valor']) ? ', ' . $junto($pf['taxa_valor']) : '' ?></small></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
<?php if ($parcial): ?><p class="gs-sub">Com filtro de categoria não aparecem mercadinhos, gráfico e formas de pagamento: esses números são da venda inteira, não só da categoria.</p><?php endif; ?>
</div>
</div>

<a class="botao botao-alt vd-ver" href="<?= e(vendas_url('/vendas/transacoes', $f)) ?>"><?= $n_vendas === 1 ? 'Ver a venda' : 'Ver as ' . $n($n_vendas) . ' vendas' ?></a>

<div class="sp-secao"><h2>O que vendeu</h2>
    <p class="gs-sub">Sobra = venda − mercadoria − as taxas do período. Os custos fixos ficam fora, porque não se dividem por produto.</p></div>
<form method="get" action="/vendas" class="pr-escolhas">
    <?= $ocultos_v('agrupar', 'ordem') ?>
    <?= campo_escolha('lista', 'agrupar', array_map(static fn (array $a): string => 'Por ' . mb_strtolower($a[0]), vendas_agrupamentos()), $r['agrupar'], 'Agrupar') ?>
    <?php if (!in_array($r['agrupar'], ['dia', 'mes', 'hora', 'semana'], true)): ?><?= campo_escolha('filtros', 'ordem', ['valor' => 'Ordenar: valor', 'qtd' => 'Ordenar: quantidade'], $r['ordem'], 'Ordenar') ?><?php endif; ?>
</form>
<form method="get" action="/vendas" class="pr-busca" role="search" data-ao-vivo>
    <?= $ocultos_v('q') ?>
    <label class="vf-busca"><?= icone('busca') ?><input type="search" name="q" value="<?= e($f['busca']) ?>" placeholder="Buscar nesta lista" aria-label="Buscar nesta lista" enterkeyhint="search" autocomplete="off" autocorrect="off" spellcheck="false">
        <button type="button" class="ct-limpar" data-limpar aria-label="Limpar busca" <?= $f['busca'] === '' ? 'hidden' : '' ?>>×</button></label>
</form>
<div class="pr" data-resultado>
<?php if ($linhas): ?>
<section class="cartao gs-vendidos">
<ul class="pr-lista vd-produtos">
    <?php $abre = $r['agrupar'] === 'produto'; $tempo = in_array($r['agrupar'], ['dia', 'mes', 'hora', 'semana'], true);
    foreach ($linhas as $l):
        $resumo_ = '<span class="gs-nome">' . ($tempo ? '' : '<span class="vd-pos">' . $l['posicao'] . 'º</span> ') . e($l['nome']) . '</span><b class="gs-total">' . moeda($l['receita']) . '</b>'
            . '<span class="gs-qtd">' . qtd_fmt($l['quantidade']) . ' un · custo ' . moeda($l['custo']) . ($l['fator'] !== null ? ' · ' . number_format($l['fator'], 2, ',', '.') . '×' : '') . ($l['com_nota'] ? '' : ' <span class="vd-estimado">custo estimado</span>') . '</span>'
            . '<span class="gs-ganho ' . ($l['contribuicao'] < 0 ? 'gs-perda' : '') . '">' . ($l['contribuicao'] < 0 ? 'perde ' : 'sobra ') . moeda(abs($l['contribuicao'])) . '</span>'; ?>
        <li><?php if ($abre): ?><details data-detalhe="/vendas/produto?<?= e(http_build_query(array_filter(['grupo' => (string) $l['grupo'], 'de' => $f['de'], 'ate' => $f['ate'], 'pdv_id' => $f['pdv_id'], 'forma' => $f['forma'], 'dias' => $f['de'] === $f['ate'] ? 0 : 1]))) ?>"><summary><?= $resumo_ ?></summary><div data-detalhe-corpo><p class="ajuda">Carregando…</p></div></details>
        <?php else: ?><div class="vd-linha"><?= $resumo_ ?></div><?php endif; ?></li>
    <?php endforeach; ?>
</ul>
</section>
<div class="pr-mais" data-mais>
    <p aria-live="polite">Mostrando <?= $n(count($linhas)) ?> de <?= $n($achou) ?><?= $f['busca'] !== '' ? ' com “' . e($f['busca']) . '”' : '' ?></p>
    <?php if ($achou > count($linhas)): ?><a class="botao botao-alt" href="<?= e(vendas_url('/vendas', $f, ['n' => count($linhas) + VENDAS_LINHAS_POR_VEZ])) ?>">Mostrar mais <?= min(VENDAS_LINHAS_POR_VEZ, $achou - count($linhas)) ?></a><?php endif; ?>
</div>
<?php else: ?>
    <div class="cartao gs-vazio"><?= icone('busca') ?><b>Nada com “<?= e($f['busca']) ?>” nesta lista</b><a class="botao" href="<?= e(vendas_url('/vendas', $f, ['q' => ''])) ?>">Limpar busca</a></div>
<?php endif; ?>
</div>
<?php endif; ?>
<p class="vd-reconferir"><button type="button" class="vt-link" data-sincronizar data-de="<?= e($f['de']) ?>" data-ate="<?= e($f['ate']) ?>"
    data-confirma="<?= e('Reconferir ' . periodo_extenso($f['de'], $f['ate']) . ' no TouchPay? As vendas do período são buscadas de novo e regravadas, sem duplicar. Pode levar um minuto ou mais.') ?>">Reconferir este período</button>
    <span class="gs-sub">Para quando o número não bate com o painel do TouchPay. “Atualizar” só busca os últimos dias.</span></p>
</div>
<script src="/assets/lista.js?v=3" defer></script>
<script src="/assets/vendas.js?v=1" defer></script>
