<?php
/**
 * A tela Margens: um registro por produto e faixas que somam o total. So funcoes puras.
 *
 *   php testes/margens.php
 */
require __DIR__ . '/../app/bootstrap.php';

$ok = 0;
$falhou = 0;
function checar(string $nome, $obtido, $esperado): void
{
    global $ok, $falhou;
    if ($obtido === $esperado) {
        $ok++;
        return;
    }
    $falhou++;
    echo "FALHOU  $nome\n   esperado: " . var_export($esperado, true) . "\n   obtido:   " . var_export($obtido, true) . "\n";
}

$min = ['pct_variavel' => 9.0, 'pct_fixo' => 5.0, 'prejuizo' => 1.10, 'operacao' => 1.16, 'alerta' => 1.40];
checar('os cortes pertencem a faixa de cima', array_map(static fn (float $f): string => margem_faixa($f, $min), [1.09, 1.10, 1.16, 1.40, 2.0]),
    ['prejuizo', 'aperto', 'alerta', 'saudavel', 'saudavel']);
checar('sem custo nao tem faixa', margem_faixa(null, $min), 'sem_custo');
checar('cortes escritos', array_column(margem_faixas($min), 1), ['< 1,10×', '1,10–1,16×', '1,16–1,40×', '≥ 1,40×']);
checar('alerta abaixo do aperto some', array_keys(margem_faixas(['alerta' => 1.12] + $min)), ['prejuizo', 'aperto', 'saudavel']);
checar('e ninguem cai nele', margem_faixa(1.17, ['alerta' => 1.12] + $min), 'saudavel');
checar('sem faturamento nao ha aperto', array_keys(margem_faixas(['operacao' => null] + $min)), ['prejuizo', 'alerta', 'saudavel']);

$l = static fn (string $chave, int $pdv, float $venda, ?float $custo, array $mais = []): array => $mais + ['chave' => $chave, 'pdv_id' => $pdv, 'pdv_nome' => 'PDV ' . $pdv,
    'descricao' => 'PRODUTO ' . $chave, 'ean' => $chave, 'codigo' => null, 'categoria' => 'X', 'venda' => (string) $venda, 'estoque' => '2.000', 'produto_id' => 1,
    'externo_id' => (int) $chave, 'imagem' => null, 'validade' => null, 'custo' => $custo] + custo_diagnostico($venda, $custo, $min);
$linhas = [$l('10', 1, 10, 5), $l('10', 2, 6.5, 5, ['estoque' => '0.000', 'validade' => '2027-01-05']), $l('11', 1, 5, 5), $l('12', 1, 10, 5), $l('13', 1, 4, null), $l('14', 1, 4, null)];
$p = margens_agrupar($linhas, ['1-10' => '3', '2-10' => '4', '1-13' => '2'], $min, ['14' => '2026-12-01']);
$c = margens_contagem($p);
checar('um por produto', count($p), 5);
checar('as faixas somam o total', array_sum($c), count($p));
checar('cada um na sua', [$c['prejuizo'], $c['aperto'], $c['alerta'], $c['saudavel'], $c['sem_custo'], $c['ignorado']], [1, 0, 1, 1, 1, 1]);
checar('vale o pior mercadinho', [$p['10']['faixa'], $p['10']['fator']], ['alerta', 1.3]);
checar('estoque, giro e validade juntos', [$p['10']['estoque'], $p['10']['vendidos'], $p['10']['validade']], [2.0, 7.0, '2027-01-05']);
checar('impacto: o que falta ate o alerta x giro', round($p['10']['impacto'], 2), 2.0);   // (7,00 - 6,50) x 4
checar('quem passa do alerta nao tem impacto', $p['12']['impacto'], 0.0);
checar('menor fator primeiro, sem custo por ultimo', array_slice(array_column(margens_ordenar($p, 'fator'), 'chave'), 0, 3), ['11', '10', '12']);
checar('maior impacto primeiro', margens_ordenar($p, 'impacto')[0]['chave'], '10');
$s = margens_saude($p);
checar('margem ponderada pelo que vendeu', round($s['margem'], 2), round((5 * 3 + 1.5 * 4) / (10 * 3 + 6.5 * 4) * 100, 2));
checar('venda sem custo a parte', $s['sem_custo'], 8.0);
checar('sem venda nao inventa margem', margens_saude([])['margem'], null);

echo $falhou ? "\n$falhou falha(s), $ok ok\n" : "$ok ok\n";
exit($falhou ? 1 : 0);
