<?php
/**
 * /lojinha: o lado do dono (app/lojinha.php). Nunca escreve na pagina a chave
 * Pix nem a InfiniteTag inteiras; o telefone so aparece no toque.
 * @var string $aba @var string $link @var bool $pix_ok @var string $busca @var array $conta aba => quantos
 */
$botao = static function (string $acao, int $id, string $rotulo, string $classe = 'botao botao-alt', string $extra = '', string $alvo = '', string $confirma = '') use ($aba): string {
    return '<form method="post" action="/lojinha" class="lj-inline"' . ($alvo ? ' target="' . $alvo . '"' : '') . ($confirma !== '' ? ' data-confirma="' . e($confirma) . '"' : '') . '>' . csrf_campo()
         . '<input type="hidden" name="acao" value="' . e($acao) . '">'
         . '<input type="hidden" name="id" value="' . $id . '">'
         . '<input type="hidden" name="volta" value="' . e($aba) . '">' . $extra
         . '<button class="' . $classe . '" type="submit">' . e($rotulo) . '</button></form>';
};
$pl    = static fn (int $n, string $um, string $mais): string => number_format($n, 0, ',', '.') . ' ' . ($n === 1 ? $um : $mais);
$idade = static function (string $quando): string {
    $n = (int) (new DateTimeImmutable(substr($quando, 0, 10)))->diff(new DateTimeImmutable('today'))->days;
    return $n === 0 ? 'hoje' : ($n === 1 ? 'há 1 dia' : 'há ' . $n . ' dias');
};
$itens_txt = static fn (string $t): string => e(implode(', ', array_map(static fn (string $p): string => preg_match('/^(\d+)x (.+)$/su', $p, $m) ? $m[1] . ' × ' . lojinha_nome($m[2]) : $p, explode(', ', $t))));
$abas = ['/lojinha' => 'Pedidos', '/lojinha/clientes' => 'Clientes', '/lojinha/produtos' => 'Produtos', '/lojinha/pagamentos' => 'Pagamentos'];
$sub  = ['/lojinha' => $conta['/lojinha'] ? $conta['/lojinha'] . ' a conferir' : 'em dia', '/lojinha/clientes' => $pl($conta['/lojinha/clientes'], 'pessoa', 'pessoas'),
    '/lojinha/produtos' => $conta['/lojinha/produtos'] . ' à venda', '/lojinha/pagamentos' => $pix_ok ? 'ligado' : 'configurar'];
$caixa_busca = static fn (string $dica): string => '<label class="vf-busca">' . icone('busca') . '<input type="search" name="q" value="' . e($busca) . '" placeholder="' . e($dica) . '" aria-label="' . e($dica) . '" enterkeyhint="search" autocomplete="off" autocorrect="off" spellcheck="false">'
    . '<button type="button" class="ct-limpar" data-limpar aria-label="Limpar busca"' . ($busca === '' ? ' hidden' : '') . '>×</button></label>';
?>
<div class="pr gs ct lg">
<div class="ct-topo"><a class="voltar" href="/loja">← Loja</a></div>
<div class="gs-ola"><h1>Lojinha da empresa</h1><p>Catálogo e pagamento próprios · à parte dos mercadinhos</p></div>
<nav class="vd-abas lg-abas" aria-label="Lojinha">
    <?php foreach ($abas as $r_ => $n_): ?><a href="<?= $r_ ?>" <?= $r_ === $aba ? 'aria-current="page"' : '' ?>><?= $n_ ?><small><?= e($sub[$r_]) ?></small></a><?php endforeach; ?>
</nav>

<?php if (!$pix_ok && $aba !== '/lojinha/pagamentos'): ?>
    <a class="gs-alerta" href="/lojinha/pagamentos"><?= icone('dinheiro') ?><span><b>Pix ainda não configurado</b> Até lá, só dá para anotar na conta.</span><b aria-hidden="true">›</b></a>
<?php endif; ?>

<?php if ($aba === '/lojinha'): ?>
<?php
$receber = array_sum(array_column($contas, 'total'));
$antiga  = $contas ? min(array_column($contas, 'desde')) : null;
$pix_total = array_sum(array_column($confirmar, 'total'));
$recorte = $dias === 'tudo' ? 'desde o começo' : 'em ' . $dias . ' dias';
?>
    <section class="gs-venda" aria-label="Resumo">
        <p class="gs-rotulo">A receber</p>
        <p class="gs-valor"><?= moeda($receber) ?></p>
        <p class="ct-linhas"><?= $contas ? $pl(count($contas), 'pessoa', 'pessoas') . ' com conta aberta · a mais antiga ' . (($i_ = $idade($antiga)) === 'hoje' ? 'é de hoje' : $i_) : 'Ninguém com conta aberta' ?></p>
        <dl class="lg-resumo">
            <div><dt>Pix a confirmar</dt><dd><?= moeda($pix_total) ?></dd></div>
            <div><dt>Recebido <?= $recorte ?></dt><dd><?= moeda($recebido) ?></dd></div>
        </dl>
    </section>

    <section class="cartao lg-link">
        <h2>Link da lojinha</h2>
        <a class="lg-url" href="<?= e($link) ?>" target="_blank" rel="noopener"><?= e(preg_replace('#^https?://#', '', $link)) ?></a>
        <div class="lg-botoes">
            <button type="button" class="botao" data-copiar="<?= e($link) ?>">Copiar link</button>
            <a class="botao botao-alt" href="https://wa.me/?text=<?= rawurlencode('Lojinha da empresa: ' . $link) ?>" target="_blank" rel="noopener" data-compartilhar="<?= e($link) ?>">Compartilhar</a>
        </div>
        <?php if (strlen($link) <= 78): ?>
        <details><summary>QR para a geladeira</summary>
            <img src="/lojinha/qr" alt="QR code que abre a lojinha" width="220" height="220" loading="lazy">
            <a class="botao botao-alt" href="/lojinha/qr?baixar=1" download="qr-lojinha.png">Baixar para imprimir</a>
        </details>
        <?php endif; ?>
    </section>

    <?php foreach ($revisar as $a): ?>
        <section class="cartao lg-item lg-revisar">
            <div class="lg-linha"><b><?= e($a['nome'] ?? 'Cadastro removido') ?></b><b><?= moeda($a['centavos'] / 100) ?></b></div>
            <p><b>Conferir na InfinitePay.</b> <?= e($a['nota']) ?> Se for o caso, devolva a diferença pelo app deles.</p>
            <p class="gs-sub">Pago <?= data_fmt($a['pago_em'], true) ?></p>
            <div class="lj-acoes"><?= $botao('ip_visto', (int) $a['id'], 'Resolvido') ?></div>
        </section>
    <?php endforeach; ?>

    <?php if ($presenciais): ?>
    <div class="sp-secao"><h2>Cartão ou voucher a receber</h2><p class="gs-sub"><?= $pl(count($presenciais), 'pessoa', 'pessoas') ?> · <?= moeda(array_sum(array_column($presenciais, 'total'))) ?></p></div>
    <ul class="lg-lista">
        <?php foreach ($presenciais as $p): $ate = '<input type="hidden" name="ate" value="' . (int) $p['ate'] . '">'; $ids_ = explode(',', $p['ids']); ?>
        <li class="cartao lg-item">
            <div class="lg-linha"><b><?= e($p['nome']) ?></b><b><?= moeda($p['total']) ?></b></div>
            <?php foreach ($ids_ as $pid): ?><p><?= $itens_txt($resumo[(int) $pid] ?? 'sem itens gravados') ?></p><?php endforeach; ?>
            <p class="gs-sub">Pediu <?= $idade($p['avisou_em']) ?>, <?= data_fmt($p['avisou_em'], true) ?></p>
            <div class="lj-acoes">
                <?= $botao('presencial_recebi', (int) $p['id'], 'Recebi', 'botao', $ate, '', 'Confirmar que recebeu ' . moeda($p['total']) . ' de ' . $p['nome'] . '?') ?>
                <?= $botao('presencial_conta', (int) $p['id'], 'Não pagou', 'botao botao-alt', $ate, '', 'Passar ' . moeda($p['total']) . ' para a conta de ' . $p['nome'] . '?') ?>
            </div>
            <details class="lg-mais"><summary>Cancelar</summary><p class="gs-sub">Desfaz a compra e devolve os produtos ao estoque.</p>
                <?php foreach ($ids_ as $k_ => $pid): ?><?= $botao('cancelar', (int) $pid, count($ids_) > 1 ? 'Cancelar a compra ' . ($k_ + 1) : 'Cancelar a compra', 'link-perigo', '', '', 'Cancelar esta compra? O estoque volta.') ?><?php endforeach; ?></details>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <div class="sp-secao"><h2>Pix a confirmar</h2><?php if ($confirmar): ?><p class="gs-sub"><?= count($confirmar) ?> · <?= moeda($pix_total) ?>. Veja se caiu no extrato do banco.</p><?php endif; ?></div>
    <?php if (!$confirmar): ?><p class="lg-ok">✓ Nenhum Pix para conferir</p>
    <?php else: ?>
    <ul class="lg-lista">
        <?php foreach ($confirmar as $p): ?>
        <li class="cartao lg-item">
            <div class="lg-linha"><b><?= e($p['nome']) ?></b><b><?= moeda($p['total']) ?></b></div>
            <p><?= $itens_txt($resumo[(int) $p['id']] ?? 'pagamento da conta') ?></p>
            <p class="gs-sub"><?= $p['avisou_em'] ? 'Avisou que pagou ' . $idade($p['avisou_em']) . ', ' . data_fmt($p['avisou_em'], true) . '. ' : '' ?>Comprou em <?= data_fmt($p['criado_em'], true) ?></p>
            <div class="lj-acoes">
                <?= $botao('confirmar', (int) $p['id'], 'Caiu', 'botao', '', '', 'Confirmar o Pix de ' . moeda($p['total']) . ' de ' . $p['nome'] . '?') ?>
                <?= $botao('nao_caiu', (int) $p['id'], 'Não caiu', 'botao botao-alt', '', '', 'Voltar ' . moeda($p['total']) . ' para a conta de ' . $p['nome'] . '?') ?>
            </div>
            <details class="lg-mais"><summary>Cancelar</summary><p class="gs-sub">Desfaz a compra e devolve os produtos ao estoque.</p><?= $botao('cancelar', (int) $p['id'], 'Cancelar a compra', 'link-perigo', '', '', 'Cancelar esta compra? O estoque volta.') ?></details>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <div class="sp-secao" id="contas"><h2>Contas em aberto</h2><?php if ($contas): ?><p class="gs-sub"><?= $pl(count($contas), 'pessoa', 'pessoas') ?> · <?= moeda($receber) ?></p><?php endif; ?></div>
    <?php if (!$contas): ?><p class="lg-ok">✓ Ninguém devendo</p>
    <?php else: ?>
    <?php if (count($contas) > 1): ?><nav class="vt-chips pr-chips" aria-label="Ordenar as contas"><a href="/lojinha#contas" <?= $ordem === 'valor' ? 'aria-current="true"' : '' ?>>Maior valor</a><a href="/lojinha?contas=idade#contas" <?= $ordem === 'idade' ? 'aria-current="true"' : '' ?>>Mais antigas</a></nav><?php endif; ?>
    <ul class="lg-lista">
        <?php foreach ($contas as $c): ?>
        <li class="cartao lg-item">
            <div class="lg-linha"><b><?= e($c['nome']) ?></b><b><?= moeda($c['total']) ?></b></div>
            <details class="lg-compras"><summary><?= $pl((int) $c['n'], 'compra', 'compras') ?>, <?= $c['n'] > 1 ? 'a primeira ' : '' ?><?= $idade($c['desde']) ?></summary>
                <ul><?php foreach ($compras[(int) $c['id']] ?? [] as $p): ?>
                    <li><span><?= $itens_txt($resumo[(int) $p['id']] ?? 'sem itens gravados') ?><small><?= data_fmt($p['criado_em'], true) ?></small></span><b><?= moeda($p['total']) ?></b>
                        <?= $botao('cancelar', (int) $p['id'], 'Cancelar esta compra', 'link-perigo', '', '', 'Cancelar esta compra de ' . $c['nome'] . '? Ela sai da conta e o estoque volta.') ?></li>
                <?php endforeach; ?></ul></details>
            <div class="lj-acoes">
                <?= $botao('cobrar', (int) $c['id'], 'Cobrar no WhatsApp', 'botao', '', '_blank') ?>
                <?= $botao('recebi', (int) $c['id'], 'Recebi', 'botao botao-alt', '<input type="hidden" name="ate" value="' . (int) $c['ate'] . '">', '', 'Confirmar que recebeu ' . moeda($c['total']) . ' de ' . $c['nome'] . '? A conta toda fica paga.') ?>
            </div>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <div class="pr gs" data-lista id="historico">
        <div class="sp-secao"><h2>Pagos</h2></div>
        <nav class="vt-chips pr-chips" aria-label="Período dos pagos">
            <?php foreach (['7' => '7 dias', '30' => '30 dias', '90' => '90 dias', 'tudo' => 'Tudo'] as $k_ => $r_): ?><a href="/lojinha?<?= e(http_build_query(array_filter(['dias' => $k_ === 30 ? '' : (string) $k_, 'q' => $busca], 'strlen'))) ?>#historico" <?= $dias === (string) $k_ ? 'aria-current="true"' : '' ?>><?= $r_ ?></a><?php endforeach; ?>
        </nav>
        <form method="get" action="/lojinha" class="pr-busca" role="search" data-ao-vivo><input type="hidden" name="dias" value="<?= e($dias) ?>"><?= $caixa_busca('Pessoa ou produto') ?></form>
        <div class="pr" data-resultado>
        <?php if (!$pagos): ?>
            <div class="cartao gs-vazio"><?= icone($busca !== '' ? 'busca' : 'dinheiro') ?><b><?= $busca !== '' ? 'Nada com “' . e($busca) . '”' : 'Nenhum pagamento neste período' ?></b><?php if ($busca !== ''): ?><a class="botao" href="/lojinha?dias=<?= e($dias) ?>#historico">Limpar busca</a><?php endif; ?></div>
        <?php else: ?>
            <p class="gs-sub"><b><?= moeda($achou_total) ?></b> em <?= $pl($achou, 'compra', 'compras') ?><?= $busca !== '' ? ' com “' . e($busca) . '”' : '' ?>, <?= $recorte ?></p>
            <ul class="pr-lista lg-lista lg-pagos">
                <?php foreach ($pagos as $p): $dia_ = substr((string) $p['criado_em'], 0, 10) !== substr((string) $p['pago_em'], 0, 10); ?>
                <li class="cartao lg-item"><div class="lg-linha"><b><?= e($p['nome']) ?></b><b><?= moeda($p['total']) ?></b></div>
                    <p><?= $itens_txt($resumo[(int) $p['id']] ?? 'sem itens gravados') ?></p>
                    <p class="gs-sub"><?= ['pix' => 'Pix', 'presencial' => 'Cartão ou voucher', 'conta' => 'Conta acertada'][$p['forma']] ?? e($p['forma']) ?> · <?= $p['automatico'] ? 'a InfinitePay confirmou' : 'você confirmou' ?> em <?= data_fmt($p['pago_em'], true) ?><?= $dia_ ? '. Comprou em ' . data_fmt($p['criado_em']) : '' ?></p></li>
                <?php endforeach; ?>
            </ul>
            <div class="pr-mais" data-mais><p aria-live="polite">Mostrando <?= count($pagos) ?> de <?= $achou ?></p>
                <?php if ($achou > count($pagos)): ?><a class="botao botao-alt" href="/lojinha?<?= e(http_build_query(array_filter(['dias' => $dias, 'q' => $busca, 'n' => count($pagos) + 15]))) ?>">Mostrar mais <?= min(15, $achou - count($pagos)) ?></a><?php endif; ?></div>
        <?php endif; ?>
        </div>
    </div>
    <script src="/assets/lista.js?v=3" defer></script>

<?php elseif ($aba === '/lojinha/pagamentos'): ?>
    <?php $tipo = $cfg['pix_tipo'] ?? 'cpf'; $tag = $cfg['infinite_tag'] ?? ''; $tem_chave = ($cfg['infinite_chave'] ?? '') !== ''; $pix = $cfg['pix_chave'] ?? '';
    $tipos = ['cpf' => 'CPF ou CNPJ', 'celular' => 'Celular', 'email' => 'E-mail', 'aleatoria' => 'Chave aleatória']; ?>
    <section class="cartao lg-pag">
        <div class="mt-cabeca"><h2>InfinitePay</h2><span class="mg-selo <?= $tag !== '' ? 'mg-saudavel' : '' ?>"><?= $tag !== '' ? '✓ baixa automática ligada' : 'desligada' ?></span></div>
        <p><?= $tag !== '' ? 'Quem compra paga com Pix ou cartão na página da InfinitePay, e o pedido vira pago sozinho.' : 'Com ela, o Pix e o cartão são confirmados sozinhos, sem conferir no extrato.' ?></p>
        <form method="post" action="/lojinha">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="ip_salvar"><input type="hidden" name="volta" value="/lojinha/pagamentos">
            <?php if ($tag !== ''): ?><p class="lg-atual">InfiniteTag em uso: <b><?= e(lojinha_mascarar($tag)) ?></b></p><?php endif; ?>
            <label><?= $tag !== '' ? 'Trocar a InfiniteTag' : 'InfiniteTag' ?> <input name="infinite_tag" maxlength="61" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="<?= $tag !== '' ? 'vazio mantém a atual' : 'sualoja' ?>"></label>
            <button class="botao" type="submit">Salvar</button>
            <?php if ($tag !== ''): ?><button class="link-perigo" type="submit" name="desligar" value="1" data-confirma="Desligar a InfinitePay? O Pix volta a depender de você conferir no extrato, e o cartão pelo link deixa de funcionar.">Desligar a baixa automática</button><?php endif; ?>
            <p class="gs-sub">Antes, ligue “Habilitar checkout integrado” nas Configurações do Checkout da InfinitePay.</p>
        </form>
        <?php if ($tag !== ''): ?>
        <details><summary>Chave de API<?= $tem_chave ? ' · salva' : ' · não informada' ?></summary>
        <form method="post" action="/lojinha">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="ip_chave"><input type="hidden" name="volta" value="/lojinha/pagamentos">
            <label>Chave de API <input name="infinite_chave" type="password" maxlength="100" autocomplete="off" placeholder="<?= $tem_chave ? 'cole outra para trocar' : 'inchk_…' ?>"></label>
            <button class="botao" type="submit">Salvar chave</button>
            <?php if ($tem_chave): ?><button class="link-perigo" type="submit" name="apagar" value="1" data-confirma="Apagar a chave? O checkout volta a pedir o endereço de quem compra.">Apagar chave</button><?php endif; ?>
            <p class="gs-sub">É ela que tira o pedido de endereço do checkout. Crie nas Configurações do Checkout, na mesma conta da InfiniteTag.</p>
        </form></details>
        <details><summary>Testar com R$ 1,00</summary>
            <p class="gs-sub">É uma cobrança de verdade: pague com Pix e veja se a InfinitePay confirma. Dá para estornar no app deles.</p>
            <?= $botao('ip_testar', 0, 'Abrir a cobrança de R$ 1,00') ?></details>
        <?php endif; ?>
        <p class="gs-sub">Taxas, prazo para o dinheiro cair e estornos ficam no app da InfinitePay. Ela não informa esses valores para cá.</p>
    </section>

    <section class="cartao lg-pag">
        <div class="mt-cabeca"><h2>Pix comum</h2><span class="mg-selo <?= $pix !== '' ? 'mg-saudavel' : '' ?>"><?= $pix === '' ? 'não configurado' : ($tag !== '' ? 'reserva' : '✓ em uso') ?></span></div>
        <p><?= $tag !== '' ? 'Entra no lugar se a InfinitePay não responder.' : 'A pessoa copia o código e paga no banco dela.' ?> A confirmação é sua, olhando o extrato.</p>
        <?php if ($pix !== ''): ?><p class="lg-atual"><?= $tipos[$tipo] ?? 'Chave' ?>: <b><?= e(lojinha_mascarar($pix)) ?></b></p><?php endif; ?>
        <form method="post" action="/lojinha" id="lg-pix">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="pix_salvar"><input type="hidden" name="volta" value="/lojinha/pagamentos">
            <label>Tipo de chave <select name="pix_tipo"><?php foreach ($tipos as $v => $r): ?><option value="<?= $v ?>" <?= $tipo === $v ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></label>
            <label><?= $pix !== '' ? 'Trocar a chave' : 'Chave Pix' ?> <input name="pix_chave" <?= $pix === '' ? 'required' : '' ?> autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="<?= $pix !== '' ? 'vazio mantém a atual' : '' ?>"></label>
            <label>Recebedor, como está no banco <input name="pix_nome" required maxlength="60" value="<?= e($cfg['pix_nome'] ?? '') ?>" autocomplete="off"></label>
            <label>Cidade <input name="pix_cidade" required maxlength="40" value="<?= e($cfg['pix_cidade'] ?? '') ?>" autocomplete="off"></label>
            <p class="gs-sub">Vão sem acento no código: o nome corta em 25 letras e a cidade em 15.</p>
            <div class="lg-botoes"><button class="botao botao-alt" type="button" id="lg-testar">Testar antes</button><button class="botao" type="submit">Salvar</button></div>
            <div id="lg-teste" role="status" hidden><p></p><button type="button" class="botao botao-alt">Copiar código de teste</button></div>
        </form>
    </section>

<?php elseif ($aba === '/lojinha/clientes'): ?>
    <details class="cartao lg-novo" <?= $clientes || $busca !== '' ? '' : 'open' ?>><summary>Cadastrar e mandar o link</summary>
        <form method="post" action="/lojinha" target="_blank">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="novo_cliente"><input type="hidden" name="volta" value="/lojinha/clientes">
            <label>Nome <input name="nome" required maxlength="120" autocomplete="off"></label>
            <label>WhatsApp com DDD <input name="whatsapp" type="tel" required inputmode="tel" autocomplete="off"></label>
            <button class="botao" type="submit">Cadastrar e abrir o WhatsApp</button>
        </form></details>
    <div class="pr gs" data-lista>
    <?php if ($conta['/lojinha/clientes']): ?>
    <form method="get" action="/lojinha/clientes" class="pr-busca" role="search" data-ao-vivo><input type="hidden" name="ordem" value="<?= $ordem ?>"><?= $caixa_busca('Nome ou telefone') ?></form>
    <nav class="vt-chips pr-chips" aria-label="Ordenar"><?php foreach (['nome' => 'Nome', 'saldo' => 'Maior saldo', 'recente' => 'Compra mais recente'] as $k_ => $r_): ?><a href="/lojinha/clientes?<?= e(http_build_query(array_filter(['ordem' => $k_, 'q' => $busca]))) ?>" <?= $ordem === $k_ ? 'aria-current="true"' : '' ?>><?= $r_ ?></a><?php endforeach; ?></nav>
    <?php endif; ?>
    <div class="pr" data-resultado>
    <?php if (!$clientes): ?>
        <div class="cartao gs-vazio"><?= icone('pessoa') ?><b><?= $busca !== '' ? 'Ninguém com “' . e($busca) . '”' : 'Ninguém cadastrado ainda' ?></b><?php if ($busca !== ''): ?><a class="botao" href="/lojinha/clientes">Limpar busca</a><?php else: ?><span>As pessoas também se cadastram sozinhas pelo link da lojinha.</span><?php endif; ?></div>
    <?php else: ?>
    <ul class="lg-lista">
        <?php foreach ($clientes as $c): ?>
        <li class="cartao lg-item">
            <div class="lg-linha"><b><?= e($c['nome']) ?></b><?= $c['saldo'] > 0 ? '<b>' . moeda($c['saldo']) . ' <small>em aberto</small></b>' : '<span class="gs-sub">' . ($c['conferir'] > 0 ? moeda($c['conferir']) . ' a conferir' : 'sem dívida') . '</span>' ?></div>
            <p class="gs-sub"><?= $c['compras'] ? $pl((int) $c['compras'], 'compra', 'compras') . ' · última ' . $idade($c['ultima']) : 'Ainda não comprou' ?> · desde <?= data_fmt($c['criado_em']) ?></p>
            <p class="lg-fone"><span><?= e(lojinha_fone($c['whatsapp'])) ?></span><button type="button" class="vt-link" data-fone="<?= e(lojinha_fone($c['whatsapp'], false)) ?>" aria-label="Mostrar o telefone de <?= e($c['nome']) ?>">Mostrar</button></p>
            <div class="lj-acoes"><?= $botao('link', (int) $c['id'], 'Enviar link de acesso', 'botao botao-alt', '', '_blank') ?></div>
            <details class="lg-mais"><summary>Remover</summary>
                <?php if ($c['pedidos']): ?><p class="gs-sub">Tem compras no histórico, por isso não dá para remover.</p>
                <?php else: ?><p class="gs-sub">Apaga o cadastro e desliga o acesso nos aparelhos da pessoa.</p><?= $botao('remover_cliente', (int) $c['id'], 'Remover ' . $c['nome'], 'link-perigo', '', '', 'Remover o cadastro de ' . $c['nome'] . '?') ?><?php endif; ?></details>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    </div></div>
    <p class="gs-sub lg-aviso"><b>O app não confere identidade.</b> Quem souber o primeiro nome e o WhatsApp de um cliente consegue entrar e anotar na conta dele. É também assim que a pessoa entra de novo num celular novo. Não há limite de fiado nem vencimento.</p>
    <script src="/assets/lista.js?v=3" defer></script>

<?php else: ?>
    <?php
    $estado = static fn (array $i): string => (int) $i['estoque'] < 0 ? 'negativo' : (!$i['ativo'] ? ($i['estoque'] > 0 ? 'parado' : 'fora') : ($i['estoque'] > 0 ? 'venda' : 'esgotado'));
    $rotulos = ['venda' => ['à venda', 'mg-saudavel'], 'esgotado' => ['sem estoque', 'mg-alerta'], 'parado' => ['com estoque, fora de venda', 'mg-alerta'], 'fora' => ['fora de venda', ''], 'negativo' => ['recontar', 'mg-prejuizo']];
    $n_est = array_count_values(array_map($estado, $itens));
    $nomes = array_map(static fn (array $i): string => lojinha_nome($i['descricao']), array_column($itens, null, 'id'));
    ?>
    <?php if (!$itens): ?>
        <div class="cartao gs-vazio"><?= icone('produto') ?><b>Nenhum produto ainda</b><span>Escolha abaixo os que você leva para a empresa.</span></div>
    <?php else: ?>
    <?php if (!empty($n_est['parado'])): ?><button type="button" class="gs-alerta lg-parado" data-ir="parado"><?= icone('caixa') ?><span><b><?= $pl($n_est['parado'], 'produto com estoque está', 'produtos com estoque estão') ?> fora de venda</b> Ninguém vê na vitrine.</span><b aria-hidden="true">›</b></button><?php endif; ?>
    <label class="vf-busca lg-busca"><?= icone('busca') ?><input type="search" id="lg-q" placeholder="Nome ou código de barras" aria-label="Buscar nos produtos da lojinha" autocomplete="off" enterkeyhint="search"></label>
    <nav class="vt-chips pr-chips" aria-label="Situação" id="lg-filtros">
        <?php foreach (['' => ['Todos', count($itens)], 'venda' => ['À venda', $n_est['venda'] ?? 0], 'esgotado' => ['Sem estoque', $n_est['esgotado'] ?? 0], 'parado' => ['Fora de venda com estoque', $n_est['parado'] ?? 0], 'fora' => ['Fora de venda', $n_est['fora'] ?? 0], 'negativo' => ['Recontar', $n_est['negativo'] ?? 0], 'repetido' => ['Repetidos', count($repetidos)]] as $k_ => [$r_, $n_]): if ($n_ || $k_ === ''): ?><a href="#" role="button" data-situacao="<?= $k_ ?>" <?= $k_ === '' ? 'aria-current="true"' : '' ?>><?= $r_ ?> <?= $n_ ?></a><?php endif; endforeach; ?>
    </nav>
    <form method="post" action="/lojinha" enctype="multipart/form-data" id="lg-itens">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="itens_salvar"><input type="hidden" name="volta" value="/lojinha/produtos">
        <ul class="lg-produtos cartao">
        <?php foreach ($itens as $i): $iid = (int) $i['id']; $st = $estado($i); $gemeo = $repetidos[$iid] ?? null; ?>
            <li data-situacao="<?= $st ?>" <?= $gemeo ? 'data-repetido' : '' ?> data-busca="<?= e(normalizar_texto($i['descricao']) . ' ' . $i['eans']) ?>"><details>
                <summary><?= produto_miniatura($nomes[$iid], (string) $i['imagem']) ?>
                    <span class="lg-nome"><b><?= e($nomes[$iid]) ?></b><span class="mg-selo <?= $rotulos[$st][1] ?>"><?= $rotulos[$st][0] ?></span><?php if ($gemeo): ?><span class="mg-selo mg-alerta">repetido</span><?php endif; ?><span class="lg-mudou" hidden>alterado</span></span>
                    <span class="lg-num"><b><?= moeda($i['preco']) ?></b><small><?= (int) $i['estoque'] ?> em estoque</small></span></summary>
                <div class="lg-campos">
                    <label>Preço <input name="item[<?= $iid ?>][preco]" inputmode="decimal" value="<?= e(number_format((float) $i['preco'], 2, ',', '')) ?>"></label>
                    <label>Estoque agora <input name="item[<?= $iid ?>][estoque]" type="number" step="1" inputmode="numeric" autocomplete="off" value="<?= (int) $i['estoque'] ?>"></label>
                    <input type="hidden" name="item[<?= $iid ?>][era]" value="<?= (int) $i['estoque'] ?>">
                    <label class="caixa-marcar lg-larga"><input type="checkbox" name="item[<?= $iid ?>][ativo]" value="1" <?= $i['ativo'] ? 'checked' : '' ?>><span>À venda na vitrine</span></label>
                    <label class="lg-larga">Nome <input name="item[<?= $iid ?>][nome]" maxlength="255" autocomplete="off" value="<?= e($i['descricao']) ?>"></label>
                    <label class="lg-larga">Foto <input type="file" name="foto[<?= $iid ?>]" accept="image/jpeg,image/png,image/webp"></label>
                    <p class="gs-sub lg-larga">Código de barras: <?= $i['eans'] ? e(str_replace(',', ', ', $i['eans'])) : 'não encontrado no TouchPay' ?></p>
                    <?php if ($gemeo): ?><p class="lg-larga lg-gemeo">Parece o mesmo produto que <b><?= e($nomes[$gemeo]) ?></b>.
                        <button type="submit" form="lg-juntar" class="botao botao-alt" name="id" value="<?= $iid ?>" data-para="<?= $gemeo ?>" data-confirma="<?= e('Juntar “' . $nomes[$iid] . '” em “' . $nomes[$gemeo] . '”? O estoque soma, o histórico vai junto e fica o preço de “' . $nomes[$gemeo] . '”. Não dá para desfazer.') ?>">Juntar os dois</button></p><?php endif; ?>
                    <button type="submit" form="lg-excluir" class="link-perigo lg-larga" name="excluir[]" value="<?= $iid ?>" data-confirma="<?= e('Excluir “' . $nomes[$iid] . '” da lojinha? Some do cadastro e não dá para desfazer. As contas e o histórico continuam iguais. Para só esconder da vitrine, desmarque “À venda”.') ?>">Excluir da lojinha</button>
                </div></details></li>
        <?php endforeach; ?>
        </ul>
        <div class="cartao gs-vazio" id="lg-nada" hidden><?= icone('busca') ?><b>Nenhum produto aqui</b><button type="button" class="botao">Limpar</button></div>
        <div class="lg-salvar" id="lg-salvar" hidden><span role="status"></span><button class="botao" type="submit">Salvar</button></div>
        <noscript><button class="botao" type="submit">Salvar tudo</button></noscript>
    </form>
    <form method="post" action="/lojinha" id="lg-excluir"><?= csrf_campo() ?><input type="hidden" name="acao" value="itens_excluir"><input type="hidden" name="volta" value="/lojinha/produtos"></form>
    <form method="post" action="/lojinha" id="lg-juntar"><?= csrf_campo() ?><input type="hidden" name="acao" value="juntar"><input type="hidden" name="para" value=""><input type="hidden" name="volta" value="/lojinha/produtos"></form>
    <p class="gs-sub lg-aviso">A vitrine mostra o que está “à venda”. Sem estoque, o produto continua lá como “Sem estoque”, mas ninguém consegue levar. Vender baixa o estoque e cancelar devolve. Negativo quer dizer que saiu mais do que estava lançado.</p>
    <?php endif; ?>

    <section class="cartao lg-catalogo">
    <h2>Adicionar do catálogo do TouchPay</h2>
    <?php if (!$catalogo): ?>
        <p class="ajuda">Tudo do catálogo já está na lojinha.</p>
    <?php else: ?>
        <?php // O catalogo vai como dados, nao como 1.300 linhas na pagina: o
              // celular so desenha os ate 30 que batem com o filtro e os marcados. ?>
        <script type="application/json" id="lj-cat-dados"><?= json_encode(array_map(static fn (array $a): array => [
            (int) $a['id'], $a['descricao'], normalizar_texto($a['descricao']),
            $a['preco_venda'] !== null ? number_format((float) $a['preco_venda'], 2, ',', '') : '', (string) $a['imagem'], (string) $a['eans'],
        ], $catalogo), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
        <script type="application/json" id="lj-ja-dados"><?= json_encode(array_map(static fn (array $i): array => [$i['descricao'], (string) $i['eans']], $itens),
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
        <form method="post" action="/lojinha" id="lj-cat">
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="itens_adicionar">
            <input type="hidden" name="volta" value="/lojinha/produtos">
            <h3 id="lj-sel-titulo" hidden>Selecionados</h3>
            <ul class="lista" id="lj-sel"></ul>
            <?php $busca = ['id' => 'lj-filtro', 'dica' => 'Nome ou código']; require APP . '/views/_lojinha_bipe.php'; ?>
            <p class="ajuda" id="lj-dica">Bipe o produto, ou digite parte do nome ou do código e toque em +. São <?= number_format(count($catalogo), 0, ',', '.') ?> produtos. O preço vem do TouchPay; mude se quiser.</p>
            <ul class="lista" id="lj-res"></ul>
            <div class="lj-fim"><button class="botao" type="submit" id="lj-add" disabled>Marque os produtos</button></div>
        </form>
        <script>
        (function () {
            var dados = JSON.parse(document.getElementById('lj-cat-dados').textContent);
            var sel = document.getElementById('lj-sel'), res = document.getElementById('lj-res');
            var filtro = document.getElementById('lj-filtro'), dica = document.getElementById('lj-dica');
            var botao = document.getElementById('lj-add'), titulo = document.getElementById('lj-sel-titulo');
            var marcados = {}, ja = JSON.parse(document.getElementById('lj-ja-dados').textContent);

            function el(tag, cls, txt) { var e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; }
            function campo(nome, valor, ph, tipo) {
                var i = el('input'); i.name = nome; i.value = valor; i.placeholder = ph;
                if (tipo) { i.type = tipo; i.min = '0'; i.inputMode = 'numeric'; } else { i.inputMode = 'decimal'; }
                i.setAttribute('aria-label', ph); return i;
            }
            function linha(p, acao) {
                var li = el('li'), d = el('div', 'linha-cartao lj-item');
                if (p[4]) { var im = el('img'); im.src = p[4]; im.alt = ''; im.loading = 'lazy'; d.appendChild(im); }
                var n = el('span', 'lj-nome'); n.appendChild(el('span', 'forte', p[1]));
                if (acao === 'marcar' && p[3]) n.appendChild(el('span', 'ajuda', 'R$ ' + p[3]));
                d.appendChild(n);
                if (acao === 'tirar') {
                    var h = el('input'); h.type = 'hidden'; h.name = 'add[]'; h.value = p[0]; d.appendChild(h);
                    var c = el('span', 'lj-cat-campos');
                    c.appendChild(campo('cat[' + p[0] + '][preco]', p[3], 'preço'));
                    c.appendChild(campo('cat[' + p[0] + '][qtd]', '', 'qtd', 'number'));
                    d.appendChild(c);
                }
                var b = el('button', 'lj-btn-' + acao, acao === 'marcar' ? '+' : '×');
                b.type = 'button'; b.setAttribute('aria-label', (acao === 'marcar' ? 'Marcar ' : 'Desmarcar ') + p[1]);
                b.onclick = function () { acao === 'marcar' ? marcar(p) : tirar(p[0], li); };
                d.appendChild(b); li.appendChild(d); return li;
            }
            function contar() {
                var n = Object.keys(marcados).length;
                botao.disabled = !n; titulo.hidden = !n;
                botao.textContent = n ? 'Adicionar ' + n + (n === 1 ? ' produto' : ' produtos') : 'Marque os produtos';
            }
            function marcar(p) { if (marcados[p[0]]) return; marcados[p[0]] = 1; var li = linha(p, 'tirar'); sel.appendChild(li); contar(); buscar(); return li; }
            function tirar(id, li) { delete marcados[id]; li.remove(); contar(); buscar(); }
            function temCodigo(eans, cod) { return eans.split(',').some(function (c) { return c && ('00' + c).indexOf(cod) >= 0; }); }
            function buscar() {
                bipe.semDesfazer();
                // So numeros, 3 ou mais: vale tambem qualquer pedaco do codigo de barras.
                var cod = filtro.value.replace(/[\s.-]/g, '');
                cod = /^\d{3,}$/.test(cod) ? cod : '';
                var q = filtro.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase()
                    .replace(/[^A-Z0-9 ]+/g, ' ').replace(/\s+/g, ' ').trim();
                res.textContent = '';
                if (!q) { dica.hidden = false; return; }
                var partes = q.split(' '), achou = 0, total = 0, frag = document.createDocumentFragment();
                for (var i = 0; i < dados.length; i++) {
                    var p = dados[i];
                    if (marcados[p[0]] || !(partes.every(function (w) { return p[2].indexOf(w) >= 0; }) || (cod && temCodigo(p[5], cod)))) continue;
                    total++;
                    if (achou < 30) { frag.appendChild(linha(p, 'marcar')); achou++; }
                }
                res.appendChild(frag);
                dica.hidden = false;
                dica.textContent = total ? (total > 30 ? 'Mostrando 30 de ' + total + ': digite mais para afinar.' : total + (total === 1 ? ' produto.' : ' produtos.')) : 'Nada encontrado.';
                var tem = !total && cod.length > 7 && ja.filter(function (i) { return temCodigo(i[1], cod); })[0];
                if (tem) dica.textContent = tem[0] + ' já está na lojinha.';
            }
            // Bipar: o produto lido ja entra nos Selecionados, com o preco do TouchPay.
            var bipe = lojinhaBipe(function (codigo) {
                var k = bipe.chave(codigo);
                function igual(eans) { return k !== '' && eans.split(',').some(function (c) { return bipe.chave(c) === k; }); }
                var tem = ja.filter(function (i) { return igual(i[1]); })[0], achados = dados.filter(function (p) { return igual(p[5]); });
                if (tem) { bipe.dizer(tem[0] + ' já está na lojinha.', { erro: true }); return; }
                if (!achados.length) { bipe.dizer('O código ' + codigo + ' não está no TouchPay.', { erro: true }); return; }
                bipe.leu();
                if (achados.length > 1) {   // o mesmo codigo com nomes diferentes entre as lojas
                    filtro.value = codigo; buscar();
                    bipe.dizer('Esse código tem mais de um nome: escolha abaixo.');
                    return;
                }
                var p = achados[0];
                if (marcados[p[0]]) { bipe.dizer(p[1] + ' já está nos selecionados.'); return; }
                var li = marcar(p);
                bipe.dizer('✓ ' + p[1], { desfazer: function () { tirar(p[0], li); bipe.dizer('Tirei ' + p[1] + '.'); } });
            });
            var espera;
            filtro.addEventListener('input', function () { clearTimeout(espera); espera = setTimeout(buscar, 150); });
            // Enter no filtro nao envia o formulario.
            filtro.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') ev.preventDefault(); });
        })();
        </script>
    <?php endif; ?>
    </section>

    <details class="cartao lg-novo">
        <summary>Produto que não está no TouchPay</summary>
        <form method="post" action="/lojinha" enctype="multipart/form-data">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="item_novo"><input type="hidden" name="volta" value="/lojinha/produtos">
            <label>Nome <input name="descricao" required maxlength="255"></label>
            <label>Preço <input name="preco" inputmode="decimal" required placeholder="0,00"></label>
            <label>Foto (opcional) <input type="file" name="foto" accept="image/jpeg,image/png,image/webp"></label>
            <button class="botao" type="submit">Adicionar</button>
        </form>
    </details>
<?php endif; ?>
</div>
<script src="/assets/lojinha-gestao.js?v=1" defer></script>
