<?php
/**
 * Margens: um card por produto, com a faixa do pior mercadinho. A regua e uma so
 * (margem_faixas) e os cortes ficam escritos; 2x e filtro de precificacao, nao alarme.
 *
 * @var array $itens   de margens_agrupar(), ja filtrados, ordenados e cortados @var int $achou quantos antes do corte
 * @var array $geral   faixa => quantos produtos, sem busca @var array $conta o mesmo com a busca de agora
 * @var array $min     margens_minimos() @var array $saude margens_saude() @var array $taxas margens_taxas()
 * @var array $fontes  produto_id => a nota do custo @var float $menor @var int $abaixo2 @var int $na_mao @var int $resolvidos
 * @var string $filtro @var string $busca @var string $ordem @var array $pdvs @var int $pdv_id @var ?array $sync
 */
$milhar = static fn (int $n): string => number_format($n, 0, ',', '.');
$pl  = static fn (int $n, string $um, string $mais): string => $milhar($n) . ' ' . ($n === 1 ? $um : $mais);
$x   = static fn (float $n): string => number_format($n, 2, ',', '.') . '×';
$pct = static fn (float $n, int $casas = 2): string => number_format($n, $casas, ',', '.') . '%';
$padrao = $filtro === 'sem_custo' ? 'giro' : 'fator';
$atuais = ['q' => $busca, 'filtro' => $filtro, 'pdv' => $pdv_id ?: '', 'ordem' => $ordem === $padrao ? '' : $ordem];
$link = static fn (array $troca): string => '/margens?' . http_build_query(array_filter($troca + $atuais, static fn ($v): bool => $v !== '' && $v !== 0));
$ocultos = static function (string ...$menos) use ($atuais): string {
    $html = '';
    foreach ($atuais as $k => $v) {
        $html .= in_array($k, $menos, true) || $v === '' ? '' : '<input type="hidden" name="' . $k . '" value="' . e((string) $v) . '">';
    }
    return $html;
};
$faixas = margem_faixas($min);
$cortes = array_values(array_filter([$min['prejuizo'], $min['operacao'], $min['alerta']]));
$alerta = $cortes ? max($cortes) : 0.0;
$onde   = $pdv_id ? ' em ' . pdv_curto((string) $pdvs[$pdv_id]) : '';
$total_geral = array_sum($geral);
$graves = $geral['prejuizo'] + $geral['aperto'];
$com_custo = $total_geral - $geral['sem_custo'] - $geral['ignorado'];

// A escala do card: uma parte igual por faixa, para 1,10 e 1,16 nao se encostarem.
$marcos = array_values(array_unique($cortes));
sort($marcos);
if (!$marcos || end($marcos) < MARGEM_FATOR_ALVO) {
    $marcos[] = MARGEM_FATOR_ALVO;
}
$posicao = static function (float $f) use ($marcos): float {
    $pontos = [min(1.0, $marcos[0] - 0.1), ...$marcos, end($marcos) + 1];
    $parte = 100 / (count($pontos) - 1);
    foreach ($pontos as $i => $ate) {
        if ($f <= $ate) {
            return $i === 0 ? 1.5 : max(1.5, ($i - 1 + ($f - $pontos[$i - 1]) / ($ate - $pontos[$i - 1])) * $parte);
        }
    }
    return 98.5;
};
$sinal = ['prejuizo' => '▼', 'aperto' => '!', 'alerta' => '!', 'saudavel' => '✓', 'sem_custo' => '?', 'ignorado' => '–'];
$nome_faixa = static fn (string $f): string => ['sem_custo' => 'Sem custo', 'ignorado' => 'Fora da fila'][$f] ?? $faixas[$f][0];
?>
<div class="pr gs ct mg" data-lista data-regua="<?= e((string) json_encode(['faixas' => ['prejuizo' => $min['prejuizo'], 'aperto' => $min['operacao'], 'alerta' => $min['alerta']],
    'nomes' => array_map(static fn (array $f): string => $f[0], $faixas), 'variavel' => $min['pct_variavel'], 'fixo' => $min['pct_fixo'], 'alerta' => $alerta])) ?>">
<div class="ct-topo"><a class="voltar" href="/loja">← Loja</a><?= puxar_linha($sync) ?></div>
<div class="gs-ola">
    <h1>Margens</h1>
    <p>Fator = preço de venda ÷ custo</p>
</div>
<?= conta_aviso_loja() ?>

<?php if (!$total_geral): ?>
    <div class="cartao gs-vazio"><?= icone('barras') ?><b>Nenhum produto com preço na prateleira</b><span>Arraste a tela para baixo para buscar do TouchPay.</span></div>
<?php else: ?>
<?php if ($graves): ?>
    <a class="gs-alerta mg-grave" href="<?= e($link(['filtro' => $geral['prejuizo'] ? 'prejuizo' : 'aperto', 'q' => ''])) ?>"><?= icone('alerta') ?>
        <span><b><?= $geral['prejuizo'] ? $pl($geral['prejuizo'], 'produto dá prejuízo', 'produtos dão prejuízo') : '' ?><?= $geral['prejuizo'] && $geral['aperto'] ? ' e ' : '' ?><?= $geral['aperto'] ? $pl($geral['aperto'], 'está no aperto', 'estão no aperto') : '' ?></b><?= e($onde) ?></span><b aria-hidden="true">›</b></a>
<?php elseif ($com_custo): ?>
    <p class="mg-bom"><b>✓ Nada em prejuízo<?= e($onde) ?></b><span>Nenhum produto com custo abaixo de <?= $x($min['operacao'] ?? $min['prejuizo'] ?? 1) ?>. Menor fator hoje: <?= $x($menor) ?>.</span></p>
<?php endif; ?>
<?php if ($geral['alerta']): ?>
    <a class="gs-alerta" href="<?= e($link(['filtro' => 'alerta', 'q' => ''])) ?>"><?= icone('percentual') ?>
        <span><b><?= $pl($geral['alerta'], 'produto', 'produtos') ?> em alerta</b>, com fator abaixo de <?= $x($min['alerta']) ?></span><b aria-hidden="true">›</b></a>
<?php endif; ?>
<?php if ($geral['sem_custo'] && $filtro !== 'sem_custo'): ?>
    <a class="gs-alerta mg-sem" href="<?= e($link(['filtro' => 'sem_custo', 'q' => '', 'ordem' => ''])) ?>"><?= icone('nota') ?>
        <span><b><?= $pl($geral['sem_custo'], 'produto', 'produtos') ?> sem custo</b><?= e($onde) ?>: não dá para saber a margem<?= $na_mao ? '. ' . $pl($na_mao, 'tem', 'têm') . ' estoque agora' : '' ?></span><b aria-hidden="true">›</b></a>
<?php endif; ?>

<section class="cartao mg-saude" aria-label="Saúde da margem">
    <dl>
        <?php if ($com_custo): ?><div><dt>Saudáveis</dt><dd><?= $pct($geral['saudavel'] * 100 / $com_custo, 0) ?></dd><dd class="gs-sub"><?= $milhar($geral['saudavel']) ?> de <?= $milhar($com_custo) ?> com custo</dd></div><?php endif; ?>
        <?php if ($saude['margem'] !== null): ?><div><dt>Margem média</dt><dd><?= $pct($saude['margem'], 1) ?></dd><dd class="gs-sub">do que vendeu em 30 dias, antes das taxas</dd></div><?php endif; ?>
        <?php if ($saude['impacto'] > 0): ?><div><dt>Falta de margem</dt><dd><?= moeda($saude['impacto']) ?></dd><dd class="gs-sub">em 30 dias, até o fator <?= $x($alerta) ?></dd></div><?php endif; ?>
    </dl>
    <details class="mg-como"><summary>Como é calculado</summary>
        <ul class="mg-regua"><?php foreach ($faixas as $f => [$nome, $corte]): ?><li class="mg-<?= $f ?>"><b><?= $sinal[$f] ?> <?= e($nome) ?></b> <?= $corte ?></li><?php endforeach; ?></ul>
        <p>De cada venda saem <b><?= $pct($min['pct_variavel']) ?></b><?php if ($taxas): ?>, na média dos últimos 90 dias: <?php
            $t = []; foreach ($taxas as $nome => $v) { $t[] = mb_strtolower($nome) . ' ' . ($nome === 'Imposto' && $v == 0 ? 'desligado' : $pct($v)); } echo e(implode(', ', $t)); ?><?php endif; ?>.
            <?php if ($min['prejuizo'] !== null): ?>Abaixo de <?= $x($min['prejuizo']) ?> a venda não cobre nem isso: é prejuízo.<?php endif; ?></p>
        <?php if ($min['pct_fixo'] !== null && $min['operacao'] !== null): ?><p>Os custos fixos do mês pesam mais <?= $pct($min['pct_fixo']) ?> do faturamento projetado. Entre <?= $x($min['prejuizo'] ?? 1) ?> e <?= $x($min['operacao']) ?> a venda cobre as taxas, mas não os fixos.</p><?php endif; ?>
        <p>O alerta de <?= $x($min['alerta']) ?> é escolha sua: <a href="/config/avisos">mudar nos Avisos</a>. As taxas mudam em <a href="/config/taxas">Taxas</a>. Em Vendas a porcentagem é a do período da tela, por isso pode ser um pouco diferente.</p>
    </details>
</section>

<form method="get" action="/margens" class="pr-busca" role="search" data-ao-vivo>
    <?= $ocultos('q') ?>
    <label class="vf-busca"><?= icone('busca') ?><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Nome, código ou categoria"
        aria-label="Buscar nome, código ou categoria" enterkeyhint="search" autocomplete="off" autocorrect="off" spellcheck="false">
        <button type="button" class="ct-limpar" data-limpar aria-label="Limpar busca" <?= $busca === '' ? 'hidden' : '' ?>>×</button></label>
</form>

<div class="pr" data-resultado>
<nav class="vt-chips pr-chips" aria-label="Faixa de margem">
    <a href="<?= e($link(['filtro' => '', 'q' => '', 'ordem' => ''])) ?>" <?= $filtro === '' ? 'aria-current="true"' : '' ?>>Todos · <?= $milhar(array_sum($conta)) ?></a>
    <?php foreach (array_keys($faixas + ['sem_custo' => 1, 'ignorado' => 1]) as $f): if ($f === 'ignorado' && !$conta[$f] && $filtro !== $f) { continue; } ?>
        <a href="<?= e($link(['filtro' => $f, 'ordem' => ''])) ?>" class="<?= $conta[$f] ? ['prejuizo' => 'pr-urgente', 'aperto' => 'nt-atencao', 'alerta' => 'nt-atencao', 'sem_custo' => 'nt-atencao'][$f] ?? '' : '' ?>" <?= $filtro === $f ? 'aria-current="true"' : '' ?>><?= e($nome_faixa($f)) ?><?= isset($faixas[$f]) ? ' ' . $faixas[$f][1] : '' ?> · <?= $milhar($conta[$f]) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($busca !== ''): ?><p class="gs-sub">Contagens só do que bate com “<?= e($busca) ?>”. No total são <?= $pl($total_geral, 'produto', 'produtos') ?><?= e($onde) ?>.</p><?php endif; ?>
<form method="get" action="/margens" class="pr-escolhas">
    <?= $ocultos('pdv', 'ordem') ?>
    <?php if (count($pdvs) > 1): ?><?= campo_escolha('pdv', 'pdv', ['0' => 'Todos os PDVs'] + array_map('nome_exibir', $pdvs), (string) $pdv_id, 'Ponto de venda') ?><?php endif; ?>
    <?= campo_escolha('lista', 'ordem', array_map(static fn (string $r): string => 'Ordenar: ' . $r, margens_ordens()), $ordem, 'Ordenar') ?>
</form>
<?php if ($ordem === 'impacto'): ?><p class="gs-sub">Impacto: o que faltou no preço para chegar a <?= $x($alerta) ?>, vezes o que vendeu em 30 dias.</p><?php endif; ?>
<?php if ($filtro === 'atencao' || $filtro === 'abaixo2'): ?>
    <p class="mg-selo-filtro"><span><?= $filtro === 'atencao' ? 'Tudo abaixo do alerta de ' . $x($alerta) : 'Abaixo do fator-alvo ' . $x(MARGEM_FATOR_ALVO) . ' (não é alarme)' ?></span><a class="vt-link" href="<?= e($link(['filtro' => ''])) ?>">Tirar filtro</a></p>
<?php elseif (in_array($filtro, ['', 'saudavel'], true) && $abaixo2): ?>
    <a class="vt-link mg-alvo" href="<?= e($link(['filtro' => 'abaixo2'])) ?>">Ver os <?= $milhar($abaixo2) ?> abaixo do fator-alvo <?= $x(MARGEM_FATOR_ALVO) ?></a>
<?php endif; ?>
<?php if ($filtro === 'sem_custo'): ?>
<section class="cartao mg-fila">
    <h2><?= $pl($conta['sem_custo'], 'produto', 'produtos') ?> para resolver</h2>
    <p class="gs-sub">O custo vem da nota de compra, pelo código de barras. Escaneie a nota do produto, ligue a um item que já veio sem código, ou tire da fila o que não tem nota.<?= $na_mao ? ' Comece pelos ' . $milhar($na_mao) . ' com estoque.' : '' ?></p>
    <?php $feitos = $resolvidos + $geral['ignorado']; if ($feitos && $busca === ''): $antes = $feitos + $geral['sem_custo']; ?>
        <div class="mg-progresso" aria-hidden="true"><span style="width:<?= (int) round($feitos * 100 / $antes) ?>%"></span></div>
        <p class="gs-sub"><b><?= $milhar($antes) ?> → <?= $milhar($geral['sem_custo']) ?></b>: <?= $resolvidos ? $pl($resolvidos, 'ganhou', 'ganharam') . ' o primeiro custo em 30 dias' : '' ?><?= $resolvidos && $geral['ignorado'] ? ' e ' : '' ?><?= $geral['ignorado'] ? $pl($geral['ignorado'], 'saiu', 'saíram') . ' da fila' : '' ?>.</p>
    <?php endif; ?>
    <a class="botao botao-alt" href="/escanear">Escanear nota</a>
</section>
<?php endif; ?>

<?php if ($itens): ?>
<ul class="pr-lista">
    <?php foreach ($itens as $n => $p):
        $tem = $p['custo'] !== null;
        $precos = array_unique(array_map(static fn (array $l): string => moeda($l['venda']), $p['pdvs']));
        $fonte = $fontes[$p['produto_id']] ?? null;
        usort($p['pdvs'], static fn (array $a, array $b): int => [$a['fator'], $a['nome']] <=> [$b['fator'], $b['nome']]);
        $pior = $p['pdvs'][0];
        $ajusta = array_values(array_filter($p['pdvs'], static fn (array $l): bool => $l['externo_id'] > 0));
        $dados = ['k' => $p['chave'], 'nome' => $p['nome'], 'custo' => $p['custo'], 'pdvs' => array_map(static fn (array $l): array =>
            ['id' => $l['id'], 'nome' => $l['nome'], 'venda' => $l['venda'], 'ext' => $l['externo_id'], 'cod' => $l['codigo'], 'desc' => $l['descricao']], $ajusta)]; ?>
        <li><article class="pr-card mg-card" aria-labelledby="mg<?= $n ?>" data-mg="<?= e((string) json_encode($dados, JSON_UNESCAPED_UNICODE)) ?>">
            <?= produto_miniatura($p['nome'], $p['imagem']) ?>
            <div class="pr-titulo">
                <h3 class="pr-nome" id="mg<?= $n ?>"><?= e($p['nome']) ?></h3>
                <span class="mg-selo mg-<?= $p['faixa'] ?>"><span aria-hidden="true"><?= $sinal[$p['faixa']] ?></span> <?= e($nome_faixa($p['faixa'])) ?></span>
            </div>
            <?php if ($tem): ?><p class="mg-fator"><b><?= $x($p['fator']) ?></b><small>margem <?= $pct(($pior['venda'] - $p['custo']) / $pior['venda'] * 100, 0) ?></small></p><?php endif; ?>
            <div class="sp-corpo">
            <?php if ($tem): ?>
                <div class="mg-escala" role="img" aria-label="Fator <?= $x($p['fator']) ?>, faixa <?= e($nome_faixa($p['faixa'])) ?>. Marcos: <?= e(implode(', ', array_map($x, $marcos))) ?>" style="--n:<?= count($marcos) + 1 ?>">
                    <div class="mg-trilho"><?php foreach ($marcos as $m): ?><i class="mg-z-<?= margem_faixa($m - 0.0001, $min) ?>"></i><?php endforeach; ?><i class="mg-z-saudavel"></i><b style="left:<?= round($posicao($p['fator']), 1) ?>%"></b></div>
                    <div class="mg-marcos"><?php foreach ($marcos as $i => $m): ?><span style="left:<?= round(($i + 1) * 100 / (count($marcos) + 1), 2) ?>%"><?= $x($m) ?></span><?php endforeach; ?></div>
                </div>
                <p class="mg-conta">Vende <?= count($precos) > 1 ? 'de ' : '' ?><b><?= e(implode(' a ', count($precos) > 1 ? [moeda(min(array_column($p['pdvs'], 'venda'))), moeda(max(array_column($p['pdvs'], 'venda')))] : $precos)) ?></b> · custou <b><?= moeda($p['custo']) ?></b><?php if ($fonte): ?> <a href="/notas/<?= $fonte['nota'] ?>">na nota de <?= e(date(substr($fonte['data'], 0, 4) === date('Y') ? 'd/m' : 'd/m/Y', strtotime($fonte['data']))) ?></a><?php endif; ?></p>
                <p class="gs-sub"><?= $pior['sobra'] >= 0 ? 'Sobram' : 'Perde' ?> <b><?= moeda(abs($pior['sobra'])) ?></b> por unidade depois das taxas<?php if ($pior['sobra_apos_fixo'] !== null): ?> e <?= $pior['sobra_apos_fixo'] >= 0 ? '' : 'perde ' ?><b><?= moeda(abs($pior['sobra_apos_fixo'])) ?></b> depois dos fixos<?php endif; ?><?= count($precos) > 1 ? ', no ' . e($pior['nome']) : '' ?>.</p>
            <?php endif; ?>
                <ul class="mg-pdvs">
                    <?php foreach ($p['pdvs'] as $l): ?>
                        <li><b><?= e($l['nome']) ?></b> <span><?= moeda($l['venda']) ?><?= $tem && count($precos) > 1 ? ' · ' . $x($l['fator']) : '' ?></span>
                            <span class="<?= $l['estoque'] <= 0 ? 'mg-zero' : '' ?>"><?= $l['estoque'] <= 0 ? 'sem estoque' : qtd_fmt($l['estoque']) . ' em estoque' ?></span>
                            <span><?= $l['vendidos'] > 0 ? qtd_fmt($l['vendidos']) . ($l['vendidos'] == 1 ? ' vendido' : ' vendidos') . ' em 30 dias' : 'sem venda em 30 dias' ?></span></li>
                    <?php endforeach; ?>
                </ul>
                <?php if (count($precos) > 1): ?><p class="gs-sub mg-diverge">Preço diferente entre os mercadinhos.</p><?php endif; ?>
                <?php if ($p['validade']): $d = (int) floor((strtotime($p['validade']) - strtotime(date('Y-m-d'))) / 86400); ?><p class="gs-sub <?= $d < 0 ? 'ct-vencido' : '' ?>"><?= $d < 0 ? 'Venceu' : 'Vence' ?> em <?= data_fmt($p['validade']) ?></p><?php endif; ?>
                <p class="gs-sub mg-codigo"><?= e(implode(' · ', array_filter([$p['categoria'] !== '' ? nome_exibir($p['categoria']) : '', $p['ean'] ?: $p['codigo']]))) ?></p>
            <?php if ($tem && $ajusta): ?>
                <div class="mg-acoes"><label class="mg-marca"><input type="checkbox" data-marcar aria-label="Selecionar <?= e($p['nome']) ?> para ajustar em lote"><span>Selecionar</span></label>
                    <button type="button" class="botao botao-alt" data-ajustar>Ajustar preço</button></div>
            <?php elseif ($p['faixa'] === 'ignorado'): ?>
                <button type="button" class="botao botao-alt" data-devolver>Voltar para a fila</button>
            <?php elseif (!$tem): ?>
                <button type="button" class="botao" data-procurar>Procurar nas minhas notas</button>
                <div class="sp-saidas"><button type="button" class="vt-link" data-ignorar>Não tem nota: tirar da fila</button></div>
            <?php endif; ?>
                <p class="sp-msg" data-msg role="status"></p>
            </div>
        </article></li>
    <?php endforeach; ?>
</ul>
<div class="pr-mais" data-mais>
    <p aria-live="polite">Mostrando <?= $milhar(count($itens)) ?> de <?= $pl($achou, 'produto', 'produtos') ?></p>
    <?php if ($achou > count($itens)): ?><a class="botao botao-alt" href="<?= e($link(['n' => count($itens) + MARGENS_POR_PAGINA])) ?>">Mostrar mais <?= min(MARGENS_POR_PAGINA, $achou - count($itens)) ?></a><?php endif; ?>
</div>
<?php elseif ($busca !== ''): ?>
    <div class="cartao gs-vazio"><?= icone('busca') ?><b>Nenhum produto para “<?= e($busca) ?>”<?= $filtro !== '' ? ' nesta faixa' : '' ?></b><a class="botao" href="<?= e($link(['q' => '', 'filtro' => ''])) ?>">Limpar busca</a></div>
<?php elseif (in_array($filtro, ['prejuizo', 'aperto', 'alerta', 'atencao', 'abaixo2'], true)): ?>
    <div class="cartao gs-vazio"><?= icone('barras') ?><b>✓ Nenhum produto <?= ['prejuizo' => 'em prejuízo', 'aperto' => 'no aperto', 'alerta' => 'em alerta', 'atencao' => 'abaixo do alerta', 'abaixo2' => 'abaixo de 2×'][$filtro] ?></b><?php if ($geral['sem_custo']): ?><span>Os <?= $milhar($geral['sem_custo']) ?> sem custo ficam fora desta conta.</span><?php endif; ?></div>
<?php elseif ($filtro === 'sem_custo'): ?>
    <div class="cartao gs-vazio"><?= icone('nota') ?><b>✓ Todos os produtos têm custo</b></div>
<?php else: ?>
    <div class="cartao gs-vazio"><?= icone('barras') ?><b>Nenhum produto nesta faixa</b><a class="botao" href="/margens">Ver todos</a></div>
<?php endif; ?>
</div>
<div class="mg-lote" data-lote hidden><span data-lote-n aria-live="polite"></span><button type="button" class="vt-link" data-lote-limpar>Limpar</button><button type="button" class="botao" data-lote-ajustar>Ajustar preços</button></div>
<?php endif; ?>
<dialog class="cf-dialogo mg-dialogo" id="mg-dialogo" aria-labelledby="mg-d-titulo"><h2 id="mg-d-titulo"></h2><div data-corpo></div></dialog>
</div>
<script src="/assets/lista.js?v=3" defer></script>
<script src="/assets/margens.js?v=4" defer></script>
