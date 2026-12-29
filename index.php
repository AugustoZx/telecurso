<?php
require_once __DIR__ . '/lib_sessao.php';
include_once('lib_csrf.php');
$logado = isset($_SESSION['aluno_id']);
// Detecta se o login falhou para reabrir o modal automaticamente
$erroLogin = isset($_GET['erro']) && $_GET['erro'] == '1';
$SETA = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- Descrição para buscadores (Google etc.) -->
    <meta name="description" content="Cursos gratuitos de informática do Telecentro da Obra Social Dom Bosco, em Itaquera (SP). Aprenda a usar o computador, o Word e o Excel do zero, com aulas passo a passo.">

    <!-- Cartão de pré-visualização ao compartilhar o link (WhatsApp, Discord, Facebook...) -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Obra Social Dom Bosco">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:url" content="https://telecurso.freedev.app/">
    <meta property="og:title" content="Curso Telecentro">
    <meta property="og:description" content="Aprenda a usar o computador desde o começo: informática básica, Word e Excel, em aulas passo a passo e gratuitas.">
    <meta property="og:image" content="https://telecurso.freedev.app/img/preview_site.jpg">
    <meta property="og:image:width" content="1280">
    <meta property="og:image:height" content="728">
    <meta property="og:image:alt" content="Site do Curso Telecentro da Obra Social Dom Bosco">

    <!-- Twitter / X -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Curso Telecentro">
    <meta name="twitter:description" content="Informática básica, Word e Excel em aulas passo a passo e gratuitas.">
    <meta name="twitter:image" content="https://telecurso.freedev.app/img/preview_site.jpg">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Figtree:wght@400..800&display=swap">
    <link rel="stylesheet" href="css/app.css?v=<?= filemtime(__DIR__ . '/css/app.css') ?>">
    <link rel="shortcut icon" type="imagex/png" href="https://salesianossp.org.br/ositaquera/wp-content/uploads/2024/03/wp-favicon-pvi-os-150x150.webp">
    <title>Curso de Informática | Obra Social Dom Bosco</title>
    <style>
        /* ===================== TOPO ===================== */
        .topo {
            position: sticky;
            top: 0;
            z-index: 100;
            background-color: var(--fundo);
            view-transition-name: menu;
        }

        .topo-dentro {
            display: flex;
            align-items: center;
            gap: 32px;
            max-width: 1320px;
            margin: 0 auto;
            padding: 18px 40px;
        }

        .topo img { display: block; width: 150px; height: auto; }
        .topo ul { display: flex; gap: 28px; margin-left: auto; list-style: none; }
        .topo ul a { color: var(--azul); font-weight: 600; text-decoration: none; }
        .topo ul a:hover { text-decoration: underline; text-underline-offset: 6px; text-decoration-thickness: 2px; }
        .topo .btn { padding: 11px 26px; background-color: var(--azul); font-size: 18px; }
        .topo .btn:hover { background-color: var(--vermelho); }

        .largura { max-width: 1320px; margin: 0 auto; padding-inline: 40px; }

        /* ===================== ABERTURA ===================== */
        .abertura {
            display: grid;
            grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr);
            gap: 32px 64px;
            align-items: end;
            padding-block: 56px 48px;
        }

        .abertura h1 { font-size: clamp(42px, 6.2vw, 84px); font-weight: 800; line-height: 1.02; letter-spacing: -0.035em; }
        .abertura p { margin-bottom: 26px; font-size: 21px; line-height: 1.5; }

        /* ===================== DEMONSTRAÇÃO ===================== */
        .demo {
            position: relative;
            padding: 28px 28px 0;
            border-radius: 36px;
            background-color: var(--azul);
            overflow: hidden;
        }

        .demo-topo { position: relative; z-index: 3; display: flex; justify-content: center; align-items: center; gap: 12px; margin-bottom: 28px; }

        .abas { position: relative; display: flex; padding: 5px; border-radius: 999px; background-color: var(--azul-escuro); }

        .abas button {
            position: relative;
            z-index: 1;
            padding: 11px 24px;
            border: none;
            border-radius: 999px;
            background: none;
            color: #fff;
            font-weight: 700;
            cursor: pointer;
            transition: color 0.3s;
        }

        .abas button[aria-pressed="true"] { color: var(--azul); }

        /* Fundo branco que desliza até a aba escolhida */
        .abas-marca {
            position: absolute;
            top: 5px;
            left: 0;
            height: calc(100% - 10px);
            border-radius: 999px;
            background-color: #fff;
            transition: transform 0.5s var(--suave), width 0.5s var(--suave);
        }

        .btn-pausa {
            width: 48px;
            height: 48px;
            display: grid;
            place-items: center;
            border: none;
            border-radius: 50%;
            background-color: var(--azul-escuro);
            color: #fff;
            cursor: pointer;
        }

        .btn-pausa svg { width: 22px; height: 22px; fill: currentColor; stroke: none; }
        .btn-pausa .tocar, .btn-pausa[aria-pressed="true"] .pausar { display: none; }
        .btn-pausa[aria-pressed="true"] .tocar { display: block; }

        .palco { position: relative; height: 440px; max-width: 980px; margin: 0 auto; }

        .cena {
            position: absolute;
            inset: 0;
            border-radius: 18px 18px 0 0;
            background-color: #fff;
            color: #222;
            overflow: hidden;
            opacity: 0;
            transform: translateY(60px) scale(0.96);
            transition: opacity 0.35s, transform 0.7s var(--suave);
        }

        .cena.visivel { opacity: 1; transform: none; }

        .janela-topo { display: flex; align-items: center; height: 50px; padding: 0 20px; font-size: 17px; font-weight: 700; }
        .janela-topo i { width: 13px; height: 13px; margin-left: 9px; border-radius: 50%; background-color: currentColor; opacity: 0.4; }
        .janela-topo i:first-of-type { margin-left: auto; }

        /* Cena 1: área de trabalho */
        .cena-windows { background-color: #6f9be8; }
        .icones { display: grid; gap: 22px; width: 130px; padding: 26px 16px; }
        .icone { padding: 8px 4px; border-radius: 10px; color: #fff; font-size: 16px; font-weight: 700; text-align: center; transition: background-color 0.2s; }
        .icone.marcado { background-color: rgba(255, 255, 255, 0.32); }
        .icone svg { display: block; width: 52px; height: 52px; margin: 0 auto 4px; stroke: none; }

        .pasta {
            position: absolute;
            left: 20%;
            top: 36px;
            width: 68%;
            height: 300px;
            border-radius: 14px;
            background-color: #fff;
            box-shadow: var(--sombra);
            overflow: hidden;
            opacity: 0;
            transform: translate(-26%, -8%) scale(0.2);
            transform-origin: left center;
            transition: opacity 0.2s, transform 0.5s var(--suave);
        }

        .pasta.aberta { opacity: 1; transform: none; }
        .pasta .janela-topo { background-color: var(--azul-claro); color: var(--azul); }
        .fotos { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; padding: 20px; }
        .fotos svg { width: 100%; height: 98px; border-radius: 10px; stroke: none; }

        .tarefas { position: absolute; inset: auto 0 0; display: flex; align-items: center; gap: 18px; height: 52px; padding: 0 20px; background-color: #1c2436; color: #fff; font-size: 16px; }
        .tarefas b { width: 26px; height: 26px; border-radius: 6px; background-color: #e9b83f; }
        .tarefas b:first-child { background-color: #7db4ff; }
        .tarefas b:nth-child(3) { background-color: var(--verde); border-radius: 50%; }
        .tarefas span { margin-left: auto; }

        /* Cena 2: Word */
        .cena-word { background-color: #dfe5f1; }
        .cena-word .janela-topo { background-color: #2b579a; color: #fff; }
        .faixa { display: flex; align-items: center; gap: 10px; height: 64px; padding: 0 20px; background-color: #fff; }
        .faixa span { display: grid; place-items: center; min-width: 44px; height: 44px; padding: 0 12px; border-radius: 8px; font-size: 20px; transition: background-color 0.2s; }
        .faixa span.ligado { background-color: #cddcfa; }
        .faixa .caixa { border: 1.5px solid #b9c4dc; font-size: 17px; }
        .faixa svg { width: 24px; height: 24px; }
        .folha { width: 66%; height: 340px; margin: 26px auto 0; padding: 42px 48px; background-color: #fff; }
        .folha h3 { min-height: 40px; color: #222; font-size: 30px; font-weight: 400; letter-spacing: 0; text-align: left; }
        .folha h3.negrito { font-weight: 800; }
        .folha h3.centro { text-align: center; }
        .folha p { margin-top: 16px; font-size: 20px; line-height: 1.6; }
        .digitando::after { content: ""; display: inline-block; width: 2px; height: 1em; margin-left: 2px; vertical-align: -0.12em; background-color: currentColor; animation: piscar 0.9s steps(1) infinite; }
        @keyframes piscar { 50% { opacity: 0; } }

        /* Cena 3: Excel */
        .cena-excel .janela-topo { background-color: #1f7246; color: #fff; }
        .formula { display: flex; align-items: center; gap: 14px; height: 58px; padding: 0 20px; border-bottom: 1px solid #ccd3e0; font-size: 20px; }
        .formula b { width: 66px; padding-right: 14px; border-right: 1px solid #ccd3e0; }
        .formula span { color: var(--azul); font-weight: 700; }
        .grade { width: 100%; border-collapse: collapse; font-size: 20px; }
        .grade td, .grade th { height: 56px; padding: 0 18px; border: 1px solid #d3d9e5; text-align: left; font-weight: 400; }
        .grade th { height: 40px; background-color: #eef1f6; color: #444; text-align: center; }
        .grade tbody th { width: 56px; }
        .grade td:nth-child(3) { width: 38%; text-align: right; font-variant-numeric: tabular-nums; }
        .grade td.somando { background-color: #d6e2fb; }
        .grade td.escolhida { outline: 3px solid var(--verde); outline-offset: -2px; font-weight: 700; }

        .cursor {
            position: absolute;
            top: 0;
            left: 0;
            z-index: 5;
            width: 34px;
            height: 34px;
            fill: #fff;
            stroke: #111;
            stroke-width: 1.6;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.3));
            transform: translate(480px, 380px);
            transition: transform 0.9s cubic-bezier(0.5, 0, 0.1, 1);
        }

        .toque { position: absolute; z-index: 4; width: 56px; height: 56px; margin: -28px 0 0 -28px; border-radius: 50%; background-color: var(--vermelho); pointer-events: none; animation: tocar 0.5s ease-out both; }
        @keyframes tocar { from { opacity: 0.6; transform: scale(0.15); } to { opacity: 0; transform: scale(1.2); } }

        /* ===================== COMO FUNCIONA ===================== */
        .secao { padding-top: 120px; }
        .secao > h2, .fim h2 { max-width: 18ch; font-size: clamp(34px, 4.6vw, 60px); font-weight: 800; line-height: 1.06; letter-spacing: -0.03em; }

        .passos { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 32px; margin-top: 48px; list-style: none; }
        .passos h3 { margin: 22px 0 6px; font-size: 25px; font-weight: 700; }
        .passos p { max-width: 36ch; }

        .quadro { height: 250px; display: grid; place-items: center; border-radius: var(--raio-g); background-color: #fff; overflow: hidden; }
        .mini { width: 76%; display: grid; gap: 12px; }
        .mini i { height: 14px; border-radius: 7px; background-color: var(--linha); transform-origin: left; }
        .mini i:first-child { width: 60%; height: 22px; border-radius: 11px; background-color: var(--azul); }
        .mini i:last-child { width: 80%; }
        .mini span { display: flex; align-items: center; gap: 12px; padding: 12px 16px; border-radius: 12px; background-color: var(--azul-suave); font-size: 17px; font-weight: 600; }
        .mini span::before { content: ""; width: 20px; height: 20px; border: 2px solid #8d9bbd; border-radius: 50%; }
        .mini span.certa { background-color: var(--verde-claro); color: #1c5c38; }
        .mini span.certa::before { border: 6px solid var(--verde); }
        .fila { display: flex; align-items: center; width: min(300px, 84%); }
        .fila b { flex: 0 1 72px; aspect-ratio: 1; display: grid; place-items: center; border-radius: 50%; background-color: var(--verde); color: #fff; }
        .fila b svg { width: 46%; stroke-width: 2.6; }
        .fila b:last-child { background-color: var(--vermelho); }
        .fila u { flex: 1 0 16px; height: 6px; background-color: var(--verde); transform-origin: left; }

        /* ===================== MÓDULOS (cartões que se empilham ao rolar) ===================== */
        .modulos { display: grid; gap: 28px; margin-top: 48px; list-style: none; }

        .modulo {
            position: sticky;
            top: calc(104px + var(--i) * 18px);
            display: grid;
            grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
            gap: 48px;
            align-items: center;
            min-height: 430px;
            padding: 48px 56px;
            border-radius: 36px;
            background-color: #fff;
            box-shadow: 0 -10px 40px rgba(18, 48, 111, 0.08);
        }

        .modulo h3 { font-size: clamp(30px, 3.6vw, 46px); font-weight: 800; }
        .modulo p { max-width: 46ch; margin: 14px 0 24px; font-size: 20px; }
        .modulo ul { display: flex; flex-wrap: wrap; gap: 10px; list-style: none; }
        .modulo li { padding: 8px 18px; border-radius: 999px; background-color: var(--azul-claro); color: var(--azul); font-weight: 600; }
        .modulo img { display: block; width: 100%; max-width: 290px; height: auto; margin: 0 auto; }
        .modulo.azul { background-color: var(--azul); color: #dbe4f8; }
        .modulo.azul h3 { color: #fff; }
        .modulo.azul li { background-color: var(--azul-escuro); color: #fff; }
        .modulo.azul .modulo-img { padding: 24px; border-radius: var(--raio-g); background-color: #fff; }
        .modulo.claro { background-color: #dde6fa; }
        .modulo.claro li { background-color: #fff; }

        /* ===================== FIM ===================== */
        .fim { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: 32px; padding-block: 140px 88px; }
        .fim p { margin-top: 16px; font-size: 20px; }

        /* ===================== LOGIN (painel que entra pela direita) ===================== */
        .login-overlay { position: fixed; inset: 0; z-index: 2000; display: none; background-color: rgba(18, 48, 111, 0.55); }
        .login-overlay.aberto { display: block; animation: aparecer 0.2s both; }

        .login-card {
            position: absolute;
            inset: 16px 16px 16px auto;
            width: min(500px, calc(100% - 32px));
            display: flex;
            flex-direction: column;
            padding: 32px 44px;
            border-radius: var(--raio-g);
            background-color: #fff;
            overflow-y: auto;
        }

        .login-overlay.aberto .login-card { animation: deslizar 0.5s var(--suave) both; }
        @keyframes deslizar { from { transform: translateX(calc(100% + 16px)); } }

        .login-topo { display: flex; align-items: center; justify-content: space-between; }
        .login-topo img { width: 130px; height: auto; }
        .login-meio { margin-block: auto; padding-block: 32px; }
        .login-card h2 { font-size: 42px; font-weight: 800; }
        .subtitulo { margin: 8px 0 28px; color: var(--texto-2); font-size: 19px; }
        .campo-senha { position: relative; }
        .campo-senha input { padding-right: 60px; }

        .toggle-senha { position: absolute; top: 50%; right: 5px; transform: translateY(-50%); width: 46px; height: 46px; display: grid; place-items: center; border: none; border-radius: 10px; background: none; color: var(--texto-2); cursor: pointer; }
        .toggle-senha svg { width: 24px; height: 24px; }
        .toggle-senha:hover { color: var(--azul); }
        .toggle-senha .risco { stroke-dasharray: 24; stroke-dashoffset: 24; transition: stroke-dashoffset 0.25s; }
        .toggle-senha[aria-pressed="true"] .risco { stroke-dashoffset: 0; }
        .btn-entrar { width: 100%; margin-top: 8px; }

        /* Animações ligadas à rolagem, onde o navegador permite */
        @media (prefers-reduced-motion: no-preference) {
            @supports (animation-timeline: view()) {
                .passos > li { animation: entrar linear backwards; animation-timeline: view(); animation-range: entry 0% entry 70%; }
                .mini i, .fila u { animation: crescer linear backwards; animation-timeline: view(); animation-range: entry 60% cover 45%; }
                .modulo img { animation: chegar linear backwards; animation-timeline: view(); animation-range: entry 10% entry 100%; }
            }
        }

        @keyframes chegar { from { transform: translateY(70px) scale(0.8) rotate(-5deg); } }

        /* ===================== CELULAR E TABLET ===================== */
        @media (max-width: 900px) {
            .largura { padding-inline: 20px; }
            .topo-dentro { gap: 18px; padding: 12px 20px; }
            .topo img { width: 112px; }
            .topo ul { gap: 18px; }
            .abertura { grid-template-columns: minmax(0, 1fr); padding-block: 32px 36px; }
            .abertura p { max-width: 46ch; }
            .demo { padding: 20px 16px 0; border-radius: var(--raio-g); }
            .secao { padding-top: 88px; }
            .passos { grid-template-columns: minmax(0, 1fr); gap: 40px; margin-top: 32px; }
            .modulos { margin-top: 32px; }
            .modulo { gap: 28px; padding: 36px 32px; border-radius: var(--raio-g); }
            .fim { padding-block: 96px 64px; }
        }

        @media (max-width: 640px) {
            .topo ul { display: none; }
            .topo ul.com-conta { display: flex; }
            .topo-dentro .btn { margin-left: auto; }
            .topo ul.com-conta + .btn { margin-left: 0; }
            .btn-largo { width: 100%; }
            .demo-topo { gap: 8px; margin-bottom: 18px; }
            .abas button { padding: 10px 13px; font-size: 16px; }
            .palco { height: 380px; }
            .icones { width: 104px; padding: 18px 6px; gap: 12px; }
            .pasta { left: 28%; width: 68%; height: 270px; }
            .fotos { grid-template-columns: repeat(2, 1fr); gap: 10px; padding: 14px; }
            .fotos svg { height: 84px; }
            .faixa { padding: 0 10px; gap: 4px; }
            .faixa .caixa { display: none; }
            .folha { width: 88%; padding: 28px 22px; }
            .folha h3 { font-size: 23px; }
            .folha p { font-size: 17px; }
            .grade { font-size: 18px; }
            .grade td, .grade th { padding: 0 10px; }
            .grade tbody th { width: 38px; }
            .modulo { position: static; grid-template-columns: minmax(0, 1fr); min-height: 0; padding: 28px 24px; }
            .modulo p { font-size: 18px; }
            .modulo-img { order: -1; }
            .modulo img { max-width: 150px; margin: 0; }
            .modulo.azul .modulo-img { justify-self: start; padding: 16px; }
            .login-card { inset: auto 0 0; width: 100%; max-height: 94%; padding: 24px 22px 28px; border-radius: var(--raio-g) var(--raio-g) 0 0; }
            .login-meio { padding-bottom: 0; }
            .login-card h2 { font-size: 34px; }
            @keyframes deslizar { from { transform: translateY(100%); } }
        }
    </style>
</head>
<body class="no-select" data-bloqueios>

    <nav class="topo" aria-label="Menu principal">
        <div class="topo-dentro">
            <a href="index.php"><img src="img/logo.png" alt="Obra Social Dom Bosco, página inicial" width="600" height="177"></a>
            <ul class="<?= $logado ? 'com-conta' : '' ?>">
                <?php if ($logado): ?>
                    <li><a href="dashboard.php">Meu painel</a></li>
                    <?php if (!empty($_SESSION['adm']) && (int)$_SESSION['adm'] === 1): ?>
                        <li><a href="admin.php">Admin</a></li>
                    <?php endif; ?>
                <?php else: ?>
                    <li><a href="#como-funciona">Como funciona</a></li>
                    <li><a href="#cursos">Módulos</a></li>
                <?php endif; ?>
            </ul>
            <?php if ($logado): ?>
                <a class="btn" href="logout.php">Sair</a>
            <?php else: ?>
                <button type="button" class="btn" data-abrir-login>Entrar</button>
            <?php endif; ?>
        </div>
    </nav>

    <main>
        <!-- Abertura -->
        <section class="abertura largura">
            <h1 class="entra">Aprenda a usar o computador desde o começo</h1>
            <div class="entra" style="--i: 2">
                <p>Informática básica, Word e Excel em aulas passo a passo. Você não precisa ter experiência com computadores.</p>
                <?php if ($logado): ?>
                    <a class="btn btn-largo" href="dashboard.php">Ir para o meu painel <?= $SETA ?></a>
                <?php else: ?>
                    <button type="button" class="btn btn-largo" data-abrir-login>Entrar no curso <?= $SETA ?></button>
                <?php endif; ?>
            </div>
        </section>

        <!-- Demonstração animada do que se aprende em cada módulo -->
        <section class="largura" aria-label="Exemplos do que você vai aprender">
            <div class="demo no-azul entra" style="--i: 4" id="demo">
                <div class="demo-topo">
                    <div class="abas">
                        <span class="abas-marca" aria-hidden="true"></span>
                        <button type="button" data-cena="0" aria-pressed="true">Informática</button>
                        <button type="button" data-cena="1" aria-pressed="false">Word</button>
                        <button type="button" data-cena="2" aria-pressed="false">Excel</button>
                    </div>
                    <button type="button" class="btn-pausa" id="btnPausa" aria-label="Pausar a animação" aria-pressed="false">
                        <svg class="pausar" viewBox="0 0 24 24" aria-hidden="true"><rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/></svg>
                        <svg class="tocar" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
                    </button>
                </div>

                <p class="so-leitor" id="descricaoDemo">Uma pasta de fotos é aberta com dois cliques na área de trabalho.</p>

                <div class="palco" id="palco" aria-hidden="true">
                    <div class="cena cena-windows visivel">
                        <div class="icones">
                            <div class="icone"><svg viewBox="0 0 52 52"><path d="M14 16h24l-2.5 28a3 3 0 0 1-3 2.5h-13a3 3 0 0 1-3-2.5z" fill="#dfe7f7"/><rect x="11" y="10" width="30" height="5" rx="2.5" fill="#fff"/></svg>Lixeira</div>
                            <div class="icone" data-alvo="pasta"><svg viewBox="0 0 52 52"><path d="M4 12a4 4 0 0 1 4-4h11l5 6h20a4 4 0 0 1 4 4v22a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4z" fill="#d9a42c"/><path d="M4 20h44v20a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4z" fill="#f2c14b"/></svg>Fotos</div>
                        </div>
                        <div class="pasta">
                            <div class="janela-topo">Fotos<i></i><i></i><i></i></div>
                            <div class="fotos">
                                <?php
                                $FOTO = '<svg viewBox="0 0 120 80" preserveAspectRatio="xMidYMid slice"><path fill="%s" d="M0 0h120v80H0z"/><circle cx="%d" cy="22" r="10" fill="#fff"/><path fill="%s" d="M0 80V58l30-22 26 20 24-16 40 26v14z"/></svg>';
                                foreach ([['#9fc3f5', 88, '#2a7f4f'], ['#f5b9a0', 30, '#193e8f'], ['#c9d9f7', 60, '#5b7fce'], ['#f7d58a', 92, '#ea3e44'], ['#a8dcc0', 26, '#1c5c38'], ['#b8c6ea', 70, '#193e8f']] as $f) printf($FOTO, ...$f);
                                ?>
                            </div>
                        </div>
                        <div class="tarefas"><b></b><b></b><b></b><span>10:30</span></div>
                    </div>

                    <div class="cena cena-word">
                        <div class="janela-topo">Documento1 - Word<i></i><i></i><i></i></div>
                        <div class="faixa">
                            <span class="caixa">Calibri</span><span class="caixa">18</span>
                            <span data-alvo="negrito"><b>N</b></span><span><em>I</em></span><span><u>S</u></span>
                            <span><svg viewBox="0 0 24 24"><path d="M4 6h16M4 10h10M4 14h16M4 18h10"/></svg></span>
                            <span data-alvo="centro"><svg viewBox="0 0 24 24"><path d="M4 6h16M7 10h10M4 14h16M7 18h10"/></svg></span>
                        </div>
                        <div class="folha">
                            <h3 id="wordTitulo"></h3>
                            <p id="wordTexto"></p>
                        </div>
                    </div>

                    <div class="cena cena-excel">
                        <div class="janela-topo">Contas da casa - Excel<i></i><i></i><i></i></div>
                        <div class="formula"><b>B5</b><span id="excelFormula"></span></div>
                        <table class="grade">
                            <thead><tr><th></th><th>A</th><th>B</th></tr></thead>
                            <tbody>
                                <tr><th>1</th><td><b>Conta</b></td><td><b>Valor</b></td></tr>
                                <tr><th>2</th><td>Água</td><td class="parcela">80</td></tr>
                                <tr><th>3</th><td>Luz</td><td class="parcela">120</td></tr>
                                <tr><th>4</th><td>Internet</td><td class="parcela">100</td></tr>
                                <tr><th>5</th><td><b>Total</b></td><td id="excelTotal" data-alvo="total"></td></tr>
                            </tbody>
                        </table>
                    </div>

                    <svg class="cursor" id="cursor" viewBox="0 0 24 24"><path d="M5 2.5v17l4.6-4.2 2.9 6.4 3-1.4-2.9-6.2 6.2-.4z"/></svg>
                </div>
            </div>
        </section>

        <!-- Como funciona -->
        <section class="secao largura" id="como-funciona" style="scroll-margin-top: 20px">
            <h2>Você avança no seu ritmo</h2>
            <ol class="passos">
                <li>
                    <div class="quadro" aria-hidden="true"><div class="mini"><i></i><i></i><i></i><i></i><i></i></div></div>
                    <h3>Faça as aulas</h3>
                    <p>Cada aula tem explicação simples, imagens e um exercício para treinar no computador.</p>
                </li>
                <li>
                    <div class="quadro" aria-hidden="true"><div class="mini" style="gap: 10px"><span>Teclado</span><span class="certa">Monitor</span><span>Pendrive</span></div></div>
                    <h3>Responda o quiz</h3>
                    <p>No fim do módulo, veja o que você aprendeu. Dá para refazer quantas vezes precisar.</p>
                </li>
                <li>
                    <div class="quadro" aria-hidden="true"><div class="fila">
                        <b><svg viewBox="0 0 24 24"><path d="M5.5 12.5l4.2 4.2L18.5 8"/></svg></b><u></u>
                        <b><svg viewBox="0 0 24 24"><path d="M5.5 12.5l4.2 4.2L18.5 8"/></svg></b><u></u>
                        <b><svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg></b></div></div>
                    <h3>Libere o próximo módulo</h3>
                    <p>Quem passa no quiz segue para o módulo seguinte. No fim do curso, peça o certificado à equipe.</p>
                </li>
            </ol>
        </section>

        <!-- Módulos -->
        <section class="secao largura" id="cursos" style="scroll-margin-top: 20px">
            <h2>O que você vai aprender</h2>
            <ol class="modulos">
                <li class="modulo azul" style="--i: 0">
                    <div>
                        <h3>Informática Básica</h3>
                        <p>Comece do zero: conheça o computador, perca o medo de clicar e navegue na internet com segurança.</p>
                        <ul><li>Mouse e teclado</li><li>Área de trabalho</li><li>Arquivos e pastas</li><li>Internet</li><li>Segurança</li></ul>
                    </div>
                    <div class="modulo-img"><img src="img/computer.png" alt="" loading="lazy" width="1500" height="1500"></div>
                </li>
                <li class="modulo" style="--i: 1">
                    <div>
                        <h3>Microsoft Word</h3>
                        <p>Escreva cartas, currículos e trabalhos, e deixe o texto bonito e sem erros.</p>
                        <ul><li>Formatação</li><li>Alinhamento</li><li>Espaçamento</li><li>Revisão de texto</li></ul>
                    </div>
                    <div class="modulo-img"><img src="img/microsoft-word.png" alt="" loading="lazy" width="500" height="500"></div>
                </li>
                <li class="modulo claro" style="--i: 2">
                    <div>
                        <h3>Microsoft Excel</h3>
                        <p>Organize listas e gastos em tabelas e deixe o Excel fazer as contas por você.</p>
                        <ul><li>Tabelas</li><li>Formatação</li><li>Fórmulas</li><li>Soma e média</li></ul>
                    </div>
                    <div class="modulo-img"><img src="img/microsoft-exel.png" alt="" loading="lazy" width="500" height="500"></div>
                </li>
            </ol>
        </section>

        <!-- Fim -->
        <section class="fim largura">
            <div>
                <h2><?= $logado ? 'Continue de onde parou' : 'Vamos começar?' ?></h2>
                <?php if (!$logado): ?><p>Ainda não tem usuário? Fale com a equipe do Telecentro.</p><?php endif; ?>
            </div>
            <?php if ($logado): ?>
                <a class="btn btn-largo" href="dashboard.php">Ir para o meu painel <?= $SETA ?></a>
            <?php else: ?>
                <button type="button" class="btn btn-largo" data-abrir-login>Entrar no curso <?= $SETA ?></button>
            <?php endif; ?>
        </section>
    </main>

    <!-- ===== LOGIN ===== -->
    <div class="login-overlay <?= $erroLogin ? 'aberto' : '' ?>" id="loginOverlay">
        <div class="login-card" role="dialog" aria-modal="true" aria-labelledby="tituloLogin">
            <div class="login-topo">
                <img src="img/logo.png" alt="" width="600" height="177">
                <button type="button" class="btn-acao" id="fecharLogin">Fechar</button>
            </div>
            <div class="login-meio">
                <h2 id="tituloLogin">Bem-vindo</h2>
                <p class="subtitulo">Acesse a sua conta para continuar.</p>

                <div class="erro-msg <?= $erroLogin ? 'visivel' : '' ?>" id="erroMsg" role="alert">
                    Usuário ou senha incorretos.
                </div>

                <form action="vLogin.php" method="POST"><?php csrf_campo(); ?>
                    <div class="campo">
                        <label for="user">Usuário</label>
                        <input type="text" id="user" name="user" placeholder="Digite seu usuário"
                               autocomplete="username" autocapitalize="none" spellcheck="false" required>
                    </div>

                    <div class="campo">
                        <label for="pass">Senha</label>
                        <div class="campo-senha">
                            <input type="password" id="pass" name="pass" placeholder="Digite sua senha"
                                   autocomplete="current-password" required>
                            <button type="button" class="toggle-senha" id="toggleSenha" aria-label="Mostrar senha" aria-pressed="false">
                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                    <path class="risco" d="M4 4l16 16"></path>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <button type="submit" name="submit" class="btn btn-entrar">Entrar</button>
                </form>
            </div>
        </div>
    </div>

    <script src="js/app.js?v=<?= filemtime(__DIR__ . '/js/app.js') ?>"></script>
    <script>
        // ===== Login =====
        const loginOverlay = document.getElementById('loginOverlay');
        const foraDoModal = document.querySelectorAll('nav, main');
        let quemAbriu = null;

        function abrirModal() {
            quemAbriu = document.activeElement;
            loginOverlay.classList.add('aberto');
            document.body.style.overflow = 'hidden';
            foraDoModal.forEach(function (el) { el.inert = true; }); // o Tab não sai do painel
            document.getElementById('user').focus({ preventScroll: true });
        }

        function fecharModal() {
            if (!loginOverlay.classList.contains('aberto')) return;
            loginOverlay.classList.remove('aberto');
            document.body.style.overflow = '';
            foraDoModal.forEach(function (el) { el.inert = false; });
            if (quemAbriu) quemAbriu.focus();
        }

        document.querySelectorAll('[data-abrir-login]').forEach(function (botao) {
            botao.addEventListener('click', abrirModal);
        });
        document.getElementById('fecharLogin').addEventListener('click', fecharModal);
        loginOverlay.addEventListener('mousedown', function (e) {
            if (e.target === loginOverlay) fecharModal(); // clique fora do painel
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') fecharModal();
        });

        // Se o login falhou, o painel já vem aberto: trava o fundo e foca no usuário
        if (loginOverlay.classList.contains('aberto')) abrirModal();

        // ===== Mostrar/ocultar senha =====
        const toggleSenha = document.getElementById('toggleSenha');
        const inputSenha = document.getElementById('pass');
        toggleSenha.addEventListener('click', function () {
            const mostrar = inputSenha.type === 'password';
            inputSenha.type = mostrar ? 'text' : 'password';
            toggleSenha.setAttribute('aria-pressed', mostrar);
        });

        // ===== Demonstração animada =====
        (function () {
            const palco = document.getElementById('palco');
            const cenas = palco.querySelectorAll('.cena');
            const abas = document.querySelectorAll('.abas button');
            const marca = document.querySelector('.abas-marca');
            const cursor = document.getElementById('cursor');
            const btnPausa = document.getElementById('btnPausa');
            const pasta = palco.querySelector('.pasta');
            const titulo = document.getElementById('wordTitulo');
            const texto = document.getElementById('wordTexto');
            const formula = document.getElementById('excelFormula');
            const total = document.getElementById('excelTotal');
            const parcelas = palco.querySelectorAll('.parcela');
            const alvo = function (nome) { return palco.querySelector('[data-alvo="' + nome + '"]'); };
            const TITULO = 'Meu currículo', TEXTO = 'Moro em São Paulo e quero trabalhar com atendimento.', FORMULA = '=SOMA(B2:B4)';
            const DESCRICOES = [
                'Uma pasta de fotos é aberta com dois cliques na área de trabalho.',
                'No Word, um título é escrito, fica em negrito e vai para o centro da página.',
                'No Excel, a fórmula de soma calcula o total das contas da casa.'
            ];

            let atual = 0, rodada = 0, visivel = true;
            let pausado = matchMedia('(prefers-reduced-motion: reduce)').matches;

            function moverMarca() {
                const aba = abas[atual];
                marca.style.width = aba.offsetWidth + 'px';
                marca.style.transform = 'translateX(' + aba.offsetLeft + 'px)';
            }

            // Cada passo confere se a cena ainda é a mesma; se trocou, para ali
            function roteiro(minha) {
                const vale = function () { if (minha !== rodada) throw 'trocou'; };
                const esperar = async function (ms) {
                    let falta = ms;
                    while (falta > 0) {
                        await new Promise(function (ok) { setTimeout(ok, 50); });
                        vale();
                        if (!pausado && visivel && !document.hidden) falta -= 50;
                    }
                };
                return {
                    esperar: esperar,
                    ir: async function (el) {
                        const a = el.getBoundingClientRect(), p = palco.getBoundingClientRect();
                        const x = a.left - p.left + a.width / 2, y = a.top - p.top + a.height / 2;
                        cursor.style.transform = 'translate(' + (x - 6) + 'px,' + (y - 2) + 'px)';
                        cursor.dataset.x = x; cursor.dataset.y = y;
                        await esperar(1000);
                    },
                    clicar: async function () {
                        const t = document.createElement('span');
                        t.className = 'toque';
                        t.style.left = cursor.dataset.x + 'px';
                        t.style.top = cursor.dataset.y + 'px';
                        t.addEventListener('animationend', function () { t.remove(); });
                        palco.append(t);
                        await esperar(200);
                    },
                    digitar: async function (el, frase, espelho) {
                        el.classList.add('digitando');
                        for (let i = 1; i <= frase.length; i++) {
                            el.textContent = frase.slice(0, i);
                            if (espelho) espelho.textContent = el.textContent;
                            await esperar(50);
                        }
                        el.classList.remove('digitando');
                    }
                };
            }

            function limpar() {
                pasta.classList.remove('aberta');
                palco.querySelectorAll('.marcado, .ligado, .digitando, .somando').forEach(function (el) {
                    el.classList.remove('marcado', 'ligado', 'digitando', 'somando');
                });
                titulo.className = ''; total.classList.remove('escolhida');
                [titulo, texto, formula, total].forEach(function (el) { el.textContent = ''; });
            }

            // Cena pronta, sem movimento: para quem pausou ou prefere menos animação
            function mostrarPronta() {
                pasta.classList.add('aberta');
                titulo.className = 'negrito centro'; titulo.textContent = TITULO; texto.textContent = TEXTO;
                formula.textContent = FORMULA; total.textContent = '300'; total.classList.add('escolhida');
            }

            const PASSOS = [
                async function (r) {
                    await r.esperar(500);
                    await r.ir(alvo('pasta'));
                    alvo('pasta').classList.add('marcado');
                    await r.clicar(); await r.clicar();
                    pasta.classList.add('aberta');
                    await r.esperar(600);
                    await r.ir(pasta.querySelector('.fotos svg:nth-child(2)'));
                    await r.esperar(1800);
                },
                async function (r) {
                    await r.esperar(500);
                    await r.ir(titulo);
                    await r.clicar();
                    await r.digitar(titulo, TITULO);
                    await r.digitar(texto, TEXTO);
                    await r.ir(alvo('negrito'));
                    await r.clicar();
                    alvo('negrito').classList.add('ligado'); titulo.classList.add('negrito');
                    await r.ir(alvo('centro'));
                    await r.clicar();
                    alvo('centro').classList.add('ligado'); titulo.classList.add('centro');
                    await r.esperar(1800);
                },
                async function (r) {
                    await r.esperar(500);
                    await r.ir(total);
                    await r.clicar();
                    total.classList.add('escolhida');
                    await r.digitar(total, FORMULA, formula);
                    parcelas.forEach(function (c) { c.classList.add('somando'); });
                    await r.esperar(900);
                    parcelas.forEach(function (c) { c.classList.remove('somando'); });
                    total.textContent = '300';
                    await r.esperar(2000);
                }
            ];

            async function tocar(indice) {
                const minha = ++rodada;
                atual = indice;
                limpar();
                cenas.forEach(function (c, i) { c.classList.toggle('visivel', i === indice); });
                abas.forEach(function (a, i) { a.setAttribute('aria-pressed', i === indice); });
                document.getElementById('descricaoDemo').textContent = DESCRICOES[indice];
                moverMarca();
                cursor.style.opacity = pausado ? 0 : 1;
                if (pausado) { mostrarPronta(); return; }
                try {
                    await PASSOS[indice](roteiro(minha));
                    tocar((indice + 1) % cenas.length);
                } catch (motivo) {
                    if (motivo !== 'trocou') throw motivo;
                }
            }

            abas.forEach(function (aba, i) { aba.addEventListener('click', function () { tocar(i); }); });

            function mostrarPausa() {
                btnPausa.setAttribute('aria-pressed', pausado);
                btnPausa.setAttribute('aria-label', pausado ? 'Tocar a animação' : 'Pausar a animação');
            }
            btnPausa.addEventListener('click', function () {
                pausado = !pausado;
                mostrarPausa();
                tocar(atual);
            });

            // Só anima enquanto está na tela
            new IntersectionObserver(function (itens) { visivel = itens[0].isIntersecting; }).observe(palco);
            addEventListener('resize', moverMarca);
            document.fonts.ready.then(moverMarca);

            mostrarPausa();
            tocar(0);
        })();
    </script>
</body>
</html>
