<?php
/**
 * Metas do mes: faturamento e lucro contra o alvo, mercadinho a mercadinho e
 * dia a dia. "Necessario por dia" e um numero so na tela (meta_situacao).
 *
 * @var string $mes 'Y-m' @var string $de @var string $ate @var bool $corre @var array $meses
 * @var array $pdvs id => nome @var int $pdv_id @var array $contas 0 (empresa) e cada PDV @var array $c a do recorte
 * @var array $plano fat|luc => dias @var array $antes fat|luc => ?[agora, antes, texto] @var ?array $sync
 * @var array $empresa metas da empresa @var bool $soma algum PDV tem meta, entao "todos" soma as deles @var string $primeira
 */
$d0    = static fn (float $v): string => ($v < 0 ? '−' : '') . str_replace(' ', "\u{a0}", moeda(abs($v)));
$seco  = static fn (float $v): string => ($v < 0 ? '−' : '') . number_format(abs($v), 2, ',', '.');
$pct   = static fn (float $v): string => ($v < 0 ? '−' : '') . number_format(floor(abs($v)), 0, ',', '.') . '%';
$dias  = static fn (int $n): string => $n . ' ' . ($n === 1 ? 'dia' : 'dias');
$url   = static fn (int $id): string => '/metas?' . http_build_query(array_filter(['mes' => $corre ? null : $mes, 'pdv_id' => $id ?: null]));
$nome_mes = mes_nome($de);
$ajustar  = '/config/metas' . ($pdv_id ? '?pdv=' . $pdv_id : '');
$selo = static function (array $m) use ($d0): string {
    [$classe, $texto] = [
        'batida'  => ['mg-saudavel', '✓ meta batida'],
        'ritmo'   => ['mg-saudavel', 'no ritmo · ' . $d0(abs($m['contra'])) . ' à frente do plano'],
        'atras'   => ['mg-alerta', 'abaixo do ritmo · ' . $d0(abs($m['contra'])) . ' atrás do plano'],
        'perdida' => ['mg-prejuizo', 'não bateu · faltaram ' . $d0($m['falta'])],
        'sem'     => ['', 'sem meta'],
    ][$m['estado']];
    return '<span class="mg-selo mt-selo ' . $classe . '">' . $texto . '</span>';
};
$barra = static fn (array $m): string => '<span class="mt-barra mt-' . $m['estado'] . '" aria-hidden="true"><i style="width:' . round(max(0, min(100, $m['pct'])), 1) . '%"></i>'
    . ($m['corre'] && $m['meta'] > 0 && !$m['batida'] ? '<b style="left:' . round($m['plano'] / $m['meta'] * 100, 1) . '%"></b>' : '') . '</span>';
?>
<div class="pr gs ct vd mt">
<div class="ct-topo"><a class="voltar" href="/loja">← Loja</a><?php if ($corre): ?><span class="vd-fresco"><?= puxar_linha($sync, true) ?></span><?php endif; ?></div>
<div class="gs-ola">
    <h1>Metas de <?= e($nome_mes) ?></h1>
    <p><?= $corre ? 'Dia ' . (int) date('j') . ' de ' . date('t') : 'Mês fechado, ' . substr($mes, 0, 4) ?> · <?= $pdv_id ? e($pdvs[$pdv_id]) : 'todos os mercadinhos' ?></p>
</div>
<?= conta_aviso_loja() ?>
<form method="get" action="/metas" class="pr-escolhas">
    <?= campo_escolha('calendario', 'mes', $meses, $mes, 'Mês', ucfirst($nome_mes) . (substr($mes, 0, 4) === date('Y') ? '' : ' ' . substr($mes, 0, 4))) ?>
    <?php if (count($pdvs) > 1): ?><?= campo_escolha('pdv', 'pdv_id', ['0' => 'Todos os PDVs'] + $pdvs, (string) $pdv_id, 'Ponto de venda') ?><?php endif; ?>
</form>
<?php if ($pdv_id): ?><p class="vd-ativos"><a href="<?= e($url(0)) ?>" aria-label="Tirar o filtro e ver todos os mercadinhos"><?= e(pdv_curto($pdvs[$pdv_id])) ?> <span aria-hidden="true">×</span></a></p><?php endif; ?>

<?php if ($c['inaug'] && $c['inaug'] > $ate): ?>
    <div class="cartao gs-vazio"><?= icone('calendario') ?><b>Este mercadinho ainda não tinha aberto</b><span>Abriu em <?= data_fmt($c['inaug']) ?>, por isso não tem meta em <?= e($nome_mes) ?>.</span></div>
<?php else: ?>
<?php if (!$c['vendas']): ?>
    <p class="gs-alerta"><?= icone('carrinho') ?><span><b>Sem vendas em <?= e($nome_mes) ?></b> <?= $primeira === '' || $ate < $primeira ? 'Esse período não foi baixado do TouchPay.' : ($corre ? 'Nada foi registrado neste mês até agora.' : 'Nada foi registrado no mês inteiro.') ?></span></p>
<?php endif; ?>
<div class="gs-colunas mt-cartoes">
<?php foreach (['fat' => 'Faturamento', 'luc' => 'Lucro'] as $k => $rotulo): $m = $c[$k]; $a = $antes[$k]; ?>
<section class="cartao mt-cartao">
    <div class="mt-cabeca"><h2><?= $rotulo ?></h2><?= $selo($m) ?></div>
    <p class="mt-valor"><?= $d0($m['realizado']) ?><?php if ($m['tem_meta']): ?> <small>de <?= $d0($m['meta']) ?></small><b><?= $pct($m['pct']) ?></b><?php endif; ?></p>
    <?php if ($m['tem_meta']): ?>
        <?= $barra($m) ?>
        <?php if ($m['necessario'] !== null): ?>
            <p class="mt-acao"><b><?= $d0($m['necessario']) ?> por dia</b> <?= $m['dias'] === 1 ? 'até o fim de hoje, o último dia' : 'nos ' . $dias($m['dias']) . ' que restam, contando hoje' ?>. Faltam <?= $d0($m['falta']) ?>.</p>
        <?php elseif ($m['batida']): ?><p class="mt-acao"><b>Passou <?= $d0($m['realizado'] - $m['meta']) ?></b> da meta<?= $corre && $m['dias'] > 1 ? ', com ' . $dias($m['dias'] - 1) . ' ainda pela frente' : '' ?>.</p>
        <?php else: ?><p class="mt-acao">Chegou a <?= $pct($m['pct']) ?> da meta.</p><?php endif; ?>
    <?php elseif ($pdv_id): ?><p class="mt-acao">Este mercadinho não tem meta de <?= mb_strtolower($rotulo) ?>, e a da empresa não vale para ele sozinho. <a href="<?= $ajustar ?>">Definir</a></p>
    <?php else: ?><p class="mt-acao">Sem meta de <?= mb_strtolower($rotulo) ?> definida. <a href="/config/metas">Definir</a></p><?php endif; ?>
    <dl class="mt-dados">
        <?php if ($corre && $c['vendas']): $dif = $m['projecao'] - $m['meta']; ?>
            <div><dt>Projeção do mês</dt><dd><b><?= $d0($m['projecao']) ?></b><small>na média de <?= $d0($m['ritmo']) ?> por dia em <?= $dias($c['dia']) ?>, com hoje ainda parcial<?= $m['tem_meta'] && !$m['batida'] ? '; ' . $d0(abs($dif)) . ($dif >= 0 ? ' acima' : ' abaixo') . ' da meta' : '' ?></small></dd></div>
        <?php endif; ?>
        <?php if ($k === 'luc' && $c['fat']['realizado'] > 0): ?><div><dt>Margem</dt><dd><b><?= ($m['realizado'] < 0 ? '−' : '') . number_format(abs($m['realizado']) / $c['fat']['realizado'] * 100, 1, ',', '.') ?>%</b><small>do faturamento</small></dd></div><?php endif; ?>
        <?php if ($a && abs($a[1]) >= 0.01): $dif = $a[0] - $a[1]; ?>
            <div><dt>Mês anterior</dt><dd><b><?= $d0($a[1]) ?></b><small><?= e(ucfirst($a[2])) ?>. <?= $k === 'luc' && $corre ? 'Este mês, até ontem: ' . $d0($a[0]) . ', ' : ($corre ? 'Este mês' : ucfirst($nome_mes)) . ' está ' ?><span class="<?= $dif < 0 ? 'pr-ruim' : 'pr-boa' ?>"><?= $d0(abs($dif)) ?> <?= $dif < 0 ? 'abaixo' : 'acima' ?></span></small></dd></div>
        <?php endif; ?>
    </dl>
    <?php if ($k === 'luc'): ?><p class="gs-sub">Lucro é a venda menos mercadoria, taxas e custos fixos. É a mesma “Sobra” de <a href="/vendas?<?= e(http_build_query(array_filter($corre ? ['periodo' => 'mes', 'pdv_id' => $pdv_id] : ['de' => $de, 'ate' => $ate, 'pdv_id' => $pdv_id]))) ?>">Vendas</a>.</p><?php endif; ?>
</section>
<?php endforeach; ?>
</div>
<?php endif; ?>

<details class="cartao mt-como"><summary>De onde vem a meta e o ritmo</summary>
    <?php if (!$pdv_id && $soma): ?><p>A meta de “todos” é a <b>soma das metas dos mercadinhos</b>: <?= $d0($contas[0]['fat']['meta']) ?> de faturamento e <?= $d0($contas[0]['luc']['meta']) ?> de lucro. A meta da empresa cadastrada é <?= $d0($empresa['fat']) ?> e <?= $d0($empresa['luc']) ?>, e só vale se nenhum mercadinho tiver meta.</p>
    <?php elseif (!$pdv_id): ?><p>Nenhum mercadinho tem meta própria, então vale a meta da empresa.</p>
    <?php else: ?><p>Vale só a meta deste mercadinho<?= $c['inaug'] && $c['no_mes'] < (int) date('t', strtotime($de)) ? ', proporcional aos ' . $dias($c['no_mes']) . ' em que ficou aberto no mês' : '' ?>.</p><?php endif; ?>
    <p><b>Plano</b> é a meta repartida igual pelos dias do mês, marcada com um traço na barra. Quem está acima dele está no ritmo.</p>
    <?php if (!$corre): ?><p>A meta não tem histórico: meses passados são comparados com a meta cadastrada hoje.</p><?php endif; ?>
</details>

<?php if (count($pdvs) > 1):
    $lista = array_diff_key($contas, [0 => 1]);
    // O mais atrasado e quem esta mais longe do proprio plano, em proporcao.
    $nota = static fn (array $x): float => $x['fat']['tem_meta'] && $x['fat']['plano'] > 0 ? $x['fat']['realizado'] / $x['fat']['plano'] : 99.0;
    uasort($lista, static fn (array $a, array $b): int => $nota($a) <=> $nota($b));
    $pior = array_key_first($lista); ?>
<section class="cartao">
    <h2>Por mercadinho</h2>
    <ul class="vd-pdvs mt-pdvs">
        <?php foreach ($lista as $id => $x): $este = $id === $pdv_id; ?>
        <li class="<?= $este ? 'vd-este' : ($pdv_id ? 'vd-outro' : '') ?>"><a href="<?= e($url($este ? 0 : $id)) ?>" <?= $este ? 'aria-current="true"' : '' ?>>
            <span class="mt-nome"><b><?= e($x['nome']) ?></b><?php if ($id === $pior && in_array($x['fat']['estado'], ['atras', 'perdida'], true)): ?> <span class="mt-pior"><?= $corre ? 'mais atrasado' : 'mais longe da meta' ?></span><?php endif; ?><?php if ($este): ?><small>Mostrando só este. Tocar mostra todos</small><?php endif; ?></span>
            <?php foreach (['fat' => 'Faturamento', 'luc' => 'Lucro'] as $k => $rotulo): $m = $x[$k]; ?>
                <span class="mt-linha"><span><?= $rotulo ?></span><b><?= $d0($m['realizado']) ?></b><small><?= $m['tem_meta'] ? 'de ' . $d0($m['meta']) . ' · ' . $pct($m['pct']) : '' ?></small></span>
                <?= $m['tem_meta'] ? $barra($m) : '' ?><?= $selo($m) ?>
            <?php endforeach; ?>
        </a></li>
        <?php endforeach; ?>
    </ul>
    <p class="gs-sub">Juntos: <?= $d0(array_sum(array_map(static fn (array $x): float => $x['fat']['realizado'], $lista))) ?> de faturamento e <?= $d0(array_sum(array_map(static fn (array $x): float => $x['luc']['realizado'], $lista))) ?> de lucro.</p>
</section>
<?php endif; ?>

<?php if ($plano['fat'] || $plano['luc']): ?>
<div class="sp-secao"><h2>Dia a dia</h2>
    <p class="gs-sub"><b>Meta do dia</b> é o que faltava dividido pelos dias que restavam<?= $corre ? '; de hoje em diante é o mesmo valor por dia do cartão' : '' ?>. <b>Contra o plano</b> é o acumulado do mês menos a meta repartida igual. Valores em reais.</p></div>
<?php foreach (['fat' => ['Faturamento', 'Vendeu'], 'luc' => ['Lucro', 'Lucrou']] as $k => [$rotulo, $fez]): if (!$plano[$k]) { continue; } $m = $c[$k]; $ordem = $corre ? array_reverse(array_filter($plano[$k], static fn (array $d): bool => !$d['futuro'])) : $plano[$k];
    $futuros = array_filter($plano[$k], static fn (array $d): bool => $d['futuro']); ?>
<details class="cartao mt-dias"><summary><?= $rotulo ?> por dia</summary>
<table><thead><tr><th scope="col">Dia</th><th scope="col">Meta do dia</th><th scope="col"><?= $fez ?></th><th scope="col">Contra o plano</th></tr></thead><tbody>
<?php foreach ([...array_reverse($futuros), ...$ordem] as $d): $fora = $c['inaug'] && $d['data'] < $c['inaug'];
    $meta_dia = $d['passado'] ? (float) $d['meta_dia'] : (float) $m['necessario']; ?>
    <tr class="<?= $d['hoje'] ? 'mt-hoje' : ($d['futuro'] ? 'mt-futuro' : '') ?>"><th scope="row"><?= (int) $d['dia'] ?> <small><?= $d['hoje'] ? 'hoje' : ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'][(int) date('w', strtotime($d['data']))] ?></small></th>
        <?php if ($fora): ?><td colspan="3">ainda não tinha aberto</td>
        <?php else: ?><td><?= $meta_dia > 0 ? $seco($meta_dia) : 'meta batida' ?></td>
        <td><?= $d['futuro'] ? '—' : $seco((float) $d['realizado_dia']) ?><?= $d['hoje'] ? ' <small>parcial</small>' : '' ?></td>
        <td><?php if ($d['futuro']): ?>—<?php else: ?><span class="<?= $d['diff_acum'] < 0 ? 'pr-ruim' : 'pr-boa' ?>"><?= $d['diff_acum'] < 0 ? '' : '+' ?><?= $seco((float) $d['diff_acum']) ?></span><?php endif; ?></td><?php endif; ?></tr>
<?php endforeach; ?></tbody></table>
</details>
<?php endforeach; ?>
<?php endif; ?>
<a class="botao vd-ver" href="<?= $ajustar ?>">Ajustar as metas<?= $pdv_id ? ' de ' . e(pdv_curto($pdvs[$pdv_id])) : '' ?></a>
</div>
