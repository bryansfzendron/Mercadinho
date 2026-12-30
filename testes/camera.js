/*
 * Roda as telas de camera num Chromium com camera falsa e confere:
 *  - a camera abre sozinha quando a permissao ja esta dada;
 *  - getUserMedia e chamado UMA vez (nada de pedir permissao a cada troca);
 *  - o caminho ZXing (sem BarcodeDetector, como no iOS) tambem sobe;
 *  - o teclado nao sobe sozinho: foco em campo sem toque e desfeito;
 *  - nenhum erro no console.
 * No fim tira as fotos das telas.
 */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
fs.mkdirSync(path.join(__dirname, 'telas'), { recursive: true });

const BASE = 'http://localhost:8099';

// Conta as chamadas de getUserMedia antes de qualquer script da pagina rodar.
const ESPIAO = `
  window.__gum = 0;
  const orig = navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices);
  navigator.mediaDevices.getUserMedia = function (c) { window.__gum++; return orig(c); };
`;

let falhas = 0;
function checar(nome, ok, detalhe) {
    if (ok) { console.log('ok    ' + nome); return; }
    falhas++;
    console.log('FALHOU ' + nome + (detalhe ? '  -> ' + detalhe : ''));
}

async function abrir(navegador, rota, opcoes = {}) {
    const ctx = await navegador.newContext({
        viewport: { width: 390, height: 844 },
        deviceScaleFactor: 2,
        isMobile: true,
        hasTouch: true,
        permissions: ['camera'],
        colorScheme: opcoes.tema || 'light',
        baseURL: BASE,
    });
    await ctx.grantPermissions(['camera'], { origin: BASE });
    const erros = [];
    await ctx.addInitScript(ESPIAO);
    if (opcoes.semBarcodeDetector) {
        await ctx.addInitScript('delete window.BarcodeDetector;');
    }
    const pag = await ctx.newPage();
    pag.on('console', (m) => { if (m.type() === 'error') erros.push(m.text()); });
    pag.on('pageerror', (e) => erros.push('pageerror: ' + e.message));
    await pag.goto(BASE + rota);
    return { ctx, pag, erros };
}

(async () => {
    const navegador = await chromium.launch({
        // Sem o Chromium do playwright baixado, da para usar o Chrome/Edge da
        // maquina: NAVEGADOR=chrome node testes/camera.js
        channel: process.env.NAVEGADOR || undefined,
        args: [
            '--use-fake-device-for-media-stream',
            '--use-fake-ui-for-media-stream',
            '--allow-file-access-from-files',
        ],
    });

    // ---- 1. /escanear com BarcodeDetector (Chrome/Android) ----
    {
        const { ctx, pag, erros } = await abrir(navegador, '/escanear');
        await pag.waitForSelector('.camera-caixa.ligada', { timeout: 8000 }).catch(() => {});

        const ligada = await pag.locator('.camera-caixa').evaluate(el => el.classList.contains('ligada'));
        checar('escanear: camera abre sozinha com permissao dada', ligada);

        const tocando = await pag.locator('.camera-caixa video').evaluate(
            v => !!v.srcObject && v.readyState >= 2 && !v.paused
        );
        checar('escanear: video tocando', tocando);

        checar('escanear: botao vira "Desligar camera"',
            (await pag.locator('[data-ligar]').textContent()).trim() === 'Desligar câmera');

        checar('escanear: dica visivel na camera',
            (await pag.locator('.camera-dica').textContent()).includes('Procurando'));

        const perm = await pag.evaluate(() => window.Scanner.permissao());
        checar('escanear: Scanner.permissao() = granted', perm === 'granted', perm);

        // Ida e volta de aba nao pode reabrir a camera.
        await pag.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
        await pag.waitForTimeout(300);
        const chamadas = await pag.evaluate(() => window.__gum);
        checar('escanear: getUserMedia chamado 1 vez', chamadas === 1, 'chamadas=' + chamadas);

        await pag.screenshot({ path: require('path').join(__dirname, 'telas', 'tela-escanear.png') });

        // Desligar na mao guarda a preferencia e solta a camera.
        await pag.locator('[data-ligar]').click();
        await pag.waitForTimeout(200);
        const solta = await pag.locator('.camera-caixa video').evaluate(v => v.srcObject === null);
        checar('escanear: desligar solta a camera', solta);
        checar('escanear: preferencia gravada',
            (await pag.evaluate(() => localStorage.getItem('mercadinho:camera-auto'))) === '0');

        await pag.reload();
        await pag.waitForTimeout(600);
        checar('escanear: nao abre sozinha depois de desligar na mao',
            !(await pag.locator('.camera-caixa').evaluate(el => el.classList.contains('ligada'))));

        checar('escanear: sem erro no console', erros.length === 0, erros.join(' | '));
        await ctx.close();
    }

    // ---- 2. /escanear sem BarcodeDetector (caminho ZXing, iOS/Firefox) ----
    {
        const { ctx, pag, erros } = await abrir(navegador, '/escanear', { semBarcodeDetector: true });
        await pag.waitForSelector('.camera-caixa.ligada', { timeout: 15000 }).catch(() => {});
        const ligada = await pag.locator('.camera-caixa').evaluate(el => el.classList.contains('ligada'));
        checar('zxing: camera abre sem BarcodeDetector', ligada);
        const chamadas = await pag.evaluate(() => window.__gum);
        checar('zxing: getUserMedia chamado 1 vez', chamadas === 1, 'chamadas=' + chamadas);
        checar('zxing: sem erro no console', erros.length === 0, erros.join(' | '));
        await ctx.close();
    }

    // ---- 3. /bipar ----
    {
        const { ctx, pag, erros } = await abrir(navegador, '/bipar');
        await pag.waitForSelector('.camera-caixa.ligada', { timeout: 8000 }).catch(() => {});
        checar('bipar: camera abre sozinha',
            await pag.locator('.camera-caixa').evaluate(el => el.classList.contains('ligada')));
        checar('bipar: mira larga',
            await pag.locator('.mira').evaluate(el => el.classList.contains('mira-larga')));
        // Resultado da busca: o cartao da margem mostra o fator, nao so o %.
        await pag.locator('.cm-digitar input').fill('7896036095461');
        await pag.locator('.cm-digitar button').click();
        await pag.waitForSelector('.margem', { timeout: 5000 });
        const margem = (await pag.locator('.margem').innerText()).replace(/\s+/g, ' ');
        checar('bipar: margem em fator', margem.includes('1,94') && margem.includes('x'), margem);
        checar('bipar: margem tambem em %', margem.includes('+94%'), margem);
        checar('bipar: margem com o lucro', margem.includes('+R$ 0,94'), margem);
        // O custo tem que ser o do que esta na prateleira, nao o da ultima nota.
        checar('bipar: usa o custo do estoque', /custo do estoque R\$ 1,00/.test(margem), margem);
        checar('bipar: nao chama de ultima nota', !/última nota/.test(margem), margem);
        checar('bipar: margem no verde',
            await pag.locator('.margem').evaluate(el => el.classList.contains('margem-boa')));

        // O teclado nao pode subir sozinho quando o cartao aparece. Antes de
        // tocar em qualquer coisa, senao a checagem mede o proprio teste.
        checar('vale: campo novo nao rouba o foco',
            await pag.evaluate(() => document.activeElement !== document.getElementById('custo-agora')));

        // "Vale a pena comprar por X?": a conta tem que descontar os 16,00%
        // (maquininha, condominio, franquia e imposto) que saem de toda
        // venda, senao diz que vale quando nao vale.
        await pag.locator('#custo-agora').fill('1,00');
        await pag.waitForTimeout(120);
        const vale = (await pag.locator('#vale-resposta').innerText()).replace(/\s+/g, ' ');
        checar('vale: veredito positivo', /Vale a pena/.test(vale), vale);
        checar('vale: fator', /1,94x/.test(vale), vale);
        // 1,94 - 1,00 - (1,94 x 16,00%) = 0,63 depois das taxas
        checar('vale: sobra depois das taxas', /R\$ 0,63 depois das taxas/.test(vale), vale);
        // e menos 3,05% de energia e sistema: 0,63 - 0,06 = 0,57
        checar('vale: e depois da operacao', /R\$ 0,57 depois da operação/.test(vale), vale);
        checar('vale: compara com a mesma base do cartao',
            /vs\. os R\$ 1,00 que o estoque custou/.test(vale), vale);

        // Entre os dois cortes: cobre as taxas, nao paga a operacao.
        // 1,94 - 1,60 - 0,31 = 0,03 de sobra; menos 0,06 de fixo = -0,03.
        await pag.locator('#custo-agora').fill('1,60');
        await pag.waitForTimeout(120);
        const aperto = (await pag.locator('#vale-resposta').innerText()).replace(/\s+/g, ' ');
        checar('vale: no aperto nao diz que vale', /Não paga a operação/.test(aperto), aperto);
        checar('vale: aperto tem cor propria',
            await pag.locator('#vale-resposta .margem').evaluate(el => el.classList.contains('margem-aperto')));

        // Custo que come toda a margem tem que dizer que nao vale.
        // 1,94 - 1,70 - 0,31 = -0,07: ja nasce negativo, nem chega no fixo.
        await pag.locator('#custo-agora').fill('1,70');
        await pag.waitForTimeout(120);
        const ruim = (await pag.locator('#vale-resposta').innerText()).replace(/\s+/g, ' ');
        checar('vale: custo alto nao vale', /Não vale/.test(ruim), ruim);
        checar('vale: prejuizo se diz perde, nao sobra negativo',
            /perde R\$ 0,07/.test(ruim) && !/-0,07/.test(ruim), ruim);
        checar('vale: fica vermelho',
            await pag.locator('#vale-resposta .margem').evaluate(el => el.classList.contains('margem-ruim')));
        // O cartao diz o que entrou na conta, para nao restar duvida.
        const explicacao = (await pag.locator('.cartao', { hasText: 'Vale a pena?' }).innerText()).replace(/\s+/g, ' ');
        checar('vale: explica os percentuais',
            /16,00% de maquininha, condomínio, franquia e imposto/.test(explicacao), explicacao);
        checar('vale: explica o fixo', /3,05% dos fixos do mês/.test(explicacao), explicacao);

        // Campo vazio nao pode mostrar resposta nenhuma. Limpa como um dedo
        // limpa: toca no campo (foco programatico o sem-teclado.js desfaz, de
        // proposito) e apaga pelo teclado — fill('') nao dispara o input.
        await pag.locator('#custo-agora').tap();
        await pag.locator('#custo-agora').press('Control+a');
        await pag.locator('#custo-agora').press('Backspace');
        await pag.waitForTimeout(150);
        const limpo = (await pag.locator('#vale-resposta').innerText()).trim();
        checar('vale: sem valor nao responde', limpo === '', JSON.stringify(limpo));

        await pag.screenshot({ path: require('path').join(__dirname, 'telas', 'tela-bipar.png') });
        checar('bipar: sem erro no console', erros.length === 0, erros.join(' | '));
        await ctx.close();
    }

    // ---- 3c. fator baixo demais avisa ----
    {
        const { ctx, pag, erros } = await abrir(navegador, '/bipar');
        // 11,20 / 10,00 = 1,12x: parece lucro e esta abaixo do piso de 1,1323x.
        await pag.route('**/api/produto?*', (rota) => rota.continue({ url: 'http://localhost:8099/api/produto-apertado' }));
        await pag.locator('.cm-digitar input').fill('7891000315507');
        await pag.locator('.cm-digitar button').click();
        await pag.waitForSelector('.aviso', { timeout: 5000 });

        const aviso = (await pag.locator('.aviso').innerText()).replace(/\s+/g, ' ');
        checar('fator baixo: avisa que e prejuizo', /Prejuízo/.test(aviso), aviso);
        checar('fator baixo: diz o piso', /1,13x/.test(aviso), aviso);
        checar('fator baixo: leva para a lista', await pag.locator('.aviso a').getAttribute('href'), '/margens');
        checar('fator baixo: aviso em vermelho',
            await pag.locator('.aviso').evaluate(el => el.classList.contains('aviso-erro')));
        checar('bipar apertado: sem erro no console', erros.length === 0, erros.join(' | '));
        await ctx.close();
    }

    // ---- 3d. /manual: o "Bipar" de cada linha abre a camera ali ----
    {
        const { ctx, pag, erros } = await abrir(navegador, '/manual');
        await pag.locator('.item-linha .bipar').first().click();
        await pag.waitForSelector('.camera-caixa.ligada', { timeout: 8000 }).catch(() => {});
        checar('manual: bipar liga a camera',
            await pag.locator('.camera-caixa').count() === 1
            && await pag.locator('.camera-caixa').evaluate(el => el.classList.contains('ligada')));
        checar('manual: camera numa folha, sem sair do formulario',
            await pag.locator('dialog[open] .camera-caixa').count() === 1);
        checar('manual: video tocando',
            await pag.locator('.camera-caixa video').evaluate(
                v => !!v.srcObject && v.readyState >= 2 && !v.paused && getComputedStyle(v).opacity === '1'));

        // Digitar na folha preenche o item que pediu; a segunda linha reabre a mesma.
        await pag.locator('dialog .cm-digitar input').fill('7896036095461');
        await pag.locator('dialog .cm-digitar button').click();
        checar('manual: codigo vai para o item 1',
            await pag.locator('.item-linha .campo-ean').first().inputValue() === '7896036095461');
        await pag.locator('#add').click();
        await pag.locator('.item-linha .bipar').nth(1).click();
        await pag.waitForSelector('dialog[open] .camera-caixa.ligada', { timeout: 8000 }).catch(() => {});
        checar('manual: a mesma folha serve o item 2',
            await pag.locator('dialog[open] .camera-caixa.ligada').count() === 1);
        const chamadas = await pag.evaluate(() => window.__gum);
        checar('manual: getUserMedia chamado 1 vez', chamadas === 1, 'chamadas=' + chamadas);

        await pag.screenshot({ path: require('path').join(__dirname, 'telas', 'tela-manual.png') });

        await pag.locator('dialog [data-fechar]').click();
        checar('manual: fechar desliga', await pag.locator('.camera-caixa.ligada').count() === 0);

        checar('manual: sem erro no console', erros.length === 0, erros.join(' | '));
        await ctx.close();
    }

    // ---- 3b. teclado: so sobe se o dedo pediu ----
    {
        const { ctx, pag, erros } = await abrir(navegador, '/bipar');
        await pag.waitForSelector('.camera-caixa.ligada', { timeout: 8000 }).catch(() => {});

        checar('teclado: campo nao nasce focado',
            await pag.evaluate(() => document.activeElement !== document.querySelector('.cm-digitar input')));

        // O que o iOS faz sozinho quando o video entra e o layout muda.
        await pag.evaluate(() => document.querySelector('.cm-digitar input').focus());
        await pag.waitForTimeout(60);
        checar('teclado: foco sem toque e desfeito',
            await pag.evaluate(() => document.activeElement !== document.querySelector('.cm-digitar input')));

        // Ligar/desligar a camera nao pode deixar foco em campo.
        await pag.locator('[data-ligar]').click();
        await pag.waitForTimeout(150);
        await pag.locator('[data-ligar]').click();
        await pag.waitForTimeout(400);
        checar('teclado: ligar a camera nao foca o campo',
            await pag.evaluate(() => document.activeElement !== document.querySelector('.cm-digitar input')));

        // Quem toca no campo continua digitando normalmente.
        await pag.locator('.cm-digitar input').tap();
        await pag.waitForTimeout(150);
        checar('teclado: toque no campo mantem o foco',
            await pag.evaluate(() => document.activeElement === document.querySelector('.cm-digitar input')));

        checar('teclado: sem erro no console', erros.length === 0, erros.join(' | '));
        await ctx.close();
    }

    // ---- 4. tema escuro, so para a foto ----
    {
        const { ctx, pag } = await abrir(navegador, '/escanear', { tema: 'dark' });
        await pag.waitForSelector('.camera-caixa.ligada', { timeout: 8000 }).catch(() => {});
        await pag.screenshot({ path: require('path').join(__dirname, 'telas', 'tela-escanear-escuro.png') });
        await ctx.close();
    }

    // ---- 5. permissao negada ----
    {
        const ctx = await navegador.newContext({
            viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true,
            permissions: [], baseURL: BASE,
        });
        const pag = await ctx.newPage();
        await pag.addInitScript(`
            navigator.mediaDevices.getUserMedia = () => {
                const e = new Error('denied'); e.name = 'NotAllowedError'; return Promise.reject(e);
            };
            navigator.permissions.query = () => Promise.resolve({ state: 'denied' });
        `);
        await pag.goto(BASE + '/escanear');
        await pag.waitForTimeout(500);
        const texto = await pag.locator('.cm-erro').textContent();
        checar('negada: mostra como liberar', /Permitir/i.test(texto), texto.slice(0, 80));
        checar('negada: em portugues e com saida', /sem acesso à câmera/.test(texto) && /Tentar de novo/.test(texto) && !/denied/i.test(texto), texto);
        await pag.screenshot({ path: require('path').join(__dirname, 'telas', 'tela-negada.png') });
        await ctx.close();
    }

    await navegador.close();
    console.log(falhas ? '\n' + falhas + ' falha(s).' : '\nTodos os testes de camera passaram.');
    process.exit(falhas ? 1 : 0);
})();
