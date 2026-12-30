<?php /** Os registros do historico. @var array $log de planograma_log_agrupar() */ ?>
<ul class="rp-log">
    <?php foreach ($log as $g):
        $tag = $g['ean'] !== '' ? 'a href="/planograma/ficha?codigo=' . e(rawurlencode($g['ean'])) . '"' : 'div'; ?>
        <li><<?= $tag ?>>
            <b><?= e($g['nome']) ?></b>
            <?php if (!$g['ok']): ?><span class="pr-selo pr-selo-grave">Não gravou</span><?php endif; ?>
            <?php foreach (planograma_log_frases($g) as $f): ?><span><?= e($f) ?></span><?php endforeach; ?>
            <?php if (!$g['ok'] && $g['erro']): ?><span class="rp-falha"><?= e($g['erro']) ?></span><?php endif; ?>
            <small><?= e(implode(', ', $g['pdvs'])) ?> · <?= e(data_fmt($g['quando'], true)) ?><?= $g['usuario'] ? ' · ' . e($g['usuario']) : '' ?></small>
        </<?= $tag[0] === 'a' ? 'a' : 'div' ?>></li>
    <?php endforeach; ?>
</ul>
