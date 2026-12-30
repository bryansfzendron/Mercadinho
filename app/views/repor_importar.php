<?php
/**
 * Repor em lote: envio da planilha.
 *
 * @var array   $pdvs
 * @var array   $erros   [{linha, msg}]
 * @var string  $taxa
 * @var int     $pdv_sel
 * @var array   $lotes   lotes recentes do usuario
 * @var ?string $arquivo
 */
?>
<div class="pr mn rp">
<a class="voltar" href="/planograma">← Repor</a>
<div class="gs-ola">
    <h1>Repor em lote</h1>
    <p>Vários produtos de uma vez, por planilha. Você confere tudo antes de gravar.</p>
</div>

<?php if ($erros): ?>
    <div class="aviso aviso-erro">
        <strong>Nada foi gravado<?= !empty($arquivo) ? ' (' . e($arquivo) . ')' : '' ?>.</strong>
        Corrija a planilha e envie de novo:
        <ul>
            <?php foreach (array_slice($erros, 0, 40) as $er): ?>
                <li>Linha <?= (int) $er['linha'] ?>: <?= e($er['msg']) ?></li>
            <?php endforeach; ?>
        </ul>
        <?php if (count($erros) > 40): ?><p>… e mais <?= count($erros) - 40 ?> erro(s).</p><?php endif; ?>
    </div>
<?php endif; ?>

<?php if (!$pdvs): ?>
    <div class="cartao gs-vazio"><?= icone('caixa') ?><b>Nenhum ponto de venda ainda</b><span>Puxe o espelho da loja em Configurações › Sincronizar.</span></div>
<?php else: ?>
    <section class="cartao">
        <h2>1. Baixe o modelo</h2>
        <p class="gs-sub">Uma linha por produto. A <b>entrada</b> soma ao estoque do TouchPay e campo vazio não muda nada. A aba “Instruções” explica cada coluna.</p>
        <div class="rp-dois">
            <a class="botao botao-alt" href="/planograma/importar/modelo.xlsx">Excel (.xlsx)</a>
            <a class="botao botao-alt" href="/planograma/importar/modelo.csv">CSV (;)</a>
        </div>
    </section>

    <form class="cartao" method="post" action="/planograma/importar" enctype="multipart/form-data">
        <?= csrf_campo() ?>
        <h2>2. Envie preenchida</h2>
        <label>Para qual mercadinho?
            <select name="pdv">
                <option value="0"<?= $pdv_sel === 0 ? ' selected' : '' ?>>Escolha (ou use a coluna “pdv” da planilha)</option>
                <?php foreach ($pdvs as $p): $tem = (int) ($p['planograma_id'] ?? 0) > 0; ?>
                    <option value="<?= (int) $p['id'] ?>"<?= (int) $p['id'] === $pdv_sel ? ' selected' : '' ?><?= $tem ? '' : ' disabled' ?>><?= e(pdv_curto((string) $p['nome'])) ?><?= $tem ? '' : ' — sem planograma' ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <p class="gs-sub">Vale para as linhas sem mercadinho próprio. Sem escolha aqui nem na planilha, nada é lido.</p>
        <label>Taxa padrão
            <input type="text" name="taxa" inputmode="decimal" value="<?= e($taxa) ?>">
        </label>
        <p class="gs-sub">Usada só nas linhas com custo e sem preço: custo × taxa = preço.</p>
        <label>Arquivo .xlsx ou .csv (até 2 MB, 500 produtos)
            <input type="file" name="arquivo" accept=".xlsx,.csv,text/csv" required>
        </label>
        <button class="botao" type="submit">Ler e conferir</button>
    </form>
<?php endif; ?>

<?php if ($lotes): ?>
<section class="cartao">
    <h2>Lotes recentes</h2>
    <ul class="rp-log">
        <?php foreach ($lotes as $l): $total = (int) $l['total']; $fora = (int) $l['sem_cadastro']; ?>
            <li><a href="/planograma/lote/<?= (int) $l['id'] ?>">
                <b><?= e($l['arquivo'] ?: 'Lote ' . $l['id']) ?></b>
                <span><?= $total - $fora - (int) $l['por_conferir'] - (int) $l['com_erro'] - (int) $l['ignoradas'] ?> de <?= $total ?> reconhecidos · <?= (int) $l['gravadas'] ?> gravados</span>
                <?php $sobra = array_filter(['não reconhecidos' => $fora, 'por conferir' => (int) $l['por_conferir'], 'com erro' => (int) $l['com_erro'], 'ignorados' => (int) $l['ignoradas']]); ?>
                <?php if ($sobra): ?><span class="rp-falha"><?= implode(' · ', array_map(static fn (string $r, int $n): string => $n . ' ' . $r, array_keys($sobra), $sobra)) ?></span><?php endif; ?>
                <span><?= (int) $l['entradas'] > 0 ? 'Gerou entrada em ' . (int) $l['entradas'] . ((int) $l['entradas'] === 1 ? ' produto' : ' produtos') : 'Não gerou entrada' ?></span>
                <small><?= e(implode(', ', array_map('pdv_curto', array_filter(explode('|', (string) $l['pdvs'])))) ?: 'sem mercadinho') ?><?= $l['nota_id'] ? ' · nota ' . (int) $l['nota_id'] : ' · planilha' ?> · <?= e(data_fmt($l['criado_em'], true)) ?></small>
            </a></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
</div>
