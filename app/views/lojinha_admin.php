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
    </div>

    <?php if ($presenciais): ?>
        <h2>Cartão ou voucher a receber</h2>
        <ul class="lista">
        <?php foreach ($presenciais as $p): $ate = '<input type="hidden" name="ate" value="' . (int) $p['ate'] . '">'; ?>
            <li><div class="linha-cartao">
                <div class="linha-topo"><span class="forte"><?= e($p['nome']) ?></span><span class="valor"><?= moeda($p['total']) ?></span></div>
                <?php foreach (explode(',', $p['ids']) as $pid): ?>
                    <div class="linha-baixo"><span><?= e($resumo[(int) $pid] ?? '') ?></span>
                        <?= $botao('cancelar', (int) $pid, 'Cancelar', 'link-perigo') ?></div>
                <?php endforeach; ?>
                <p class="ajuda">Pediu em <strong><?= data_fmt($p['avisou_em'], true) ?></strong></p>
                <div class="lj-acoes">
                    <?= $botao('presencial_recebi', (int) $p['id'], 'Recebi', 'botao', $ate) ?>
                    <?= $botao('presencial_conta', (int) $p['id'], 'Não pagou: vai para a conta', 'botao botao-alt', $ate) ?>
                </div>
            </div></li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <h2>Pix a confirmar</h2>
    <?php if (!$confirmar): ?>
        <p class="ajuda">Nada para conferir no extrato.</p>
    <?php else: ?>
        <ul class="lista">
        <?php foreach ($confirmar as $p): ?>
            <li><div class="linha-cartao">
                <div class="linha-topo"><span class="forte"><?= e($p['nome']) ?></span><span class="valor"><?= moeda($p['total']) ?></span></div>
                <div class="linha-baixo"><span><?= e($resumo[(int) $p['id']] ?? ($p['forma'] === 'conta' ? 'pagamento da conta' : '')) ?></span>
                    <span>comprou <?= data_fmt($p['criado_em'], true) ?></span></div>
                <?php if ($p['avisou_em']): ?><p class="ajuda">Avisou que pagou em <strong><?= data_fmt($p['avisou_em'], true) ?></strong></p><?php endif; ?>
                <div class="lj-acoes">
                    <?= $botao('confirmar', (int) $p['id'], 'Caiu', 'botao') ?>
                    <?= $botao('nao_caiu', (int) $p['id'], 'Não caiu: vai para a conta') ?>
                    <?= $botao('cancelar', (int) $p['id'], 'Cancelar', 'link-perigo') ?>
                </div>
            </div></li>
        <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($automaticos): ?>
        <h2>Pagos pela InfinitePay</h2>
        <ul class="lista">
        <?php foreach ($automaticos as $a): ?>
            <li><div class="linha-cartao">
                <div class="linha-topo"><span class="forte"><?= e($a['nome'] ?? ($a['tipo'] === 'teste' ? 'Teste' : 'Cadastro removido')) ?></span>
                    <span class="valor"><?= moeda($a['centavos'] / 100) ?></span></div>
                <?php if ($pagou = lojinha_ip_resumo($a)): ?><p><?= e($pagou) ?></p><?php endif; ?>
                <div class="linha-baixo"><span><?= e(['compra' => 'compra', 'conta' => 'pagamento da conta', 'teste' => 'teste'][$a['tipo']] ?? '') ?><?= $a['meio'] === 'credit_card' ? ' no cartão' : '' ?></span>
                    <span>pago <?= data_fmt($a['pago_em'], true) ?></span></div>
                <?php if ($a['status'] === 'revisar'): ?>
                    <div class="aviso aviso-erro"><?= e($a['nota']) ?> Confira no app da InfinitePay e devolva a diferença, se for o caso.</div>
                    <div class="lj-acoes"><?= $botao('ip_visto', (int) $a['id'], 'Resolvido') ?></div>
                <?php endif; ?>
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
                <details class="lj-compras" onsubmit="return confirm('Cancelar esta compra?')">
                    <summary><?= (int) $c['n'] ?><?= $c['n'] == 1 ? ' compra' : ' compras' ?></summary>
                    <?php foreach ($compras[(int) $c['id']] ?? [] as $p): ?>
                        <div class="lj-compra">
                            <div class="linha-topo"><span><?= e($resumo[(int) $p['id']] ?? '') ?></span><span class="valor"><?= moeda($p['total']) ?></span></div>
                            <div class="linha-baixo"><span><?= data_fmt($p['criado_em'], true) ?></span>
                                <?= $botao('cancelar', (int) $p['id'], 'Cancelar', 'link-perigo') ?></div>
                        </div>
                    <?php endforeach; ?>
                </details>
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
    <?php $tipo = $cfg['pix_tipo'] ?? 'cpf'; $tag = $cfg['infinite_tag'] ?? ''; ?>
    <h2>Confirmação automática (InfinitePay)</h2>
    <form method="post" action="/lojinha" class="cartao">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="ip_salvar">
        <input type="hidden" name="volta" value="/lojinha/pix">
        <label>InfiniteTag <input name="infinite_tag" maxlength="61" value="<?= e($tag) ?>" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="sualoja"></label>
        <button class="botao" type="submit">Salvar</button>
        <p class="ajuda">Antes, ligue “Habilitar checkout integrado” nas Configurações do Checkout da InfinitePay. Deixe vazio para desligar e voltar ao Pix comum.</p>
    </form>
    <?php if ($tag !== ''): $tem_chave = ($cfg['infinite_chave'] ?? '') !== ''; ?>
        <form method="post" action="/lojinha" class="cartao">
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="ip_chave">
            <input type="hidden" name="volta" value="/lojinha/pix">
            <label>Chave de API <input name="infinite_chave" type="password" maxlength="100" autocomplete="off" placeholder="<?= $tem_chave ? 'salva; cole outra para trocar' : 'inchk_…' ?>"></label>
            <button class="botao" type="submit">Salvar chave</button>
            <?php if ($tem_chave): ?><button class="link-perigo" type="submit" name="apagar" value="1">Apagar chave</button><?php endif; ?>
            <p class="ajuda">É ela que tira o pedido de endereço do checkout. Crie nas Configurações do Checkout da InfinitePay, na mesma conta da InfiniteTag.</p>
        </form>
        <?= $botao('ip_testar', 0, 'Testar com R$ 1,00') ?>
        <p class="ajuda">O teste é uma cobrança de verdade: pague com Pix e veja se aparece em Pedidos. Dá para estornar no app da InfinitePay.</p>
    <?php endif; ?>
    <h2>Pix comum<?= $tag !== '' ? ' (reserva)' : '' ?></h2>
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
                <div class="linha-topo"><span class="forte"><?= e($c['nome']) ?></span></div>
                <div class="linha-baixo"><span><?= e($c['whatsapp']) ?></span><span><?= data_fmt($c['criado_em']) ?></span></div>
                <div class="lj-acoes">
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
        <form method="post" action="/lojinha" enctype="multipart/form-data" id="lj-itens">
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="itens_salvar">
            <input type="hidden" name="volta" value="/lojinha/produtos">
            <ul class="lista">
            <?php foreach ($itens as $i): $iid = (int) $i['id']; ?>
                <li><div class="linha-cartao">
                    <div class="linha-topo">
                        <label class="lj-foto"><?php if ($i['imagem']): ?><img src="<?= e($i['imagem']) ?>" alt="" loading="lazy"><?php endif; ?><span>Foto</span>
                            <input type="file" name="foto[<?= $iid ?>]" accept="image/jpeg,image/png,image/webp" aria-label="Foto de <?= e($i['descricao']) ?>"></label>
                        <span class="lj-nome"><span class="forte <?= $i['ativo'] ? '' : 'riscado' ?>"><?= e($i['descricao']) ?></span>
                            <span class="ajuda lj-ean"><?= $i['eans'] ? e(str_replace(',', ' · ', $i['eans'])) : 'sem código de barras' ?></span></span></div>
                    <div class="lj-campos">
                        <label>Preço <input name="item[<?= $iid ?>][preco]" inputmode="decimal" value="<?= e(number_format((float) $i['preco'], 2, ',', '')) ?>"></label>
                        <label>Estoque <input name="item[<?= $iid ?>][estoque]" type="number" step="1" inputmode="numeric" autocomplete="off" value="<?= (int) $i['estoque'] ?>" class="<?= $i['estoque'] < 0 ? 'lj-negativo' : '' ?>"></label>
                        <input type="hidden" name="item[<?= $iid ?>][era]" value="<?= (int) $i['estoque'] ?>">
                        <label class="caixa-marcar"><input type="checkbox" name="item[<?= $iid ?>][ativo]" value="1" <?= $i['ativo'] ? 'checked' : '' ?>><span>À venda</span></label>
                        <label class="caixa-marcar"><input type="checkbox" name="excluir[]" value="<?= $iid ?>"><span>Excluir</span></label>
                    </div>
                </div></li>
            <?php endforeach; ?>
            </ul>
            <p class="ajuda">Toque em “Foto” para tirar ou trocar a foto; ela só vale depois de Salvar tudo. Em “Estoque”, escreva quantos você tem agora. Negativo quer dizer que venderam mais do que estava lançado.</p>
            <div class="lj-fim"><button class="botao" type="submit">Salvar tudo</button>
                <button class="botao botao-alt" type="submit" name="acao" value="itens_excluir" id="lj-excluir" hidden></button></div>
        </form>
        <script>
        (function () {
            var form = document.getElementById('lj-itens'), b = document.getElementById('lj-excluir');
            function contar() {
                var n = form.querySelectorAll('[name="excluir[]"]:checked').length;
                b.hidden = !n;
                b.textContent = 'Excluir ' + n + (n === 1 ? ' produto' : ' produtos');
            }
            form.addEventListener('change', contar);
            window.addEventListener('pageshow', contar);
            b.addEventListener('click', function (ev) {
                if (!confirm(b.textContent + '? Não dá para desfazer. As contas e o histórico continuam iguais.')) ev.preventDefault();
            });
        })();
        // Mostra a foto escolhida antes de salvar.
        document.getElementById('lj-itens').addEventListener('change', function (ev) {
            var f = ev.target.type === 'file' && ev.target.files[0];
            if (!f) return;
            var l = ev.target.closest('.lj-foto'), im = l.querySelector('img');
            if (!im) { im = document.createElement('img'); im.alt = ''; l.prepend(im); }
            im.src = URL.createObjectURL(f);
        });
        </script>
    <?php endif; ?>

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
            <p class="ajuda" id="lj-dica">Bipe o produto, ou digite parte do nome ou do código e toque em +. São <?= count($catalogo) ?> produtos. O preço vem do TouchPay; mude se quiser.</p>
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

    <details class="cartao">
        <summary>Produto que não está no TouchPay</summary>
        <form method="post" action="/lojinha" enctype="multipart/form-data">
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="item_novo">
            <input type="hidden" name="volta" value="/lojinha/produtos">
            <label>Nome <input name="descricao" required maxlength="255"></label>
            <label>Preço <input name="preco" inputmode="decimal" required placeholder="0,00"></label>
            <label>Foto (opcional) <input type="file" name="foto" accept="image/jpeg,image/png,image/webp"></label>
            <button class="botao" type="submit">Adicionar</button>
        </form>
    </details>
<?php endif; ?>
