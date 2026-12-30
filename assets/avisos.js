/* Configuracoes > Avisos: inscrever/cancelar este aparelho nas notificacoes. */
(function () {
    'use strict';
    const estado = document.getElementById('av-estado');
    const ativar = document.getElementById('av-ativar');
    const desativar = document.getElementById('av-desativar');
    const testar = document.getElementById('av-testar');
    const iphone = document.getElementById('av-iphone');
    if (!estado || !ativar) return;

    function b64ParaBytes(b64) {
        const pad = '='.repeat((4 - b64.length % 4) % 4);
        const raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from(raw, function (c) { return c.charCodeAt(0); });
    }
    function csrf() {
        const m = document.querySelector('meta[name="csrf"]');
        return m ? m.getAttribute('content') : '';
    }
    function enviar(url, corpo) {
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() },
            body: JSON.stringify(corpo),
        });
    }

    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        const ehIphone = /iPhone|iPad/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        estado.textContent = ehIphone ? 'Para receber avisos aqui, instale o app na tela de início.'
            : 'Este navegador não recebe notificações. Abra esta tela no celular ou em outro navegador.';
        iphone.hidden = !ehIphone;
        return;
    }

    async function atualizar() {
        const reg = await navigator.serviceWorker.getRegistration('/');
        const sub = reg ? await reg.pushManager.getSubscription() : null;
        if (Notification.permission === 'denied') {
            estado.textContent = 'As notificações estão bloqueadas para este site. Libere nas configurações do navegador.';
            ativar.hidden = true; desativar.hidden = true;
            return;
        }
        // Removido da lista, o navegador ainda guarda a inscricao: quem manda e a lista.
        const recebe = await marcarEste(sub);
        testar.disabled = !recebe;
        ativar.hidden = recebe;
        desativar.hidden = !recebe;
        estado.textContent = recebe ? 'Este aparelho está recebendo os avisos.' : 'Este aparelho ainda não recebe avisos. Ative para poder testar.';
    }

    /** Marca qual linha da lista e este aparelho (o banco guarda o SHA-256 do endereco) e diz se achou. */
    async function marcarEste(sub) {
        document.querySelectorAll('[data-este]').forEach(function (x) { x.hidden = true; });
        if (!sub) return false;
        const h = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(sub.endpoint));
        const hex = Array.from(new Uint8Array(h)).map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
        const linha = document.querySelector('[data-aparelho="' + hex + '"] [data-este]');
        if (linha) linha.hidden = false;
        return !!linha;
    }

    ativar.addEventListener('click', async function () {
        try {
            const perm = await Notification.requestPermission();
            if (perm !== 'granted') { estado.textContent = 'Permissão negada.'; return; }
            const reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
            await navigator.serviceWorker.ready;
            const sub = await reg.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: b64ParaBytes(ativar.dataset.chave),
            });
            const r = await enviar('/api/push/inscrever', sub.toJSON());
            if (!r.ok) throw new Error('O servidor recusou a inscrição (' + r.status + ').');
            location.reload(); // a lista de aparelhos e do servidor
            return;
        } catch (e) {
            estado.textContent = 'Não deu certo: ' + (e && e.message ? e.message : e);
        }
        atualizar();
    });

    desativar.addEventListener('click', async function () {
        const reg = await navigator.serviceWorker.getRegistration('/');
        const sub = reg ? await reg.pushManager.getSubscription() : null;
        if (sub) {
            try { await enviar('/api/push/cancelar', { endpoint: sub.endpoint }); } catch (e) {}
            await sub.unsubscribe();
        }
        location.reload();
    });

    atualizar();
})();
