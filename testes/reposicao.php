<?php
/**
 * A fila do Repor e o historico agrupado: so as funcoes puras, sem banco.
 *
 *   php testes/reposicao.php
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

$l = static fn (int $id, int $pdv, $estoque, $nec, $cri, array $mais = []): array => $mais + [
    'externo_produto_id' => $id, 'ean' => '789000000' . $id, 'codigo' => 'c' . $id, 'descricao' => 'PRODUTO ' . $id,
    'imagem' => null, 'preco_venda' => '5.00', 'estoque' => $estoque, 'minimo' => $cri, 'necessaria' => $nec,
    'validade' => '2027-01-01', 'pdv_id' => $pdv, 'pdv' => $pdv === 3 ? 'RESIDENCIAL ITALIA' : 'MIRANTE'];

$fila = reposicao_fila([
    $l(100, 3, '4.000', '6.000', '1.000'),   // abaixo do necessario
    $l(101, 3, '2.000', '6.000', '2.000'),   // no critico
    $l(102, 3, '0.000', '3.000', '1.000'),   // zerado, sem venda
    $l(103, 3, '0.000', '2.000', '1.000'),   // zerado, vendeu
    $l(104, 3, '0.000', '9.000', '1.000'),   // zerado, sem venda, falta mais
    $l(105, 3, '6.000', '6.000', '1.000'),   // no necessario: nao falta
    $l(106, 3, '0.000', '0.000', '0.000'),   // nada pedido: nao falta
    $l(107, 3, '0.000', null, '1.000'),      // necessaria nao lida: nao inventa
    $l(108, 3, '-2.000', '3.000', '1.000'),  // negativo conta como zerado
    $l(102, 5, '7.000', '3.000', '1.000'),
], ['3-103' => '12.000', '3-101' => '1']);
checar('ordem: urgencia, venda, falta', array_column($fila, 'codigo'),
    ['789000000103', '789000000104', '789000000102', '789000000108', '789000000101', '789000000100']);
checar('urgencias', array_column($fila, 'urgencia'), ['zerado', 'zerado', 'zerado', 'zerado', 'critico', 'necessario']);
checar('falta = necessario - estoque; negativo nao pede a mais', array_column($fila, 'falta'), [2, 9, 3, 3, 4, 2]);
checar('os outros PDVs vao junto', $fila[2]['outros'], [['pdv' => 'Mirante', 'estoque' => 7.0]]);
checar('validade de zerado e de lote que ja saiu', [$fila[0]['validade'], $fila[4]['validade']], [null, '2027-01-01']);
checar('sem linhas', reposicao_fila([], []), []);

$g = static fn (int $pdv, string $campo, $de, $para, string $quando, array $mais = []): array => $mais + [
    'produto_externo_id' => 9, 'ean' => '789', 'descricao' => 'AGUA', 'usuario_id' => 1, 'usuario' => 'Ana', 'ok' => 1,
    'erro' => null, 'acao' => 'alterar', 'campo' => $campo, 'de' => $de, 'para' => $para, 'criado_em' => $quando,
    'pdv' => $pdv === 3 ? 'RESIDENCIAL ITALIA' : 'MIRANTE'];
$log = planograma_log_agrupar([
    $g(5, 'preco', '5.00', '6.00', '2026-12-30 10:01:00'),
    $g(3, 'estoque', '4', '10', '2026-12-30 10:00:30'),
    $g(3, 'estoque', '0', '4', '2026-12-30 10:00:10'),
    $g(3, 'preco', '5.00', '6.00', '2026-12-30 10:00:00'),
    $g(3, 'preco', '4.00', '5.00', '2026-12-29 10:00:00'),
    $g(3, 'preco', '4.00', '5.00', '2026-12-29 10:00:00', ['ok' => 0, 'erro' => 'recusou']),
]);
checar('um registro por acao, nao por linha', count($log), 3);
checar('os PDVs do registro', array_values($log[0]['pdvs']), ['Mirante', 'Italia']);
checar('frases: igual em todos sai uma vez; mexeu duas vezes junta as pontas', planograma_log_frases($log[0]),
    ['Preço R$ 5,00 → R$ 6,00', 'Estoque Italia 0 → 10']);
checar('falha nao se mistura com o que gravou', [$log[1]['ok'], $log[2]['ok'], $log[2]['erro']], [true, false, 'recusou']);
checar('entrou no planograma', planograma_log_frases(planograma_log_agrupar([
    $g(3, 'x', null, null, '2026-12-30 10:00:00', ['acao' => 'incluir', 'campo' => null])])[0]), ['Entrou no planograma']);

echo "\n$ok passaram, $falhou falharam\n";
exit($falhou ? 1 : 0);
