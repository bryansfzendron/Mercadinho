<?php
/**
 * @var array $nota @var int $discrepancias itens desta nota que parecem caixa como unidade
 * @var string $fornecedor @var string $numero @var array $selo @var array $grupos de nota_itens_agrupar()
 */

/**
 * Quantidade num <input> de correcao: vírgula decimal e SEM separador de
 * milhar. qtd_fmt() escreveria "1.234", que num_br() leria de volta como 1,234.
 */
$qtd_campo = static function ($v): string {
    $s = number_format((float) $v, 4, ',', '');
    return rtrim(rtrim($s, '0'), ',') ?: '0';
};

/**
 * Texto que o filtro de itens procura, ja normalizado no PHP — o mesmo
 * normalizar_texto() da busca de produtos. Alem do nome, casa pelos codigos:
 * o de barras (o do produto e o que a nota mandou) e o codigo interno da loja,
 * que nem aparece na linha mas e o que o fornecedor usa no pedido.
 */
$chave_busca = static function (array $i): string {
    $partes = [
        normalizar_texto($i['descricao_original']),
        (string) ($i['produto_ean'] ?? ''),
        (string) ($i['caixa_ean'] ?? ''),
        (string) ($i['ean_original'] ?? ''),
        normalizar_texto($i['cod_interno'] ?? ''),
        (string) ($i['item_num'] ?? ''),
    ];
    return trim(preg_replace('/\s+/', ' ', implode(' ', array_filter($partes))));
};

/**
 * O item visto como a nota o trouxe. Caixa aberta grava a unidade (12 UN e o
 * codigo da lata); o editor e a linha falam da caixa (1 CX e o codigo dela),
 * com a unidade a parte. Sem caixa aberta, e o proprio item.
 *
 * @return array{aberta:bool, por:float, qtd:float, unidade:string, ean:string,
 *               ean_un:string, preco_caixa:float}
 */
$como_nota = static function (array $i): array {
    $por = (float) ($i['por_caixa'] ?? 0);
    if ($por <= 0) {
        return ['aberta' => false, 'por' => 0.0, 'qtd' => (float) $i['quantidade'],
                'unidade' => $i['unidade'] ?: 'UN', 'ean' => (string) ($i['produto_ean'] ?? ''),
                'ean_un' => '', 'preco_caixa' => 0.0];
    }
    $proprio = $i['caixa_produto_id'] !== null;
    return [
        'aberta'      => true,
        'por'         => $por,
        'qtd'         => (float) $i['quantidade'] / $por,
        'unidade'     => $i['caixa_unidade'] ?: 'CX',
        // Caixa e unidade num cadastro so: o codigo e um, e fica la em cima.
        'ean'         => (string) ($proprio ? ($i['caixa_ean'] ?? '') : ($i['produto_ean'] ?? '')),
        'ean_un'      => (string) ($proprio ? ($i['produto_ean'] ?? '') : ''),
        'preco_caixa' => (float) $i['valor_unitario_liquido'] * $por,
    ];
};

// Filtro so aparece quando ha rolagem para valer: numa nota de feira com tres
// linhas ele seria mais um campo para ignorar.
$vale_filtrar = count($nota['itens']) >= 8;

/** "7 un × R$ 1,99", ou a caixa e a unidade quando a caixa foi aberta. */
$conta = static function (array $i) use ($como_nota): string {
    $cx = $como_nota($i);
    return ($cx['aberta'] ? qtd_fmt($cx['qtd']) . ' ' . unidade_exibir($cx['unidade']) . ' × ' . moeda($cx['preco_caixa']) . ' · ' : '')
         . qtd_fmt($i['quantidade']) . ' ' . unidade_exibir($i['unidade']) . ' × ' . moeda($i['valor_unitario_liquido']);
};
/** O valor pago, com o bruto riscado em cima e o desconto quando houve. */
$valor = static fn (float $bruto, float $desconto, float $liquido): string => '<span class="nt-pago">'
    . ($desconto > 0 ? '<s aria-label="Bruto ' . moeda($bruto) . '">' . moeda($bruto) . '</s>' : '') . '<strong>' . moeda($liquido) . '</strong>'
    . ($desconto > 0 ? '<small>Desconto −' . moeda($desconto) . '</small>' : '') . '</span>';

/** O editor de uma linha: fechado, e so grava pelo botao de salvar. */
$editor = static function (array $i) use ($nota, $qtd_campo, $como_nota): void {
    $iid = (int) $i['id'];
    $cx  = $como_nota($i);
?>
    <details class="item-editor">
        <summary>Editar item</summary>
        <form method="post" action="/notas/<?= (int) $nota['id'] ?>/itens/<?= $iid ?>"
              class="form-item" data-liquido-era="<?= e(number_format((float) $i['valor_total_liquido'], 2, '.', '')) ?>">
            <?= csrf_campo() ?>

            <label>Descrição
                <input type="text" name="descricao" required maxlength="255"
                       value="<?= e($i['descricao_original']) ?>">
            </label>

            <div class="duas">
                <label>Código de barras
                    <input type="text" name="ean" class="campo-ean" inputmode="numeric"
                           value="<?= e($cx['ean']) ?>"
                           placeholder="o que veio na nota">
                </label>
                <button type="button" class="botao botao-alt bipar">Bipar</button>
            </div>

            <div class="tres">
                <label>Quantidade
                    <input type="text" name="quantidade" class="qtd" inputmode="decimal"
                           value="<?= e($qtd_campo($cx['qtd'])) ?>">
                </label>
                <label>Unidade
                    <input type="text" class="un" maxlength="10" value="<?= e(unidade_exibir($cx['unidade'])) ?>">
                <?php // O codigo da nota ("UND9") so e trocado se a pessoa mexer na unidade. ?>
                <input type="hidden" name="unidade" value="<?= e($cx['unidade']) ?>" data-cru="<?= e($cx['unidade']) ?>">
                </label>
                <label>Bruto R$
                    <input type="text" name="valor_total" class="vt" inputmode="decimal"
                           value="<?= number_format((float) $i['valor_total'], 2, ',', '') ?>">
                </label>
            </div>

            <label>Desconto R$
                <input type="text" name="desconto" class="vd" inputmode="decimal"
                       value="<?= number_format((float) $i['desconto'], 2, ',', '') ?>">
            </label>

            <?php // A caixa nao e aberta no cliente: quem multiplica e o
                  // servidor, e o formulario continua falando da caixa.
                  // Vazio fecha de novo. ?>
            <fieldset class="caixa-aberta">
                <legend>Veio caixa? Vende por unidade</legend>
                <label>Unidades por caixa
                    <input type="text" name="por_caixa" class="por-caixa" inputmode="numeric"
                           value="<?= $cx['aberta'] ? e($qtd_campo($cx['por'])) : '' ?>"
                           placeholder="12">
                </label>
                <div class="duas">
                    <label>Código da unidade
                        <input type="text" name="ean_unidade" class="campo-ean-un" inputmode="numeric"
                               value="<?= e($cx['ean_un']) ?>"
                               placeholder="o que você bipa na prateleira">
                    </label>
                    <button type="button" class="botao botao-alt bipar-un">Bipar</button>
                </div>
            </fieldset>

            <p class="nt-liquido">Líquido (bruto − desconto): <strong data-liquido></strong></p>
            <p class="previa" aria-live="polite"></p>
            <p class="nt-impacto" data-impacto aria-live="polite"></p>

            <button type="submit" class="botao" disabled>Salvar item</button>
            <button type="button" class="botao botao-alt" data-cancelar>Cancelar</button>
        </form>

        <?php // Form proprio: <form> nao aninha dentro de <form>.
              // A confirmacao nomeia o item, entao vem por data- e nao
              // por onsubmit: escapar descricao para dentro de JS inline
              // e onde esse tipo de coisa quebra. ?>
        <form method="post" class="acao-linha"
              action="/notas/<?= (int) $nota['id'] ?>/itens/<?= $iid ?>/excluir"
              data-confirma="Tirar &quot;<?= e($i['descricao_original']) ?>&quot; desta nota?">
            <?= csrf_campo() ?>
            <button type="submit" class="link-perigo">Remover item da nota</button>
        </form>
    </details>
<?php
};
$linhas = count($nota['itens']);
?>
<div class="pr pr-ficha">
<a class="voltar" href="/notas" data-voltar>← Notas</a>

<header class="nt-cabeca">
    <h1><?= e($fornecedor) ?></h1>
    <p><?= e(implode(' · ', array_filter([$numero, $nota['emissao'] ? data_fmt($nota['emissao'], true) : 'Lançada em ' . data_fmt($nota['criado_em'], true)]))) ?></p>
    <?php $onde = implode('/', array_filter([nome_exibir((string) $nota['municipio']), $nota['uf']])); ?>
    <?php if ($nota['cnpj'] || $onde !== ''): ?><p><?= e(implode(' · ', array_filter([$nota['cnpj'] ? 'CNPJ ' . cnpj_fmt($nota['cnpj']) : '', $onde]))) ?></p><?php endif; ?>
    <p class="pr-selos"><span class="pr-selo nt-<?= $selo['chave'] ?>"><?= $selo['rotulo'] ?></span></p>
</header>

<section class="cartao nt-total">
    <span>Total da nota</span>
    <strong><?= $nota['valor_total'] !== null ? moeda($nota['valor_total']) : '—' ?></strong>
    <p>Produtos <?= moeda($nota['valor_produtos']) ?> · Descontos <?= (float) $nota['desconto_total'] > 0 ? '−' : '' ?><?= moeda($nota['desconto_total']) ?> · <?= $linhas ?> <?= $linhas === 1 ? 'linha' : 'linhas' ?></p>
    <?php if ($nota['chave'] || $nota['serie']): ?>
        <?= mais_inicio('Ver série e chave de acesso', 'Esconder') ?>
        <?php if ($nota['serie']): ?><p>Série <?= e($nota['serie']) ?></p><?php endif; ?>
        <?php if ($nota['chave']): ?><p class="nt-chave"><span class="mono"><?= e(trim(chunk_split((string) $nota['chave'], 4, ' '))) ?></span>
            <button type="button" class="vt-link" data-copiar="<?= e($nota['chave']) ?>" aria-label="Copiar chave de acesso">Copiar</button></p><?php endif; ?>
        <?= mais_fim() ?>
    <?php endif; ?>
    <?php if ($nota['status'] === 'ok' && $nota['itens']): ?>
        <a class="botao" href="/notas/<?= (int) $nota['id'] ?>/repor">Repor itens na loja</a>
    <?php endif; ?>
</section>

<?php if ($nota['status'] === 'erro' && $nota['erro_msg']): ?>
    <div class="aviso aviso-erro"><?= e($nota['erro_msg']) ?></div>
<?php endif; ?>
<?php if (in_array($nota['status'], ['pendente', 'processando'], true)): ?>
    <div class="aviso aviso-info">
        Esta nota está <?= e($nota['status']) ?> desde <?= data_fmt($nota['criado_em'], true) ?>.
        Se travou, remova para poder escanear o cupom de novo.
    </div>
<?php endif; ?>
<?php if ($discrepancias > 0): ?>
    <a class="gs-alerta" href="/notas/discrepancias?nota=<?= (int) $nota['id'] ?>"><?= icone('alerta') ?>
        <span><?= (int) $discrepancias ?> <?= $discrepancias === 1 ? 'item desta nota parece' : 'itens desta nota parecem' ?> caixa lançada como unidade.</span><b>Conferir</b></a>
<?php endif; ?>

<?php if ($nota['itens']): ?>
<section class="nt-itens">
    <h2>Itens</h2>
    <p class="gs-sub"><?= count($grupos) ?> <?= count($grupos) === 1 ? 'produto' : 'produtos' ?><?= count($grupos) < $linhas ? ' em ' . $linhas . ' linhas da nota' : '' ?></p>
<?php if ($vale_filtrar): ?>
    <div class="pr-busca itens-busca">
        <label class="vf-busca"><?= icone('busca') ?>
            <input type="search" id="busca-itens"
                   placeholder="Filtrar por nome ou código" aria-controls="lista-itens" aria-label="Filtrar itens"
                   autocomplete="off" autocorrect="off" spellcheck="false">
        </label>
    </div>
    <p class="gs-sub" id="busca-conta" aria-live="polite" hidden></p>
<?php endif; ?>

<ul class="nt-linhas" id="lista-itens">
    <?php foreach ($grupos as $g): $i = $g['linhas'][0]; $varias = count($g['linhas']) > 1; $cx = $como_nota($i); ?>
        <li class="cartao" <?= $varias ? '' : 'id="item-' . (int) $i['id'] . '"' ?> data-busca="<?= e(implode(' ', array_map($chave_busca, $g['linhas']))) ?>">
            <<?= $i['produto_id'] ? 'a href="/produtos/' . (int) $i['produto_id'] . '"' : 'div' ?> class="nt-item">
                <span class="nt-nome"><?= e(nome_exibir((string) $i['descricao_original'])) ?></span>
                <?= $valor($g['bruto'], $g['desconto'], $g['liquido']) ?>
                <span class="nt-conta"><?= $varias ? qtd_fmt($g['quantidade']) . ' ' . e(unidade_exibir($i['unidade'])) . ' em ' . count($g['linhas']) . ' linhas' : e($conta($i)) ?></span>
                <span class="nt-codigo"><?= $i['produto_ean'] ? e($i['produto_ean']) : 'sem código de barras' ?><?php if ($cx['aberta'] && $i['caixa_produto_id'] !== null): ?> · caixa com <?= qtd_fmt($cx['por']) ?>: <?= $cx['ean'] !== '' ? e($cx['ean']) : 'sem código' ?><?php endif; ?></span>
                <?php if ($g['homonimo']): ?><span class="nt-conta">Mesmo nome de outro item, com código diferente.</span><?php endif; ?>
            </<?= $i['produto_id'] ? 'a' : 'div' ?>>
            <?php if ($varias): ?>
                <details class="nt-grupo">
                    <summary>Ver e editar as <?= count($g['linhas']) ?> linhas</summary>
                    <ul>
                        <?php foreach ($g['linhas'] as $x): ?>
                            <li id="item-<?= (int) $x['id'] ?>">
                                <div class="nt-item"><span class="nt-conta"><?= $x['item_num'] ? 'Linha ' . (int) $x['item_num'] . ' · ' : '' ?><?= e($conta($x)) ?></span><?= $valor((float) $x['valor_total'], (float) $x['desconto'], (float) $x['valor_total_liquido']) ?></div>
                                <?php $editor($x); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php else: $editor($i); endif; ?>
        </li>
    <?php endforeach; ?>
</ul>
<?= mais_inicio('Comprou a caixa e vende a unidade?', 'Esconder') ?>
    <p class="gs-sub">
        Abra <strong>Editar item</strong>, bipe o código da unidade e diga quantas vêm
        na caixa. A caixa continua com o código e o preço dela, e a unidade ganha o
        seu — o valor pago fica igual.
    </p>
<?= mais_fim() ?>
</section>
<?php endif; ?>

<form method="post" action="/notas/<?= (int) $nota['id'] ?>/excluir"
      onsubmit="return confirm('Remover esta nota e todos os seus itens?');">
    <?= csrf_campo() ?>
    <button type="submit" class="botao botao-perigo">Remover nota</button>
</form>
</div>

<?php if ($nota['itens']): ?>
<script src="/assets/scanner.js?v=3"></script>
<script>
(function () {
    // Uma caixa de camera so para a pagina inteira: ela e movida para dentro do
    // item que pediu o bipe, em vez de existir escondida em cada um dos itens.
    let camera = null;
    let leitor = null;
    let alvo   = null;

    function num(v) {
        v = (v || '').toString().trim().replace(/\s/g, '');
        if (v.indexOf(',') >= 0) v = v.replace(/\./g, '').replace(',', '.');
        const f = parseFloat(v);
        return isNaN(f) ? 0 : f;
    }

    const brl = (v) => 'R$ ' + v.toFixed(2).replace('.', ',');

    const qtdTxt = (v) => (Math.round(v * 1e4) / 1e4).toString().replace('.', ',');

    function recalcular(form) {
        const qtd = num(form.querySelector('.qtd').value);
        const vt  = num(form.querySelector('.vt').value);
        const vd  = Math.min(Math.max(num(form.querySelector('.vd').value), 0), vt);
        const un  = (form.querySelector('.un').value || 'un').trim();
        const por = num(form.querySelector('.por-caixa').value);
        const p   = form.querySelector('.previa');

        if (qtd <= 0 || vt <= 0) {
            p.textContent = 'Informe quantidade e total maiores que zero.';
            return;
        }
        if (por > 0 && por < 2) {
            p.textContent = 'Quantas unidades vêm na caixa? Informe 2 ou mais.';
            return;
        }
        // O unitario mostrado e o liquido: e ele que vira custo no histórico.
        let txt = qtdTxt(qtd) + ' ' + un + ' × ' + brl((vt - vd) / qtd) + ' = ' + brl(vt - vd) + ' pagos';
        // Caixa aberta: o mesmo total, dividido pelas unidades de dentro.
        if (por >= 2) {
            txt += ' · ' + qtdTxt(qtd * por) + ' un × ' + brl((vt - vd) / (qtd * por));
        }
        p.textContent = txt;
    }

    // O que muda no total da nota, antes de salvar. O servidor faz a mesma
    // conta: o cabecalho anda pela diferenca do liquido deste item.
    const TOTAL = <?= json_encode((float) $nota['valor_total']) ?>;
    const reais = (v) => 'R$\u00a0' + v.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const foto = (form) => JSON.stringify(Array.from(new FormData(form)).filter((c) => c[0] !== '_csrf'));

    function impacto(form) {
        const vt = num(form.querySelector('.vt').value);
        const vd = num(form.querySelector('.vd').value);
        const por = num(form.querySelector('.por-caixa').value);
        const vale = num(form.querySelector('.qtd').value) > 0 && vt > 0 && vd <= vt && !(por > 0 && por < 2);
        const mudou = foto(form) !== form.dataset.original;
        const d = Math.round((vt - vd - Number(form.dataset.liquidoEra)) * 100) / 100;
        form.querySelector('[data-liquido]').textContent = vale ? reais(vt - vd) : '—';
        form.querySelector('[data-impacto]').textContent = vd > vt ? 'O desconto não pode passar do bruto.'
            : !mudou || !vale ? ''
            : d === 0 ? 'O total da nota não muda: ' + reais(TOTAL) + '.'
            : 'Total da nota: ' + reais(TOTAL) + ' → ' + reais(Math.max(0, TOTAL + d)) + '.';
        form.querySelector('[type="submit"]').disabled = !mudou || !vale;
    }

    function caixaCamera() {
        if (camera) return camera;
        camera = document.createElement('div');
        camera.className = 'camera-caixa larga';
        camera.innerHTML = '<video playsinline muted></video><div class="mira mira-larga"></div>';
        return camera;
    }

    /*
     * Fecha a caixa da camera. Por padrao **guarda** a camera para o proximo
     * item: bipar uma nota de 100 itens chamava getUserMedia 100 vezes, e no
     * iPhone cada chamada dessas pode virar um pedido de permissao novo.
     *
     * A contrapartida de guardar e o LED continuar aceso enquanto o usuario
     * digita, entao quem guarda marca a hora: passado OCIOSO_MS sem ninguem
     * pedir a camera de volta, ela e solta de verdade. Sair da pagina ou
     * esconder a aba solta na hora (ver mais abaixo).
     */
    const OCIOSO_MS = 45000;
    let ocioso = null;

    function fecharCamera(opcoes) {
        const guardar = opcoes && opcoes.guardar;
        if (leitor) { leitor.parar({ liberar: !guardar }); leitor = null; }
        if (camera) { camera.classList.remove('ligada'); camera.remove(); }
        alvo = null;

        clearTimeout(ocioso);
        if (guardar) {
            ocioso = setTimeout(() => Scanner.liberar(), OCIOSO_MS);
        }
    }

    async function ligarCamera(campo) {
        // Tocar de novo no mesmo item e desligar de proposito: ai solta mesmo,
        // senao "desliguei" e o LED continua aceso por mais 45 segundos.
        if (alvo === campo) { fecharCamera(); return; }

        fecharCamera({ guardar: true });
        // Depois do fecharCamera(): e ele que arma o timer de ocioso, e aqui a
        // camera vai ser reaberta agora mesmo. Sem esta linha, o timer armado
        // ali em cima soltaria a camera 45s depois, com ela em uso.
        clearTimeout(ocioso);
        alvo = campo;
        const cx = caixaCamera();
        campo.closest('.duas').after(cx);

        try {
            leitor = await Scanner.iniciar(cx.querySelector('video'), Scanner.BARRAS, (codigo) => {
                campo.value = codigo;
                campo.dispatchEvent(new Event('input', { bubbles: true }));
                if (navigator.vibrate) navigator.vibrate(60);
                // Leu um item e provavelmente vai ler o proximo: guarda.
                fecharCamera({ guardar: true });
            });
            cx.classList.add('ligada');
        } catch (e) {
            fecharCamera();
            alert(e.message || 'Não consegui abrir a câmera.');
        }
    }

    document.querySelectorAll('.form-item').forEach((form) => {
        form.dataset.original = foto(form);
        const ver = () => {
            const un = form.querySelector('.un');
            const cru = form.querySelector('[name="unidade"]');
            cru.value = un.value === un.defaultValue ? cru.dataset.cru : un.value;
            recalcular(form); impacto(form);
        };
        form.addEventListener('input', ver);
        ver();
        form.querySelector('[data-cancelar]').addEventListener('click', () => {
            form.reset();
            ver();
            // Pelo summary, para fechar com a mesma animacao de abrir.
            form.closest('details').querySelector('summary').click();
        });

        form.querySelector('.bipar').addEventListener('click',
            () => ligarCamera(form.querySelector('.campo-ean')));
        form.querySelector('.bipar-un').addEventListener('click',
            () => ligarCamera(form.querySelector('.campo-ean-un')));
    });

    // Fechar o editor solta a camera junto: sem isso o LED fica aceso.
    document.querySelectorAll('.item-editor').forEach((d) => {
        d.addEventListener('toggle', () => { if (!d.open && d.contains(camera)) fecharCamera(); });
    });

    // Guardar a camera entre os itens so vale enquanto a pagina esta na frente
    // do usuario. Saindo dela, ou trocando de app, ela e solta na hora — o
    // mesmo principio das outras telas: trocar de aba nao pode manter a camera
    // ligada consumindo bateria. pagehide cobre tambem o Safari, que congela a
    // pagina em vez de descarregar quando o "voltar" ainda pode traze-la.
    window.addEventListener('pagehide', () => { clearTimeout(ocioso); fecharCamera(); });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) { clearTimeout(ocioso); fecharCamera(); }
    });

    // Voltar de um "Salvar" cai no item: se ele mora num grupo, abre o grupo.
    const doAlvo = location.hash.startsWith('#item-') && document.querySelector(location.hash);
    const grupo = doAlvo && doAlvo.closest('.nt-grupo');
    if (grupo) { grupo.open = true; doAlvo.scrollIntoView({ block: 'center' }); }

    const copiar = document.querySelector('[data-copiar]');
    if (copiar) copiar.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(copiar.dataset.copiar); copiar.textContent = 'Copiada'; }
        catch (e) { copiar.textContent = 'Não copiou'; }
        setTimeout(() => { copiar.textContent = 'Copiar'; }, 2000);
    });

    // Remover item pede confirmacao nomeando o item.
    document.querySelectorAll('form[data-confirma]').forEach((f) => {
        f.addEventListener('submit', (ev) => {
            if (!confirm(f.dataset.confirma)) ev.preventDefault();
        });
    });

    // ---- filtro dos itens ----
    // Tudo ja esta na pagina: filtrar no cliente responde a cada tecla, nao
    // recarrega e nao perde o editor que estiver aberto.
    const busca = document.getElementById('busca-itens');
    if (busca) {
        const conta  = document.getElementById('busca-conta');
        const linhas = Array.from(document.querySelectorAll('#lista-itens > li'));
        const GUARDA = 'busca-nota-<?= (int) $nota['id'] ?>';

        // Mesma normalizacao do normalizar_texto() que gerou o data-busca.
        const normal = (s) => (s || '').toUpperCase()
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[^A-Z0-9 ]+/g, ' ').replace(/\s+/g, ' ').trim();

        function filtrar() {
            // Termos somam (E), nao trocam: "coca lata" acha a lata de coca.
            const termos = normal(busca.value).split(' ').filter(Boolean);
            let vistos = 0;

            linhas.forEach((li) => {
                const bate = termos.every((t) => (li.dataset.busca || '').includes(t));
                li.hidden = !bate;
                if (bate) vistos++;
            });

            conta.hidden = termos.length === 0;
            conta.textContent = vistos
                ? vistos + ' de ' + linhas.length + ' produtos'
                : 'Nenhum item bate com essa busca.';

            // O item que estava com a camera aberta pode ter saido do filtro.
            const dono = camera && camera.closest('#lista-itens > li');
            if (dono && dono.hidden) fecharCamera();

            try { sessionStorage.setItem(GUARDA, busca.value); } catch (e) { /* modo privado */ }
        }

        busca.addEventListener('input', filtrar);

        // Salvar um item volta para ca com #item-N. So nesse caso o filtro e
        // restaurado: quem corrige tres itens de uma busca nao redigita a cada
        // um. Visita nova comeca limpa, senao a nota abriria escondendo linhas.
        if (location.hash.startsWith('#item-')) {
            let guardado = '';
            try { guardado = sessionStorage.getItem(GUARDA) || ''; } catch (e) { /* modo privado */ }
            if (guardado) {
                busca.value = guardado;
                filtrar();
                // O navegador ja tinha rolado antes de a linha reaparecer.
                const alvo = document.querySelector(location.hash);
                if (alvo && !alvo.closest('#lista-itens > li').hidden) alvo.scrollIntoView({ block: 'center' });
            }
        } else {
            // Visita nova zera o que ficou guardado, senao um filtro de meia
            // hora atras ressuscitaria no primeiro "Salvar item" desta visita.
            try { sessionStorage.removeItem(GUARDA); } catch (e) { /* modo privado */ }
        }
    }
})();
</script>
<?php endif; ?>
<script src="/assets/lista.js?v=2" defer></script>