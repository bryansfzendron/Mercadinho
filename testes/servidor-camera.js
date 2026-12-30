/*
 * Servidor de teste: monta as telas da camera fora do PHP/MySQL, para rodar
 * num Chromium com camera falsa. So troca as tags PHP por valores fixos.
 */
const http = require('http');
const fs = require('fs');
const path = require('path');

const RAIZ = path.join(__dirname, '..');

function vista(arquivo) {
    let html = fs.readFileSync(path.join(RAIZ, 'app/views', arquivo), 'utf8');
    html = html.replace(/<\?=\s*json_encode\(csrf_token\(\)\)\s*\?>/g, '"csrf-de-teste"');
    html = html.replace(/<\?=([\s\S]*?)\?>/g, 'teste');
    html = html.replace(/<\?php[\s\S]*?\?>/g, '');
    return `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Teste</title><link rel="stylesheet" href="/assets/app.css?v=2"><link rel="stylesheet" href="/assets/vitrine.css"><link rel="stylesheet" href="/assets/gestao.css"></head>
<body class="vitrine gestao"><main class="conteudo">${html}</main>
<div id="puxar" aria-live="polite"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg><span>Puxe para sincronizar</span></div>
<script src="/assets/resposta.js"></script>
<script src="/assets/sem-teclado.js?v=2" defer></script>
<script src="/assets/puxar-atualizar.js?v=1" defer></script>
<nav class="barra"><a href="/"><span>&#8962;</span>In&iacute;cio</a>
<a href="/notas" class="ativo"><span>&#8801;</span>Notas</a>
<a href="/produtos"><span>&#9776;</span>Produtos</a>
<a href="/loja"><span>R$</span>Loja</a></nav></body></html>`;
}

const TIPOS = { '.css': 'text/css', '.js': 'application/javascript', '.png': 'image/png' };

http.createServer((req, res) => {
    const url = req.url.split('?')[0];

    if (url === '/escanear' || url === '/') {
        res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
        return res.end(vista('escanear.php'));
    }
    if (url === '/bipar') {
        res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
        return res.end(vista('bipar.php'));
    }
    if (url === '/manual') {
        res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
        return res.end(vista('manual.php').replace('data-ean="teste"', 'data-ean=""'));
    }
    // Tela da loja: HTML pre-renderizado pelo renderiza-loja.php (sem MySQL).
    if (url === '/notas') {
        const arq = path.join(__dirname, 'telas', 'notas-render.html');
        if (fs.existsSync(arq)) {
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            return res.end(fs.readFileSync(arq));
        }
    }
    if (url === '/loja') {
        const arq = path.join(__dirname, 'telas', 'loja-render.html');
        if (fs.existsSync(arq)) {
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            return res.end(fs.readFileSync(arq));
        }
    }
    if (url.startsWith('/assets/')) {
        const arq = path.join(RAIZ, url);
        if (fs.existsSync(arq)) {
            res.writeHead(200, { 'Content-Type': TIPOS[path.extname(arq)] || 'text/plain' });
            return res.end(fs.readFileSync(arq));
        }
    }
    // O navegador pede estes dois sozinho; 404 aqui viraria "erro no console".
    if (url === '/favicon.ico' || url === '/manifest.json') {
        return res.writeHead(204).end();
    }
    // API falsa, para o fluxo nao morrer em rede
    if (url === '/api/produto') {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        // Vende por 1,94 o que custou 1,00: fator 1,94x, +94%.
        return res.end(JSON.stringify({
            encontrado: true,
            ean: '7896036095461',
            descricao: 'CANELA FADINHA PO C/ACUCAR 20G',
            url: '/produtos/1',
            stats: { ultimo: 1, min: 0.92, max: 1.1, n: 3 },
            ultimas: [{ loja: 'HIGA PRODUTOS', unitario: 1, data: 'ontem' }],
            loja: [{ pdv: 'PDV Portaria', preco: 1.94, estoque: 6, reservado: 0, atualizado: 'hoje 09:12' }],
            // 1,68% de maquininha + 5% de condominio + 5% de franquia + 4,32% de imposto.
            custos: { pct: 16.00, condominio: 5, franquia: 5, imposto: 4.32, tem_mix: true },
            minimos: { pct_variavel: 16.00, pct_fixo: 3.05, prejuizo: 1.1905, operacao: 1.2353 },
            // 4 na prateleira: 2 da nota de R$ 1,10 e 2 da de R$ 0,90 -> R$ 1,00.
            custo_estoque: { custo: 1.0, coberto: 4, notas: 2, completo: true, estoque: 4 },
        }));
    }
    // Produto com preco baixo demais: o aviso de fator tem que aparecer.
    if (url === '/api/produto-apertado') {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        return res.end(JSON.stringify({
            encontrado: true,
            ean: '7891000315507',
            descricao: 'PAO DE FORMA VISCONTI 400G',
            url: '/produtos/2',
            stats: { ultimo: 10, min: 9.5, max: 10.5, n: 4 },
            ultimas: [{ loja: 'HIGA', unitario: 10, data: 'ontem' }],
            loja: [{ pdv: 'PDV Portaria', preco: 11.2, estoque: 3, reservado: 0, atualizado: 'hoje' }],
            custos: { pct: 11.68, condominio: 5, franquia: 5, tem_mix: true },
            minimos: { pct_variavel: 11.68, pct_fixo: 3.05, prejuizo: 1.1323, operacao: 1.1729 },
        }));
    }
    if (url === '/api/ean') {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        return res.end(JSON.stringify({ nome: '', ultimo: null }));
    }
    if (url === '/api/notas') {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        return res.end(JSON.stringify({ nota_id: 1 }));
    }
    if (url.startsWith('/api/notas/')) {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        return res.end(JSON.stringify({ status: 'ok', itens: 109, loja: 'HIGA PRODUTOS' }));
    }
    res.writeHead(404).end('nao achei');
}).listen(8099, () => console.log('servidor de teste em http://localhost:8099'));
