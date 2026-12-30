<?php /** @var string $conteudo @var string $titulo */
$usuario = usuario_atual();
$rota    = rota_atual();
$flashes = flash_pegar();
$bipe_notas = $rota === '/bipar' && ($_GET['de'] ?? '') === 'notas'; // acende de onde se veio
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php $vitrine = str_starts_with($rota, '/empresa'); // quem compra: tema claro proprio ?>
<?php $inicio = $usuario && $rota === '/';
      // As telas de gestao que ja usam o mesmo tema claro.
      $gestao = $inicio || ($usuario && preg_match('#^/((produtos|notas)(/\d+)?|config(/.*)?|loja|catalogo(/\d+)?|escanear|bipar|manual|sem-planograma|promocoes|promocao/\d+/\d+|margens|vendas(/transacoes)?|metas|lojinha(/.*)?|planograma(/.*)?)$#', $rota)); ?>
<meta name="theme-color" content="<?= $vitrine || $gestao ? '#fff8f0' : '#071c3d' ?>">
<title><?= e($titulo) ?> · Alpha Market</title>
<?php // O puxar-para-atualizar pede a sincronizacao por POST, e toda rota que
      // grava exige o token. So sai para quem esta logado. ?>
<?php if ($usuario): ?><meta name="csrf" content="<?= e(csrf_token()) ?>">
<?php endif; ?>
<?php // Quem compra na lojinha e salva na tela inicial nao pode cair no login do app. ?>
<?php if (!str_starts_with($rota, '/empresa')): ?><link rel="manifest" href="/manifest.json">
<?php endif; ?>
<link rel="icon" type="image/png" href="/assets/favicon.png">
<?php // No iPhone, "Adicionar a Tela de Inicio" usa este icone, nao o do manifest. ?>
<link rel="apple-touch-icon" href="/assets/icone-apple.png">
<meta name="apple-mobile-web-app-title" content="Alpha Market">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="<?= $vitrine || $gestao ? 'default' : 'black-translucent' ?>">
<link rel="stylesheet" href="/assets/app.css?v=87">
<?php if ($vitrine || $gestao): ?><link rel="stylesheet" href="/assets/vitrine.css?v=2">
<?php endif; ?>
<?php if ($gestao): ?><link rel="stylesheet" href="/assets/gestao.css?v=13">
<?php endif; ?>
</head>
<body<?= $gestao ? ' class="vitrine gestao"' : ($vitrine ? ' class="vitrine"' : '') ?>>

<?php if ($gestao): ?>
<header class="topo">
    <a class="vt-marca" href="/"><img src="/assets/logo/simplificado.png" alt="" width="34" height="28"><span>Alpha <b>Market</b></span></a>
    <button type="button" id="gs-avatar" aria-label="Menu de <?= e($usuario['nome']) ?>" aria-expanded="false" aria-controls="gs-menu"><?= e(mb_strtoupper(mb_substr(trim((string) $usuario['nome']), 0, 1))) ?></button>
    <div id="gs-menu" hidden>
        <p><?= e($usuario['nome']) ?></p>
        <a href="/config">Configurações</a>
        <a href="/logout" onclick="return confirm('Sair do Alpha Market neste aparelho?')">Sair</a>
    </div>
</header>
<?php elseif ($usuario && !$vitrine): // o dono ve a vitrine como quem compra ?>
<header class="topo">
    <a class="marca" href="/"><img src="/assets/logo/simplificado.png" alt="" width="28" height="22">Alpha Market</a>
    <div class="topo-dir">
        <span class="quem"><?= e($usuario['nome']) ?></span>
        <?php // Engrenagem no topo em vez de um quinto item na barra de baixo:
              // configuracao nao e destino frequente, e a barra ja tem quatro. ?>
        <a class="engrenagem" href="/config" aria-label="Configurações" title="Configurações">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="3.2"/>
                <path d="M19.4 15a1.6 1.6 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.6 1.6 0 0 0-1.8-.3 1.6 1.6 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1A1.6 1.6 0 0 0 9 19.4a1.6 1.6 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.6 1.6 0 0 0 .3-1.8 1.6 1.6 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1A1.6 1.6 0 0 0 4.6 9a1.6 1.6 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.6 1.6 0 0 0 1.8.3H9a1.6 1.6 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.6 1.6 0 0 0 1 1.5 1.6 1.6 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.6 1.6 0 0 0-.3 1.8V9a1.6 1.6 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.6 1.6 0 0 0-1.5 1z"/>
            </svg>
        </a>
        <a class="sair" href="/logout">Sair</a>
    </div>
</header>
<?php endif; ?>

<main class="conteudo">
    <?php foreach ($flashes as $f): ?>
        <div class="aviso aviso-<?= e($f['tipo']) ?>"><?= e($f['msg']) ?></div>
    <?php endforeach; ?>
    <?= $conteudo ?>
</main>

<?php if ($usuario && !$vitrine): ?>
<nav class="barra">
    <?php // Vendas aberta pelo "Ver detalhes" (o=inicio) continua sendo Inicio, nao Loja. ?>
    <?php $do_inicio = str_starts_with($rota, '/vendas') && ($_GET['o'] ?? '') === 'inicio'; ?>
    <a href="/"          class="<?= $rota === '/' || $do_inicio ? 'ativo' : '' ?>">
        <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3 11.5 12 4l9 7.5"/>
            <path d="M5.5 10v8.5a1 1 0 0 0 1 1H9a1 1 0 0 0 1-1v-4h4v4a1 1 0 0 0 1 1h2.5a1 1 0 0 0 1-1V10"/>
        </svg></span>Início
    </a>
    <a href="/dashboard" class="<?= $rota === '/dashboard' ? 'ativo' : '' ?>">
        <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="4" y="12" width="4" height="8" rx="1"/>
            <rect x="10" y="8" width="4" height="12" rx="1"/>
            <rect x="16" y="4" width="4" height="16" rx="1"/>
        </svg></span>Dashboard
    </a>
    <?php // Escanear, bipar e vendas sao telas de dentro: acendem o item a que pertencem. ?>
    <a href="/notas"     class="<?= str_starts_with($rota, '/notas') || $bipe_notas || in_array($rota, ['/escanear', '/manual'], true) || str_starts_with($rota, '/importar') ? 'ativo' : '' ?>">
        <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6.5 3h7l4 4v13a1 1 0 0 1-1 1h-10a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z"/>
            <path d="M13.5 3v4h4"/>
            <path d="M8.5 12.5h7M8.5 16h5"/>
        </svg></span>Notas
    </a>
    <?php // Mercado e a compra em andamento: mora ao lado das notas, que sao as
          // compras que ja aconteceram — e longe da Loja, que e o outro lado do balcao. ?>
    <a href="/mercado"   class="<?= $rota === '/mercado' ? 'ativo' : '' ?>">
        <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3 4h2.2l2 10.5a1.5 1.5 0 0 0 1.5 1.2h7.9a1.5 1.5 0 0 0 1.5-1.2L19.5 8H6"/>
            <circle cx="9.5" cy="19.5" r="1.3"/>
            <circle cx="16.5" cy="19.5" r="1.3"/>
        </svg></span>Mercado
    </a>
    <a href="/produtos"  class="<?= str_starts_with($rota, '/produtos') || ($rota === '/bipar' && !$bipe_notas) ? 'ativo' : '' ?>">
        <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="4" y="4" width="7" height="7" rx="1.5"/>
            <rect x="13" y="4" width="7" height="7" rx="1.5"/>
            <rect x="4" y="13" width="7" height="7" rx="1.5"/>
            <rect x="13" y="13" width="7" height="7" rx="1.5"/>
        </svg></span>Produtos
    </a>
    <a href="/loja"      class="<?= in_array($rota, ['/loja', '/sem-planograma', '/planograma', '/promocoes', '/margens', '/metas'], true) || str_starts_with($rota, '/catalogo') || str_starts_with($rota, '/planograma/') || (str_starts_with($rota, '/vendas') && !$do_inicio) || str_starts_with($rota, '/promocao/') || str_starts_with($rota, '/lojinha') ? 'ativo' : '' ?>">
        <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 8h12l-1 12a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1L6 8Z"/>
            <path d="M9 8V6a3 3 0 0 1 6 0v2"/>
        </svg></span>Loja
    </a>
</nav>
<?php endif; ?>

<?php // Na lojinha, quem compra nao tem login: o puxao so recarrega (estoque e conta). ?>
<?php // Quem ja desenhou o proprio #puxar, na linha do subtitulo (puxar_linha), nao ganha outro. ?>
<?php if (!str_contains($conteudo, 'id="puxar"') && ($usuario || in_array($rota, ['/empresa', '/empresa/conta'], true))): ?>
<!-- puxar para baixo (puxar-atualizar.js) -->
<?php $su = $usuario ? sync_ultimo_texto(sync_ultimo()) : ''; ?>
<div id="puxar" aria-live="polite">
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>
    </svg>
    <span>Puxe para <?= $usuario ? 'sincronizar' : 'atualizar' ?></span>
    <?php if ($su): ?><small><?= e($su) ?></small><?php endif; ?>
</div>
<?php endif; ?>

<script src="/assets/resposta.js?v=1" defer></script>
<script src="/assets/sem-teclado.js?v=2" defer></script>
<script src="/assets/movimento.js?v=1" defer></script>
<script src="/assets/produto-vendido.js?v=1" defer></script>
<script src="/assets/ver-mais.js?v=2" defer></script>
<script src="/assets/filtro-direto.js?v=1" defer></script>
<?php // inicio.js: o menu do avatar e a tela Inicio; nas outras sai fora. ?>
<script src="/assets/inicio.js?v=6" defer></script>
<script src="/assets/puxar-atualizar.js?v=9" defer></script>
<script>
// O trilho de abas rola para o lado quando nao cabe; a aba ativa tem de
// aparecer sem a pessoa ir procurar. Mexe so no trilho, nunca na pagina.
document.querySelectorAll('.abas').forEach(function (t) {
    var a = t.querySelector('.ativo');
    if (a && t.scrollWidth > t.clientWidth) {
        t.scrollLeft += a.getBoundingClientRect().left - t.getBoundingClientRect().left
                      - (t.clientWidth - a.offsetWidth) / 2;
    }
});
</script>
</body>
</html>
