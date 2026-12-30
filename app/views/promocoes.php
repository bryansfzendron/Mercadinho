<?php
/**
 * Promocoes: o que venceu e tem de sair, o que pede desconto e o que ja esta no
 * TouchPay. Um card por produto, uma linha por mercadinho: validade, preco e
 * desconto sao de cada ponto de venda. Filtro, ordem e lotes: assets/promocoes.js.
 *
 * @var array  $sugeridas @var array $retirar @var array $pausadas  analises, de promocoes_sugeridas()
 * @var int    $retirados  vencidos ja zerados hoje
 * @var array  $contagem   por mercadinho: sugeridas e retirar
 * @var array  $pdvs       id => nome
 * @var array  $nos_pdvs   produto externo => pdv_id => preco e estoque
 * @var bool   $tp_ok      a lista do TouchPay respondeu
 * @var array  $valendo @var array $encerradas  do TouchPay, com `vendeu`
 * @var array  $locais     recusadas (painel no ar) ou o diario inteiro (fora)
 * @var string $busca @var array $achados       "Criar promocao de um produto"
 * @var ?array $sync
 */
$hoje   = date('Y-m-d');
$amanha = date('Y-m-d', strtotime('+1 day'));
$pl     = static fn (int $n, string $um, string $mais): string => $n . ' ' . ($n === 1 ? $um : $mais);
$dm     = static fn (string $iso): string => substr(data_fmt($iso), 0, 5);
$ficha  = static fn (array $it): string => (string) promocao_url((int) $it['pdv_id'], (int) $it['externo_produto_id']);
$curtos = array_map('pdv_curto', $pdvs);

// Card com estoque em algum mercadinho primeiro; o que esta zerado em todos e conferencia, nao promocao.
$grupos  = promocoes_agrupar($sugeridas);
$tem     = static fn (array $g): bool => max(array_map(static fn ($a) => (float) $a['item']['estoque'], $g['linhas'])) > 0;
$fila    = array_filter($grupos, $tem);
$conferir = array_diff_key($grupos, $fila);
$no_ar   = [];
foreach ($valendo as $l) {
    $no_ar[$l['produto_externo']][] = $l;
}

$vencidos = promocoes_agrupar($retirar);
$parado   = 0.0;
$marcar   = []; // por mercadinho, sem as datas estranhas: e o que "Marcar" pega
$sem_custo = 0;
foreach ($retirar as $a) {
    $parado += (float) $a['custo']['custo'] * (float) $a['item']['estoque'];
    $sem_custo += (int) ($a['custo']['custo'] === null);
    if (!promocao_validade_estranha($a['item']['categoria'] ?? null)) {
        $marcar[$a['item']['pdv_id']] = ($marcar[$a['item']['pdv_id']] ?? 0) + 1;
    }
}

/** Um produto da fila, com uma linha por mercadinho. */
$card = static function (array $g) use ($nos_pdvs, $ficha, $dm): string {
    ob_start();
    $uid    = 'pm' . $g['linhas'][0]['item']['pdv_id'] . '-' . $g['linhas'][0]['item']['externo_produto_id'];
    $em     = $nos_pdvs[(int) $g['linhas'][0]['item']['externo_produto_id']] ?? [];
    $precos = array_unique(array_filter(array_column($em, 'preco')));
    $pode   = array_filter($g['linhas'], static fn ($a) => $a['percentual'] !== null); ?>
<li data-card data-busca="<?= e(normalizar_texto($g['nome']) . ' ' . $g['codigo']) ?>" data-nome="<?= e($g['nome']) ?>"><article class="pr-card pm-card" aria-labelledby="<?= $uid ?>">
    <?= produto_miniatura($g['nome'], $g['imagem']) ?>
    <div class="pr-titulo"><h3 class="pr-nome"><a id="<?= $uid ?>" href="<?= e($ficha($g['linhas'][0]['item'])) ?>"><?= e($g['nome']) ?></a></h3>
        <?php if (count($precos) > 1): ?><span class="pm-diverge">Preço diferente entre mercadinhos: <?= moeda(min($precos)) ?> a <?= moeda(max($precos)) ?></span><?php endif; ?></div>
    <ul class="pm-linhas">
    <?php foreach ($g['linhas'] as $a):
        $it = $a['item']; $c = $a['custo']['custo']; $pct = $a['percentual']; $estoque = (float) $it['estoque'];
        $por  = $pct !== null ? promocao_preco_com((float) $a['preco'], $pct) : null;
        $dias = (int) $a['validade']['dias'];
        $cheio = array_filter($em, static fn ($o, $id) => $id !== (int) $it['pdv_id'] && $o['estoque'] > 0, ARRAY_FILTER_USE_BOTH);
        $giro = $a['venda_dia'] === null ? 'Sem vendas registradas neste mercadinho'
            : ($a['venda_dia'] <= 0 ? 'Nenhuma venda em 30 dias' : 'Vendeu ' . qtd_fmt(round($a['venda_dia'] * 30)) . ' em 30 dias'
                . ($a['sugestao']['dias_para_vender'] ? ', acaba em ' . promocao_dias_texto($a['sugestao']['dias_para_vender']) : '')); ?>
        <li data-linha data-pdv="<?= (int) $it['pdv_id'] ?>" data-pdv-nome="<?= e(pdv_curto((string) $it['pdv'])) ?>" data-produto="<?= (int) $it['externo_produto_id'] ?>"
            data-dias="<?= $dias ?>" data-estoque="<?= $estoque ?>" data-fim="<?= e((string) $it['validade']) ?>"
            <?php if ($pct !== null): ?>data-pct="<?= $pct ?>" data-preco="<?= e((string) $a['preco']) ?>" data-por="<?= $por ?>" data-custo="<?= e((string) $c) ?>"<?php endif; ?>>
            <label class="pm-quem"><?php if ($pct !== null): ?><input type="checkbox" data-usar <?= $estoque > 0 ? 'checked' : '' ?>><?php endif; ?><b><?= e(pdv_curto((string) $it['pdv'])) ?></b></label>
            <span class="pr-selo <?= $dias <= 30 ? 'ct-vencendo' : 'ct-normal' ?>"><?= $dias === 0 ? 'vence hoje' : 'vence em ' . $dias . ($dias === 1 ? ' dia' : ' dias') ?> · <?= $dm((string) $it['validade']) ?></span>
            <?php if ($por !== null): ?>
                <p class="pm-preco"><span class="pm-desc">−<?= $pct ?>%</span> <strong><?= moeda($por) ?></strong> <s><?= moeda((float) $a['preco']) ?></s></p>
                <p class="gs-sub">Custo <?= moeda($c) ?> · margem de <?= moeda($por - $c) ?> (<?= round(($por - $c) * 100 / $c) ?>% sobre o custo)</p>
                <?php if ($por < $c): ?><p class="sp-alerta">Abaixo do custo: cada venda dá prejuízo.</p><?php endif; ?>
            <?php else: ?>
                <p class="gs-sub"><?php if ($a['preco'] === null): ?>Sem preço no planograma.<?php else: ?>Hoje <b><?= moeda($a['preco']) ?></b>. <?= $c === null ? 'Sem custo em nota, não dá para sugerir o desconto.' : 'O desconto calculado não chega a 1%.' ?><?php endif; ?></p>
            <?php endif; ?>
            <p class="gs-sub"><?= $giro ?><?= $estoque > 0 ? ' · ' . qtd_fmt($estoque) . ' em estoque' : '' ?></p>
            <?php if ($estoque <= 0): ?><p class="sp-alerta"><b>Conferir estoque:</b> o app está com zero aqui.<?= $cheio ? ' Tem em ' . e(implode(' e ', array_map(static fn ($o) => $o['pdv'] . ' (' . qtd_fmt($o['estoque']) . ')', $cheio))) . '.' : '' ?></p><?php endif; ?>
            <a class="vt-link pm-ajustar" href="<?= e($ficha($it)) ?>"><?= $por === null ? 'Definir o desconto' : 'Ajustar desconto e período' ?></a>
        </li>
    <?php endforeach; ?>
    </ul>
    <div class="pm-acoes">
        <?php if ($pode): ?><button type="button" class="botao" data-ativar>Ativar no TouchPay</button><?php endif; ?>
        <?php if ($pode): ?><label class="mg-marca"><input type="checkbox" data-marcar> Selecionar</label><?php endif; ?>
        <button type="button" class="vt-link" data-descartar>Descartar</button>
    </div>
</article></li>
<?php return (string) ob_get_clean();
};

/** Um produto que esta (ou esteve) em promocao, com os mercadinhos lado a lado. */
$card_tp = static function (array $linhas, bool $fim) use ($hoje, $amanha, $dm): string {
    $p = $linhas[0]; $nome = nome_exibir($p['produto'] ?: $p['descricao']);
    ob_start(); ?>
<li><article class="pr-card pm-card">
    <?= produto_miniatura($nome, $p['imagem']) ?>
    <div class="pr-titulo"><h3 class="pr-nome"><?= $p['url'] ? '<a href="' . e($p['url']) . '">' . e($nome) . '</a>' : e($nome) ?></h3></div>
    <ul class="pm-linhas">
    <?php foreach ($linhas as $l):
        $urgente = !$fim && $l['inicio'] <= $hoje && $l['fim'] <= $amanha;
        $selo = $fim ? ($l['fim'] < $hoje ? 'encerrada' : 'desligada antes do fim')
            : ($l['inicio'] > $hoje ? 'agendada' : ($l['fim'] === $hoje ? 'termina hoje' : ($l['fim'] === $amanha ? 'termina amanhã' : 'no ar'))); ?>
        <li>
            <span class="pm-quem"><b><?= $l['pdv_id'] === null ? 'Todos os mercadinhos' : e(pdv_curto((string) $l['pdv'])) ?></b></span>
            <span class="pr-selo <?= $urgente ? 'ct-vencendo' : ($selo === 'no ar' ? 'nt-ok' : 'ct-normal') ?>"><?= $selo ?></span>
            <p class="pm-preco"><span class="pm-desc"><?= e($l['desconto']) ?></span><?php if ($l['preco_com'] !== null): ?> <strong><?= moeda($l['preco_com']) ?></strong> <s><?= moeda($l['preco']) ?></s><?php endif; ?></p>
            <p class="gs-sub">De <?= $dm($l['inicio']) ?> a <?= $dm($l['fim']) ?><?= $l['do_app'] ? ' · criada pelo app' : '' ?></p>
            <?php if ($l['inicio'] <= $hoje): ?><p class="gs-sub"><?= $l['vendeu'] !== null && !($fim && $l['fim'] >= $hoje) ? '<b>Vendeu ' . qtd_fmt($l['vendeu']) . ' un</b> nesses dias' : '' ?><?= !$fim && $l['estoque'] !== null ? ' · ' . ($l['estoque'] > 0 ? qtd_fmt($l['estoque']) . ' em estoque' : 'estoque zerado no app') : '' ?></p><?php endif; ?>
        </li>
    <?php endforeach; ?>
    </ul>
</article></li>
<?php return (string) ob_get_clean();
};
?>
<div class="pr gs ct sp pm" data-promocoes data-hoje="<?= $hoje ?>" data-pausa="<?= PROMO_PAUSA_DIAS ?>" data-volta="<?= date('d/m', strtotime('+' . PROMO_PAUSA_DIAS . ' days')) ?>">
<div class="ct-topo"><a class="voltar" href="/loja">‹ Loja</a><?= puxar_linha($sync) ?></div>
<div class="gs-ola">
    <h1>Promoções</h1>
    <p>Vencidos, sugestões de desconto e o que está no ar</p>
</div>
<?= conta_aviso_loja() ?>
<nav class="vt-chips pr-chips" aria-label="Ir para">
    <a href="#sugestoes">Sugestões · <?= count($sugeridas) ?></a>
    <?php if ($tp_ok): ?><a href="#no-ar">No ar · <?= count($valendo) ?></a><?php endif; ?>
    <a href="#criar">Criar promoção</a>
</nav>

<section id="pv-cartao" class="pm-secao" aria-label="Vencidos na prateleira">
<?php if (!$retirar): ?>
    <p class="mg-bom"><b>Nenhum vencido na prateleira 🎉</b><?php if ($retirados): ?><span><?= $pl($retirados, 'retirado', 'retirados') ?> hoje.</span><?php endif; ?></p>
<?php else: ?>
    <div class="gs-alerta lo-vencidos pm-vencidos">
        <?= icone('alerta') ?>
        <span><strong><?= $pl(count($retirar), 'vencido', 'vencidos') ?> na prateleira</strong>
            <?php $t = []; foreach ($curtos as $id => $n) { if ($contagem[$id]['retirar'] ?? 0) { $t[] = $n . ' ' . $contagem[$id]['retirar']; } } echo e(implode(' · ', $t)); ?><br>
            O mais antigo venceu em <?= $dm(min(array_map(static fn ($a) => $a['item']['validade'], $retirar))) ?>.<?php if ($parado > 0): ?> <?= moeda($parado) ?> parados, a preço de custo<?= $sem_custo ? ' (' . $sem_custo . ' sem custo em nota)' : '' ?>.<?php endif; ?></span>
        <button type="button" class="botao" data-abrir-vencidos aria-expanded="false" aria-controls="pm-vencidos">Retirar</button>
    </div>
    <?php if ($retirados): $todos = $retirados + count($retirar); ?>
        <div class="mg-progresso" aria-hidden="true"><span style="width:<?= (int) round($retirados * 100 / $todos) ?>%"></span></div>
        <p class="gs-sub"><b><?= $retirados ?> de <?= $todos ?></b> retirados hoje</p>
    <?php endif; ?>
    <div id="pm-vencidos" class="pr" hidden>
        <p class="gs-sub">Tire da gôndola primeiro. Depois marque aqui: o app zera o estoque no TouchPay. Nada disto pode ser vendido, nem em promoção.</p>
        <div class="vt-chips pr-chips" role="group" aria-label="Marcar vencidos">
            <button type="button" data-marcar-pdv="0">Marcar todos · <?= array_sum($marcar) ?></button>
            <?php foreach ($curtos as $id => $n): if ($marcar[$id] ?? 0): ?><button type="button" data-marcar-pdv="<?= $id ?>">Marcar <?= e($n) ?> · <?= $marcar[$id] ?></button><?php endif; endforeach; ?>
        </div>
        <ul class="pr-lista">
        <?php foreach ($vencidos as $g): $estranha = promocao_validade_estranha($g['linhas'][0]['item']['categoria'] ?? null); ?>
            <li data-nome="<?= e($g['nome']) ?>"><article class="pr-card pm-card">
                <?= produto_miniatura($g['nome'], $g['imagem']) ?>
                <div class="pr-titulo"><h3 class="pr-nome"><?= e($g['nome']) ?></h3></div>
                <?php if ($estranha): ?><p class="sp-alerta pm-inteiro"><b>Provável erro de cadastro:</b> este produto não costuma vencer. Confira a data na embalagem.</p><?php endif; ?>
                <ul class="pm-linhas">
                <?php foreach ($g['linhas'] as $a): $it = $a['item']; $c = $a['custo']['custo']; $q = (float) $it['estoque']; $atraso = -(int) $a['validade']['dias']; ?>
                    <li data-vencido data-pdv="<?= (int) $it['pdv_id'] ?>" data-pdv-nome="<?= e(pdv_curto((string) $it['pdv'])) ?>" data-produto="<?= (int) $it['externo_produto_id'] ?>"
                        data-codigo="<?= e((string) $it['ean']) ?>" data-qtd="<?= $q ?>" data-valor="<?= $c === null ? '' : round($c * $q, 2) ?>" <?= $estranha ? 'data-estranha' : '' ?>>
                        <label class="pm-quem"><input type="checkbox" data-retirar><b><?= e(pdv_curto((string) $it['pdv'])) ?></b></label>
                        <span class="pr-selo ct-vencido">vencido há <?= $pl($atraso, 'dia', 'dias') ?></span>
                        <p class="gs-sub">Venceu em <?= data_fmt($it['validade']) ?> · <b><?= qtd_fmt($q) ?> un</b></p>
                        <p class="gs-sub"><?= $c === null ? 'Sem custo em nota' : 'Custo ' . moeda($c) . ' · <b>' . moeda($c * $q) . ' parados</b>' ?></p>
                        <?php if ($estranha): ?><a class="vt-link pm-ajustar" href="<?= e(promocao_link_repor((int) $it['pdv_id'], $a['codigo'], null, null)) ?>">Corrigir a validade no Repor</a><?php endif; ?>
                        <p class="sp-msg" data-msg role="status"></p>
                    </li>
                <?php endforeach; ?>
                </ul>
            </article></li>
        <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
</section>

<section id="sugestoes" class="pm-secao pr" data-fila>
    <h2>Pedem promoção</h2>
    <details class="mg-como pm-criterio"><summary>Entra quem não acaba antes de vencer, no ritmo de hoje</summary>
        <p>Entra na fila o item com validade nos próximos 60 dias, sem promoção no ar, quando as vendas dos últimos 30 dias mostram que o estoque não acaba até a data, ou acaba no aperto. Sem estoque ou sem venda registrada, vale só a data.</p>
        <p>O preço sugerido parte do custo da nota: 40% acima dele se faltam até 3 dias, 50% até 7, 60% até 15, 70% até 30 e 80% até 60. Produto parado desce mais 10 pontos, e o que quase sai a tempo sobe 10. O preço nunca fica abaixo do piso de prejuízo, e quem já está nessa faixa não entra.</p>
    </details>
<?php if (!$sugeridas): ?>
    <div class="cartao gs-vazio"><?= icone('etiqueta') ?><b>Nenhuma sugestão agora</b><span>O que tem validade nos próximos 60 dias sai a tempo no preço de hoje.</span></div>
<?php else: ?>
    <label class="vf-busca pm-busca"><?= icone('busca') ?><input type="search" data-filtrar placeholder="Filtrar as sugestões" aria-label="Filtrar as sugestões por nome ou código" autocomplete="off" autocorrect="off" spellcheck="false"></label>
    <div class="vt-chips pr-chips" role="group" aria-label="Mercadinho">
        <button type="button" data-pdv-filtro="0" aria-pressed="true">Todos · <?= count($sugeridas) ?></button>
        <?php foreach ($curtos as $id => $n): if ($contagem[$id]['sugeridas'] ?? 0): ?><button type="button" data-pdv-filtro="<?= $id ?>" aria-pressed="false"><?= e($n) ?> · <?= $contagem[$id]['sugeridas'] ?></button><?php endif; endforeach; ?>
    </div>
    <div class="sp-linha">
        <p class="gs-sub" data-posicao aria-live="polite"></p>
        <label class="pm-ordem">Ordenar <select data-ordem><option value="urgencia">vence primeiro</option><option value="estoque">maior estoque</option><option value="desconto">maior desconto</option></select></label>
    </div>
    <ul class="pr-lista" data-lista-fila><?= implode('', array_map($card, $fila)) ?></ul>
    <button type="button" class="botao botao-alt" data-mais-fila hidden>Mostrar mais</button>
    <div class="cartao gs-vazio" data-sem-resultado hidden><?= icone('busca') ?><b>Nenhuma sugestão com esse filtro</b><button type="button" class="botao" data-limpar-fila>Limpar filtros</button></div>
    <?php if ($conferir): ?>
    <details class="pm-conferir" data-conferir><summary><b>Conferir estoque · <span data-n-conferir><?= count($conferir) ?></span></b><span class="gs-sub">O app está com zero nestes. Confira a prateleira antes de dar desconto.</span></summary>
        <ul class="pr-lista"><?= implode('', array_map($card, $conferir)) ?></ul>
    </details>
    <?php endif; ?>
<?php endif; ?>
<?php if ($pausadas): ?>
    <details class="pm-conferir"><summary><b>Descartadas · <?= count($pausadas) ?></b><span class="gs-sub">Voltam sozinhas para a fila na data ao lado.</span></summary>
        <ul class="pm-simples"><?php foreach ($pausadas as $a): ?>
            <li data-pausada data-pdv="<?= (int) $a['item']['pdv_id'] ?>" data-produto="<?= (int) $a['item']['externo_produto_id'] ?>"><span><b><?= e(nome_exibir((string) $a['item']['descricao'])) ?></b><small><?= e(pdv_curto((string) $a['item']['pdv'])) ?> · volta em <?= $dm($a['ate']) ?></small></span><button type="button" class="vt-link" data-devolver>Voltar agora</button></li>
        <?php endforeach; ?></ul>
    </details>
<?php endif; ?>
</section>

<section id="no-ar" class="pm-secao pr">
    <h2>No ar</h2>
<?php if (!$tp_ok): ?>
    <p class="aviso aviso-erro">O TouchPay não respondeu agora. Abaixo, só o que foi criado pelo app.</p>
<?php elseif (!$no_ar): ?>
    <div class="cartao gs-vazio"><?= icone('etiqueta') ?><b>Nenhuma promoção no ar</b><span>As que você ativar aparecem aqui.</span></div>
<?php else: ?>
    <p class="gs-sub"><?= $pl(count($valendo), 'promoção', 'promoções') ?> no ar ou agendadas, as que terminam antes primeiro. Para encerrar ou prorrogar, use Descontos no painel do TouchPay.</p>
    <ul class="pr-lista"><?php foreach ($no_ar as $linhas) { echo $card_tp($linhas, false); } ?></ul>
<?php endif; ?>
<?php if ($encerradas): ?>
    <details class="pm-conferir"><summary><b>Encerradas em 30 dias · <?= count($encerradas) ?></b><span class="gs-sub">Quanto vendeu nos dias de cada uma.</span></summary>
        <ul class="pr-lista"><?php foreach ($encerradas as $l) { echo $card_tp([$l], true); } ?></ul>
    </details>
<?php endif; ?>
<?php if ($locais): ?>
    <details class="pm-conferir" <?= $tp_ok ? '' : 'open' ?>><summary><b><?= $tp_ok ? 'Recusadas pelo TouchPay em 7 dias' : 'Criadas pelo app' ?> · <?= count($locais) ?></b></summary>
        <ul class="pm-simples"><?php foreach ($locais as $p): ?>
            <li><span><b><?= e(nome_exibir((string) ($p['descricao'] ?: 'produto ' . $p['produto_externo_id']))) ?></b>
                <small><?= $p['ok'] ? e(promocao_status($p['inicio'], $p['fim'], $hoje)) : 'recusada' ?> · −<?= (int) $p['percentual'] ?>% · <?= moeda($p['preco_promo']) ?> · <?= e(pdv_curto((string) ($p['pdv'] ?? '—'))) ?> · <?= $dm($p['inicio']) ?> a <?= $dm($p['fim']) ?></small>
                <?php if (!$p['ok'] && $p['erro']): ?><small class="pr-ruim"><?= e($p['erro']) ?></small><?php endif; ?></span></li>
        <?php endforeach; ?></ul>
    </details>
<?php endif; ?>
</section>

<section id="criar" class="pm-secao pm-criar">
    <h2>Criar promoção de um produto</h2>
    <p class="gs-sub">Qualquer produto da loja, mesmo fora das sugestões.</p>
    <form method="get" action="/promocoes#criar">
        <label class="vf-busca pm-busca"><?= icone('etiqueta') ?><input type="search" name="criar" value="<?= e($busca) ?>" placeholder="Nome ou código do produto" aria-label="Produto para criar promoção" enterkeyhint="search" autocomplete="off" autocorrect="off" spellcheck="false"></label>
        <button class="botao">Procurar</button>
    </form>
    <?php if ($busca !== '' && !$achados): ?>
        <p class="gs-sub">Nenhum produto da loja com “<?= e($busca) ?>”. <a class="vt-link" href="/promocoes#criar">Limpar</a></p>
    <?php elseif ($busca !== ''): ?>
        <ul class="pm-simples"><?php foreach ($achados as $it): $n = nome_exibir((string) $it['descricao']); ?>
            <li><a href="<?= e($ficha($it) ?: '/promocoes') ?>"><?= produto_miniatura($n, $it['imagem']) ?><span><b><?= e($n) ?></b>
                <small><?= e(pdv_curto((string) $it['pdv'])) ?> · <?= $it['preco_venda'] !== null ? moeda($it['preco_venda']) : 'sem preço' ?> · <?= qtd_fmt($it['estoque']) ?> em estoque</small></span><?= icone('seta-dir') ?></a></li>
        <?php endforeach; ?></ul>
        <?php if (count($achados) >= 40): ?><p class="gs-sub">Só os 40 primeiros. Digite mais do nome para afinar.</p><?php endif; ?>
    <?php endif; ?>
</section>

<div class="mg-lote" data-lote hidden><span data-lote-n aria-live="polite"></span><button type="button" class="vt-link" data-lote-limpar>Limpar</button><button type="button" class="botao" data-lote-ir></button></div>
<dialog class="cf-dialogo mg-dialogo" id="pm-dialogo" aria-labelledby="pm-d-titulo"><h2 id="pm-d-titulo"></h2><div data-corpo aria-live="polite"></div>
    <button type="button" class="botao" data-sim></button><button type="button" class="botao botao-alt" data-nao>Voltar</button></dialog>
</div>
<script src="/assets/promocoes.js?v=1" defer></script>
