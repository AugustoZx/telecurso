/* Comportamentos usados por mais de uma tela */
(function () {
    // Bloqueios (menu de contexto e F12) nas telas do aluno: <body data-bloqueios>
    if (document.body.hasAttribute('data-bloqueios')) {
        document.addEventListener('contextmenu', function (e) { e.preventDefault(); });
        document.addEventListener('keydown', function (e) {
            if (e.keyCode === 123) e.preventDefault(); // F12
        });
    }

    const semAnimacao = matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Números que contam até o valor: <span data-contar>42</span>
    // O valor certo já vem no HTML; a contagem é só enfeite.
    if (!semAnimacao) {
        document.querySelectorAll('[data-contar]').forEach(function (el) {
            const final = el.textContent;
            const partes = final.match(/^(\d+)(.*)$/s);
            if (!partes || +partes[1] === 0) return;
            const inicio = performance.now();
            const duracao = 1100;
            (function passo(agora) {
                const t = Math.min(1, Math.max(0, (agora - inicio) / duracao));
                if (t === 1) { el.textContent = final; return; }
                el.textContent = Math.round(+partes[1] * (1 - Math.pow(1 - t, 4))) + (partes[2].includes('%') ? '%' : '');
                requestAnimationFrame(passo);
            })(inicio);
            setTimeout(function () { el.textContent = final; }, duracao + 200); // aba em segundo plano
        });
    }

    // Menus "Ações": fecham ao escolher, ao clicar fora e com ESC
    const menus = document.querySelectorAll('details.menu-acoes');
    function fechar(menu, focar) {
        if (!menu.open) return;
        menu.open = false;
        if (focar) menu.querySelector('summary').focus();
    }
    menus.forEach(function (menu) {
        menu.addEventListener('click', function (e) {
            if (e.target.closest('summary')) return;
            if (e.target.closest('button:not(:disabled), a')) fechar(menu, true);
        }, true);
    });
    document.addEventListener('click', function (e) {
        menus.forEach(function (menu) { if (!menu.contains(e.target)) fechar(menu, false); });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') menus.forEach(function (menu) { fechar(menu, true); });
    });
})();
