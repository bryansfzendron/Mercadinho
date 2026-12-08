<?php
/**
 * Promocoes: a lista de trabalho do que esta vencendo.
 *
 * Tres perguntas, na ordem em que se resolvem de pe no container: o que tem
 * de sair da prateleira AGORA (vencido), o que pede promocao, e o que ja
 * esta em promocao no TouchPay — criado por aqui ou direto no painel.
 *
 * @var string $busca     o que foi digitado na busca
 * @var array  $achados   itens do estoque que casaram com a busca
 * @var array $sugeridas
 * @var array $retirar
 * @var bool  $tp_ok      a lista do TouchPay respondeu
 * @var array $valendo    promocoes do TouchPay no ar ou agendadas
 * @var array $encerradas do TouchPay, ultimos 30 dias
 * @var array $locais     recusadas (painel no ar) ou o diario inteiro (fora)
 * @var array $pdvs       mercadinhos ligados, para o filtro
 * @var int   $pdv_id     o mercadinho escolhido; 0 = todos
 * @var array $contagem   por mercadinho: quantos pedem promocao e quantos venceram
 */
$hoje = date('Y-m-d');
?>
<?= titulo_loja() ?>
<?= abas_loja('/promocoes') ?>

<?php if (count($pdvs) > 1):
    // Cada opcao ja diz quanto trabalho tem ali: e para isso que o filtro
    // existe, saber qual mercadinho precisa de promocao.
    $opcoes = [0 => 'Todos os mercadinhos'];
    foreach ($pdvs as $p) {
        $opcoes[(int) $p['id']] = promocoes_rotulo_pdv((string) $p['nome'], $contagem[(int) $p['id']] ?? []);
    }
?>
    <div class="cartao filtros-cartao">
        <form method="get" action="/promocoes">
            <?php if ($busca !== ''): ?><input type="hidden" name="q" value="<?= e($busca) ?>"><?php endif; ?>
            <div class="vf-linha">
                <?= campo_escolha('pdv', 'pdv', $opcoes, (string) $pdv_id, 'Mercadinho') ?>
            </div>
        </form>
    </div>
<?php endif; ?>

<div class="cartao">
    <?= cartao_cabeca('busca', 'Fazer promoção de um produto', 'Pelo nome ou por um pedaço do código') ?>
    <form method="get" action="/promocoes">
        <input type="hidden" name="pdv" value="<?= (int) $pdv_id ?>">
        <?= filtro_busca('q', $busca, 'Nome ou código', 'Buscar') ?>
    </form>
    <?php if ($busca !== ''): ?>
        <?php if (!$achados): ?>
            <p class="vazio">Nenhum produto do estoque com “<?= e($busca) ?>”.</p>
        <?php else: ?>
            <ul class="lista">
                <?php foreach ($achados as $it):
                    $val = validade_estado($it['validade'] ?? null);
                    $cod = (string) ($it['ean'] ?: ($it['codigo'] ?? ''));
                ?>
                    <li><a href="<?= e(promocao_url((int) $it['pdv_id'], (int) $it['externo_produto_id']) ?? '/promocoes') ?>">
                        <div class="linha-topo">
                            <span class="forte"><?= e($it['descricao']) ?></span>
                            <span class="valor"><?= $it['preco_venda'] !== null ? moeda((float) $it['preco_venda']) : '—' ?></span>
                        </div>
                        <div class="linha-baixo">
                            <span>
                                <?php if ($val['texto'] !== ''): ?>
                                    <span class="selo selo-validade <?= e($val['classe']) ?>"><?= e($val['texto']) ?></span> ·
                                <?php endif; ?>
                                <?= qtd_fmt($it['estoque']) ?> em estoque · <?= e($it['pdv']) ?>
                            </span>
                            <span><?= e($cod) ?></span>
                        </div>
                    </a></li>
                <?php endforeach; ?>
            </ul>
            <?php if (count($achados) >= 40): ?>
                <p class="ajuda">Mostrando os 40 primeiros. Digite mais do nome ou do código para afinar.</p>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if ($retirar): ?>
    <button type="button" class="botao botao-alt" id="pv-alterna" data-total="<?= count($retirar) ?>">Ocultar vencidos (<?= count($retirar) ?>)</button>
    <div class="cartao cartao-alerta" id="pv-cartao">
        <?= cartao_cabeca('alerta', 'Vencidos na prateleira', count($retirar) . ' item(ns) · tire da gôndola e zere o estoque', '', true) ?>
        <ul class="lista">
            <?php foreach ($retirar as $a): $it = $a['item']; ?>
                <li><a href="<?= e(promocao_url((int) $it['pdv_id'], (int) $it['externo_produto_id']) ?? '/promocoes') ?>">
                    <div class="linha-topo">
                        <span class="forte"><?= e($it['descricao']) ?></span>
                        <span class="valor zerado"><?= qtd_fmt($it['estoque']) ?> un.</span>
                    </div>
                    <div class="linha-baixo">
                        <span><?= e($a['validade']['texto']) ?> · <?= e($it['pdv']) ?></span>
                    </div>
                </a></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php $mostrar = LISTA_A_VISTA; $recolhe = count($sugeridas) > $mostrar; ?>
<div class="cartao<?= $recolhe ? ' recolhivel' : '' ?>">
    <?= cartao_cabeca('etiqueta', 'Pedem promoção', count($sugeridas) . ' item(ns) que não saem a tempo no preço de hoje', '', true) ?>
    <?php if (!$sugeridas): ?>
        <p class="vazio">
            Nada pedindo promoção agora.<br>
            Só entram aqui os itens com validade cadastrada e até 60 dias pela frente
            que não vão sair a tempo no preço de hoje.
        </p>
    <?php else: ?>
        <ul class="lista">
            <?php foreach ($sugeridas as $n => $a):
                $it  = $a['item'];
                $s   = $a['sugestao'];
                $pct = $a['percentual'];
            ?>
                <li class="<?= $recolhe && $n >= $mostrar ? 'extra' : '' ?>"><a href="<?= e(promocao_url((int) $it['pdv_id'], (int) $it['externo_produto_id']) ?? '/promocoes') ?>">
                    <div class="linha-topo">
                        <span class="forte"><?= e($it['descricao']) ?></span>
                        <span class="valor">
                            <?php if ($pct !== null && $a['preco'] !== null): ?>
                                −<?= $pct ?>% · <?= moeda(promocao_preco_com($a['preco'], $pct)) ?>
                            <?php else: ?>
                                <?= number_format($s['taxa'], 2, ',', '.') ?>×
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="linha-baixo">
                        <span>
                            <span class="selo selo-validade <?= e($a['validade']['classe']) ?>"><?= e($a['validade']['texto']) ?></span>
                            · <?= qtd_fmt($it['estoque']) ?> em estoque · <?= e($it['pdv']) ?>
                        </span>
                        <?php if ($a['preco'] !== null): ?>
                            <span>hoje <?= moeda($a['preco']) ?></span>
                        <?php endif; ?>
                    </div>
                </a></li>
            <?php endforeach; ?>
        </ul>
        <?= $recolhe ? ver_mais_baixo('Ver todos (' . count($sugeridas) . ')') : '' ?>
    <?php endif; ?>
</div>

<?php
/** Uma promocao do TouchPay na lista. */
$linha_tp = static function (array $l, string $hoje, bool $extra = false): string {
    $st   = !$l['valido'] ? 'desligada' : promocao_status($l['inicio'], $l['fim'], $hoje);
    $selo = ['no ar' => 'selo-ok', 'agendada' => 'selo-pendente', 'encerrada' => 'selo-manual',
             'desligada' => 'selo-manual'][$st];
    $abre  = $l['url'] ? '<a href="' . e($l['url']) . '">' : '<div class="linha-cartao">';
    $fecha = $l['url'] ? '</a>' : '</div>';
    $apagada = in_array($st, ['encerrada', 'desligada'], true);
    return '<li' . ($extra ? ' class="extra"' : '') . '>' . $abre
        . '<div class="linha-topo"><span class="forte">' . e($l['produto'] ?: $l['descricao']) . '</span>'
        . '<span class="valor' . ($apagada ? ' negativo' : '') . '">' . e($l['desconto'])
        . ($l['preco_com'] !== null ? ' · ' . moeda($l['preco_com']) : '') . '</span></div>'
        . '<div class="linha-baixo"><span><span class="selo ' . $selo . '">' . e($st) . '</span> '
        . e(pg_data_br($l['inicio'])) . ' a ' . e(pg_data_br($l['fim'])) . ' · ' . e($l['pdv'])
        . ($l['do_app'] ? ' · pelo app' : '') . '</span>'
        . ($l['preco'] !== null ? '<span>de ' . moeda($l['preco']) . '</span>' : '') . '</div>'
        . $fecha . '</li>';
};
?>

<?php if ($tp_ok): ?>
    <?php $recolhe = count($valendo) > $mostrar; ?>
    <div class="cartao<?= $recolhe ? ' recolhivel' : '' ?>">
        <?= cartao_cabeca('repor', 'No TouchPay', count($valendo) . ' no ar ou agendada(s)') ?>
        <?php if (!$valendo): ?>
            <p class="vazio">Nenhuma promoção no ar ou agendada.</p>
        <?php else: ?>
            <ul class="lista">
                <?php foreach ($valendo as $n => $l) { echo $linha_tp($l, $hoje, $recolhe && $n >= $mostrar); } ?>
            </ul>
            <?= $recolhe ? ver_mais_baixo('Ver todas (' . count($valendo) . ')') : '' ?>
        <?php endif; ?>
        <?php if ($encerradas): ?>
            <?= mais_inicio('Ver encerradas nos últimos 30 dias (' . count($encerradas) . ')', 'Esconder encerradas') ?>
                <ul class="lista">
                    <?php foreach ($encerradas as $l) { echo $linha_tp($l, $hoje); } ?>
                </ul>
            <?= mais_fim() ?>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="aviso aviso-erro">O TouchPay não respondeu agora: abaixo, só o que foi criado pelo app.</div>
<?php endif; ?>

<?php if ($locais): ?>
    <div class="cartao">
        <?= cartao_cabeca('lista', $tp_ok ? 'Recusadas pelo TouchPay' : 'Criadas pelo app', count($locais) . ' promoção(ões)') ?>
        <ul class="lista">
            <?php foreach ($locais as $p):
                $st = $p['ok'] ? promocao_status($p['inicio'], $p['fim'], $hoje) : 'recusada';
                $selo = ['no ar' => 'selo-ok', 'agendada' => 'selo-pendente', 'encerrada' => 'selo-manual',
                         'recusada' => 'selo-erro'][$st];
            ?>
                <li><div class="linha-cartao">
                    <div class="linha-topo">
                        <span class="forte"><?= e($p['descricao'] ?: ('produto ' . $p['produto_externo_id'])) ?></span>
                        <span class="valor<?= $st === 'encerrada' || $st === 'recusada' ? ' negativo' : '' ?>">
                            −<?= (int) $p['percentual'] ?>% · <?= moeda($p['preco_promo']) ?>
                        </span>
                    </div>
                    <div class="linha-baixo">
                        <span>
                            <span class="selo <?= $selo ?>"><?= e($st) ?></span>
                            <?= e(pg_data_br($p['inicio'])) ?> a <?= e(pg_data_br($p['fim'])) ?>
                            · <?= e($p['pdv'] ?? '—') ?>
                        </span>
                        <span>de <?= moeda($p['preco_base']) ?></span>
                    </div>
                    <?php if (!$p['ok'] && $p['erro']): ?>
                        <p class="ajuda"><?= e($p['erro']) ?></p>
                    <?php endif; ?>
                </div></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
<script src="/assets/promocoes-vencidos.js?v=1" defer></script>
