<?php
/**
 * A capa do app: quanto vendeu, se esta melhor ou pior que antes e o que pede
 * atencao hoje. Tema claro da Loja, em assets/gestao.css (so nesta tela).
 *
 * Nenhuma conta e feita aqui: os numeros vem prontos da rota.
 *
 * @var array  $u             o usuario
 * @var array  $painel        de vendas_painel()
 * @var array  $vendidos      produtos de hoje, do que mais faturou para o menos
 * @var array  $pdvs          os PDVs com venda, para o filtro
 * @var int    $pdv_id        o PDV mostrado; 0 e todos
 * @var ?array $sync          status e hora da ultima coleta de vendas
 * @var array  $variacao      hoje|semana|mes => % contra o passado, ou null
 * @var array  $sete_dias     de vendas_sete_dias()
 * @var int    $estoque_baixo itens no minimo ou abaixo, com venda na semana
 */
$h = $painel['hoje'];
$m = $painel['mes'];
$s = $painel['semana'];

$hora     = (int) date('G');
$saudacao = $hora < 5 || $hora >= 18 ? 'Boa noite' : ($hora < 12 ? 'Bom dia' : 'Boa tarde');
$primeiro = explode(' ', trim((string) $u['nome']))[0];

// O estado da coleta mora na linha da data, nunca por cima do conteudo.
$ultimo   = sync_ultimo();
$situacao = sync_ultimo_texto($ultimo) ?? 'ainda não sincronizado';
$atrasado = $ultimo !== null && time() - strtotime($ultimo) > 3600;
if (($sync['status'] ?? '') === 'erro') {
    $situacao = 'falha ao sincronizar, ' . $situacao;
    $atrasado = true;
} elseif ($atrasado) {
    $situacao .= ', puxe para sincronizar';
}

$periodos = [
    'hoje'   => ['Hoje',   'Vendido hoje',      $h['total'], 'vs. ontem no mesmo horário', '/transacoes'],
    'semana' => ['Semana', 'Vendido na semana', $s['total'], 'vs. semana passada até este horário',
                 '/vendas?' . http_build_query(['de' => $s['de'], 'ate' => $h['data'], 'pdv_id' => $pdv_id ?: null])],
    'mes'    => ['Mês',    'Vendido no mês',    $m['total'], 'vs. mês passado até este dia',
                 '/dashboard?' . http_build_query(['periodo' => 'mes', 'pdv_id' => $pdv_id ?: null])],
];
?>
<div class="gs" data-gestao>
<div class="gs-ola">
    <h1><?= e($saudacao . ', ' . $primeiro) ?></h1>
    <p><?= e(dia_semana_longo($h['data']) . ', ' . dia_mes_extenso($h['data'])) ?> ·
        <?php // O indicador do puxar-atualizar.js, aqui dentro da linha em vez do balao do layout. ?>
        <span id="puxar" class="<?= $atrasado ? 'gs-atrasado' : '' ?>" aria-live="polite" data-repouso="<?= e($situacao) ?>"><?= icone('sync') ?><span><?= e($situacao) ?></span></span>
    </p>
</div>

<?php // O mesmo aviso do topo da Loja: sem conta TouchPay, a capa fica zerada. ?>
<?= conta_aviso_loja() ?>

<?php // Com um PDV so, o filtro escolheria entre ele e ele mesmo. ?>
<?php if (count($pdvs) > 1 || $pdv_id > 0): ?>
<?php
$opcoes_pdv = ['0' => 'Todos os pontos de venda'];
foreach ($pdvs as $p) {
    $opcoes_pdv[(string) (int) $p['id']] = nome_exibir((string) $p['nome']);
}
?>
<form method="get" action="/" class="gs-pdv" data-trocar-pdv>
    <?= campo_escolha('loja', 'pdv_id', $opcoes_pdv, (string) $pdv_id, 'Ponto de venda') ?>
</form>
<?php endif; ?>

<div class="gs-resumo">
<section class="gs-venda" aria-label="Vendas">
    <div class="gs-abas" role="group" aria-label="Período">
        <?php foreach ($periodos as $chave => $p): ?>
            <button type="button" data-aba="<?= $chave ?>" aria-pressed="<?= $chave === 'hoje' ? 'true' : 'false' ?>"><?= $p[0] ?></button>
        <?php endforeach; ?>
    </div>
    <?php foreach ($periodos as $chave => [, $rotulo, $total, $contra, $link]): $v = $variacao[$chave]; ?>
        <div data-corpo="<?= $chave ?>" <?= $chave === 'hoje' ? '' : 'hidden' ?>>
            <p class="gs-rotulo"><?= $rotulo ?></p>
            <p class="gs-valor"><span class="gs-dado"><?= moeda($total) ?></span></p>
            <?php if ($v !== null): ?>
                <p class="gs-contra <?= $v > 0 ? 'gs-alta' : ($v < 0 ? 'gs-queda' : '') ?>"><span class="gs-dado"><?php if ($v !== 0): ?><span aria-hidden="true"><?= $v > 0 ? '▲' : '▼' ?></span><span class="gs-so-leitor"><?= $v > 0 ? 'Alta de' : 'Queda de' ?></span> <?php endif; ?><b><?= number_format(abs($v), 0, ',', '.') ?>%</b> <?= $contra ?></span></p>
            <?php endif; ?>
            <a class="gs-detalhes" href="<?= e($link) ?>">Ver detalhes<?= icone('seta-dir') ?></a>
        </div>
    <?php endforeach; ?>
</section>

<div class="gs-metricas">
    <?php
    // O valor grande sai curto no celular; tocar mostra inteiro.
    $dinheiro = static function (string $rotulo, float $valor): string {
        if ($valor < 1000) {
            return '<div class="gs-metrica"><span>' . $rotulo . '</span><strong class="gs-dado">' . moeda($valor) . '</strong><small>no mês</small></div>';
        }
        return '<button type="button" class="gs-metrica" data-inteiro aria-label="' . e($rotulo . ' no mês: ' . moeda($valor)) . '"><span>' . $rotulo . '</span>'
             . '<strong class="gs-dado"><span class="gs-curto">' . moeda_compacta($valor) . '</span><span class="gs-cheio">' . moeda($valor) . '</span></strong><small>no mês</small></button>';
    };
    ?>
    <?= $dinheiro('Total do mês', (float) $m['total']) ?>
    <?= $dinheiro('Ticket médio', (float) $m['ticket']) ?>
    <div class="gs-metrica"><span>Transações</span><strong class="gs-dado"><?= number_format((int) $m['vendas'], 0, ',', '.') ?></strong><small>no mês</small></div>
</div>
</div>

<?php if ($estoque_baixo > 0): ?>
<a class="gs-alerta" href="/loja?<?= e(http_build_query(['estoque' => 'baixo', 'pdv' => $pdv_id ?: null])) ?>">
    <?= icone('alerta') ?>
    <span><b class="gs-dado"><?= $estoque_baixo ?></b> <?= $estoque_baixo === 1 ? 'produto que vendeu nos últimos 7 dias está' : 'produtos que venderam nos últimos 7 dias estão' ?> com estoque baixo.</span>
    <b>Ver</b>
</a>
<?php endif; ?>

<div class="gs-colunas">
<section class="cartao gs-semana">
    <?php $ultima = end($sete_dias); ?>
    <div class="gs-cabeca">
        <h2>Vendas da semana</h2>
        <p data-dia-escolhido aria-live="polite"><span>Hoje</span> <b class="gs-dado"><?= moeda($ultima['valor']) ?></b></p>
    </div>
    <div class="gs-barras">
        <?php foreach ($sete_dias as $b): ?>
            <?php
            $e_hoje = $b['data'] === $h['data'];
            $dia    = $e_hoje ? 'Hoje' : dia_semana_longo($b['data']) . ', ' . date('d/m', strtotime($b['data']));
            ?>
            <button type="button" class="<?= $e_hoje ? 'gs-hoje' : '' ?>" aria-pressed="<?= $e_hoje ? 'true' : 'false' ?>"
                    data-dia="<?= e($dia) ?>" data-moeda="<?= e(moeda($b['valor'])) ?>" aria-label="<?= e($dia . ': ' . moeda($b['valor'])) ?>">
                <span class="gs-trilho"><span style="height:<?= number_format($b['altura'], 1, '.', '') ?>%"></span></span>
                <span class="gs-dia"><?= e(mb_substr(dia_semana_longo($b['data']), 0, 3)) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
</section>

<section class="cartao recolhivel gs-vendidos">
    <?php $n = count($vendidos); ?>
    <h2>Mais vendidos hoje</h2>
    <?php if (!$vendidos): ?>
        <p class="gs-vazio"><?= icone('carrinho') ?><b>Nenhuma venda hoje ainda</b>
            <span>Assim que sair a primeira, ela aparece aqui.</span></p>
    <?php else: ?>
    <p class="gs-sub"><?= $n === 1 ? '1 produto' : $n . ' produtos · ordenado por valor' ?></p>
    <ul>
        <?php foreach ($vendidos as $i => $p): ?>
            <?php
            $qtd   = num_br($p['quantidade']);
            $total = round((float) $p['total'], 2);
            // Produto sem custo conhecido volta null: melhor faltar do que inventar.
            $ganho = $p['contribuicao'] !== null ? round((float) $p['contribuicao'], 2) : null;
            // Cada produto abre e mostra em quais PDVs saiu (produto-vendido.js).
            $detalhe = '/vendas/produto?' . http_build_query([
                'grupo' => (string) $p['grupo'], 'de' => $h['data'], 'ate' => $h['data'], 'pdv_id' => $pdv_id ?: null,
            ]);
            ?>
            <li<?= $i >= LISTA_A_VISTA ? ' class="extra"' : '' ?>><details data-detalhe="<?= e($detalhe) ?>">
                <summary>
                    <span class="gs-nome"><?= e(nome_exibir((string) $p['descricao'])) ?></span>
                    <b class="gs-total gs-dado"><?= moeda($total) ?></b>
                    <span class="gs-qtd"><?= e(qtd_fmt($qtd)) ?> un<?= $qtd > 0 ? ' · ' . moeda($total / $qtd) . ' cada' : '' ?></span>
                    <?php if ($ganho !== null): ?>
                        <span class="gs-ganho gs-dado <?= $ganho < 0 ? 'gs-perda' : '' ?>"><span class="gs-so-leitor">Ganho </span><?= ($ganho < 0 ? '−' : '+') . moeda(abs($ganho)) ?></span>
                    <?php endif; ?>
                </summary>
                <?php if ($ganho !== null): $custo = round((float) $p['custo'], 2); ?>
                    <?php // As taxas saem pela diferenca dos valores ja arredondados: a conta fecha no centavo. ?>
                    <dl class="gs-conta">
                        <div><dt>Vendido</dt><dd><?= moeda($total) ?></dd></div>
                        <div><dt>Custo da mercadoria<?= $qtd > 0 && $qtd != 1 ? ' (' . moeda($custo / $qtd) . ' cada)' : '' ?><?= empty($p['com_nota']) ? ', estimado' : '' ?></dt><dd>−<?= moeda($custo) ?></dd></div>
                        <div><dt>Taxas e impostos</dt><dd>−<?= moeda($total - $custo - $ganho) ?></dd></div>
                        <div><dt>Ganho</dt><dd><?= ($ganho < 0 ? '−' : '') . moeda(abs($ganho)) ?></dd></div>
                    </dl>
                <?php endif; ?>
                <div data-detalhe-corpo><p class="ajuda">Carregando…</p></div>
            </details></li>
        <?php endforeach; ?>
    </ul>
    <?= $n > LISTA_A_VISTA ? ver_mais_baixo('Ver todos os ' . $n . ' produtos') : '' ?>
    <?php endif; ?>
</section>
</div>
</div>
