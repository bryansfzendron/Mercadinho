<?php
/**
 * /lojinha — o lado do dono (app/lojinha.php).
 * @var string $aba @var string $link @var bool $pix_ok
 */
$botao = static function (string $acao, int $id, string $rotulo, string $classe = 'botao botao-alt', string $extra = '', string $alvo = '') use ($aba): string {
    return '<form method="post" action="/lojinha" class="lj-inline"' . ($alvo ? ' target="' . $alvo . '"' : '') . '>' . csrf_campo()
         . '<input type="hidden" name="acao" value="' . e($acao) . '">'
         . '<input type="hidden" name="id" value="' . $id . '">'
         . '<input type="hidden" name="volta" value="' . e($aba) . '">' . $extra
         . '<button class="' . $classe . '" type="submit">' . e($rotulo) . '</button></form>';
};
?>
<?= titulo_loja() ?>
<?= abas_loja('/lojinha') ?>
<?= abas(['/lojinha' => 'Pedidos', '/lojinha/clientes' => 'Clientes', '/lojinha/produtos' => 'Produtos', '/lojinha/pix' => 'Pix'], $aba) ?>

<?php if (!$pix_ok && $aba !== '/lojinha/pix'): ?>
    <div class="aviso aviso-info">Pix ainda não configurado: até lá, só dá para anotar na conta.
        <a href="/lojinha/pix">Configurar</a></div>
<?php endif; ?>

<?php if ($aba === '/lojinha'): ?>
    <div class="cartao">
        <p class="ajuda">Link da lojinha (para o QR da geladeira)</p>
        <p><a href="<?= e($link) ?>"><?= e($link) ?></a></p>
        <?php if ($pendentes): ?>
            <p><a href="/lojinha/clientes"><?= $pendentes ?> cadastro(s) esperando aprovação</a></p>
        <?php endif; ?>
    </div>

    <h2>Pix a confirmar</h2>
    <?php if (!$confirmar): ?>
        <p class="ajuda">Nada para conferir no extrato.</p>
    <?php else: ?>
        <ul class="lista">
        <?php foreach ($confirmar as $p): ?>
            <li><div class="linha-cartao">
                <div class="linha-topo"><span class="forte"><?= e($p['nome']) ?></span><span class="valor"><?= moeda($p['total']) ?></span></div>
                <div class="linha-baixo"><span><?= e($resumo[(int) $p['id']] ?? ($p['forma'] === 'conta' ? 'pagamento da conta' : '')) ?></span>
                    <span><?= data_fmt($p['criado_em'], true) ?></span></div>
                <div class="lj-acoes">
                    <?= $botao('confirmar', (int) $p['id'], 'Caiu', 'botao') ?>
                    <?= $botao('nao_caiu', (int) $p['id'], 'Não caiu: vai para a conta') ?>
                    <?= $botao('cancelar', (int) $p['id'], 'Cancelar', 'link-perigo') ?>
                </div>
            </div></li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <h2>Contas em aberto</h2>
    <?php if (!$contas): ?>
        <p class="ajuda">Ninguém devendo.</p>
    <?php else: ?>
        <ul class="lista">
        <?php foreach ($contas as $c): ?>
            <li><div class="linha-cartao">
                <div class="linha-topo"><span class="forte"><?= e($c['nome']) ?></span><span class="valor"><?= moeda($c['total']) ?></span></div>
                <div class="linha-baixo"><span><?= (int) $c['n'] ?> compra(s)</span></div>
                <div class="lj-acoes">
                    <a class="botao" href="<?= e($c['cobrar']) ?>" target="_blank" rel="noopener">Cobrar no WhatsApp</a>
                    <?= $botao('recebi', (int) $c['id'], 'Recebi', 'botao botao-alt',
                        '<input type="hidden" name="ate" value="' . (int) $c['ate'] . '">') ?>
                </div>
            </div></li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>

<?php elseif ($aba === '/lojinha/pix'): ?>
    <?php $tipo = $cfg['pix_tipo'] ?? 'cpf'; ?>
    <form method="post" action="/lojinha" class="cartao">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="pix_salvar">
        <input type="hidden" name="volta" value="/lojinha/pix">
        <label>Tipo de chave
            <select name="pix_tipo">
                <?php foreach (['cpf' => 'CPF ou CNPJ', 'celular' => 'Celular', 'email' => 'E-mail', 'aleatoria' => 'Chave aleatória'] as $v => $r): ?>
                    <option value="<?= $v ?>" <?= $tipo === $v ? 'selected' : '' ?>><?= $r ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Chave Pix <input name="pix_chave" required value="<?= e($cfg['pix_chave'] ?? '') ?>" autocomplete="off"></label>
        <label>Seu nome, como está no banco <input name="pix_nome" required maxlength="60" value="<?= e($cfg['pix_nome'] ?? '') ?>"></label>
        <label>Cidade <input name="pix_cidade" required maxlength="40" value="<?= e($cfg['pix_cidade'] ?? '') ?>"></label>
        <button class="botao" type="submit">Salvar</button>
        <p class="ajuda">Nome e cidade vão sem acento; o nome corta em 25 letras e a cidade em 15.</p>
    </form>
    <?php if ($teste): ?>
        <h2>Testar no banco</h2>
        <p class="ajuda">Código de R$ 1,00. Cole no app do banco em Pix Copia e Cola e confira o valor e o seu nome. Não precisa confirmar.</p>
        <?php $codigo = $teste; require APP . '/views/_lojinha_pix.php'; ?>
    <?php endif; ?>

<?php elseif ($aba === '/lojinha/clientes'): ?>
    <form method="post" action="/lojinha" target="_blank" class="cartao">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="novo_cliente">
        <input type="hidden" name="volta" value="/lojinha/clientes">
        <p class="forte">Cadastrar e mandar o link</p>
        <label>Nome <input name="nome" required maxlength="120"></label>
        <label>WhatsApp com DDD <input name="whatsapp" type="tel" required inputmode="tel"></label>
        <button class="botao" type="submit">Cadastrar e abrir o WhatsApp</button>
    </form>

    <?php if (!$clientes): ?>
        <p class="ajuda">Ninguém cadastrado ainda.</p>
    <?php else: ?>
        <ul class="lista">
        <?php foreach ($clientes as $c): ?>
            <li><div class="linha-cartao">
                <div class="linha-topo"><span class="forte"><?= e($c['nome']) ?></span>
                    <span class="selo <?= $c['aprovado'] ? 'selo-ok' : '' ?>"><?= $c['aprovado'] ? 'aprovado' : 'pendente' ?></span></div>
                <div class="linha-baixo"><span><?= e($c['whatsapp']) ?></span><span><?= data_fmt($c['criado_em']) ?></span></div>
                <div class="lj-acoes">
                    <?php if (!$c['aprovado']): ?><?= $botao('aprovar', (int) $c['id'], 'Aprovar', 'botao') ?><?php endif; ?>
                    <?= $botao('link', (int) $c['id'], 'Enviar link', 'botao botao-alt', '', '_blank') ?>
                    <?= $botao('remover_cliente', (int) $c['id'], 'Remover', 'link-perigo') ?>
                </div>
            </div></li>
        <?php endforeach; ?>
        </ul>
        <p class="ajuda">Celular novo? A pessoa entra de novo com o primeiro nome e o WhatsApp. “Enviar link” é para quem preferir entrar pelo link.</p>
    <?php endif; ?>

<?php else: ?>
    <h2>Na lojinha</h2>
    <?php if (!$itens): ?>
        <p class="ajuda">Nenhum produto ainda: marque abaixo os que você leva.</p>
    <?php else: ?>
        <form method="post" action="/lojinha">
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="itens_salvar">
            <input type="hidden" name="volta" value="/lojinha/produtos">
            <ul class="lista">
            <?php foreach ($itens as $i): $iid = (int) $i['id']; ?>
                <li><div class="linha-cartao">
                    <div class="linha-topo"><span class="forte <?= $i['ativo'] ? '' : 'riscado' ?>"><?= e($i['descricao']) ?></span>
                        <span class="valor <?= $i['estoque'] < 0 ? 'lj-negativo' : '' ?>"><?= (int) $i['estoque'] ?> em estoque</span></div>
                    <div class="lj-campos">
                        <label>Preço <input name="item[<?= $iid ?>][preco]" inputmode="decimal" value="<?= e(number_format((float) $i['preco'], 2, ',', '')) ?>"></label>
                        <label>Chegou (+) <input name="item[<?= $iid ?>][mais]" type="number" inputmode="numeric" value="0"></label>
                        <label class="caixa-marcar"><input type="checkbox" name="item[<?= $iid ?>][ativo]" value="1" <?= $i['ativo'] ? 'checked' : '' ?>><span>À venda</span></label>
                    </div>
                </div></li>
            <?php endforeach; ?>
            </ul>
            <p class="ajuda">“Chegou” soma ao estoque (use negativo para corrigir uma contagem).</p>
            <div class="lj-fim"><button class="botao" type="submit">Salvar tudo</button></div>
        </form>
    <?php endif; ?>

    <h2>Adicionar do catálogo do TouchPay</h2>
    <?php if (!$catalogo): ?>
        <p class="ajuda">Tudo do catálogo já está na lojinha.</p>
    <?php else: ?>
        <form method="post" action="/lojinha" id="lj-cat">
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="itens_adicionar">
            <input type="hidden" name="volta" value="/lojinha/produtos">
            <input type="search" id="lj-filtro" placeholder="Filtrar <?= count($catalogo) ?> produtos…" autocomplete="off">
            <p class="ajuda">Toque no produto para marcar. O preço vem do TouchPay; mude se quiser.</p>
            <ul class="lista">
            <?php foreach ($catalogo as $a): $lid = (int) $a['id']; ?>
                <li data-nome="<?= e(normalizar_texto($a['descricao'])) ?>"><div class="linha-cartao lj-item">
                    <label class="lj-marcar">
                        <input type="checkbox" name="add[]" value="<?= $lid ?>">
                        <?php if ($a['imagem']): ?><img src="<?= e($a['imagem']) ?>" alt="" loading="lazy"><?php endif; ?>
                        <span class="lj-nome"><span class="forte"><?= e($a['descricao']) ?></span></span>
                    </label>
                    <span class="lj-cat-campos">
                        <input name="cat[<?= $lid ?>][preco]" inputmode="decimal" disabled aria-label="Preço"
                               value="<?= $a['preco_venda'] !== null ? e(number_format((float) $a['preco_venda'], 2, ',', '')) : '' ?>" placeholder="preço">
                        <input name="cat[<?= $lid ?>][qtd]" type="number" inputmode="numeric" min="0" disabled aria-label="Quantidade" placeholder="qtd">
                    </span>
                </div></li>
            <?php endforeach; ?>
            </ul>
            <div class="lj-fim"><button class="botao" type="submit" id="lj-add" disabled>Marque os produtos</button></div>
        </form>
        <script>
        (function () {
            var f = document.getElementById('lj-cat'), b = document.getElementById('lj-add');
            f.addEventListener('change', function (ev) {
                if (ev.target.name !== 'add[]') return;
                var li = ev.target.closest('li');
                li.classList.toggle('lj-marcado', ev.target.checked);
                // Campo desligado nao vai no envio: com 1.300 linhas, so as marcadas contam.
                li.querySelectorAll('.lj-cat-campos input').forEach(function (i) { i.disabled = !ev.target.checked; });
                var n = f.querySelectorAll('input[name="add[]"]:checked').length;
                b.disabled = !n;
                b.textContent = n ? 'Adicionar ' + n + (n === 1 ? ' produto' : ' produtos') : 'Marque os produtos';
            });
            document.getElementById('lj-filtro').addEventListener('input', function () {
                var q = this.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().replace(/[^A-Z0-9 ]+/g, ' ').replace(/\s+/g, ' ').trim();
                f.querySelectorAll('li[data-nome]').forEach(function (li) {
                    li.hidden = q !== '' && li.dataset.nome.indexOf(q) < 0 && !li.classList.contains('lj-marcado');
                });
            });
        })();
        </script>
    <?php endif; ?>

    <details class="cartao">
        <summary>Produto que não está no TouchPay</summary>
        <form method="post" action="/lojinha">
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="item_novo">
            <input type="hidden" name="volta" value="/lojinha/produtos">
            <label>Nome <input name="descricao" required maxlength="255"></label>
            <label>Preço <input name="preco" inputmode="decimal" required placeholder="0,00"></label>
            <button class="botao" type="submit">Adicionar</button>
        </form>
    </details>
<?php endif; ?>
