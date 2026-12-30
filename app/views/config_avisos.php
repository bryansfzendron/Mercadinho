<?php
/**
 * Configuracoes > Avisos: notificacoes de validade e de margem.
 *
 * @var bool   $ok        as tabelas dos avisos existem
 * @var array  $cfg       avisos_config()
 * @var array  $aparelhos inscritos nesta conta
 * @var string $publica   chave publica VAPID
 * @var ?array $validade @var ?array $margem o que entraria em cada aviso agora
 */
$n = count($aparelhos);
$itens = static fn (int $n): string => number_format($n, 0, ',', '.') . ($n === 1 ? ' item' : ' itens');
?>
<div class="pr cf" data-config>
<?= config_topo('Avisos', 'Notificações no celular') ?>

<?php if (!$ok): ?>
    <div class="aviso aviso-erro">Falta atualizar o banco do app para usar os avisos. Rode o <strong>setup.php</strong> e volte aqui.</div>
<?php else: ?>
<form method="post" class="cartao" data-revisar="Salvar avisos?">
    <?= csrf_campo() ?>
    <input type="hidden" name="acao" value="salvar">
    <label class="cf-chave"><span><b>Avisos</b><small>Um de cada tipo por dia, a partir das 8h.</small></span>
        <input type="checkbox" role="switch" name="ligado" value="1" <?= $cfg['ligado'] ? 'checked' : '' ?> data-campo="Avisos" data-sim="ligados" data-nao="desligados"></label>
    <div class="cf-tipo">
        <?php if ($cfg['por_tipo']): ?>
        <label class="cf-chave"><span><b>Validade</b><small>Produtos com estoque vencidos ou perto de vencer.</small></span>
            <input type="checkbox" role="switch" name="validade" value="1" <?= $cfg['validade'] ? 'checked' : '' ?> data-campo="Aviso de validade" data-sim="ligado" data-nao="desligado"></label>
        <?php else: ?><b>Validade</b><?php endif; ?>
        <label class="cf-rotulo">Avisar quando faltarem até <span class="cf-caixa"><input type="text" name="dias_validade" inputmode="numeric" maxlength="3" required value="<?= (int) $cfg['dias_validade'] ?>" data-campo="Antecedência" data-un="dias"><b>dias</b></span></label>
        <p class="cf-ajuda">Agora entrariam <?= $itens($validade['vencidos'] + $validade['vencendo']) ?><?= $validade['vencidos'] > 0 ? ', ' . $validade['vencidos'] . ' já ' . ($validade['vencidos'] === 1 ? 'vencido' : 'vencidos') : '' ?>.</p>
    </div>
    <div class="cf-tipo">
        <?php if ($cfg['por_tipo']): ?>
        <label class="cf-chave"><span><b>Margem baixa</b><small>Fator é o preço de venda dividido pelo custo.</small></span>
            <input type="checkbox" role="switch" name="margem" value="1" <?= $cfg['margem'] ? 'checked' : '' ?> data-campo="Aviso de margem" data-sim="ligado" data-nao="desligado"></label>
        <?php else: ?><b>Margem baixa</b><?php endif; ?>
        <label class="cf-rotulo">Avisar com fator abaixo de <span class="cf-caixa"><input type="text" name="fator_minimo" inputmode="numeric" required value="<?= e(number_format($cfg['fator_minimo'], 2, ',', '')) ?>" data-mascara data-campo="Fator mínimo" data-un="×"><b>×</b></span></label>
        <p class="cf-ajuda">Agora entrariam <?= $itens($margem['total']) ?>. Produto sem custo não entra.</p>
    </div>
    <button type="submit" class="botao">Salvar avisos</button>
</form>

<section class="cartao">
    <h2>Neste aparelho</h2>
    <p class="gs-sub" id="av-estado" role="status">Verificando...</p>
    <p class="cf-ajuda" id="av-iphone" hidden>No iPhone: toque em Compartilhar, depois em Adicionar à Tela de Início, e abra o app por lá. Precisa do iOS 16.4 ou mais novo.</p>
    <button type="button" class="botao" id="av-ativar" data-chave="<?= e($publica) ?>" hidden>Ativar notificações aqui</button>
    <button type="button" class="botao botao-alt" id="av-desativar" hidden>Desativar neste aparelho</button>
    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="testar">
        <button type="submit" class="botao botao-alt" id="av-testar" disabled>Enviar notificação de teste</button></form>
</section>

<section class="cartao">
    <h2>Aparelhos que recebem</h2>
    <?php if (!$n): ?><p class="gs-sub">Nenhum aparelho recebe avisos ainda. Ative neste, ou abra esta tela no celular que deve receber.</p>
    <?php else: ?><ul class="cf-linhas">
        <?php foreach ($aparelhos as $a): $tipo = push_aparelho((string) $a['endpoint']); ?>
            <li class="cf-mudanca" data-aparelho="<?= e($a['endpoint_hash']) ?>"><span><b><?= e($tipo) ?></b> <span class="pr-selo nt-ok" data-este hidden>este aparelho</span>
                <small><?= e((string) $a['nome']) ?> · desde <?= data_fmt($a['criado_em']) ?><?= $a['enviado_em'] ? ' · último envio ' . data_fmt($a['enviado_em'], true) : '' ?></small></span>
                <form method="post" data-perguntar="Remover este aparelho?" data-texto="<?= e($tipo) ?> deixa de receber os avisos. Para voltar, é preciso ativar nele de novo." data-ok="Remover">
                    <?= csrf_campo() ?><input type="hidden" name="acao" value="remover"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                    <button type="submit" class="link-perigo">Remover</button></form></li>
        <?php endforeach; ?>
    </ul><?php endif; ?>
</section>

<section class="cartao">
    <h2>Checar agora</h2>
    <p class="gs-sub"><?= !$cfg['ligado'] ? 'Ligue os avisos para poder checar.' : (!$n ? 'Precisa de pelo menos um aparelho recebendo.' : 'Faz a checagem automática diária na hora, sem esperar as 8h.') ?></p>
    <form method="post" data-perguntar="Checar e avisar agora?" data-texto="Manda notificações de verdade para <?= $n ?> <?= $n === 1 ? 'aparelho' : 'aparelhos' ?>." data-ok="Checar e avisar">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="rodar">
        <button type="submit" class="botao botao-alt" <?= $cfg['ligado'] && $n ? '' : 'disabled' ?>>Checar e avisar agora</button></form>
</section>
<script src="/assets/avisos.js?v=2" defer></script>
<?php endif; ?>
</div>
<script src="/assets/config.js?v=1" defer></script>
