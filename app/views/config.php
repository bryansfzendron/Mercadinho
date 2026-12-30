<?php
/**
 * Configuracoes: o menu e as areas Sincronizar, PDVs, Metas e Taxas. Tema
 * claro em assets/gestao.css; revisar antes de salvar mora em assets/config.js.
 *
 * @var string $aba menu | sync | pdvs | unificar | metas | taxas
 * @var array  $p @var array $pdvs @var array $loja @var array $sync @var array $cron
 * @var array  $situacao config_situacao_sync()
 * @var array  $ativos   id => nome dos PDVs que contam no app
 * @var int    $pdv_taxas o PDV que Metas e Taxas estao editando (0 = empresa)
 * @var ?array $imposto
 * @var array  $mudancas as trocas de taxa com data do escopo aberto na aba Taxas
 * @var array  $soma metas somadas dos PDVs ativos @var int $com_meta quantos deles tem meta
 * @var bool   $taxas_novas conta nova que ainda nao disse as taxas: campos vazios
 * @var bool   $metas_novas conta nova que ainda nao disse as metas: campos vazios
 */
$nomes = array_map(static fn ($n): string => nome_exibir((string) $n), $ativos);
$n0 = static fn ($n): string => number_format((float) $n, 0, ',', '.');
$mes = mes_nome(date('Y-m-d'));

/** Empresa e um chip por PDV: o mesmo seletor em Metas e em Taxas. */
$seletor = static function (string $rota) use ($nomes, $pdv_taxas): void {
    if (!$nomes) {
        return;
    } ?>
    <nav class="cf-escopo" aria-label="Empresa ou ponto de venda">
        <a href="<?= $rota ?>" <?= $pdv_taxas === 0 ? 'aria-current="true"' : '' ?>>Empresa</a>
        <?php foreach ($nomes as $id => $nome): ?>
            <a href="<?= $rota ?>?pdv=<?= (int) $id ?>" <?= $pdv_taxas === (int) $id ? 'aria-current="true"' : '' ?>><?= e($nome) ?></a>
        <?php endforeach; ?>
    </nav>
<?php };

/** Um campo de dinheiro ou de percentual, com a unidade a vista. */
$campo = static function (string $chave, string $valor, string $vazio, array $extra = []): void {
    [$rotulo, $un] = config_campos()[$chave]; ?>
    <label class="cf-rotulo"><?= e($extra['rotulo'] ?? $rotulo) ?><?= $extra['selo'] ?? '' ?>
        <span class="cf-caixa"><?php if ($un === 'R$'): ?><b>R$</b><?php endif; ?>
            <input type="text" inputmode="numeric" autocomplete="off" name="<?= e($chave) ?>" value="<?= e($valor) ?>" data-mascara
                   data-campo="<?= e($extra['rotulo'] ?? $rotulo) ?>" data-un="<?= $un ?>" data-vazio="<?= e($vazio) ?>" <?= $extra['attr'] ?? '' ?>>
            <?php if ($un === '%'): ?><b>%</b><?php endif; ?></span>
    </label>
<?php };
$dec = static fn (float $v): string => number_format($v, 2, ',', '.');
?>
<div class="pr cf" data-config>

<?php if ($aba === 'menu'): ?>
<div class="gs-ola"><h1>Configurações</h1><p>O que define sincronização, metas e lucro</p></div>
<?php
$fora = count($pdvs) - count($ativos);
$itens = [
    ['/config/sync', 'sync', 'Sincronizar', $situacao['titulo'], $situacao['nivel'] !== 'ok'],
    ['/config/pdvs', 'pdv', 'Pontos de venda', count($ativos) . ' no app' . ($fora > 0 ? ' · ' . $fora . ' fora do app' : ''), false],
    ['/config/metas', 'alvo', 'Metas', $com_meta > 0 ? 'Soma dos PDVs: ' . moeda($soma['meta_faturamento']) . ' por mês'
        : ((float) $p['meta_faturamento'] > 0 ? 'Empresa: ' . moeda($p['meta_faturamento']) . ' por mês' : 'Nenhuma meta definida'), false],
    ['/config/taxas', 'percentual', 'Taxas e custos', ($com_taxa > 0 ? $com_taxa . ($com_taxa === 1 ? ' PDV com valores próprios' : ' PDVs com valores próprios') : 'Todos seguem o padrão da empresa')
        . (custos_imposto_ativo() ? '' : ' · imposto fora da conta'), false],
    ['/config/touchpay', 'cadeado', 'TouchPay', $touchpay, $touchpay !== 'Conectado neste aparelho'],
    ['/config/avisos', 'alerta', 'Avisos', ($aviso['ligado'] ? 'Ligados' : 'Desligados') . ' · ' . $aparelhos . ($aparelhos === 1 ? ' aparelho recebe' : ' aparelhos recebem'), false],
];
?>
<ul class="cf-menu">
    <?php foreach ($itens as [$href, $ic, $area, $resumo, $atencao]): ?>
        <li><a href="<?= $href ?>"><?= icone($ic) ?><span><b><?= $area ?></b><small class="<?= $atencao ? 'cf-atencao' : '' ?>"><?= e($resumo) ?></small></span><?= icone('seta-dir') ?></a></li>
    <?php endforeach; ?>
</ul>
<a class="cf-sair" href="/logout" onclick="return confirm('Sair do Alpha Market neste aparelho?')">Sair</a>

<?php elseif ($aba === 'sync'): ?>
<?= config_topo('Sincronizar', 'Preços, estoque e vendas do TouchPay') ?>

<section class="cartao" data-sync>
    <h2>Última sincronização</h2>
    <p class="cf-grande" data-renovar="quando"><?= $ultimo ? e(data_fmt($ultimo, true)) : 'Nunca' ?></p>
    <p class="gs-sub" data-renovar="resumo"><?= $n0(array_sum(array_column($loja, 'itens'))) ?> itens em <?= count($loja) ?> <?= count($loja) === 1 ? 'ponto de venda' : 'pontos de venda' ?> · hoje: <?= $n0($hoje['vendas']) ?> <?= $hoje['vendas'] === 1 ? 'venda' : 'vendas' ?>, <?= moeda($hoje['receita']) ?></p>
    <button type="button" class="botao" data-sincronizar>Sincronizar agora</button>
    <div data-sync-andando hidden><div class="progresso-barra indeterminada"><span style="width:100%"></span></div></div>
    <p class="cf-resultado" data-sync-resultado role="status"></p>
</section>

<section class="cartao cf-situacao cf-<?= $situacao['nivel'] ?>" data-renovar="situacao">
    <h2><?= e($situacao['titulo']) ?></h2>
    <p><?= e($situacao['texto']) ?></p>
    <?php if ($situacao['passos']): ?>
        <?= mais_inicio('Ver passo a passo', 'Esconder passo a passo') ?>
            <ol class="cf-passos">
                <li>Entre no painel da hospedagem e abra <b>Tarefas agendadas</b> (Cron Jobs).</li>
                <li>Crie uma tarefa para rodar <b>a cada 5 minutos</b> com este comando:
                    <?php $comando = 'php ~/domains/bryanzendron.com.br/public_html/mercadinho/cron.php'; ?>
                    <code class="cf-comando"><?= $comando ?></code>
                    <button type="button" class="vt-link" data-copiar="<?= $comando ?>">Copiar comando</button></li>
                <li>Espere 5 minutos e volte aqui: esta caixa fica verde.</li>
            </ol>
        <?= mais_fim() ?>
    <?php endif; ?>
</section>

<section class="cartao" data-renovar="como">
    <h2>Como funciona</h2>
    <p class="gs-sub"><?= $situacao['passos'] ? 'Com o agendamento ligado, a' : 'A' ?> automática busca vendas a cada <?= (int) $ritmo['vendas'] ?> minutos e preços e estoque a cada <?= (int) $ritmo['preços e estoque'] ?>.
        <?= $sozinho ? ($situacao['nivel'] === 'ok' ? 'Na sua conta ela roda mesmo com o app fechado.' : '')
            : 'Como a senha do TouchPay só fica no aparelho, ela segue por cerca de uma hora depois que você fecha o app e volta quando você abre.' ?>
        Puxar qualquer tela para baixo também sincroniza.</p>
    <dl class="gs-conta">
        <?php foreach ($loja as $l): ?>
            <div><dt><?= e(nome_exibir((string) $l['nome'])) ?></dt><dd><?= $n0($l['itens']) ?> itens · <?= data_fmt($l['atualizado_em'], true) ?></dd></div>
        <?php endforeach; ?>
        <div><dt>Vendas guardadas</dt><dd><?= (int) $vendas['vendas'] > 0 ? $n0($vendas['vendas']) . ' desde ' . data_fmt($vendas['primeira']) : 'nenhuma ainda' ?></dd></div>
    </dl>
    <p class="gs-sub">Falta venda de um período antigo? Use <a href="/vendas">Reconferir este período</a>, em Vendas.</p>
</section>

<?php elseif ($aba === 'pdvs'): ?>
<?= config_topo('Pontos de venda', 'Quais contam no app e desde quando') ?>

<?php if (!$pdvs): ?>
    <div class="cartao gs-vazio"><?= icone('pdv') ?><b>Nenhum ponto de venda ainda</b><span>Eles chegam na primeira sincronização.</span>
        <a class="botao" href="/config/sync">Sincronizar</a></div>
<?php else: ?>
<form method="post" action="/config/pdvs" class="pr" data-revisar="Salvar pontos de venda?">
    <?= csrf_campo() ?>
    <input type="hidden" name="pdvs_enviados" value="1">
    <?php foreach ($pdvs as $pdv): $nome = nome_exibir((string) $pdv['nome']); $no_app = (int) $pdv['ativo'] === 1; ?>
        <section class="cartao">
            <label class="cf-chave"><span><b><?= e($nome) ?></b>
                    <small>código <?= e((string) $pdv['externo_id']) ?> · <?= $n0($pdv['itens']) ?> itens · <?= $n0($pdv['vendas']) ?> vendas</small></span>
                <input type="checkbox" role="switch" name="pdvs[]" value="<?= (int) $pdv['id'] ?>" <?= $no_app ? 'checked' : '' ?>
                       data-campo="<?= e($nome) ?>" data-sim="conta no app" data-nao="fora do app" aria-label="<?= e($nome) ?> conta no app"></label>
            <p class="pr-selos"><span class="pr-selo <?= $no_app ? 'nt-ok' : 'nt-manual' ?>"><?= $no_app ? 'No app' : 'Fora do app' ?></span>
                <small class="gs-sub"><?= $pdv['atualizado_em'] ? 'sincronizado em ' . data_fmt($pdv['atualizado_em'], true) : 'nunca sincronizado' ?></small></p>
            <?php if (!$no_app): ?>
                <p class="cf-nota">As telas ignoram este PDV: catálogo, vendas, lucro e metas. O histórico continua guardado.
                    <?php if ($pdv['atualizado_em'] && strtotime($pdv['atualizado_em']) < strtotime('-7 days')): ?>O TouchPay não o atualiza desde <?= data_fmt($pdv['atualizado_em']) ?>. Se ele foi recadastrado com outro nome, <a href="/config/pdvs/unificar?de=<?= (int) $pdv['id'] ?>">unifique com o novo</a>. Se não é mais seu, deixe assim.
                    <?php else: ?>Se é seu, ligue a chave ao lado do nome.<?php endif; ?></p>
            <?php endif; ?>
            <label class="cf-rotulo">Inauguração
                <input type="date" name="inauguracao[<?= (int) $pdv['id'] ?>]" value="<?= e((string) ($pdv['inauguracao'] ?? '')) ?>"
                       data-campo="Inauguração de <?= e($nome) ?>" data-vazio="em branco (<?= data_fmt(custos_inicio_padrao()) ?>)"></label>
        </section>
    <?php endforeach; ?>
    <p class="gs-sub">Inauguração é o dia em que o ponto de venda passou a ser seu. Antes dela, ele não paga custo fixo e as vendas não entram no cálculo do Simples. Em branco vale <?= data_fmt(custos_inicio_padrao()) ?>.</p>
    <button type="submit" class="botao">Salvar pontos de venda</button>
</form>
<p class="cf-nota">O nome vem do TouchPay e aparece no app e nos relatórios. Para mudar, renomeie lá: a próxima sincronização traz o novo nome.</p>
<a class="gs-alerta" href="/config/pdvs/unificar"><?= icone('repor') ?><span><b>Unificar PDVs duplicados</b><br>Quando o TouchPay recadastrou o mesmo ponto de venda.</span><?= icone('seta-dir') ?></a>
<?php endif; ?>

<?php elseif ($aba === 'unificar'): ?>
<?= config_topo('Unificar PDVs', 'Dois cadastros do mesmo ponto de venda viram um', '/config/pdvs', 'Pontos de venda') ?>

<section class="cartao">
    <p class="gs-sub">Quando a máquina troca de dono, o TouchPay a cadastra de novo e o histórico fica partido em dois. Aqui as vendas do antigo passam para o que fica. Fique com o que ainda sincroniza.</p>
    <?php if (count($pdvs) < 2): ?>
        <p><b>Só há um ponto de venda.</b> Não há o que unificar.</p>
    <?php else: ?>
    <form method="get" action="/config/pdvs/unificar">
        <?php foreach (['de' => ['PDV que some', $de], 'para' => ['PDV que fica', $para]] as $k => [$rotulo, $atual]): ?>
            <label class="cf-rotulo"><?= $rotulo ?>
                <select name="<?= $k ?>" required>
                    <option value="">Escolha</option>
                    <?php foreach ($pdvs as $pdv): ?>
                        <option value="<?= (int) $pdv['id'] ?>" <?= $atual === (int) $pdv['id'] ? 'selected' : '' ?>><?= e(nome_exibir((string) $pdv['nome'])) ?> (código <?= e((string) $pdv['externo_id']) ?>)</option>
                    <?php endforeach; ?>
                </select></label>
        <?php endforeach; ?>
        <button type="submit" class="botao botao-alt">Ver o que vai acontecer</button>
    </form>
    <?php endif; ?>
</section>

<?php if ($previa): $some = nome_exibir((string) $previa['de']['nome']); $fica = nome_exibir((string) $previa['para']['nome']);
    $rotulos = static fn (array $chaves): string => implode(', ', array_map(static fn (string $c): string => mb_strtolower(config_campos()[$c][0] ?? $c), $chaves)); ?>
<section class="cartao cf-previa">
    <h2><?= e($some) ?> vira <?= e($fica) ?></h2>
    <ul>
        <li><b><?= $n0($previa['vendas']) ?> <?= $previa['vendas'] === 1 ? 'venda' : 'vendas' ?></b><?= $previa['vendas'] > 0 ? ' (' . moeda($previa['total']) . ', de ' . data_fmt($previa['primeira']) . ' a ' . data_fmt($previa['ultima']) . ')' : '' ?> passam para <?= e($fica) ?> e entram nos relatórios dele.</li>
        <?php if ($previa['itens'] > 0): ?><li><b><?= $n0($previa['itens']) ?> itens</b> de preço e estoque <?= $previa['itens_vao'] ? 'vão junto.' : 'do que some são descartados: valem os de ' . e($fica) . '.' ?></li><?php endif; ?>
        <li><b>Metas e taxas:</b> <?= $previa['herda'] ? 'vão junto ' . e($rotulos($previa['herda'])) . '.' : 'nenhuma vai junto.' ?>
            <?= $previa['descarta'] ? 'São perdidas ' . e($rotulos($previa['descarta'])) . ', porque ' . e($fica) . ' já tem as próprias.' : '' ?></li>
        <?php if ($previa['datadas'] > 0): ?><li><b><?= $previa['datadas'] ?> <?= $previa['datadas'] === 1 ? 'mudança de taxa com data' : 'mudanças de taxa com data' ?></b> de <?= e($some) ?> deixam de valer: não vão junto.</li><?php endif; ?>
        <li>O histórico do Repor e as promoções de <?= e($some) ?> não mudam de dono.</li>
    </ul>
    <?php if ((string) $previa['de']['atualizado_em'] > (string) $previa['para']['atualizado_em']): ?>
        <p class="gs-alerta"><?= icone('alerta') ?><span>Parece invertido: <?= e($some) ?> sincronizou mais recentemente que <?= e($fica) ?>.</span></p>
    <?php endif; ?>
    <?php if ((int) $previa['para']['ativo'] !== 1): ?>
        <p class="gs-alerta"><?= icone('alerta') ?><span><?= e($fica) ?> está fora do app: as vendas só aparecem se você ligá-lo.</span></p>
    <?php endif; ?>
    <form method="post" action="/config/pdvs/unificar">
        <?= csrf_campo() ?>
        <input type="hidden" name="de" value="<?= (int) $previa['de']['id'] ?>"><input type="hidden" name="para" value="<?= (int) $previa['para']['id'] ?>">
        <p><b>Não dá para desfazer.</b> O app não tem cópia de segurança para voltar atrás.</p>
        <label class="cf-rotulo">Para confirmar, digite <?= e($some) ?>
            <input type="text" name="confirma" required autocomplete="off" autocapitalize="words" data-digitar="<?= e(normalizar_texto((string) $previa['de']['nome'])) ?>"></label>
        <button type="submit" class="botao botao-perigo">Unificar de vez</button>
    </form>
</section>
<?php elseif ($de > 0 && $de === $para): ?>
    <p class="gs-alerta"><?= icone('alerta') ?><span>Escolha dois pontos de venda diferentes.</span></p>
<?php endif; ?>

<section class="cartao">
    <h2>Já unificados</h2>
    <?php if (!$unificados): ?><p class="gs-sub">Nenhuma unificação feita ainda.</p>
    <?php else: ?><ul class="cf-linhas"><?php foreach ($unificados as $x): ?>
        <li><b><?= e(nome_exibir((string) $x['nome'])) ?></b> (código <?= e((string) $x['externo_id']) ?>) virou <b><?= e(nome_exibir((string) $x['destino_nome'])) ?></b></li>
    <?php endforeach; ?></ul><?php endif; ?>
</section>

<?php elseif ($aba === 'metas'): ?>
<?= config_topo('Metas', 'Quanto faturar e lucrar por mês') ?>
<?php
$por_pdv = $pdv_taxas > 0;
$seletor('/config/metas');
$atual = static fn (string $k): ?float => $por_pdv ? $metas_pdv[$k] : ($metas_novas ? null : (float) $p[$k]);
?>
<?php if ($metas_novas && !$por_pdv): ?><p class="gs-alerta"><?= icone('alvo') ?><span><b>Primeiro passo:</b> diga quanto quer faturar e lucrar por mês. Zero também vale.</span></p><?php endif; ?>
<form method="post" action="/config/metas" class="cartao" data-revisar="Salvar metas <?= e($por_pdv ? 'de ' . $nomes[$pdv_taxas] : 'da empresa') ?>?">
    <h2><?= e($por_pdv ? $nomes[$pdv_taxas] : 'Empresa') ?></h2>
    <?= csrf_campo() ?>
    <?php if ($por_pdv): ?><input type="hidden" name="pdv_id" value="<?= $pdv_taxas ?>"><?php endif; ?>
    <?php foreach (['meta_faturamento' => 'receita', 'meta_lucro' => 'lucro'] as $k => $r):
        // Na empresa, o alvo em uso e a soma dos PDVs quando algum tem meta.
        $alvo = ($por_pdv ? (float) $metas_pdv[$k] : ($com_meta > 0 ? $soma[$k] : (float) $p[$k])) * $fracao; ?>
        <?php $campo($k, $atual($k) === null ? '' : $dec($atual($k)), 'sem meta', ['attr' => 'placeholder="sem meta"']); ?>
        <p class="cf-ajuda"><?= ucfirst($mes) ?> até hoje: <b><?= moeda($resultado = (float) $mes_atual[$r]) ?></b><?= $alvo > 0 ? ' · ' . $n0($resultado / $alvo * 100) . '% de ' . moeda($alvo) : '' ?><?= $fracao < 1 && $alvo > 0 ? ', proporcional aos dias abertos' : '' ?></p>
    <?php endforeach; ?>
    <p class="cf-ajuda"><?= $por_pdv ? 'Em branco, este PDV fica sem meta. Ele não herda a da empresa.' : 'Em branco ou zero, a empresa fica sem meta própria.' ?></p>
    <button type="submit" class="botao">Salvar metas</button>
</form>

<?php if ($nomes): ?>
<section class="cartao">
    <h2>Soma dos pontos de venda</h2>
    <?php if ($com_meta === 0): ?>
        <p class="gs-sub">Nenhum ponto de venda tem meta. Vale a da empresa.</p>
    <?php else: ?>
        <?php foreach (['meta_faturamento' => 'Faturamento', 'meta_lucro' => 'Lucro'] as $k => $rotulo): $dif = round($soma[$k] - (float) $p[$k], 2); ?>
            <p class="cf-confere <?= $dif == 0.0 ? 'cf-bate' : '' ?>"><span><?= $rotulo ?>: <b><?= moeda($soma[$k]) ?></b></span>
                <span><?= $dif == 0.0 ? '✓ confere com a empresa' : moeda(abs($dif)) . ($dif > 0 ? ' acima' : ' abaixo') . ' da empresa (' . moeda($p[$k]) . ')' ?></span></p>
        <?php endforeach; ?>
        <p class="cf-ajuda">Quando algum PDV tem meta, as telas usam esta soma, e a meta da empresa fica só como referência.</p>
    <?php endif; ?>
    <?php if (count($pdvs) > count($ativos)): ?><p class="cf-ajuda">PDV fora do app não aparece aqui nem entra na soma. <a href="/config/pdvs">Ver pontos de venda</a></p><?php endif; ?>
</section>
<?php endif; ?>
<p class="gs-sub">O progresso dia a dia está em <a href="/metas">Loja, Metas</a>.</p>

<?php else: /* taxas */ ?>
<?= config_topo('Taxas e custos', 'O que sai de cada venda e todo mês') ?>
<?php
// Cada container tem a sua energia, a sua internet e as vezes o seu
// condominio. O padrao vale para todos; o que for diferente num PDV fica
// gravado so nele.
$por_pdv = $pdv_taxas > 0;
$vazio = !$por_pdv && $taxas_novas;
$seletor('/config/taxas');
$grupos = [
    'Percentual do faturamento' => ['condominio_pct', 'franquia_pct'],
    'Maquininha'                => ['taxa_debito', 'taxa_credito', 'taxa_pix', 'taxa_voucher'],
    'Fixos por mês'             => ['fixo_energia', 'fixo_sistema', 'fixo_internet'],
] + ($por_pdv ? [] : ['Produto sem nota' => ['cmv_padrao_pct']]);
$datadas = custos_chaves_datadas();
$hoje = date('Y-m-d');
$quem = $por_pdv ? $nomes[$pdv_taxas] : 'empresa';
?>
<p class="cf-nota"><?php if ($por_pdv): ?><b>Só o que for diferente em <?= e($nomes[$pdv_taxas]) ?>.</b> O resto segue o padrão da empresa. Zero é um valor: quer dizer que não paga.
    <?php elseif ($vazio): ?><b>Primeiro passo:</b> preencha as suas taxas e os fixos do mês. Aqui, em branco conta como zero.
    <?php else: ?><b>Padrão da empresa.</b> Vale para todo ponto de venda que não tiver valor próprio. Se não paga um custo, escreva 0.<?php endif; ?></p>

<form method="post" action="/config/taxas" class="pr" data-revisar="Salvar taxas <?= e($por_pdv ? 'de ' . $nomes[$pdv_taxas] : 'da empresa') ?>?" data-previa="Lucro de <?= $mes ?> até hoje, <?= e($por_pdv ? $quem : 'na empresa') ?>">
    <?= csrf_campo() ?>
    <?php if ($por_pdv): ?><input type="hidden" name="pdv_id" value="<?= $pdv_taxas ?>"><?php endif; ?>
    <?php foreach ($grupos as $grupo => $chaves): ?>
        <section class="cartao">
            <h2><?= $grupo ?></h2>
            <div class="cf-grade">
            <?php foreach ($chaves as $k): $proprio = isset($overrides[$k]); ?>
                <div <?= $por_pdv ? 'class="cf-heranca" data-padrao="' . $dec((float) $p[$k]) . '"' : '' ?>>
                    <?php $campo($k, $vazio || ($por_pdv && !$proprio) ? '' : $dec((float) ($por_pdv ? $overrides[$k] : $p[$k])),
                        $por_pdv ? 'padrão da empresa, ' . config_valor($k, (float) $p[$k]) : 'em branco', [
                        'selo' => $por_pdv ? ' <small class="cf-selo' . ($proprio ? ' cf-proprio' : '') . '">' . ($proprio ? 'próprio' : 'padrão da empresa') . '</small>' : '',
                        'attr' => ($por_pdv ? 'placeholder="' . $dec((float) $p[$k]) . '"' : ($vazio ? '' : 'required')) . (in_array($k, $datadas, true) ? '' : ' data-sem-data'),
                    ]); ?>
                    <?php if ($por_pdv): ?><button type="button" class="vt-link" data-herdar hidden></button><?php endif; ?>
                </div>
            <?php endforeach; ?>
            </div>
            <?php if ($grupo === 'Maquininha'): ?><p class="cf-ajuda">Confira no app da maquininha: a taxa muda com o seu faturamento e com o fim de promoções.</p>
            <?php elseif ($grupo === 'Fixos por mês'): ?><p class="cf-ajuda">Por ponto de venda. O app soma os que estão no app.</p>
            <?php elseif ($grupo === 'Produto sem nota'): ?><p class="cf-ajuda">Quanto do preço de venda conta como custo quando não há nota de compra.</p><?php endif; ?>
        </section>
    <?php endforeach; ?>

    <fieldset class="cartao cf-quando">
        <legend>Quando a mudança vale</legend>
        <label><input type="radio" name="quando" value="corrigir" checked> <span><b>Corrigir o valor em uso</b><small>Meses passados que usavam esse valor também mudam.</small></span></label>
        <label><input type="radio" name="quando" value="data"> <span><b>A partir de uma data</b><small>As vendas de antes ficam com a taxa antiga. Só para percentuais e maquininha.</small></span></label>
        <label class="cf-rotulo" data-desde>Vale a partir de <input type="date" name="desde" value=""></label>
    </fieldset>
    <button type="submit" class="botao"><?= $por_pdv ? 'Salvar taxas deste PDV' : 'Salvar taxas da empresa' ?></button>
</form>

<section class="cartao">
    <h2>Mudanças com data</h2>
    <?php if (!$mudancas): ?>
        <p class="gs-sub">Nenhuma mudança <?= $por_pdv ? 'neste ponto de venda' : 'no padrão da empresa' ?>. Para programar uma, altere a taxa acima e escolha “A partir de uma data”.</p>
    <?php else: ?>
    <ul class="cf-linhas">
        <?php foreach (config_mudancas($mudancas, $hoje) as $m): $rotulo = config_campos()[$m['chave']][0] ?? $m['chave']; ?>
            <li class="cf-mudanca"><span><b><?= e($rotulo) ?>: <?= $dec((float) $m['valor']) ?>%</b>
                <small><?= ['valendo' => 'Já em vigor desde ', 'programada' => 'Programada para ', 'encerrada' => 'Valeu de '][$m['estado']] . data_fmt((string) $m['desde']) ?><?= $m['estado'] === 'encerrada' ? ' a ' . data_fmt($m['ate']) : '' ?></small></span>
                <form method="post" action="/config/taxas" data-perguntar="Apagar <?= e(mb_strtolower($rotulo)) ?> de <?= $dec((float) $m['valor']) ?>%?"
                      data-texto="<?= $m['estado'] === 'programada' ? 'A mudança não vai acontecer: segue valendo a taxa atual.' : 'As vendas desde ' . data_fmt((string) $m['desde']) . ($m['ate'] ? ' até ' . data_fmt($m['ate']) : '') . ' voltam à taxa anterior, e o lucro desses dias é recalculado.' ?>"
                      data-ok="Apagar" data-previa="Lucro de <?= $mes ?> até hoje, <?= e($por_pdv ? $quem : 'na empresa') ?>">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="excluir_vigencia" value="<?= (int) $m['id'] ?>">
                    <?php if ($por_pdv): ?><input type="hidden" name="pdv_id" value="<?= $pdv_taxas ?>"><?php endif; ?>
                    <button type="submit" class="link-perigo">Apagar</button>
                </form></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>

<?php if ($imposto): $ligado = custos_imposto_ativo(); $prox = $imposto['proximidade']; ?>
<section class="cartao">
    <form method="post" action="/config/taxas" data-perguntar="<?= $ligado ? 'Tirar o imposto da conta?' : 'Colocar o imposto na conta?' ?>"
          data-texto="Muda o lucro e as margens de todos os períodos e pontos de venda." data-ok="<?= $ligado ? 'Tirar' : 'Colocar' ?>" data-previa="Lucro de <?= $mes ?> até hoje, na empresa">
        <?= csrf_campo() ?>
        <input type="hidden" name="imposto_ativo" value="<?= $ligado ? '0' : '1' ?>">
        <div class="cf-chave"><span><b>Imposto (Simples Nacional)</b><small><?= $ligado ? 'Entra no lucro e nas margens.' : 'Fora da conta: lucro e margens estão sem o imposto.' ?></small></span>
            <button type="submit" class="cf-botao-chave" role="switch" aria-checked="<?= $ligado ? 'true' : 'false' ?>" aria-label="Considerar o imposto no lucro"></button></div>
    </form>
    <dl class="gs-conta">
        <div><dt><?= $imposto['anualizado'] ? 'Receita de 12 meses, estimada' : 'Receita de 12 meses' ?></dt><dd><?= moeda($imposto['rbt12']) ?></dd></div>
        <div><dt>Alíquota da faixa</dt><dd><?= $dec($imposto['faixa']['aliquota']) ?>%</dd></div>
        <div><dt>Alíquota que você paga</dt><dd><?= $dec($imposto['efetiva']) ?>%</dd></div>
    </dl>
    <?php if (!$prox['ultima_faixa']): ?>
        <p class="cf-ajuda">Faltam <?= moeda($prox['falta']) ?> de receita em 12 meses para a faixa de <?= $dec($prox['proxima_aliquota']) ?>%.<?= $prox['pct'] >= 85 ? ' <b>Está perto:</b> o imposto sobe se o ritmo continuar.' : '' ?></p>
    <?php endif; ?>
    <?= mais_inicio('Como é calculado', 'Esconder') ?>
        <p class="cf-ajuda">CNAE 4712-1/00, Anexo I do Simples. Sai do seu faturamento desde <?= data_fmt(custos_inicio_atividade()) ?> e é igual para todo ponto de venda, porque é apurado pelo CNPJ.
        <?php if ($imposto['anualizado']): ?>Com <?= (int) $imposto['meses'] ?> <?= (int) $imposto['meses'] === 1 ? 'mês' : 'meses' ?> de atividade, a regra do Simples projeta a receita para 12 meses. Por isso ela é maior do que o que entrou.<?php endif; ?></p>
    <?= mais_fim() ?>
</section>
<?php endif; ?>
<?php endif; ?>
</div>
<script src="/assets/config.js?v=1" defer></script>
