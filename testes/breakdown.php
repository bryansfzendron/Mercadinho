<?php
declare(strict_types=1);

/*
 * O plano diario da meta.
 *
 * A versao anterior somava o deficit em cima da meta base e realimentava o
 * resultado no dia seguinte: com R$ 3.000 de meta e nada vendido, a meta
 * acumulada terminava em R$ 46.500 e o dia 30 pedia R$ 23.300. Estes testes
 * travam as duas propriedades que impedem isso de voltar:
 *
 *  1. a meta acumulada e a linha reta e SEMPRE fecha na meta do mes;
 *  2. a meta do dia e o que falta dividido pelos dias que restam — sobe
 *     quando se fica para tras, cai quando se adianta, e nunca compoe.
 *
 * Nada aqui toca o MySQL: vendas_relatorio() e substituida por um stub.
 */

define('APP', dirname(__DIR__) . '/app');
require APP . '/helpers.php';

date_default_timezone_set('America/Sao_Paulo');

/**
 * Stub do relatorio: devolve a receita por dia que cada caso montar. A
 * contribuicao e uma fatia fixa da receita e o fixo da janela vem pronto,
 * que e o que a tabela de lucro precisa.
 */
function vendas_relatorio(array $f): array
{
    $linhas = [];
    foreach ($GLOBALS['por_dia'] ?? [] as $dia => $valor) {
        if ($dia > $f['ate']) {
            continue;
        }
        $linhas[] = ['grupo' => $dia, 'receita' => $valor,
                     'contribuicao' => $valor * ($GLOBALS['contribui'] ?? 1.0)];
    }
    return ['linhas' => $linhas, 'resultado' => ['fixos' => $GLOBALS['fixos'] ?? 0.0]];
}

require APP . '/custos.php';
require APP . '/metas.php';

$ok = 0; $falhou = 0;
function checar(string $nome, $obtido, $esperado): void
{
    global $ok, $falhou;
    if ($obtido === $esperado) { $ok++; return; }
    $falhou++;
    printf("FALHOU  %s\n   esperado: %s\n   obtido:   %s\n",
        $nome, var_export($esperado, true), var_export($obtido, true));
}
function quase(string $nome, float $obtido, float $esperado, float $tol = 0.01): void
{
    global $ok, $falhou;
    if (abs($obtido - $esperado) <= $tol) { $ok++; return; }
    $falhou++;
    printf("FALHOU  %s\n   esperado: ~%.2f\n   obtido:   %.2f\n", $nome, $esperado, $obtido);
}

/** Receita igual em todos os dias de setembro. */
function vendeu(float $por_dia, int $ate_dia = 30): void
{
    $GLOBALS['por_dia'] = [];
    for ($d = 1; $d <= $ate_dia; $d++) {
        $GLOBALS['por_dia'][sprintf('2026-09-%02d', $d)] = $por_dia;
    }
}

// -------------------------------------------------- mes inteiro sem vender
$GLOBALS['por_dia'] = [];
$b = metas_breakdown_diario(3000.0, 0.0, '2026-09-01', '2026-09-30');
checar('a tabela cobre o mes inteiro', count($b['diario']), 30);
quase('meta diaria base', $b['resumo']['meta_diaria_base'], 100.0);
quase('a linha reta fecha na meta do mes', end($b['diario'])['acum_meta'], 3000.0);
quase('meta do dia 1', $b['diario'][0]['meta_dia'], 100.0);
// Sem vender nada, o ultimo dia pede tudo o que falta — e nao mais do que isso.
quase('o ultimo dia pede o que falta, nao mais', $b['diario'][29]['meta_dia'], 3000.0);
checar('nenhuma meta do dia passa da meta do mes',
    count(array_filter($b['diario'], static fn($l) => $l['meta_dia'] > 3000.01)), 0);

// ------------------------------------------------ vendeu a meta todo dia
vendeu(100.0);
$b = metas_breakdown_diario(3000.0, 3000.0, '2026-09-01', '2026-09-30');
quase('acumulado bate com a meta', end($b['diario'])['acum_real'], 3000.0);
quase('sem diferenca no fim', end($b['diario'])['diff_acum'], 0.0);
checar('a meta do dia nao muda quando se esta em dia',
    count(array_filter($b['diario'], static fn($l) => abs($l['meta_dia'] - 100.0) > 0.01)), 0);

// ------------------------------------------------------------- superavit
// Adiantando, a meta dos dias seguintes tem que CAIR — a versao anterior so
// sabia subir, embora o texto da tela prometesse os dois.
vendeu(200.0);
$b = metas_breakdown_diario(3000.0, 6000.0, '2026-09-01', '2026-09-30');
$menor = $b['diario'][10]['meta_dia'] < $b['diario'][0]['meta_dia'];
checar('adiantado, a meta do dia cai', $menor, true);
quase('batida a meta, o dia nao pede mais nada', $b['diario'][29]['meta_dia'], 0.0);
quase('a linha reta continua fechando na meta', end($b['diario'])['acum_meta'], 3000.0);

// --------------------------------------------------------------- deficit
// Metade da meta nos 5 primeiros dias: a meta do dia sobe, mas suave.
$GLOBALS['por_dia'] = [];
for ($d = 1; $d <= 5; $d++) {
    $GLOBALS['por_dia'][sprintf('2026-09-%02d', $d)] = 50.0;
}
$b = metas_breakdown_diario(3000.0, 250.0, '2026-09-01', '2026-09-10');
quase('base nao muda com a janela', $b['resumo']['meta_diaria_base'], 100.0);
quase('linha reta no dia 10', $b['diario'][9]['acum_meta'], 1000.0);
quase('realizado acumulado no dia 10', $b['diario'][9]['acum_real'], 250.0);
quase('atras da linha em 750', $b['diario'][9]['diff_acum'], -750.0);
// (3000 - 250) / 21 dias restantes = 130,95
quase('meta do dia 10 sobe pouco', $b['diario'][9]['meta_dia'], 130.95);

// ------------------------------------------------------- dias e rotulos
$b = metas_breakdown_diario(3000.0, 250.0, '2026-09-01', '2026-09-10');
checar('fevereiro tem 28 dias',
    count(metas_breakdown_diario(100.0, 0.0, '2026-02-01', '2026-02-28')['diario']), 28);
checar('o dia traz a data cheia', $b['diario'][0]['data'], '2026-09-01');
checar('dia passado nao e futuro', [$b['diario'][0]['passado'], $b['diario'][0]['futuro']], [true, false]);

// ------------------------------------------------------------- sem meta
$GLOBALS['por_dia'] = [];
$b = metas_breakdown_diario(0.0, 0.0, '2026-09-01', '2026-09-30');
quase('sem meta, a base e zero', $b['resumo']['meta_diaria_base'], 0.0);
quase('sem meta, nada falta', $b['resumo']['falta'], 0.0);
checar('sem meta, nenhum dia pede nada',
    count(array_filter($b['diario'], static fn($l) => $l['meta_dia'] > 0.0)), 0);

// Ja vendeu mais do que a meta: nao pode faltar valor negativo.
vendeu(500.0);
$b = metas_breakdown_diario(3000.0, 15000.0, '2026-09-01', '2026-09-30');
quase('meta estourada nao vira falta negativa', $b['resumo']['falta'], 0.0);
quase('nem meta do dia negativa', $b['diario'][29]['meta_dia'], 0.0);

// ------------------------------------------- qual meta vale no filtro
// As metas ficam na mesma tabela das taxas e usam o mesmo mecanismo por PDV,
// mas o campo vazio quer dizer outra coisa: taxa em branco HERDA o padrao,
// meta em branco deixa o PDV SEM meta. Herdar faria cada container ter de
// bater sozinho o alvo da empresa.
$empresa  = ['meta_faturamento' => 30000.0, 'meta_lucro' => 6000.0];
$semNada  = ['meta_faturamento' => null,    'meta_lucro' => null];
$soFat    = ['meta_faturamento' => 12000.0, 'meta_lucro' => null];

// Sem PDV escolhido: a meta da empresa, com todos somados.
checar('todos os PDVs usam a meta da empresa',
    metas_alvos(0, $empresa, $semNada)['faturamento'], 30000.0);
checar('e o lucro tambem', metas_alvos(0, $empresa, $semNada)['lucro'], 6000.0);
checar('a meta da empresa nao e "propria" de ninguem',
    metas_alvos(0, $empresa, $semNada)['propria'], false);

// Sem PDV escolhido e com metas por PDV: elas se somam.
$doisPdvs = [['meta_faturamento' => 12000.0, 'meta_lucro' => 2500.0], ['meta_faturamento' => 8000.0]];
checar('todos soma o faturamento dos PDVs', metas_alvos(0, $empresa, $semNada, $doisPdvs)['faturamento'], 20000.0);
checar('e o lucro', metas_alvos(0, $empresa, $semNada, $doisPdvs)['lucro'], 2500.0);

// Com PDV escolhido: a meta dele, nunca a da empresa.
checar('o PDV usa a meta dele',
    metas_alvos(7, $empresa, ['meta_faturamento' => 12000.0, 'meta_lucro' => 2500.0])['faturamento'],
    12000.0);
// O erro que isto existe para impedir: o container medido contra o alvo do
// conjunto. Com 30 mil de meta da empresa, dois containers apareceriam os
// dois em 50% num mes em que a empresa bateu exatamente o alvo.
checar('PDV sem meta NAO herda a da empresa',
    metas_alvos(7, $empresa, $semNada)['faturamento'], 0.0);
checar('nem no lucro', metas_alvos(7, $empresa, $semNada)['lucro'], 0.0);
checar('e a tela sabe que ele nao tem meta',
    metas_alvos(7, $empresa, $semNada)['propria'], false);

// Meta pela metade: faturamento definido, lucro nao. O que tem vale; o que
// falta fica sem alvo, e nao com o alvo da empresa.
checar('meta so de faturamento vale', metas_alvos(7, $empresa, $soFat)['faturamento'], 12000.0);
checar('e o lucro fica sem alvo', metas_alvos(7, $empresa, $soFat)['lucro'], 0.0);
checar('mas o PDV conta como tendo meta', metas_alvos(7, $empresa, $soFat)['propria'], true);

// Zero digitado e uma decisao ("desliguei a meta deste PDV"), diferente de
// nunca ter definido — para a barra da tela as duas dao no mesmo, mas a
// mensagem que aparece nao e a mesma.
$zerado = ['meta_faturamento' => 0.0, 'meta_lucro' => 0.0];
checar('zero e meta desligada, nao ausencia', metas_alvos(7, $empresa, $zerado)['propria'], true);
checar('e o alvo dela e zero', metas_alvos(7, $empresa, $zerado)['faturamento'], 0.0);

// Empresa sem meta nenhuma nao quebra a tela.
checar('empresa sem meta devolve zero', metas_alvos(0, [], $semNada)['faturamento'], 0.0);


// Um "por dia" so na tela, contando hoje.
$sit = static fn (float $r, float $m, int $dia, int $mes = 31, bool $corre = true): array => meta_situacao(meta_progresso($r, $m, $dia, $mes), $dia, $mes, $corre);
quase('dia 30 de 31: falta dividido por 2', $sit(27000.0, 29000.0, 30)['necessario'], 1000.0);
quase('ultimo dia: tudo hoje', $sit(27000.0, 29000.0, 31)['necessario'], 2000.0);
checar('batida nao pede nada por dia', [$sit(30000.0, 29000.0, 30)['necessario'], $sit(30000.0, 29000.0, 30)['estado']], [null, 'batida']);
checar('mes fechado nao pede nada por dia', [$sit(1.0, 2.0, 31, 31, false)['necessario'], $sit(1.0, 2.0, 31, 31, false)['estado']], [null, 'perdida']);
checar('sem meta', [$sit(100.0, 0.0, 10)['necessario'], $sit(100.0, 0.0, 10)['estado']], [null, 'sem']);
quase('contra o plano', $sit(900.0, 3000.0, 10, 30)['contra'], -100.0);
checar('no ritmo e o mesmo criterio da projecao', [$sit(1000.0, 3000.0, 10, 30)['estado'], $sit(999.0, 3000.0, 10, 30)['estado']], ['ritmo', 'atras']);

// ------------------------------------------------ PDV inaugurado no meio do mes
$ab = metas_abertura('2026-09-16', '2026-09-20');
quase('abriu dia 16 de 30: metade do mes', $ab['fracao'], 15 / 30);
checar('15 dias no mes', $ab['no_mes'], 15);
checar('5 dias corridos desde que abriu', $ab['corridos'], 5);
quase('abriu antes: mes inteiro', metas_abertura('2026-08-01', '2026-09-20')['fracao'], 1.0);
$b = metas_breakdown_diario(1500.0, 0.0, '2026-09-01', '2026-09-30', null, '2026-09-16');
quase('antes de abrir nao ha meta do dia', $b['diario'][0]['meta_dia'], 0.0);
quase('meta diaria so nos dias abertos', $b['resumo']['meta_diaria_base'], 100.0);
quase('a linha reta fecha na meta proporcional', end($b['diario'])['acum_meta'], 1500.0);

// ------------------------------------------------ a tabela de lucro e de lucro
// Antes ela somava a receita: com R$ 1.000 por dia, o "real acumulado" do
// lucro chegava a R$ 31.000 no dia 31, longe do lucro do cartao.
$GLOBALS['por_dia'] = [];
for ($d = 1; $d <= 31; $d++) {
    $GLOBALS['por_dia'][sprintf('2026-10-%02d', $d)] = 1000.0;
}
$GLOBALS['contribui'] = 0.30;
$GLOBALS['fixos'] = 449.0;
$b = metas_breakdown_diario(12000.0, 8851.0, '2026-10-01', '2026-10-31', null, null, true);
quase('lucro do dia e contribuicao menos o fixo do dia', $b['diario'][0]['realizado_dia'], 300.0 - 449.0 / 31);
quase('no dia 31 o lucro acumulado bate com o cartao', end($b['diario'])['acum_real'], 9300.0 - 449.0);
quase('a meta do dia de lucro segue o que falta de lucro',
    $b['diario'][9]['meta_dia'], (12000.0 - 9 * (300.0 - 449.0 / 31)) / 22);
// Faturamento continua contando a receita.
$b = metas_breakdown_diario(31000.0, 31000.0, '2026-10-01', '2026-10-31');
quase('a tabela de faturamento segue na receita', end($b['diario'])['acum_real'], 31000.0);
// Meio do mes: o fixo da janela se reparte so pelos dias que ja correram.
$b = metas_breakdown_diario(12000.0, 0.0, '2026-10-01', '2026-10-15', null, null, true);
quase('no meio do mes o fixo fica nos dias corridos', $b['diario'][14]['acum_real'], 15 * 300.0 - 449.0);
quase('dia que nao chegou nao paga fixo', $b['diario'][20]['realizado_dia'], 0.0);
unset($GLOBALS['contribui'], $GLOBALS['fixos']);

printf("\n%d passaram, %d falharam\n", $ok, $falhou);
exit($falhou > 0 ? 1 : 0);
