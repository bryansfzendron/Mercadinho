<?php
/**
 * Sem planograma: o que foi comprado e ainda nao tem preco na gondola. Um card
 * por produto; decide-se uma vez e aplica nos mercadinhos marcados. Os numeros
 * dizem o que contam: produto, ou produto x mercadinho (ocorrencia).
 *
 * @var array  $fila @var array $ignorados @var array $por_ler @var int $lidos @var int $resolvidos  de sem_planograma_fila()
 * @var array  $itens     os que os filtros deixaram, em ordem
 * @var array  $contagem  filtro => quantos produtos com a busca de agora
 * @var array  $pdvs      id => nome @var string $busca @var string $filtro @var string $ordem @var ?array $sync
 */
$dec = static fn (?float $n): string => $n === null ? '' : number_format($n, 2, ',', '');
$atuais = ['q' => $busca, 'f' => $filtro, 'ordem' => $ordem === 'recentes' ? '' : $ordem];
$link = static fn (array $troca): string => '/sem-planograma?' . http_build_query(array_filter($troca + $atuais, static fn ($v): bool => $v !== ''));
$ocultos = static function (string $menos) use ($atuais): string {
    $html = '';
    foreach ($atuais as $k => $v) {
        $html .= $k === $menos || $v === '' ? '' : '<input type="hidden" name="' . $k . '" value="' . e($v) . '">';
    }
    return $html;
};
$por_pdv = array_count_values(array_merge([], ...array_map(static fn (array $p): array => array_keys($p['pdvs']), array_values($fila))));
$n_sem = count(array_filter($fila, static fn (array $p): bool => $p['ean'] === ''));
$pl = static fn (int $n, string $um, string $mais): string => $n . ' ' . ($n === 1 ? $um : $mais);
$chips = ['' => 'Todos'] + array_map('pdv_curto', $pdvs) + ['gtin' => 'Sem código', 'ignorados' => 'Fora da gôndola'];
$com = array_filter($itens, static fn (array $p): bool => $p['ean'] !== '');
$sem = array_filter($itens, static fn (array $p): bool => $p['ean'] === '');
?>
<div class="pr gs ct sp" data-lista>
<div class="ct-topo"><a class="voltar" href="/loja">← Loja</a><?= puxar_linha($sync) ?></div>
<div class="gs-ola">
    <h1>Sem planograma</h1>
    <p>Comprados em nota, ainda sem preço na gôndola</p>
</div>
<?= conta_aviso_loja() ?>

<?php if (!$pdvs): ?>
    <div class="cartao gs-vazio"><?= icone('caixa') ?><b>Nenhum ponto de venda com planograma</b><span>Arraste a tela para baixo para buscar do TouchPay.</span></div>
<?php else: ?>
<?php if ($por_ler): ?>
    <p class="aviso aviso-info">O planograma de <strong><?= e(implode(', ', $por_ler)) ?></strong> ainda não foi lido do TouchPay. Arraste a tela para baixo para sincronizar.</p>
<?php endif; ?>
<?php if ($fila): $feito = $resolvidos + count($fila); ?>
<section class="gs-venda" aria-label="Resumo">
    <p class="gs-rotulo">Produtos para decidir</p>
    <p class="gs-valor"><?= count($fila) ?></p>
    <p class="ct-linhas">Faltam em <?= $pl(array_sum($por_pdv), 'lugar', 'lugares') ?>: <?php $t = []; foreach ($pdvs as $id => $n) { $t[] = pdv_curto((string) $n) . ' ' . ($por_pdv[$id] ?? 0); } echo e(implode(' · ', $t)); ?></p>
    <?php if ($n_sem): ?><p class="ct-linhas"><?= $n_sem ?> sem código de barras</p><?php endif; ?>
    <?php if ($resolvidos): ?>
        <div class="sp-barra" aria-hidden="true"><span style="width:<?= (int) round($resolvidos * 100 / $feito) ?>%"></span></div>
        <p class="ct-linhas"><?= $pl($resolvidos, 'produto resolvido', 'produtos resolvidos') ?> em 30 dias (entrou no planograma ou saiu da fila)</p>
    <?php endif; ?>
</section>
<?php endif; ?>

<form method="get" action="/sem-planograma" class="pr-busca" role="search" data-ao-vivo>
    <?= $ocultos('q') ?>
    <label class="vf-busca"><?= icone('busca') ?><input type="search" name="q" value="<?= e($busca) ?>" placeholder="Buscar nome ou código..."
        aria-label="Buscar nome ou código" enterkeyhint="search" autocomplete="off" autocorrect="off" spellcheck="false">
        <button type="button" class="ct-limpar" data-limpar aria-label="Limpar busca" <?= $busca === '' ? 'hidden' : '' ?>>×</button></label>
</form>

<div class="pr" data-resultado>
<nav class="vt-chips pr-chips" aria-label="Mostrar">
    <?php foreach ($chips as $chave => $rotulo): if (in_array($chave, ['gtin', 'ignorados'], true) && !$contagem[$chave] && $filtro !== $chave) { continue; } ?>
        <a href="<?= e($link(['f' => (string) $chave])) ?>" class="<?= $chave === 'gtin' ? 'nt-atencao' : '' ?>" <?= $filtro === (string) $chave ? 'aria-current="true"' : '' ?>><?= e($rotulo) ?> · <?= $contagem[$chave] ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($itens): ?>
<div class="sp-linha">
    <p class="gs-sub" aria-live="polite"><?= $pl(count($itens), 'produto', 'produtos') ?><?= isset($pdvs[$filtro]) ? ' fora do planograma em ' . e(pdv_curto((string) $pdvs[$filtro])) : ($filtro === 'ignorados' ? ' que você tirou da fila' : '') ?></p>
    <form method="get" action="/sem-planograma" class="pr-escolhas">
        <?= $ocultos('ordem') ?>
        <?= campo_escolha('lista', 'ordem', sem_planograma_ordens(), $ordem, 'Ordenar') ?>
    </form>
</div>
<?php endif; ?>

<?php foreach ([[$com, false], [$sem, true]] as [$grupo, $sem_codigo]): if (!$grupo) { continue; } ?>
<?php if ($sem_codigo): ?>
<div class="sp-secao" id="sem-codigo">
    <h2>Sem código de barras · <?= count($grupo) ?></h2>
    <p class="gs-sub">Sem o código, o TouchPay não reconhece o produto e ele não pode entrar na gôndola.</p>
</div>
<?php endif; ?>
<ul class="pr-lista">
    <?php foreach ($grupo as $p):
        $uid = 'sp' . $p['id'];
        // Cai no item da nota mais recente, com o editor aberto.
        $na_nota = '/notas/' . $p['nota_id'] . '?de=sem-planograma&amp;abrir=1#item-' . $p['item_id'];
        $ctx = array_filter([$p['vezes'] . '× em nota', 'última em ' . data_fmt($p['ultima']) . ', ' . $p['qtd'] . ' un',
            $p['fornecedor'] !== '' ? nome_exibir($p['fornecedor']) : '', $p['categoria'] !== '' ? nome_exibir($p['categoria']) : '']);
        $fator = $p['custo'] > 0 && $p['preco'] !== null ? $p['preco'] / $p['custo'] : null; ?>
        <li><article class="pr-card sp-card" aria-labelledby="<?= $uid ?>n" data-produto="<?= $p['id'] ?>" data-codigo="<?= e($p['ean']) ?>"
            data-custo="<?= number_format($p['custo'], 4, '.', '') ?>" data-qtd="<?= $p['qtd'] ?>" data-dias="<?= $p['dias'] ?>" data-alto="<?= SEM_PLANOGRAMA_PRECO_ALTO ?>">
            <?= produto_miniatura($p['nome'], $p['imagem']) ?>
            <div class="pr-titulo">
                <h3 class="pr-nome" id="<?= $uid ?>n"><a href="<?= $na_nota ?>"><?= e($p['nome']) ?></a></h3>
                <span class="pr-compra"><?= $p['ean'] !== '' ? e($p['ean']) : 'sem código de barras' ?></span>
            </div>
            <p class="sp-custo"><small>CUSTO</small> <b><?= $p['custo'] > 0 ? moeda($p['custo']) : '—' ?></b></p>
            <div class="sp-corpo">
                <p class="gs-sub"><?= e(implode(' · ', $ctx)) ?></p>
                <?php if (normalizar_texto($p['nome']) !== normalizar_texto($p['original'])): ?><p class="gs-sub">Na nota: <?= e($p['original']) ?></p><?php endif; ?>
                <?php if ($p['vende_em']): ?><p class="gs-sub">Já vende em <?= e(implode(' · ', array_map(static fn (array $o): string => $o['pdv'] . ' (' . qtd_fmt($o['estoque']) . ' un)', $p['vende_em']))) ?></p><?php endif; ?>
                <?php if ($p['parecido']): ?><p class="sp-alerta">Pode ser o mesmo que “<?= e($p['parecido']['nome']) ?>” (<?= e($p['parecido']['ean']) ?>), que a loja já vende. Se for, <a href="<?= $na_nota ?>">corrija o código na nota</a>.</p><?php endif; ?>

                <?php if ($filtro === 'ignorados'): ?>
                    <button type="button" class="botao botao-alt" data-voltar-fila>Voltar para a fila</button>
                <?php elseif ($sem_codigo): ?>
                    <p class="gs-sub">Falta em <?= e(implode(', ', $p['pdvs'])) ?>.</p>
                    <label class="sp-rotulo" for="<?= $uid ?>c">Código de barras</label>
                    <div class="sp-codigo">
                        <input id="<?= $uid ?>c" inputmode="numeric" placeholder="digite ou bipe" autocomplete="off" data-ean>
                        <button type="button" class="botao botao-alt" data-bipar aria-label="Bipar o código"><?= icone('camera') ?></button>
                        <button type="button" class="botao" data-cadastrar>Cadastrar</button>
                    </div>
                    <p class="sp-msg" data-msg role="status"></p>
                    <div class="sp-saidas">
                        <a class="vt-link" href="<?= $na_nota ?>">Já existe: corrigir na nota</a>
                        <button type="button" class="vt-link" data-ignorar>Não é de gôndola</button>
                    </div>
                <?php else: ?>
                    <p class="sp-cadastro" data-cadastro role="status"></p>
                    <fieldset class="sp-pdvs"><legend class="sp-rotulo">Incluir em</legend>
                        <?php foreach ($p['pdvs'] as $id => $nome): ?><label><input type="checkbox" value="<?= $id ?>" data-nome="<?= e($nome) ?>" checked><span><?= e($nome) ?></span></label><?php endforeach; ?>
                    </fieldset>
                    <div class="sp-campos">
                        <label>Fator (×)<input inputmode="decimal" data-fator value="<?= $dec($fator) ?>" autocomplete="off" <?= $p['custo'] > 0 ? '' : 'disabled' ?>></label>
                        <label>Preço (R$)<input inputmode="decimal" data-preco value="<?= $dec($p['preco']) ?>" autocomplete="off"></label>
                        <label>Estoque inicial<input inputmode="numeric" data-estoque value="<?= $p['qtd'] ?>" autocomplete="off"></label>
                    </div>
                    <p class="gs-sub"><b><?= $p['ref_pdv'] !== null ? 'Preço sugerido: igual ao ' . e($p['ref_pdv']) . ' (' . moeda($p['preco']) . ')' : ($p['preco'] !== null ? 'Preço sugerido: 2× o custo' : 'Sem custo na nota: digite o preço') ?></b><span data-margem></span></p>
                    <p class="gs-sub"><b>Estoque sugerido: <?= $p['qtd'] ?>, o da última nota.</b> É o que cada mercadinho marcado passa a ter; não soma. Zero não mexe no estoque.</p>
                    <?php if ($p['dias'] > 30): ?><p class="sp-alerta">A nota é de <?= $p['dias'] ?> dias atrás: confira na gôndola quanto ainda existe.</p><?php endif; ?>
                    <p class="sp-alerta" data-alerta hidden></p>
                    <button type="button" class="botao" data-incluir <?= $p['preco'] === null ? 'disabled' : '' ?>>Incluir no planograma</button>
                    <p class="sp-msg" data-msg role="status"></p>
                    <div class="sp-saidas"><a class="vt-link" href="<?= $na_nota ?>">Conferir na nota</a><button type="button" class="vt-link" data-ignorar>Não é de gôndola</button></div>
                <?php endif; ?>
            </div>
        </article></li>
    <?php endforeach; ?>
</ul>
<?php endforeach; ?>

<?php if (!$itens): ?>
    <?php if ($busca !== ''): ?>
        <div class="cartao gs-vazio"><?= icone('busca') ?><b>Nenhum produto encontrado para “<?= e($busca) ?>”</b>
            <?php if ($fila): ?><span>Ainda há <?= $pl(count($fila), 'produto', 'produtos') ?> na fila.</span><?php endif; ?>
            <a class="botao" href="<?= e($link(['q' => '', 'f' => ''])) ?>">Limpar busca</a></div>
    <?php elseif ($fila || $filtro === 'ignorados'): ?>
        <div class="cartao gs-vazio"><?= icone('caixa') ?><b>Nada neste filtro</b><a class="botao" href="/sem-planograma">Ver todos</a></div>
    <?php elseif ($lidos && !$por_ler): ?>
        <div class="cartao gs-vazio"><?= icone('caixa') ?><b>Tudo no planograma 🎉</b><span><?= e(ucfirst(sync_ultimo_texto(sync_ultimo()) ?? 'ainda não sincronizado')) ?>.</span></div>
    <?php endif; ?>
<?php endif; ?>
</div>
<?php endif; ?>
<dialog class="cf-dialogo" id="sp-dialogo" aria-labelledby="sp-d-titulo"><h2 id="sp-d-titulo"></h2><div data-corpo></div>
    <button type="button" class="botao" data-sim></button><button type="button" class="botao botao-alt" data-nao>Voltar</button></dialog>
</div>
<script src="/assets/scanner.js?v=4" defer></script>
<script src="/assets/camera.js?v=1" defer></script>
<script src="/assets/lista.js?v=3" defer></script>
<script src="/assets/sem-planograma.js?v=3" defer></script>
