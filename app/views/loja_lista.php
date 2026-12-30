<?php
/**
 * O Catalogo: o que ha na prateleira, onde, e o que zerou ou nao bate. Um card
 * por produto; linha e produto x PDV, e so o resumo do topo conta linhas.
 *
 * O endereco guarda tudo (busca, filtros, ordem e quantos estao a vista):
 * voltar da ficha devolve a mesma lista na mesma posicao. A busca troca so o
 * [data-resultado] enquanto se digita (assets/lista.js).
 *
 * @var array  $produtos   os que estao a vista, de catalogo_agrupar()
 * @var int    $achou      quantos a busca e os filtros acharam
 * @var array  $contagem   filtro de estoque => quantos produtos
 * @var array  $totais     de loja_totais(), do PDV escolhido ou de todos
 * @var array  $pdvs @var int $pdv_id @var string $busca @var string $ordem @var string $estoque
 * @var array  $categorias @var string $categoria @var ?array $sync
 */
$milhar = static fn ($n): string => number_format((float) $n, 0, ',', '.');
$atuais = ['q' => $busca, 'estoque' => $estoque, 'pdv' => $pdv_id ?: '', 'cat' => $categoria, 'ordem' => $ordem === 'nome' ? '' : $ordem];
$link = static fn (array $troca): string => '/catalogo?' . http_build_query(array_filter($troca + $atuais, static fn ($v): bool => $v !== ''));
$ocultos = static function (array $menos) use ($atuais): string {
    $html = '';
    foreach (array_diff_key($atuais, array_flip($menos)) as $k => $v) {
        $html .= $v === '' ? '' : '<input type="hidden" name="' . $k . '" value="' . e((string) $v) . '">';
    }
    return $html;
};
$opcoes_pdv = ['0' => 'Todos os PDVs'];
foreach ($pdvs as $p) {
    $opcoes_pdv[(string) (int) $p['id']] = pdv_curto((string) $p['nome']);
}
$opcoes_cat = ['' => 'Todas as categorias'];
foreach ($categorias as $c) {
    $opcoes_cat[$c] = nome_exibir($c);
}
$criterio = [
    'com'     => $pdv_id > 0 ? '' : 'Tem estoque em pelo menos um PDV.',
    'sem'     => $pdv_id > 0 ? '' : 'Zerado em todos os PDVs. Para ver o que falta em um deles, escolha o PDV.',
    'baixo'   => 'Tem estoque, mas no mínimo cadastrado no TouchPay ou abaixo dele, e vendeu nos últimos 7 dias.',
    'diverge' => 'O estoque do TouchPay não bate com o que entrou nas notas menos o que foi vendido.',
][$estoque] ?? '';
$filtrado = $busca !== '' || $estoque !== '' || $pdv_id > 0 || $categoria !== '';
?>
<div class="pr gs ct" data-lista>
<a class="voltar" href="/loja">← Loja</a>
<div class="gs-ola">
    <h1>Catálogo</h1>
    <p>O que está na prateleira dos mercadinhos<br><?= puxar_linha($sync) ?></p>
</div>
<?= conta_aviso_loja() ?>

<?php if (!$pdvs): ?>
    <div class="cartao gs-vazio"><?= icone('caixa') ?><b>Nenhum ponto de venda ainda</b><span>Arraste a tela para baixo para buscar preços e estoque.</span></div>
<?php else: ?>
<section class="gs-venda" aria-label="Resumo">
    <p class="gs-rotulo">Na prateleira<?= $pdv_id > 0 ? ' em ' . e($opcoes_pdv[(string) $pdv_id]) : '' ?> · a preço de venda</p>
    <p class="gs-valor"><?= moeda($totais['valor_venda']) ?></p>
    <p class="ct-linhas"><?= $milhar($totais['com_estoque']) ?> <?= $pdv_id > 0 ? 'produtos' : 'linhas' ?> com estoque · <?= $milhar($totais['sem_estoque']) ?> sem estoque<?= $pdv_id > 0 ? '' : '<small>Cada linha é um produto em um PDV</small>' ?></p>
</section>

<form method="get" action="/catalogo" class="pr-busca" role="search" data-ao-vivo>
    <?= $ocultos(['q']) ?>
    <label class="vf-busca"><?= icone('busca') ?><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Buscar nome, código ou categoria..."
        aria-label="Buscar nome, código ou categoria" enterkeyhint="search" autocomplete="off" autocorrect="off" spellcheck="false">
        <button type="button" class="ct-limpar" data-limpar aria-label="Limpar busca" <?= $busca === '' ? 'hidden' : '' ?>>×</button></label>
</form>

<div class="pr" data-resultado>
<nav class="vt-chips pr-chips" aria-label="Estoque">
    <?php foreach (['' => 'Todos'] + catalogo_estoques() as $chave => $rotulo): if ($chave === 'diverge' && $pdv_id > 0) { continue; } ?>
        <a href="<?= e($link(['estoque' => $chave])) ?>" class="<?= $chave === 'baixo' && $contagem[$chave] > 0 ? 'pr-urgente' : '' ?>" <?= $estoque === $chave ? 'aria-current="true"' : '' ?>><?= $rotulo ?> · <?= $milhar($contagem[$chave]) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($criterio !== ''): ?><p class="gs-sub ct-criterio"><?= $criterio ?></p><?php endif; ?>

<form method="get" action="/catalogo" class="pr-escolhas ct-escolhas">
    <?= $ocultos(['pdv', 'cat', 'ordem']) ?>
    <?php if (count($pdvs) > 1): ?><?= campo_escolha('pdv', 'pdv', $opcoes_pdv, (string) $pdv_id, 'Ponto de venda') ?><?php endif; ?>
    <?= campo_escolha('etiqueta', 'cat', $opcoes_cat, $categoria, 'Categoria') ?>
    <?= campo_escolha('lista', 'ordem', array_map(static fn (string $r): string => 'Ordenar: ' . $r, catalogo_ordens()), $ordem, 'Ordenar') ?>
</form>

<?php if (!$produtos): ?>
    <div class="cartao gs-vazio"><?= icone('busca') ?>
        <b>Nenhum produto encontrado<?= $busca !== '' ? ' para “' . e($busca) . '”' : '' ?></b>
        <?php if ($ordem === 'validade'): ?><span>Por vencimento só aparece quem tem validade cadastrada no Repor.</span><?php endif; ?>
        <?php if ($filtrado): ?><a class="botao" href="/catalogo">Limpar busca e filtros</a><?php endif; ?>
    </div>
<?php else: ?>
<ul class="pr-lista">
    <?php foreach ($produtos as $p):
        $val = $p['validade'] && ($p['validade']['tem'] || $ordem === 'validade') ? validade_estado($p['validade']['data']) : null;
        // Fora da ordem por vencimento, so a que pede atencao.
        $val = $val && ($val['classe'] !== '' || $ordem === 'validade') ? $val : null; ?>
        <li><a class="pr-card ct-card" href="/catalogo/<?= $p['externo'] ?>">
            <?= produto_miniatura($p['nome'], $p['imagem']) ?>
            <div class="pr-titulo">
                <span class="pr-nome"><?= e($p['nome']) ?></span>
                <?php if ($p['categoria'] !== ''): ?><span class="pr-compra"><?= e(nome_exibir($p['categoria'])) ?></span><?php endif; ?>
            </div>
            <span class="ct-preco"><?php if ($p['preco'] === null): ?><small>sem preço</small><?php else: ?><?= $p['divergente'] && count($p['pdvs']) > 1 ? '<small>a partir de</small>' : '' ?><b><?= moeda($p['preco']) ?></b><?php endif; ?><?= icone('seta-dir') ?></span>
            <?php if ($p['divergente'] || $p['diverge'] || $val): ?>
                <span class="pr-selos">
                    <?php if ($val): ?><span class="pr-selo ct-<?= $val['classe'] ?: 'normal' ?>"><?= e($val['texto']) ?><?= count($p['pdvs']) > 1 && $p['validade']['pdv'] !== null ? ' · ' . e(pdv_curto($p['validade']['pdv'])) : '' ?></span><?php endif; ?>
                    <?php if ($p['diverge']): ?><span class="pr-selo">Divergência: <?= $p['deveria'] < 0 ? 'vendeu mais do que entrou em nota' : 'PDV ' . qtd_fmt($p['estoque']) . ' · deveria ser ' . qtd_fmt($p['deveria']) ?></span><?php endif; ?>
                    <?php if ($p['divergente']): ?><span class="pr-selo ct-normal">Preço divergente</span><?php endif; ?>
                </span>
            <?php endif; ?>
            <span class="ct-pdvs">
                <?php foreach ($p['pdvs'] as $l): $tem = $l['estoque'] > 0; ?>
                    <span class="ct-pdv <?= !$tem ? 'ct-zero' : ($l['baixo'] ? 'ct-baixo' : 'ct-tem') ?>"><?= e(pdv_curto($l['nome'])) ?> <b><?= !$tem ? 'sem estoque' : ($l['baixo'] ? 'só ' : '') . qtd_fmt($l['estoque']) . ' un' ?></b><?= $l['reservado'] > 0 ? ' (' . qtd_fmt($l['reservado']) . ' reservado)' : '' ?></span>
                <?php endforeach; ?>
            </span>
        </a></li>
    <?php endforeach; ?>
</ul>
<div class="pr-mais" data-mais>
    <p aria-live="polite">Mostrando <?= $milhar(count($produtos)) ?> de <?= $milhar($achou) ?> <?= $achou === 1 ? 'produto' : 'produtos' ?></p>
    <?php if ($achou > count($produtos)): ?>
        <a class="botao botao-alt" href="<?= e($link(['n' => count($produtos) + PRODUTOS_POR_PAGINA])) ?>">Mostrar mais <?= min(PRODUTOS_POR_PAGINA, $achou - count($produtos)) ?></a>
    <?php endif; ?>
</div>
<?php endif; ?>
</div>
<?php endif; ?>
</div>
<script src="/assets/lista.js?v=2" defer></script>
