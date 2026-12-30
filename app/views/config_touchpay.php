<?php
/**
 * Configuracoes > TouchPay: a conta TouchPay deste usuario.
 *
 * @var bool    $tabelas_ok
 * @var ?array  $conta           vinculo no banco (sem e-mail nem senha)
 * @var bool    $neste_aparelho  o cookie deste aparelho abre e e da mesma conta
 * @var ?string $email           mascarado, so quando $neste_aparelho
 * @var int     $outros          outros usuarios do app na mesma conta
 * @var ?string $autenticado_em  ultimo login aceito pelo TouchPay
 * @var ?string $ultimo          ultima sincronizacao que terminou bem
 * @var ?string $erro
 * @var string  $email_digitado
 */
?>
<div class="pr cf" data-config>
<?= config_topo('TouchPay', 'A conta de onde vêm preços, estoque e vendas') ?>

<?php if (!$tabelas_ok): ?>
    <div class="aviso aviso-erro">Falta atualizar o banco do app para conectar. Rode o <strong>setup.php</strong> e volte aqui.</div>
<?php endif; ?>
<?php if ($erro): ?><div class="aviso aviso-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<section class="cartao cf-situacao cf-<?= $neste_aparelho ? 'ok' : 'atencao' ?>">
    <h2><?= $neste_aparelho ? 'Conectado neste aparelho' : ($conta ? 'Falta a senha neste aparelho' : 'Não conectado') ?></h2>
    <?php if ($conta): ?>
        <dl class="gs-conta">
            <?php if ($email): ?><div><dt>Conta</dt><dd><?= e($email) ?></dd></div><?php endif; ?>
            <div><dt>Ligada ao seu usuário em</dt><dd><?= data_fmt($conta['conectado_em'], true) ?></dd></div>
            <?php if ($autenticado_em): ?><div><dt>Último login aceito</dt><dd><?= data_fmt($autenticado_em, true) ?></dd></div><?php endif; ?>
            <?php if ($ultimo): ?><div><dt>Última sincronização</dt><dd><?= data_fmt($ultimo, true) ?></dd></div><?php endif; ?>
            <?php if ($outros > 0): ?><div><dt>Também usam</dt><dd><?= $outros ?> <?= $outros > 1 ? 'pessoas' : 'pessoa' ?></dd></div><?php endif; ?>
        </dl>
    <?php else: ?><p>Sem a conta, a Loja aparece vazia para você.</p><?php endif; ?>
    <?php if ($neste_aparelho): ?>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="testar">
            <button type="submit" class="botao botao-alt">Testar conexão</button></form>
    <?php endif; ?>
</section>

<?php if (!$neste_aparelho): ?>
<form method="post" class="cartao" autocomplete="off">
    <h2><?= $conta ? 'Entrar neste aparelho' : 'Conectar sua conta' ?></h2>
    <p class="gs-sub">Use o e-mail e a senha do painel do TouchPay. O login é testado na hora; se for recusado, nada fica guardado.</p>
    <?= csrf_campo() ?>
    <input type="hidden" name="acao" value="conectar">
    <label class="cf-rotulo">E-mail do TouchPay
        <input type="email" name="tp_email" required autocomplete="off" autocapitalize="off" spellcheck="false" value="<?= e($email_digitado) ?>"></label>
    <label class="cf-rotulo">Senha do TouchPay
        <input type="password" name="tp_senha" required autocomplete="new-password"></label>
    <button type="submit" class="botao" data-exige-tudo <?= $tabelas_ok ? '' : 'disabled data-travado' ?>>Conectar</button>
</form>
<?php endif; ?>

<section class="cartao">
    <h2>Onde fica a senha</h2>
    <p class="gs-sub"><b>Só neste aparelho, criptografada.</b> O banco do app não guarda e-mail nem senha. Trocou de celular? Conecte de novo aqui.</p>
    <p class="gs-sub">O servidor usa a senha só na hora de entrar no TouchPay. <a href="/config/sync">Ver como a sincronização funciona</a></p>
</section>

<?php if ($conta): ?>
<section class="cartao">
    <h2>Desconectar</h2>
    <?php if ($neste_aparelho): ?>
    <form method="post" data-perguntar="Desconectar neste aparelho?" data-texto="A senha é apagada daqui. Seus outros aparelhos continuam conectados." data-ok="Desconectar">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="esquecer">
        <button type="submit" class="botao botao-alt">Desconectar neste aparelho</button></form>
    <?php endif; ?>
    <form method="post" data-perguntar="Desligar a conta TouchPay?" data-texto="A Loja fica vazia para o seu usuário em todos os aparelhos até você conectar de novo. Nada é apagado do histórico." data-ok="Desligar conta">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="desconectar">
        <button type="submit" class="link-perigo">Desligar a conta do meu usuário</button></form>
</section>
<?php endif; ?>
</div>
<script src="/assets/config.js?v=1" defer></script>
