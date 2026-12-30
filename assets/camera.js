/*
 * A camera das telas de entrada: Escanear, Bipar e o "Bipar" dos itens da nota.
 *
 *   Camera.montar(elemento, { tipo: 'qr' | 'barras', aoLer, automatica });
 *   Camera.folha(aoLer);   // codigo de barras numa folha por cima da tela
 *
 * Desenha a moldura, os botoes, o erro com saida e o campo para digitar. Quem
 * le e o scanner.js; aqui so tem tela.
 */
(function (global) {
    'use strict';

    const doc = global.document;
    const so = (v) => String(v || '').replace(/\D/g, '');

    const TIPOS = {
        qr: {
            formatos: () => Scanner.QR,
            instrucao: 'Enquadre o QR Code dentro da moldura',
            procurando: 'Procurando o QR Code…',
            rotulo: 'Sem câmera? Cole o link do QR Code',
            exemplo: 'https://www.nfce.fazenda.sp.gov.br/qrcode?p=35…',
            ajuda: 'Começa com https://www.nfce.fazenda.sp.gov.br. Buscamos a nota e mostramos os itens para conferência.',
            botao: 'Buscar nota',
            campo: 'type="url" inputmode="url"',
            /** O link do cupom, ou o que ha de errado com ele. Mesma regra do servidor. */
            validar(v) {
                const p = /[?&]p=([^&|]+)/i.exec(v);
                let chave = '';
                try { chave = so(p ? decodeURIComponent(p[1]).split('|')[0] : ''); } catch (e) { /* link quebrado */ }
                if (chave.length !== 44) return 'Este não é o link de um cupom fiscal completo.';
                if (!/nfce\.fazenda\.sp\.gov\.br/i.test(v)) return 'Por enquanto só leio cupons de São Paulo. Lance esta nota manualmente.';
                return '';
            },
            limpar: (v) => v.trim(),
        },
        barras: {
            formatos: () => Scanner.BARRAS,
            instrucao: 'Aponte para o código de barras',
            procurando: 'Procurando o código de barras…',
            rotulo: 'Ou digite o código de barras',
            exemplo: '7891000315507',
            ajuda: 'Só os números embaixo das barras: 8, 12, 13 ou 14.',
            botao: 'Buscar',
            campo: 'type="text" inputmode="numeric"',
            validar: (v) => ([8, 12, 13, 14].includes(so(v).length) && !/[^\d\s.-]/.test(v) && Number(so(v)) > 0
                ? '' : 'O código tem 8, 12, 13 ou 14 números.'),
            limpar: so,
        },
    };

    // A camera so abre sozinha se ja abriu nesta sessao do app (ou se o
    // navegador garante a permissao): no iPhone, abrir sem toque faria a
    // pergunta aparecer em toda tela. Quem desliga na mao e respeitado.
    const AUTO = 'mercadinho:camera-auto';
    const SESSAO = 'mercadinho:camera-sessao';
    const ler = (onde, chave) => { try { return global[onde].getItem(chave); } catch (e) { return null; } };
    const gravar = (onde, chave, v) => { try { global[onde].setItem(chave, v); } catch (e) { /* modo privado */ } };

    let contador = 0;

    function montar(alvo, opcoes) {
        const t = TIPOS[opcoes.tipo];
        const id = 'cm' + (++contador);
        const larga = opcoes.tipo === 'barras';
        alvo.classList.add('cm');
        alvo.innerHTML =
            '<div class="camera-caixa' + (larga ? ' larga' : '') + '">' +
                '<video muted playsinline></video>' +
                '<div class="camera-espera"><span>' + t.instrucao + '</span></div>' +
                '<div class="mira' + (larga ? ' mira-larga' : '') + '"><b></b><i></i></div>' +
                '<p class="camera-dica" aria-live="polite"></p>' +
            '</div>' +
            '<div class="cm-erro" role="alert" hidden><b></b><p></p><button type="button" class="botao" data-de-novo>Tentar de novo</button></div>' +
            '<div class="camera-acoes"><button type="button" class="botao" data-ligar>Ligar câmera</button>' +
                '<button type="button" class="botao botao-alt botao-icone" data-luz aria-pressed="false" hidden>Lanterna</button></div>' +
            '<form class="cm-digitar cm-' + opcoes.tipo + '" novalidate><label for="' + id + '">' + t.rotulo + '</label>' +
                '<div><input id="' + id + '" ' + t.campo + ' placeholder="' + t.exemplo + '" aria-describedby="' + id + 'a" ' +
                    'autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false">' +
                '<button type="submit" class="botao botao-alt" disabled>' + (opcoes.botao || t.botao) + '</button></div>' +
                '<p id="' + id + 'a">' + t.ajuda + '</p></form>';

        const um = (s) => alvo.querySelector(s);
        const caixa = um('.camera-caixa');
        const dica = um('.camera-dica');
        const erro = um('.cm-erro');
        const btn = um('[data-ligar]');
        const luz = um('[data-luz]');
        const form = um('form');
        const campo = um('input');
        const enviar = um('[type="submit"]');
        const ajuda = um('form p');
        let leitor = null;
        let abrindo = null;

        function mostrarErro(titulo, como) {
            erro.hidden = false;
            um('.cm-erro b').textContent = titulo;
            um('.cm-erro p').innerHTML = como; // texto fixo do scanner.js
            btn.hidden = true;
        }

        function estado(ligada) {
            caixa.classList.toggle('ligada', ligada);
            btn.textContent = ligada ? 'Desligar câmera' : 'Ligar câmera';
            btn.classList.toggle('botao-alt', ligada);
            btn.disabled = false;
            luz.hidden = !ligada || !leitor.lanternaDisponivel();
            luz.setAttribute('aria-pressed', 'false');
            dica.textContent = ligada ? t.procurando : '';
        }

        async function ligar(sozinha) {
            if (leitor || abrindo) return;
            const esta = abrindo = {};
            erro.hidden = true;
            btn.hidden = false;
            btn.disabled = true;
            dica.textContent = 'Abrindo a câmera…';
            try {
                const novo = await Scanner.iniciar(um('video'), t.formatos(), (v) => {
                    if (!leitor || leitor.pausado) return;
                    if (navigator.vibrate) navigator.vibrate(60);
                    caixa.classList.add('leu');
                    setTimeout(() => caixa.classList.remove('leu'), 500);
                    opcoes.aoLer(t.limpar(v), t.validar(v));
                });
                // Desligaram (ou fecharam a folha) enquanto o aparelho perguntava.
                if (abrindo !== esta) { novo.parar(); return; }
                abrindo = null;
                leitor = novo;
                estado(true);
                gravar('localStorage', AUTO, '1');
                gravar('sessionStorage', SESSAO, '1');
            } catch (e) {
                if (abrindo !== esta) return;
                abrindo = null;
                estado(false);
                // Sem toque, alguns navegadores recusam sem perguntar nada: nao e erro.
                if (sozinha) return;
                mostrarErro(e.semPermissao ? 'O app está sem acesso à câmera' : (e.message || 'A câmera não abriu.'),
                    (e.semPermissao ? Scanner.comoLiberar() + ' ' : '') + 'Se preferir, use o campo abaixo.');
            }
        }

        /** Com { guardar: true } a camera fica pronta para a proxima leitura. */
        function desligar(o) {
            abrindo = null;
            if (leitor) leitor.parar({ liberar: !(o && o.guardar) });
            leitor = null;
            estado(false);
        }

        btn.addEventListener('click', () => {
            if (!leitor) { ligar(); return; }
            gravar('localStorage', AUTO, '0');
            desligar();
        });
        um('[data-de-novo]').addEventListener('click', () => ligar());
        luz.addEventListener('click', async () => {
            const acende = luz.getAttribute('aria-pressed') !== 'true';
            if (!leitor || !await leitor.lanterna(acende)) { luz.hidden = true; return; }
            luz.setAttribute('aria-pressed', String(acende));
        });

        const conferir = (cobrar) => {
            const vazio = campo.value.trim() === '';
            const falta = vazio ? '' : t.validar(campo.value);
            enviar.disabled = vazio || falta !== '';
            const acusa = cobrar && falta !== '';
            campo.setAttribute('aria-invalid', String(acusa));
            ajuda.textContent = acusa ? falta + ' Exemplo: ' + t.exemplo : t.ajuda;
        };
        campo.addEventListener('input', () => conferir(campo.getAttribute('aria-invalid') === 'true'));
        campo.addEventListener('change', () => conferir(true));
        form.addEventListener('submit', (ev) => {
            ev.preventDefault();
            conferir(true);
            if (enviar.disabled) return;
            campo.blur();
            opcoes.aoLer(t.limpar(campo.value), '');
        });

        // Trocar de aba nao deixa a leitura correndo sozinha.
        let parada = false;
        doc.addEventListener('visibilitychange', () => {
            if (!leitor) return;
            if (doc.hidden) { parada = !leitor.pausado; leitor.pausar(); } else if (parada) { parada = false; leitor.retomar(); }
        });
        global.addEventListener('pagehide', () => { if (leitor || abrindo) desligar(); });

        if (opcoes.automatica && ler('localStorage', AUTO) !== '0') {
            Scanner.permissao().then((p) => {
                if (p === 'denied') mostrarErro('O app está sem acesso à câmera', Scanner.comoLiberar() + ' Se preferir, use o campo abaixo.');
                else if (p === 'granted' || ler('sessionStorage', SESSAO) === '1') ligar(true);
            });
        }

        return {
            ligar, desligar,
            pausar(texto) { if (leitor) leitor.pausar(); dica.textContent = leitor && texto ? texto : ''; },
            retomar(texto) { if (leitor) { leitor.retomar(); dica.textContent = texto || t.procurando; } },
            limparCampo() { campo.value = ''; conferir(false); },
        };
    }

    /*
     * A folha do codigo de barras. Uma so por pagina, e a camera fica guardada
     * entre um item e outro: no iPhone, cada abertura nova pode virar mais um
     * pedido de permissao. Parada 45 segundos, ou saindo da tela, ela solta.
     */
    const OCIOSO_MS = 45000;
    let dialogo = null;
    let camera = null;
    let entregar = null;
    let ocioso = null;

    function folha(aoLer) {
        if (!dialogo) {
            dialogo = doc.createElement('dialog');
            dialogo.className = 'cf-dialogo cm-folha';
            dialogo.setAttribute('aria-labelledby', 'cm-titulo');
            dialogo.innerHTML = '<div class="cm-topo"><h2 id="cm-titulo">Bipar o item</h2>' +
                '<button type="button" class="vt-link" data-fechar>Fechar</button></div><div data-cm></div>';
            doc.body.appendChild(dialogo);
            let lido = false;
            camera = montar(dialogo.querySelector('[data-cm]'), {
                tipo: 'barras',
                botao: 'Usar',
                aoLer(codigo, falta) {
                    if (falta) return; // outro codigo de barras na embalagem
                    lido = true;
                    dialogo.close();
                    entregar(codigo);
                },
            });
            dialogo.querySelector('[data-fechar]').addEventListener('click', () => dialogo.close());
            dialogo.addEventListener('click', (ev) => { if (ev.target === dialogo) dialogo.close(); });
            dialogo.addEventListener('close', () => {
                camera.desligar({ guardar: lido });
                if (lido) ocioso = setTimeout(() => Scanner.liberar(), OCIOSO_MS);
                lido = false;
            });
            const soltar = () => { clearTimeout(ocioso); if (dialogo.open) dialogo.close(); Scanner.liberar(); };
            global.addEventListener('pagehide', soltar);
            doc.addEventListener('visibilitychange', () => { if (doc.hidden) soltar(); });
        }
        clearTimeout(ocioso);
        entregar = aoLer;
        camera.limparCampo();
        dialogo.showModal();
        camera.ligar();
    }

    global.Camera = { montar, folha, TIPOS };
})(window);
