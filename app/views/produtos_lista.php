<?php
/**
 * Produtos comprados: o que esta acabando, o que esta parado e onde a margem
 * esta baixa. Tema claro, em assets/gestao.css.
 *
 * O endereco guarda tudo (busca, filtro, PDV, ordem e quantos estao a vista):
 * voltar do detalhe devolve a mesma lista na mesma posicao.
 *
 * @var array  $produtos  os que estao a vista, de produto_resumir()
 * @var string $busca @var string $filtro @var string $ordem
 * @var array  $pdvs @var int $pdv_id
 * @var array  $total     produtos e valor em estoque a custo, sem busca nem filtro
 * @var array  $contagem  filtro => quantos
 * @var int    $achou     quantos a busca e o filtro acharam
 */
$link = static fn (array $troca): string => '/produtos?' . http_build_query(array_filter($troca + [
    'q' => $busca, 'f' => $filtro, 'pdv' => $pdv_id, 'ordem' => $ordem === 'compra' ? '' : $ordem,
]));
$milhar = static fn (int $n): string => number_format($n, 0, ',', '.');
$filtros = ['' => ['Todos']] + produtos_filtros();
$ordens  = array_map(static fn (string $r): string => 'Ordenar: ' . $r, produtos_ordens());
$opcoes_pdv = ['0' => 'Todos os PDVs'];
foreach ($pdvs as $p) {
    $opcoes_pdv[(string) (int) $p['id']] = nome_exibir((string) $p['nome']);
}

/** A linha de estoque: o PDV que esta acabando, ou o total. */
$estoque = static function (array $p): string {
    if (!$p['vistas']) {
        return '<p class="pr-estoque pr-fora">Fora das lojas</p>';
    }
    $total = qtd_fmt($p['estoque']) . ' em estoque';
    if ($p['criticos']) {
        $partes = [];
        foreach ($p['criticos'] as $l) {
            $t = e(pdv_curto((string) $l['pdv'])) . ': só ' . qtd_fmt($l['estoque']) . ' un';
            // O preco so entra quando este PDV cobra diferente dos outros.
            $outros = [];
            $lojas = 0;
            foreach ($p['lojas'] as $o) {
                if ((int) $o['pdv_id'] !== (int) $l['pdv_id'] && (float) $o['preco_venda'] > 0 && moeda($o['preco_venda']) !== moeda($l['preco_venda'])) {
                    $lojas++;
                    $outros[moeda($o['preco_venda'])] = true;
                }
            }
            if ((float) $l['preco_venda'] > 0 && $outros) {
                $t .= ' · ' . moeda($l['preco_venda']) . ' (' . ($lojas > 1 ? 'outras lojas ' : 'outra loja ') . implode(' e ', array_keys($outros)) . ')';
            }
            $partes[] = $t;
        }
        return '<p class="pr-estoque pr-critico"><span>' . implode('<br>', $partes)
             . (count($p['vistas']) > 1 ? ' <small>' . $total . ' no total</small>' : '') . '</span></p>';
    }
    if ($p['estoque'] <= 0) {
        return '<p class="pr-estoque pr-critico">Sem estoque</p>';
    }
    $zerados = array_filter($p['vistas'], static fn (array $l): bool => (float) $l['estoque'] <= 0);
    $n = count($p['vistas']);
    return '<p class="pr-estoque"><span>' . $total . ($n > 1 ? ' · ' . $n . ' PDVs' : '')
         . ($zerados ? ' <small>sem estoque em ' . e(implode(' e ', array_map(static fn (array $l): string => pdv_curto((string) $l['pdv']), $zerados))) . '</small>' : '')
         . '</span></p>';
};
?>
<div class="pr" data-produtos>
<div class="gs-ola">
    <h1>Produtos</h1>
    <p><?= $milhar($total['produtos']) ?> produtos · <span title="<?= e(moeda($total['valor'])) ?>"><?= moeda_compacta((float) $total['valor']) ?></span> em estoque a custo<?= $pdv_id > 0 ? ' em ' . e(pdv_curto($opcoes_pdv[(string) $pdv_id])) : '' ?></p>
</div>

<form method="get" action="/produtos" class="pr-busca" role="search">
    <?php foreach (['f' => $filtro, 'pdv' => $pdv_id ?: '', 'ordem' => $ordem === 'compra' ? '' : $ordem] as $k => $v): if ($v !== ''): ?>
        <input type="hidden" name="<?= $k ?>" value="<?= e((string) $v) ?>">
    <?php endif; endforeach; ?>
    <label class="vf-busca"><?= icone('busca') ?><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Buscar nome ou código..."
        aria-label="Buscar nome ou código" enterkeyhint="search" autocomplete="off" autocorrect="off" spellcheck="false"></label>
    <a class="pr-bipar" href="/bipar"><?= icone('camera') ?>Bipar</a>
</form>

<nav class="vt-chips pr-chips" aria-label="Filtros">
    <?php foreach ($filtros as $chave => $f): $n = $contagem[$chave]; ?>
        <a href="<?= e($link(['f' => $chave])) ?>" class="<?= $chave === 'baixo' && $n > 0 ? 'pr-urgente' : '' ?>" <?= $filtro === $chave ? 'aria-current="true"' : '' ?>><?= $f[0] ?><?= $chave !== '' && $n > 0 ? ' · ' . $milhar($n) : '' ?></a>
    <?php endforeach; ?>
</nav>

<form method="get" action="/produtos" class="pr-escolhas">
    <?php foreach (['q' => $busca, 'f' => $filtro] as $k => $v): if ($v !== ''): ?>
        <input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>">
    <?php endif; endforeach; ?>
    <?php if (count($pdvs) > 1): ?><?= campo_escolha('pdv', 'pdv', $opcoes_pdv, (string) $pdv_id, 'Ponto de venda') ?><?php endif; ?>
    <?= campo_escolha('lista', 'ordem', $ordens, $ordem, 'Ordenar') ?>
</form>

<?php if (!$produtos): ?>
    <div class="cartao gs-vazio"><?= icone('busca') ?>
        <?php if ($busca !== '' || $filtro !== '' || $pdv_id > 0): ?>
            <b>Nenhum produto encontrado<?= $busca !== '' ? ' para “' . e($busca) . '”' : '' ?></b>
            <?php if ($filtro !== ''): ?><span>Filtro ativo: <?= e($filtros[$filtro][0]) ?>.</span><?php endif; ?>
            <a class="botao" href="/produtos">Limpar <?= $busca === '' ? 'filtro' : ($filtro !== '' || $pdv_id > 0 ? 'busca e filtro' : 'busca') ?></a>
        <?php else: ?>
            <b>Nenhum produto ainda</b><span>Eles aparecem aqui quando você escaneia a primeira nota.</span>
            <a class="botao" href="/escanear">Escanear nota</a>
        <?php endif; ?>
    </div>
<?php else: ?>
<ul class="pr-lista">
    <?php foreach ($produtos as $p): ?>
        <li><a class="pr-card" href="/produtos/<?= (int) $p['id'] ?>">
            <?= produto_miniatura($p['nome'], $p['imagem']) ?>
            <div class="pr-titulo">
                <span class="pr-nome"><?= e($p['nome']) ?></span>
                <?php if ($p['divergente'] || $p['baixo'] || $p['parado']): ?>
                    <span class="pr-selos"><?= $p['baixo'] ? '<span class="pr-selo pr-selo-grave">Estoque baixo</span>' : '' ?><?= $p['divergente'] ? '<span class="pr-selo">Preço divergente</span>' : '' ?><?= $p['parado'] ? '<span class="pr-selo">Sem giro</span>' : '' ?></span>
                <?php endif; ?>
                <span class="pr-compra">Comprado <?= (int) $p['compras'] ?>× · última compra <?= e(date(substr((string) $p['ultima_compra'], 0, 4) === date('Y') ? 'd/m' : 'd/m/Y', strtotime((string) $p['ultima_compra']))) ?></span>
            </div>
            <dl class="pr-valores">
                <div><dt>Custo</dt><dd><?= $p['custo'] === null ? '—' : moeda($p['custo']) ?></dd></div>
                <div><dt>Na loja</dt><dd><?= $p['preco'] === null ? '—' : moeda($p['preco']) ?></dd></div>
                <div><dt>Margem</dt><dd class="<?= $p['fator'] === null ? '' : ($p['margem'] ? 'pr-ruim' : 'pr-boa') ?>"><?= $p['fator'] === null ? '—' : fator_fmt($p['preco'], $p['custo']) . '×' ?></dd></div>
            </dl>
            <?= $estoque($p) ?>
        </a></li>
    <?php endforeach; ?>
</ul>
<div class="pr-mais" data-mais>
    <p aria-live="polite">Mostrando <?= $milhar(count($produtos)) ?> de <?= $milhar($achou) ?></p>
    <?php if ($achou > count($produtos)): ?>
        <a class="botao botao-alt" href="<?= e($link(['n' => count($produtos) + PRODUTOS_POR_PAGINA])) ?>">Mostrar mais <?= min(PRODUTOS_POR_PAGINA, $achou - count($produtos)) ?></a>
    <?php endif; ?>
</div>
<?php endif; ?>
</div>
<script src="/assets/produtos.js?v=1" defer></script>
