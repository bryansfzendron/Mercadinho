<?php
declare(strict_types=1);

// php testes/lojinha.php — o codigo Pix e as funcoes puras da lojinha.
define('APP', dirname(__DIR__) . '/app');
require APP . '/helpers.php';
require APP . '/lojinha.php';
require APP . '/lojinha_infinitepay.php';

$ok = 0; $falhou = 0;
function checar(string $nome, $obtido, $esperado): void
{
    global $ok, $falhou;
    if ($obtido === $esperado) { $ok++; return; }
    $falhou++;
    printf("FALHOU  %s\n   esperado: %s\n   obtido:   %s\n", $nome, var_export($esperado, true), var_export($obtido, true));
}

// CRC16-CCITT-FALSE: o valor de referencia de "123456789" e 29B1.
checar('crc referencia', pix_crc16('123456789'), '29B1');

// O exemplo do manual do BR Code do Banco Central: o codigo tem de sair
// identico, byte a byte, com o CRC dele (1D3D).
$bcb = '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***6304';
checar('crc do exemplo BCB', pix_crc16($bcb), '1D3D');
checar('codigo = exemplo BCB',
    pix_codigo('123e4567-e12b-12d1-a456-426655440000', 'Fulano de Tal', 'BRASILIA', 0, ''),
    $bcb . '1D3D');

// Com valor e txid: ponto decimal e campo 54 antes do 58.
$c = pix_codigo('+5511912345678', 'José da Conceição', 'São Paulo', 12.5, 'L1A2B3');
checar('valor com ponto', str_contains($c, '540512.50'), true);
checar('nome sem acento', str_contains($c, '5917Jose da Conceicao'), true);
checar('cidade sem acento', str_contains($c, '6009Sao Paulo'), true);
checar('txid', str_contains($c, '62100506L1A2B3'), true);
checar('crc confere', substr($c, -4), pix_crc16(substr($c, 0, -4)));
checar('nome corta em 25', pix_ascii('Uma Pessoa Com Nome Muito Comprido Mesmo', 25), 'Uma Pessoa Com Nome Muito');

// Chave Pix pelo tipo escolhido
checar('chave cpf', pix_chave_normalizada('cpf', '123.456.789-09'), '12345678909');
checar('chave cnpj', pix_chave_normalizada('cpf', '12.345.678/0001-95'), '12345678000195');
checar('chave cpf curta', pix_chave_normalizada('cpf', '1234'), null);
checar('chave celular', pix_chave_normalizada('celular', '(11) 91234-5678'), '+5511912345678');
checar('chave celular com 55', pix_chave_normalizada('celular', '+55 11 91234-5678'), '+5511912345678');
checar('chave email', pix_chave_normalizada('email', ' Fulano@Exemplo.com '), 'fulano@exemplo.com');
checar('chave email ruim', pix_chave_normalizada('email', 'fulano@'), null);
checar('chave aleatoria', pix_chave_normalizada('aleatoria', '123E4567-E12B-12D1-A456-426655440000'), '123e4567-e12b-12d1-a456-426655440000');
checar('chave aleatoria ruim', pix_chave_normalizada('aleatoria', 'abc'), null);
checar('tipo desconhecido', pix_chave_normalizada('outro', '123'), null);

// Entrar de novo pelo nome
checar('mesmo nome', lojinha_mesmo_nome('joao', 'João Silva'), true);
checar('nome completo', lojinha_mesmo_nome('João da Silva', 'Joao Silva'), true);
checar('outro nome', lojinha_mesmo_nome('Maria', 'João Silva'), false);
checar('nome vazio', lojinha_mesmo_nome('  ', 'João Silva'), false);

// WhatsApp
checar('zap com mascara', lojinha_whatsapp('(11) 91234-5678'), '5511912345678');
checar('zap fixo', lojinha_whatsapp('1133334444'), '551133334444');
checar('zap ja com 55', lojinha_whatsapp('+55 11 91234-5678'), '5511912345678');
checar('zap curto', lojinha_whatsapp('91234-5678'), null);

// Quantidades do formulario
checar('qtds validas', lojinha_qtds(['3' => '2', '4' => '0', '5' => '-1', '6' => 'x', '7' => '51', '0' => '1', '8' => '50']), [3 => 2, 8 => 50]);
checar('qtds lixo', lojinha_qtds('nao e array'), []);

// InfinitePay
checar('email', lojinha_email(' Ana@Exemplo.com '), 'ana@exemplo.com');
checar('email ruim', lojinha_email('ana@'), null);
checar('email lixo', lojinha_email(['x']), null);
checar('tag com cifrao', lojinha_ip_tag(' $minha-loja '), 'minha-loja');
checar('tag com espaco', lojinha_ip_tag('minha loja'), null);
checar('link deles', lojinha_ip_link(['ok' => true, 'url' => 'https://checkout.infinitepay.com.br/x?lenc=1']), 'https://checkout.infinitepay.com.br/x?lenc=1');
checar('link de fora', lojinha_ip_link(['url' => 'https://infinitepay.io.golpe.com/x']), null);
checar('link parecido', lojinha_ip_link(['url' => 'https://golpeinfinitepay.io/x']), null);
$pg = ['success' => true, 'paid' => true, 'amount' => 1500, 'paid_amount' => 1500];
checar('pago', lojinha_ip_confere($pg, 1500), true);
checar('pago parcelado', lojinha_ip_confere(['paid_amount' => 1610] + $pg, 1500), true);
checar('valor original diferente', lojinha_ip_confere(['amount' => 100] + $pg, 1500), false);
checar('nao pago', lojinha_ip_confere(['paid' => false] + $pg, 1500), false);
checar('sem resposta', lojinha_ip_confere([], 1500), false);
checar('centavos', lojinha_ip_itens([['descricao' => 'Tubaina', 'qtd' => 3, 'preco' => '3.40'], ['descricao' => 'Agua', 'qtd' => 1, 'preco' => 2.5]])['centavos'], 1270);

// Nome e categoria na vitrine
foreach (['BATATA PRINGLES ORIGINAL 104G' => 'Batata Pringles Original 104g', 'H2O 500ML LIMONETO' => 'H2O 500ml Limoneto',
    'REFRIGERANTE PEPSI BLACK LT 350ML' => 'Refrigerante Pepsi Black LT 350ml', "CHOCOLATE/HERSHEY'S OVOMALTINE 77G" => "Chocolate/Hershey's Ovomaltine 77g",
    'ENERGÉTICO MONSTER 473ML' => 'Energético Monster 473ml', 'CHOCOLATE LACTA SONHO DE VALSA 98G' => 'Chocolate Lacta Sonho de Valsa 98g',
    'ÁGUA 1,5L' => 'Água 1,5L', 'YoPRO Bebida Láctea UHT 250ml' => 'YoPRO Bebida Láctea UHT 250ml'] as $de => $para) {
    checar($de, lojinha_nome($de), $para);
}
checar('categorias', array_map('lojinha_categoria', ['BEBIDAS 1', 'SALGADINHOS e APERITIVOS', 'CHOCOLATES DOCES GULOSEIMAS 1', 'MERCEARIA', '', null]),
    ['Bebidas', 'Snacks', 'Doces', 'Mercearia', '', '']);

// Nada inteiro na tela
checar('telefone mascarado', [lojinha_fone('5511999990000'), lojinha_fone('5511999990000', false), lojinha_fone('551133334444')], ['(11) •••••-0000', '(11) 99999-0000', '(11) ••••-4444']);
checar('chave mascarada', [lojinha_mascarar('fulano@x.com'), lojinha_mascarar('12345678901'), lojinha_mascarar('abc'), lojinha_mascarar('')], ['f•••@x.com', '••••901', '••••c', '']);
checar('repetidos por codigo com zero na frente ou por nome', lojinha_repetidos([
    ['id' => 1, 'descricao' => 'COOKIE X', 'eans' => '0040141837028'], ['id' => 2, 'descricao' => 'Outro nome', 'eans' => '040141837028'],
    ['id' => 3, 'descricao' => 'Suco', 'eans' => null], ['id' => 4, 'descricao' => 'SUCO', 'eans' => ''], ['id' => 5, 'descricao' => 'Bis', 'eans' => '789']]), [2 => 1, 4 => 3]);
checar('qr 33x33, sem buraco', [count(qr_matriz('https://x.com/empresa')), in_array(null, array_merge(...qr_matriz('https://x.com/empresa')), true)], [33, false]);
checar('qr longo demais', qr_matriz(str_repeat('a', 79)), null);

// Foto do produto: vira WebP de ate 600 px; o que nao e imagem e recusado
if (function_exists('imagewebp')) {
    $tmp = tempnam(sys_get_temp_dir(), 'lj');
    $g = imagecreatetruecolor(1200, 800);
    imagejpeg($g, $tmp);
    $t = getimagesizefromstring((string) lojinha_foto_webp($tmp));
    checar('foto reduzida', [$t[0], $t[1], $t['mime']], [600, 400, 'image/webp']);
    // O mesmo JPEG com EXIF "girar 90 graus" (Orientation 6) tem de sair em pe.
    $exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0";
    $jpg = file_get_contents($tmp);
    file_put_contents($tmp, substr($jpg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpg, 2));
    $t = getimagesizefromstring((string) lojinha_foto_webp($tmp));
    checar('foto em pe', [$t[0], $t[1]], [400, 600]);
    file_put_contents($tmp, '<?php echo 1;');
    checar('foto que nao e imagem', lojinha_foto_webp($tmp), null);
    unlink($tmp);
}

echo $falhou ? "\n$falhou falha(s), $ok ok\n" : "OK ($ok checagens)\n";
exit($falhou ? 1 : 0);
